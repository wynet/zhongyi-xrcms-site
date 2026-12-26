<template>
  <view class="page has-tabbar">
    <zy-nav title="产品中心" theme="brand" />

    <!-- 搜索 -->
    <view class="wrap top">
      <view class="search">
        <image class="search-ic" src="/static/icons/search.svg" mode="aspectFit" />
        <input
          class="search-input"
          :value="kwInput"
          placeholder="型号 / 名称 / 场景关键词"
          placeholder-class="ph"
          placeholder-style="color:#a9bad2"
          confirm-type="search"
          @input="onKeywordInput"
          @confirm="onSearch"
        />
        <view v-if="kw" class="kw-clear" hover-class="pressed" @tap="onClearKw">清除</view>
        <view class="search-btn" hover-class="pressed" @tap="onSearch">搜索</view>
      </view>
    </view>

    <!-- 系列 Tab（配置就绪后展示，远端失败则回退本地分类） -->
    <scroll-view v-if="configReady && lines.length" class="tabs" :scroll-x="true">
      <view class="tab" :class="{ on: catid === 0 }" @tap="onTab(0)">全部</view>
      <view
        v-for="item in lines"
        :key="item.id"
        class="tab"
        :class="{ on: catid === item.id }"
        @tap="onTab(item.id)"
      >{{ item.name }}</view>
    </scroll-view>

    <!-- 筛选条 -->
    <view class="wrap filters-wrap">
      <view class="filters">
        <view class="fchip" :class="{ on: filter === 'all' }" @tap="onFilter('all')">全部</view>
        <view class="fchip" :class="{ on: filter === 'pay' }" @tap="onFilter('pay')">可直购</view>
        <view class="fchip" :class="{ on: filter === 'inq' }" @tap="onFilter('inq')">仅询价</view>
        <text class="fcount mono">{{ countText }}</text>
      </view>
    </view>

    <!-- 首屏加载 -->
    <view v-if="loading" class="loading"><view class="spin"></view>LOADING</view>

    <!-- 错误 -->
    <view v-else-if="error" class="state">
      <text class="state-title">产品加载失败</text>
      <view class="state-desc">{{ error }}</view>
      <view class="state-btn" @tap="retry">重新加载</view>
    </view>

    <!-- 列表 -->
    <view v-else class="list">
      <view
        v-for="item in displayItems"
        :key="item.id"
        class="big-card"
        hover-class="pressed"
        @tap="goDetail(item.id)"
      >
        <view class="big-fig">
          <image class="big-img" :src="item.cover" mode="aspectFill" :lazy-load="true" />
          <text :class="['flag', item.payable ? 'flag-pay' : 'flag-inq', 'big-flag']">{{ item.payable ? '可直购 · 示例价' : '仅询价 · 特调定制' }}</text>
        </view>
        <view class="big-body">
          <view class="big-top">
            <text v-if="item.code" class="big-code mono">{{ item.code }}</text>
            <text v-if="item.catName" class="big-cat">{{ item.catName }}</text>
          </view>
          <text class="big-name">{{ item.title }}</text>
          <text v-if="item.description" class="big-desc">{{ item.description }}</text>
          <view class="big-foot">
            <text :class="['big-price', 'mono', item.payable ? '' : 'big-price-dim']">{{ item.payable ? item.priceText + ' 起' : '热线询价' }}</text>
            <view class="big-acts">
              <view class="btn btn-ghost btn-sm" hover-class="pressed" @tap.stop="goQuote(item.rawTitle)">询价</view>
              <view v-if="item.payable" class="btn btn-pri btn-sm" hover-class="pressed" @tap.stop="goDetail(item.id)">购买</view>
              <view v-else class="btn btn-pri btn-sm" hover-class="pressed" @tap.stop="goSample(item.rawTitle)">申请寄样</view>
            </view>
          </view>
        </view>
      </view>

      <view v-if="!displayItems.length" class="empty">
        <text>没有符合条件的产品</text>
        <view class="empty-act" hover-class="pressed" @tap="resetAll">查看全部产品</view>
      </view>

      <view v-if="displayItems.length && loadingMore" class="loading"><view class="spin"></view>LOADING</view>
      <view v-else-if="displayItems.length && hasMore" class="load-end">上拉加载更多</view>
      <view v-else-if="displayItems.length && !hasMore" class="load-end">— 已加载全部 —</view>
    </view>

    <zy-tabbar :current="1" />
  </view>
