<template>
  <view class="page has-ctabar">
    <zy-nav title="产品详情" theme="light" :back="true" />

    <view v-if="loading" class="loading"><view class="spin"></view>LOADING</view>

    <view v-else-if="error" class="state">
      <text class="state-title">{{ errorCode === 40400 ? '产品不存在或已下架' : '加载失败' }}</text>
      <view class="state-desc">{{ error }}</view>
      <view class="state-btn" @tap="retry">重新加载</view>
      <view class="state-link" @tap="goHome">返回首页</view>
    </view>

    <template v-else>
      <!-- 宽幅图 -->
      <view class="banner">
        <image class="banner-img" :src="cover" mode="aspectFill" />
        <text :class="['flag', product.payable ? 'flag-pay' : 'flag-inq', 'banner-flag']">{{ product.payable ? '可直购 · 示例价' : '仅询价 · 特调定制' }}</text>
      </view>

      <!-- 浮层信息卡 -->
      <view class="info">
        <view class="info-top">
          <text v-if="product.code" class="info-code mono">{{ product.code }}</text>
          <text class="info-name">{{ product.title }}</text>
        </view>
        <view class="dtags">
          <text v-for="(tag, ti) in tags" :key="ti" class="dtag">{{ tag }}</text>
        </view>
        <view class="price-row">
          <template v-if="product.payable">
            <text class="price mono">{{ product.priceText }}</text>
            <text class="price-note">起（以规格价为准）</text>
          </template>
          <template v-else>
            <view class="price-inq">
              <text class="price-dim">热线询价</text>
              <text v-if="tel" class="price-tel mono">{{ tel }}</text>
            </view>
          </template>
          <text class="service">{{ serviceNote }}</text>
        </view>
        <text v-if="product.description" class="desc">{{ product.description }}</text>
      </view>

      <!-- 资料直链（有才显示） -->
      <view v-if="sdsUrl" class="sds" hover-class="pressed" @tap="downloadSds">
        <text class="sds-ic mono">SDS</text>
        <text class="sds-txt">安全数据表 · 点击直接下载，无需留资</text>
        <view class="sds-ar"></view>
      </view>

      <!-- 技术参数（结构化表格，禁用 rich-text 直塞） -->
      <view v-if="params.length" class="block">
        <view class="block-head" @tap="toggleParams">
          <text class="block-title">技术参数</text>
          <text class="block-meta mono">{{ params.length }} 项 {{ paramsOpen ? '收起' : '展开' }}</text>
          <view class="chev" :class="{ up: paramsOpen }"></view>
        </view>
        <view v-if="paramsOpen" class="table">
          <view v-for="row in params" :key="row.id" class="trow">
            <text class="tkey">{{ row.key }}</text>
            <text class="tval">{{ row.value }}</text>
          </view>
        </view>
      </view>

      <!-- 详情正文（富文本仅用于正文；参数已表格化） -->
      <view v-if="hasContent" class="block">
        <view class="block-head static">
          <text class="block-title">产品详情</text>
        </view>
        <view class="content">
          <rich-text :nodes="content"></rich-text>
        </view>
      </view>

      <!-- 相关产品 -->
      <view v-if="recommend.length" class="rel-sec">
        <view class="sec-head">
          <text class="sec-title">相关产品</text>
          <text class="sec-en">RELATED</text>
          <view class="sec-more" @tap="goCat">更多</view>
        </view>
        <scroll-view class="rel-swipe" :scroll-x="true">
          <view
            v-for="item in recommend"
            :key="item.id"
            class="rel-card"
            hover-class="pressed"
            @tap="goRelated(item.id)"
          >
            <view class="rel-fig">
              <image class="rel-img" :src="item.cover" mode="aspectFill" :lazy-load="true" />
              <text :class="['flag', item.payable ? 'flag-pay' : 'flag-inq', 'rel-flag']">{{ item.payable ? '可直购' : '仅询价' }}</text>
            </view>
            <view class="rel-body">
              <text v-if="item.code" class="rel-code mono">{{ item.code }}</text>
              <text class="rel-name">{{ item.title }}</text>
              <view class="rel-foot">
                <text :class="['rel-price', 'mono', item.payable ? '' : 'rel-price-dim']">{{ item.payable ? item.priceText : '询价' }}</text>
                <text class="rel-act">{{ item.payable ? '购买' : '询价' }}</text>
              </view>
            </view>
          </view>
        </scroll-view>
      </view>
    </template>

    <!-- 吸底 CTA -->
    <view v-if="!loading && !error" class="ctabar">
      <view class="cta-btn cta-ghost" hover-class="pressed" @tap="callTel">联系业务</view>
      <view v-if="product.payable" class="cta-btn cta-amber" hover-class="pressed" @tap="goForm('sample')">申请寄样</view>
      <view v-else class="cta-btn cta-amber" hover-class="pressed" @tap="goForm('quote')">要报价</view>
      <view v-if="product.payable" class="cta-btn cta-pri" hover-class="pressed" @tap="goBuy">立即购买</view>
      <view v-else class="cta-btn cta-pri" hover-class="pressed" @tap="goForm('sample')">申请寄样</view>
    </view>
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

