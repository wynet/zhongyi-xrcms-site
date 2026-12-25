<template>
  <view class="page">
    <zy-nav title="支付结果" theme="light" :back="true" />

    <view v-if="state === 'invalid'" class="state">
      <text class="state-title">订单信息缺失</text>
      <view class="state-desc">未找到订单编号，请前往「我的订单」查看。</view>
      <view class="state-btn" @tap="goOrders">查看我的订单</view>
      <view class="state-link" @tap="goHome">返回首页</view>
    </view>

    <template v-else>
      <view class="result">
        <!-- 确认中 -->
        <template v-if="state === 'confirming'">
          <view class="ring ring-blue"><view class="ring-spin"></view></view>
          <text class="r-title">支付确认中…</text>
          <text class="r-p">已拉起微信支付，正在等待服务端确认</text>
          <text class="r-p r-p-sub">轮询订单状态 ≤3 次，以回调验签结果为准</text>
        </template>

        <!-- 成功 -->
        <template v-else-if="state === 'success'">
          <view class="ring ring-green"><view class="check"></view></view>
          <text class="r-title">支付成功</text>
          <text class="r-p">订单已确认{{ statusName ? ' · ' + statusName : '' }}，我们将尽快为您安排发货</text>
        </template>

        <!-- 待确认/未完成 -->
        <template v-else-if="state === 'pending'">
          <view class="ring ring-amber"><view class="clock"></view></view>
          <text class="r-title">支付结果确认中</text>
          <text class="r-p">{{ hint }}</text>
        </template>

        <!-- 已退款 -->
        <template v-else-if="state === 'refunded'">
          <view class="ring ring-gray"><view class="minus"></view></view>
          <text class="r-title">订单已退款</text>
          <text class="r-p">退款状态以服务端记录为准，如有疑问请联系客服</text>
        </template>

        <!-- 已取消 -->
        <template v-else>
          <view class="ring ring-gray"><view class="minus"></view></view>
          <text class="r-title">订单已取消</text>
          <text class="r-p">该订单已关闭，可返回首页重新选购或联系客服</text>
        </template>
      </view>

      <!-- 订单摘要 -->
      <view class="summary">
        <view class="srow">
          <text class="sk">订单编号</text>
          <text class="sv mono">{{ orderSn }}</text>
        </view>
        <view v-if="title" class="srow">
          <text class="sk">商品</text>
          <text class="sv">{{ title }}</text>
        </view>
        <view v-if="hasAmount" class="srow">
          <text class="sk">金额</text>
          <text class="sv sv-amt mono">¥{{ amountText }}</text>
        </view>
        <view v-if="statusName" class="srow">
          <text class="sk">订单状态</text>
          <text class="sv">{{ statusName }}</text>
        </view>
      </view>

      <view class="act-btns">
        <view
          v-if="state === 'pending' || state === 'confirming'"
          class="btn btn-ghost"
          hover-class="pressed"
          @tap="recheck"
        >刷新状态</view>
        <view class="btn btn-ghost" hover-class="pressed" @tap="goHome">返回首页</view>
        <view class="btn btn-pri" hover-class="pressed" @tap="goOrders">查看订单</view>
      </view>
      <view class="act-tel" hover-class="pressed" @tap="callTel">支付遇到问题？联系客服 0755-84067419</view>
    </template>
  </view>
</template>

<script>
import api from '../../../common/api.js';
import fmt from '../../../common/format.js';
import nav from '../../../common/nav.js';
import store from '../../../common/store.js';
import { reportTrace } from '../../../common/request.js';
import ZyNav from '../../../components/zy-nav.vue';

