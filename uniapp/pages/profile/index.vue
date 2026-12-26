<template>
  <view class="page has-tabbar">
    <zy-nav title="我的" theme="brand" />

    <view v-if="loading" class="loading"><view class="spin"></view>LOADING</view>

    <view v-else-if="error" class="state">
      <text class="state-title">会员信息加载失败</text>
      <view class="state-desc">{{ error }}</view>
      <view class="state-btn" @tap="retry">重新加载</view>
    </view>

    <view v-else-if="needBind" class="bind">
      <text class="bind-badge mono">MEMBER</text>
      <text class="bind-title">尚未建立会员档案</text>
      <text class="bind-p">授权微信手机号后，将自动关联您的历史订单、寄样记录与会员分层。</text>
      <button
        class="btn btn-pri btn-block bind-btn"
        open-type="getPhoneNumber"
        :disabled="binding"
        @getphonenumber="bindPhone"
      >{{ binding ? '授权中…' : '微信授权手机号' }}</button>
      <view class="bind-link" hover-class="pressed" @tap="callTel">联系业务人工建档</view>
    </view>

    <template v-else>
      <!-- 会员头卡（深蓝技术标签风） -->
      <view class="head">
        <view class="head-avatar">{{ initial }}</view>
        <view class="head-main">
          <view class="head-row">
            <text class="head-name">{{ profile.name }}</text>
            <text v-if="profile.rfmLayer" class="head-rfm">{{ profile.rfmLayer }}</text>
          </view>
          <text class="head-phone mono">{{ profile.phoneMasked }}</text>
          <text class="head-id mono">MEMBER ID {{ profile.memberId }}</text>
        </view>
      </view>

      <!-- 数据条 -->
      <view class="stats">
        <view v-for="item in stats" :key="item.label" class="stat">
          <text class="stat-num mono">{{ item.num }}</text>
          <text class="stat-label">{{ item.label }}</text>
        </view>
      </view>

      <!-- 分层与标签 -->
      <view class="layer">
        <view class="layer-head">
          <text class="layer-title">我的分层与标签</text>
          <text class="layer-en mono">RFM</text>
        </view>
        <view class="ltags">
          <text v-if="profile.rfmLayer" class="ltag hot">{{ profile.rfmLayer }}</text>
          <text v-for="(lb, li) in labels" :key="li" class="ltag">{{ lb }}</text>
          <text v-if="!profile.rfmLayer && !labels.length" class="ltag-empty">暂无标签，持续互动后将自动生成</text>
        </view>
        <text class="layer-note">分层由 RFM 自动计算，标签用于业务员更懂您的需求，数据仅用于本项目客户运营。</text>
      </view>

      <!-- 菜单：编号排版，不用 emoji -->
      <view class="menu">
        <view class="mrow" hover-class="pressed" @tap="goOrders">
          <text class="m-ic mono">01</text>
          <text class="m-label">我的订单</text>
          <view class="m-ar"></view>
        </view>
        <view class="mrow" hover-class="pressed" @tap="goRecords">
          <text class="m-ic mono">02</text>
          <text class="m-label">寄样与报价记录</text>
          <text v-if="formTotal > 0" class="m-extra mono">{{ formTotal }} 条</text>
          <view class="m-ar"></view>
        </view>
        <view class="mrow" hover-class="pressed" @tap="goAddresses">
          <text class="m-ic mono">03</text>
          <text class="m-label">收货地址</text>
          <view class="m-ar"></view>
        </view>
        <view class="mrow" hover-class="pressed" @tap="goFaq">
          <text class="m-ic mono">04</text>
          <text class="m-label">常见问题 FAQ</text>
          <view class="m-ar"></view>
        </view>
        <view class="mrow" hover-class="pressed" @tap="goDownloads">
          <text class="m-ic mono">05</text>
          <text class="m-label">资料下载</text>
          <view class="m-ar"></view>
        </view>
        <view class="mrow" hover-class="pressed" @tap="callTel">
          <text class="m-ic mono">06</text>
          <text class="m-label">联系业务 / 客服</text>
          <text class="m-extra mono">{{ site.tel }}</text>
          <view class="m-ar"></view>
        </view>
        <view class="mrow" hover-class="pressed" @tap="showPrivacy">
          <text class="m-ic mono">07</text>
          <text class="m-label">隐私政策</text>
          <view class="m-ar"></view>
        </view>
      </view>

      <view class="foot">
        <text v-if="site.company" class="foot-line">{{ site.company }}</text>
        <text v-if="site.addr || site.addrShort" class="foot-line">{{ site.addr || site.addrShort }}</text>
        <text v-if="site.tel" class="foot-line">服务热线 <text class="foot-tel mono" @tap="callTel">{{ site.tel }}</text><text v-if="site.time">（{{ site.time }}）</text></text>
        <text v-if="site.email" class="foot-line">{{ site.email }}</text>
        <text v-if="site.icp" class="foot-line">{{ site.icp }}</text>
      </view>
    </template>

    <zy-tabbar :current="3" />
  </view>
