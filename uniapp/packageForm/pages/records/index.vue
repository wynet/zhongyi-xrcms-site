<template>
  <view class="page">
    <zy-nav title="寄样与报价记录" theme="light" :back="true" />

    <!-- 类型筛选 -->
    <view class="ftabs">
      <view
        v-for="t in tabs"
        :key="t.value"
        class="ftab"
        :class="{ on: type === t.value }"
        @tap="onTab(t.value)"
      >{{ t.label }}</view>
    </view>

    <view v-if="loading" class="rc-loading"><view class="spin"></view>LOADING</view>

    <view v-else-if="needBind" class="rc-state">
      <text class="rc-state-title">尚未绑定会员</text>
      <view class="rc-state-desc">授权手机号后即可查看您的寄样与报价记录、继续支付寄样邮费。</view>
      <view class="rc-state-btn" hover-class="pressed" @tap="goProfile">去「我的」授权</view>
      <view class="rc-state-link" hover-class="pressed" @tap="goHome">返回首页</view>
    </view>

    <view v-else-if="error" class="rc-state">
      <text class="rc-state-title">记录加载失败</text>
      <view class="rc-state-desc">{{ error }}</view>
      <view class="rc-state-btn" hover-class="pressed" @tap="retry">重新加载</view>
    </view>

    <template v-else>
      <view v-if="items.length" class="rec-sum">共 {{ total }} 条记录</view>

      <view v-for="item in items" :key="item.leadId" class="rec">
        <view class="rec-head">
          <text class="rec-type" :class="item.type === 'sample' ? 't-sample' : 't-quote'">{{ item.typeName }}</text>
          <text class="rec-date mono">{{ item.dateText }}</text>
          <text class="rec-st" :class="item.statusCls">{{ item.followStatusText }}</text>
        </view>

        <view v-if="item.models.length" class="rec-models">
          <text v-for="m in item.models" :key="m" class="rec-model">{{ m }}</text>
        </view>
        <text v-else class="rec-title">未指定产品</text>

        <view class="rec-meta">
          <text class="rec-no mono">受理编号 #{{ item.leadId }}</text>
          <text class="rec-person">{{ item.name }} {{ item.phoneMasked }}</text>
        </view>

        <view v-if="item.type === 'sample' && item.fee > 0" class="rec-fee">
          <text class="rec-fee-label">寄样邮费</text>
          <text class="rec-fee-amt mono">¥{{ item.feeText }}</text>
          <text class="rec-pay" :class="item.payStatus === 2 ? 'paid' : 'wait'">{{ item.payStatusText }}</text>
          <view
            v-if="item.canPay"
            class="rec-paybtn"
            hover-class="pressed"
            @tap.stop="onPay(item)"
          >{{ payingId === item.leadId ? '支付中…' : '立即支付' }}</view>
        </view>

        <text v-if="item.type === 'sample' && item.payStatus === 1 && item.canPay" class="rec-tip">支付邮费后，业务专员将尽快为您安排寄样</text>
      </view>

      <view v-if="!items.length" class="rc-empty">
        <text class="rc-empty-title">{{ emptyText }}</text>
        <text class="rc-empty-desc">有样品或报价需求？可直接提交申请，进度会在这里同步。</text>
        <view class="rc-empty-btns">
          <view class="rc-empty-act" hover-class="pressed" @tap="goSample">申请寄样</view>
          <view class="rc-empty-act ghost" hover-class="pressed" @tap="goQuote">申请报价</view>
        </view>
      </view>

      <view v-if="items.length && loadingMore" class="rc-loading"><view class="spin"></view>LOADING</view>
      <view v-else-if="items.length && hasMore" class="load-end">上拉加载更多</view>
      <view v-else-if="items.length && !hasMore" class="load-end">— 已加载全部 —</view>
    </template>
  </view>
</template>

<script>
import api from '../../../common/api.js';
import fmt from '../../../common/format.js';
import nav from '../../../common/nav.js';
import { friendlyError, reportTrace } from '../../../common/request.js';
import { payLeadFee } from '../../../common/formPay.js';
import { track } from '../../../common/track.js';
import ZyNav from '../../../components/zy-nav.vue';

