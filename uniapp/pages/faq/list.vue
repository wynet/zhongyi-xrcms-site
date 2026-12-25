<template>
  <view class="page has-tabbar">
    <zy-nav title="常见问题" theme="brand" />

    <!-- 页头：左对齐技术刊物风 -->
    <view class="mast">
      <text class="mast-en mono">KNOWLEDGE BASE</text>
      <text class="mast-title">{{ tab === 'faq' ? '常见问题' : '资料下载' }}</text>
      <text class="mast-p">{{ tab === 'faq' ? '选型、工艺、寄样与售后常见疑问，点开即看；未覆盖的问题请直接来电。' : 'TDS / SDS 工艺资料点击即下，不注册、不留资。' }}</text>
      <view v-if="tab === 'faq' && !faqLoading && faqLoaded && !faqError" class="mast-chip mono">{{ faqTotal }} 条问题</view>
      <view v-if="tab === 'download' && !dlLoading && dlLoaded && !dlError" class="mast-chip mono">{{ dlTotal }} 份资料</view>
    </view>

    <view class="wrap tools">
      <!-- 分段切换 -->
      <view class="seg">
        <view class="seg-item" :class="{ on: tab === 'faq' }" @tap="switchTab('faq')">常见问题</view>
        <view class="seg-item" :class="{ on: tab === 'download' }" @tap="switchTab('download')">资料下载</view>
      </view>
      <!-- 搜索 -->
      <view class="search mt24">
        <image class="search-ic" src="/static/icons/search.svg" mode="aspectFit" />
        <input
          class="search-input"
          :value="kwInput"
          :placeholder="tab === 'faq' ? '搜索问题关键词' : '搜索资料标题'"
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

    <!-- FAQ 列表 -->
    <template v-if="tab === 'faq'">
      <view v-if="faqLoading" class="loading"><view class="spin"></view>LOADING</view>
      <view v-else-if="faqError" class="state">
        <text class="state-title">问题加载失败</text>
        <view class="state-desc">{{ faqError }}</view>
        <view class="state-btn" @tap="retry">重新加载</view>
      </view>
      <template v-else>
        <view class="faq-wrap">
          <view class="faq-card">
            <view
              v-for="(item, index) in faqs"
              :key="item.id"
              class="faq-row"
              :class="{ open: faqOpen === index }"
              @tap="toggleFaq(index)"
            >
              <text class="faq-qn mono">Q{{ item.qno }}</text>
              <view class="faq-main">
                <text class="faq-q">{{ item.question }}</text>
                <text v-if="faqOpen === index" class="faq-a">{{ item.answer }}</text>
              </view>
              <view class="faq-plus"></view>
            </view>
          </view>
          <view v-if="!faqs.length" class="empty">没有找到相关问题，可换关键词或直接联系业务</view>
          <view v-if="loadingMore" class="loading"><view class="spin"></view>LOADING</view>
          <view v-else-if="faqs.length && faqHasMore" class="load-end">上拉加载更多</view>
          <view v-else-if="faqs.length && !faqHasMore" class="load-end">— 已加载全部 —</view>
        </view>
      </template>
    </template>

    <!-- 资料下载 -->
    <template v-else>
      <view v-if="dlLoading" class="loading"><view class="spin"></view>LOADING</view>
      <view v-else-if="dlError" class="state">
        <text class="state-title">资料加载失败</text>
        <view class="state-desc">{{ dlError }}</view>
        <view class="state-btn" @tap="retry">重新加载</view>
      </view>
      <template v-else>
        <view class="dl-wrap">
          <view
            v-for="(item, index) in dls"
            :key="item.id"
            class="dl-row"
            hover-class="pressed"
            @tap="openFile(index)"
          >
            <view class="dl-ic mono">{{ item.ext }}</view>
            <view class="dl-info">
              <text class="dl-title">{{ item.title }}</text>
              <text class="dl-meta mono">{{ item.meta }}</text>
            </view>
            <view class="dl-act" :class="{ off: !item.hasFile }">{{ item.hasFile ? '下载' : '整理中' }}</view>
          </view>
          <view v-if="!dls.length" class="empty">暂无相关资料</view>
          <view v-if="loadingMore" class="loading"><view class="spin"></view>LOADING</view>
          <view v-else-if="dls.length && dlHasMore" class="load-end">上拉加载更多</view>
          <view v-else-if="dls.length && !dlHasMore" class="load-end">— 已加载全部 —</view>
        </view>
      </template>
    </template>

    <zy-tabbar :current="2" />
  </view>
