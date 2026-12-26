/** 跳产品 Tab 并带查询（switchTab 不能带参，用 globalData 中转） */
function toProductList(query) {
  const app = getApp();
  app.globalData.productQuery = query || {};
  wx.switchTab({ url: '/pages/product/list' });
}

function toDetail(id) {
  if (!id) {
    return;
  }
  wx.navigateTo({ url: '/pages/product/detail?id=' + id });
}

function toForm(type, model, sourcePage) {
  let url = '/pages/form/index?type=' + (type === 'sample' ? 'sample' : 'quote');
  if (model) {
    url += '&model=' + encodeURIComponent(model);
  }
  if (sourcePage) {
    url += '&source=' + encodeURIComponent(sourcePage);
  }
  wx.navigateTo({ url: url });
}

function callTel(tel) {
  const cfg = require('../config/index');
  const appConfig = require('./appConfig');
  wx.makePhoneCall({
    phoneNumber: tel || appConfig.getConfig().site.tel || (cfg.site && cfg.site.tel) || '',
    fail: function () {}
  });
}

/** 自定义导航返回：无上一页（分享/扫码直达）回首页 */
function goBack() {
  const pages = getCurrentPages();
  if (pages.length > 1) {
    wx.navigateBack();
  } else {
    wx.switchTab({ url: '/pages/index/index' });
  }
}

module.exports = {
  toProductList: toProductList,
  toDetail: toDetail,
  toForm: toForm,
  callTel: callTel,
  goBack: goBack
};