const TABS = [
  { label: '全部', value: '' },
  { label: '寄样', value: 'sample' },
  { label: '报价', value: 'quote' }
];

const FOLLOW_CLASS = ['st-wait', 'st-contact', 'st-ship', 'st-deal', 'st-invalid'];

export default {
  components: { ZyNav },
  data() {
    return {
      tabs: TABS,
      type: '',
      items: [],
      total: 0,
      page: 1,
      hasMore: false,
      loading: true,
      loadingMore: false,
      error: '',
      needBind: false,
      payingId: 0
    };
  },

  computed: {
    emptyText() {
      if (this.type === 'sample') return '暂无寄样记录';
      if (this.type === 'quote') return '暂无报价记录';
      return '暂无寄样或报价记录';
    }
  },

  onLoad() {
    this._seq = 0;
    this._loadedOnce = false;
    this.reload();
  },

  onShow() {
    if (this._loadedOnce) {
      this.reload();
    }
  },

  onPullDownRefresh() {
    this.reload().then(() => {
      uni.stopPullDownRefresh();
    });
  },

  onReachBottom() {
    this.loadMore();
  },

  methods: {
    mapItem(raw) {
      const type = raw.type === 'sample' ? 'sample' : 'quote';
      const fee = Number(raw.fee || 0);
      const payStatus = Number(raw.payStatus || 0);
      const follow = Number(raw.followStatus || 0);
      return {
        leadId: Number(raw.leadId || 0),
        type,
        typeName: raw.typeName || (type === 'sample' ? '寄样' : '报价'),
        name: raw.name || '',
        phoneMasked: raw.phoneMasked || '',
        productModel: raw.productModel || '',
        models: String(raw.productModel || '')
          .split(',')
          .map((s) => s.trim())
          .filter(Boolean),
        followStatus: follow,
        followStatusText: raw.followStatusText || '待跟进',
        statusCls: FOLLOW_CLASS[follow] || 'st-wait',
        payStatus,
        payStatusText: raw.payStatusText || (type === 'sample' ? (payStatus === 2 ? '已付邮费' : '待付邮费') : ''),
        fee,
        feeText: fmt.formatMoney(fee),
        dateText: fmt.formatTime(raw.createdAt),
        canPay: !!raw.canPay && type === 'sample' && payStatus === 1
      };
    },

    buildParams(page) {
      const params = { page, pageSize: 10 };
      if (this.type) params.type = this.type;
      return params;
    },

    reload() {
      const seq = ++this._seq;
      this.loading = true;
      this.loadingMore = false;
      this.error = '';
      this.needBind = false;
      if (!this.items.length) {
        this.items = [];
        this.total = 0;
      }
      return api
        .formList(this.buildParams(1))
        .then((body) => {
          if (seq !== this._seq) return;
          const d = body.data || {};
          const p = d.pagination || {};
          this.items = (d.list || []).map((raw) => this.mapItem(raw));
          this.total = Number(p.total || 0);
          this.page = 1;
          this.hasMore = !!p.hasMore;
          this.loading = false;
          this._loadedOnce = true;
        })
        .catch((err) => {
          if (seq !== this._seq) return;
          reportTrace(err);
          this._loadedOnce = true;
          if (err && err.code === 40400) {
            const msg = err.msg || '';
            if (msg.indexOf('会员') !== -1 || msg.indexOf('授权') !== -1 || msg.indexOf('手机号') !== -1) {
              this.loading = false;
              this.needBind = true;
              this.items = [];
              return;
            }
          }
          this.loading = false;
          this.error = friendlyError(err);
        });
    },

    loadMore() {
      if (!this.hasMore || this.loading || this.loadingMore) return;
      const seq = this._seq;
      const next = this.page + 1;
      this.loadingMore = true;
      api
        .formList(this.buildParams(next))
        .then((body) => {
          if (seq !== this._seq) return;
          const d = body.data || {};
          const p = d.pagination || {};
          const more = (d.list || []).map((raw) => this.mapItem(raw));
          this.items = this.items.concat(more);
          this.page = next;
          this.hasMore = !!p.hasMore;
          this.loadingMore = false;
        })
        .catch((err) => {
          if (seq !== this._seq) return;
          reportTrace(err);
          this.loadingMore = false;
          uni.showToast({ title: friendlyError(err), icon: 'none' });
        });
    },

    onTab(value) {
      if (this.type === value) return;
      this.type = value;
      this.items = [];
      this.reload();
    },

    onPay(item) {
      if (this.payingId) return;
      this.payingId = item.leadId;
      payLeadFee(item.leadId)
        .then((r) => {
          this.payingId = 0;
          if (r && Number(r.fee || 0) > 0 && Number(r.fee) !== Number(item.fee)) {
            item.fee = Number(r.fee);
            item.feeText = fmt.formatMoney(item.fee);
          }
          if (r && r.paid) {
            track('form_fee_paid', 'lead:' + item.leadId);
            uni.showToast({ title: '邮费已支付', icon: 'success' });
            this.reload();
            return;
          }
          if (r && r.cancelled) {
            uni.showToast({ title: '已取消支付', icon: 'none' });
            return;
          }
          if (r && r.confirming) {
            uni.showToast({ title: '支付确认中，请稍后下拉刷新', icon: 'none' });
            this.reload();
          }
        })
        .catch((err) => {
          this.payingId = 0;
          reportTrace(err);
          uni.showToast({ title: friendlyError(err), icon: 'none' });
        });
    },

    goSample() {
      nav.toForm('sample', '', 'mp:records');
    },

    goQuote() {
      nav.toForm('quote', '', 'mp:records');
    },

    goProfile() {
      uni.reLaunch({ url: '/pages/profile/index' });
    },

    goHome() {
      uni.reLaunch({ url: '/pages/index/index' });
    },

    retry() {
      this.reload();
    }
  }
};
</script>

