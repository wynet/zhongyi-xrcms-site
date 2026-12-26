<template>
  <view class="page has-ctabar">
    <zy-nav title="确认订单" theme="light" :back="true" />

    <view v-if="loading" class="loading"><view class="spin"></view>LOADING</view>

    <view v-else-if="error" class="state">
      <text class="state-title">订单信息加载失败</text>
      <view class="state-desc">{{ error }}</view>
      <view class="state-btn" @tap="retry">重新加载</view>
      <view class="state-link" @tap="goHome">返回首页</view>
    </view>

    <!-- 不可在线支付（payable=0）：不展示价格与购买入口 -->
    <view v-else-if="blocked" class="blocked">
      <text class="blocked-code mono">INQUIRY ONLY</text>
      <text class="blocked-title">该产品仅支持询价</text>
      <text class="blocked-p">此类型号需按工艺与资质确认，不支持在线支付；可申请报价或寄样，由业务专员一对一跟进。</text>
      <view v-if="product" class="blocked-prod">
        <image class="blocked-img" :src="cover" mode="aspectFill" />
        <view class="blocked-info">
          <text v-if="product.code" class="blocked-model mono">{{ product.code }}</text>
          <text class="blocked-name">{{ product.title }}</text>
        </view>
      </view>
      <view class="blocked-btns">
        <view class="btn btn-pri btn-block" hover-class="pressed" @tap="goSample">申请寄样</view>
        <view class="btn btn-amber btn-block mt16" hover-class="pressed" @tap="goQuote">申请报价</view>
        <view class="blocked-home" @tap="goHome">返回首页</view>
      </view>
    </view>

    <template v-else>
      <view v-if="needAuthPhone" class="auth-tip">
        <view class="auth-tip-badge mono">TEL</view>
        <view class="auth-tip-main">
          <text class="auth-tip-title">下单前需授权手机号</text>
          <text class="auth-tip-sub">用于关联会员档案、查看订单进度和接收支付结果，仅用于业务联系。</text>
        </view>
      </view>

      <!-- 收货地址 -->
      <view class="addr" hover-class="pressed" @tap="chooseAddr">
        <view class="addr-badge mono">ADDR</view>
        <view class="addr-main">
          <template v-if="address && !manual">
            <view class="addr-name">{{ address.name }} <text class="addr-phone mono">{{ address.phone }}</text></view>
            <text class="addr-text">{{ address.full }}</text>
            <text v-if="autoFilled" class="addr-auto">已自动填入上次使用的收货信息，点击可更换</text>
          </template>
          <template v-else>
            <text class="addr-empty">选择收货地址</text>
            <text class="addr-hint">点击使用微信收货地址，或手动填写</text>
          </template>
        </view>
        <view class="addr-ar"></view>
      </view>
      <view class="addr-tools">
        <text class="addr-tool" @tap="openAddressBook">地址簿</text>
        <text class="addr-dot">·</text>
        <text class="addr-tool" @tap="chooseAddr">{{ address && !manual ? '更换微信地址' : '微信地址' }}</text>
        <text class="addr-dot">·</text>
        <text class="addr-tool" @tap="toggleManual">{{ manual ? '收起手动填写' : '手动填写' }}</text>
      </view>

      <view v-if="manual" class="manual">
        <view class="field">
          <view class="field-label">收货人<text class="field-req">*</text></view>
          <input
            class="field-input"
            :value="mName"
            maxlength="20"
            placeholder="收货人姓名"
            placeholder-class="ph"
            placeholder-style="color:#a9bad2"
            @input="onMNameInput"
          />
        </view>
        <view class="field">
          <view class="field-label">手机号<text class="field-req">*</text></view>
          <input
            class="field-input"
            type="number"
            :value="mPhone"
            maxlength="11"
            placeholder="收货人手机号"
            placeholder-class="ph"
            placeholder-style="color:#a9bad2"
            @input="onMPhoneInput"
          />
        </view>
        <view class="field">
          <view class="field-label">收货地址<text class="field-req">*</text></view>
          <textarea
            class="field-textarea"
            :value="mAddr"
            maxlength="160"
            placeholder="省 / 市 / 区 / 街道门牌号"
            placeholder-class="ph"
            placeholder-style="color:#a9bad2"
            @input="onMAddrInput"
          />
        </view>
      </view>

      <!-- 商品 -->
      <view class="item">
        <view class="item-head">
          <text class="item-h">订单商品</text>
          <text class="item-en mono">ITEM</text>
        </view>
        <view class="item-prod">
          <image class="item-img" :src="cover" mode="aspectFill" />
          <view class="item-info">
            <text v-if="product.code" class="item-code mono">{{ product.code }}</text>
            <text class="item-name">{{ product.title }}</text>
            <text class="item-price mono">{{ product.priceText }}</text>
          </view>
        </view>
        <view class="qty-row">
          <text class="qty-label">购买数量</text>
          <view class="qty">
            <view class="qty-btn" :class="{ off: num <= 1 }" @tap="onMinus">−</view>
            <text class="qty-num mono">{{ num }}</text>
            <view class="qty-btn" @tap="onPlus">+</view>
          </view>
        </view>
        <view class="sum-row">
          <text class="sum-label">商品金额</text>
          <text class="sum-val mono">¥{{ subtotalText }}</text>
        </view>
        <view class="sum-row">
          <text class="sum-label">运费</text>
          <text class="sum-val sum-free">全国包邮</text>
        </view>
        <view class="sum-total">
          <text class="sum-total-label">合计</text>
          <text class="sum-total-val mono">¥{{ subtotalText }}</text>
        </view>
      </view>

      <view class="brief">
        <text class="brief-line">· 提交前请核对收货人、手机号与地址，业务专员会尽快跟进</text>
        <text class="brief-line">· 支付完成后会自动确认结果，请勿重复支付</text>
      </view>

      <view v-if="submitError" class="msg msg-err brief-err">{{ submitError }}</view>
      <view class="brief-links">
        <text class="brief-link" @tap="goQuote">需要报价？</text>
        <text class="brief-link" @tap="goSample">申请寄样</text>
        <text class="brief-link" @tap="callTel">联系客服</text>
      </view>
    </template>

    <!-- 吸底支付条 -->
    <view v-if="!loading && !error && !blocked" class="ctabar">
      <view class="cta-amt">
        <text class="cta-amt-label">合计</text>
        <text class="cta-amt-num mono">¥{{ subtotalText }}</text>
      </view>
      <button
        v-if="needAuthPhone"
        class="btn btn-wx cta-pay auth-pay"
        :class="{ 'btn-disabled': binding }"
        open-type="getPhoneNumber"
        :disabled="binding"
        @getphonenumber="onGetPhone"
      >{{ binding ? '授权中…' : '微信授权手机号后下单' }}</button>
      <view
        v-else
        class="btn btn-wx cta-pay"
        :class="{ 'btn-disabled': submitting }"
        hover-class="pressed"
        @tap="onSubmit"
      >{{ submitting ? '正在创建订单…' : '微信支付' }}</view>
    </view>
  </view>
