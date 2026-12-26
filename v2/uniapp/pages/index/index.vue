<template>
  <view class="page has-tabbar">
    <zy-nav title="中亿泰昌" theme="ink" :brand="true" />

    <!-- ① 墨蓝工艺 Hero：任务入口 + 产品实拍 -->
    <view class="wrap hero-wrap">
      <view class="hero">
        <view class="hero-copy">
          <text class="hero-kicker mono">SINCE 2013 · 电镀耗材与精细化学品</text>
          <text class="hero-h1">选对药水，</text>
          <text class="hero-h1">镀层才稳定。</text>
          <text class="hero-p">前处理 · 电镀添加剂 · 后处理保护</text>
        </view>
        <view class="hero-fig">
          <image class="hero-img" src="/static/img/p05.jpg" mode="aspectFit" />
        </view>
        <view class="hero-search">
          <image class="hero-search-ic" src="/static/icons/search.svg" mode="aspectFit" />
          <input
            class="hero-search-input"
            :value="keyword"
            :focus="searchFocus"
            placeholder="输入型号 / 工艺问题，如 TC-1601"
            placeholder-class="ph"
            placeholder-style="color:#8ba0b8"
            confirm-type="search"
            @input="onKeywordInput"
            @confirm="onSearch"
            @blur="onSearchBlur"
          />
          <view class="hero-search-btn" hover-class="pressed" @tap="onSearch">查找</view>
        </view>
      </view>

      <!-- 三条任务路径 -->
      <view class="tasks">
        <view class="task" hover-class="pressed" @tap="goTaskModel">按型号找</view>
        <view class="task" hover-class="pressed" @tap="goTaskProcess">按工艺找</view>
        <view class="task task-hot" hover-class="pressed" @tap="goEngineer">让工程师推荐</view>
      </view>
    </view>

    <!-- 快捷搜索标签 -->
    <view class="wrap tags-wrap">
      <view class="tags">
        <text
          v-for="(tag, ti) in tags"
          :key="ti"
          class="tag"
          hover-class="pressed"
          @tap="goTag(tag)"
        >{{ tag }}</text>
      </view>
    </view>

    <!-- ② 工艺链三阶段（配置就绪且有数据才展示） -->
    <view v-if="configReady && lines.length" id="process-chain" class="sec">
      <view class="sec-head">
        <text class="sec-title">工艺链</text>
        <text class="sec-en">Process</text>
        <text class="sec-meta mono">{{ lines.length }} 个阶段</text>
      </view>
      <view class="chain">
        <view
          v-for="(item, index) in lines"
          :key="item.id"
          class="chain-card"
          hover-class="pressed"
          @tap="goLine(item.id)"
        >
          <view class="chain-fig">
            <image v-if="item.img" class="chain-img" :src="item.img" mode="aspectFill" :lazy-load="true" />
            <text class="chain-no mono">0{{ index + 1 }}</text>
          </view>
          <text class="chain-name">{{ item.name }}</text>
          <text v-if="item.sub" class="chain-sub">{{ item.sub }}</text>
        </view>
      </view>
    </view>

    <!-- ③ 热门样品：双列样本卡 -->
    <view class="sec">
      <view class="sec-head">
        <text class="sec-title">热门样品</text>
        <text class="sec-en">Popular</text>
        <view class="sec-more" @tap="goAllProducts">查看全部</view>
      </view>
      <view v-if="popularLoading" class="loading"><view class="spin"></view>LOADING</view>
      <view v-else-if="popularError" class="state">
        <text class="state-title">产品加载失败</text>
        <view class="state-desc">{{ popularError }}</view>
        <view class="state-btn" @tap="retryPopular">重新加载</view>
      </view>
      <view v-else class="pop-grid">
        <view
          v-for="item in popular"
          :key="item.id"
          class="pop-card"
          hover-class="pressed"
          @tap="goDetail(item.id)"
        >
          <image class="pop-img" :src="item.cover" mode="aspectFill" :lazy-load="true" />
          <view class="pop-body">
            <text v-if="item.code" class="pop-code mono">{{ item.code }}</text>
            <text class="pop-name">{{ item.title }}</text>
            <text :class="['pop-sub', item.payable ? '' : 'pop-sub-dim', 'mono']">{{ item.payable ? item.priceText + ' 起' : '仅询价 · 可寄样' }}</text>
          </view>
        </view>
      </view>
    </view>

    <!-- ④ 数据条 -->
    <view v-if="configReady && stats.length" class="wrap stats-wrap">
      <view class="stats">
        <view v-for="item in stats" :key="item.num" class="stat">
          <text class="stat-num mono">{{ item.num }}</text>
          <text class="stat-label">{{ item.label }}</text>
        </view>
      </view>
    </view>

    <!-- ⑤ 热门问题 -->
    <view class="sec">
      <view class="sec-head">
        <text class="sec-title">热门问题</text>
        <text class="sec-en">FAQ</text>
        <view class="sec-more" @tap="goFaq">全部</view>
      </view>
      <view v-if="faqLoading" class="loading"><view class="spin"></view>LOADING</view>
      <view v-else-if="faqError" class="state">
        <text class="state-title">问题加载失败</text>
        <view class="state-desc">{{ faqError }}</view>
        <view class="state-btn" @tap="retryFaq">重新加载</view>
      </view>
      <view v-else class="faq-card">
        <view
          v-for="(item, index) in faqs"
          :key="item.id"
          class="faq-row"
          :class="{ open: faqOpen === index }"
          @tap="toggleFaq(index)"
        >
          <text class="faq-qn mono">Q0{{ index + 1 }}</text>
          <view class="faq-main">
            <text class="faq-q">{{ item.question }}</text>
            <text v-if="faqOpen === index" class="faq-a">{{ item.answer }}</text>
          </view>
          <view class="faq-plus"></view>
        </view>
        <view v-if="!faqs.length" class="empty faq-empty">暂无可展示的问题</view>
      </view>
    </view>

    <!-- ⑥ CTA -->
    <view class="sec">
      <view class="cta">
        <text class="cta-en mono">SAMPLE / QUOTE</text>
        <text class="cta-title">需要产品报价或寄样试用？</text>
        <text class="cta-p">提交需求后，业务专员将尽快与您联系</text>
        <view class="cta-btns">
          <view class="btn cta-btn-a" hover-class="pressed" @tap="goSample">申请寄样</view>
          <view class="btn cta-btn-b" hover-class="pressed" @tap="goQuote">申请报价</view>
        </view>
      </view>
    </view>

    <!-- 页脚 -->
    <view class="foot">
      <text v-if="configReady && site.company" class="foot-line">{{ site.company }}</text>
      <text v-if="configReady && (site.addr || site.addrShort)" class="foot-line">{{ site.addr || site.addrShort }}</text>
      <text v-if="configReady && site.tel" class="foot-line">服务热线 <text class="foot-tel mono" @tap="callTel">{{ site.tel }}</text><text v-if="site.time">（{{ site.time }}）</text></text>
      <text v-if="configReady && site.email" class="foot-line">{{ site.email }}</text>
      <text class="foot-copy">© 2026 中亿泰昌 · 版权所有</text>
      <text v-if="configReady && site.icp" class="foot-copy">{{ site.icp }}</text>
    </view>

    <zy-tabbar :current="0" />
  </view>
