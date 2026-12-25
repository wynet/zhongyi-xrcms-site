/**
 * 轻量页面间共享状态（替代 getApp().globalData，方便多端与非页面模块引用）
 */
export default {
  // 首页/详情 → 产品 Tab 的待消费查询（自定义 Tabbar 用 reLaunch 跳转）
  productQuery: null,
  // 我的 → FAQ 页分段定位（download）
  faqQuery: null,
  // 订单确认 → 收银台 的支付上下文
  pendingPay: null,
  // 收银台 → 支付结果页 的订单摘要
  lastOrder: null,
  deviceId: ''
};
