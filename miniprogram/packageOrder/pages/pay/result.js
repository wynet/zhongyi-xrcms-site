const api = require('../../../utils/api');
const fmt = require('../../../utils/format');
const nav = require('../../../utils/nav');
const req = require('../../../utils/request');

Page({
  data: {
    orderSn: '',
    title: '',
    amountText: '0.00',
    hasAmount: false,
    state: 'confirming',
    statusName: '',
    hint: ''
  },

  onLoad: function (options) {
    const app = getApp();
    const info = app.globalData.lastOrder || app.globalData.pendingPay || null;
    const orderSn = options.orderSn ? decodeURIComponent(options.orderSn) : info ? info.orderSn : '';
    if (!orderSn) {
      this.setData({ state: 'invalid', orderSn: '' });
      return;
    }
    this._info = info && info.orderSn === orderSn ? info : null;
    this.setData({
      orderSn: orderSn,
      title: this._info ? this._info.title || '' : '',
      amountText: this._info ? fmt.formatMoney(this._info.amount) : '0.00',
      hasAmount: !!this._info
    });
    this.startPoll();
  },

  onUnload: function () {
    if (this._timer) {
      clearTimeout(this._timer);
      this._timer = null;
    }
  },

  startPoll: function () {
    const self = this;
    this._tries = 0;
    this.setData({ state: 'confirming', statusName: '', hint: '' });
    this.pollOnce();
  },

  pollOnce: function () {
    const self = this;
    const tries = ++this._tries;
    api
      .orderStatus({ orderSn: this.data.orderSn })
      .then(function (body) {
        const d = body.data || {};
        const st = Number(d.status);
        const patch = {
          statusName: d.statusName || '',
          amountText: d.amount != null ? fmt.formatMoney(d.amount) : self.data.amountText,
          hasAmount: d.amount != null ? true : self.data.hasAmount
        };
        if (st === 1 || st === 2 || st === 3) {
          self.setData(Object.assign(patch, { state: 'success' }));
          return;
        }
        if (st === 4) {
          self.setData(Object.assign(patch, { state: 'refunded' }));
          return;
        }
        if (st === 5) {
          self.setData(Object.assign(patch, { state: 'closed' }));
          return;
        }
        if (tries < 3) {
          self._timer = setTimeout(function () {
            self.pollOnce();
          }, 2000);
        } else {
          self.setData(
            Object.assign(patch, {
              state: 'pending',
              hint: '支付结果确认中，稍后可在「我的订单」查看最新状态'
            })
          );
        }
      })
      .catch(function (err) {
        req.reportTrace(err);
        if (tries < 3) {
          self._timer = setTimeout(function () {
            self.pollOnce();
          }, 2000);
        } else {
          self.setData({
            state: 'pending',
            hint: '暂时未能确认支付结果，可稍后在「我的订单」查看'
          });
        }
      });
  },

  recheck: function () {
    this.startPoll();
  },

  goOrders: function () {
    wx.redirectTo({ url: '/packageOrder/pages/user/orders' });
  },

  goHome: function () {
    wx.switchTab({ url: '/pages/index/index' });
  },

  callTel: function () {
    nav.callTel();
  }
});
