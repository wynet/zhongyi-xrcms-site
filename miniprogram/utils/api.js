const request = require('./request').request;

/**
 * 接口清单（P0 已实现：01/02/03/04/05/07/12/13；P1：06/08/09/14 代码已预留）
 * 字段契约见 docs/小程序接口文档-P0-2026-12-24.md
 */
module.exports = {
  // 站点信息 + 首页数据条（后台「网站信息」维护）
  siteConfig: function () {
    return request({ action: 'site/config', method: 'GET', timeout: 5000 });
  },
  // 产品栏目扁平列表（后台栏目维护）
  categoryList: function (params) {
    return request({ action: 'category/list', method: 'GET', data: params || {}, timeout: 5000 });
  },
  // API-01 产品列表
  productList: function (params) {
    return request({ action: 'product/list', method: 'GET', data: params || {} });
  },
  // API-02 产品详情
  productDetail: function (params) {
    return request({ action: 'product/detail', method: 'GET', data: params || {} });
  },
  // API-03 FAQ 列表
  faqList: function (params) {
    return request({ action: 'faq/list', method: 'GET', data: params || {} });
  },
  // API-04 资料列表
  downloadList: function (params) {
    return request({ action: 'download/list', method: 'GET', data: params || {} });
  },
  // API-05 寄样/报价提交（幂等键 clientRequestId）
  formSubmit: function (body) {
    return request({ action: 'form/submit', method: 'POST', data: body, auth: true });
  },
  // 我的寄样/报价记录（表单增强）
  formList: function (params) {
    return request({ action: 'form/list', method: 'GET', data: params || {}, auth: true });
  },
  // 寄样邮费状态轮询（表单增强）
  formStatus: function (params) {
    return request({ action: 'form/status', method: 'GET', data: params || {}, auth: true });
  },
  // 寄样邮费 JSAPI 支付参数（表单增强）
  formPay: function (body) {
    return request({ action: 'form/pay', method: 'POST', data: body || {}, auth: true });
  },
  // API-06 订单创建（P1）
  orderCreate: function (body) {
    return request({ action: 'order/create', method: 'POST', data: body, auth: true });
  },
  // API-07 订单状态（支付后轮询 ≤3 次，间隔 2s）
  orderStatus: function (params) {
    return request({ action: 'order/status', method: 'GET', data: params || {}, auth: true });
  },
  // API-08 登录（P1，40002 时由 request 层自动调用）
  userLogin: function (body) {
    return request({ action: 'user/login', method: 'POST', data: body || {} });
  },
  // API-09 手机号授权（P1）
  userPhone: function (body) {
    return request({ action: 'user/phone', method: 'POST', data: body || {}, auth: true });
  },
  // API-12 订单列表
  orderList: function (params) {
    return request({ action: 'order/list', method: 'GET', data: params || {}, auth: true });
  },
  // API-13 会员概览
  memberProfile: function () {
    return request({ action: 'member/profile', method: 'GET', auth: true });
  },
  // 收货地址簿
  addressList: function () {
    return request({ action: 'address/list', method: 'GET', auth: true });
  },
  addressSave: function (body) {
    return request({ action: 'address/save', method: 'POST', data: body || {}, auth: true });
  },
  addressSetDefault: function (body) {
    return request({ action: 'address/set-default', method: 'POST', data: body || {}, auth: true });
  },
  addressDelete: function (body) {
    return request({ action: 'address/delete', method: 'POST', data: body || {}, auth: true });
  },
  // API-14 行为埋点（P1，fire-and-forget）
  trackEvent: function (body) {
    return request({ action: 'track/event', method: 'POST', data: body || {}, auth: true });
  }
};