</template>

<script>
import api from '../../../common/api.js';
import fmt from '../../../common/format.js';
import nav from '../../../common/nav.js';
import store from '../../../common/store.js';
import { readContact, saveContact } from '../../../common/contact.js';
import { friendlyError, reportTrace } from '../../../common/request.js';
import { track } from '../../../common/track.js';
import ZyNav from '../../../components/zy-nav.vue';

export default {
  components: { ZyNav },
  data() {
    return {
      loading: true,
      error: '',
      blocked: false,
      product: null,
      cover: '',
      id: 0,
      num: 1,
      subtotalText: '0.00',
      address: null,
      manual: false,
      autoFilled: false,
      mName: '',
      mPhone: '',
      mAddr: '',
      submitting: false,
      submitError: '',
      needAuthPhone: false,
      binding: false,
      memberChecked: false,
      canPhoneAuth: false
    };
  },

  onLoad(options) {
    options = options || {};
    const id = options.id ? Number(options.id) : 0;
    const num = Math.max(1, parseInt(options.num || '1', 10) || 1);
    this._clientRequestId = fmt.uuid();
    this.id = id;
    this.num = num;
    // #ifdef MP-WEIXIN
    this.canPhoneAuth = true;
    // #endif
    this.restoreAddr();
    if (!id) {
      this.loading = false;
      this.error = '缺少产品参数';
      return;
    }
    this.load();
  },

  onShow() {
    this.consumePickedAddress();
  },

  methods: {
    openAddressBook() {
      uni.navigateTo({ url: '/pages/address/list?select=1' });
    },

    consumePickedAddress() {
      let picked = null;
      try {
        picked = uni.getStorageSync('zy_pick_address');
        if (picked) uni.removeStorageSync('zy_pick_address');
      } catch (e) {}
      if (!picked || typeof picked !== 'object') return;
      const region = [picked.province, picked.city, picked.district].filter(Boolean);
      const full = picked.full || (region.join('') + (picked.detail || ''));
      if (!picked.name || !picked.phone || !full) return;
      const addr = { name: picked.name, phone: picked.phone, full };
      this.address = addr;
      this.mName = addr.name;
      this.mPhone = addr.phone;
      this.mAddr = addr.full;
      this.manual = false;
      this.autoFilled = false;
      this.submitError = '';
      saveContact({
        name: addr.name,
        phone: addr.phone,
        region,
        regionText: region.join(' / '),
        detailAddr: picked.detail || '',
        full
      });
    },

    checkMember() {
      if (this._memberTask) return this._memberTask;
      if (!this.canPhoneAuth) {
        this.memberChecked = true;
        return Promise.resolve(false);
      }
      this._memberTask = api
        .memberProfile()
        .then((body) => {
          const d = body && body.data;
          this.needAuthPhone = !(d && d.memberId);
          this.memberChecked = true;
          return this.needAuthPhone;
        })
        .catch((err) => {
          // 40400=尚无会员档案，需先授权手机号；其他异常不拦截下单，交由 API-06 返回
          if (err && err.code === 40400) {
            this.needAuthPhone = true;
          }
          this.memberChecked = true;
          return this.needAuthPhone;
        });
      return this._memberTask;
    },

    onGetPhone(e) {
      if (this.binding) return;
      const code = e && e.detail && e.detail.code;
      if (!code) {
        uni.showToast({ title: '需要授权手机号后才能下单', icon: 'none' });
        return;
      }
      this.binding = true;
      this.submitError = '';
      api
        .userPhone({ phoneCode: code })
        .then(() => {
          this.binding = false;
          this.needAuthPhone = false;
          this.memberChecked = true;
          this._memberTask = Promise.resolve(false);
          uni.showToast({ title: '手机号已授权，请继续下单', icon: 'success' });
        })
        .catch((err) => {
          reportTrace(err);
          this.binding = false;
          if (err && err.code === 50101) {
            uni.showModal({
              title: '手机号授权失败',
              content: '可稍后重试，或联系业务专员协助下单。',
              confirmText: '联系客服',
              cancelText: '知道了',
              success: (res) => {
                if (res.confirm) nav.callTel();
              }
            });
            return;
          }
          uni.showToast({ title: friendlyError(err), icon: 'none' });
        });
    },

    restoreAddr() {
      const c = readContact();
      const name = c.name || '';
      const phone = c.phone || '';
      let full = c.full || '';
      if (!full && Array.isArray(c.region) && c.region.length) {
        full = c.region.join('') + (c.detailAddr || '');
      }
      if (!name || !phone || !full) return;
      this.address = { name, phone, full };
      this.mName = name;
      this.mPhone = phone;
      this.mAddr = full;
      this.autoFilled = true;
    },

    load() {
      this.loading = true;
      this.error = '';
      this.blocked = false;
      return api
        .productDetail({ id: this.id })
        .then((body) => {
          const raw = body.data || {};
          const mapped = fmt.mapProduct(raw, 0);
          this.loading = false;
          this.product = mapped;
          this.cover = fmt.coverUrl(raw.thumb, raw.id, 0);
          this.blocked = !mapped.payable;
          this.updateTotal();
          if (!this.blocked) this.checkMember();
        })
        .catch((err) => {
          reportTrace(err);
          this.loading = false;
          this.error = friendlyError(err);
        });
    },

    updateTotal() {
      const p = this.product;
      if (!p) return;
      const total = (Number(p.price) || 0) * this.num;
      this.subtotalText = fmt.formatMoney(total);
    },

    onMinus() {
      if (this.num <= 1) return;
      this.num -= 1;
      this.updateTotal();
    },

    onPlus() {
      if (this.num >= 99) {
        uni.showToast({ title: '单次最多购买 99 件', icon: 'none' });
        return;
      }
      this.num += 1;
      this.updateTotal();
    },

    chooseAddr() {
      if (typeof uni.chooseAddress !== 'function') {
        this.manual = true;
        return;
      }
      uni.chooseAddress({
        success: (res) => {
          const region = [res.provinceName, res.cityName, res.countyName].filter(Boolean);
          const detailAddr = res.detailInfo || '';
          const full = region.join('') + detailAddr;
          const addr = {
            name: res.userName || '',
            phone: res.telNumber || '',
            full
          };
          this.address = addr;
          this.mName = addr.name;
          this.mPhone = addr.phone;
          this.mAddr = addr.full;
          this.manual = false;
          this.autoFilled = false;
          this.submitError = '';
          saveContact({
            name: addr.name,
            phone: addr.phone,
            region,
            detailAddr,
            full
          });
        },
        fail: (err) => {
          const msg = (err && err.errMsg) || '';
          if (msg.indexOf('cancel') !== -1) return;
          this.manual = true;
        }
      });
    },

    toggleManual() {
      this.manual = !this.manual;
      this.submitError = '';
    },

    onMNameInput(e) {
      this.mName = e.detail.value;
    },

    onMPhoneInput(e) {
      this.mPhone = e.detail.value;
    },

    onMAddrInput(e) {
      this.mAddr = e.detail.value;
    },

    currentAddr() {
      if (this.manual) {
        const name = (this.mName || '').trim();
        const phone = (this.mPhone || '').trim();
        const full = (this.mAddr || '').trim();
        if (!name) return { err: '请填写收货人姓名' };
        if (!/^1[3-9]\d{9}$/.test(phone)) return { err: '请填写正确的手机号' };
        if (!full) return { err: '请填写收货地址' };
        return { name, phone, full };
      }
      const a = this.address;
      if (!a) return { err: '请选择收货地址' };
      if (!a.name) return { err: '请填写收货人姓名' };
      if (!/^1[3-9]\d{9}$/.test(a.phone)) return { err: '请填写正确的手机号' };
      if (!a.full) return { err: '请填写收货地址' };
      return a;
    },

    onSubmit() {
      if (this.submitting || this.blocked || !this.product) return;
      if (this.needAuthPhone) {
        uni.showToast({ title: '请先授权手机号后再下单', icon: 'none' });
        return;
      }
      if (!this.memberChecked && this.canPhoneAuth) {
        this.checkMember().then((need) => {
          if (need) {
            uni.showToast({ title: '请先授权手机号后再下单', icon: 'none' });
            return;
          }
          this.onSubmit();
        });
        return;
      }
      const a = this.currentAddr();
      if (a.err) {
        this.submitError = a.err;
        return;
      }
      const p = this.product;
      saveContact({ name: a.name, phone: a.phone, full: a.full });
      this.submitting = true;
      this.submitError = '';
      api
        .orderCreate({
          clientRequestId: this._clientRequestId,
          productId: p.id,
          num: this.num,
          contactName: a.name,
          contactPhone: a.phone,
          shipAddress: a.full
        })
        .then((res) => {
          const d = res.data || {};
          const orderSn = d.orderSn || '';
          const title = (p.code ? p.code + ' ' : '') + p.title;
          const amount = d.amount != null ? d.amount : (Number(p.price) || 0) * this.num;
          this.submitting = false;
          if (!orderSn) {
            this.submitError = '订单创建异常，请稍后重试';
            return;
          }
          track('order_create', orderSn);
          store.pendingPay = {
            orderSn,
            amount,
            payParams: d.payParams || null,
            title,
            num: this.num
          };
          if (d.payParams) {
            uni.navigateTo({
              url: '/packageOrder/pages/pay/cashier?orderSn=' + encodeURIComponent(orderSn)
            });
            return;
          }
          // 幂等命中已支付/已取消等非待支付单：直接去结果页核对服务端状态
          store.lastOrder = { orderSn, amount, title, num: this.num };
          uni.redirectTo({
            url: '/packageOrder/pages/pay/result?orderSn=' + encodeURIComponent(orderSn)
          });
        })
        .catch((err) => {
          reportTrace(err);
          if (err && err.code === 43001) {
            this._clientRequestId = fmt.uuid();
          }
          this.submitting = false;
          this.submitError = friendlyError(err);
        });
    },

    goQuote() {
      nav.toForm('quote', this.product ? this.product.rawTitle : '', 'mp:order-confirm');
    },

    goSample() {
      nav.toForm('sample', this.product ? this.product.rawTitle : '', 'mp:order-confirm');
    },

    goHome() {
      uni.reLaunch({ url: '/pages/index/index' });
    },

    callTel() {
      nav.callTel();
    },

    retry() {
      this.load();
    }
  }
};
</script>

