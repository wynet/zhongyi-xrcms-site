/**
 * 中亿泰昌 · 微信小程序运行配置
 * 上线前只需改这里：
 *   apiBase  → 正式 HTTPS 域名（需在小程序后台配 request/downloadFile 合法域名）
 *   appToken → 后台「业务 → 接口 → API 参数配置」里维护的 app_token
 */
module.exports = {
  version: '0.1.0',

  // 接口统一入口（与《小程序接口文档-P0-2026-12-24》一致）
  apiBase: 'http://xrcms.cn',
  // ThinkCMF 会把手机 UA 的 /index.php 301 到 /mobile/index.php，POST 跟随 301 会被降级成 GET；
  // 手机端直接走 /mobile/index.php，PC 端微信（windows/mac/linux）走 /index.php，由 utils/request.js 选择
  apiPath: '/mobile/index.php?s=zybiz&c=api&m=dispatch&action=',
  apiPathPc: '/index.php?s=zybiz&c=api&m=dispatch&action=',
  appToken: 'zy-mp-dev-2026',
  // P1 登录（API-08）上线前的本地联调占位 token；上线后由 wx.login 换取真实 user_token
  devUserToken: 'devusertoken0000000000000000000000000000000000000000000000test',

  site: {
    brand: '中亿泰昌',
    company: '深圳市中亿泰昌科技有限公司',
    tel: '0755-84067419',
    time: '9:00–19:00',
    addr: '深圳市龙岗区同心社区新布村阳新路6号',
    addrShort: '广东省深圳市'
  },

  // 产品三大类（栏目 id 与站点一致；API-01 的 catid 传 217/218/219）
  lines: [
    { id: 217, name: '电镀前处理', sub: '除蜡 / 除油', img: '/assets/img/p03.jpg', alt: 'TC-101 合金除蜡水' },
    { id: 218, name: '电镀添加剂', sub: '代铬 · 枪色', img: '/assets/img/p05.jpg', alt: 'TC-1601 滚镀代铬添加剂' },
    { id: 219, name: '后处理与表面防护', sub: '银保护 · 发黑', img: '/assets/img/p11.jpg', alt: 'TC-1702 水溶性银保护剂' }
  ],

  catNames: {
    217: '电镀前处理',
    218: '电镀添加剂',
    219: '后处理与表面防护',
    213: '产品中心'
  },

  stats: [
    { num: '2013', label: 'Brady 博士主持创立' },
    { num: '300+', label: '涂镀添加剂型号' },
    { num: '5+', label: '高校院所研发合作' },
    { num: '6+', label: '第三方检测机构' }
  ],

  pageSize: 10
};
