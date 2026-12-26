<template>
  <view class="page has-ctabar">
    <zy-nav title="产品详情" theme="ink" :back="true" />

    <view v-if="loading" class="loading"><view class="spin"></view>LOADING</view>

    <view v-else-if="error" class="state">
      <text class="state-title">{{ errorCode === 40400 ? '产品不存在或已下架' : '加载失败' }}</text>
      <view class="state-desc">{{ error }}</view>
      <view class="state-btn" @tap="retry">重新加载</view>
      <view class="state-link" @tap="goHome">返回首页</view>
    </view>

    <template v-else>
      <!-- 样本档案头：左图 + 右型号信息 -->
      <view class="spec-hero">
        <view class="spec-img">
          <text class="spec-ref mono">{{ product.code ? 'REF · ' + product.code : 'SPEC' }}</text>
          <image class="spec-cover" :src="cover" mode="aspectFit" />
        </view>
        <view class="spec-meta">
          <text class="crumb mono">{{ catName || '电镀耗材' }} / SPEC</text>
          <text v-if="product.code" class="spec-code mono">{{ product.code }}</text>
          <text class="spec-name">{{ product.title }}</text>
          <view class="spec-tags">
            <text v-for="(tag, ti) in tags" :key="ti" class="spec-tag">{{ tag }}</text>
          </view>
          <text v-if="product.description" class="spec-note">{{ product.description }}</text>
        </view>
      </view>

      <!-- 交易方式条 -->
      <view class="price-strip">
        <view class="strip-main">
          <text class="strip-small">{{ product.payable ? '示例价 · 可直购' : '仅询价 · 特调定制' }}</text>
          <text v-if="product.payable" class="strip-price mono">{{ product.priceText }} 起</text>
          <text v-else class="strip-price">获取正式报价</text>
          <text v-if="tel" class="strip-tel mono" @tap="callTel">热线 {{ tel }}</text>
        </view>
        <text class="strip-em">{{ product.payable ? '可寄样 · 邮费下单可抵' : '免费寄样 · 工程师对接' }}</text>
      </view>

      <!-- 工艺链定位 -->
      <view v-if="routeStages.length" class="route-mini">
        <template v-for="(st, si) in routeStages" :key="st.id">
          <text
            class="route-node"
            :class="{ on: product.catid === st.id }"
            @tap="goStage(st.id)"
          >{{ st.name }}</text>
          <view v-if="si < routeStages.length - 1" class="route-link"></view>
        </template>
      </view>

      <!-- 技术档案（结构化参数表） -->
      <view v-if="params.length" class="block-box">
        <view class="block-head">
          <text class="block-title">技术档案</text>
          <text class="block-en">Spec Sheet</text>
        </view>
        <view class="params">
          <view v-for="row in shownParams" :key="row.id" class="param">
            <text class="param-k">{{ row.key }}</text>
            <text class="param-v">{{ row.value }}</text>
          </view>
        </view>
        <view v-if="hasMoreParams" class="params-toggle" hover-class="pressed" @tap="toggleParams">
          <text class="params-toggle-tx">{{ paramsOpen ? '收起参数' : '展开全部 ' + params.length + ' 项参数' }}</text>
          <view class="chev" :class="{ up: paramsOpen }"></view>
        </view>
      </view>

      <!-- SDS 直链（有才显示） -->
      <view v-if="sdsUrl" class="block-box">
        <view class="sds-row" hover-class="pressed" @tap="downloadSds">
          <view class="sds-main">
            <text class="sds-title">SDS 安全数据表</text>
            <text class="sds-sub">PDF · 无需留资，直接下载</text>
          </view>
          <text class="sds-btn mono">下载 ↓</text>
        </view>
      </view>

      <!-- 详情正文（富文本仅用于正文；参数已表格化） -->
      <view v-if="hasContent" class="block-box">
        <view class="block-head static">
          <text class="block-title">产品详情</text>
          <text class="block-en">Detail</text>
        </view>
        <view class="content">
          <rich-text :nodes="content"></rich-text>
        </view>
      </view>

      <!-- 相关产品 -->
      <view v-if="recommend.length" class="rel-sec">
        <view class="sec-head">
          <text class="sec-title">相关产品</text>
          <text class="sec-en">Related</text>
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
              <image class="rel-img" :src="item.cover" mode="aspectFit" :lazy-load="true" />
              <text class="rel-flag">{{ item.payable ? '可直购' : '仅询价' }}</text>
            </view>
            <view class="rel-body">
              <text v-if="item.code" class="rel-code mono">{{ item.code }}</text>
              <text class="rel-name">{{ item.title }}</text>
              <view class="rel-foot">
                <text :class="['rel-price', 'mono', item.payable ? '' : 'rel-price-dim']">{{ item.payable ? item.priceText : '询价' }}</text>
                <text class="rel-act">{{ item.payable ? '购买' : '询价' }} →</text>
              </view>
            </view>
          </view>
        </scroll-view>
      </view>
    </template>

    <!-- 吸底 CTA：收敛为两个动作 -->
    <view v-if="!loading && !error" class="ctabar">
      <template v-if="product.payable">
        <view class="cta-btn cta-ghost" hover-class="pressed" @tap="goForm('sample')">申请寄样</view>
        <view class="cta-btn cta-pri" hover-class="pressed" @tap="goBuy">立即购买</view>
      </template>
      <template v-else>
        <view class="cta-btn cta-ghost" hover-class="pressed" @tap="goForm('quote')">获取报价</view>
        <view class="cta-btn cta-pri" hover-class="pressed" @tap="goForm('sample')">申请寄样</view>
      </template>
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
      routeStages: [],
      serviceNote: '特调定制 · 免费寄样',
      tel: ''
    };
  },

  computed: {
    shownParams() {
      return this.paramsOpen ? this.params : this.params.slice(0, 4);
    },
    hasMoreParams() {
      return this.params.length > 4;
    }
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
    stageShort(name) {
      const s = String(name || '').replace(/^电镀/, '').replace(/与.*$/, '');
      return s.slice(0, 4) || String(name || '');
    },

    syncConfig() {
      return appConfig.loadConfig().then((ac) => {
        this.tel = ac.site.tel;
        this.routeStages = (ac.lines || []).map((l) => ({ id: l.id, name: this.stageShort(l.name) }));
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
          this.paramsOpen = false;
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

    goStage(catid) {
      nav.toProductList({ catid: Number(catid) });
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
/* ---------- 样本档案头 ---------- */
.spec-hero {
  display: flex;
  gap: 24rpx;
  padding: 16rpx 32rpx 8rpx;
}

.spec-img {
  position: relative;
  width: 246rpx;
  height: 276rpx;
  flex-shrink: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 20rpx;
  background: #ffffff;
  border: 2rpx solid #e3edf9;
  border-radius: 24rpx;
  box-sizing: border-box;
}

.spec-ref {
  position: absolute;
  left: 14rpx;
  top: 10rpx;
  font-size: 16rpx;
  letter-spacing: 1rpx;
  color: #c9873a;
  line-height: 1.4;
}

.spec-cover {
  width: 100%;
  height: 100%;
}

.spec-meta {
  flex: 1;
  min-width: 0;
  display: flex;
  flex-direction: column;
  justify-content: center;
}

.crumb {
  font-size: 19rpx;
  letter-spacing: 1rpx;
  color: #5b7394;
  line-height: 1.5;
}

.spec-code {
  margin-top: 8rpx;
  font-size: 50rpx;
  font-weight: 800;
  letter-spacing: -1rpx;
  line-height: 1.05;
  color: #14294b;
}

.spec-name {
  display: block;
  margin-top: 10rpx;
  font-size: 29rpx;
  font-weight: 700;
  color: #14294b;
  line-height: 1.4;
}

.spec-tags {
  display: flex;
  flex-wrap: wrap;
  gap: 8rpx;
  margin-top: 14rpx;
}

.spec-tag {
  height: 38rpx;
  line-height: 34rpx;
  padding: 0 12rpx;
  background: #f2f7ff;
  border: 2rpx solid #cfe0f8;
  color: #375172;
  border-radius: 8rpx;
  font-size: 18rpx;
  box-sizing: border-box;
}

.spec-note {
  display: block;
  margin-top: 12rpx;
  font-size: 21rpx;
  line-height: 1.65;
  color: #5b7394;
  overflow: hidden;
  text-overflow: ellipsis;
  display: -webkit-box;
  -webkit-line-clamp: 3;
  -webkit-box-orient: vertical;
}

/* ---------- 交易方式条 ---------- */
.price-strip {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16rpx;
  margin: 20rpx 32rpx 0;
  padding: 22rpx 26rpx;
  background: linear-gradient(135deg, #10294b 0%, #143a72 52%, #0f5f92 100%);
  border: 2rpx solid transparent;
  border-radius: 20rpx;
}

.strip-main {
  min-width: 0;
}

.strip-small {
  display: block;
  font-size: 19rpx;
  color: #ffd9a6;
  line-height: 1.4;
}

.strip-price {
  display: block;
  margin-top: 4rpx;
  font-size: 28rpx;
  font-weight: 800;
  color: #ffffff;
  line-height: 1.3;
}

.strip-tel {
  display: inline-block;
  margin-top: 4rpx;
  font-size: 19rpx;
  color: #ffd9a6;
  letter-spacing: 0.5rpx;
}

.strip-em {
  flex-shrink: 0;
  max-width: 44%;
  text-align: right;
  font-size: 19rpx;
  font-family: Georgia, "Times New Roman", serif;
  font-style: italic;
  color: rgba(255, 255, 255, 0.72);
  line-height: 1.5;
}

/* ---------- 工艺链定位 ---------- */
.route-mini {
  display: flex;
  align-items: center;
  margin: 20rpx 32rpx 0;
  padding: 16rpx 20rpx;
  background: #ffffff;
  border: 2rpx solid #e3edf9;
  border-radius: 18rpx;
}

.route-node {
  flex-shrink: 0;
  padding: 6rpx 14rpx;
  border-radius: 8rpx;
  background: #eaf2fd;
  font-size: 19rpx;
  color: #5b7394;
  line-height: 1.4;
}

.route-node.on {
  background: #10294b;
  color: #ffffff;
  font-weight: 700;
}

.route-link {
  flex: 1;
  height: 2rpx;
  background: #cfe0f8;
  margin: 0 10rpx;
}

/* ---------- 档案块 ---------- */
.block-box {
  margin: 20rpx 32rpx 0;
  background: #ffffff;
  border: 2rpx solid #e3edf9;
  border-radius: 24rpx;
  overflow: hidden;
}

.block-head {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  padding: 18rpx 22rpx;
  background: #f6fafe;
  border-bottom: 2rpx solid #e3edf9;
}

.block-title {
  font-size: 25rpx;
  font-weight: 800;
  color: #14294b;
}

.block-en {
  font-family: Georgia, "Times New Roman", serif;
  font-style: italic;
  font-size: 19rpx;
  color: #5b7394;
}

.params {
  display: flex;
  flex-wrap: wrap;
}

.param {
  width: 50%;
  padding: 18rpx 22rpx;
  box-sizing: border-box;
  border-right: 2rpx solid #f1f6fd;
  border-bottom: 2rpx solid #f1f6fd;
}

.param:nth-child(2n) {
  border-right: 0;
}

.param-k {
  display: block;
  font-size: 19rpx;
  color: #5b7394;
  line-height: 1.4;
}

.param-v {
  display: block;
  margin-top: 4rpx;
  font-size: 24rpx;
  font-weight: 700;
  color: #14294b;
  line-height: 1.45;
  word-break: break-all;
}

.params-toggle {
  display: flex;
  align-items: center;
  justify-content: center;
  height: 76rpx;
}

.params-toggle-tx {
  font-size: 21rpx;
  color: #2f6fe8;
  font-weight: 600;
}

.chev {
  width: 12rpx;
  height: 12rpx;
  border-right: 2rpx solid #2f6fe8;
  border-bottom: 2rpx solid #2f6fe8;
  transform: rotate(45deg) translateY(-2rpx);
  margin-left: 12rpx;
}

.chev.up {
  transform: rotate(-135deg) translateY(-2rpx);
}

/* SDS */
.sds-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 22rpx 24rpx;
}

.sds-main {
  min-width: 0;
}

.sds-title {
  display: block;
  font-size: 25rpx;
  font-weight: 700;
  color: #14294b;
  line-height: 1.4;
}

.sds-sub {
  display: block;
  margin-top: 2rpx;
  font-size: 19rpx;
  color: #5b7394;
  line-height: 1.5;
}

.sds-btn {
  flex-shrink: 0;
  height: 52rpx;
  line-height: 48rpx;
  padding: 0 20rpx;
  border-radius: 12rpx;
  background: #f2f7ff;
  border: 2rpx solid #cfe0f8;
  color: #2f6fe8;
  font-size: 20rpx;
  box-sizing: border-box;
}

/* 富文本正文 */
.content {
  padding: 24rpx;
  overflow: hidden;
}

.content rich-text {
  display: block;
  font-size: 25rpx;
  color: #14294b;
  line-height: 1.8;
}

/* ---------- 相关产品 ---------- */
.rel-sec {
  padding: 40rpx 0 0;
}

.rel-sec .sec-head {
  padding: 0 32rpx;
}

.rel-swipe {
  display: block;
  white-space: nowrap;
  padding: 0 32rpx;
}

.rel-card {
  display: inline-block;
  vertical-align: top;
  white-space: normal;
  width: 252rpx;
  margin-right: 18rpx;
  background: #ffffff;
  border: 2rpx solid #e3edf9;
  border-radius: 22rpx;
  overflow: hidden;
}

.rel-card:last-child {
  margin-right: 0;
}

.rel-fig {
  position: relative;
  height: 176rpx;
  padding: 14rpx;
  background: #eef4fc;
  box-sizing: border-box;
}

.rel-img {
  width: 100%;
  height: 100%;
}

.rel-flag {
  position: absolute;
  left: 12rpx;
  top: 12rpx;
  height: 34rpx;
  line-height: 34rpx;
  padding: 0 10rpx;
  border-radius: 8rpx;
  background: rgba(255, 255, 255, 0.94);
  font-size: 17rpx;
  font-weight: 700;
  color: #14294b;
}

.rel-body {
  padding: 14rpx 16rpx 18rpx;
}

.rel-code {
  display: block;
  font-size: 19rpx;
  font-weight: 700;
  color: #2f6fe8;
  line-height: 1.4;
}

.rel-name {
  display: block;
  margin-top: 4rpx;
  font-size: 23rpx;
  font-weight: 700;
  color: #14294b;
  line-height: 1.4;
  overflow: hidden;
  text-overflow: ellipsis;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  min-height: 64rpx;
}

.rel-foot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: 10rpx;
  padding-top: 10rpx;
  border-top: 2rpx dashed #e3edf9;
}

.rel-price {
  font-size: 22rpx;
  font-weight: 700;
  color: #2f6fe8;
}

.rel-price-dim {
  color: #8fa3c0;
  font-weight: 500;
  font-size: 20rpx;
}

.rel-act {
  font-size: 19rpx;
  color: #2f6fe8;
  font-weight: 600;
}

/* ---------- 吸底 CTA（双动作） ---------- */
.ctabar {
  position: fixed;
  left: 0;
  right: 0;
  bottom: 0;
  z-index: 99;
  display: flex;
  gap: 16rpx;
  background: #ffffff;
  border-top: 2rpx solid #e3edf9;
  padding: 16rpx 28rpx calc(16rpx + env(safe-area-inset-bottom));
}

.cta-btn {
  flex: 1;
  height: 88rpx;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 18rpx;
  font-size: 28rpx;
  font-weight: 700;
  box-sizing: border-box;
}

.cta-ghost {
  flex: 0.86;
  background: #ffffff;
  border: 2rpx solid #14294b;
  color: #14294b;
}

.cta-pri {
  background: #2f6fe8;
  border: 2rpx solid #2f6fe8;
  color: #ffffff;
  box-shadow: 0 10rpx 24rpx -14rpx rgba(178, 102, 42, 0.85);
}
</style>
