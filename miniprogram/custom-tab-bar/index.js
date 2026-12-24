Component({
  data: {
    selected: 0,
    list: [
      {
        pagePath: '/pages/index/index',
        text: '首页',
        icon: '/assets/icons/tab-home.svg',
        iconOn: '/assets/icons/tab-home-on.svg'
      },
      {
        pagePath: '/pages/product/list',
        text: '产品',
        icon: '/assets/icons/tab-grid.svg',
        iconOn: '/assets/icons/tab-grid-on.svg'
      },
      {
        pagePath: '/pages/faq/list',
        text: 'FAQ',
        icon: '/assets/icons/tab-faq.svg',
        iconOn: '/assets/icons/tab-faq-on.svg'
      },
      {
        pagePath: '/pages/profile/index',
        text: '我的',
        icon: '/assets/icons/tab-user.svg',
        iconOn: '/assets/icons/tab-user-on.svg'
      }
    ]
  },
  methods: {
    switchTab: function (e) {
      const index = Number(e.currentTarget.dataset.index);
      const path = e.currentTarget.dataset.path;
      if (index === this.data.selected) {
        return;
      }
      wx.switchTab({ url: path });
    }
  }
});
