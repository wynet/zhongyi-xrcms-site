Component({
  properties: {
    title: {
      type: String,
      value: ''
    },
    // brand=品牌渐变蓝（Tab 页/首页）；light=浅底深字（详情/表单等二级页）
    theme: {
      type: String,
      value: 'brand'
    },
    back: {
      type: Boolean,
      value: false
    },
    // 二级页在返回键旁提供「首页」快捷入口，任意深度一键回首页
    home: {
      type: Boolean,
      value: true
    }
  },
  data: {
    statusBarHeight: 20,
    navHeight: 44
  },
  lifetimes: {
    attached: function () {
      let statusBarHeight = 20;
      try {
        const win = wx.getWindowInfo ? wx.getWindowInfo() : wx.getSystemInfoSync();
        statusBarHeight = win.statusBarHeight || 20;
      } catch (e) {}
      let navHeight = 44;
      try {
        const menu = wx.getMenuButtonBoundingClientRect();
        if (menu && menu.top && menu.height) {
          navHeight = Math.max(32, (menu.top - statusBarHeight) * 2 + menu.height);
        }
      } catch (e) {}
      this.setData({ statusBarHeight: statusBarHeight, navHeight: navHeight });
    }
  },
  methods: {
    goBack: function () {
      const pages = getCurrentPages();
      if (pages.length > 1) {
        wx.navigateBack();
      } else {
        wx.switchTab({ url: '/pages/index/index' });
      }
    },
    goHome: function () {
      wx.switchTab({ url: '/pages/index/index' });
    }
  }
});
