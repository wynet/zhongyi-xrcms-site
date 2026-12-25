<template>
  <view class="page">
    <zy-nav title="我的订单" theme="light" :back="true" />

    <!-- 状态 Tab -->
    <scroll-view class="tabs" :scroll-x="true">
      <view
        v-for="item in tabs"
        :key="item.value"
        class="tab"
        :class="{ on: status === item.value }"
        @tap="onTab(item.value)"
      >{{ item.label }}</view>
    </scroll-view>

    <view v-if="loading" class="loading"><view class="spin"></view>LOADING</view>

    <view v-else-if="needBind" class="state">
      <text class="state-title">尚未绑定会员</text>
      <view class="state-desc">授权手机号后即可查看您的历史订单与物流状态。</view>
      <view class="state-btn" @tap="goProfile">去「我的」授权</view>
      <view class="state-link" @tap="goHome">返回首页</view>
    </view>

    <view v-else-if="error" class="state">
      <text class="state-title">订单加载失败</text>
      <view class="state-desc">{{ error }}</view>
      <view class="state-btn" @tap="retry">重新加载</view>
    </view>

    <template v-else>
      <view class="list">
        <view
          v-for="(item, index) in items"
          :key="item.orderSn"
          class="o-card"
          hover-class="pressed"
          @tap="tapOrder(index)"
        >
          <view class="o-head">
            <text class="o-date mono">{{ item.dateText }}</text>
            <text class="o-st" :class="item.statusCls">{{ item.statusName }}</text>
          </view>
          <text class="o-title">{{ item.title }}</text>
          <view class="o-meta">
            <text class="o-type">{{ item.typeLabel }}</text>
            <text class="o-sn mono">{{ item.orderSn }}</text>
          </view>
          <view class="o-foot">
            <text class="o-amt-label">订单金额</text>
            <text class="o-amt mono">¥{{ item.amountText }}</text>
            <view class="o-detail">查看状态</view>
          </view>
        </view>

        <view v-if="!items.length" class="empty">
          <text>暂无订单记录</text>
          <view class="empty-act" hover-class="pressed" @tap="goProducts">去逛逛产品</view>
        </view>

        <view v-if="items.length && loadingMore" class="loading"><view class="spin"></view>LOADING</view>
        <view v-else-if="items.length && hasMore" class="load-end">上拉加载更多</view>
        <view v-else-if="items.length && !hasMore" class="load-end">— 已加载全部 —</view>
      </view>
    </template>
  </view>
</template>

<script>
import api from '../../../common/api.js';
import fmt from '../../../common/format.js';
import nav from '../../../common/nav.js';
import { friendlyError, reportTrace } from '../../../common/request.js';
import ZyNav from '../../../components/zy-nav.vue';

const STATUS_TABS = [
  { label: '全部', value: '' },
  { label: '待支付', value: '0' },
  { label: '已支付', value: '1' },
  { label: '已发货', value: '2' },
  { label: '已完成', value: '3' },
  { label: '已取消', value: '5' }
];

