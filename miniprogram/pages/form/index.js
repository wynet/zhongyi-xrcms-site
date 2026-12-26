const cfg = require('../../config/index');
const api = require('../../utils/api');
const fmt = require('../../utils/format');
const nav = require('../../utils/nav');
const req = require('../../utils/request');
const contact = require('../../utils/contact');
const formPay = require('../../utils/formPay');
const track = require('../../utils/track').track;

Page({
  data: {
    type: 'quote',
    isSample: false,
    pageTitle: '申请报价',
    products: [{ label: '手动填写 / 暂不指定', value: '__manual__' }],
    productIndex: 0,
    showManual: false,
    modelInput: '',
    modelValue: '',
    name: '',
    phone: '',
    region: [],
    regionText: '',
    detailAddr: '',
    remark: '',
    sourcePage: 'mp:form',
    canChooseAddr: false,
    submitting: false,
    errorMsg: '',
    done: false,
    doneLeadId: 0,
    doneDup: false,
    doneFee: 0,
    donePayStatus: 0,
    doneFeeText: '0.00',
    doneTitle: '提交成功',
    doneDesc: '',
    isFeePending: false,
    isFeePaid: false,
    paying: false,
    payConfirming: false,
    payError: ''
  },

  onLoad: function (options) {
    const type = options.type === 'sample' ? 'sample' : 'quote';
    const model = options.model ? decodeURIComponent(options.model) : '';
    const source = options.source ? decodeURIComponent(options.source) : 'mp:form';
    this._clientRequestId = fmt.uuid();
    this.setData({
      type: type,
      isSample: type === 'sample',
      pageTitle: type === 'sample' ? '申请寄样' : '申请报价',
      modelInput: model,
      modelValue: model,
      showManual: !!model,
      sourcePage: source,
      canChooseAddr: typeof wx.chooseAddress === 'function'
    });
    wx.setNavigationBarTitle({ title: type === 'sample' ? '申请寄样' : '申请报价' });
    this.restoreContact();
    this.loadProducts(model);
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
    const patch = { errorMsg: '' };
    if (picked.name) patch.name = picked.name;
    if (picked.phone) patch.phone = picked.phone;
    const region = [picked.province, picked.city, picked.district].filter(Boolean);
    if (region.length) {
      patch.region = region;
      patch.regionText = region.join(' / ');
    }
    if (picked.detail !== undefined) patch.detailAddr = picked.detail || '';
    this.setData(patch);
  },

  restoreContact: function () {
    const c = contact.readContact();
    const patch = {};
    if (c.name) patch.name = c.name;
    if (c.phone) patch.phone = c.phone;
    if (this.data.isSample) {
      if (Array.isArray(c.region) && c.region.length) {
        patch.region = c.region.slice(0);
        patch.regionText = c.regionText || c.region.join(' / ');
      }
      if (c.detailAddr) patch.detailAddr = c.detailAddr;
    }
    if (Object.keys(patch).length) {
      this.setData(patch);
    }
    if (!this.data.name) {
      this.fillNameFromProfile();
    }
  },

  fillNameFromProfile: function () {
    const self = this;
    if (!req.getStoredToken()) {
      return;
    }
    api
      .memberProfile()
      .then(function (body) {
        const p = body && body.data;
        if (p && p.name && !self.data.name) {
          self.setData({ name: String(p.name).trim() });
        }
      })
      .catch(function () {});
  },

  loadProducts: function (prefill) {
    const self = this;
    api
      .productList({ page: 1, pageSize: 50, sort: 'inputtime', ord: 'desc' })
      .then(function (body) {
        const list = (body.data && body.data.list) || [];
        const opts = [{ label: '手动填写 / 暂不指定', value: '__manual__' }].concat(
          list.map(function (raw) {
            const title = raw.name || raw.model || '';
            return { label: title, value: title };
          })
        );
        let idx = 0;
        let showManual = false;
        if (prefill) {
          let found = -1;
          for (let i = 1; i < opts.length; i++) {
            if (opts[i].value === prefill) {
              found = i;
              break;
            }
          }
          if (found > 0) {
            idx = found;
          } else {
            idx = 0;
            showManual = true;
          }
        }
        self.setData({
          products: opts,
          productIndex: idx,
          showManual: showManual,
          modelInput: prefill || '',
          modelValue: prefill || ''
        });
      })
      .catch(function (err) {
        req.reportTrace(err);
        if (prefill) {
          self.setData({ productIndex: 0, showManual: true, modelInput: prefill, modelValue: prefill });
        }
      });
  },

  onNameInput: function (e) {
    this.setData({ name: e.detail.value });
  },

  onPhoneInput: function (e) {
    this.setData({ phone: e.detail.value });
  },

  onRemarkInput: function (e) {
    this.setData({ remark: e.detail.value });
  },

  onModelInput: function (e) {
    this.setData({ modelInput: e.detail.value, modelValue: e.detail.value });
  },

  onProductChange: function (e) {
    const idx = Number(e.detail.value);
    const opt = this.data.products[idx];
    if (!opt) {
      return;
    }
    if (idx === 0) {
      this.setData({
        productIndex: 0,
        showManual: true,
        modelValue: (this.data.modelInput || '').trim()
      });
    } else {
      this.setData({
        productIndex: idx,
        showManual: false,
        modelValue: opt.value
      });
    }
  },

  onRegionChange: function (e) {
    const region = e.detail.value || [];
    this.setData({ region: region, regionText: region.join(' / ') });
  },

  onDetailAddrInput: function (e) {
    this.setData({ detailAddr: e.detail.value });
  },

  importAddress: function () {
    const self = this;
    wx.chooseAddress({
      success: function (res) {
        const region = [res.provinceName, res.cityName, res.countyName].filter(Boolean);
        const detailAddr = res.detailInfo || '';
        const patch = {
          region: region,
          regionText: region.join(' / '),
          detailAddr: detailAddr
        };
        if (res.userName) {
          patch.name = res.userName;
        }
        if (res.telNumber) {
          patch.phone = res.telNumber;
        }
        self.setData(patch);
        contact.saveContact({
          name: patch.name || self.data.name,
          phone: patch.phone || self.data.phone,
          region: region,
          regionText: patch.regionText,
          detailAddr: detailAddr,
          full: region.join('') + detailAddr
        });
      },
      fail: function (err) {
        const msg = (err && err.errMsg) || '';
        if (msg.indexOf('cancel') !== -1) {
          return;
        }
        wx.showToast({ title: '未获取到微信地址，可手动填写', icon: 'none' });
      }
    });
  },

  currentModel: function () {
    if (this.data.showManual) {
      return (this.data.modelInput || '').trim();
    }
    if (this.data.productIndex > 0 && this.data.products[this.data.productIndex]) {
      return this.data.products[this.data.productIndex].value;
    }
    return '';
  },

  showError: function (msg) {
    this.setData({ errorMsg: msg });
  },

  onSubmit: function () {
    const self = this;
    if (this.data.submitting) {
      return;
    }
    const name = (this.data.name || '').trim();
    const phone = (this.data.phone || '').trim();
    this.setData({ errorMsg: '' });
    if (!name) {
      this.showError('请填写联系人姓名');
      return;
    }
    if (!/^1[3-9]\d{9}$/.test(phone)) {
      this.showError('请填写正确的手机号');
      return;
    }
    let shipAddress = '';
    if (this.data.isSample) {
      if (!this.data.regionText) {
        this.showError('请选择收货地区');
        return;
      }
      const detail = (this.data.detailAddr || '').trim();
      if (!detail) {
        this.showError('请填写详细地址');
        return;
      }
      shipAddress = this.data.region.join('/') + '/' + detail;
    }
    const productModel = this.currentModel();
    const body = {
      formType: this.data.type,
      clientRequestId: this._clientRequestId,
      name: name,
      phone: phone,
      productModel: productModel,
      shipAddress: shipAddress,
      remark: (this.data.remark || '').trim(),
      sourcePage: this.data.sourcePage || 'mp:form'
    };
    const contactPatch = { name: name, phone: phone };
    if (this.data.isSample) {
      contactPatch.region = this.data.region;
      contactPatch.regionText = this.data.regionText;
      contactPatch.detailAddr = this.data.detailAddr;
    }
    contact.saveContact(contactPatch);
    this.setData({ submitting: true });
    api
      .formSubmit(body)
      .then(function (res) {
        const d = res.data || {};
        track('form_submit', productModel || name);
        self.setData(
          {
            submitting: false,
            done: true,
            doneLeadId: d.leadId || 0,
            doneDup: !!d.duplicated,
            doneFee: Number(d.fee || 0),
            donePayStatus: Number(d.payStatus || 0),
            paying: false,
            payConfirming: false,
            payError: ''
          },
          function () {
            self.syncDoneView();
          }
        );
      })
      .catch(function (err) {
        req.reportTrace(err);
        self.setData({ submitting: false });
        if (err && err.code === 43001) {
          self._clientRequestId = fmt.uuid();
        }
        self.showError(req.friendlyError(err));
      });
  },

  /** 根据寄样邮费状态刷新成功态文案与按钮 */
  syncDoneView: function (extra, cb) {
    const d = this.data;
    const fee = Number(d.doneFee || 0);
    const ps = Number(d.donePayStatus || 0);
    const pending = !!(d.done && d.isSample && fee > 0 && ps === 1);
    const paid = !!(d.done && d.isSample && fee > 0 && ps === 2);
    let title = '提交成功';
    let desc = '';
    if (d.isSample) {
      if (paid) {
        title = '邮费已支付';
        desc = '寄样邮费已支付，业务专员将尽快为您安排寄样';
      } else if (pending) {
        title = '请支付寄样邮费';
        desc = '支付寄样邮费后，业务专员将尽快为您安排寄样';
      } else {
        desc = '寄样申请已收到，业务专员将尽快与您确认地址与寄样安排';
      }
    } else {
      desc = d.doneDup ? '该申请此前已提交，我们已收到您的需求' : '报价申请已收到，业务人员将尽快与您联系';
    }
    const patch = Object.assign(
      {
        isFeePending: pending,
        isFeePaid: paid,
        doneTitle: title,
        doneDesc: desc,
        doneFeeText: fmt.formatMoney(fee)
      },
      extra || {}
    );
    this.setData(patch, cb);
  },

  onPayFee: function () {
    const self = this;
    if (this.data.paying || !this.data.doneLeadId) {
      return;
    }
    if (this.data.payConfirming) {
      this.setData({ paying: true, payError: '' });
      formPay
        .fetchFormStatus(this.data.doneLeadId, this._clientRequestId)
        .then(function (d) {
          if (Number(d.payStatus) === 2) {
            self.setData({ donePayStatus: 2, payConfirming: false }, function () {
              self.syncDoneView({ paying: false }, function () {
                wx.showToast({ title: '邮费已支付', icon: 'success' });
              });
            });
          } else {
            self.setData({ paying: false });
            wx.showToast({ title: '暂未确认到支付结果，请稍后重试', icon: 'none' });
          }
        })
        .catch(function (err) {
          req.reportTrace(err);
          self.setData({ paying: false, payError: req.friendlyError(err) });
        });
      return;
    }
    this.setData({ paying: true, payError: '' });
    formPay
      .payLeadFee(this.data.doneLeadId, this._clientRequestId)
      .then(function (r) {
        if (r && r.paid) {
          self.setData({ donePayStatus: 2, payConfirming: false }, function () {
            self.syncDoneView({ paying: false }, function () {
              track('form_fee_paid', 'lead:' + self.data.doneLeadId);
              wx.showToast({ title: '邮费已支付', icon: 'success' });
            });
          });
          return;
        }
        if (r && r.cancelled) {
          self.setData({ paying: false });
          wx.showToast({ title: '已取消支付', icon: 'none' });
          return;
        }
        if (r && r.confirming) {
          self.setData({ paying: false, payConfirming: true });
          wx.showToast({ title: '支付确认中，请稍后刷新', icon: 'none' });
          return;
        }
        self.setData({ paying: false });
      })
      .catch(function (err) {
        req.reportTrace(err);
        self.setData({ paying: false, payError: req.friendlyError(err) });
      });
  },

  resetForm: function () {
    this._clientRequestId = fmt.uuid();
    this.setData({
      done: false,
      doneLeadId: 0,
      doneDup: false,
      doneFee: 0,
      donePayStatus: 0,
      doneFeeText: '0.00',
      doneTitle: '提交成功',
      doneDesc: '',
      isFeePending: false,
      isFeePaid: false,
      paying: false,
      payConfirming: false,
      payError: '',
      errorMsg: '',
      remark: ''
    });
  },

  goHome: function () {
    wx.switchTab({ url: '/pages/index/index' });
  },

  goRecords: function () {
    wx.navigateTo({ url: '/packageForm/pages/records/index' });
  },

  callTel: function () {
    nav.callTel();
  }
});