</template>

<script>
import cfg from '../../common/config.js';
import api from '../../common/api.js';
import appConfig from '../../common/appConfig.js';
import fmt from '../../common/format.js';
import nav from '../../common/nav.js';
import store from '../../common/store.js';
import { friendlyError, reportTrace } from '../../common/request.js';
import ZyNav from '../../components/zy-nav.vue';
import ZyTabbar from '../../components/zy-tabbar.vue';

export default {
  components: { ZyNav, ZyTabbar },
  data() {
    return {
      configReady: false,
      lines: [],
      catid: 0,
      kwInput: '',
      kw: '',
      filter: 'all',
      items: [],
      displayItems: [],
      total: 0,
      countText: '',
      page: 1,
      hasMore: false,
      loading: true,
      loadingMore: false,
      error: ''
    };
  },

  onLoad() {
    this._seq = 0;
    const q = store.productQuery;
    if (q) {
      store.productQuery = null;
      this.catid = q.catid ? Number(q.catid) : 0;
      this.kwInput = q.kw || '';
      this.kw = q.kw || '';
      this.filter = 'all';
    }
    this.syncConfig();
    this.reload();
  },

  onPullDownRefresh() {
    Promise.all([appConfig.loadConfig({ force: true }), this.reload()]).then(() => {
      this.applyConfig();
      uni.stopPullDownRefresh();
    });
  },

  onReachBottom() {
    this.loadMore();
  },

  methods: {
    applyConfig() {
      const ac = appConfig.getConfig();
      this.lines = ac.lines;
      this.configReady = true;
      const names = ac.catNames;
      if (this.items.length) {
        this.items = this.items.map((it) =>
          Object.assign({}, it, { catName: names[it.catid] || it.catName || '' })
        );
        this.applyFilter();
      }
    },

    syncConfig(force) {
      return appConfig.loadConfig({ force: !!force }).then(() => {
        this.applyConfig();
      });
    },

    buildParams(page) {
      const params = {
        page,
        pageSize: cfg.pageSize,
        sort: 'inputtime',
        ord: 'desc'
      };
      if (this.catid) params.catid = this.catid;
      if (this.kw) params.kw = this.kw;
      return params;
    },

    mapItem(raw, offset) {
      const item = fmt.mapProduct(raw, offset);
      item.catName = appConfig.isReady() ? appConfig.getConfig().catNames[raw.catid] || '' : '';
      return item;
    },

    reload() {
      const seq = ++this._seq;
      this.items = [];
      this.displayItems = [];
      this.total = 0;
      this.countText = '';
      this.page = 1;
      this.hasMore = false;
      this.loading = true;
      this.loadingMore = false;
      this.error = '';
      return api
        .productList(this.buildParams(1))
        .then((body) => {
          if (seq !== this._seq) return;
          const d = body.data || {};
          const list = (d.list || []).map((raw, i) => this.mapItem(raw, i));
          const p = d.pagination || {};
          this.items = list;
          this.total = p.total || 0;
          this.page = 1;
          this.hasMore = !!p.hasMore;
          this.loading = false;
          this.applyFilter();
        })
        .catch((err) => {
          if (seq !== this._seq) return;
          reportTrace(err);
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
        .productList(this.buildParams(next))
        .then((body) => {
          if (seq !== this._seq) return;
          const d = body.data || {};
          const offset = this.items.length;
          const list = (d.list || []).map((raw, i) => this.mapItem(raw, offset + i));
          const p = d.pagination || {};
          this.items = this.items.concat(list);
          this.page = next;
          this.hasMore = !!p.hasMore;
          this.loadingMore = false;
          this.applyFilter();
        })
        .catch((err) => {
          if (seq !== this._seq) return;
          reportTrace(err);
          this.loadingMore = false;
          uni.showToast({ title: friendlyError(err), icon: 'none' });
        });
    },

    applyFilter() {
      const f = this.filter;
      let display = this.items;
      if (f === 'pay') {
        display = this.items.filter((it) => it.payable);
      } else if (f === 'inq') {
        display = this.items.filter((it) => !it.payable);
      }
      this.displayItems = display;
      this.countText = f === 'all' ? '共 ' + this.total + ' 个型号' : '已筛出 ' + display.length + ' 个';
    },

    onKeywordInput(e) {
      this.kwInput = e.detail.value;
    },

    onSearch() {
      const kw = (this.kwInput || '').trim();
      this.kw = kw;
      this.filter = 'all';
      this.reload();
    },

    onClearKw() {
      this.kwInput = '';
      this.kw = '';
      this.filter = 'all';
      this.reload();
    },

    onTab(id) {
      if (Number(id) === this.catid) return;
      this.catid = Number(id);
      this.filter = 'all';
      this.reload();
    },

    onFilter(f) {
      if (f === this.filter) return;
      this.filter = f;
      this.applyFilter();
    },

    goDetail(id) {
      nav.toDetail(id);
    },

    goQuote(model) {
      nav.toForm('quote', model, 'mp:product-list');
    },

    goSample(model) {
      nav.toForm('sample', model, 'mp:product-list');
    },

    retry() {
      this.reload();
    },

    resetAll() {
      this.catid = 0;
      this.kwInput = '';
      this.kw = '';
      this.filter = 'all';
      this.reload();
    }
  }
};
</script>

<style>
.top {
  padding-top: 20rpx;
}

.kw-clear {
  flex-shrink: 0;
  padding: 0 18rpx;
  font-size: 22rpx;
  color: var(--muted);
}

/* 系列 Tab */
.tabs {
  display: flex;
  white-space: nowrap;
  margin-top: 24rpx;
  padding: 0 32rpx;
  border-bottom: 2rpx solid var(--line);
}

.tab {
  position: relative;
  flex-shrink: 0;
  padding: 22rpx 0 20rpx;
  margin-right: 44rpx;
  font-size: 27rpx;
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
  left: 0;
  right: 0;
  bottom: -2rpx;
  height: 5rpx;
  border-radius: 3rpx;
  background: linear-gradient(120deg, #2f6fe8, #0fa8cc);
}

/* 筛选 */
.filters-wrap {
  margin-top: 24rpx;
}

.filters {
  display: flex;
  align-items: center;
  gap: 14rpx;
}

.fchip {
  height: 56rpx;
  line-height: 52rpx;
  padding: 0 24rpx;
  border-radius: 28rpx;
  border: 2rpx solid var(--line);
  background: #ffffff;
  font-size: 23rpx;
  color: var(--muted);
}

.fchip.on {
  background: #14294b;
  border-color: #14294b;
  color: #ffffff;
  font-weight: 600;
}

.fcount {
  margin-left: auto;
  font-size: 21rpx;
  color: var(--dim);
  letter-spacing: 0.5rpx;
}

/* 列表卡 */
.list {
  padding: 24rpx 32rpx 0;
}

.big-card {
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-radius: 26rpx;
  overflow: hidden;
  margin-bottom: 24rpx;
}

.big-fig {
  position: relative;
  height: 300rpx;
  background: #e7eef8;
}

.big-img {
  width: 100%;
  height: 100%;
}

.big-flag {
  position: absolute;
  left: 20rpx;
  top: 20rpx;
  background: rgba(255, 255, 255, 0.94);
}

.big-body {
  padding: 24rpx 26rpx 26rpx;
}

.big-top {
  display: flex;
  align-items: center;
  gap: 16rpx;
}

.big-code {
  font-size: 24rpx;
  font-weight: 700;
  color: var(--cyan);
  letter-spacing: 1rpx;
}

.big-cat {
  font-size: 20rpx;
  color: var(--dim);
}

.big-name {
  display: block;
  margin-top: 8rpx;
  font-size: 32rpx;
  font-weight: 700;
  color: var(--ink);
  line-height: 1.45;
}

.big-desc {
  display: block;
  margin-top: 10rpx;
  font-size: 24rpx;
  color: var(--muted);
  line-height: 1.75;
}

.big-foot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: 22rpx;
  padding-top: 20rpx;
  border-top: 2rpx solid #eef3fa;
}

.big-price {
  font-size: 30rpx;
  font-weight: 700;
  color: var(--amber);
}

.big-price-dim {
  color: var(--dim);
  font-size: 24rpx;
  font-weight: 500;
}

.big-acts {
  display: flex;
  align-items: center;
  gap: 14rpx;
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
