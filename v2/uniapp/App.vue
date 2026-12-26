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
   中亿泰昌 · 微信小程序全局样式（方案C「晴空玻璃」小程序化）
   设计纪律（沿用 H5 踩坑）：
   - 不用大模糊阴影 / backdrop-filter / 浮动光斑（GPU banding 高危）
   - 卡片=白底 + 2rpx 发丝描边；只保留线性渐变作为品牌色带
   - 图标一律 SVG/纯 CSS，不用缺字形的特殊字符与 emoji
   ========================================================= */
page {
  --bg: #eef4fc;
  --panel: #ffffff;
  --panel-soft: #f8fbff;
  --line: #e3edf9;
  --line-strong: #cfe0f8;
  --blue: #2f6fe8;
  --cyan: #0fa8cc;
  --grad: linear-gradient(120deg, #2f6fe8, #0fa8cc);
  /* 金色：第二强调色（型号 / 序号 / 英文索引 / 细分隔线） */
  --gold: #c9873a;
  --gold-deep: #a06a26;
  --gold-soft: #fdf3e4;
  --gold-line: #ecd3ab;
  --gold-text: #e8c489;
  /* 深海军蓝：结构块（会员卡 / 报价条 / 页头 / 成功态） */
  --navy: #10294b;
  --navy-2: #143a72;
  --navy-3: #0f5f92;
  --navy-grad: linear-gradient(135deg, #10294b 0%, #143a72 52%, #0f5f92 100%);
  --amber: #b3732c;
  --amber-soft: #fdf3e4;
  --ink: #14294b;
  --muted: #5b7394;
  --dim: #8fa3c0;
  --green: #07c160;
  --mono: "SF Mono", "Roboto Mono", Menlo, Consolas, ui-monospace, monospace;
  background: #eef4fc;
  color: #14294b;
  font-family: -apple-system, "PingFang SC", "Helvetica Neue", "Microsoft YaHei", sans-serif;
  font-size: 28rpx;
  line-height: 1.6;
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
  background: linear-gradient(180deg, #f6faff 0rpx, #edf3fc 520rpx, #f1f6fd 100%);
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
  font-size: 32rpx;
  font-weight: 700;
  color: var(--ink);
  letter-spacing: 1rpx;
}

.sec-title::before {
  content: '';
  width: 8rpx;
  height: 28rpx;
  border-radius: 4rpx;
  background: linear-gradient(180deg, #e0ab63, #c9873a);
  margin-right: 16rpx;
  flex-shrink: 0;
}

.sec-en {
  font-family: var(--mono);
  font-size: 18rpx;
  color: var(--gold-deep);
  letter-spacing: 3rpx;
  margin-left: 16rpx;
  text-transform: uppercase;
}

.sec-more {
  margin-left: auto;
  display: flex;
  align-items: center;
  font-size: 22rpx;
  color: var(--blue);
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
  border-radius: 24rpx;
  overflow: hidden;
}

.btn {
  display: flex;
  align-items: center;
  justify-content: center;
  height: 88rpx;
  padding: 0 28rpx;
  border-radius: 20rpx;
  border: 2rpx solid transparent;
  font-size: 28rpx;
  font-weight: 600;
  line-height: 1;
  text-align: center;
}

.btn-pri {
  background: linear-gradient(120deg, #2f6fe8, #0fa8cc);
  color: #ffffff;
}

.btn-ghost {
  background: #ffffff;
  color: var(--ink);
  border-color: var(--line-strong);
}

.btn-amber {
  background: var(--amber-soft);
  color: var(--amber);
  border-color: #ecd3ab;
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
  background: #fdf3e4;
  color: #a06a26;
  border: 2rpx solid #ecd3ab;
}

.flag-inq {
  background: #f2f7ff;
  color: #2f6fe8;
  border: 2rpx solid #cfe0f8;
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
  border-radius: 18rpx;
  background: linear-gradient(120deg, #2f6fe8, #0fa8cc);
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
  border: 3rpx solid #cfe0f8;
  border-top-color: #2f6fe8;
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
  border-radius: 30rpx;
  background: linear-gradient(120deg, #2f6fe8, #0fa8cc);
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
  font-size: 24rpx;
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

/* ---------- V2 全站统一：品牌蓝青动作 + 深海军蓝结构块 + 金色强调 ---------- */
.hero-search-btn,
.cta-pri,
.sample-paybtn,
.sample-empty-act,
.sheet-btn.pri,
.rc-state-btn,
.rc-empty-act:not(.ghost),
.dl-act:not(.off),
.empty-act,
.pay-btn {
  background: linear-gradient(120deg, #2f6fe8, #0fa8cc) !important;
  border-color: transparent !important;
  color: #ffffff !important;
  box-shadow: none !important;
}

/* 深色结构块：寄样邮费 / 成功态（会员卡 .head 在 profile 页单独定义，保留网格纹理） */
.fee-est,
.fee-box {
  background-color: #10294b !important;
  background-image: linear-gradient(135deg, #10294b 0%, #143a72 52%, #0f5f92 100%) !important;
}

/* 金色强调：状态/价格/标签统一为金色系 */
.flag-pay,
.s-badge-buy,
.ad-tip {
  background: #fdf3e4 !important;
  color: #a06a26 !important;
  border-color: #ecd3ab !important;
}

/* 状态圆环与提示色跟随 */
.ring-amber {
  background: #fdf3e4 !important;
  border-color: #ecd3ab !important;
}

</style>
