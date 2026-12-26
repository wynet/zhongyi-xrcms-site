/**
 * 中亿泰昌 · uni-app 多端版运行配置（与 miniprogram/config/index.js 保持一致）
 * 上线前只需改这里：
 *   apiBase  → 正式 HTTPS 域名（需在各小程序后台配置 request/downloadFile 合法域名）
 *   appToken → 后台「业务 → 接口 → API 参数配置」里维护的 app_token
 */
export default {
  version: '2.0.0',

  apiBase: 'https://zyitc.81100.cn',
  // ThinkCMF 会把手机 UA 的 /index.php 301 到 /mobile/index.php，POST 跟随 301 会被降级成 GET；
  // 手机端直接走 /mobile/index.php，PC 端微信（windows/mac/linux）走 /index.php，由 request.js 选择
  apiPath: '/mobile/index.php?s=zybiz&c=api&m=dispatch&action=',
  apiPathPc: '/index.php?s=zybiz&c=api&m=dispatch&action=',
  appToken: 'zy-mp-dev-2026',
  // P1 登录（API-08）上线前的本地联调占位 token
  devUserToken: 'devusertoken0000000000000000000000000000000000000000000000test',

  // V2 本地兜底（appConfig 仍为“远端优先、失败才回退”）
  site: {
    brand: '中亿泰昌',
    company: '深圳市中亿泰昌科技有限公司',
    tel: '0755-84067419',
    time: '9:00–19:00',
    addr: '深圳市龙岗区同心社区新布村阳新路6号',
    addrShort: '广东省深圳市',
    email: '',
    fax: '',
    icp: '',
    // 品牌标识：远端 site/config 的 logo 为准（与 H5/PC 的 SITE_LOGO 同源）；
    // 此处兜底可填站内相对路径，会自动补全为 API 域名的绝对地址
    logo: ''
  },

  lines: [
    { id: 217, name: '电镀前处理', sub: '除蜡 / 除油', img: '/static/img/p03.jpg', alt: 'TC-101 合金除蜡水' },
    { id: 218, name: '电镀添加剂', sub: '代铬 · 枪色', img: '/static/img/p05.jpg', alt: 'TC-1601 滚镀代铬添加剂' },
    { id: 219, name: '后处理与表面防护', sub: '银保护 · 发黑', img: '/static/img/p11.jpg', alt: 'TC-1702 水溶性银保护剂' }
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

  // 寄样邮费预估单价（元/件）：当前仅用于提交前预估提示，提交后以后端 zy_sample_fee × 件数为准
  // 后端若提供独立配置/预估接口，只需在这里替换为接口值
  sampleFee: 10,

  // 常见问题筛选本地映射（接口位预留：后端补齐工艺标签后可改为服务端筛选）
  issueFilters: [
    { label: '除蜡不净', kw: '除蜡' },
    { label: '枪色不均', kw: '枪色' },
    { label: '镀层发黑', kw: '发黑' },
    { label: '银层变色', kw: '银保护' }
  ],

  pageSize: 10
};