</template>

<script>
import api from '../../common/api.js';
import appConfig from '../../common/appConfig.js';
import fmt from '../../common/format.js';
import nav from '../../common/nav.js';
import { friendlyError, reportTrace } from '../../common/request.js';
import { track } from '../../common/track.js';
import ZyNav from '../../components/zy-nav.vue';
import ZyTabbar from '../../components/zy-tabbar.vue';

export default {
  components: { ZyNav, ZyTabbar },
  data() {
    return {
      configReady: false,
      tags: ['除蜡水', '除油粉', '代铬添加剂', '枪色添加剂', '银保护剂'],
      lines: [],
      stats: [],
      site: {},
      keyword: '',
      searchFocus: false,
      popular: [],
      popularLoading: true,
      popularError: '',
      faqs: [],
      faqOpen: 0,
      faqLoading: true,
      faqError: ''
    };
  },

  onLoad() {
    this.syncAppConfig();
    this.loadPopular();
    this.loadFaq();
  },

  onShow() {
    // 后台改站点信息/栏目后，回到首页时刷新（60s 内节流）
    this.syncAppConfig();
  },

  onPullDownRefresh() {
    Promise.all([this.syncAppConfig(true), this.loadPopular(), this.loadFaq()]).then(() => {
      uni.stopPullDownRefresh();
    });
  },

  onShareAppMessage() {
    return {
      title: '中亿泰昌 · 电镀添加剂与表面处理化学品',
      path: '/pages/index/index'
    };
  },

  methods: {
    syncAppConfig(force) {
      return appConfig.loadConfig({ force: !!force }).then((ac) => {
        this.lines = ac.lines;
        this.stats = ac.stats;
        this.site = ac.site;
        this.configReady = true;
        return ac;
      });
    },

    loadPopular() {
      this.popularLoading = true;
      this.popularError = '';
      return api
        .productList({ page: 1, pageSize: 4, sort: 'inputtime', ord: 'desc' })
        .then((body) => {
          const list = (body.data && body.data.list) || [];
          this.popular = list.map((item, i) => fmt.mapProduct(item, i));
          this.popularLoading = false;
        })
        .catch((err) => {
          reportTrace(err);
          this.popularLoading = false;
          this.popularError = friendlyError(err);
        });
    },

    loadFaq() {
      this.faqLoading = true;
      this.faqError = '';
      return api
        .faqList({ page: 1, pageSize: 4 })
        .then((body) => {
          const list = (body.data && body.data.list) || [];
          this.faqs = list.map((item) => ({
            id: item.id,
            question: item.question || '',
            answer: item.answer || ''
          }));
          this.faqOpen = list.length ? 0 : -1;
          this.faqLoading = false;
        })
        .catch((err) => {
          reportTrace(err);
          this.faqLoading = false;
          this.faqError = friendlyError(err);
        });
    },

    onKeywordInput(e) {
      this.keyword = e.detail.value;
    },

    onSearchBlur() {
      this.searchFocus = false;
    },

    onSearch() {
      const kw = (this.keyword || '').trim();
      if (!kw) {
        uni.showToast({ title: '请输入型号或关键词', icon: 'none' });
        return;
      }
      track('search', kw);
      nav.toProductList({ kw, catid: 0 });
    },

    // 任务入口：按型号找 → 聚焦搜索框
    goTaskModel() {
      this.searchFocus = false;
      this.$nextTick(() => {
        this.searchFocus = true;
      });
      uni.pageScrollTo({ scrollTop: 0, duration: 200 });
    },

    // 任务入口：按工艺找 → 定位到工艺链
    goTaskProcess() {
      uni.pageScrollTo({ selector: '#process-chain', duration: 300 });
    },

    // 任务入口：让工程师推荐 → 带来源提交需求
    goEngineer() {
      track('task_engineer', 'mp:home');
      nav.toForm('quote', '', 'mp:home-engineer');
    },

    goTag(kw) {
      track('search', kw);
      nav.toProductList({ kw, catid: 0 });
    },

    goLine(id) {
      nav.toProductList({ catid: Number(id) });
    },

    goAllProducts() {
      nav.toProductList({ catid: 0 });
    },

    goDetail(id) {
      nav.toDetail(id);
    },

    toggleFaq(idx) {
      this.faqOpen = this.faqOpen === idx ? -1 : idx;
    },

    goFaq() {
      uni.reLaunch({ url: '/pages/faq/list' });
    },

    goQuote() {
      nav.toForm('quote', '', 'mp:home');
    },

    goSample() {
      nav.toForm('sample', '', 'mp:home');
    },

    retryPopular() {
      this.loadPopular();
    },

    retryFaq() {
      this.loadFaq();
    },

    callTel() {
      nav.callTel();
    }
  }
};
</script>

