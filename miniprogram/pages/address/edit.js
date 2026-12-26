const api = require('../../utils/api');
const req = require('../../utils/request');

Page({
  data: {
    id: 0,
    loading: false,
    loadError: '',
    name: '',
    phone: '',
    region: [],
    regionText: '',
    detail: '',
    isDefault: false,
    saving: false,
    errorMsg: '',
    canChoose: false
  },

  onLoad: function (options) {
    const id = Number((options && options.id) || 0) || 0;
    this.setData({
      id: id,
      canChoose: typeof wx.chooseAddress === 'function'
    });
    if (id > 0) {
      this.loadOne();
    }
  },

  loadOne: function () {
    const self = this;
    this.setData({ loading: true, loadError: '' });
    return api
      .addressList()
      .then(function (body) {
        const list = (body && body.data && body.data.list) || [];
        const hit = list.find(function (x) {
          return Number(x.id) === Number(self.data.id);
        });
        if (!hit) {
          self.setData({ loading: false, loadError: '地址不存在或已删除' });
          return;
        }
        self.setData({ loading: false });
        self.fill(hit);
      })
      .catch(function (err) {
        req.reportTrace(err);
        if (err && err.code === 40400) {
          self.setData({ loading: false, loadError: '请先在「我的」完成手机号授权' });
          return;
        }
        self.setData({ loading: false, loadError: req.friendlyError(err) });
      });
  },

  reload: function () {
    if (Number(this.data.id) > 0) {
      this.loadOne();
    }
  },

  fill: function (a) {
    const region = [a.province, a.city, a.district].filter(Boolean);
    this.setData({
      name: a.name || '',
      phone: a.phone || '',
      region: region,
      regionText: region.join(' / '),
      detail: a.detail || '',
      isDefault: !!Number(a.isDefault),
      errorMsg: ''
    });
  },

  importWx: function () {
    const self = this;
    if (typeof wx.chooseAddress !== 'function') return;
    wx.chooseAddress({
      success: function (res) {
        const region = [res.provinceName, res.cityName, res.countyName].filter(Boolean);
        const patch = { errorMsg: '' };
        if (res.userName) patch.name = res.userName;
        if (res.telNumber) patch.phone = res.telNumber;
        if (region.length) {
          patch.region = region;
          patch.regionText = region.join(' / ');
        }
        if (res.detailInfo !== undefined) patch.detail = res.detailInfo || '';
        self.setData(patch);
      },
      fail: function (err) {
        const msg = (err && err.errMsg) || '';
        if (msg.indexOf('cancel') !== -1) return;
        wx.showToast({ title: '未获取到微信地址，请手动填写', icon: 'none' });
      }
    });
  },

  onNameInput: function (e) {
    this.setData({ name: e.detail.value });
  },

  onPhoneInput: function (e) {
    this.setData({ phone: e.detail.value });
  },

  onRegionChange: function (e) {
    const v = (e.detail && e.detail.value) || [];
    this.setData({
      region: v,
      regionText: v.join(' / '),
      errorMsg: ''
    });
  },

  onDetailInput: function (e) {
    this.setData({ detail: e.detail.value });
  },

  onDefaultChange: function (e) {
    this.setData({ isDefault: !!(e.detail && e.detail.value) });
  },

  onSave: function () {
    const self = this;
    if (self.data.saving) return;
    const name = (self.data.name || '').trim();
    const phone = (self.data.phone || '').trim();
    const region = Array.isArray(self.data.region) ? self.data.region : [];
    const detail = (self.data.detail || '').trim();
    self.setData({ errorMsg: '' });

    if (name.length < 2 || name.length > 20) {
      self.setData({ errorMsg: '请填写收货人姓名（2-20 字）' });
      return;
    }
    if (!/^1[3-9]\d{9}$/.test(phone)) {
      self.setData({ errorMsg: '请填写正确的手机号' });
      return;
    }
    if (region.length < 3 || !region[0] || !region[1] || !region[2]) {
      self.setData({ errorMsg: '请选择完整的省市区' });
      return;
    }
    if (detail.length < 2 || detail.length > 150) {
      self.setData({ errorMsg: '请填写详细地址（2-150 字）' });
      return;
    }
    if ((region.join('') + detail).length > 255) {
      self.setData({ errorMsg: '地址过长（合计不超过 255 字）' });
      return;
    }

    const body = {
      id: Number(self.data.id) || 0,
      name: name,
      phone: phone,
      province: region[0],
      city: region[1],
      district: region[2],
      detail: detail,
      isDefault: self.data.isDefault ? 1 : 0
    };
    self.setData({ saving: true });
    api
      .addressSave(body)
      .then(function () {
        self.setData({ saving: false });
        wx.showToast({ title: '已保存', icon: 'success' });
        setTimeout(function () {
          wx.navigateBack();
        }, 500);
      })
      .catch(function (err) {
        req.reportTrace(err);
        self.setData({
          saving: false,
          errorMsg: err && err.code === 40400 ? '地址不存在或已删除' : req.friendlyError(err)
        });
      });
  }
});
