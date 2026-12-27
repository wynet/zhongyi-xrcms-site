<template>
  <view class="page has-tabbar">
    <zy-nav title="我的" theme="light" />

    <view v-if="loading" class="loading"><view class="spin"></view>LOADING</view>

    <view v-else-if="error" class="state">
      <text class="state-title">会员信息加载失败</text>
      <view class="state-desc">{{ error }}</view>
      <view class="state-btn" @tap="retry">重新加载</view>
    </view>

    <view v-else-if="needBind" class="bind">
      <text class="bind-badge mono">SERVICE DESK</text>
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
      <!-- 会员卡：墨蓝 + 专属服务专线 -->
      <view class="head">
        <view class="head-top">
          <view class="head-avatar">{{ initial }}</view>
          <view class="head-main">
            <view class="head-row">
              <text class="head-name">{{ profile.name }}</text>
              <text v-if="profile.rfmLayer" class="head-rfm">{{ profile.rfmLayer }}</text>
            </view>
            <text class="head-phone mono">已授权会员 · {{ profile.phoneMasked }}</text>
            <text v-if="profile.memberId" class="head-id mono">MEMBER ID {{ profile.memberId }}</text>
          </view>
        </view>
        <view class="head-bottom">
          <view class="head-svc">
            <text class="head-svc-k">专属服务专线</text>
            <text class="head-svc-v mono">{{ site.tel || '0755-84067419' }}<text v-if="site.time"> · {{ site.time }}</text></text>
          </view>
          <view class="call-btn" hover-class="pressed" @tap="callTel">联系业务</view>
        </view>
      </view>

      <!-- 历史数据条 -->
      <view class="stats">
        <view v-for="item in stats" :key="item.label" class="stat">
          <text class="stat-num mono">{{ item.num }}</text>
          <text class="stat-label">{{ item.label }}</text>
        </view>
      </view>

      <!-- 状态驾驶舱 -->
      <view class="dash">
        <view class="dash-card" :class="{ hot: pendingCount > 0 }" hover-class="pressed" @tap="goRecords">
          <text class="dash-k">待付邮费</text>
          <text class="dash-v mono">{{ pendingCount > 0 ? '¥' + pendingFeeText : '0' }}</text>
          <text class="dash-em">{{ pendingCount > 0 ? pendingCount + ' 件样品待支付' : '暂无待付' }}</text>
        </view>
        <view class="dash-card" hover-class="pressed" @tap="goRecords">
          <text class="dash-k">寄样跟进</text>
          <text class="dash-v mono">{{ followCount }}</text>
          <text class="dash-em">已寄出 / 跟进中</text>
        </view>
        <view class="dash-card" hover-class="pressed" @tap="goRecords">
          <text class="dash-k">待报价</text>
          <text class="dash-v mono">{{ quotePending }}</text>
          <text class="dash-em">工程师处理中</text>
        </view>
      </view>

      <!-- 最近寄样：步骤条 + 待付邮费外露 -->
      <view class="sec-head sec-pad">
        <text class="sec-title">最近寄样</text>
        <text class="sec-en">Recent Sample</text>
        <view class="sec-more" @tap="goRecords">全部记录</view>
      </view>
      <view v-if="recent" class="sample-card">
        <view class="sample-head">
          <text class="sample-code mono">{{ recent.leadId ? '受理编号 #' + recent.leadId : 'SAMPLE' }}</text>
          <text class="sample-date">{{ recent.dateText }}</text>
        </view>
        <text class="sample-models">{{ recent.modelsText }}</text>
        <view class="progress">
          <view class="p-step done"><text class="p-tx">已提交</text></view>
          <view class="p-step" :class="recent.step2State"><text class="p-tx">{{ recent.step2Text }}</text></view>
          <view class="p-step" :class="recent.step3State"><text class="p-tx">已寄出</text></view>
        </view>
        <view class="sample-pay">
          <template v-if="recent.canPay">
            <text class="sample-amt mono">¥ {{ recent.feeText }}</text>
            <view class="sample-paybtn" hover-class="pressed" @tap="onPayRecent">{{ paying ? '支付处理中…' : '立即支付' }}</view>
          </template>
          <template v-else>
            <text class="sample-paynote">{{ recent.followStatusText }}{{ recent.fee > 0 ? ' · ' + recent.payStatusText : '' }}</text>
            <text class="sample-link" @tap="goRecords">查看记录 →</text>
          </template>
        </view>
      </view>
      <view v-else class="sample-empty">
        <text class="sample-empty-tx">暂无寄样记录，提交申请后可在此查看进度</text>
        <text class="sample-empty-act" @tap="goSample">申请寄样 →</text>
      </view>

      <!-- 分层与标签 -->
      <view class="layer">
        <view class="layer-head">
          <text class="layer-title">我的分层与标签</text>
          <text class="layer-en">RFM</text>
        </view>
        <view class="ltags">
          <text v-if="profile.rfmLayer" class="ltag hot">{{ profile.rfmLayer }}</text>
          <text v-for="(lb, li) in labels" :key="li" class="ltag">{{ lb }}</text>
          <text v-if="!profile.rfmLayer && !labels.length" class="ltag-empty">暂无标签，持续互动后将自动生成</text>
        </view>
        <text class="layer-note">分层由 RFM 自动计算，标签用于业务员更懂您的需求，数据仅用于本项目客户运营。</text>
      </view>

      <!-- 菜单 -->
      <view class="menu">
        <view class="mrow" hover-class="pressed" @tap="goAddresses">
          <text class="m-ic">址</text>
          <text class="m-label">收货地址</text>
          <view class="m-ar"></view>
        </view>
        <view class="mrow" hover-class="pressed" @tap="goOrders">
          <text class="m-ic">单</text>
          <text class="m-label">我的订单</text>
          <view class="m-ar"></view>
        </view>
        <view class="mrow" hover-class="pressed" @tap="goRecords">
          <text class="m-ic">样</text>
          <text class="m-label">寄样与报价记录</text>
          <text v-if="formTotal > 0" class="m-extra mono">{{ formTotal }} 条</text>
          <view class="m-ar"></view>
        </view>
        <view class="mrow" hover-class="pressed" @tap="goDownloads">
          <text class="m-ic">载</text>
          <text class="m-label">资料下载</text>
          <view class="m-ar"></view>
        </view>
        <view class="mrow" hover-class="pressed" @tap="goFaq">
          <text class="m-ic">问</text>
          <text class="m-label">常见问题 FAQ</text>
          <view class="m-ar"></view>
        </view>
        <view class="mrow" hover-class="pressed" @tap="callTel">
          <text class="m-ic">电</text>
          <text class="m-label">联系业务 / 客服</text>
          <text class="m-extra mono">{{ site.tel || '0755-84067419' }}</text>
          <view class="m-ar"></view>
        </view>
        <view class="mrow" hover-class="pressed" @tap="showPrivacy">
          <text class="m-ic">隐</text>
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
import { payLeadFee } from '../../common/formPay.js';
import { track } from '../../common/track.js';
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
      forms: [],
      // member/profile 下发的驾驶舱全量汇总（旧后端无此字段时为 null，退回本地累加）
      summary: null,
      pendingCount: 0,
      pendingFee: 0,
      pendingFeeText: '0',
      pendingLeadId: 0,
      followCount: 0,
      quotePending: 0,
      recent: null,
      paying: false,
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
          // 驾驶舱 4 个汇总字段：全量统计，不受 form/list 分页影响
          if (d.pendingFeeCount !== undefined && d.pendingFeeCount !== null) {
            this.summary = {
              pendingCount: Number(d.pendingFeeCount) || 0,
              pendingFee: Number(d.pendingFeeAmount) || 0,
              followCount: Number(d.followCount) || 0,
              quotePending: Number(d.quotePendingCount) || 0
            };
          } else {
            this.summary = null;
          }
          this.loadForms(hasProfile);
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

    mapForm(raw) {
      const type = raw.type === 'sample' ? 'sample' : 'quote';
      const fee = Number(raw.fee || 0);
      const payStatus = Number(raw.payStatus || 0);
      const followStatus = Number(raw.followStatus || 0);
      return {
        leadId: Number(raw.leadId || 0),
        type,
        typeName: raw.typeName || (type === 'sample' ? '寄样' : '报价'),
        productModel: raw.productModel || '',
        models: String(raw.productModel || '')
          .split(',')
          .map((s) => s.trim())
          .filter(Boolean),
        followStatus,
        followStatusText: raw.followStatusText || '待跟进',
        payStatus,
        payStatusText: raw.payStatusText || (type === 'sample' ? (payStatus === 2 ? '已付邮费' : '待付邮费') : ''),
        fee,
        feeText: fmt.formatMoney(fee),
        dateText: fmt.formatTime(raw.createdAt),
        canPay: !!raw.canPay && type === 'sample' && payStatus === 1
      };
    },

    buildRecent(f) {
      const feePending = f.payStatus === 1 && f.fee > 0;
      const paid = f.payStatus === 2 || f.fee <= 0;
      const shipped = f.followStatus >= 2;
      return Object.assign({}, f, {
        modelsText: f.models.length ? f.models.join(' · ') : '未指定产品',
        step2Text: f.fee > 0 ? (f.payStatus === 2 ? '已付邮费' : '待付邮费') : '无需付邮费',
        step2State: paid ? 'done' : 'now',
        step3State: shipped ? 'done' : (paid ? 'now' : ''),
        canPay: feePending && f.canPay
      });
    },

    // 寄样/报价记录：同时驱动记录数、待付邮费、待报价与最近寄样进度
    loadForms(keepOnFail) {
      return api
        .formList({ page: 1, pageSize: 20 })
        .then((body) => {
          const d = (body && body.data) || {};
          const total = Number((d.pagination && d.pagination.total) || 0);
          this.formTotal = total;
          const idx = this.stats.findIndex((s) => s.label === '寄样记录');
          if (idx >= 0) {
            this.stats[idx].num = String(total);
          }
          this.forms = (d.list || []).map((raw) => this.mapForm(raw));
          this.computeDash();
        })
        .catch(() => {
          if (!keepOnFail) {
            this.formTotal = -1;
          }
        });
    },

    computeDash() {
      const pending = this.forms.filter((f) => f.type === 'sample' && f.payStatus === 1 && f.fee > 0);
      const firstPay = pending.find((f) => f.canPay);
      this.pendingLeadId = firstPay ? firstPay.leadId : 0;
      if (this.summary) {
        // 优先使用后端全量汇总（记录超 20 条也准确）
        this.pendingCount = this.summary.pendingCount;
        this.pendingFee = this.summary.pendingFee;
        this.followCount = this.summary.followCount;
        this.quotePending = this.summary.quotePending;
      } else {
        // 兼容旧后端：用最近 20 条本地累加
        this.pendingCount = pending.length;
        this.pendingFee = pending.reduce((sum, f) => sum + f.fee, 0);
        this.followCount = this.forms.filter((f) => f.type === 'sample' && f.followStatus >= 1 && f.followStatus <= 2).length;
        this.quotePending = this.forms.filter((f) => f.type === 'quote' && f.followStatus < 2).length;
      }
      this.pendingFeeText = fmt.formatMoney(this.pendingFee);
      const sample = this.forms.find((f) => f.type === 'sample');
      this.recent = sample ? this.buildRecent(sample) : null;
    },

    onPayRecent() {
      const leadId = this.pendingLeadId || (this.recent && this.recent.canPay ? this.recent.leadId : 0);
      if (this.paying || !leadId) return;
      this.paying = true;
      payLeadFee(leadId)
        .then((r) => {
          this.paying = false;
          if (r && r.paid) {
            track('form_fee_paid', 'lead:' + leadId);
            uni.showToast({ title: '邮费已支付', icon: 'success' });
            // 重新拉取会员档案与记录，驾驶舱汇总同步刷新
            this.load(this.profile);
            return;
          }
          if (r && r.cancelled) {
            uni.showToast({ title: '已取消支付', icon: 'none' });
            return;
          }
          if (r && r.confirming) {
            uni.showToast({ title: '支付确认中，请稍后刷新', icon: 'none' });
            this.load(this.profile);
          }
        })
        .catch((err) => {
          reportTrace(err);
          this.paying = false;
          uni.showToast({ title: friendlyError(err), icon: 'none' });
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

    goSample() {
      nav.toForm('sample', '', 'mp:profile');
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
  border: 2rpx solid #e3edf9;
  border-radius: 28rpx;
  text-align: center;
}

.bind-badge {
  display: inline-block;
  font-size: 19rpx;
  color: #2f6fe8;
  letter-spacing: 3rpx;
  padding-bottom: 10rpx;
  border-bottom: 2rpx solid #cfe0f8;
}

.bind-title {
  display: block;
  margin-top: 24rpx;
  font-size: 36rpx;
  font-weight: 800;
  color: #14294b;
}

.bind-p {
  display: block;
  margin-top: 16rpx;
  font-size: 25rpx;
  color: #5b7394;
  line-height: 1.8;
}

.bind-btn {
  margin-top: 36rpx;
  width: 100%;
}

.bind-link {
  margin-top: 24rpx;
  font-size: 24rpx;
  color: #2f6fe8;
}

/* 会员卡（墨蓝 + 网格） */
.head {
  margin: 16rpx 32rpx 0;
  padding: 30rpx 28rpx 24rpx;
  border-radius: 30rpx;
  background-color: #10294b;
  background-image:
    linear-gradient(rgba(160, 205, 255, 0.07) 2rpx, transparent 2rpx),
    linear-gradient(90deg, rgba(160, 205, 255, 0.07) 2rpx, transparent 2rpx),
    linear-gradient(135deg, #10294b 0%, #143a72 52%, #0f5f92 100%);
  background-size: 40rpx 40rpx, 40rpx 40rpx, 100% 100%;
  color: #f5f9ff;
}

.head-top {
  display: flex;
  align-items: center;
}

.head-avatar {
  width: 92rpx;
  height: 92rpx;
  border-radius: 24rpx;
  background: rgba(255, 255, 255, 0.12);
  border: 2rpx solid rgba(255, 255, 255, 0.3);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 38rpx;
  font-weight: 800;
  flex-shrink: 0;
  margin-right: 22rpx;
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
  line-height: 1.25;
}

.head-rfm {
  height: 38rpx;
  line-height: 34rpx;
  padding: 0 14rpx;
  border-radius: 8rpx;
  border: 2rpx solid rgba(255, 210, 138, 0.55);
  background: rgba(245, 154, 44, 0.18);
  color: #ffd28a;
  font-size: 19rpx;
  font-weight: 700;
  box-sizing: border-box;
}

.head-phone {
  display: block;
  margin-top: 8rpx;
  font-size: 21rpx;
  color: #a9c7e7;
  letter-spacing: 0.5rpx;
}

.head-id {
  display: block;
  margin-top: 4rpx;
  font-size: 17rpx;
  color: rgba(255, 255, 255, 0.4);
  letter-spacing: 2rpx;
}

.head-bottom {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: 24rpx;
  padding-top: 20rpx;
  border-top: 2rpx solid rgba(160, 205, 255, 0.18);
}

.head-svc {
  min-width: 0;
}

.head-svc-k {
  display: block;
  font-size: 19rpx;
  color: #8fb2d5;
  line-height: 1.5;
}

.head-svc-v {
  display: block;
  margin-top: 2rpx;
  font-size: 23rpx;
  color: #eaf3ff;
  font-weight: 600;
}

.call-btn {
  flex-shrink: 0;
  height: 56rpx;
  line-height: 52rpx;
  padding: 0 22rpx;
  border-radius: 14rpx;
  background: rgba(127, 217, 232, 0.16);
  border: 2rpx solid rgba(127, 217, 232, 0.55);
  color: #c3f1fa;
  font-size: 21rpx;
  font-weight: 600;
  box-sizing: border-box;
}

/* 历史数据条 */
.stats {
  display: flex;
  margin: 20rpx 32rpx 0;
  padding: 22rpx 0;
  background: #ffffff;
  border: 2rpx solid #e3edf9;
  border-radius: 22rpx;
}

.stat {
  flex: 1;
  text-align: center;
  border-right: 2rpx solid #f1f6fd;
  padding: 0 4rpx;
  min-width: 0;
}

.stat:last-child {
  border-right: 0;
}

.stat-num {
  display: block;
  font-size: 28rpx;
  font-weight: 800;
  color: #14294b;
  line-height: 1.3;
  white-space: nowrap;
}

.stat-label {
  display: block;
  margin-top: 6rpx;
  font-size: 19rpx;
  color: #5b7394;
}

/* 状态驾驶舱 */
.dash {
  display: flex;
  gap: 14rpx;
  margin: 20rpx 32rpx 0;
}

.dash-card {
  flex: 1;
  min-width: 0;
  padding: 18rpx 16rpx;
  background: #ffffff;
  border: 2rpx solid #e3edf9;
  border-radius: 22rpx;
  box-sizing: border-box;
}

.dash-card.hot {
  border-color: #cfe0f8;
  background: #f2f7ff;
}

.dash-k {
  display: block;
  font-size: 19rpx;
  color: #5b7394;
  line-height: 1.4;
}

.dash-card.hot .dash-k {
  color: #2f6fe8;
}

.dash-v {
  display: block;
  margin-top: 8rpx;
  font-size: 34rpx;
  font-weight: 800;
  color: #14294b;
  line-height: 1.1;
  letter-spacing: -0.5rpx;
  white-space: nowrap;
}

.dash-em {
  display: block;
  margin-top: 8rpx;
  font-size: 17rpx;
  color: #5b7394;
  line-height: 1.35;
}

.dash-card.hot .dash-em {
  color: #2f6fe8;
}

/* 最近寄样 */
.sec-pad {
  padding: 36rpx 32rpx 16rpx;
  margin-bottom: 0;
}

.sample-card {
  margin: 0 32rpx;
  padding: 22rpx 24rpx;
  background: #ffffff;
  border: 2rpx solid #e3edf9;
  border-radius: 22rpx;
}

.sample-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.sample-code {
  font-size: 20rpx;
  font-weight: 700;
  color: #2f6fe8;
  letter-spacing: 0.5rpx;
}

.sample-date {
  font-size: 19rpx;
  color: #8fa3c0;
}

.sample-models {
  display: block;
  margin-top: 8rpx;
  font-size: 25rpx;
  font-weight: 700;
  color: #14294b;
  line-height: 1.5;
  overflow: hidden;
  text-overflow: ellipsis;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
}

/* 步骤条：纯 CSS 圆点 + 连线 */
.progress {
  display: flex;
  align-items: flex-start;
  margin-top: 24rpx;
}

.p-step {
  flex: 1;
  position: relative;
  text-align: center;
}

.p-step::before {
  content: '';
  display: block;
  width: 18rpx;
  height: 18rpx;
  margin: 0 auto 8rpx;
  border-radius: 50%;
  background: #ffffff;
  border: 4rpx solid #cfe0f8;
  box-sizing: border-box;
}

.p-step::after {
  content: '';
  position: absolute;
  top: 8rpx;
  left: calc(50% + 18rpx);
  width: calc(100% - 36rpx);
  height: 2rpx;
  background: #cfe0f8;
}

.p-step:last-child::after {
  display: none;
}

.p-tx {
  font-size: 18rpx;
  color: #8fa3c0;
  line-height: 1.4;
}

.p-step.done .p-tx {
  color: #375172;
}

.p-step.done::before {
  background: #2f6fe8;
  border-color: #2f6fe8;
}

.p-step.done::after {
  background: #2f6fe8;
}

.p-step.now .p-tx {
  color: #2f6fe8;
  font-weight: 700;
}

.p-step.now::before {
  background: #f2f7ff;
  border-color: #2f6fe8;
}

.sample-pay {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: 22rpx;
  padding-top: 18rpx;
  border-top: 2rpx dashed #e3edf9;
}

.sample-amt {
  font-size: 32rpx;
  font-weight: 800;
  color: #2f6fe8;
}

.sample-paybtn {
  height: 64rpx;
  line-height: 64rpx;
  padding: 0 28rpx;
  border-radius: 14rpx;
  background: #2f6fe8;
  color: #ffffff;
  font-size: 23rpx;
  font-weight: 700;
}

.sample-paynote {
  font-size: 21rpx;
  color: #5b7394;
}

.sample-link {
  font-size: 22rpx;
  color: #2f6fe8;
  font-weight: 600;
}

.sample-empty {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin: 0 32rpx;
  padding: 26rpx 24rpx;
  background: #ffffff;
  border: 2rpx dashed #cfe0f8;
  border-radius: 22rpx;
}

.sample-empty-tx {
  flex: 1;
  min-width: 0;
  font-size: 22rpx;
  color: #5b7394;
  line-height: 1.5;
}

.sample-empty-act {
  flex-shrink: 0;
  margin-left: 16rpx;
  font-size: 22rpx;
  color: #2f6fe8;
  font-weight: 700;
}

/* 分层卡 */
.layer {
  margin: 24rpx 32rpx 0;
  padding: 24rpx 24rpx;
  background: #ffffff;
  border: 2rpx solid #e3edf9;
  border-radius: 22rpx;
}

.layer-head {
  display: flex;
  align-items: baseline;
}

.layer-title {
  font-size: 26rpx;
  font-weight: 800;
  color: #14294b;
}

.layer-en {
  margin-left: auto;
  font-family: Georgia, "Times New Roman", serif;
  font-style: italic;
  font-size: 19rpx;
  color: #5b7394;
}

.ltags {
  display: flex;
  flex-wrap: wrap;
  gap: 12rpx;
  margin-top: 18rpx;
}

.ltag {
  height: 48rpx;
  line-height: 44rpx;
  padding: 0 18rpx;
  border-radius: 10rpx;
  background: #f2f7ff;
  border: 2rpx solid #cfe0f8;
  color: #375172;
  font-size: 21rpx;
  box-sizing: border-box;
}

.ltag.hot {
  background: #f2f7ff;
  color: #2f6fe8;
  border-color: #cfe0f8;
  font-weight: 700;
}

.ltag-empty {
  font-size: 22rpx;
  color: #8fa3c0;
  line-height: 1.7;
}

.layer-note {
  display: block;
  margin-top: 18rpx;
  padding-top: 16rpx;
  border-top: 2rpx solid #f1f6fd;
  font-size: 20rpx;
  color: #8fa3c0;
  line-height: 1.7;
}

/* 菜单 */
.menu {
  margin: 24rpx 32rpx 0;
  background: #ffffff;
  border: 2rpx solid #e3edf9;
  border-radius: 22rpx;
  overflow: hidden;
}

.mrow {
  display: flex;
  align-items: center;
  height: 100rpx;
  padding: 0 24rpx;
  border-bottom: 2rpx solid #f1f6fd;
}

.mrow:last-child {
  border-bottom: 0;
}

.m-ic {
  width: 48rpx;
  height: 48rpx;
  line-height: 44rpx;
  text-align: center;
  flex-shrink: 0;
  margin-right: 20rpx;
  border-radius: 12rpx;
  background: #f5f9ff;
  border: 2rpx solid #e3edf9;
  font-size: 21rpx;
  font-weight: 700;
  color: #375172;
  box-sizing: border-box;
}

.m-label {
  flex: 1;
  min-width: 0;
  font-size: 27rpx;
  font-weight: 600;
  color: #14294b;
}

.m-extra {
  margin-right: 14rpx;
  font-size: 21rpx;
  color: #5b7394;
}

.m-ar {
  width: 14rpx;
  height: 14rpx;
  border-top: 2rpx solid #cfe0f8;
  border-right: 2rpx solid #cfe0f8;
  transform: rotate(45deg);
  flex-shrink: 0;
}

/* 页脚 */
.foot {
  padding: 44rpx 32rpx 20rpx;
  text-align: center;
}

.foot-line {
  display: block;
  font-size: 22rpx;
  color: #5b7394;
  line-height: 1.9;
}

.foot-tel {
  color: #2f6fe8;
  font-weight: 700;
}
</style>