<style>
.ftabs {
  display: flex;
  background: #ffffff;
  border-bottom: 2rpx solid var(--line);
}

.ftab {
  position: relative;
  flex: 1;
  text-align: center;
  padding: 24rpx 0 22rpx;
  font-size: 26rpx;
  color: var(--muted);
}

.ftab.on {
  color: var(--ink);
  font-weight: 700;
}

.ftab.on::after {
  content: '';
  position: absolute;
  left: 30%;
  right: 30%;
  bottom: -2rpx;
  height: 5rpx;
  border-radius: 3rpx;
  background: linear-gradient(120deg, #2f6fe8, #0fa8cc);
}

.rc-loading {
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 48rpx 0 32rpx;
  font-size: 21rpx;
  letter-spacing: 3rpx;
  color: var(--dim);
}

.rc-loading .spin {
  margin-bottom: 16rpx;
}

.rc-state {
  margin: 32rpx;
  padding: 64rpx 40rpx 52rpx;
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-radius: 28rpx;
  text-align: center;
}

.rc-state-title {
  display: block;
  font-size: 34rpx;
  font-weight: 800;
  color: var(--ink);
}

.rc-state-desc {
  margin-top: 18rpx;
  font-size: 25rpx;
  color: var(--muted);
  line-height: 1.8;
}

.rc-state-btn {
  margin-top: 36rpx;
  height: 84rpx;
  line-height: 80rpx;
  border-radius: 42rpx;
  background: linear-gradient(120deg, #2f6fe8, #0fa8cc);
  color: #ffffff;
  font-size: 27rpx;
  font-weight: 700;
}

.rc-state-link {
  margin-top: 24rpx;
  font-size: 24rpx;
  color: var(--blue);
}

.rec-sum {
  padding: 22rpx 32rpx 0;
  font-size: 22rpx;
  color: var(--dim);
}

.rec {
  margin: 20rpx 32rpx 0;
  padding: 26rpx;
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-radius: 24rpx;
}

.rec-head {
  display: flex;
  align-items: center;
  gap: 12rpx;
}

.rec-type {
  flex-shrink: 0;
  height: 38rpx;
  line-height: 34rpx;
  padding: 0 14rpx;
  border-radius: 19rpx;
  font-size: 19rpx;
  font-weight: 700;
}

.t-sample {
  background: #eef4ff;
  border: 2rpx solid #c9dcff;
  color: var(--blue);
}

.t-quote {
  background: #f0fbfd;
  border: 2rpx solid #c3e8f0;
  color: var(--cyan);
}

.rec-date {
  font-size: 21rpx;
  color: var(--dim);
  letter-spacing: 0.5rpx;
}

.rec-st {
  margin-left: auto;
  font-size: 22rpx;
  font-weight: 700;
  flex-shrink: 0;
}

.st-wait { color: var(--amber); }
.st-contact { color: var(--blue); }
.st-ship { color: var(--cyan); }
.st-deal { color: #1e7b3c; }
.st-invalid { color: var(--dim); }

.rec-title {
  display: block;
  margin-top: 16rpx;
  font-size: 29rpx;
  font-weight: 700;
  color: var(--ink);
  line-height: 1.5;
}

.rec-models {
  display: flex;
  flex-wrap: wrap;
  gap: 10rpx;
  margin-top: 16rpx;
}

.rec-model {
  max-width: 100%;
  padding: 6rpx 14rpx;
  box-sizing: border-box;
  border-radius: 10rpx;
  background: #f2f7ff;
  border: 2rpx solid #dbe8fb;
  font-size: 24rpx;
  font-weight: 600;
  line-height: 1.45;
  color: var(--ink);
  word-break: break-all;
  white-space: normal;
}

.rec-meta {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12rpx;
  margin-top: 10rpx;
  font-size: 21rpx;
  color: var(--dim);
}

.rec-no {
  flex-shrink: 0;
  letter-spacing: 0.5rpx;
}

.rec-person {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.rec-fee {
  display: flex;
  align-items: center;
  gap: 10rpx;
  margin-top: 20rpx;
  padding-top: 20rpx;
  border-top: 2rpx solid #eef3fa;
}

.rec-fee-label {
  font-size: 22rpx;
  color: var(--muted);
}

.rec-fee-amt {
  font-size: 30rpx;
  font-weight: 800;
  color: var(--amber);
}

.rec-pay {
  margin-left: auto;
  font-size: 21rpx;
  font-weight: 700;
}

.rec-pay.paid { color: #1e7b3c; }
.rec-pay.wait { color: var(--amber); }

.rec-paybtn {
  height: 60rpx;
  line-height: 56rpx;
  padding: 0 24rpx;
  border-radius: 30rpx;
  background: var(--blue);
  border: 2rpx solid var(--blue);
  color: #ffffff;
  font-size: 22rpx;
  font-weight: 700;
  flex-shrink: 0;
}

.rec-tip {
  display: block;
  margin-top: 14rpx;
  font-size: 21rpx;
  color: var(--dim);
  line-height: 1.65;
}

.rc-empty {
  margin: 32rpx;
  padding: 64rpx 40rpx 52rpx;
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-radius: 28rpx;
  text-align: center;
}

.rc-empty-title {
  display: block;
  font-size: 32rpx;
  font-weight: 800;
  color: var(--ink);
}

.rc-empty-desc {
  display: block;
  margin-top: 14rpx;
  font-size: 24rpx;
  color: var(--muted);
  line-height: 1.75;
}

.rc-empty-btns {
  display: flex;
  gap: 20rpx;
  margin-top: 34rpx;
}

.rc-empty-act {
  flex: 1;
  height: 84rpx;
  line-height: 80rpx;
  border-radius: 42rpx;
  background: linear-gradient(120deg, #2f6fe8, #0fa8cc);
  color: #ffffff;
  font-size: 27rpx;
  font-weight: 700;
}

.rc-empty-act.ghost {
  background: #ffffff;
  border: 2rpx solid #c9dcff;
  color: var(--ink);
}

.load-end {
  padding: 32rpx 0 44rpx;
  text-align: center;
  font-size: 21rpx;
  color: var(--dim);
  letter-spacing: 1rpx;
}
</style>