<style>
/* ---------- Hero ---------- */
.hero-wrap {
  padding-top: 12rpx;
}

.hero {
  position: relative;
  padding: 32rpx 30rpx 26rpx;
  background-color: #0f233d;
  background-image:
    linear-gradient(rgba(160, 205, 255, 0.07) 2rpx, transparent 2rpx),
    linear-gradient(90deg, rgba(160, 205, 255, 0.07) 2rpx, transparent 2rpx);
  background-size: 40rpx 40rpx;
  border-radius: 32rpx;
  overflow: hidden;
  color: #f2f7ff;
}

.hero-copy {
  position: relative;
  z-index: 2;
  width: 70%;
}

.hero-kicker {
  display: block;
  font-size: 18rpx;
  letter-spacing: 1.5rpx;
  color: #7fd9e8;
  line-height: 1.5;
}

.hero-h1 {
  display: block;
  margin-top: 4rpx;
  font-size: 46rpx;
  font-weight: 800;
  line-height: 1.2;
  letter-spacing: -0.5rpx;
  color: #ffffff;
}

.hero-h1:first-of-type {
  margin-top: 16rpx;
}

.hero-p {
  display: block;
  margin-top: 14rpx;
  font-size: 20rpx;
  color: #b7cde8;
  letter-spacing: 0.5rpx;
  line-height: 1.5;
}

.hero-fig {
  position: absolute;
  right: 22rpx;
  top: 30rpx;
  width: 188rpx;
  height: 224rpx;
  padding: 14rpx;
  background: #e9eef5;
  border-radius: 22rpx;
  transform: rotate(2.5deg);
  box-shadow: 0 16rpx 34rpx rgba(0, 0, 0, 0.25);
  z-index: 1;
}

