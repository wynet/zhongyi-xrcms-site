const api = require('../../../utils/api');
const fmt = require('../../../utils/format');
const nav = require('../../../utils/nav');
const req = require('../../../utils/request');

const STATUS_TABS = [
  { label: '全部', value: '' },
  { label: '待支付', value: '0' },
  { label: '已支付', value: '1' },
  { label: '已发货', value: '2' },
  { label: '已完成', value: '3' },
  { label: '已取消', value: '5' }
];

Page({
  data: {
    tabs: STATUS_TABS,
    status: '',
    items: [],
    total: 0,
    page: 1,
    hasMore: false,
    loading: true,
    loadingMore: false,
    error: '',
    needBind: false
  },

  onLoad: function () {
    this._seq = 0;
    this.reload();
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

  mapOrder: function (raw) {
    const status = Number(raw.status);
    let cls = 'st-gray';
    if (status === 0) cls = 'st-wait';
    else if (status === 1) cls = 'st-paid';
    else if (status === 2) cls = 'st-ship';
    else if (status === 3) cls = 'st-done';
    return {
      orderSn: raw.orderSn || '',
      status: status,
      statusName: raw.statusName || '',
      statusCls: cls,
      typeLabel: raw.type === 'product' ? '直购' : raw.type === 'sample' ? '寄样' : '订单',
      amountText: fmt.formatMoney(raw.amount),
      title: raw.title || '订单',
      shipAddress: raw.shipAddress || '',
      dateText: fmt.formatTime(raw.inputtime || raw.payTime),
      payText: raw.payTime ? fmt.formatTime(raw.payTime) : ''
    };
  },

  buildParams: function (page) {
    const params = { page: page, pageSize: 10 };
    if (this.data.status !== '') {
      params.status = Number(this.data.status);
    }
    return params;
  },

  reload: function () {
    const self = this;
    const seq = ++this._seq;
    this.setData({
      items: [],
      total: 0,
      page: 1,
      hasMore: false,
      loading: true,
      loadingMore: false,
      error: '',
      needBind: false
    });
    return api
      .orderList(this.buildParams(1))
      .then(function (body) {
        if (seq !== self._seq) {
          return;
        }
        const d = body.data || {};
        const list = (d.list || []).map(function (raw) {
          return self.mapOrder(raw);
        });
        const p = d.pagination || {};
        self.setData({
          items: list,
          total: p.total || 0,
          page: 1,
          hasMore: !!p.hasMore,
          loading: false
        });
      })
      .catch(function (err) {
        if (seq !== self._seq) {
          return;
        }
        req.reportTrace(err);
        if (err && err.code === 40400) {
          const msg = err.msg || '';
          if (msg.indexOf('会员') !== -1 || msg.indexOf('授权') !== -1 || msg.indexOf('手机号') !== -1) {
            self.setData({ loading: false, needBind: true });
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
      .orderList(this.buildParams(next))
      .then(function (body) {
        if (seq !== self._seq) {
          return;
        }
        const d = body.data || {};
        const list = (d.list || []).map(function (raw) {
          return self.mapOrder(raw);
        });
        const p = d.pagination || {};
        self.setData({
          items: self.data.items.concat(list),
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
    const v = e.currentTarget.dataset.value;
    if (v === this.data.status) {
      return;
    }
    this.setData({ status: v });
    this.reload();
  },

  tapOrder: function (e) {
    const idx = Number(e.currentTarget.dataset.index);
    const item = this.data.items[idx];
    if (!item) {
      return;
    }
    wx.showLoading({ title: '查询中' });
    api
      .orderStatus({ orderSn: item.orderSn })
      .then(function (body) {
        wx.hideLoading();
        const d = body.data || {};
        const lines = [
          '订单号：' + (d.orderSn || item.orderSn),
          '状态：' + (d.statusName || item.statusName),
          '金额：¥' + fmt.formatMoney(d.amount != null ? d.amount : item.amountText),
          d.payTime ? '支付时间：' + fmt.formatTime(d.payTime) : '',
          d.shipCompany || d.shipNo ? '物流：' + (d.shipCompany || '') + ' ' + (d.shipNo || '') : '',
          item.shipAddress ? '收货地址：' + item.shipAddress : ''
        ].filter(function (s) {
          return !!s;
        });
        wx.showModal({
          title: '订单详情',
          content: lines.join('\n'),
          confirmText: '联系客服',
          cancelText: '关闭',
          success: function (res) {
            if (res.confirm) {
              nav.callTel();
            }
          }
        });
      })
      .catch(function (err) {
        wx.hideLoading();
        req.reportTrace(err);
        wx.showToast({ title: req.friendlyError(err), icon: 'none' });
      });
  },

  goHome: function () {
    wx.switchTab({ url: '/pages/index/index' });
  },

  goProducts: function () {
    wx.switchTab({ url: '/pages/product/list' });
  },

  goProfile: function () {
    wx.switchTab({ url: '/pages/profile/index' });
  },

  callTel: function () {
    nav.callTel();
  },

  retry: function () {
    this.reload();
  }
});
