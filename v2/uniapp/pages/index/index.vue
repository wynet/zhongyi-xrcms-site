<template>
  <view class="page has-tabbar">
    <!-- ① 顶部整体块：导航 + 标题 + 满宽大图，同一块蓝青磁贴 -->
    <view class="head-block">
      <zy-nav title="中亿泰昌" theme="clear" />

      <view class="hero">
        <text class="hero-kicker mono">SAMPLE FIRST · 寄样验证</text>
        <view class="hero-h1">
          <text class="hero-h1-a">特调定制</text>
          <text class="hero-h1-b">极速出样</text>
        </view>
        <text class="hero-p">Brady 博士主持研发 · 2013 创立于深圳 · 三大系列 300+ 型号常备现货</text>

        <swiper
          class="hero-swiper"
          :autoplay="true"
          :interval="5200"
          :duration="600"
          :circular="true"
          @change="onHeroChange"
        >
          <swiper-item v-for="item in heroSlides" :key="item.key">
            <view class="hero-slide">
              <view class="hero-fig">
                <image class="hero-img" :src="item.img" mode="aspectFit" />
                <view class="hero-scrim"></view>
                <view class="hero-corner"></view>
                <view class="hero-cap">
                  <text class="hero-cap-k mono">{{ item.kicker }}</text>
                  <text class="hero-cap-t">{{ item.title }}</text>
                </view>
              </view>
            </view>
          </swiper-item>
        </swiper>

        <view class="hero-dots">
          <view class="hero-dots-bar">
            <view
              v-for="(item, index) in heroSlides"
              :key="item.key"
              class="dot"
              :class="{ on: heroIndex === index }"
            ></view>
          </view>
          <text class="hero-idx mono">0{{ heroIndex + 1 }} / 03</text>
        </view>
      </view>
    </view>

    <!-- 搜索与快捷标签 -->
    <view class="wrap hero-search">
      <view class="search">
        <image class="search-ic" src="/static/icons/search.svg" mode="aspectFit" />
        <input
          class="search-input"
          :value="keyword"
          :focus="searchFocus"
          placeholder="搜索型号或场景，如 TC-101 除蜡水"
          placeholder-class="ph"
          placeholder-style="color:#a9bad2"
          confirm-type="search"
          @input="onKeywordInput"
          @confirm="onSearch"
          @blur="onSearchBlur"
        />
        <view class="search-btn" @tap="onSearch" hover-class="pressed">搜索</view>
      </view>
      <view class="tags">
        <text
          v-for="(tag, ti) in tags"
          :key="ti"
          class="tag"
          hover-class="pressed"
          @tap="goTag(tag)"
        >{{ tag }}</text>
      </view>

      <!-- 三条任务路径 -->
      <view class="tasks">
        <view class="task" hover-class="pressed" @tap="goTaskModel">按型号找</view>
        <view class="task" hover-class="pressed" @tap="goTaskProcess">按工艺找</view>
        <view class="task task-hot" hover-class="pressed" @tap="goEngineer">让工程师推荐</view>
      </view>
    </view>

    <!-- ② 工艺链三阶段 -->
    <view v-if="configReady && lines.length" id="process-chain" class="sec">
      <view class="sec-head">
        <text class="sec-title">工艺链</text>
        <text class="sec-en">PROCESS</text>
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
        <text class="sec-en">POPULAR</text>
        <view class="sec-more" @tap="goAllProducts">全部</view>
      </view>
      <view v-if="popularLoading" class="loading"><view class="spin"></view>LOADING</view>
      <view v-else-if="popularError" class="state">
        <text class="state-title">产品加载失败</text>
        <view class="state-desc">{{ popularError }}</view>
        <view class="state-btn" @tap="retryPopular">重新加载</view>
      </view>
      <scroll-view v-else class="swipe" :scroll-x="true">
        <view
          v-for="item in popular"
          :key="item.id"
          class="p-card"
          hover-class="pressed"
          @tap="goDetail(item.id)"
        >
          <view class="p-fig">
            <image class="p-img" :src="item.cover" mode="aspectFill" :lazy-load="true" />
            <text :class="['flag', item.payable ? 'flag-pay' : 'flag-inq', 'p-flag']">{{ item.payable ? '可直购' : '仅询价' }}</text>
          </view>
          <view class="p-body">
            <text v-if="item.code" class="p-code mono">{{ item.code }}</text>
            <text class="p-name">{{ item.title }}</text>
            <view class="p-foot">
              <text :class="['p-price', 'mono', item.payable ? '' : 'p-price-dim']">{{ item.payable ? item.priceText + ' 起' : '热线询价' }}</text>
              <view class="p-act" @tap.stop="goPopularAct(item)">{{ item.payable ? '购买' : '寄样' }}</view>
            </view>
          </view>
        </view>
      </scroll-view>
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
      <view v-else class="faq-list">
        <view
          v-for="(item, index) in faqs"
          :key="item.id"
          class="faq-card"
          :class="{ open: faqOpen === index }"
          @tap="toggleFaq(index)"
        >
          <view class="faq-row">
            <text class="faq-qn mono">Q{{ index + 1 }}</text>
            <view class="faq-main">
              <text class="faq-q">{{ item.question }}</text>
              <text v-if="faqOpen === index" class="faq-a">{{ item.answer }}</text>
            </view>
            <view class="faq-plus"></view>
          </view>
        </view>
        <view v-if="!faqs.length" class="empty faq-empty">暂无可展示的问题</view>
      </view>
    </view>

    <!-- ⑥ CTA（老版晴空蓝渐变） -->
    <view class="sec">
      <view class="cta">
        <text class="cta-en mono">SAMPLE / QUOTE</text>
        <text class="cta-title">需要产品报价或寄样试用？</text>
        <text class="cta-p">提交需求后，业务专员将尽快与您联系</text>
        <view class="cta-btns">
          <view class="btn cta-btn-a" hover-class="pressed" @tap="goQuote">申请报价</view>
          <view class="btn cta-btn-b" hover-class="pressed" @tap="goSample">申请寄样</view>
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
      heroSlides: [
        {
          key: 's1',
          img: '/static/img/p03.jpg',
          kicker: '01 / SURFACE',
          title: '除蜡水 · 除油粉'
        },
        {
          key: 's2',
          img: '/static/img/p05.jpg',
          kicker: '02 / ADDITIVE',
          title: '代铬 · 枪色添加剂'
        },
        {
          key: 's3',
          img: '/static/img/p11.jpg',
          kicker: '03 / PROTECT',
          title: '银保护剂 · 钝化封闭'
        }
      ],
      heroIndex: 0,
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
    onHeroChange(e) {
      this.heroIndex = e.detail.current || 0;
    },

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
        .productList({ page: 1, pageSize: 5, sort: 'inputtime', ord: 'desc' })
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

    goPopularAct(item) {
      if (item.payable) {
        nav.toDetail(item.id);
      } else {
        nav.toForm('sample', item.rawTitle, 'mp:home-popular');
      }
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
/* ---------- 顶部整体块（A+B 组合）：蓝青磁贴 + 满宽大图 ----------
   磁贴用高饱和蓝青渐变（接近原顶部色），两处 radial-gradient 做光斑，
   不用 blur，避免小程序端 GPU 高频渲染 */
.head-block {
  position: relative;
  padding-bottom: 28rpx;
  background:
    radial-gradient(420px 260px at 84% -4%, rgba(255, 255, 255, 0.22), transparent 62%),
    radial-gradient(360px 240px at -6% 30%, rgba(9, 74, 190, 0.28), transparent 60%),
    linear-gradient(135deg, #2f6fe8 0%, #2f8ae0 46%, #0fa8cc 100%);
}

.hero {
  padding: 20rpx 32rpx 0;
}

.hero-kicker {
  display: inline-block;
  font-size: 20rpx;
  font-weight: 600;
  letter-spacing: 2rpx;
  color: #ffffff;
  background: rgba(255, 255, 255, 0.16);
  border: 2rpx solid rgba(255, 255, 255, 0.28);
  border-radius: 24rpx;
  padding: 6rpx 18rpx;
}

.hero-h1 {
  margin-top: 18rpx;
  font-size: 42rpx;
  font-weight: 800;
  line-height: 1.34;
  color: #ffffff;
  letter-spacing: 1rpx;
}

.hero-h1-a {
  margin-right: 14rpx;
}

.hero-h1-b {
  display: inline-block;
  color: #ffffff;
  position: relative;
}

/* 渐变文字在部分低端机 WebView 上可能不生效，用铜色短线做品牌强调更稳 */
.hero-h1-b::after {
  content: '';
  position: absolute;
  left: 0;
  bottom: -10rpx;
  width: 92rpx;
  height: 6rpx;
  border-radius: 3rpx;
  background: #e0b070;
}

.hero-p {
  display: block;
  margin-top: 14rpx;
  font-size: 23rpx;
  line-height: 1.7;
  color: rgba(255, 255, 255, 0.86);
}

.hero-swiper {
  margin-top: 26rpx;
  height: 360rpx;
}

.hero-slide {
  height: 360rpx;
}

/* 满宽出血的大图卡片 */
.hero-fig {
  position: relative;
  height: 360rpx;
  border-radius: 24rpx;
  overflow: hidden;
  background: #ffffff;
  box-shadow: 0 18rpx 40rpx -22rpx rgba(9, 38, 96, 0.7);
}

.hero-img {
  width: 100%;
  height: 100%;
}

/* 底部渐变蒙版，标题压在图上 */
.hero-scrim {
  position: absolute;
  left: 0;
  right: 0;
  bottom: 0;
  height: 150rpx;
  background: linear-gradient(180deg, rgba(12, 34, 74, 0), rgba(12, 34, 74, 0.78));
}

/* 右上斜切铜角 */
.hero-corner {
  position: absolute;
  top: 0;
  right: 0;
  width: 0;
  height: 0;
  border-top: 64rpx solid #d19a4f;
  border-left: 64rpx solid transparent;
}

.hero-cap {
  position: absolute;
  left: 24rpx;
  right: 24rpx;
  bottom: 18rpx;
}

.hero-cap-k {
  display: block;
  font-size: 19rpx;
  font-weight: 700;
  letter-spacing: 2rpx;
  color: #ffe0b0;
}

.hero-cap-t {
  display: block;
  margin-top: 6rpx;
  font-size: 28rpx;
  font-weight: 700;
  color: #ffffff;
  line-height: 1.4;
}

.hero-dots {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: 20rpx;
}

.hero-dots-bar {
  display: flex;
  align-items: center;
}

.dot {
  width: 14rpx;
  height: 8rpx;
  border-radius: 4rpx;
  background: rgba(255, 255, 255, 0.38);
  margin-right: 8rpx;
  transition: width 0.25s ease, background 0.25s ease;
}

.dot.on {
  width: 44rpx;
  background: #ffffff;
}

.hero-idx {
  font-size: 20rpx;
  letter-spacing: 1rpx;
  color: rgba(255, 255, 255, 0.72);
}

/* ---------- 搜索 / 标签 / 任务入口 ---------- */
.hero-search {
  position: relative;
  z-index: 2;
  padding-top: 40rpx;
}

/* 搜索条上移压住磁贴底边，形成层次 */
.hero-search .search {
  margin-top: -40rpx;
  box-shadow: 0 16rpx 34rpx -20rpx rgba(19, 54, 122, 0.55);
  border-color: #e2ebf8;
}

.tags {
  display: flex;
  flex-wrap: wrap;
  gap: 12rpx;
  margin-top: 20rpx;
}

.tag {
  height: 48rpx;
  line-height: 44rpx;
  padding: 0 22rpx;
  border-radius: 24rpx;
  border: 2rpx solid var(--line);
  background: rgba(255, 255, 255, 0.72);
  font-size: 21rpx;
  color: var(--muted);
}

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
  border-radius: 34rpx;
  font-size: 23rpx;
  font-weight: 600;
  color: #ffffff;
  white-space: nowrap;
}

/* 三颗任务入口用实色区分：蓝 / 青 / 铜，避免整屏都是白底描边 */
.task:nth-child(1) {
  background: linear-gradient(120deg, #2f6fe8, #4a8ae8);
  box-shadow: 0 10rpx 20rpx -12rpx rgba(47, 111, 232, 0.85);
}

.task:nth-child(2) {
  background: linear-gradient(120deg, #0fa8cc, #22bcd8);
  box-shadow: 0 10rpx 20rpx -12rpx rgba(15, 168, 204, 0.85);
}

.task-hot {
  background: linear-gradient(120deg, #c9873a, #d9a45c);
  box-shadow: 0 10rpx 20rpx -12rpx rgba(201, 135, 58, 0.85);
}

/* ---------- 工艺链 ---------- */
.sec-meta {
  margin-left: auto;
  font-size: 20rpx;
  color: var(--dim);
  letter-spacing: 1rpx;
  font-family: var(--mono);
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
  border: 2rpx solid var(--line);
  border-radius: 22rpx;
}

.chain-fig {
  position: relative;
  height: 132rpx;
  border-radius: 14rpx;
  overflow: hidden;
  background: #eef4fc;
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
  background: rgba(20, 41, 75, 0.82);
  color: #ffffff;
  font-size: 18rpx;
  letter-spacing: 1rpx;
}

.chain-name {
  display: block;
  margin-top: 12rpx;
  font-size: 23rpx;
  font-weight: 700;
  color: var(--ink);
  line-height: 1.35;
}

.chain-sub {
  display: block;
  margin-top: 4rpx;
  font-size: 19rpx;
  color: var(--muted);
  line-height: 1.4;
}

/* ---------- 热门样品横滑（恢复老版大图卡） ----------
   scroll-view 横向滚动在微信小程序里必须靠 white-space:nowrap + 子项 inline-block，
   flex 在 scroll-view 上不生效（会竖排成一列） */
.swipe {
  display: block;
  width: auto;
  white-space: nowrap;
  margin: 0 -32rpx;
  padding: 0 32rpx 8rpx;
  box-sizing: border-box;
}

.p-card {
  position: relative;
  display: inline-block;
  vertical-align: top;
  white-space: normal;
  width: 300rpx;
  margin-right: 20rpx;
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-radius: 24rpx;
  overflow: hidden;
}

/* 左侧铜色竖条：给样本卡一个视觉锚点 */
.p-card::before {
  content: '';
  position: absolute;
  left: 0;
  top: 0;
  bottom: 0;
  width: 6rpx;
  background: #c9873a;
  z-index: 2;
}

.p-card:last-child {
  margin-right: 0;
}

.p-fig {
  position: relative;
  height: 200rpx;
  background: #e7eef8;
}

.p-img {
  width: 100%;
  height: 100%;
}

.p-flag {
  position: absolute;
  left: 16rpx;
  top: 16rpx;
  background: rgba(255, 255, 255, 0.94);
}

.p-body {
  padding: 18rpx 20rpx 22rpx;
}

.p-code {
  display: block;
  font-size: 22rpx;
  font-weight: 700;
  color: #b3732c;
  letter-spacing: 1rpx;
}

.p-name {
  margin-top: 6rpx;
  font-size: 26rpx;
  font-weight: 600;
  color: var(--ink);
  line-height: 1.4;
  white-space: normal;
  overflow: hidden;
  text-overflow: ellipsis;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  min-height: 72rpx;
}

.p-foot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: 14rpx;
  padding-top: 14rpx;
  border-top: 2rpx solid #eef3fa;
}

.p-price {
  font-size: 25rpx;
  font-weight: 700;
  color: var(--blue);
}

.p-price-dim {
  color: var(--dim);
  font-size: 22rpx;
  font-weight: 500;
}

.p-act {
  height: 48rpx;
  line-height: 48rpx;
  padding: 0 22rpx;
  border-radius: 24rpx;
  background: linear-gradient(120deg, #2f6fe8, #0fa8cc);
  color: #ffffff;
  font-size: 21rpx;
  font-weight: 600;
}

/* ---------- 数据条（对齐 H5：四张独立小卡） ---------- */
.stats-wrap {
  margin-top: 40rpx;
}

.stats {
  display: flex;
  gap: 14rpx;
}

.stat {
  flex: 1;
  min-width: 0;
  text-align: center;
  padding: 24rpx 8rpx 22rpx;
  background: #ffffff;
  border: 2rpx solid #e3edf9;
  border-radius: 22rpx;
  box-sizing: border-box;
}

.stat-num {
  display: block;
  font-size: 34rpx;
  font-weight: 800;
  color: var(--ink);
  line-height: 1.15;
  letter-spacing: -0.5rpx;
  position: relative;
  padding-bottom: 12rpx;
}

/* 数字下方铜色短线，形成节奏 */
.stat-num::after {
  content: '';
  display: block;
  width: 36rpx;
  height: 5rpx;
  margin: 10rpx auto 0;
  border-radius: 3rpx;
  background: #c9873a;
}

.stat-label {
  display: block;
  margin-top: 8rpx;
  font-size: 19rpx;
  color: var(--muted);
  line-height: 1.4;
}

/* ---------- FAQ（对齐 H5：每条独立白卡 + 卡间距） ---------- */
.faq-list {
  display: block;
}

.faq-card {
  margin-bottom: 16rpx;
  background: #ffffff;
  border: 2rpx solid #e3edf9;
  border-radius: 22rpx;
  overflow: hidden;
  transition: border-color 0.2s ease;
}

.faq-card:last-child {
  margin-bottom: 0;
}

.faq-card.open {
  border-color: #cfe0f8;
}

.faq-row {
  display: flex;
  align-items: flex-start;
  padding: 26rpx 24rpx;
}

.faq-qn {
  flex-shrink: 0;
  width: 62rpx;
  font-size: 23rpx;
  font-weight: 700;
  color: var(--blue);
  line-height: 1.55;
  letter-spacing: 0.5rpx;
}

.faq-main {
  flex: 1;
  min-width: 0;
}

.faq-q {
  display: block;
  font-size: 27rpx;
  font-weight: 700;
  color: var(--ink);
  line-height: 1.55;
}

.faq-a {
  display: block;
  margin-top: 14rpx;
  padding-top: 14rpx;
  border-top: 2rpx solid #f0f5fc;
  font-size: 24rpx;
  color: var(--muted);
  line-height: 1.85;
}

.faq-plus {
  position: relative;
  width: 28rpx;
  height: 28rpx;
  flex-shrink: 0;
  margin-left: 16rpx;
  margin-top: 10rpx;
}

.faq-plus::before,
.faq-plus::after {
  content: '';
  position: absolute;
  background: #8fa3c0;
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

.faq-card.open .faq-plus::after {
  transform: scaleY(0);
}

.faq-empty {
  margin: 0;
  border: 0;
}

/* ---------- CTA（对齐 H5：明亮蓝青渐变 + 白色主按钮 + 描边次按钮） ---------- */
.cta {
  padding: 38rpx 32rpx 34rpx;
  border-radius: 26rpx;
  background: linear-gradient(120deg, #2f6fe8, #0fa8cc);
  color: #ffffff;
  overflow: hidden;
  box-shadow: 0 16rpx 36rpx -20rpx rgba(47, 111, 232, 0.55);
}

.cta-en {
  display: block;
  font-size: 19rpx;
  letter-spacing: 3rpx;
  color: rgba(255, 255, 255, 0.78);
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
  color: rgba(255, 255, 255, 0.85);
  line-height: 1.7;
}

.cta-btns {
  display: flex;
  gap: 20rpx;
  margin-top: 28rpx;
}

.cta-btn-a {
  flex: 1;
  background: #ffffff;
  color: #2f6fe8;
  border-color: #ffffff;
  height: 84rpx;
  border-radius: 20rpx;
  font-weight: 700;
}

.cta-btn-b {
  flex: 1;
  background: rgba(255, 255, 255, 0.16);
  color: #ffffff;
  border-color: rgba(255, 255, 255, 0.8);
  height: 84rpx;
  border-radius: 20rpx;
  font-weight: 600;
}

/* ---------- 页脚 ---------- */
.foot {
  padding: 48rpx 32rpx 24rpx;
  text-align: center;
}

.foot-line {
  display: block;
  font-size: 22rpx;
  color: var(--muted);
  line-height: 1.9;
}

.foot-tel {
  color: var(--blue);
  font-weight: 700;
}

.foot-copy {
  display: block;
  margin-top: 12rpx;
  font-size: 19rpx;
  color: var(--dim);
  letter-spacing: 1rpx;
}
</style>
