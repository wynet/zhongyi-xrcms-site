<template>
  <view class="page has-tabbar">
    <!-- ① 顶部：厂区实拍 + 蓝调叠色 + 悬浮样品卡轮播 -->
    <view class="hero">
      <image class="hero-photo" src="/static/img/hero-line.jpg" mode="aspectFill" />
      <view class="hero-veil"></view>
      <view class="hero-grid"></view>

      <view class="hero-nav">
        <zy-nav title="中亿泰昌" theme="clear" :logo="logo" />
      </view>

      <view class="hero-copy">
        <text class="hero-kicker mono">SINCE 2013 · SHENZHEN</text>
        <view class="hero-h1">
          <text class="hero-h1-a">特调定制</text>
          <text class="hero-h1-b">极速出样</text>
        </view>
        <text class="hero-p">美国 Brady 化学博士主持研发 · 三大系列 300+ 涂镀添加剂一站供应</text>
        <view class="hero-chips">
          <view class="hero-chip">
            <text class="hero-chip-n mono">300+</text>
            <text class="hero-chip-l">型号常备</text>
          </view>
          <view class="hero-chip">
            <text class="hero-chip-n mono">48h</text>
            <text class="hero-chip-l">寄样发出</text>
          </view>
          <view class="hero-chip">
            <text class="hero-chip-n mono">1对1</text>
            <text class="hero-chip-l">工程师调校</text>
          </view>
        </view>
      </view>
    </view>

    <!-- 悬浮样品卡（轮播），压在实拍图下沿 -->
    <view class="wrap sample-wrap">
      <swiper
        class="sample-swiper"
        :autoplay="true"
        :interval="5200"
        :duration="600"
        :circular="true"
        @change="onHeroChange"
      >
        <swiper-item v-for="item in heroSlides" :key="item.key">
          <view class="sample-card" hover-class="pressed" @tap="goHero(item)">
            <view class="sample-fig">
              <image class="sample-img" :src="item.img" mode="aspectFit" />
            </view>
            <view class="sample-body">
              <text class="sample-k mono">{{ item.kicker }}</text>
              <text class="sample-t">{{ item.title }}</text>
              <text class="sample-d">{{ item.desc }}</text>
            </view>
            <view class="sample-ar"></view>
          </view>
        </swiper-item>
      </swiper>
      <view class="sample-dots">
        <view
          v-for="(item, index) in heroSlides"
          :key="item.key"
          class="dot"
          :class="{ on: heroIndex === index }"
        ></view>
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
      // 品牌标识：来自后台 site/config 的 logo（与 H5/PC 的 SITE_LOGO 同源），为空则显示文字标题
      logo: '',
      // 顶部样品卡：优先展示后台推荐（product/list 按后台排序取前 3 个），接口失败或为空时用本地兜底
      heroProducts: [],
      heroFallback: [
        {
          key: 's1',
          id: 0,
          img: '/static/img/p03.jpg',
          kicker: '01 / 电镀前处理',
          title: '除蜡水 · 除油粉',
          desc: '金属基材前处理，镀层更贴合'
        },
        {
          key: 's2',
          id: 0,
          img: '/static/img/p05.jpg',
          kicker: '02 / 电镀添加剂',
          title: '代铬 · 枪色添加剂',
          desc: '300+ 型号现货，参数可比对'
        },
        {
          key: 's3',
          id: 0,
          img: '/static/img/p11.jpg',
          kicker: '03 / 后处理与表面防护',
          title: '银保护剂 · 钝化封闭',
          desc: '后防护耐蚀，延展亮光表现'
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

  computed: {
    // 顶部样品卡数据：后台推荐产品优先；未拉到数据时回退本地兜底幻灯
    heroSlides() {
      if (!this.heroProducts.length) return this.heroFallback;
      return this.heroProducts.map((p, i) => {
        const line = this.lines.find((l) => Number(l.id) === Number(p.catid));
        const fallbackDesc = p.payable ? p.priceText + ' 起 · 可在线下单' : '仅询价 · 支持申请寄样';
        return {
          key: 'p' + p.id,
          id: p.id,
          img: p.cover,
          kicker: '0' + (i + 1) + ' / ' + ((line && line.name) || '推荐产品'),
          title: p.rawTitle || p.title || '',
          desc: p.description || fallbackDesc
        };
      });
    }
  },

  onLoad() {
    this.syncAppConfig();
    this.loadHero();
    this.loadPopular();
    this.loadFaq();
  },

  onShow() {
    // 后台改站点信息/栏目后，回到首页时刷新（60s 内节流）
    this.syncAppConfig();
  },

  onPullDownRefresh() {
    Promise.all([this.syncAppConfig(true), this.loadHero(), this.loadPopular(), this.loadFaq()]).then(() => {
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
    /**
     * 顶部样品卡：优先取后台勾选「首页推荐」的产品（product/list?is_home_rec=1）；
     * 后台还没勾选（返回空）时退回默认排序前 3 个；接口失败或仍为空则保留本地兜底，不打断首页
     */
    loadHero() {
      const fetchList = (params) =>
        api.productList(params).then((body) => (body.data && body.data.list) || []);
      return fetchList({ page: 1, pageSize: 3, is_home_rec: 1 })
        .then((list) => (list.length ? list : fetchList({ page: 1, pageSize: 3, sort: 'displayorder', ord: 'asc' })))
        .then((list) => {
          this.heroProducts = (list || []).slice(0, 3).map((item, i) => fmt.mapProduct(item, i));
          this.heroIndex = 0;
        })
        .catch(() => {});
    },

    // 样品卡点击：后台产品跳详情页；兜底卡无产品 id 时跳全部产品列表
    goHero(item) {
      if (item && item.id) {
        track('home_hero_click', String(item.id));
        nav.toDetail(item.id);
      } else {
        this.goAllProducts();
      }
    },

    onHeroChange(e) {
      this.heroIndex = e.detail.current || 0;
    },

    syncAppConfig(force) {
      return appConfig.loadConfig({ force: !!force }).then((ac) => {
        this.lines = ac.lines;
        this.stats = ac.stats;
        this.site = ac.site;
        this.logo = ac.site.logo || '';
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
/* ---------- 顶部：厂区实拍 + 蓝调叠色 + 金色强调 ----------
   实拍图提供真实感（产线、车间），蓝调叠色统一品牌，金色做第二强调色 */
.hero {
  position: relative;
  height: 700rpx;
  overflow: hidden;
  background: #0d2036;
}

.hero-photo {
  position: absolute;
  left: 0;
  top: 0;
  width: 100%;
  height: 100%;
}

/* 蓝调叠色：上深下浅保证标题可读，中段留出通透度让实拍看得见 */
.hero-veil {
  position: absolute;
  left: 0;
  top: 0;
  right: 0;
  bottom: 0;
  background:
    radial-gradient(420px 260px at 84% 4%, rgba(15, 168, 204, 0.34), transparent 62%),
    radial-gradient(360px 240px at 6% 34%, rgba(9, 26, 51, 0.55), transparent 64%),
    linear-gradient(180deg, rgba(9, 26, 51, 0.9) 0%, rgba(11, 44, 92, 0.62) 34%, rgba(14, 72, 122, 0.42) 58%, rgba(10, 34, 62, 0.78) 86%, rgba(8, 26, 48, 0.95) 100%);
}

/* 细网格纹理，呼应「工艺配方台」的工程感 */
.hero-grid {
  position: absolute;
  left: 0;
  top: 0;
  right: 0;
  bottom: 0;
  background-image:
    linear-gradient(rgba(255, 255, 255, 0.045) 2rpx, transparent 2rpx),
    linear-gradient(90deg, rgba(255, 255, 255, 0.045) 2rpx, transparent 2rpx);
  background-size: 72rpx 72rpx;
}

/* 导航需压在实拍图之上（图片为绝对定位，默认层级更高） */
.hero-nav {
  position: relative;
  z-index: 5;
}

.hero-copy {
  position: relative;
  z-index: 3;
  padding: 26rpx 32rpx 0;
}

.hero-kicker {
  display: inline-block;
  font-size: 19rpx;
  font-weight: 600;
  letter-spacing: 3rpx;
  color: #e8c489;
  border-bottom: 2rpx solid rgba(232, 196, 137, 0.5);
  padding-bottom: 6rpx;
}

.hero-h1 {
  margin-top: 20rpx;
  font-size: 54rpx;
  font-weight: 800;
  line-height: 1.24;
  color: #ffffff;
  letter-spacing: 2rpx;
  text-shadow: 0 6rpx 24rpx rgba(4, 18, 38, 0.55);
}

.hero-h1-a {
  display: block;
}

.hero-h1-b {
  display: block;
  color: #f2d49a;
}

.hero-p {
  display: block;
  margin-top: 16rpx;
  font-size: 23rpx;
  line-height: 1.7;
  color: rgba(255, 255, 255, 0.86);
  max-width: 600rpx;
  text-shadow: 0 2rpx 12rpx rgba(4, 18, 38, 0.5);
}

.hero-chips {
  display: flex;
  gap: 14rpx;
  margin-top: 26rpx;
}

.hero-chip {
  flex: 1;
  min-width: 0;
  padding: 14rpx 16rpx;
  border-radius: 16rpx;
  background: rgba(255, 255, 255, 0.12);
  border: 2rpx solid rgba(255, 255, 255, 0.26);
}

.hero-chip-n {
  display: block;
  font-size: 30rpx;
  font-weight: 700;
  color: #ffffff;
  line-height: 1.2;
}

.hero-chip-l {
  display: block;
  margin-top: 4rpx;
  font-size: 19rpx;
  color: rgba(255, 255, 255, 0.76);
  line-height: 1.4;
}

/* ---------- 悬浮样品卡（压在实拍图下沿） ---------- */
.sample-wrap {
  position: relative;
  z-index: 4;
  margin-top: -70rpx;
}

.sample-swiper {
  height: 250rpx;
}

.sample-card {
  position: relative;
  display: flex;
  align-items: center;
  height: 226rpx;
  padding: 20rpx;
  background: #ffffff;
  border: 2rpx solid #e3ebf6;
  border-radius: 24rpx;
  box-shadow: 0 20rpx 44rpx -26rpx rgba(9, 38, 96, 0.6);
  box-sizing: border-box;
  overflow: hidden;
}

/* 左侧金色竖条 */
.sample-card::before {
  content: '';
  position: absolute;
  left: 0;
  top: 0;
  bottom: 0;
  width: 6rpx;
  background: linear-gradient(180deg, #e0ab63, #b3732c);
}

.sample-fig {
  width: 176rpx;
  height: 186rpx;
  flex-shrink: 0;
  border-radius: 16rpx;
  overflow: hidden;
  background: linear-gradient(160deg, #f3f7fd, #e7effa);
  border: 2rpx solid #eaf0f9;
}

.sample-img {
  width: 100%;
  height: 100%;
}

.sample-body {
  flex: 1;
  min-width: 0;
  padding-left: 20rpx;
}

.sample-k {
  display: block;
  font-size: 18rpx;
  font-weight: 700;
  letter-spacing: 2rpx;
  color: #b3732c;
}

.sample-t {
  display: block;
  margin-top: 6rpx;
  font-size: 28rpx;
  font-weight: 700;
  color: var(--ink);
  line-height: 1.35;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.sample-d {
  display: block;
  margin-top: 8rpx;
  font-size: 21rpx;
  color: var(--muted);
  line-height: 1.55;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

/* 右侧箭头：提示可点进产品详情 */
.sample-ar {
  width: 16rpx;
  height: 16rpx;
  flex-shrink: 0;
  margin-left: 10rpx;
  margin-right: 6rpx;
  border-top: 3rpx solid #a9bbd4;
  border-right: 3rpx solid #a9bbd4;
  transform: rotate(45deg);
}

.sample-dots {
  display: flex;
  justify-content: center;
  align-items: center;
  margin-top: 18rpx;
}

.dot {
  width: 14rpx;
  height: 8rpx;
  border-radius: 4rpx;
  background: #c6d7ee;
  margin: 0 7rpx;
  transition: width 0.25s ease, background 0.25s ease;
}

.dot.on {
  width: 40rpx;
  background: linear-gradient(120deg, #2f6fe8, #c9873a);
}

/* ---------- 搜索 / 标签 / 任务入口 ---------- */
.hero-search {
  position: relative;
  z-index: 2;
  padding-top: 30rpx;
}

/* 搜索条上移压住样品卡下方，形成层次 */
.hero-search .search {
  margin-top: -6rpx;
  box-shadow: 0 16rpx 34rpx -22rpx rgba(19, 54, 122, 0.45);
  border-color: #e3edf9;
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
  background: rgba(17, 41, 75, 0.86);
  border: 2rpx solid rgba(232, 196, 137, 0.7);
  color: #e8c489;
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
  border-top: 2rpx solid #f1f6fd;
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

/* ---------- CTA：深蓝底 + 金色分隔 + 白/金双按钮 ---------- */
.cta {
  position: relative;
  padding: 40rpx 32rpx 34rpx;
  border-radius: 26rpx;
  background:
    radial-gradient(420px 260px at 84% -10%, rgba(232, 196, 137, 0.22), transparent 62%),
    linear-gradient(135deg, #10294b 0%, #143a72 52%, #0f5f92 100%);
  color: #ffffff;
  overflow: hidden;
}

.cta-en {
  display: block;
  font-size: 19rpx;
  letter-spacing: 3rpx;
  color: #e8c489;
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
  color: rgba(255, 255, 255, 0.78);
  line-height: 1.7;
}

/* 金色分隔线 */
.cta-btns {
  display: flex;
  gap: 20rpx;
  margin-top: 26rpx;
  padding-top: 26rpx;
  border-top: 2rpx solid rgba(232, 196, 137, 0.34);
}

.cta-btn-a {
  flex: 1;
  background: #ffffff;
  color: #143a72;
  border-color: #ffffff;
  height: 84rpx;
  border-radius: 20rpx;
  font-weight: 700;
}

.cta-btn-b {
  flex: 1;
  background: linear-gradient(120deg, #c9873a, #e0ab63);
  color: #ffffff;
  border-color: #e0ab63;
  height: 84rpx;
  border-radius: 20rpx;
  font-weight: 700;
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