</template>

<script>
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
      loading: true,
      error: '',
      needBind: false,
      profile: null,
      initial: '中',
      stats: [],
      labels: [],
      formTotal: -1,
      binding: false,
      site: {}
    };
  },

  onLoad() {
    this._loadedOnce = false;
    this.syncSite();
    this.load();
  },

  onShow() {
    this.syncSite();
    if (this._loadedOnce) {
      this.load(this.profile);
    }
  },

  onPullDownRefresh() {
    this.syncSite(true);
    this.load(this.profile).then(() => {
      uni.stopPullDownRefresh();
    });
  },

  methods: {
    syncSite(force) {
      return appConfig.loadConfig({ force: !!force }).then((ac) => {
        this.site = ac.site;
        return ac;
      });
    },

    load(hasProfile) {
      if (!hasProfile) {
        this.loading = true;
        this.error = '';
        this.needBind = false;
      }
      return api
        .memberProfile()
        .then((body) => {
          const d = body.data || {};
          const name = d.name || '客户';
          this._loadedOnce = true;
          this.loading = false;
          this.error = '';
          this.needBind = false;
          this.profile = {
            memberId: d.memberId || 0,
            name,
            phoneMasked: d.phoneMasked || '',
            rfmLayer: d.rfmLayer || ''
          };
          this.initial = name.charAt(0);
          this.stats = [
            { num: String(d.orderCount || 0), label: '下单次数' },
            { num: '¥' + fmt.formatMoney(d.totalAmount || 0), label: '累计金额' },
            { num: String(d.formCount || 0), label: '寄样记录' },
            { num: d.lastOrderTime ? fmt.formatDateShort(d.lastOrderTime) : '—', label: '最近下单' }
          ];
          this.labels = Array.isArray(d.labels) ? d.labels : [];
          this.loadFormCount(hasProfile);
        })
        .catch((err) => {
          reportTrace(err);
          if (err && err.code === 40400) {
            this._loadedOnce = true;
            this.loading = false;
            this.needBind = true;
            this.error = '';
            this.profile = null;
            return;
          }
          if (!hasProfile) {
            this.loading = false;
            this.error = friendlyError(err);
          } else {
            uni.showToast({ title: friendlyError(err), icon: 'none' });
          }
        });
    },

    retry() {
      this.load(null);
    },

    // 寄样/报价记录数以 form/list 为准（含登录会员 uid 下的全部提交，不只按手机号归并）
    loadFormCount(keepOnFail) {
      api
        .formList({ page: 1, pageSize: 1 })
        .then((body) => {
          const p = (body && body.data && body.data.pagination) || {};
          const total = Number(p.total || 0);
          this.formTotal = total;
          const idx = this.stats.findIndex((s) => s.label === '寄样记录');
          if (idx >= 0) {
            this.stats[idx].num = String(total);
          }
        })
        .catch(() => {
          if (!keepOnFail) {
            this.formTotal = -1;
          }
        });
    },

    bindPhone(e) {
      const code = e.detail && e.detail.code;
      if (!code) {
        uni.showToast({ title: '已取消授权', icon: 'none' });
        return;
      }
      this.binding = true;
      api.userPhone({ phoneCode: code }).then(
        (body) => {
          const d = (body && body.data) || {};
          this.binding = false;
          if (!Number(d.memberId)) {
            // 后端未返回有效会员 ID 时不能提示成功，否则页面会停在未建档态且用户不知原因
            uni.showToast({ title: '会员绑定异常，请稍后重试或联系客服', icon: 'none' });
            return;
          }
          uni.showToast({ title: '手机号已授权', icon: 'success' });
          this.load(null);
        },
        (err) => {
          reportTrace(err);
          this.binding = false;
          uni.showToast({ title: friendlyError(err), icon: 'none' });
        }
      );
    },

    goOrders() {
      uni.navigateTo({ url: '/packageOrder/pages/user/orders' });
    },

    goRecords() {
      uni.navigateTo({ url: '/packageForm/pages/records/index' });
    },

    goAddresses() {
      uni.navigateTo({ url: '/pages/address/list' });
    },

    goFaq() {
      uni.reLaunch({ url: '/pages/faq/list' });
    },

    goDownloads() {
      store.faqQuery = { tab: 'download' };
      uni.reLaunch({ url: '/pages/faq/list' });
    },

    callTel() {
      nav.callTel();
    },

    showPrivacy() {
      uni.showModal({
        title: '隐私政策',
        content:
          '我们仅收集您主动提交的联系人、手机号与收货地址，用于业务联系、寄样与订单履约；会员中心手机号仅脱敏展示，完整手机号、openid 与登录凭证不会下发到客户端或用于其他用途。',
        showCancel: false,
        confirmText: '我知道了'
      });
    },

    goHome() {
      uni.reLaunch({ url: '/pages/index/index' });
    }
  }
};
</script>

