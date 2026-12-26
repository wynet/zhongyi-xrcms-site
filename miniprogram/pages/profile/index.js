const api = require('../../utils/api');
const appConfig = require('../../utils/appConfig');
const fmt = require('../../utils/format');
const nav = require('../../utils/nav');
const req = require('../../utils/request');

Page({
  data: {
    loading: true,
    error: '',
    needBind: false,
    profile: null,
    initial: '中',
    stats: [],
    labels: [],
    formTotal: -1,
    binding: false,
    site: {}
  },

  onShow: function () {
    this.syncTab(3);
    this.syncSite();
    this.load(this.data.profile);
  },

  onPullDownRefresh: function () {
    this.syncSite(true);
    this.load(this.data.profile).then(
      function () {
        wx.stopPullDownRefresh();
      },
      function () {
        wx.stopPullDownRefresh();
      }
    );
  },

  syncTab: function (index) {
    if (typeof this.getTabBar === 'function' && this.getTabBar()) {
      this.getTabBar().setData({ selected: index });
    }
  },

  syncSite: function (force) {
    const self = this;
    return appConfig.loadConfig({ force: !!force }).then(function (ac) {
      self.setData({ site: ac.site });
      return ac;
    });
  },

  load: function (hasProfile) {
    const self = this;
    if (!hasProfile) {
      this.setData({ loading: true, error: '', needBind: false });
    }
    return api
      .memberProfile()
      .then(function (body) {
        const d = body.data || {};
        const name = d.name || '客户';
        const stats = [
          { num: String(d.orderCount || 0), label: '下单次数' },
          { num: '¥' + fmt.formatMoney(d.totalAmount || 0), label: '累计金额' },
          { num: String(d.formCount || 0), label: '寄样记录' },
          { num: d.lastOrderTime ? fmt.formatDateShort(d.lastOrderTime) : '—', label: '最近下单' }
        ];
        self.setData({
          loading: false,
          error: '',
          needBind: false,
          profile: {
            memberId: d.memberId || 0,
            name: name,
            phoneMasked: d.phoneMasked || '',
            rfmLayer: d.rfmLayer || ''
          },
          initial: name.charAt(0),
          stats: stats,
          labels: Array.isArray(d.labels) ? d.labels : []
        });
        self.loadFormCount(!!hasProfile);
      })
      .catch(function (err) {
        req.reportTrace(err);
        if (err && err.code === 40400) {
          self.setData({
            loading: false,
            needBind: true,
            error: '',
            profile: null
          });
          return;
        }
        if (!hasProfile) {
          self.setData({ loading: false, error: req.friendlyError(err) });
        } else {
          wx.showToast({ title: req.friendlyError(err), icon: 'none' });
        }
      });
  },

  retry: function () {
    this.load(null);
  },

  // 寄样/报价记录数以 form/list 为准（含登录会员 uid 下的全部提交，不只按手机号归并）
  loadFormCount: function (keepOnFail) {
    const self = this;
    api
      .formList({ page: 1, pageSize: 1 })
      .then(function (body) {
        const p = (body && body.data && body.data.pagination) || {};
        const total = Number(p.total || 0);
        const stats = (self.data.stats || []).map(function (s) {
          if (s.label === '寄样记录') {
            return { num: String(total), label: s.label };
          }
          return s;
        });
        self.setData({ formTotal: total, stats: stats });
      })
      .catch(function () {
        if (!keepOnFail) {
          self.setData({ formTotal: -1 });
        }
      });
  },

  bindPhone: function (e) {
    const self = this;
    const code = e.detail && e.detail.code;
    if (!code) {
      wx.showToast({ title: '已取消授权', icon: 'none' });
      return;
    }
    this.setData({ binding: true });
    api
      .userPhone({ phoneCode: code })
      .then(
        function (body) {
          const d = (body && body.data) || {};
          self.setData({ binding: false });
          if (!Number(d.memberId)) {
            // 后端未返回有效会员 ID 时不能提示成功，否则页面会停在未建档态且用户不知原因
            wx.showToast({ title: '会员绑定异常，请稍后重试或联系客服', icon: 'none' });
            return;
          }
          wx.showToast({ title: '手机号已授权', icon: 'success' });
          self.load(null);
        },
        function (err) {
          req.reportTrace(err);
          self.setData({ binding: false });
          wx.showToast({ title: req.friendlyError(err), icon: 'none' });
        }
      );
  },

  goOrders: function () {
    wx.navigateTo({ url: '/packageOrder/pages/user/orders' });
  },

  goRecords: function () {
    wx.navigateTo({ url: '/packageForm/pages/records/index' });
  },

  goAddresses: function () {
    wx.navigateTo({ url: '/pages/address/list' });
  },

  goFaq: function () {
    wx.switchTab({ url: '/pages/faq/list' });
  },

  goDownloads: function () {
    const app = getApp();
    app.globalData.faqQuery = { tab: 'download' };
    wx.switchTab({ url: '/pages/faq/list' });
  },

  callTel: function () {
    nav.callTel();
  },

  showPrivacy: function () {
    wx.showModal({
      title: '隐私政策',
      content:
        '我们仅收集您主动提交的联系人、手机号与收货地址，用于业务联系、寄样与订单履约；会员中心手机号仅脱敏展示，完整手机号、openid 与登录凭证不会下发到客户端或用于其他用途。',
      showCancel: false,
      confirmText: '我知道了'
    });
  },

  goHome: function () {
    wx.switchTab({ url: '/pages/index/index' });
  }
});
