import cfg from './config.js';
import appConfig from './appConfig.js';
import store from './store.js';

/** 跳产品 Tab 并带查询（自定义 Tabbar，用 reLaunch 重建页面并消费 store.productQuery） */
function toProductList(query) {
  store.productQuery = query || {};
  uni.reLaunch({ url: '/pages/product/list' });
}

function toDetail(id) {
  if (!id) return;
  uni.navigateTo({ url: '/pages/product/detail?id=' + id });
}

function toForm(type, model, sourcePage) {
  let url = '/pages/form/index?type=' + (type === 'sample' ? 'sample' : 'quote');
  if (model) url += '&model=' + encodeURIComponent(model);
  if (sourcePage) url += '&source=' + encodeURIComponent(sourcePage);
  uni.navigateTo({ url });
}

function callTel(tel) {
  uni.makePhoneCall({
    phoneNumber: tel || appConfig.getConfig().site.tel || (cfg.site && cfg.site.tel) || '',
    fail() {}
  });
}

/** 自定义导航返回：无上一页（分享/扫码直达）回首页 */
function goBack() {
  const pages = getCurrentPages();
  if (pages.length > 1) {
    uni.navigateBack();
  } else {
    uni.reLaunch({ url: '/pages/index/index' });
  }
}

export default {
  toProductList,
  toDetail,
  toForm,
  callTel,
  goBack
};