<style>
/* 不可支付态 */
.blocked {
  margin: 32rpx;
  padding: 48rpx 36rpx 40rpx;
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-radius: 28rpx;
}

.blocked-code {
  display: block;
  font-size: 19rpx;
  color: var(--cyan);
  letter-spacing: 4rpx;
}

.blocked-title {
  display: block;
  margin-top: 12rpx;
  font-size: 38rpx;
  font-weight: 800;
  color: var(--ink);
}

.blocked-p {
  display: block;
  margin-top: 14rpx;
  font-size: 25rpx;
  color: var(--muted);
  line-height: 1.8;
}

.blocked-prod {
  display: flex;
  align-items: center;
  gap: 20rpx;
  margin-top: 28rpx;
  padding: 20rpx;
  background: #f8fbff;
  border: 2rpx solid var(--line);
  border-radius: 20rpx;
}

.blocked-img {
  width: 120rpx;
  height: 120rpx;
  border-radius: 16rpx;
  background: #e7eef8;
  flex-shrink: 0;
}

.blocked-info {
  flex: 1;
  min-width: 0;
}

.blocked-model {
  display: block;
  font-size: 24rpx;
  font-weight: 700;
  color: var(--cyan);
}

.blocked-name {
  display: block;
  margin-top: 6rpx;
  font-size: 28rpx;
  font-weight: 600;
  color: var(--ink);
  line-height: 1.5;
}

