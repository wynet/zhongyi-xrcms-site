<template>
  <view class="zn-wrap">
    <view
      class="zn"
      :class="['zn-' + theme, back ? 'zn-fixed' : '']"
      :style="{ paddingTop: statusBarHeight + 'px' }"
    >
      <view class="zn-bar" :style="{ height: navHeight + 'px' }">
        <view v-if="back" class="zn-acts">
          <view class="zn-back" hover-class="zn-press" @tap="goBack" aria-role="button" aria-label="返回上一页">
            <view class="zn-back-ic"></view>
          </view>
          <template v-if="home">
            <view class="zn-sep"></view>
            <view class="zn-home" hover-class="zn-press" @tap="goHome" aria-role="button" aria-label="返回首页">
              <text class="zn-home-tx">首页</text>
            </view>
          </template>
        </view>
        <view v-if="brand" class="zn-brandbox">
          <text class="zn-mark mono">TC</text>
          <view class="zn-brandtx">
            <text class="zn-brandname">{{ title }}</text>
            <text class="zn-brandsub mono">ELECTROPLATING CHEMISTRY</text>
          </view>
        </view>
        <text v-else class="zn-title">{{ title }}</text>
      </view>
    </view>
    <!-- 固定导航占位，避免页面内容被遮挡、首屏布局跳动 -->
    <view
      v-if="back"
      class="zn-holder"
      :style="{ height: statusBarHeight + navHeight + 'px' }"
    ></view>
  </view>
</template>

<script>
export default {
  name: 'ZyNav',
  props: {
    title: { type: String, default: '' },
    // brand=品牌渐变蓝；light=浅底深字（详情/表单/订单等二级页）；ink=深蓝
    theme: { type: String, default: 'brand' },
    // 首页品牌标识（TC 方标 + 中英品牌名）
    brand: { type: Boolean, default: false },
    back: { type: Boolean, default: false },
    // 二级页在返回键旁提供「首页」快捷入口，任意深度一键回首页
    home: { type: Boolean, default: true }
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
    },
    goHome() {
      uni.reLaunch({ url: '/pages/index/index' });
    }
  }
};
</script>

<style>
.zn-wrap {
  width: 100%;
}
.zn {
  width: 100%;
  box-sizing: border-box;
}
/* 二级页导航固定在顶部：页面滚动到详情表格/相关产品时，「返回 + 首页」始终可见可点 */
.zn-fixed {
  position: fixed;
  top: 0;
  left: 0;
  right: 0;
  z-index: 900;
}
.zn-holder {
  width: 100%;
}
.zn-brand {
  background: #0f233d;
  color: #ffffff;
}
.zn-light {
  background: #f7faff;
  color: #0f233d;
  border-bottom: 2rpx solid #cfdbe9;
}
.zn-ink {
  background: #0f233d;
  color: #ffffff;
}
.zn-bar {
  display: flex;
  align-items: center;
  padding-left: 24rpx;
  padding-right: 200rpx;
  min-width: 0;
}
.zn-acts {
  display: flex;
  align-items: center;
  height: 64rpx;
  padding: 0 4rpx;
  margin-left: -4rpx;
  margin-right: 14rpx;
  border-radius: 16rpx;
  background: #ffffff;
  border: 2rpx solid #cfdbe9;
  box-sizing: border-box;
  flex-shrink: 0;
}
.zn-back {
  width: 62rpx;
  height: 60rpx;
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
.zn-sep {
  width: 2rpx;
  height: 24rpx;
  background: #e2ebf8;
  flex-shrink: 0;
}
.zn-home {
  height: 60rpx;
  padding: 0 20rpx 0 16rpx;
  display: flex;
  align-items: center;
  justify-content: center;
}
.zn-home-tx {
  font-size: 24rpx;
  font-weight: 700;
  letter-spacing: 1rpx;
  color: #94501d;
  line-height: 1;
}
.zn-brand .zn-acts,
.zn-ink .zn-acts {
  background: rgba(255, 255, 255, 0.1);
  border-color: rgba(255, 255, 255, 0.28);
}
.zn-brand .zn-sep,
.zn-ink .zn-sep {
  background: rgba(255, 255, 255, 0.34);
}
.zn-brand .zn-home-tx,
.zn-ink .zn-home-tx {
  color: #ffffff;
}
.zn-press {
  opacity: 0.6;
}
.zn-title {
  flex: 1;
  min-width: 0;
  font-size: 32rpx;
  font-weight: 700;
  letter-spacing: 1rpx;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.zn-brandbox {
  display: flex;
  align-items: center;
  min-width: 0;
}
.zn-mark {
  width: 56rpx;
  height: 56rpx;
  line-height: 56rpx;
  text-align: center;
  border-radius: 14rpx;
  background: #ffffff;
  color: #0f233d;
  font-size: 19rpx;
  font-weight: 700;
  letter-spacing: 1rpx;
  flex-shrink: 0;
  margin-right: 16rpx;
}
.zn-brandtx {
  min-width: 0;
}
.zn-brandname {
  display: block;
  font-size: 32rpx;
  font-weight: 800;
  letter-spacing: 1rpx;
  line-height: 1.2;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.zn-brandsub {
  display: block;
  margin-top: 4rpx;
  font-size: 14rpx;
  letter-spacing: 1rpx;
  opacity: 0.56;
  line-height: 1;
  white-space: nowrap;
}
</style>
