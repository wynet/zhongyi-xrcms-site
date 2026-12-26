const cfg = require('./config/index');
const appConfig = require('./utils/appConfig');

App({
  globalData: {
    version: cfg.version,
    // 从首页/详情跳产品 Tab 时的待消费查询（switchTab 不能带参）
    productQuery: null,
    // 订单确认 → 收银台 的支付上下文
    pendingPay: null,
    deviceId: ''
  },
  onLaunch() {
    // 启动即拉取后台站点信息/栏目/数据条，失败自动回退 config/index.js
    appConfig.loadConfig();
    // 匿名设备号：仅用于行为埋点去重（API-14，P1 开放）
    let deviceId = wx.getStorageSync('zy_device_id');
    if (!deviceId) {
      deviceId = 'dev-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 10);
      wx.setStorageSync('zy_device_id', deviceId);
    }
    this.globalData.deviceId = deviceId;
  }
});