.blocked-btns {
  margin-top: 36rpx;
}

.blocked-home {
  margin-top: 28rpx;
  text-align: center;
  font-size: 24rpx;
  color: var(--blue);
}

/* 地址 */
.addr {
  display: flex;
  align-items: center;
  margin: 24rpx 32rpx 0;
  padding: 26rpx 24rpx;
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-radius: 24rpx;
}

.addr-badge {
  width: 76rpx;
  height: 76rpx;
  line-height: 72rpx;
  text-align: center;
  border-radius: 16rpx;
  background: #f1f7ff;
  border: 2rpx solid #cfe0f8;
  color: var(--blue);
  font-size: 19rpx;
  font-weight: 700;
  letter-spacing: 1rpx;
  flex-shrink: 0;
  margin-right: 20rpx;
}

.addr-main {
  flex: 1;
  min-width: 0;
}

.addr-name {
  font-size: 28rpx;
  font-weight: 700;
  color: var(--ink);
}

.addr-phone {
  margin-left: 12rpx;
  font-size: 24rpx;
  font-weight: 500;
  color: var(--muted);
}

.addr-text {
  display: block;
  margin-top: 6rpx;
  font-size: 24rpx;
  color: var(--muted);
  line-height: 1.6;
}

.addr-auto {
  display: block;
  margin-top: 4rpx;
  font-size: 20rpx;
  color: var(--dim);
}

