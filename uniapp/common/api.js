import { request } from './request.js';

/**
 * 接口清单（P0 已实现：01/02/03/04/05/07/12/13；P1：06/08/09/14 代码已预留）
 * 字段契约见 docs/小程序接口文档-P0-2026-12-24.md
 */
export default {
  siteConfig: () => request({ action: 'site/config', method: 'GET', timeout: 5000 }),
  categoryList: (params) => request({ action: 'category/list', method: 'GET', data: params || {}, timeout: 5000 }),
  productList: (params) => request({ action: 'product/list', method: 'GET', data: params || {} }),
  pickList: (params) => request({ action: 'product/pick-list', method: 'GET', data: params || {}, timeout: 8000 }),
  productDetail: (params) => request({ action: 'product/detail', method: 'GET', data: params || {} }),
  faqList: (params) => request({ action: 'faq/list', method: 'GET', data: params || {} }),
  downloadList: (params) => request({ action: 'download/list', method: 'GET', data: params || {} }),
  formSubmit: (body) => request({ action: 'form/submit', method: 'POST', data: body, auth: true }),
  formList: (params) => request({ action: 'form/list', method: 'GET', data: params || {}, auth: true }),
  formStatus: (params) => request({ action: 'form/status', method: 'GET', data: params || {}, auth: true }),
  formPay: (body) => request({ action: 'form/pay', method: 'POST', data: body || {}, auth: true }),
  orderCreate: (body) => request({ action: 'order/create', method: 'POST', data: body, auth: true }),
  orderStatus: (params) => request({ action: 'order/status', method: 'GET', data: params || {}, auth: true }),
  userLogin: (body) => request({ action: 'user/login', method: 'POST', data: body || {} }),
  userPhone: (body) => request({ action: 'user/phone', method: 'POST', data: body || {}, auth: true }),
  orderList: (params) => request({ action: 'order/list', method: 'GET', data: params || {}, auth: true }),
  memberProfile: () => request({ action: 'member/profile', method: 'GET', auth: true }),
  addressList: () => request({ action: 'address/list', method: 'GET', auth: true }),
  addressSave: (body) => request({ action: 'address/save', method: 'POST', data: body || {}, auth: true }),
  addressSetDefault: (body) => request({ action: 'address/set-default', method: 'POST', data: body || {}, auth: true }),
  addressDelete: (body) => request({ action: 'address/delete', method: 'POST', data: body || {}, auth: true }),
  trackEvent: (body) => request({ action: 'track/event', method: 'POST', data: body || {}, auth: true })
};
