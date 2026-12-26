<template>
  <view class="zt-bar">
    <view
      v-for="(item, index) in list"
      :key="item.path"
      class="zt-item"
      :class="{ 'zt-on': current === index }"
      @tap="switchTo(item.path, index)"
    >
      <view class="zt-pill">
        <image class="zt-ic" :src="current === index ? item.iconOn : item.icon" mode="aspectFit" />
        <text class="zt-lb">{{ item.text }}</text>
      </view>
    </view>
  </view>
</template>

<script>
/**
 * 自定义底部 Tabbar（不依赖各端原生 tabBar / custom-tab-bar 差异）
 * Tab 切换用 uni.reLaunch 重建页面，4 个主页面各自引入并传 current
 */
export default {
  name: 'ZyTabbar',
  props: {
    current: { type: Number, default: 0 }
  },
  data() {
    return {
      list: [
        { path: '/pages/index/index', text: '首页', icon: '/static/icons/tab-home.svg', iconOn: '/static/icons/tab-home-on.svg' },
        { path: '/pages/product/list', text: '产品', icon: '/static/icons/tab-grid.svg', iconOn: '/static/icons/tab-grid-on.svg' },
        { path: '/pages/faq/list', text: 'FAQ', icon: '/static/icons/tab-faq.svg', iconOn: '/static/icons/tab-faq-on.svg' },
        { path: '/pages/profile/index', text: '我的', icon: '/static/icons/tab-user.svg', iconOn: '/static/icons/tab-user-on.svg' }
      ]
    };
  },
  methods: {
    switchTo(path, index) {
      if (index === this.current) return;
      uni.reLaunch({ url: path });
    }
  }
};
</script>

<style>
.zt-bar {
  position: fixed;
  left: 0;
  right: 0;
  bottom: 0;
  z-index: 100;
  display: flex;
  background: #fbfdff;
  border-top: 2rpx solid #e3edf9;
  padding: 12rpx 16rpx calc(12rpx + env(safe-area-inset-bottom));
}
.zt-item {
  flex: 1;
  height: 88rpx;
  display: flex;
  align-items: center;
  justify-content: center;
}
.zt-pill {
  display: flex;
  align-items: center;
  justify-content: center;
  height: 72rpx;
  padding: 0 26rpx;
  border-radius: 36rpx;
  color: #8fa3c0;
  font-size: 22rpx;
  transition: background 0.2s ease, color 0.2s ease;
}
.zt-ic {
  width: 34rpx;
  height: 34rpx;
  margin-right: 8rpx;
  flex-shrink: 0;
}
.zt-lb {
  line-height: 1;
}
.zt-on .zt-pill {
  background: linear-gradient(120deg, #2f6fe8, #0fa8cc);
  color: #ffffff;
  font-weight: 700;
}
</style>
