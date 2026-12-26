<template>
  <view class="page ad-page">
    <zy-nav title="收货地址" theme="light" :back="true" />

    <view v-if="loading" class="loading"><view class="spin"></view>LOADING</view>

    <view v-else-if="needBind" class="state">
      <text class="state-title">尚未绑定会员</text>
      <view class="state-desc">授权手机号后可保存常用收货地址，寄样和下单时一键带入。</view>
      <view class="state-btn" hover-class="pressed" @tap="goProfile">去「我的」授权</view>
    </view>

    <view v-else-if="error" class="state">
      <text class="state-title">地址加载失败</text>
      <view class="state-desc">{{ error }}</view>
      <view class="state-btn" hover-class="pressed" @tap="load">重新加载</view>
    </view>

    <template v-else>
      <view v-if="selectMode && list.length" class="ad-tip">点击地址即可带回上一页</view>

      <view
        v-for="a in list"
        :key="a.id"
        class="ad-card"
        :class="{ 'is-select': selectMode }"
        hover-class="pressed"
        @tap="onPick(a)"
      >
        <view class="ad-top">
          <text class="ad-name">{{ a.name }}</text>
          <text class="ad-phone mono">{{ a.phone }}</text>
          <text v-if="a.isDefault" class="ad-badge">默认</text>
        </view>
        <text class="ad-full">{{ a.full }}</text>
        <view class="ad-acts">
          <view class="ad-act" hover-class="pressed" @tap.stop="setDefault(a)">{{ a.isDefault ? '默认地址' : '设为默认' }}</view>
          <view class="ad-act" hover-class="pressed" @tap.stop="edit(a)">编辑</view>
          <view class="ad-act danger" hover-class="pressed" @tap.stop="remove(a)">删除</view>
        </view>
      </view>

      <view v-if="!list.length" class="state ad-empty">
        <text class="state-title">还没有收货地址</text>
        <view class="state-desc">添加常用地址后，申请寄样或下单时可以直接选择。</view>
      </view>

      <view class="ad-bar">
        <view class="btn btn-pri btn-block" hover-class="pressed" @tap="add">+ 新增地址</view>
      </view>
    </template>
  </view>
</template>

<script>
import api from '../../common/api.js';
import { friendlyError, reportTrace } from '../../common/request.js';
import ZyNav from '../../components/zy-nav.vue';

export default {
  components: { ZyNav },
  data() {
    return {
      loading: true,
      error: '',
      needBind: false,
      list: [],
      selectMode: false,
      busy: false
    };
  },

  onLoad(options) {
    options = options || {};
    this.selectMode = String(options.select || '') === '1';
    this.load();
  },

  onShow() {
    // 首次进入 onShow 紧跟 onLoad，不重复请求；从新增/编辑页返回时刷新
    if (this._shown) {
      this.load(false);
    }
    this._shown = true;
  },

  onPullDownRefresh() {
    this.load(false).then(() => {
      uni.stopPullDownRefresh();
    });
  },

  methods: {
    load(showLoading) {
      if (showLoading !== false && !this._loaded) {
        this.loading = true;
      }
      this.error = '';
      this.needBind = false;
      return api
        .addressList()
        .then((body) => {
          const list = (body && body.data && body.data.list) || [];
          this._loaded = true;
          this.loading = false;
          this.list = list;
        })
        .catch((err) => {
          reportTrace(err);
          this._loaded = true;
          this.loading = false;
          if (err && err.code === 40400) {
            this.needBind = true;
            this.list = [];
            return;
          }
          this.error = friendlyError(err);
        });
    },

    goProfile() {
      uni.reLaunch({ url: '/pages/profile/index' });
    },

    add() {
      uni.navigateTo({ url: '/pages/address/edit' });
    },

    edit(a) {
      uni.navigateTo({ url: '/pages/address/edit?id=' + a.id });
    },

    setDefault(a) {
      if (a.isDefault || this.busy) return;
      this.busy = true;
      api.addressSetDefault({ id: a.id }).then(
        () => {
          this.busy = false;
          uni.showToast({ title: '已设为默认', icon: 'success' });
          this.load(false);
        },
        (err) => {
          reportTrace(err);
          this.busy = false;
          uni.showToast({
            title: err && err.code === 40400 ? '地址不存在或已删除' : friendlyError(err),
            icon: 'none'
          });
          this.load(false);
        }
      );
    },

    remove(a) {
      uni.showModal({
        title: '删除地址',
        content: '确定删除「' + a.name + '」的收货地址？',
        confirmColor: '#d4380d',
        success: (res) => {
          if (!res.confirm || this.busy) return;
          this.busy = true;
          api.addressDelete({ id: a.id }).then(
            () => {
              this.busy = false;
              uni.showToast({ title: '已删除', icon: 'success' });
              this.load(false);
            },
            (err) => {
              reportTrace(err);
              this.busy = false;
              uni.showToast({
                title: err && err.code === 40400 ? '地址不存在或已删除' : friendlyError(err),
                icon: 'none'
              });
              this.load(false);
            }
          );
        }
      });
    },

    onPick(a) {
      if (!this.selectMode) return;
      try {
        uni.setStorageSync('zy_pick_address', a);
      } catch (e) {}
      uni.navigateBack();
    }
  }
};
</script>

<style scoped>
.ad-page {
  min-height: 100vh;
  padding-bottom: 200rpx;
}

.ad-tip {
  margin: 20rpx 32rpx 0;
  padding: 18rpx 24rpx;
  border-radius: 16rpx;
  background: #e8f1ff;
  color: var(--blue);
  font-size: 23rpx;
}

.ad-card {
  margin: 24rpx 32rpx 0;
  padding: 28rpx;
  background: #fff;
  border-radius: 24rpx;
  border: 2rpx solid var(--line);
  box-shadow: 0 8rpx 24rpx rgba(20, 41, 75, 0.04);
}

.ad-card.is-select {
  border-color: #b9d2ff;
}

.ad-top {
  display: flex;
  align-items: center;
  gap: 16rpx;
}

.ad-name {
  font-size: 30rpx;
  font-weight: 700;
  color: var(--ink);
}

.ad-phone {
  font-size: 26rpx;
  color: var(--muted);
}

.ad-badge {
  margin-left: auto;
  padding: 4rpx 14rpx;
  border-radius: 999rpx;
  background: #e8f1ff;
  color: var(--blue);
  font-size: 20rpx;
  font-weight: 600;
}

.ad-full {
  display: block;
  margin-top: 14rpx;
  font-size: 26rpx;
  line-height: 1.7;
  color: var(--ink);
}

.ad-acts {
  display: flex;
  justify-content: flex-end;
  gap: 36rpx;
  margin-top: 22rpx;
  padding-top: 20rpx;
  border-top: 2rpx solid var(--line);
}

.ad-act {
  font-size: 24rpx;
  color: var(--muted);
}

.ad-act.danger {
  color: #d4380d;
}

.ad-empty {
  padding-top: 120rpx;
}

.ad-bar {
  position: fixed;
  left: 0;
  right: 0;
  bottom: 0;
  padding: 20rpx 32rpx calc(20rpx + env(safe-area-inset-bottom));
  background: rgba(255, 255, 255, 0.96);
  border-top: 2rpx solid var(--line);
}
</style>