export default {
  components: { ZyNav },
  data() {
    return {
      tabs: STATUS_TABS,
      status: '',
      items: [],
      total: 0,
      page: 1,
      hasMore: false,
      loading: true,
      loadingMore: false,
      error: '',
      needBind: false
    };
  },

  onLoad() {
    this._seq = 0;
    this.reload();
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
    mapOrder(raw) {
      const status = Number(raw.status);
      let cls = 'st-gray';
      if (status === 0) cls = 'st-wait';
      else if (status === 1) cls = 'st-paid';
      else if (status === 2) cls = 'st-ship';
      else if (status === 3) cls = 'st-done';
      return {
        orderSn: raw.orderSn || '',
        status,
        statusName: raw.statusName || '',
        statusCls: cls,
        typeLabel: raw.type === 'product' ? '直购' : raw.type === 'sample' ? '寄样' : '订单',
        amountText: fmt.formatMoney(raw.amount),
        title: raw.title || '订单',
        shipAddress: raw.shipAddress || '',
        dateText: fmt.formatTime(raw.inputtime || raw.payTime),
        payText: raw.payTime ? fmt.formatTime(raw.payTime) : ''
      };
    },

    buildParams(page) {
      const params = { page, pageSize: 10 };
      if (this.status !== '') {
        params.status = Number(this.status);
      }
      return params;
    },

    reload() {
      const seq = ++this._seq;
      this.items = [];
      this.total = 0;
      this.page = 1;
      this.hasMore = false;
      this.loading = true;
      this.loadingMore = false;
      this.error = '';
      this.needBind = false;
      return api
        .orderList(this.buildParams(1))
        .then((body) => {
          if (seq !== this._seq) return;
          const d = body.data || {};
          const list = (d.list || []).map((raw) => this.mapOrder(raw));
          const p = d.pagination || {};
          this.items = list;
          this.total = p.total || 0;
          this.page = 1;
          this.hasMore = !!p.hasMore;
          this.loading = false;
        })
        .catch((err) => {
          if (seq !== this._seq) return;
          reportTrace(err);
          if (err && err.code === 40400) {
            const msg = err.msg || '';
            if (msg.indexOf('会员') !== -1 || msg.indexOf('授权') !== -1 || msg.indexOf('手机号') !== -1) {
              this.loading = false;
              this.needBind = true;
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
        .orderList(this.buildParams(next))
        .then((body) => {
          if (seq !== this._seq) return;
          const d = body.data || {};
          const list = (d.list || []).map((raw) => this.mapOrder(raw));
          const p = d.pagination || {};
          this.items = this.items.concat(list);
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
      if (value === this.status) return;
      this.status = value;
      this.reload();
    },

    tapOrder(idx) {
      const item = this.items[idx];
      if (!item) return;
      uni.showLoading({ title: '查询中' });
      api
        .orderStatus({ orderSn: item.orderSn })
        .then((body) => {
          uni.hideLoading();
          const d = body.data || {};
          const lines = [
            '订单号：' + (d.orderSn || item.orderSn),
            '状态：' + (d.statusName || item.statusName),
            '金额：¥' + fmt.formatMoney(d.amount != null ? d.amount : item.amount),
            d.payTime ? '支付时间：' + fmt.formatTime(d.payTime) : '',
            d.shipCompany || d.shipNo ? '物流：' + (d.shipCompany || '') + ' ' + (d.shipNo || '') : '',
            item.shipAddress ? '收货地址：' + item.shipAddress : ''
          ].filter((s) => !!s);
          uni.showModal({
            title: '订单详情',
            content: lines.join('\n'),
            confirmText: '联系客服',
            cancelText: '关闭',
            success: (res) => {
              if (res.confirm) nav.callTel();
            }
          });
        })
        .catch((err) => {
          uni.hideLoading();
          reportTrace(err);
          uni.showToast({ title: friendlyError(err), icon: 'none' });
        });
    },

    goHome() {
      uni.reLaunch({ url: '/pages/index/index' });
    },

    goProducts() {
      uni.reLaunch({ url: '/pages/product/list' });
    },

    goProfile() {
      uni.reLaunch({ url: '/pages/profile/index' });
    },

    callTel() {
      nav.callTel();
    },

    retry() {
      this.reload();
    }
  }
};
</script>

<style>
.tabs {
  display: flex;
  white-space: nowrap;
  padding: 0 24rpx;
  background: #ffffff;
  border-bottom: 2rpx solid var(--line);
}

.tab {
  position: relative;
  flex-shrink: 0;
  padding: 24rpx 18rpx 22rpx;
  margin-right: 12rpx;
  font-size: 26rpx;
  color: var(--muted);
}

.tab:last-child {
  margin-right: 0;
}

.tab.on {
  color: var(--ink);
  font-weight: 700;
}

.tab.on::after {
  content: '';
  position: absolute;
  left: 18rpx;
  right: 18rpx;
  bottom: -2rpx;
  height: 5rpx;
  border-radius: 3rpx;
  background: linear-gradient(120deg, #2f6fe8, #0fa8cc);
}

.list {
  padding: 24rpx 32rpx 0;
}

.o-card {
  margin-bottom: 20rpx;
  padding: 26rpx;
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-radius: 24rpx;
}

.o-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.o-date {
  font-size: 21rpx;
  color: var(--dim);
  letter-spacing: 0.5rpx;
}

.o-st {
  font-size: 22rpx;
  font-weight: 700;
}

.st-wait { color: var(--amber); }
.st-paid { color: var(--blue); }
.st-ship { color: var(--cyan); }
.st-done { color: #1e7b3c; }
.st-gray { color: var(--dim); }

.o-title {
  display: block;
  margin-top: 16rpx;
  font-size: 29rpx;
  font-weight: 700;
  color: var(--ink);
  line-height: 1.5;
}

.o-meta {
  display: flex;
  align-items: center;
  gap: 14rpx;
  margin-top: 12rpx;
}

.o-type {
  flex-shrink: 0;
  height: 38rpx;
  line-height: 34rpx;
  padding: 0 14rpx;
  border-radius: 19rpx;
  border: 2rpx solid #c9dcff;
  background: #eef4ff;
  color: var(--blue);
  font-size: 19rpx;
  font-weight: 600;
}

.o-sn {
  flex: 1;
  min-width: 0;
  font-size: 20rpx;
  color: var(--dim);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.o-foot {
  display: flex;
  align-items: center;
  margin-top: 22rpx;
  padding-top: 20rpx;
  border-top: 2rpx solid #eef3fa;
}

.o-amt-label {
  font-size: 22rpx;
  color: var(--muted);
  margin-right: 12rpx;
}

.o-amt {
  font-size: 30rpx;
  font-weight: 700;
  color: var(--amber);
}

.o-detail {
  margin-left: auto;
  height: 56rpx;
  line-height: 52rpx;
  padding: 0 24rpx;
  border-radius: 28rpx;
  border: 2rpx solid var(--line-strong);
  background: #ffffff;
  font-size: 22rpx;
  color: var(--ink);
}

.empty-act {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  margin-top: 20rpx;
  height: 68rpx;
  padding: 0 36rpx;
  border-radius: 34rpx;
  background: linear-gradient(120deg, #2f6fe8, #0fa8cc);
  color: #ffffff;
  font-size: 24rpx;
  font-weight: 600;
}


/* uni-app 横滑适配：scroll-view 内用 inline-block 替代 flex，规避各端 enable-flex 差异 */
.tabs { display: block; white-space: nowrap; }
.tabs .tab { display: inline-block; vertical-align: top; }

</style>