</template>

<script>
import api from '../../common/api.js';
import fmt from '../../common/format.js';
import store from '../../common/store.js';
import { friendlyError, reportTrace } from '../../common/request.js';
import { track } from '../../common/track.js';
import ZyNav from '../../components/zy-nav.vue';
import ZyTabbar from '../../components/zy-tabbar.vue';

export default {
  components: { ZyNav, ZyTabbar },
  data() {
    return {
      tab: 'faq',
      kwInput: '',
      kw: '',
      faqs: [],
      faqOpen: 0,
      faqPage: 1,
      faqHasMore: false,
      faqTotal: 0,
      faqLoading: true,
      faqError: '',
      faqLoaded: false,
      dls: [],
      dlPage: 1,
      dlHasMore: false,
      dlTotal: 0,
      dlLoading: false,
      dlError: '',
      dlLoaded: false,
      loadingMore: false
    };
  },

  onLoad() {
    this._faqSeq = 0;
    this._dlSeq = 0;
    const q = store.faqQuery;
    if (q) {
      store.faqQuery = null;
      if (q.tab === 'download') {
        this.tab = 'download';
      }
    }
    if (this.tab === 'faq') {
      this.reloadFaq();
    } else {
      this.reloadDl();
    }
  },

  onPullDownRefresh() {
    const p = this.tab === 'faq' ? this.reloadFaq() : this.reloadDl();
    p.then(() => {
      uni.stopPullDownRefresh();
    });
  },

  onReachBottom() {
    if (this.loadingMore) return;
    if (this.tab === 'faq') {
      this.loadMoreFaq();
    } else {
      this.loadMoreDl();
    }
  },

  methods: {
    mapFaq(raw, index) {
      const n = index + 1;
      return {
        id: raw.id,
        qno: n < 10 ? '0' + n : '' + n,
        question: raw.question || '',
        answer: raw.answer || ''
      };
    },

    mapDl(raw) {
      const ext = String(raw.fileExt || '').toUpperCase();
      const sizeText = fmt.formatFileSize(raw.fileSize);
      return {
        id: raw.id,
        title: raw.title || '',
        fileUrl: raw.fileUrl ? fmt.assetUrl(raw.fileUrl) : '',
        hasFile: !!raw.fileUrl,
        ext: ext || 'FILE',
        meta: (sizeText ? sizeText + ' · ' : '') + fmt.formatTime(raw.updatetime, false)
      };
    },

    reloadFaq() {
      const seq = ++this._faqSeq;
      this.faqs = [];
      this.faqOpen = 0;
      this.faqPage = 1;
      this.faqHasMore = false;
      this.faqTotal = 0;
      this.faqLoading = true;
      this.faqError = '';
      this.faqLoaded = true;
      const params = { page: 1, pageSize: 10 };
      if (this.kw) params.kw = this.kw;
      return api
        .faqList(params)
        .then((body) => {
          if (seq !== this._faqSeq) return;
          const d = body.data || {};
          const list = (d.list || []).map((raw, i) => this.mapFaq(raw, i));
          const p = d.pagination || {};
          this.faqs = list;
          this.faqTotal = p.total || 0;
          this.faqPage = 1;
          this.faqHasMore = !!p.hasMore;
          this.faqLoading = false;
          this.faqOpen = list.length ? 0 : -1;
        })
        .catch((err) => {
          if (seq !== this._faqSeq) return;
          reportTrace(err);
          this.faqLoading = false;
          this.faqError = friendlyError(err);
        });
    },

    loadMoreFaq() {
      if (!this.faqHasMore || this.faqLoading || this.loadingMore) return;
      const seq = this._faqSeq;
      const next = this.faqPage + 1;
      this.loadingMore = true;
      const params = { page: next, pageSize: 10 };
      if (this.kw) params.kw = this.kw;
      api
        .faqList(params)
        .then((body) => {
          if (seq !== this._faqSeq) return;
          const d = body.data || {};
          const offset = this.faqs.length;
          const list = (d.list || []).map((raw, i) => this.mapFaq(raw, offset + i));
          const p = d.pagination || {};
          this.faqs = this.faqs.concat(list);
          this.faqPage = next;
          this.faqHasMore = !!p.hasMore;
          this.loadingMore = false;
        })
        .catch((err) => {
          if (seq !== this._faqSeq) return;
          reportTrace(err);
          this.loadingMore = false;
          uni.showToast({ title: friendlyError(err), icon: 'none' });
        });
    },

    reloadDl() {
      const seq = ++this._dlSeq;
      this.dls = [];
      this.dlPage = 1;
      this.dlHasMore = false;
      this.dlTotal = 0;
      this.dlLoading = true;
      this.dlError = '';
      this.dlLoaded = true;
      const params = { page: 1, pageSize: 10 };
      if (this.kw) params.kw = this.kw;
      return api
        .downloadList(params)
        .then((body) => {
          if (seq !== this._dlSeq) return;
          const d = body.data || {};
          const list = (d.list || []).map((raw) => this.mapDl(raw));
          const p = d.pagination || {};
          this.dls = list;
          this.dlTotal = p.total || 0;
          this.dlPage = 1;
          this.dlHasMore = !!p.hasMore;
          this.dlLoading = false;
        })
        .catch((err) => {
          if (seq !== this._dlSeq) return;
          reportTrace(err);
          this.dlLoading = false;
          this.dlError = friendlyError(err);
        });
    },

    loadMoreDl() {
      if (!this.dlHasMore || this.dlLoading) return;
      const seq = this._dlSeq;
      const next = this.dlPage + 1;
      this.loadingMore = true;
      const params = { page: next, pageSize: 10 };
      if (this.kw) params.kw = this.kw;
      api
        .downloadList(params)
        .then((body) => {
          if (seq !== this._dlSeq) return;
          const d = body.data || {};
          const list = (d.list || []).map((raw) => this.mapDl(raw));
          const p = d.pagination || {};
          this.dls = this.dls.concat(list);
          this.dlPage = next;
          this.dlHasMore = !!p.hasMore;
          this.loadingMore = false;
        })
        .catch((err) => {
          if (seq !== this._dlSeq) return;
          reportTrace(err);
          this.loadingMore = false;
          uni.showToast({ title: friendlyError(err), icon: 'none' });
        });
    },

    switchTab(tab) {
      if (tab === this.tab) return;
      this.tab = tab;
      this.loadingMore = false;
      if (tab === 'faq') {
        if (!this.faqLoaded || this.kw) this.reloadFaq();
      } else if (!this.dlLoaded || this.kw) {
        this.reloadDl();
      }
    },

    onKeywordInput(e) {
      this.kwInput = e.detail.value;
    },

    onSearch() {
      const kw = (this.kwInput || '').trim();
      this.kw = kw;
      if (this.tab === 'faq') {
        this.reloadFaq();
      } else {
        this.reloadDl();
      }
    },

    onClearKw() {
      this.kwInput = '';
      this.kw = '';
      if (this.tab === 'faq') {
        this.reloadFaq();
      } else {
        this.reloadDl();
      }
    },

    toggleFaq(idx) {
      this.faqOpen = this.faqOpen === idx ? -1 : idx;
    },

    openFile(idx) {
      const item = this.dls[idx];
      if (!item) return;
      if (!item.hasFile) {
        uni.showToast({ title: '资料整理中，请稍候', icon: 'none' });
        return;
      }
      track('download', item.title);
      uni.showLoading({ title: '打开中' });
      uni.downloadFile({
        url: item.fileUrl,
        success: (res) => {
          uni.hideLoading();
          if (res.statusCode !== 200 || !res.tempFilePath) {
            uni.showToast({ title: '文件下载失败', icon: 'none' });
            return;
          }
          const opt = {
            filePath: res.tempFilePath,
            showMenu: true,
            fail: () => {
              uni.showToast({ title: '文件打开失败', icon: 'none' });
            }
          };
          if (/^(PDF|DOC|DOCX|XLS|XLSX|PPT|PPTX)$/.test(item.ext)) {
            opt.fileType = item.ext.toLowerCase();
          }
          uni.openDocument(opt);
        },
        fail: () => {
          uni.hideLoading();
          uni.showToast({ title: '文件下载失败', icon: 'none' });
        }
      });
    },

    retry() {
      if (this.tab === 'faq') {
        this.reloadFaq();
      } else {
        this.reloadDl();
      }
    }
  }
};
</script>

