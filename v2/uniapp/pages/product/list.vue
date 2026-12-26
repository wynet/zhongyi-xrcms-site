<template>
  <view class="page has-tabbar">
    <zy-nav title="产品中心" theme="light" />

    <!-- 搜索 -->
    <view class="wrap top">
      <view class="search">
        <image class="search-ic" src="/static/icons/search.svg" mode="aspectFit" />
        <input
          class="search-input"
          :value="kwInput"
          placeholder="搜索型号 / 产品名称 / 工艺问题"
          placeholder-class="ph"
          placeholder-style="color:#8fa3c0"
          confirm-type="search"
          @input="onKeywordInput"
          @confirm="onSearch"
        />
        <view v-if="kwInput" class="kw-clear" hover-class="pressed" @tap="onClearKw">清除</view>
        <view class="search-btn" hover-class="pressed" @tap="onSearch">搜索</view>
      </view>
    </view>

    <!-- 双筛选：工艺阶段 + 常见问题 -->
    <view class="wrap filter-box">
      <view v-if="configReady && lines.length" class="filter-line">
        <text class="filter-label">工艺阶段</text>
        <view class="pills">
          <view class="pill" :class="{ on: catid === 0 }" hover-class="pressed" @tap="onTab(0)">全部</view>
          <view
            v-for="item in lines"
            :key="item.id"
            class="pill"
            :class="{ on: catid === item.id }"
            hover-class="pressed"
            @tap="onTab(item.id)"
          >{{ shortName(item.name) }}</view>
        </view>
      </view>

      <view v-if="issues.length" class="filter-line">
        <text class="filter-label">常见问题</text>
        <view class="pills">
          <view
            v-for="(it, idx) in issues"
            :key="it.label"
            class="pill"
            :class="{ 'pill-warn-on': issueIndex === idx }"
            hover-class="pressed"
            @tap="onIssue(idx)"
          >{{ it.label }}</view>
        </view>
      </view>

      <view class="filter-line filter-line-last">
        <text class="filter-label">交易方式</text>
        <view class="pills">
          <view class="pill" :class="{ on: filter === 'all' }" hover-class="pressed" @tap="onFilter('all')">全部</view>
          <view class="pill" :class="{ on: filter === 'pay' }" hover-class="pressed" @tap="onFilter('pay')">可直购</view>
          <view class="pill" :class="{ on: filter === 'inq' }" hover-class="pressed" @tap="onFilter('inq')">仅询价</view>
        </view>
      </view>
    </view>

    <!-- 结果统计 -->
    <view class="result-meta">
      <text>{{ countText }}</text>
      <text v-if="issueIndex !== -1" class="result-reset" @tap="onClearKw">清除问题筛选</text>
      <text v-else>按工艺匹配</text>
    </view>

    <!-- 首屏加载 -->
    <view v-if="loading" class="loading"><view class="spin"></view>LOADING</view>

    <!-- 错误 -->
    <view v-else-if="error" class="state">
      <text class="state-title">产品加载失败</text>
      <view class="state-desc">{{ error }}</view>
      <view class="state-btn" @tap="retry">重新加载</view>
    </view>

    <!-- 样本卡列表 -->
    <view v-else class="list">
      <view
        v-for="item in displayItems"
        :key="item.id"
        class="sample-card"
        hover-class="pressed"
        @tap="goDetail(item.id)"
      >
        <view class="s-thumb">
          <image class="s-img" :src="item.cover" mode="aspectFit" :lazy-load="true" />
        </view>
        <view class="s-main">
          <view class="s-top">
            <text v-if="item.code" class="s-code mono">{{ item.code }}</text>
            <text class="s-badge" :class="item.payable ? 's-badge-buy' : 's-badge-ask'">{{ item.payable ? '可直购' : '仅询价' }}</text>
          </view>
          <text class="s-name">{{ item.title }}</text>
          <view class="s-tags">
            <text v-if="item.catName" class="s-tag">{{ item.catName }}</text>
            <text class="s-tag">特调定制</text>
            <text class="s-tag">免费寄样</text>
          </view>
          <view class="s-foot">
            <text :class="['s-price', 'mono', item.payable ? '' : 's-price-dim']">{{ item.payable ? item.priceText + ' 起' : '获取报价' }}</text>
            <text v-if="item.payable" class="s-act" @tap.stop="goSample(item.rawTitle)">申请寄样 →</text>
            <text v-else class="s-act" @tap.stop="goQuote(item.rawTitle)">要报价 →</text>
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
      // 常见问题筛选（本地关键词映射；后端提供工艺标签接口后可切换为服务端筛选）
      issues: cfg.issueFilters || [],
      issueIndex: -1,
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
    shortName(name) {
      // 「电镀前处理」→ 前处理、「后处理与表面防护」→ 后处理，便于筛选胶囊扫读
      const s = String(name || '').replace(/^电镀/, '').replace(/与.*$/, '');
      return s.slice(0, 4) || String(name || '');
    },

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
      this.issueIndex = -1;
      this.reload();
    },

    onClearKw() {
      this.kwInput = '';
      this.kw = '';
      this.filter = 'all';
      this.issueIndex = -1;
      this.reload();
    },

    onTab(id) {
      const next = Number(id);
      if (next === this.catid && this.issueIndex === -1) return;
      this.catid = next;
      this.filter = 'all';
      // 切换工艺阶段时清掉常见问题筛选词，避免组合过窄出现空结果
      if (this.issueIndex !== -1) {
        this.issueIndex = -1;
        this.kwInput = '';
        this.kw = '';
      }
      this.reload();
    },

    onIssue(idx) {
      // 再次点击已选问题 → 取消筛选
      if (this.issueIndex === idx) {
        this.issueIndex = -1;
        this.kwInput = '';
        this.kw = '';
        this.filter = 'all';
        this.reload();
        return;
      }
      const it = this.issues[idx];
      if (!it) return;
      this.issueIndex = idx;
      this.catid = 0;
      this.kwInput = it.kw || '';
      this.kw = it.kw || '';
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
      this.issueIndex = -1;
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
  padding: 0 16rpx;
  font-size: 22rpx;
  color: #5b7394;
}

