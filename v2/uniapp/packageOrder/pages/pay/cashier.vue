<template>
  <view class="page">
    <zy-nav title="收银台" theme="ink" :back="true" />

    <view v-if="!ready" class="state">
      <text class="state-title">支付信息已失效</text>
      <view class="state-desc">订单信息未找到，可能页面已过期；可前往「我的订单」查看待支付订单。</view>
      <view class="state-btn" @tap="goOrders">查看我的订单</view>
      <view class="state-link" @tap="goHome">返回首页</view>
    </view>

    <template v-else>
      <view class="cash-head">
        <text class="cash-label mono">AMOUNT DUE</text>
        <text class="cash-amt mono">¥{{ amountText }}</text>
        <text v-if="title" class="cash-title">{{ title }}</text>
        <text class="cash-sn mono">订单号 {{ orderSn }}</text>
      </view>

      <view class="cash-card">
        <view class="cash-row">
          <view class="cash-lft">
            <view class="wx-ic">微</view>
            <text class="cash-name">微信支付</text>
          </view>
          <text class="cash-default">默认</text>
        </view>
        <view class="cash-row">
          <text class="cash-lft-text">支付确认</text>
          <text class="cash-val">到账后自动确认</text>
        </view>
      </view>

      <view class="pay-wrap">
        <view
          class="btn btn-wx btn-block pay-btn"
          :class="{ 'btn-disabled': paying }"
          hover-class="pressed"
          @tap="onPay"
        >{{ paying ? '支付中…' : '立即支付 ¥' + amountText }}</view>
      </view>

      <view class="cash-note">
        <text class="cash-note-line">取消或支付失败将停留在本页，订单保持「待支付」</text>
        <text class="cash-note-line">可重试支付，或 <text class="cash-link" @tap="callTel">联系客服</text></text>
      </view>
    </template>
  </view>
</template>

<script>
import fmt from '../../../common/format.js';
import nav from '../../../common/nav.js';
import store from '../../../common/store.js';
import ZyNav from '../../../components/zy-nav.vue';

export default {
  components: { ZyNav },
  data() {
    return {
      ready: false,
      orderSn: '',
      title: '',
      amountText: '0.00',
      paying: false
    };
  },

  onLoad(options) {
    options = options || {};
    const pp = store.pendingPay;
    const orderSn = options.orderSn ? decodeURIComponent(options.orderSn) : pp ? pp.orderSn : '';
    if (!pp || !orderSn || (pp.orderSn && pp.orderSn !== orderSn)) {
      this.ready = false;
      this.orderSn = orderSn;
      return;
    }
    this.ready = true;
    this.orderSn = pp.orderSn;
    this.title = pp.title || '';
    this.amountText = fmt.formatMoney(pp.amount);
    this._pending = pp;
  },

  methods: {
    onPay() {
      const pp = this._pending;
      if (!pp || this.paying) return;
      if (!pp.payParams) {
        uni.showModal({
          title: '支付参数已失效',
          content: '订单已生成，请到「我的订单」查看状态，或重新下单。',
          confirmText: '查看订单',
          cancelText: '稍后处理',
          success: (res) => {
            if (res.confirm) this.goOrders();
          }
        });
        return;
      }
      const pay = pp.payParams;
      this.paying = true;
      // 微信端直接按 requestPayment 参数调起；抖音/支付宝端支付参数需按平台适配（条件编译）
      uni.requestPayment({
        timeStamp: String(pay.timeStamp || ''),
        nonceStr: pay.nonceStr || '',
        package: pay.package || '',
        signType: pay.signType || 'RSA',
        paySign: pay.paySign || '',
        success: () => {
          // 支付调起成功仅作 UI 反馈，真实结果以 API-07 轮询为准
          store.lastOrder = {
            orderSn: pp.orderSn,
            amount: pp.amount,
            title: pp.title,
            num: pp.num
          };
          this.paying = false;
          uni.redirectTo({
            url: '/packageOrder/pages/pay/result?orderSn=' + encodeURIComponent(pp.orderSn)
          });
        },
        fail: (err) => {
          this.paying = false;
          const msg = (err && err.errMsg) || '';
          if (msg.indexOf('cancel') === -1) {
            uni.showToast({ title: '支付未完成，可重试或联系客服', icon: 'none' });
          }
        }
      });
    },

    goHome() {
      uni.reLaunch({ url: '/pages/index/index' });
    },

    goOrders() {
      uni.redirectTo({ url: '/packageOrder/pages/user/orders' });
    },

    callTel() {
      nav.callTel();
    }
  }
};
</script>

<style>
.cash-head {
  margin: 28rpx 32rpx 0;
  padding: 52rpx 32rpx 44rpx;
  background: linear-gradient(135deg, #10294b 0%, #143a72 52%, #0f5f92 100%);
  border: 2rpx solid transparent;
  border-radius: 28rpx;
  text-align: center;
}

.cash-label {
  display: block;
  font-size: 19rpx;
  color: #e8c489;
  letter-spacing: 4rpx;
}

.cash-amt {
  display: block;
  margin-top: 14rpx;
  font-size: 76rpx;
  font-weight: 800;
  color: #ffffff;
  line-height: 1.15;
  letter-spacing: -1rpx;
}

.cash-title {
  display: block;
  margin-top: 18rpx;
  font-size: 26rpx;
  color: rgba(255, 255, 255, 0.82);
  line-height: 1.5;
}

.cash-sn {
  display: block;
  margin-top: 16rpx;
  font-size: 21rpx;
  color: rgba(255, 255, 255, 0.6);
  letter-spacing: 0.5rpx;
  word-break: break-all;
}

.cash-card {
  margin: 24rpx 32rpx 0;
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-radius: 24rpx;
  overflow: hidden;
}

.cash-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 28rpx 26rpx;
  border-bottom: 2rpx solid #f1f6fd;
}

.cash-row:last-child {
  border-bottom: 0;
}

.cash-lft {
  display: flex;
  align-items: center;
}

.wx-ic {
  width: 52rpx;
  height: 52rpx;
  line-height: 52rpx;
  text-align: center;
  border-radius: 14rpx;
  background: #07c160;
  color: #ffffff;
  font-size: 23rpx;
  font-weight: 700;
  margin-right: 16rpx;
}

.cash-name {
  font-size: 28rpx;
  font-weight: 600;
  color: var(--ink);
}

.cash-default {
  font-size: 23rpx;
  color: #07c160;
  font-weight: 600;
}

.cash-lft-text {
  font-size: 25rpx;
  color: var(--muted);
}

.cash-val {
  font-size: 23rpx;
  color: var(--muted);
}

.pay-wrap {
  padding: 36rpx 32rpx 0;
}

.pay-btn {
  height: 96rpx;
  font-size: 32rpx;
}

.cash-note {
  padding: 28rpx 48rpx 0;
  text-align: center;
}

.cash-note-line {
  display: block;
  font-size: 22rpx;
  color: var(--dim);
  line-height: 1.8;
}

.cash-link {
  color: var(--blue);
}

</style>
