const api = require('../../utils/api');
const req = require('../../utils/request');

Page({
  data: {
    loading: true,
    error: '',
    needBind: false,
    list: [],
    selectMode: false
  },

  onLoad: function (options) {
    this._loaded = false;
    this._shown = false;
    this._busy = false;
    this.setData({ selectMode: String((options && options.select) || '') === '1' });
    this.load();
  },

  onShow: function () {
    // 首次进入 onShow 紧跟 onLoad，不重复请求；从新增/编辑页返回时刷新
    if (this._shown) {
      this.load(false);
    }
    this._shown = true;
  },

  onPullDownRefresh: function () {
    const self = this;
    this.load(false).then(
      function () {
        wx.stopPullDownRefresh();
      },
      function () {
        wx.stopPullDownRefresh();
      }
    );
  },

  load: function (showLoading) {
    const self = this;
    if (showLoading !== false && !self._loaded) {
      self.setData({ loading: true });
    }
    self.setData({ error: '', needBind: false });
    return api
      .addressList()
      .then(function (body) {
        const list = (body && body.data && body.data.list) || [];
        self._loaded = true;
        self.setData({ loading: false, list: list });
      })
      .catch(function (err) {
        req.reportTrace(err);
        self._loaded = true;
        if (err && err.code === 40400) {
          self.setData({ loading: false, needBind: true, list: [] });
          return;
        }
        self.setData({ loading: false, error: req.friendlyError(err) });
      });
  },

  retry: function () {
    this.load(false);
  },

  goProfile: function () {
    wx.reLaunch({ url: '/pages/profile/index' });
  },

  add: function () {
    wx.navigateTo({ url: '/pages/address/edit' });
  },

  edit: function (e) {
    const id = Number(e.currentTarget.dataset.id || 0);
    if (!id) return;
    wx.navigateTo({ url: '/pages/address/edit?id=' + id });
  },

  setDefault: function (e) {
    const self = this;
    const id = Number(e.currentTarget.dataset.id || 0);
    const hit = (self.data.list || []).find(function (x) {
      return Number(x.id) === id;
    });
    if (!hit || hit.isDefault || self._busy) return;
    self._busy = true;
    api
      .addressSetDefault({ id: id })
      .then(function () {
        self._busy = false;
        wx.showToast({ title: '已设为默认', icon: 'success' });
        self.load(false);
      })
      .catch(function (err) {
        req.reportTrace(err);
        self._busy = false;
        wx.showToast({
          title: err && err.code === 40400 ? '地址不存在或已删除' : req.friendlyError(err),
          icon: 'none'
        });
        self.load(false);
      });
  },

  remove: function (e) {
    const self = this;
    const id = Number(e.currentTarget.dataset.id || 0);
    const hit = (self.data.list || []).find(function (x) {
      return Number(x.id) === id;
    });
    if (!hit || self._busy) return;
    wx.showModal({
      title: '删除地址',
      content: '确定删除「' + hit.name + '」的收货地址？',
      confirmColor: '#d4380d',
      success: function (res) {
        if (!res.confirm || self._busy) return;
        self._busy = true;
        api
          .addressDelete({ id: id })
          .then(function () {
            self._busy = false;
            wx.showToast({ title: '已删除', icon: 'success' });
            self.load(false);
          })
          .catch(function (err) {
            req.reportTrace(err);
            self._busy = false;
            wx.showToast({
              title: err && err.code === 40400 ? '地址不存在或已删除' : req.friendlyError(err),
              icon: 'none'
            });
            self.load(false);
          });
      }
    });
  },

  onPick: function (e) {
    if (!this.data.selectMode) return;
    const id = Number(e.currentTarget.dataset.id || 0);
    const hit = (this.data.list || []).find(function (x) {
      return Number(x.id) === id;
    });
    if (!hit) return;
    try {
      wx.setStorageSync('zy_pick_address', hit);
    } catch (err) {}
    wx.navigateBack();
  }
});
