const fmt = require('../../../utils/format');
const nav = require('../../../utils/nav');

Page({
  data: {
    ready: false,
    orderSn: '',
    title: '',
    amountText: '0.00',
    paying: false
  },

  onLoad: function (options) {
    const app = getApp();
    const pp = app.globalData.pendingPay;
    const orderSn = options.orderSn ? decodeURIComponent(options.orderSn) : pp ? pp.orderSn : '';
    if (!pp || !orderSn || (pp.orderSn && pp.orderSn !== orderSn)) {
      this.setData({ ready: false, orderSn: orderSn });
      return;
    }
    this.setData({
      ready: true,
      orderSn: pp.orderSn,
      title: pp.title || '',
      amountText: fmt.formatMoney(pp.amount)
    });
    this._pending = pp;
  },

  onPay: function () {
    const self = this;
    const pp = this._pending;
    if (!pp || this.data.paying) {
      return;
    }
    if (!pp.payParams) {
      wx.showModal({
        title: '在线支付暂未开放',
        content: '订单已生成，可联系业务专员完成支付或申请报价 / 寄样。',
        confirmText: '联系客服',
        cancelText: '稍后处理',
        success: function (res) {
          if (res.confirm) {
            nav.callTel();
          }
        }
      });
      return;
    }
    const pay = pp.payParams;
    this.setData({ paying: true });
    wx.requestPayment({
      timeStamp: String(pay.timeStamp || ''),
      nonceStr: pay.nonceStr || '',
      package: pay.package || '',
      signType: pay.signType || 'RSA',
      paySign: pay.paySign || '',
      success: function () {
        // wx.requestPayment success 仅作 UI 反馈，真实结果以 API-07 轮询为准
        const app = getApp();
        app.globalData.lastOrder = {
          orderSn: pp.orderSn,
          amount: pp.amount,
          title: pp.title,
          num: pp.num
        };
        self.setData({ paying: false });
        wx.redirectTo({
          url: '/packageOrder/pages/pay/result?orderSn=' + encodeURIComponent(pp.orderSn)
        });
      },
      fail: function (err) {
        self.setData({ paying: false });
        const msg = (err && err.errMsg) || '';
        if (msg.indexOf('cancel') === -1) {
          wx.showToast({ title: '支付未完成，可重试或联系客服', icon: 'none' });
        }
      }
    });
  },

  goHome: function () {
    wx.switchTab({ url: '/pages/index/index' });
  },

  goOrders: function () {
    wx.redirectTo({ url: '/packageOrder/pages/user/orders' });
  },

  callTel: function () {
    nav.callTel();
  }
});
