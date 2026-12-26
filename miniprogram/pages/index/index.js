const api = require('../../utils/api');
const appConfig = require('../../utils/appConfig');
const fmt = require('../../utils/format');
const nav = require('../../utils/nav');
const req = require('../../utils/request');
const track = require('../../utils/track').track;
const initialConfig = appConfig.getConfig();

Page({
  data: {
    heroSlides: [
      {
        key: 's1',
        kicker: '表面处理化学品 · 一站式供应商',
        h1a: '特调定制',
        h1b: '极速出样',
        p: '由美国 Brady 化学博士主持研发，2013 年创立于深圳；三大系列 300+ 涂镀添加剂，环保添加剂一站式供应。'
      },
      {
        key: 's2',
        kicker: '三大系列 · 300+ 型号常备现货',
        h1a: '前处理 / 添加剂 / 后防护',
        h1b: '涂镀全流程一站备齐',
        p: '除蜡水、除油粉、代铬添加剂、枪色添加剂、银保护剂等常备库存，参数可比对、配方可定制，全国速发。'
      },
      {
        key: 's3',
        kicker: '免费寄样 · 到付可抵扣',
        h1a: '先寄样验证',
        h1b: '参数达标再合作',
        p: '提供贴近您产线的样品试用，技术工程师一对一跟进调校；批量采购享梯度价格，长期供应稳定可靠。'
      }
    ],
    heroIndex: 0,
    tags: ['除蜡水', '除油粉', '代铬添加剂', '枪色添加剂', '银保护剂'],
    lines: initialConfig.lines,
    stats: initialConfig.stats,
    site: initialConfig.site,
    keyword: '',
    popular: [],
    popularLoading: true,
    popularError: '',
    faqs: [],
    faqOpen: 0,
    faqLoading: true,
    faqError: ''
  },

  onLoad: function () {
    this.syncAppConfig();
    this.loadPopular();
    this.loadFaq();
  },

  onShow: function () {
    this.syncTab(0);
    // 后台改站点信息/栏目后，回到首页时刷新（60s 内节流）
    this.syncAppConfig();
  },

  onPullDownRefresh: function () {
    Promise.all([this.syncAppConfig(true), this.loadPopular(), this.loadFaq()]).then(function () {
      wx.stopPullDownRefresh();
    });
  },

  onShareAppMessage: function () {
    return {
      title: '中亿泰昌 · 电镀添加剂与表面处理化学品',
      path: '/pages/index/index'
    };
  },

  syncTab: function (index) {
    if (typeof this.getTabBar === 'function' && this.getTabBar()) {
      this.getTabBar().setData({ selected: index });
    }
  },

  syncAppConfig: function (force) {
    const self = this;
    return appConfig.loadConfig({ force: !!force }).then(function (ac) {
      self.setData({
        lines: ac.lines,
        stats: ac.stats,
        site: ac.site
      });
      return ac;
    });
  },

  loadPopular: function () {
    const self = this;
    this.setData({ popularLoading: true, popularError: '' });
    return api
      .productList({ page: 1, pageSize: 5, sort: 'inputtime', ord: 'desc' })
      .then(function (body) {
        const list = (body.data && body.data.list) || [];
        self.setData({
          popular: list.map(function (item, i) {
            return fmt.mapProduct(item, i);
          }),
          popularLoading: false
        });
      })
      .catch(function (err) {
        req.reportTrace(err);
        self.setData({
          popularLoading: false,
          popularError: req.friendlyError(err)
        });
      });
  },

  loadFaq: function () {
    const self = this;
    this.setData({ faqLoading: true, faqError: '' });
    return api
      .faqList({ page: 1, pageSize: 4 })
      .then(function (body) {
        const list = (body.data && body.data.list) || [];
        self.setData({
          faqs: list.map(function (item) {
            return {
              id: item.id,
              question: item.question || '',
              answer: item.answer || ''
            };
          }),
          faqOpen: list.length ? 0 : -1,
          faqLoading: false
        });
      })
      .catch(function (err) {
        req.reportTrace(err);
        self.setData({
          faqLoading: false,
          faqError: req.friendlyError(err)
        });
      });
  },

  onHeroChange: function (e) {
    this.setData({ heroIndex: e.detail.current });
  },

  onKeywordInput: function (e) {
    this.setData({ keyword: e.detail.value });
  },

  onSearch: function () {
    const kw = (this.data.keyword || '').trim();
    if (!kw) {
      wx.showToast({ title: '请输入型号或关键词', icon: 'none' });
      return;
    }
    track('search', kw);
    nav.toProductList({ kw: kw, catid: 0 });
  },

  goTag: function (e) {
    const kw = e.currentTarget.dataset.kw;
    track('search', kw);
    nav.toProductList({ kw: kw, catid: 0 });
  },

  goLine: function (e) {
    nav.toProductList({ catid: Number(e.currentTarget.dataset.id) });
  },

  goAllProducts: function () {
    nav.toProductList({ catid: 0 });
  },

  goDetail: function (e) {
    nav.toDetail(e.currentTarget.dataset.id);
  },

  goPopularAct: function (e) {
    const ds = e.currentTarget.dataset;
    if (Number(ds.pay) === 1) {
      nav.toDetail(ds.id);
    } else {
      nav.toForm('sample', ds.model, 'mp:home-popular');
    }
  },

  toggleFaq: function (e) {
    const idx = Number(e.currentTarget.dataset.index);
    this.setData({ faqOpen: this.data.faqOpen === idx ? -1 : idx });
  },

  goFaq: function () {
    wx.switchTab({ url: '/pages/faq/list' });
  },

  goQuote: function () {
    nav.toForm('quote', '', 'mp:home');
  },

  goSample: function () {
    nav.toForm('sample', '', 'mp:home');
  },

  retryPopular: function () {
    this.loadPopular();
  },

  retryFaq: function () {
    this.loadFaq();
  },

  callTel: function () {
    nav.callTel();
  }
});