export default {
  components: { ZyNav },
  data() {
    return {
      loading: true,
      error: '',
      errorCode: 0,
      id: 0,
      product: null,
      cover: '',
      catName: '',
      tags: [],
      params: [],
      paramsOpen: false,
      content: '',
      hasContent: false,
      sdsUrl: '',
      recommend: [],
      serviceNote: '特调定制 · 免费寄样',
      tel: ''
    };
  },

  onLoad(options) {
    options = options || {};
    const id = options.id ? Number(options.id) : 0;
    const model = options.model ? decodeURIComponent(options.model) : '';
    this._query = id ? { id } : { model };
    this.id = id;
    this.syncConfig();
    this.load();
  },

  onShareAppMessage() {
    const p = this.product;
    if (!p) {
      return { title: '中亿泰昌 · 产品详情', path: '/pages/index/index' };
    }
    const title = p.code ? p.code + ' ' + p.title : p.title;
    const q = this.id ? 'id=' + this.id : 'model=' + encodeURIComponent(p.rawTitle);
    return { title, path: '/pages/product/detail?' + q };
  },

  onShareTimeline() {
    const p = this.product;
    if (!p) {
      return { title: '中亿泰昌 · 产品详情' };
    }
    const title = p.code ? p.code + ' ' + p.title : p.title;
    return { title, query: 'id=' + this.id };
  },

  methods: {
    syncConfig() {
      return appConfig.loadConfig().then((ac) => {
        this.tel = ac.site.tel;
        const p = this.product;
        if (p && p.catid) {
          const name = ac.catNames[p.catid] || '';
          if (name && name !== this.catName) {
            if (this.catName && this.tags.length && this.tags[0] === this.catName) {
              this.tags.splice(0, 1, name);
            } else if (!this.catName) {
              this.tags.unshift(name);
            }
            this.catName = name;
          }
        }
      });
    },

    load() {
      this.loading = true;
      this.error = '';
      this.errorCode = 0;
      return api
        .productDetail(this._query)
        .then((body) => {
          const raw = body.data || {};
          const mapped = fmt.mapProduct(raw, 0);
          const rows = (Array.isArray(raw.params) ? raw.params : [])
            .filter((p) => p && p.key)
            .map((p) => ({ key: p.key, value: p.value }));
          if (raw.form) rows.push({ key: '产品形态', value: raw.form });
          if (raw.scene) rows.push({ key: '适用场景', value: raw.scene });
          rows.forEach((r, i) => {
            r.id = 'p' + i;
          });
          const content = fmt.normalizeHtml(raw.content || '');
          const catName = appConfig.isReady() ? appConfig.getConfig().catNames[raw.catid] || '' : '';
          const tags = [];
          if (catName) tags.push(catName);
          if (raw.form) tags.push('形态：' + raw.form);
          tags.push('特调定制');
          tags.push('免费寄样');
          const recommend = (raw.recommend || []).map((r, i) => fmt.mapProduct(r, i));

          this.id = raw.id || this.id;
          this.product = mapped;
          this.cover = fmt.coverUrl(raw.thumb, raw.id, 0);
          this.catName = catName;
          this.tags = tags;
          this.params = rows;
          this.content = content;
          this.hasContent = fmt.stripTags(content).length > 0 || /<img/i.test(content);
          this.sdsUrl = raw.sdsUrl ? fmt.assetUrl(raw.sdsUrl) : '';
          this.recommend = recommend;
          this.loading = false;
          track('view_product', mapped.code || mapped.rawTitle);
        })
        .catch((err) => {
          reportTrace(err);
          this.loading = false;
          this.errorCode = err && err.code ? err.code : 0;
          this.error = friendlyError(err);
        });
    },

    retry() {
      this.load();
    },

    toggleParams() {
      this.paramsOpen = !this.paramsOpen;
    },

    downloadSds() {
      const url = this.sdsUrl;
      if (!url) return;
      uni.showLoading({ title: '下载中' });
      uni.downloadFile({
        url,
        success: (res) => {
          uni.hideLoading();
          if (res.statusCode !== 200 || !res.tempFilePath) {
            uni.showToast({ title: '文件下载失败', icon: 'none' });
            return;
          }
          const m = url.match(/\.(pdf|docx?|xlsx?|pptx?)(\?|$)/i);
          const opt = {
            filePath: res.tempFilePath,
            showMenu: true,
            fail: () => {
              uni.showToast({ title: '文件打开失败', icon: 'none' });
            }
          };
          if (m) opt.fileType = m[1].toLowerCase();
          uni.openDocument(opt);
        },
        fail: () => {
          uni.hideLoading();
          uni.showToast({ title: '文件下载失败', icon: 'none' });
        }
      });
    },

    callTel() {
      nav.callTel();
    },

    goForm(type) {
      const p = this.product;
      if (!p) return;
      nav.toForm(type, p.rawTitle, 'mp:product-' + this.id);
    },

    goBuy() {
      if (!this.product || !this.product.payable) return;
      uni.navigateTo({
        url: '/packageOrder/pages/order/confirm?id=' + this.id + '&num=1'
      });
    },

    goRelated(id) {
      nav.toDetail(id);
    },

    goCat() {
      const p = this.product;
      const names = appConfig.isReady() ? appConfig.getConfig().catNames : {};
      const catid = p && names[p.catid] ? p.catid : 0;
      nav.toProductList({ catid });
    },

    goHome() {
      uni.reLaunch({ url: '/pages/index/index' });
    }
  }
};
</script>