/* ---------- 筛选盒 ---------- */
.filter-box {
  margin-top: 20rpx;
}

.filter-line {
  display: flex;
  align-items: flex-start;
  margin-bottom: 16rpx;
}

.filter-line-last {
  margin-bottom: 0;
}

.filter-label {
  width: 112rpx;
  flex-shrink: 0;
  padding-top: 12rpx;
  font-size: 21rpx;
  color: #5b7394;
  letter-spacing: 0.5rpx;
  line-height: 1.3;
}

.pills {
  flex: 1;
  min-width: 0;
  display: flex;
  flex-wrap: wrap;
  gap: 12rpx;
}

.pill {
  height: 52rpx;
  line-height: 48rpx;
  padding: 0 20rpx;
  border-radius: 10rpx;
  border: 2rpx solid #e3edf9;
  background: #ffffff;
  font-size: 22rpx;
  color: #375172;
  box-sizing: border-box;
}

.pill.on {
  background: #2f6fe8;
  border-color: #2f6fe8;
  color: #ffffff;
  font-weight: 700;
}

.pill-warn-on {
  background: #f2f7ff;
  border-color: #cfe0f8;
  color: #2f6fe8;
  font-weight: 700;
}

/* ---------- 结果统计 ---------- */
.result-meta {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 22rpx 32rpx 16rpx;
  font-size: 20rpx;
  color: #5b7394;
  letter-spacing: 0.5rpx;
}

.result-reset {
  color: #2f6fe8;
}

/* ---------- 样本卡 ---------- */
.list {
  padding: 0 32rpx;
}

.sample-card {
  display: flex;
  gap: 20rpx;
  margin-bottom: 18rpx;
  padding: 18rpx;
  background: #ffffff;
  border: 2rpx solid #e3edf9;
  border-radius: 24rpx;
}

.s-thumb {
  width: 176rpx;
  height: 184rpx;
  flex-shrink: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 10rpx;
  border-radius: 16rpx;
  background: #eef4fc;
  box-sizing: border-box;
}

.s-img {
  width: 100%;
  height: 100%;
}

.s-main {
  flex: 1;
  min-width: 0;
  display: flex;
  flex-direction: column;
}

.s-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12rpx;
}

.s-code {
  font-size: 30rpx;
  font-weight: 800;
  color: #14294b;
  letter-spacing: -0.5rpx;
  line-height: 1.2;
}

.s-badge {
  flex-shrink: 0;
  height: 36rpx;
  line-height: 32rpx;
  padding: 0 12rpx;
  border-radius: 8rpx;
  font-size: 18rpx;
  font-weight: 700;
  box-sizing: border-box;
}

.s-badge-buy {
  background: #f2fbfd;
  color: #0a7d96;
  border: 2rpx solid #c7e9f0;
}

.s-badge-ask {
  background: #f2f7ff;
  color: #2f6fe8;
  border: 2rpx solid #cfe0f8;
}

.s-name {
  display: block;
  margin-top: 8rpx;
  font-size: 27rpx;
  font-weight: 700;
  color: #14294b;
  line-height: 1.4;
  overflow: hidden;
  text-overflow: ellipsis;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
}

.s-tags {
  display: flex;
  flex-wrap: wrap;
  gap: 8rpx;
  margin-top: 10rpx;
}

.s-tag {
  font-size: 18rpx;
  color: #375172;
  background: #f5f9ff;
  border: 2rpx solid #e0eaf9;
  padding: 0 10rpx;
  height: 34rpx;
  line-height: 30rpx;
  border-radius: 6rpx;
  white-space: nowrap;
}

.s-foot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: auto;
  padding-top: 12rpx;
  border-top: 2rpx dashed #e3edf9;
}

.s-price {
  font-size: 23rpx;
  font-weight: 700;
  color: #2f6fe8;
}

.s-price-dim {
  color: #8fa3c0;
  font-weight: 500;
}

.s-act {
  font-size: 22rpx;
  font-weight: 700;
  color: #2f6fe8;
}

.empty-act {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  margin-top: 20rpx;
  height: 68rpx;
  padding: 0 36rpx;
  border-radius: 16rpx;
  background: #2f6fe8;
  color: #ffffff;
  font-size: 24rpx;
  font-weight: 600;
}
</style>