<style>
.mast {
  padding: 28rpx 32rpx 32rpx;
  background: linear-gradient(180deg, #ffffff, #f4f9ff);
  border-bottom: 2rpx solid var(--line);
}

.mast-en {
  display: block;
  font-size: 19rpx;
  color: var(--cyan);
  letter-spacing: 4rpx;
}

.mast-title {
  display: block;
  margin-top: 10rpx;
  font-size: 42rpx;
  font-weight: 800;
  color: var(--ink);
  letter-spacing: 1rpx;
  line-height: 1.3;
}

.mast-p {
  display: block;
  margin-top: 12rpx;
  font-size: 24rpx;
  color: var(--muted);
  line-height: 1.75;
}

.mast-chip {
  display: inline-block;
  margin-top: 18rpx;
  height: 44rpx;
  line-height: 40rpx;
  padding: 0 20rpx;
  border-radius: 22rpx;
  border: 2rpx solid var(--line);
  background: #ffffff;
  font-size: 20rpx;
  color: var(--muted);
}

.tools {
  padding-top: 24rpx;
}

.seg {
  display: flex;
  padding: 6rpx;
  background: #e5eefb;
  border-radius: 20rpx;
}

.seg-item {
  flex: 1;
  height: 72rpx;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 16rpx;
  font-size: 26rpx;
  color: var(--muted);
}

.seg-item.on {
  background: #ffffff;
  border: 2rpx solid var(--line);
  color: var(--ink);
  font-weight: 700;
}

.kw-clear {
  flex-shrink: 0;
  padding: 0 18rpx;
  font-size: 22rpx;
  color: var(--muted);
}

/* FAQ */
.faq-wrap {
  padding: 8rpx 32rpx 0;
}

.faq-card {
  margin-top: 16rpx;
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-radius: 24rpx;
  overflow: hidden;
}

.faq-row {
  display: flex;
  align-items: flex-start;
  padding: 28rpx 24rpx;
  border-bottom: 2rpx solid #eef3fa;
}

.faq-row:last-child {
  border-bottom: 0;
}

.faq-qn {
  flex-shrink: 0;
  width: 72rpx;
  font-size: 22rpx;
  font-weight: 700;
  color: var(--cyan);
  line-height: 1.6;
  letter-spacing: 0.5rpx;
}

.faq-main {
  flex: 1;
  min-width: 0;
}

.faq-q {
  display: block;
  font-size: 28rpx;
  font-weight: 600;
  color: var(--ink);
  line-height: 1.55;
}

.faq-a {
  display: block;
  margin-top: 14rpx;
  padding-top: 14rpx;
  border-top: 2rpx dashed #e3ecf8;
  font-size: 25rpx;
  color: var(--muted);
  line-height: 1.85;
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

.faq-row.open .faq-plus::after {
  transform: scaleY(0);
}

/* 资料下载 */
.dl-wrap {
  padding: 8rpx 32rpx 0;
}

.dl-row {
  display: flex;
  align-items: center;
  margin-top: 16rpx;
  padding: 22rpx 24rpx;
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-left: 8rpx solid rgba(15, 168, 204, 0.55);
  border-radius: 20rpx;
}

.dl-ic {
  width: 76rpx;
  height: 76rpx;
  line-height: 72rpx;
  text-align: center;
  border-radius: 16rpx;
  border: 2rpx solid rgba(15, 168, 204, 0.4);
  background: #effbfd;
  color: var(--cyan);
  font-size: 19rpx;
  font-weight: 700;
  flex-shrink: 0;
  margin-right: 20rpx;
}

.dl-info {
  flex: 1;
  min-width: 0;
}

.dl-title {
  display: block;
  font-size: 27rpx;
  font-weight: 600;
  color: var(--ink);
  line-height: 1.45;
}

.dl-meta {
  display: block;
  margin-top: 6rpx;
  font-size: 20rpx;
  color: var(--dim);
}

.dl-act {
  flex-shrink: 0;
  margin-left: 16rpx;
  height: 56rpx;
  line-height: 56rpx;
  padding: 0 24rpx;
  border-radius: 28rpx;
  background: linear-gradient(120deg, #2f6fe8, #0fa8cc);
  color: #ffffff;
  font-size: 22rpx;
  font-weight: 600;
}

.dl-act.off {
  background: #eef3fa;
  color: var(--dim);
  font-weight: 500;
}

</style>