<style>
.banner {
  position: relative;
  height: 420rpx;
  background: #e7eef8;
  overflow: hidden;
}

.banner-img {
  width: 100%;
  height: 100%;
}

.banner-flag {
  position: absolute;
  left: 24rpx;
  top: 24rpx;
  background: rgba(255, 255, 255, 0.94);
}

/* 浮层信息卡（上移覆盖图片下缘，但不加模糊/大阴影） */
.info {
  position: relative;
  margin: -56rpx 24rpx 0;
  padding: 28rpx 28rpx 26rpx;
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-radius: 26rpx;
}

.info-top {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 14rpx;
}

.info-code {
  font-size: 26rpx;
  font-weight: 700;
  color: var(--cyan);
  letter-spacing: 1rpx;
}

.info-name {
  font-size: 34rpx;
  font-weight: 800;
  color: var(--ink);
  line-height: 1.4;
}

.dtags {
  display: flex;
  flex-wrap: wrap;
  gap: 10rpx;
  margin-top: 18rpx;
}

.dtag {
  height: 44rpx;
  line-height: 40rpx;
  padding: 0 18rpx;
  border-radius: 22rpx;
  border: 2rpx solid var(--line);
  background: #f8fbff;
  font-size: 20rpx;
  color: var(--muted);
}

.price-row {
  display: flex;
  align-items: center;
  margin-top: 24rpx;
  padding-top: 22rpx;
  border-top: 2rpx solid #eef3fa;
}

.price {
  font-size: 44rpx;
  font-weight: 800;
  color: var(--amber);
  line-height: 1.1;
}

.price-note {
  font-size: 20rpx;
  color: var(--dim);
  margin-left: 12rpx;
}

.price-inq {
  display: flex;
  flex-direction: column;
}

.price-dim {
  font-size: 30rpx;
  font-weight: 700;
  color: var(--ink);
  line-height: 1.3;
}

.price-tel {
  font-size: 26rpx;
  color: var(--blue);
  margin-top: 2rpx;
}

.service {
  margin-left: auto;
  font-size: 20rpx;
  color: var(--muted);
  text-align: right;
  line-height: 1.5;
}

.desc {
  display: block;
  margin-top: 20rpx;
  padding-top: 20rpx;
  border-top: 2rpx solid #eef3fa;
  font-size: 25rpx;
  color: var(--muted);
  line-height: 1.8;
}

/* SDS 直链 */
.sds {
  display: flex;
  align-items: center;
  margin: 24rpx 32rpx 0;
  padding: 20rpx 24rpx;
  background: #ffffff;
  border: 2rpx dashed rgba(15, 168, 204, 0.55);
  border-radius: 20rpx;
}

.sds-ic {
  width: 56rpx;
  height: 56rpx;
  line-height: 52rpx;
  text-align: center;
  border-radius: 14rpx;
  border: 2rpx solid rgba(15, 168, 204, 0.4);
  background: #effbfd;
  color: var(--cyan);
  font-size: 19rpx;
  font-weight: 700;
  flex-shrink: 0;
  margin-right: 16rpx;
}

.sds-txt {
  flex: 1;
  min-width: 0;
  font-size: 23rpx;
  color: var(--cyan);
  line-height: 1.5;
}

.sds-ar {
  width: 12rpx;
  height: 12rpx;
  border-top: 2rpx solid var(--cyan);
  border-right: 2rpx solid var(--cyan);
  transform: rotate(45deg);
  margin-left: 12rpx;
  flex-shrink: 0;
}

/* 折叠块 */
.block {
  margin: 24rpx 32rpx 0;
}

