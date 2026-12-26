const api = require('../../../utils/api');
const fmt = require('../../../utils/format');
const nav = require('../../../utils/nav');
const req = require('../../../utils/request');
const formPay = require('../../../utils/formPay');
const track = require('../../../utils/track').track;

const TABS = [
  { label: '全部', value: '' },
  { label: '寄样', value: 'sample' },
  { label: '报价', value: 'quote' }
];

const FOLLOW_CLASS = ['st-wait', 'st-contact', 'st-ship', 'st-deal', 'st-invalid'];

Page({
  data: {
    tabs: TABS,
    type: '',
    items: [],
    total: 0,
    page: 1,
    hasMore: false,
    loading: true,
    loadingMore: false,
    error: '',
    needBind: false,
    payingId: 0,
    emptyText: '暂无寄样或报价记录'
  },

  onLoad: function () {
    this._seq = 0;
    this._loadedOnce = false;
    this.reload();
  },

  onShow: function () {
    if (this._loadedOnce) {
      this.reload();
    }
  },

  onPullDownRefresh: function () {
    this.reload().then(
      function () {
        wx.stopPullDownRefresh();
      },
      function () {
        wx.stopPullDownRefresh();
      }
    );
  },

  onReachBottom: function () {
    this.loadMore();
  },

  emptyTextFor: function (type) {
    if (type === 'sample') return '暂无寄样记录';
    if (type === 'quote') return '暂无报价记录';
    return '暂无寄样或报价记录';
  },

  mapItem: function (raw) {
    const type = raw.type === 'sample' ? 'sample' : 'quote';
    const fee = Number(raw.fee || 0);
    const payStatus = Number(raw.payStatus || 0);
    const follow = Number(raw.followStatus || 0);
    return {
      leadId: Number(raw.leadId || 0),
      type: type,
      typeName: raw.typeName || (type === 'sample' ? '寄样' : '报价'),
      name: raw.name || '',
      phoneMasked: raw.phoneMasked || '',
      productModel: raw.productModel || '',
      models: String(raw.productModel || '')
        .split(',')
        .map(function (s) {
          return s.trim();
        })
        .filter(Boolean),
      followStatus: follow,
      followStatusText: raw.followStatusText || '待跟进',
      statusCls: FOLLOW_CLASS[follow] || 'st-wait',
      payStatus: payStatus,
      payStatusText: raw.payStatusText || (type === 'sample' ? (payStatus === 2 ? '已付邮费' : '待付邮费') : ''),
      fee: fee,
      feeText: fmt.formatMoney(fee),
      dateText: fmt.formatTime(raw.createdAt),
      canPay: !!raw.canPay && type === 'sample' && payStatus === 1
    };
  },

  buildParams: function (page) {
    const params = { page: page, pageSize: 10 };
    if (this.data.type) {
      params.type = this.data.type;
    }
    return params;
  },

  reload: function () {
    const self = this;
    const seq = ++this._seq;
    this.setData({
      loading: true,
      loadingMore: false,
      error: '',
      needBind: false,
      emptyText: this.emptyTextFor(this.data.type)
    });
    if (!this.data.items.length) {
      this.setData({ items: [], total: 0 });
    }
    return api
      .formList(this.buildParams(1))
      .then(function (body) {
        if (seq !== self._seq) {
          return;
        }
        const d = body.data || {};
        const p = d.pagination || {};
        const list = (d.list || []).map(function (raw) {
          return self.mapItem(raw);
        });
        self.setData({
          items: list,
          total: Number(p.total || 0),
          page: 1,
          hasMore: !!p.hasMore,
          loading: false
        });
        self._loadedOnce = true;
      })
      .catch(function (err) {
        if (seq !== self._seq) {
          return;
        }
        req.reportTrace(err);
        self._loadedOnce = true;
        if (err && err.code === 40400) {
          const msg = err.msg || '';
          if (msg.indexOf('会员') !== -1 || msg.indexOf('授权') !== -1 || msg.indexOf('手机号') !== -1) {
            self.setData({ loading: false, needBind: true, items: [] });
            return;
          }
        }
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
      .formList(this.buildParams(next))
      .then(function (body) {
        if (seq !== self._seq) {
          return;
        }
        const d = body.data || {};
        const p = d.pagination || {};
        const more = (d.list || []).map(function (raw) {
          return self.mapItem(raw);
        });
        self.setData({
          items: self.data.items.concat(more),
          page: next,
          hasMore: !!p.hasMore,
          loadingMore: false
        });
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

  onTab: function (e) {
    const value = (e.currentTarget && e.currentTarget.dataset.value) || '';
    if (this.data.type === value) {
      return;
    }
    this.setData({ type: value, items: [], total: 0, emptyText: this.emptyTextFor(value) });
    this.reload();
  },

  onPay: function (e) {
    const self = this;
    const leadId = Number((e.currentTarget && e.currentTarget.dataset.id) || 0);
    if (!leadId || this.data.payingId) {
      return;
    }
    this.setData({ payingId: leadId });
    formPay
      .payLeadFee(leadId)
      .then(function (r) {
        if (r && Number(r.fee || 0) > 0) {
          const curFee = Number(r.fee);
          const items = self.data.items.map(function (it) {
            if (it.leadId === leadId) {
              return Object.assign({}, it, { fee: curFee, feeText: fmt.formatMoney(curFee) });
            }
            return it;
          });
          self.setData({ items: items });
        }
        if (r && r.paid) {
          self.setData({ payingId: 0 });
          track('form_fee_paid', 'lead:' + leadId);
          wx.showToast({ title: '邮费已支付', icon: 'success' });
          self.reload();
          return;
        }
        if (r && r.cancelled) {
          self.setData({ payingId: 0 });
          wx.showToast({ title: '已取消支付', icon: 'none' });
          return;
        }
        if (r && r.confirming) {
          self.setData({ payingId: 0 });
          wx.showToast({ title: '支付确认中，请稍后下拉刷新', icon: 'none' });
          self.reload();
          return;
        }
        self.setData({ payingId: 0 });
      })
      .catch(function (err) {
        req.reportTrace(err);
        self.setData({ payingId: 0 });
        wx.showToast({ title: req.friendlyError(err), icon: 'none' });
      });
  },

  goSample: function () {
    nav.toForm('sample', '', 'mp:records');
  },

  goQuote: function () {
    nav.toForm('quote', '', 'mp:records');
  },

  goProfile: function () {
    wx.switchTab({ url: '/pages/profile/index' });
  },

  goHome: function () {
    wx.switchTab({ url: '/pages/index/index' });
  },

  retry: function () {
    this.reload();
  }
});