<style>
/* 未建档态 */
.bind {
  margin: 32rpx;
  padding: 64rpx 40rpx 56rpx;
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-radius: 28rpx;
  text-align: center;
}

.bind-badge {
  display: inline-block;
  font-size: 19rpx;
  color: var(--cyan);
  letter-spacing: 4rpx;
  padding-bottom: 10rpx;
  border-bottom: 2rpx solid #dfeafb;
}

.bind-title {
  display: block;
  margin-top: 24rpx;
  font-size: 36rpx;
  font-weight: 800;
  color: var(--ink);
}

.bind-p {
  display: block;
  margin-top: 16rpx;
  font-size: 25rpx;
  color: var(--muted);
  line-height: 1.8;
}

.bind-btn {
  margin-top: 36rpx;
  width: 100%;
}

.bind-link {
  margin-top: 24rpx;
  font-size: 24rpx;
  color: var(--blue);
}

/* 会员头卡 */
.head {
  display: flex;
  align-items: center;
  margin: 24rpx 32rpx 0;
  padding: 34rpx 28rpx;
  border-radius: 28rpx;
  background: linear-gradient(135deg, #17335f, #23509a);
  color: #ffffff;
}

.head-avatar {
  width: 104rpx;
  height: 104rpx;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.14);
  border: 2rpx solid rgba(255, 255, 255, 0.32);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 44rpx;
  font-weight: 700;
  flex-shrink: 0;
  margin-right: 24rpx;
}

.head-main {
  flex: 1;
  min-width: 0;
}

.head-row {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 12rpx;
}

.head-name {
  font-size: 34rpx;
  font-weight: 800;
  letter-spacing: 1rpx;
}