.hero-img {
  width: 100%;
  height: 100%;
}

.hero-search {
  position: relative;
  z-index: 2;
  display: flex;
  align-items: center;
  height: 84rpx;
  margin-top: 28rpx;
  padding: 0 10rpx 0 22rpx;
  background: #ffffff;
  border-radius: 22rpx;
}

.hero-search-ic {
  width: 30rpx;
  height: 30rpx;
  flex-shrink: 0;
  margin-right: 14rpx;
}

.hero-search-input {
  flex: 1;
  min-width: 0;
  height: 80rpx;
  font-size: 24rpx;
  color: #0f233d;
}

.hero-search-btn {
  flex-shrink: 0;
  height: 64rpx;
  padding: 0 26rpx;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 16rpx;
  background: #b2662a;
  color: #ffffff;
  font-size: 24rpx;
  font-weight: 700;
}

/* ---------- 任务入口 ---------- */
.tasks {
  display: flex;
  gap: 14rpx;
  margin-top: 20rpx;
}

.task {
  flex: 1;
  height: 68rpx;
  display: flex;
  align-items: center;
  justify-content: center;
  background: #ffffff;
  border: 2rpx solid #cfdbe9;
  border-radius: 16rpx;
  font-size: 23rpx;
  color: #2c4566;
  white-space: nowrap;
}

.task-hot {
  color: #94501d;
  border-color: #e3c3a4;
  background: #f8ebdd;
  font-weight: 700;
}

.tags-wrap {
  margin-top: 20rpx;
}

.tags {
  display: flex;
  flex-wrap: wrap;
  gap: 12rpx;
}

.tag {
  height: 48rpx;
  line-height: 44rpx;
  padding: 0 20rpx;
  border-radius: 10rpx;
  border: 2rpx solid #cfdbe9;
  background: #ffffff;
  font-size: 21rpx;
  color: #5c728c;
}

/* ---------- 工艺链 ---------- */
.sec-meta {
  margin-left: auto;
  font-size: 20rpx;
  color: #8ba0b8;
  letter-spacing: 1rpx;
}

.chain {
  display: flex;
  gap: 14rpx;
}

.chain-card {
  flex: 1;
  min-width: 0;
  padding: 12rpx;
  background: #ffffff;
  border: 2rpx solid #cfdbe9;
  border-radius: 22rpx;
}

.chain-fig {
  position: relative;
  height: 132rpx;
  border-radius: 14rpx;
  overflow: hidden;
  background: #edf2f8;
}

.chain-img {
  width: 100%;
  height: 100%;
}

.chain-no {
  position: absolute;
  left: 10rpx;
  top: 10rpx;
  height: 34rpx;
  line-height: 34rpx;
  padding: 0 10rpx;
  border-radius: 8rpx;
  background: rgba(15, 35, 61, 0.84);
  color: #ffffff;
  font-size: 18rpx;
  letter-spacing: 1rpx;
}

.chain-name {
  display: block;
  margin-top: 12rpx;
  font-size: 23rpx;
  font-weight: 800;
  color: #0f233d;
  line-height: 1.35;
}

.chain-sub {
  display: block;
  margin-top: 4rpx;
  font-size: 19rpx;
  color: #5c728c;
  line-height: 1.4;
}

/* ---------- 热门样品 ---------- */
.pop-grid {
  display: flex;
  flex-wrap: wrap;
  gap: 16rpx;
}

.pop-card {
  width: calc((100% - 16rpx) / 2);
  display: flex;
  align-items: center;
  gap: 16rpx;
  padding: 16rpx;
  background: #ffffff;
  border: 2rpx solid #cfdbe9;
  border-radius: 22rpx;
  box-sizing: border-box;
}

.pop-img {
  width: 84rpx;
  height: 96rpx;
  flex-shrink: 0;
  border-radius: 12rpx;
  background: #edf2f8;
  border: 2rpx solid #e2eaf4;
}

.pop-body {
  flex: 1;
  min-width: 0;
}

.pop-code {
  display: block;
  font-size: 19rpx;
  font-weight: 700;
  color: #94501d;
  letter-spacing: 0.5rpx;
  line-height: 1.4;
}

.pop-name {
  display: block;
  margin-top: 4rpx;
  font-size: 24rpx;
  font-weight: 700;
  color: #0f233d;
  line-height: 1.35;
  overflow: hidden;
  text-overflow: ellipsis;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
}