.block-head {
  display: flex;
  align-items: center;
  height: 92rpx;
  padding: 0 28rpx;
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-radius: 20rpx;
}

.block-head.static {
  border-radius: 20rpx 20rpx 0 0;
  border-bottom: 0;
}

.block-title {
  font-size: 28rpx;
  font-weight: 700;
  color: var(--ink);
}

.block-meta {
  margin-left: auto;
  font-size: 20rpx;
  color: var(--dim);
}

.chev {
  width: 12rpx;
  height: 12rpx;
  border-right: 2rpx solid #8fa3c0;
  border-bottom: 2rpx solid #8fa3c0;
  transform: rotate(45deg) translateY(-4rpx);
  margin-left: 16rpx;
  transition: transform 0.2s ease;
}

.chev.up {
  transform: rotate(-135deg) translateY(-4rpx);
}

.table {
  margin-top: 12rpx;
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-radius: 20rpx;
  overflow: hidden;
}

.trow {
  display: flex;
  padding: 20rpx 26rpx;
  border-bottom: 2rpx solid #eef3fa;
}

.trow:last-child {
  border-bottom: 0;
}

.tkey {
  width: 176rpx;
  flex-shrink: 0;
  font-size: 24rpx;
  color: var(--muted);
  line-height: 1.6;
}

.tval {
  flex: 1;
  min-width: 0;
  font-size: 25rpx;
  color: var(--ink);
  line-height: 1.6;
  word-break: break-all;
}

.content {
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-top: 0;
  border-radius: 0 0 20rpx 20rpx;
  padding: 24rpx;
  overflow: hidden;
}

.content rich-text {
  display: block;
  font-size: 26rpx;
  color: var(--ink);
  line-height: 1.8;
}

/* 相关产品 */
.rel-sec {
  padding: 44rpx 32rpx 0;
}

.rel-swipe {
  display: flex;
  white-space: nowrap;
  margin: 0 -32rpx;
  padding: 0 32rpx;
}

.rel-card {
  width: 268rpx;
  flex-shrink: 0;
  margin-right: 20rpx;
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-radius: 22rpx;
  overflow: hidden;
}

.rel-card:last-child {
  margin-right: 0;
}

.rel-fig {
  position: relative;
  height: 180rpx;
  background: #e7eef8;
}

.rel-img {
  width: 100%;
  height: 100%;
}

.rel-flag {
  position: absolute;
  left: 14rpx;
  top: 14rpx;
  background: rgba(255, 255, 255, 0.94);
  height: 36rpx;
  padding: 0 14rpx;
  font-size: 18rpx;
}

.rel-body {
  padding: 16rpx 18rpx 20rpx;
}

.rel-code {
  display: block;
  font-size: 20rpx;
  font-weight: 700;
  color: var(--cyan);
}

.rel-name {
  display: block;
  margin-top: 6rpx;
  font-size: 24rpx;
  font-weight: 600;
  color: var(--ink);
  line-height: 1.45;
  white-space: normal;
  overflow: hidden;
  text-overflow: ellipsis;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  min-height: 68rpx;
}

.rel-foot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: 12rpx;
  padding-top: 12rpx;
  border-top: 2rpx solid #eef3fa;
}

.rel-price {
  font-size: 23rpx;
  font-weight: 700;
  color: var(--amber);
}

.rel-price-dim {
  color: var(--dim);
  font-weight: 500;
  font-size: 21rpx;
}

.rel-act {
  font-size: 20rpx;
  color: var(--blue);
}

/* 吸底 CTA */
.ctabar {
  position: fixed;
  left: 0;
  right: 0;
  bottom: 0;
  z-index: 99;
  display: flex;
  gap: 14rpx;
  background: #ffffff;
  border-top: 2rpx solid var(--line);
  padding: 16rpx 24rpx calc(16rpx + env(safe-area-inset-bottom));
}

.cta-btn {
  flex: 1;
  height: 84rpx;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 20rpx;
  font-size: 27rpx;
  font-weight: 700;
}

.cta-ghost {
  flex: 0.68;
  background: #ffffff;
  border: 2rpx solid var(--line-strong);
  color: var(--ink);
  font-size: 24rpx;
  font-weight: 600;
}

.cta-amber {
  background: var(--amber-soft);
  border: 2rpx solid #f0cb92;
  color: var(--amber);
}

.cta-pri {
  background: linear-gradient(120deg, #2f6fe8, #0fa8cc);
  color: #ffffff;
}


/* uni-app 横滑适配：scroll-view 内用 inline-block 替代 flex，规避各端 enable-flex 差异 */
.rel-swipe { display: block; white-space: nowrap; }
.rel-swipe .rel-card { display: inline-block; vertical-align: top; white-space: normal; }

</style>
