const api = require('../../utils/api');
const appConfig = require('../../utils/appConfig');
const fmt = require('../../utils/format');
const nav = require('../../utils/nav');
const req = require('../../utils/request');
const track = require('../../utils/track').track;

Page({
  data: {
    loading: true,
    error: '',
    errorCode: 0,
    id: 0,
    product: null,
    cover: '',
    catName: '',
    tags: [],
    params: [],
    paramsOpen: false,
    content: '',
    hasContent: false,
    sdsUrl: '',
    recommend: [],
    serviceNote: '特调定制 · 免费寄样',
    tel: ''
  },

  onLoad: function (options) {
    const id = options.id ? Number(options.id) : 0;
    const model = options.model ? decodeURIComponent(options.model) : '';
    this._query = id ? { id: id } : { model: model };
    this._rawModel = model;
    this.setData({ id: id });
    this.syncConfig();
    this.load();
  },

  onShareAppMessage: function () {
    const p = this.data.product;
    if (!p) {
      return { title: '中亿泰昌 · 产品详情', path: '/pages/index/index' };
    }
    const title = p.code ? p.code + ' ' + p.title : p.title;
    const q = this.data.id ? 'id=' + this.data.id : 'model=' + encodeURIComponent(p.rawTitle);
    return { title: title, path: '/pages/product/detail?' + q };
  },

  onShareTimeline: function () {
    const p = this.data.product;
    if (!p) {
      return { title: '中亿泰昌 · 产品详情' };
    }
    const title = p.code ? p.code + ' ' + p.title : p.title;
    return { title: title, query: 'id=' + this.data.id };
  },

  syncConfig: function () {
    const self = this;
    return appConfig.loadConfig().then(function (ac) {
      const update = { tel: ac.site.tel };
      const p = self.data.product;
      if (p && p.catid) {
        const name = ac.catNames[p.catid] || '';
        if (name && name !== self.data.catName) {
          const tags = (self.data.tags || []).slice();
          if (self.data.catName && tags[0] === self.data.catName) {
            tags.splice(0, 1, name);
          } else if (!self.data.catName) {
            tags.unshift(name);
          }
          update.catName = name;
          update.tags = tags;
        }
      }
      self.setData(update);
    });
  },

  load: function () {
    const self = this;
    this.setData({ loading: true, error: '', errorCode: 0 });
    return api
      .productDetail(this._query)
      .then(function (body) {
        const raw = body.data || {};
        const mapped = fmt.mapProduct(raw, 0);
        const rows = (Array.isArray(raw.params) ? raw.params : [])
          .filter(function (p) {
            return p && p.key;
          })
          .map(function (p) {
            return { key: p.key, value: p.value };
          });
        if (raw.form) {
          rows.push({ key: '产品形态', value: raw.form });
        }
        if (raw.scene) {
          rows.push({ key: '适用场景', value: raw.scene });
        }
        rows.forEach(function (r, i) {
          r.id = 'p' + i;
        });
        const content = fmt.normalizeHtml(raw.content || '');
        const catName = appConfig.isReady() ? appConfig.getConfig().catNames[raw.catid] || '' : '';
        const tags = [];
        if (catName) {
          tags.push(catName);
        }
        if (raw.form) {
          tags.push('形态：' + raw.form);
        }
        tags.push('特调定制');
        tags.push('免费寄样');
        const recommend = (raw.recommend || []).map(function (r, i) {
          return fmt.mapProduct(r, i);
        });

        self.setData({
          loading: false,
          id: raw.id || self.data.id,
          product: mapped,
          cover: fmt.coverUrl(raw.thumb, raw.id, 0),
          catName: catName,
          tags: tags,
          params: rows,
          content: content,
          hasContent: fmt.stripTags(content).length > 0 || /<img/i.test(content),
          sdsUrl: raw.sdsUrl ? fmt.assetUrl(raw.sdsUrl) : '',
          recommend: recommend
        });
        if (mapped.title) {
          wx.setNavigationBarTitle({ title: mapped.title });
        }
        track('view_product', mapped.code || mapped.rawTitle);
      })
      .catch(function (err) {
        req.reportTrace(err);
        self.setData({
          loading: false,
          errorCode: err && err.code ? err.code : 0,
          error: req.friendlyError(err)
        });
      });
  },

  retry: function () {
    this.load();
  },

  toggleParams: function () {
    this.setData({ paramsOpen: !this.data.paramsOpen });
  },

  downloadSds: function () {
    const url = this.data.sdsUrl;
    if (!url) {
      return;
    }
    wx.showLoading({ title: '下载中' });
    wx.downloadFile({
      url: url,
      success: function (res) {
        wx.hideLoading();
        if (res.statusCode !== 200 || !res.tempFilePath) {
          wx.showToast({ title: '文件下载失败', icon: 'none' });
          return;
        }
        const m = url.match(/\.(pdf|docx?|xlsx?|pptx?)(\?|$)/i);
        const opt = {
          filePath: res.tempFilePath,
          showMenu: true,
          fail: function () {
            wx.showToast({ title: '文件打开失败', icon: 'none' });
          }
        };
        if (m) {
          opt.fileType = m[1].toLowerCase();
        }
        wx.openDocument(opt);
      },
      fail: function () {
        wx.hideLoading();
        wx.showToast({ title: '文件下载失败', icon: 'none' });
      }
    });
  },

  callTel: function () {
    nav.callTel();
  },

  goForm: function (e) {
    const p = this.data.product;
    if (!p) {
      return;
    }
    nav.toForm(e.currentTarget.dataset.type, p.rawTitle, 'mp:product-' + this.data.id);
  },

  goBuy: function () {
    if (!this.data.product || !this.data.product.payable) {
      return;
    }
    wx.navigateTo({
      url: '/packageOrder/pages/order/confirm?id=' + this.data.id + '&num=1'
    });
  },

  goRelated: function (e) {
    nav.toDetail(e.currentTarget.dataset.id);
  },

  goCat: function () {
    const p = this.data.product;
    const names = appConfig.isReady() ? appConfig.getConfig().catNames : {};
    const catid = p && names[p.catid] ? p.catid : 0;
    nav.toProductList({ catid: catid });
  },

  goHome: function () {
    wx.switchTab({ url: '/pages/index/index' });
  }
});
