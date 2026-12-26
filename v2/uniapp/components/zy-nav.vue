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
        <view v-if="logo" class="zn-logo">
          <image class="zn-logo-img" :src="logo" mode="aspectFit" aria-label="中亿泰昌" />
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
    // 品牌标识图片地址（来自后台 site/config 的 logo 字段，与 H5/PC 同源）；为空则显示文字标题
    logo: { type: String, default: '' },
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
  background: linear-gradient(120deg, #2f6fe8, #0fa8cc);
  color: #ffffff;
}
.zn-light {
  background: #f7faff;
  color: #14294b;
  border-bottom: 2rpx solid #e3edf9;
}
.zn-ink {
  background: linear-gradient(135deg, #10294b 0%, #143a72 52%, #0f5f92 100%);
  color: #ffffff;
}
/* clear=透明导航，用于首页「导航 + Hero 合成一整块」的彩色头部 */
.zn-clear {
  background: transparent;
  color: #ffffff;
}
.zn-bar {
  display: flex;
  align-items: center;
  padding-left: 24rpx;
  padding-right: 200rpx;
  min-width: 0;
}

/* 品牌标识：白底衬底，保证深色实拍图上也清晰 */
.zn-logo {
  height: 60rpx;
  padding: 0 16rpx;
  flex-shrink: 0;
  margin-right: 16rpx;
  border-radius: 30rpx;
  background: rgba(255, 255, 255, 0.92);
  display: flex;
  align-items: center;
  box-sizing: border-box;
}

.zn-logo-img {
  width: 168rpx;
  height: 44rpx;
}
.zn-acts {
  display: flex;
  align-items: center;
  height: 64rpx;
  padding: 0 4rpx;
  margin-left: -4rpx;
  margin-right: 14rpx;
  border-radius: 32rpx;
  background: #ffffff;
  border: 2rpx solid #e3edf9;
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
  background: #e3edf9;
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
  color: #2f6fe8;
  line-height: 1;
}
.zn-brand .zn-acts,
.zn-ink .zn-acts {
  background: rgba(255, 255, 255, 0.16);
  border-color: rgba(255, 255, 255, 0.34);
}
.zn-brand .zn-sep,
.zn-ink .zn-sep {
  background: rgba(255, 255, 255, 0.34);
}
.zn-brand .zn-home-tx,
.zn-ink .zn-home-tx {
  color: #ffffff;
}
/* 浅色光晕头部上的返回/首页胶囊：白底浅描边 + 深色图标 */
.zn-clear .zn-acts {
  background: rgba(255, 255, 255, 0.2);
  border-color: rgba(255, 255, 255, 0.42);
}
.zn-clear .zn-sep {
  background: rgba(255, 255, 255, 0.42);
}
.zn-clear .zn-home-tx {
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
</style>
