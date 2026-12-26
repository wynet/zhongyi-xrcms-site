const cfg = require('../../config/index');
const api = require('../../utils/api');
const appConfig = require('../../utils/appConfig');
const fmt = require('../../utils/format');
const nav = require('../../utils/nav');
const req = require('../../utils/request');

Page({
  data: {
    lines: appConfig.getConfig().lines,
    catid: 0,
    kwInput: '',
    kw: '',
    filter: 'all',
    items: [],
    displayItems: [],
    total: 0,
    countText: '',
    page: 1,
    hasMore: false,
    loading: true,
    loadingMore: false,
    error: '',
    loaded: false
  },

  onLoad: function () {
    this._seq = 0;
    this.syncConfig();
  },

  onShow: function () {
    this.syncTab(1);
    const app = getApp();
    const q = app.globalData.productQuery;
    if (q) {
      app.globalData.productQuery = null;
      this.setData({
        catid: q.catid ? Number(q.catid) : 0,
        kwInput: q.kw || '',
        kw: q.kw || '',
        filter: 'all'
      });
      this.reload();
    } else if (!this.data.loaded) {
      this.reload();
    }
  },

  onPullDownRefresh: function () {
    const self = this;
    Promise.all([appConfig.loadConfig({ force: true }), this.reload()]).then(function () {
      self.applyConfig();
      wx.stopPullDownRefresh();
    }, function () {
      wx.stopPullDownRefresh();
    });
  },

  onReachBottom: function () {
    this.loadMore();
  },

  syncTab: function (index) {
    if (typeof this.getTabBar === 'function' && this.getTabBar()) {
      this.getTabBar().setData({ selected: index });
    }
  },

  applyConfig: function () {
    const self = this;
    const ac = appConfig.getConfig();
    const names = ac.catNames;
    const update = { lines: ac.lines };
    if (self.data.items.length) {
      update.items = self.data.items.map(function (it) {
        return Object.assign({}, it, { catName: names[it.catid] || it.catName || '' });
      });
    }
    self.setData(update, function () {
      if (self.data.items.length) self.applyFilter();
    });
  },

  syncConfig: function (force) {
    const self = this;
    return appConfig.loadConfig({ force: !!force }).then(function () {
      self.applyConfig();
    });
  },

  buildParams: function (page) {
    const params = {
      page: page,
      pageSize: cfg.pageSize,
      sort: 'inputtime',
      ord: 'desc'
    };
    if (this.data.catid) {
      params.catid = this.data.catid;
    }
    if (this.data.kw) {
      params.kw = this.data.kw;
    }
    return params;
  },

  mapItem: function (raw, offset) {
    const item = fmt.mapProduct(raw, offset);
    const names = appConfig.getConfig().catNames;
    item.catName = names[raw.catid] || cfg.catNames[raw.catid] || '';
    return item;
  },

  reload: function () {
    const self = this;
    const seq = ++this._seq;
    this.setData({
      items: [],
      displayItems: [],
      total: 0,
      countText: '',
      page: 1,
      hasMore: false,
      loading: true,
      loadingMore: false,
      error: '',
      loaded: true
    });
    return api
      .productList(this.buildParams(1))
      .then(function (body) {
        if (seq !== self._seq) {
          return;
        }
        const d = body.data || {};
        const list = (d.list || []).map(function (raw, i) {
          return self.mapItem(raw, i);
        });
        const p = d.pagination || {};
        self.setData({
          items: list,
          total: p.total || 0,
          page: 1,
          hasMore: !!p.hasMore,
          loading: false
        });
        self.applyFilter();
      })
      .catch(function (err) {
        if (seq !== self._seq) {
          return;
        }
        req.reportTrace(err);
        self.setData({ loading: false, error: req.friendlyError(err) });
      });
  },

  loadMore: function () {
    const self = this;
    if (!this.data.hasMore || this.data.loading || this.data.loadingMore) {
      return;
    }
    const seq = this._seq;
    const next = this.data.page + 1;
    this.setData({ loadingMore: true });
    api
      .productList(this.buildParams(next))
      .then(function (body) {
        if (seq !== self._seq) {
          return;
        }
        const d = body.data || {};
        const offset = self.data.items.length;
        const list = (d.list || []).map(function (raw, i) {
          return self.mapItem(raw, offset + i);
        });
        const p = d.pagination || {};
        self.setData({
          items: self.data.items.concat(list),
          page: next,
          hasMore: !!p.hasMore,
          loadingMore: false
        });
        self.applyFilter();
      })
      .catch(function (err) {
        if (seq !== self._seq) {
          return;
        }
        req.reportTrace(err);
        self.setData({ loadingMore: false });
        wx.showToast({ title: req.friendlyError(err), icon: 'none' });
      });
  },

  applyFilter: function () {
    const items = this.data.items;
    const f = this.data.filter;
    let display = items;
    if (f === 'pay') {
      display = items.filter(function (it) {
        return it.payable;
      });
    } else if (f === 'inq') {
      display = items.filter(function (it) {
        return !it.payable;
      });
    }
    const countText = f === 'all' ? '共 ' + this.data.total + ' 个型号' : '已筛出 ' + display.length + ' 个';
    this.setData({ displayItems: display, countText: countText });
  },

  onKeywordInput: function (e) {
    this.setData({ kwInput: e.detail.value });
  },

  onSearch: function () {
    const kw = (this.data.kwInput || '').trim();
    this.setData({ kw: kw, filter: 'all' });
    this.reload();
  },

  onClearKw: function () {
    this.setData({ kwInput: '', kw: '', filter: 'all' });
    this.reload();
  },

  onTab: function (e) {
    const id = Number(e.currentTarget.dataset.id);
    if (id === this.data.catid) {
      return;
    }
    this.setData({ catid: id, filter: 'all' });
    this.reload();
  },

  onFilter: function (e) {
    const f = e.currentTarget.dataset.f;
    if (f === this.data.filter) {
      return;
    }
    this.setData({ filter: f });
    this.applyFilter();
  },

  goDetail: function (e) {
    nav.toDetail(e.currentTarget.dataset.id);
  },

  goQuote: function (e) {
    nav.toForm('quote', e.currentTarget.dataset.model, 'mp:product-list');
  },

  goSample: function (e) {
    nav.toForm('sample', e.currentTarget.dataset.model, 'mp:product-list');
  },

  retry: function () {
    this.reload();
  },

  resetAll: function () {
    this.setData({ catid: 0, kwInput: '', kw: '', filter: 'all' });
    this.reload();
  }
});