.addr-empty {
  display: block;
  font-size: 28rpx;
  font-weight: 600;
  color: var(--ink);
}

.addr-hint {
  display: block;
  margin-top: 6rpx;
  font-size: 22rpx;
  color: var(--dim);
}

.addr-ar {
  width: 14rpx;
  height: 14rpx;
  border-top: 2rpx solid #b3c3d9;
  border-right: 2rpx solid #b3c3d9;
  transform: rotate(45deg);
  margin-left: 16rpx;
  flex-shrink: 0;
}

.addr-tools {
  display: flex;
  align-items: center;
  padding: 14rpx 44rpx 0;
  font-size: 23rpx;
}

.addr-tool {
  color: var(--blue);
}

.addr-dot {
  margin: 0 14rpx;
  color: var(--dim);
}

.manual {
  margin: 20rpx 32rpx 0;
  padding: 28rpx 24rpx 8rpx;
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-radius: 24rpx;
}

/* 商品 */
.item {
  margin: 24rpx 32rpx 0;
  padding: 28rpx 26rpx;
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-radius: 24rpx;
}

.item-head {
  display: flex;
  align-items: baseline;
  margin-bottom: 22rpx;
}

.item-h {
  font-size: 28rpx;
  font-weight: 700;
  color: var(--ink);
}

.item-en {
  margin-left: auto;
  font-size: 18rpx;
  color: var(--cyan);
  letter-spacing: 3rpx;
}

.item-prod {
  display: flex;
  align-items: center;
  gap: 20rpx;
}

