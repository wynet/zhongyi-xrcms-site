const cfg = require('../../../config/index');
const api = require('../../../utils/api');
const fmt = require('../../../utils/format');
const nav = require('../../../utils/nav');
const req = require('../../../utils/request');
const track = require('../../../utils/track').track;
const contact = require('../../../utils/contact');

Page({
  data: {
    loading: true,
    error: '',
    blocked: false,
    product: null,
    cover: '',
    id: 0,
    num: 1,
    subtotalText: '0.00',
    address: null,
    manual: false,
    autoFilled: false,
    mName: '',
    mPhone: '',
    mAddr: '',
    submitting: false,
    submitError: '',
    needAuthPhone: false,
    binding: false,
    memberChecked: false
  },

  onLoad: function (options) {
    const id = options.id ? Number(options.id) : 0;
    const num = Math.max(1, parseInt(options.num || '1', 10) || 1);
    this._clientRequestId = fmt.uuid();
    this.setData({ id: id, num: num });
    this.restoreAddr();
    if (!id) {
      this.setData({ loading: false, error: '缺少产品参数' });
      return;
    }
    this.load();
  },

  onShow: function () {
    this.consumePickedAddress();
  },

  openAddressBook: function () {
    wx.navigateTo({ url: '/pages/address/list?select=1' });
  },

  consumePickedAddress: function () {
    let picked = null;
    try {
      picked = wx.getStorageSync('zy_pick_address');
      if (picked) wx.removeStorageSync('zy_pick_address');
    } catch (e) {}
    if (!picked || typeof picked !== 'object') return;
    const region = [picked.province, picked.city, picked.district].filter(Boolean);
    const full = picked.full || region.join('') + (picked.detail || '');
    if (!picked.name || !picked.phone || !full) return;
    const addr = { name: picked.name, phone: picked.phone, full: full };
    this.setData({
      address: addr,
      mName: addr.name,
      mPhone: addr.phone,
      mAddr: addr.full,
      manual: false,
      autoFilled: false,
      submitError: ''
    });
    contact.saveContact({
      name: addr.name,
      phone: addr.phone,
      region: region,
      regionText: region.join(' / '),
      detailAddr: picked.detail || '',
      full: full
    });
  },

  checkMember: function () {
    const self = this;
    if (this._memberTask) {
      return this._memberTask;
    }
    this._memberTask = api
      .memberProfile()
      .then(function (body) {
        const d = body && body.data;
        const need = !(d && d.memberId);
        self.setData({ needAuthPhone: need, memberChecked: true });
        return need;
      })
      .catch(function (err) {
        // 40400=尚无会员档案，需先授权手机号；其他异常不拦截下单，交由 API-06 返回
        const need = !!(err && err.code === 40400);
        self.setData({ needAuthPhone: need, memberChecked: true });
        return need;
      });
    return this._memberTask;
  },

  onGetPhone: function (e) {
    const self = this;
    if (this.data.binding) {
      return;
    }
    const code = e && e.detail && e.detail.code;
    if (!code) {
      wx.showToast({ title: '需要授权手机号后才能下单', icon: 'none' });
      return;
    }
    this.setData({ binding: true, submitError: '' });
    api
      .userPhone({ phoneCode: code })
      .then(function () {
        self._memberTask = Promise.resolve(false);
        self.setData({ binding: false, needAuthPhone: false, memberChecked: true });
        wx.showToast({ title: '手机号已授权，请继续下单', icon: 'success' });
      })
      .catch(function (err) {
        req.reportTrace(err);
        self.setData({ binding: false });
        if (err && err.code === 50101) {
          wx.showModal({
            title: '手机号授权失败',
            content: '可稍后重试，或联系业务专员协助下单。',
            confirmText: '联系客服',
            cancelText: '知道了',
            success: function (res) {
              if (res.confirm) nav.callTel();
            }
          });
          return;
        }
        wx.showToast({ title: req.friendlyError(err), icon: 'none' });
      });
  },

  restoreAddr: function () {
    const c = contact.readContact();
    const name = c.name || '';
    const phone = c.phone || '';
    let full = c.full || '';
    if (!full && Array.isArray(c.region) && c.region.length) {
      full = c.region.join('') + (c.detailAddr || '');
    }
    if (!name || !phone || !full) {
      return;
    }
    this.setData({
      address: { name: name, phone: phone, full: full },
      mName: name,
      mPhone: phone,
      mAddr: full,
      autoFilled: true
    });
  },

  load: function () {
    const self = this;
    this.setData({ loading: true, error: '', blocked: false });
    return api
      .productDetail({ id: this.data.id })
      .then(function (body) {
        const raw = body.data || {};
        const mapped = fmt.mapProduct(raw, 0);
        self.setData({
          loading: false,
          product: mapped,
          cover: fmt.coverUrl(raw.thumb, raw.id, 0),
          blocked: !mapped.payable
        });
        self.updateTotal();
        if (!mapped.payable) {
          self.checkMember();
        }
      })
      .catch(function (err) {
        req.reportTrace(err);
        self.setData({ loading: false, error: req.friendlyError(err) });
      });
  },

  updateTotal: function () {
    const p = this.data.product;
    if (!p) {
      return;
    }
    const total = (Number(p.price) || 0) * this.data.num;
    this.setData({ subtotalText: fmt.formatMoney(total) });
  },

  onMinus: function () {
    if (this.data.num <= 1) {
      return;
    }
    this.setData({ num: this.data.num - 1 });
    this.updateTotal();
  },

  onPlus: function () {
    if (this.data.num >= 99) {
      wx.showToast({ title: '单次最多购买 99 件', icon: 'none' });
      return;
    }
    this.setData({ num: this.data.num + 1 });
    this.updateTotal();
  },

  chooseAddr: function () {
    const self = this;
    wx.chooseAddress({
      success: function (res) {
        const region = [res.provinceName, res.cityName, res.countyName].filter(Boolean);
        const detailAddr = res.detailInfo || '';
        const full = region.join('') + detailAddr;
        const addr = {
          name: res.userName || '',
          phone: res.telNumber || '',
          full: full
        };
        self.setData({
          address: addr,
          mName: addr.name,
          mPhone: addr.phone,
          mAddr: addr.full,
          manual: false,
          autoFilled: false,
          submitError: ''
        });
        contact.saveContact({
          name: addr.name,
          phone: addr.phone,
          region: region,
          detailAddr: detailAddr,
          full: full
        });
      },
      fail: function (err) {
        const msg = (err && err.errMsg) || '';
        if (msg.indexOf('cancel') !== -1) {
          return;
        }
        self.setData({ manual: true });
      }
    });
  },

  toggleManual: function () {
    this.setData({ manual: !this.data.manual, submitError: '' });
  },

  onMNameInput: function (e) {
    this.setData({ mName: e.detail.value });
  },

  onMPhoneInput: function (e) {
    this.setData({ mPhone: e.detail.value });
  },

  onMAddrInput: function (e) {
    this.setData({ mAddr: e.detail.value });
  },

  currentAddr: function () {
    if (this.data.manual) {
      const name = (this.data.mName || '').trim();
      const phone = (this.data.mPhone || '').trim();
      const full = (this.data.mAddr || '').trim();
      if (!name) return { err: '请填写收货人姓名' };
      if (!/^1[3-9]\d{9}$/.test(phone)) return { err: '请填写正确的手机号' };
      if (!full) return { err: '请填写收货地址' };
      return { name: name, phone: phone, full: full };
    }
    const a = this.data.address;
    if (!a) return { err: '请选择收货地址' };
    if (!a.name) return { err: '请填写收货人姓名' };
    if (!/^1[3-9]\d{9}$/.test(a.phone)) return { err: '请填写正确的手机号' };
    if (!a.full) return { err: '请填写收货地址' };
    return a;
  },

  onSubmit: function () {
    const self = this;
    if (this.data.submitting || this.data.blocked || !this.data.product) {
      return;
    }
    if (this.data.needAuthPhone) {
      wx.showToast({ title: '请先授权手机号后再下单', icon: 'none' });
      return;
    }
    if (!this.data.memberChecked) {
      this.checkMember().then(function (need) {
        if (need) {
          wx.showToast({ title: '请先授权手机号后再下单', icon: 'none' });
          return;
        }
        self.onSubmit();
      });
      return;
    }
    const a = this.currentAddr();
    if (a.err) {
      this.setData({ submitError: a.err });
      return;
    }
    const p = this.data.product;
    contact.saveContact({ name: a.name, phone: a.phone, full: a.full });
    this.setData({ submitting: true, submitError: '' });
    api
      .orderCreate({
        clientRequestId: this._clientRequestId,
        productId: p.id,
        num: this.data.num,
        contactName: a.name,
        contactPhone: a.phone,
        shipAddress: a.full
      })
      .then(function (res) {
        const d = res.data || {};
        const app = getApp();
        const orderSn = d.orderSn || '';
        const title = (p.code ? p.code + ' ' : '') + p.title;
        const amount = d.amount != null ? d.amount : (Number(p.price) || 0) * self.data.num;
        self.setData({ submitting: false });
        if (!orderSn) {
          self.setData({ submitError: '订单创建异常，请稍后重试' });
          return;
        }
        track('order_create', orderSn);
        app.globalData.pendingPay = {
          orderSn: orderSn,
          amount: amount,
          payParams: d.payParams || null,
          title: title,
          num: self.data.num
        };
        if (d.payParams) {
          wx.navigateTo({
            url: '/packageOrder/pages/pay/cashier?orderSn=' + encodeURIComponent(orderSn)
          });
          return;
        }
        // 幂等命中已支付/已取消等非待支付单：直接去结果页核对服务端状态
        app.globalData.lastOrder = { orderSn: orderSn, amount: amount, title: title, num: self.data.num };
        wx.redirectTo({
          url: '/packageOrder/pages/pay/result?orderSn=' + encodeURIComponent(orderSn)
        });
      })
      .catch(function (err) {
        req.reportTrace(err);
        if (err && err.code === 43001) {
          self._clientRequestId = fmt.uuid();
        }
        self.setData({ submitting: false, submitError: req.friendlyError(err) });
      });
  },

  goQuote: function () {
    nav.toForm('quote', this.data.product ? this.data.product.rawTitle : '', 'mp:order-confirm');
  },

  goSample: function () {
    nav.toForm('sample', this.data.product ? this.data.product.rawTitle : '', 'mp:order-confirm');
  },

  goHome: function () {
    wx.switchTab({ url: '/pages/index/index' });
  },

  callTel: function () {
    nav.callTel();
  },

  retry: function () {
    this.load();
  }
});