.head-rfm {
  height: 38rpx;
  line-height: 34rpx;
  padding: 0 14rpx;
  border-radius: 19rpx;
  border: 2rpx solid rgba(255, 210, 138, 0.55);
  background: rgba(245, 154, 44, 0.18);
  color: #ffd28a;
  font-size: 19rpx;
  font-weight: 600;
}

.head-phone {
  display: block;
  margin-top: 10rpx;
  font-size: 24rpx;
  color: rgba(255, 255, 255, 0.76);
  letter-spacing: 1rpx;
}

.head-id {
  display: block;
  margin-top: 6rpx;
  font-size: 18rpx;
  color: rgba(255, 255, 255, 0.42);
  letter-spacing: 2rpx;
}

/* 数据条（上移压住头卡下缘，靠描边分层，不用阴影） */
.stats {
  position: relative;
  z-index: 2;
  display: flex;
  margin: -26rpx 44rpx 0;
  padding: 26rpx 0;
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-radius: 22rpx;
}

.stat {
  flex: 1;
  text-align: center;
  border-right: 2rpx solid #eef3fa;
  padding: 0 4rpx;
  min-width: 0;
}

.stat:last-child {
  border-right: 0;
}

.stat-num {
  display: block;
  font-size: 28rpx;
  font-weight: 700;
  color: var(--ink);
  line-height: 1.3;
  white-space: nowrap;
}

.stat-label {
  display: block;
  margin-top: 6rpx;
  font-size: 19rpx;
  color: var(--muted);
}

/* 分层卡 */
.layer {
  margin: 24rpx 32rpx 0;
  padding: 28rpx 26rpx;
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-radius: 24rpx;
}

.layer-head {
  display: flex;
  align-items: baseline;
}

.layer-title {
  font-size: 28rpx;
  font-weight: 700;
  color: var(--ink);
}

.layer-en {
  margin-left: auto;
  font-size: 19rpx;
  color: var(--cyan);
  letter-spacing: 3rpx;
}

.ltags {
  display: flex;
  flex-wrap: wrap;
  gap: 12rpx;
  margin-top: 20rpx;
}

.ltag {
  height: 52rpx;
  line-height: 48rpx;
  padding: 0 22rpx;
  border-radius: 26rpx;
  background: #eef4ff;
  color: #2f6fe8;
  font-size: 22rpx;
  font-weight: 500;
}

.ltag.hot {
  background: #fff5e6;
  color: var(--amber);
  border: 2rpx solid #f0cb92;
}

.ltag-empty {
  font-size: 23rpx;
  color: var(--dim);
  line-height: 1.7;
}

.layer-note {
  display: block;
  margin-top: 20rpx;
  padding-top: 18rpx;
  border-top: 2rpx solid #eef3fa;
  font-size: 21rpx;
  color: var(--dim);
  line-height: 1.75;
}

/* 菜单 */
.menu {
  margin: 24rpx 32rpx 0;
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-radius: 24rpx;
  overflow: hidden;
}

.mrow {
  display: flex;
  align-items: center;
  height: 104rpx;
  padding: 0 28rpx;
  border-bottom: 2rpx solid #eef3fa;
}

.mrow:last-child {
  border-bottom: 0;
}

.m-ic {
  width: 62rpx;
  font-size: 21rpx;
  font-weight: 700;
  color: var(--cyan);
  letter-spacing: 1rpx;
  flex-shrink: 0;
}

.m-label {
  font-size: 28rpx;
  color: var(--ink);
}

.m-extra {
  margin-left: auto;
  margin-right: 16rpx;
  font-size: 22rpx;
  color: var(--muted);
}

.m-ar {
  margin-left: auto;
  width: 14rpx;
  height: 14rpx;
  border-top: 2rpx solid #b3c3d9;
  border-right: 2rpx solid #b3c3d9;
  transform: rotate(45deg);
  flex-shrink: 0;
}

.m-extra + .m-ar {
  margin-left: 0;
}

/* 页脚 */
.foot {
  padding: 44rpx 32rpx 20rpx;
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

</style>