.item-img {
  width: 140rpx;
  height: 140rpx;
  border-radius: 18rpx;
  background: #e7eef8;
  flex-shrink: 0;
}

.item-info {
  flex: 1;
  min-width: 0;
}

.item-code {
  display: block;
  font-size: 23rpx;
  font-weight: 700;
  color: var(--cyan);
}

.item-name {
  display: block;
  margin-top: 4rpx;
  font-size: 28rpx;
  font-weight: 600;
  color: var(--ink);
  line-height: 1.45;
}

.item-price {
  display: block;
  margin-top: 10rpx;
  font-size: 28rpx;
  font-weight: 700;
  color: var(--amber);
}

.qty-row {
  display: flex;
  align-items: center;
  margin-top: 24rpx;
  padding-top: 22rpx;
  border-top: 2rpx solid #eef3fa;
}

.qty-label {
  font-size: 25rpx;
  color: var(--muted);
}

.qty {
  margin-left: auto;
  display: flex;
  align-items: center;
  border: 2rpx solid var(--line);
  border-radius: 16rpx;
  overflow: hidden;
}

.qty-btn {
  width: 68rpx;
  height: 64rpx;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 34rpx;
  color: var(--ink);
  background: #f8fbff;
}

.qty-btn.off {
  color: #c9d6e8;
}

.qty-num {
  width: 76rpx;
  text-align: center;
  font-size: 28rpx;
  font-weight: 700;
  color: var(--ink);
}

.sum-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: 18rpx;
}

.sum-label {
  font-size: 25rpx;
  color: var(--muted);
}

.sum-val {
  font-size: 26rpx;
  color: var(--ink);
}

.sum-free {
  color: var(--cyan);
}

.sum-total {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  margin-top: 22rpx;
  padding-top: 20rpx;
  border-top: 2rpx solid #eef3fa;
}

.sum-total-label {
  font-size: 24rpx;
  color: var(--muted);
}

.sum-total-val {
  font-size: 40rpx;
  font-weight: 800;
  color: var(--amber);
}

/* 提示 */
.brief {
  margin: 24rpx 44rpx 0;
}

.brief-line {
  display: block;
  font-size: 21rpx;
  color: var(--dim);
  line-height: 1.8;
}

.brief-err {
  margin: 20rpx 32rpx 0;
}

.brief-links {
  display: flex;
  gap: 28rpx;
  padding: 20rpx 44rpx 0;
}

.brief-link {
  font-size: 23rpx;
  color: var(--blue);
}

.auth-tip {
  display: flex;
  align-items: center;
  margin: 20rpx 32rpx 0;
  padding: 20rpx 22rpx;
  background: #f1f7ff;
  border: 2rpx solid #c9dcff;
  border-radius: 18rpx;
}

.auth-tip-badge {
  width: 64rpx;
  height: 64rpx;
  line-height: 60rpx;
  text-align: center;
  border-radius: 14rpx;
  background: #ffffff;
  border: 2rpx solid #cfe0f8;
  color: var(--blue);
  font-size: 20rpx;
  font-weight: 700;
  flex-shrink: 0;
  margin-right: 18rpx;
}

.auth-tip-main {
  flex: 1;
  min-width: 0;
}

.auth-tip-title {
  display: block;
  font-size: 26rpx;
  font-weight: 700;
  color: var(--ink);
}

.auth-tip-sub {
  display: block;
  margin-top: 4rpx;
  font-size: 21rpx;
  color: var(--muted);
  line-height: 1.6;
}

.auth-pay {
  width: auto;
  margin: 0;
  padding: 0 20rpx;
}

/* 吸底支付条 */
.ctabar {
  position: fixed;
  left: 0;
  right: 0;
  bottom: 0;
  z-index: 99;
  display: flex;
  align-items: center;
  gap: 20rpx;
  background: #ffffff;
  border-top: 2rpx solid var(--line);
  padding: 16rpx 24rpx calc(16rpx + env(safe-area-inset-bottom));
}

.cta-amt {
  flex-shrink: 0;
  padding-left: 8rpx;
}

.cta-amt-label {
  display: block;
  font-size: 20rpx;
  color: var(--dim);
  line-height: 1.2;
}

.cta-amt-num {
  display: block;
  font-size: 34rpx;
  font-weight: 800;
  color: var(--amber);
  line-height: 1.3;
}

.cta-pay {
  flex: 1;
  height: 88rpx;
}

</style>