.pop-sub {
  display: block;
  margin-top: 6rpx;
  font-size: 19rpx;
  font-weight: 700;
  color: #b2662a;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.pop-sub-dim {
  color: #8ba0b8;
  font-weight: 500;
}

/* ---------- 数据条 ---------- */
.stats-wrap {
  margin-top: 40rpx;
}

.stats {
  display: flex;
  background: #ffffff;
  border: 2rpx solid #cfdbe9;
  border-radius: 24rpx;
  padding: 28rpx 0;
}

.stat {
  flex: 1;
  text-align: center;
  border-right: 2rpx solid #e8eff7;
  padding: 0 6rpx;
}

.stat:last-child {
  border-right: 0;
}

.stat-num {
  display: block;
  font-size: 34rpx;
  font-weight: 700;
  color: #0f233d;
  line-height: 1.2;
}

.stat-label {
  display: block;
  margin-top: 8rpx;
  font-size: 19rpx;
  color: #5c728c;
  line-height: 1.45;
}

/* ---------- FAQ ---------- */
.faq-card {
  background: #ffffff;
  border: 2rpx solid #cfdbe9;
  border-radius: 24rpx;
  overflow: hidden;
}

.faq-row {
  display: flex;
  align-items: flex-start;
  padding: 26rpx 24rpx;
  border-bottom: 2rpx solid #e8eff7;
}

.faq-row:last-child {
  border-bottom: 0;
}

.faq-qn {
  flex-shrink: 0;
  width: 64rpx;
  font-size: 22rpx;
  font-weight: 700;
  color: #b2662a;
  line-height: 1.6;
}

.faq-main {
  flex: 1;
  min-width: 0;
}

.faq-q {
  display: block;
  font-size: 27rpx;
  font-weight: 700;
  color: #0f233d;
  line-height: 1.55;
}

.faq-a {
  display: block;
  margin-top: 12rpx;
  font-size: 24rpx;
  color: #5c728c;
  line-height: 1.8;
}

.faq-plus {
  position: relative;
  width: 28rpx;
  height: 28rpx;
  flex-shrink: 0;
  margin-left: 16rpx;
  margin-top: 8rpx;
}

.faq-plus::before,
.faq-plus::after {
  content: '';
  position: absolute;
  background: #8ba0b8;
  border-radius: 2rpx;
}

.faq-plus::before {
  left: 2rpx;
  right: 2rpx;
  top: 12rpx;
  height: 4rpx;
}

.faq-plus::after {
  top: 2rpx;
  bottom: 2rpx;
  left: 12rpx;
  width: 4rpx;
  transition: transform 0.2s ease;
}

.faq-row.open .faq-plus::after {
  transform: scaleY(0);
}

.faq-empty {
  margin: 0;
  border: 0;
}

/* ---------- CTA ---------- */
.cta {
  padding: 36rpx 32rpx 34rpx;
  border-radius: 28rpx;
  background-color: #0f233d;
  background-image:
    linear-gradient(rgba(160, 205, 255, 0.07) 2rpx, transparent 2rpx),
    linear-gradient(90deg, rgba(160, 205, 255, 0.07) 2rpx, transparent 2rpx);
  background-size: 40rpx 40rpx;
  color: #ffffff;
  overflow: hidden;
}

.cta-en {
  display: block;
  font-size: 19rpx;
  letter-spacing: 3rpx;
  color: #7fd9e8;
}

.cta-title {
  display: block;
  margin-top: 12rpx;
  font-size: 34rpx;
  font-weight: 800;
  line-height: 1.4;
}

.cta-p {
  display: block;
  margin-top: 10rpx;
  font-size: 23rpx;
  color: rgba(255, 255, 255, 0.72);
  line-height: 1.7;
}

.cta-btns {
  display: flex;
  gap: 20rpx;
  margin-top: 28rpx;
}

.cta-btn-a {
  flex: 1;
  height: 84rpx;
  background: #b2662a;
  border-color: #b2662a;
  color: #ffffff;
}

.cta-btn-b {
  flex: 1;
  height: 84rpx;
  background: rgba(255, 255, 255, 0.08);
  color: #ffffff;
  border-color: rgba(255, 255, 255, 0.55);
}

/* ---------- 页脚 ---------- */
.foot {
  padding: 48rpx 32rpx 24rpx;
  text-align: center;
}

.foot-line {
  display: block;
  font-size: 22rpx;
  color: #5c728c;
  line-height: 1.9;
}

.foot-tel {
  color: #94501d;
  font-weight: 700;
}

.foot-copy {
  display: block;
  margin-top: 12rpx;
  font-size: 19rpx;
  color: #8ba0b8;
  letter-spacing: 1rpx;
}
</style>
