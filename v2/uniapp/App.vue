<script>
import store from './common/store.js';
import appConfig from './common/appConfig.js';

export default {
  onLaunch() {
    // 启动即拉取后台站点信息/栏目/数据条，失败自动回退 config.js
    appConfig.loadConfig();
    // 匿名设备号：仅用于行为埋点去重（API-14，P1 开放）
    let deviceId = uni.getStorageSync('zy_device_id');
    if (!deviceId) {
      deviceId = 'dev-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 10);
      uni.setStorageSync('zy_device_id', deviceId);
    }
    store.deviceId = deviceId;
  }
};
</script>

<style>
/* =========================================================
   中亿泰昌 · V2.0.0 全局样式（方案 D1「工艺配方台」）
   基于方案 C「晴空玻璃」：保留蓝白信任感，升级为工艺实验室语言
   - 墨蓝深色区块负责层次，信号铜只给主行动（寄样/支付）
   - 卡片=白底 + 发丝描边；不用大模糊阴影 / backdrop-filter / 浮动光斑
   - 图标一律 SVG/纯 CSS，不用缺字形的特殊字符与 emoji
   ========================================================= */
page {
  --bg: #edf2f8;
  --panel: #ffffff;
  --panel-soft: #f7faff;
  --line: #cfdbe9;
  --line-strong: #b2c5dc;
  --blue: #2f6fe8;
  --blue-deep: #1e4fb6;
  --cyan: #0b96b3;
  --cyan-soft: #e2f5f8;
  --copper: #b2662a;
  --copper-deep: #94501d;
  --copper-soft: #f8ebdd;
  --grad: linear-gradient(120deg, #17335f, #0f233d);
  --amber: #b2662a;
  --amber-soft: #f8ebdd;
  --ink: #0f233d;
  --muted: #5c728c;
  --dim: #8ba0b8;
  --green: #07c160;
  --mono: "SF Mono", "Roboto Mono", Menlo, Consolas, ui-monospace, monospace;
  background: #edf2f8;
  color: #0f233d;
  font-family: -apple-system, "PingFang SC", "Helvetica Neue", "Microsoft YaHei", sans-serif;
  font-size: 28rpx;
  line-height: 1.65;
  -webkit-font-smoothing: antialiased;
}

view, text, image, input, textarea, button, scroll-view, swiper, picker, rich-text {
  box-sizing: border-box;
}

button {
  margin: 0;
  padding: 0;
  background: none;
  line-height: inherit;
  font-size: inherit;
  color: inherit;
  border-radius: 0;
}

button::after {
  border: 0;
}

image {
  display: block;
}

.mono {
  font-family: var(--mono);
  font-variant-numeric: tabular-nums;
}

.ink { color: var(--ink); }
.muted { color: var(--muted); }
.dim { color: var(--dim); }
.blue { color: var(--blue); }
.cyan { color: var(--cyan); }
.amber { color: var(--amber); }

.page {
  min-height: 100vh;
  padding-bottom: 48rpx;
  background: #edf2f8;
}

.has-tabbar {
  padding-bottom: calc(170rpx + env(safe-area-inset-bottom));
}

.has-ctabar {
  padding-bottom: calc(190rpx + env(safe-area-inset-bottom));
}

.wrap {
  padding-left: 32rpx;
  padding-right: 32rpx;
}

.sec {
  padding: 40rpx 32rpx 0;
}

.sec-head {
  display: flex;
  align-items: center;
  margin-bottom: 24rpx;
}

.sec-title {
  display: flex;
  align-items: center;
  font-size: 34rpx;
  font-weight: 800;
  color: var(--ink);
  letter-spacing: -0.5rpx;
}

.sec-title::before {
  content: '';
  width: 6rpx;
  height: 30rpx;
  border-radius: 3rpx;
  background: var(--ink);
  margin-right: 14rpx;
  flex-shrink: 0;
}

.sec-en {
  font-family: Georgia, "Times New Roman", serif;
  font-style: italic;
  font-size: 20rpx;
  color: var(--muted);
  letter-spacing: 0.5rpx;
  margin-left: 12rpx;
  text-transform: none;
}

.sec-more {
  margin-left: auto;
  display: flex;
  align-items: center;
  font-size: 23rpx;
  color: var(--copper-deep);
  font-family: var(--mono);
  flex-shrink: 0;
}

.sec-more::after {
  content: '';
  width: 10rpx;
  height: 10rpx;
  border-top: 2rpx solid currentColor;
  border-right: 2rpx solid currentColor;
  transform: rotate(45deg);
  margin-left: 8rpx;
}

/* ---------- 卡片与按钮 ---------- */
.card {
  background: var(--panel);
  border: 2rpx solid var(--line);
  border-radius: 22rpx;
  overflow: hidden;
}

.btn {
  display: flex;
  align-items: center;
  justify-content: center;
  height: 88rpx;
  padding: 0 28rpx;
  border-radius: 18rpx;
  border: 2rpx solid transparent;
  font-size: 28rpx;
  font-weight: 600;
  line-height: 1;
  text-align: center;
}

.btn-pri {
  background: var(--copper);
  color: #ffffff;
  box-shadow: 0 8rpx 18rpx -12rpx rgba(178, 102, 42, 0.8);
}

.btn-ghost {
  background: #ffffff;
  color: var(--ink);
  border-color: var(--line-strong);
}

.btn-amber {
  background: var(--copper-soft);
  color: var(--copper-deep);
  border-color: #e3c3a4;
}

.btn-wx {
  background: #07c160;
  color: #ffffff;
  font-size: 30rpx;
}

.btn-sm {
  height: 64rpx;
  padding: 0 24rpx;
  border-radius: 16rpx;
  font-size: 23rpx;
}

.btn-block {
  width: 100%;
}

.btn-disabled {
  opacity: 0.5;
}

.pressed {
  opacity: 0.86;
}

/* ---------- 角标 ---------- */
.flag {
  display: inline-flex;
  align-items: center;
  height: 40rpx;
  padding: 0 16rpx;
  border-radius: 20rpx;
  font-size: 20rpx;
  font-weight: 600;
  line-height: 1;
  white-space: nowrap;
}

.flag-pay {
  background: #e2f5f8;
  color: #086d82;
  border: 2rpx solid #bfe5ec;
}

.flag-inq {
  background: #f8ebdd;
  color: #94501d;
  border: 2rpx solid #e8ceb5;
}

.flag-dark {
  background: rgba(20, 41, 75, 0.82);
  color: #ffffff;
  border: 2rpx solid rgba(255, 255, 255, 0.18);
}

/* ---------- 状态 ---------- */
.state {
  margin: 24rpx 32rpx;
  padding: 56rpx 40rpx;
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-radius: 24rpx;
  text-align: center;
}

.state-title {
  font-size: 30rpx;
  font-weight: 700;
  color: var(--ink);
}

.state-desc {
  font-size: 24rpx;
  color: var(--muted);
  line-height: 1.8;
  margin-top: 12rpx;
}

.state-btn {
  margin-top: 28rpx;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  height: 72rpx;
  padding: 0 44rpx;
  border-radius: 16rpx;
  background: var(--copper);
  color: #ffffff;
  font-size: 26rpx;
  font-weight: 600;
}

.state-link {
  margin-top: 20rpx;
  font-size: 24rpx;
  color: var(--blue);
}

.empty {
  margin: 24rpx 32rpx;
  padding: 64rpx 32rpx;
  border: 2rpx dashed var(--line-strong);
  border-radius: 24rpx;
  background: rgba(255, 255, 255, 0.55);
  text-align: center;
  font-size: 26rpx;
  color: var(--muted);
  line-height: 1.8;
}

.loading {
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 44rpx 0;
  font-size: 23rpx;
  color: var(--dim);
  font-family: var(--mono);
  letter-spacing: 1rpx;
}

.spin {
  width: 28rpx;
  height: 28rpx;
  border: 3rpx solid #cfe0f6;
  border-top-color: #b2662a;
  border-radius: 50%;
  margin-right: 14rpx;
  animation: spin 0.8s linear infinite;
}

@keyframes spin {
  to { transform: rotate(360deg); }
}

.load-end {
  padding: 36rpx 0 12rpx;
  text-align: center;
  font-size: 22rpx;
  color: var(--dim);
  font-family: var(--mono);
  letter-spacing: 1rpx;
}

/* ---------- 搜索框 ---------- */
.search {
  display: flex;
  align-items: center;
  height: 84rpx;
  padding: 0 12rpx 0 28rpx;
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-radius: 42rpx;
}

.search-ic {
  width: 32rpx;
  height: 32rpx;
  flex-shrink: 0;
  margin-right: 16rpx;
}

.search-input {
  flex: 1;
  min-width: 0;
  height: 80rpx;
  font-size: 26rpx;
  color: var(--ink);
}

.search-btn {
  flex-shrink: 0;
  height: 60rpx;
  padding: 0 26rpx;
  border-radius: 12rpx;
  background: var(--copper);
  color: #ffffff;
  font-size: 23rpx;
  font-weight: 600;
  display: flex;
  align-items: center;
  justify-content: center;
}

.ph {
  color: #a9bad2;
}

/* ---------- 表单通用 ---------- */
.field {
  margin-bottom: 28rpx;
}

.field-label {
  display: flex;
  align-items: center;
  font-size: 26rpx;
  font-weight: 600;
  color: var(--ink);
  margin-bottom: 12rpx;
}

.field-req {
  color: #d4380d;
  margin-left: 6rpx;
}

.field-input {
  width: 100%;
  height: 88rpx;
  padding: 0 24rpx;
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-radius: 18rpx;
  font-size: 28rpx;
  color: var(--ink);
}

.field-textarea {
  width: 100%;
  height: 168rpx;
  padding: 20rpx 24rpx;
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-radius: 18rpx;
  font-size: 27rpx;
  color: var(--ink);
  line-height: 1.6;
}

.field-picker {
  display: flex;
  align-items: center;
  justify-content: space-between;
  height: 88rpx;
  padding: 0 24rpx;
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-radius: 18rpx;
  font-size: 27rpx;
  color: var(--ink);
}

.field-picker.is-empty {
  color: #a9bad2;
}

.field-arrow {
  width: 12rpx;
  height: 12rpx;
  border-right: 2rpx solid #8fa3c0;
  border-bottom: 2rpx solid #8fa3c0;
  transform: rotate(45deg) translateY(-4rpx);
  flex-shrink: 0;
  margin-left: 16rpx;
}

.msg {
  margin-top: 20rpx;
  padding: 18rpx 24rpx;
  border-radius: 16rpx;
  font-size: 24rpx;
  line-height: 1.7;
}

.msg-err {
  background: #fdecea;
  border: 2rpx solid #f5c6cb;
  color: #b3261e;
}

.msg-ok {
  background: #e9f7ee;
  border: 2rpx solid #b7e2c6;
  color: #1e7b3c;
}

.mt12 { margin-top: 12rpx; }
.mt16 { margin-top: 16rpx; }
.mt24 { margin-top: 24rpx; }
.mt32 { margin-top: 32rpx; }

</style>
