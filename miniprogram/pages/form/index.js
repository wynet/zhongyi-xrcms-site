const cfg = require('../../config/index');
const api = require('../../utils/api');
const fmt = require('../../utils/format');
const nav = require('../../utils/nav');
const req = require('../../utils/request');
const contact = require('../../utils/contact');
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
    doneDup: false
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
        self.setData({
          submitting: false,
          done: true,
          doneLeadId: d.leadId || 0,
          doneDup: !!d.duplicated
        });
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

  resetForm: function () {
    this._clientRequestId = fmt.uuid();
    this.setData({
      done: false,
      doneLeadId: 0,
      doneDup: false,
      errorMsg: '',
      remark: ''
    });
  },

  goHome: function () {
    wx.switchTab({ url: '/pages/index/index' });
  },

  callTel: function () {
    nav.callTel();
  }
});
