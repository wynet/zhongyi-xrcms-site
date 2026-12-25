<template>
  <view class="zn" :class="'zn-' + theme" :style="{ paddingTop: statusBarHeight + 'px' }">
    <view class="zn-bar" :style="{ height: navHeight + 'px' }">
      <view v-if="back" class="zn-back" hover-class="zn-press" @tap="goBack">
        <view class="zn-back-ic"></view>
      </view>
      <text class="zn-title">{{ title }}</text>
    </view>
  </view>
</template>

<script>
export default {
  name: 'ZyNav',
  props: {
    title: { type: String, default: '' },
    // brand=品牌渐变蓝；light=浅底深字（详情/表单/订单等二级页）；ink=深蓝
    theme: { type: String, default: 'brand' },
    back: { type: Boolean, default: false }
  },
  data() {
    return {
      statusBarHeight: 20,
      navHeight: 44
    };
  },
  mounted() {
    this.calcHeight();
  },
  methods: {
    calcHeight() {
      let statusBarHeight = 20;
      try {
        const sys = uni.getSystemInfoSync();
        statusBarHeight = sys.statusBarHeight || 20;
      } catch (e) {}
      let navHeight = 44;
      try {
        if (typeof uni.getMenuButtonBoundingClientRect === 'function') {
          const menu = uni.getMenuButtonBoundingClientRect();
          if (menu && menu.top && menu.height) {
            navHeight = Math.max(32, (menu.top - statusBarHeight) * 2 + menu.height);
          }
        }
      } catch (e) {}
      this.statusBarHeight = statusBarHeight;
      this.navHeight = navHeight;
    },
    goBack() {
      const pages = getCurrentPages();
      if (pages.length > 1) {
        uni.navigateBack();
      } else {
        uni.reLaunch({ url: '/pages/index/index' });
      }
    }
  }
};
</script>

<style>
.zn {
  width: 100%;
}
.zn-brand {
  background: linear-gradient(120deg, #2f6fe8, #0fa8cc);
  color: #ffffff;
}
.zn-light {
  background: #f7faff;
  color: #14294b;
  border-bottom: 2rpx solid #dbe6f6;
}
.zn-ink {
  background: linear-gradient(135deg, #17335f, #23509a);
  color: #ffffff;
}
.zn-bar {
  display: flex;
  align-items: center;
  padding-left: 32rpx;
  padding-right: 200rpx;
  min-width: 0;
}
.zn-back {
  width: 64rpx;
  height: 64rpx;
  margin-left: -16rpx;
  margin-right: 4rpx;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}
.zn-back-ic {
  width: 20rpx;
  height: 20rpx;
  border-left: 4rpx solid currentColor;
  border-bottom: 4rpx solid currentColor;
  transform: rotate(45deg);
  margin-left: 8rpx;
}
.zn-press {
  opacity: 0.6;
}
.zn-title {
  font-size: 32rpx;
  font-weight: 700;
  letter-spacing: 1rpx;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
</style>