export default {
  components: { ZyNav },
  data() {
    return {
      orderSn: '',
      title: '',
      amountText: '0.00',
      hasAmount: false,
      state: 'confirming',
      statusName: '',
      hint: ''
    };
  },

  onLoad(options) {
    options = options || {};
    const info = store.lastOrder || store.pendingPay || null;
    const orderSn = options.orderSn ? decodeURIComponent(options.orderSn) : info ? info.orderSn : '';
    if (!orderSn) {
      this.state = 'invalid';
      this.orderSn = '';
      return;
    }
    this._info = info && info.orderSn === orderSn ? info : null;
    this.orderSn = orderSn;
    this.title = this._info ? this._info.title || '' : '';
    this.amountText = this._info ? fmt.formatMoney(this._info.amount) : '0.00';
    this.hasAmount = !!this._info;
    this.startPoll();
  },

  onUnload() {
    if (this._timer) {
      clearTimeout(this._timer);
      this._timer = null;
    }
  },

  methods: {
    startPoll() {
      this._tries = 0;
      this.state = 'confirming';
      this.statusName = '';
      this.hint = '';
      this.pollOnce();
    },

    pollOnce() {
      const tries = ++this._tries;
      api
        .orderStatus({ orderSn: this.orderSn })
        .then((body) => {
          const d = body.data || {};
          const st = Number(d.status);
          this.statusName = d.statusName || '';
          if (d.amount != null) {
            this.amountText = fmt.formatMoney(d.amount);
            this.hasAmount = true;
          }
          if (st === 1 || st === 2 || st === 3) {
            this.state = 'success';
            return;
          }
          if (st === 4) {
            this.state = 'refunded';
            return;
          }
          if (st === 5) {
            this.state = 'closed';
            return;
          }
          if (tries < 3) {
            this._timer = setTimeout(() => {
              this.pollOnce();
            }, 2000);
          } else {
            this.state = 'pending';
            this.hint = '支付结果确认中，稍后可在「我的订单」查看最新状态';
          }
        })
        .catch((err) => {
          reportTrace(err);
          if (tries < 3) {
            this._timer = setTimeout(() => {
              this.pollOnce();
            }, 2000);
          } else {
            this.state = 'pending';
            this.hint = '暂时未能确认支付结果，可稍后在「我的订单」查看';
          }
        });
    },

    recheck() {
      this.startPoll();
    },

    goOrders() {
      uni.redirectTo({ url: '/packageOrder/pages/user/orders' });
    },

    goHome() {
      uni.reLaunch({ url: '/pages/index/index' });
    },

    callTel() {
      nav.callTel();
    }
  }
};
</script>

<style>
.result {
  padding: 64rpx 40rpx 0;
  text-align: center;
}

.ring {
  position: relative;
  width: 136rpx;
  height: 136rpx;
  margin: 0 auto;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
}

.ring-blue {
  background: #eef5ff;
  border: 2rpx solid #c9dcff;
}

.ring-green {
  background: #e9f7ee;
  border: 2rpx solid #b7e2c6;
}

.ring-amber {
  background: #fff6e8;
  border: 2rpx solid #f0cb92;
}

.ring-gray {
  background: #f1f5fb;
  border: 2rpx solid var(--line);
}

.ring-spin {
  position: absolute;
  left: -6rpx;
  right: -6rpx;
  top: -6rpx;
  bottom: -6rpx;
  border: 4rpx solid rgba(15, 168, 204, 0.28);
  border-top-color: var(--cyan);
  border-radius: 50%;
  animation: spin 1s linear infinite;
}

.check {
  width: 34rpx;
  height: 64rpx;
  border-right: 7rpx solid #1e7b3c;
  border-bottom: 7rpx solid #1e7b3c;
  transform: rotate(45deg) translate(-4rpx, -6rpx);
}

.clock {
  width: 48rpx;
  height: 48rpx;
  border-radius: 50%;
  border: 5rpx solid var(--amber);
  position: relative;
}

.clock::before,
.clock::after {
  content: '';
  position: absolute;
  background: var(--amber);
  border-radius: 2rpx;
}

.clock::before {
  left: 50%;
  top: 8rpx;
  width: 4rpx;
  height: 16rpx;
  margin-left: -2rpx;
}

.clock::after {
  left: 50%;
  top: 50%;
  width: 16rpx;
  height: 4rpx;
  margin-top: -2rpx;
  margin-left: -2rpx;
}

.minus {
  width: 44rpx;
  height: 6rpx;
  border-radius: 3rpx;
  background: var(--dim);
}

.r-title {
  display: block;
  margin-top: 32rpx;
  font-size: 38rpx;
  font-weight: 800;
  color: var(--ink);
}

.r-p {
  display: block;
  margin-top: 16rpx;
  font-size: 24rpx;
  color: var(--muted);
  line-height: 1.85;
}

.r-p-sub {
  margin-top: 4rpx;
}

/* 订单摘要 */
.summary {
  margin: 44rpx 32rpx 0;
  padding: 8rpx 26rpx;
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-radius: 24rpx;
}

.srow {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  padding: 22rpx 0;
  border-bottom: 2rpx solid #eef3fa;
  gap: 24rpx;
}

.srow:last-child {
  border-bottom: 0;
}

.sk {
  flex-shrink: 0;
  font-size: 24rpx;
  color: var(--muted);
}

.sv {
  flex: 1;
  min-width: 0;
  text-align: right;
  font-size: 25rpx;
  color: var(--ink);
  word-break: break-all;
  line-height: 1.5;
}

.sv-amt {
  font-size: 28rpx;
  font-weight: 700;
  color: var(--amber);
}

.act-btns {
  display: flex;
  gap: 18rpx;
  padding: 36rpx 32rpx 0;
}

.act-btns .btn {
  flex: 1;
  font-size: 26rpx;
  height: 84rpx;
}

.act-tel {
  margin-top: 28rpx;
  text-align: center;
  font-size: 22rpx;
  color: var(--dim);
}

</style>
