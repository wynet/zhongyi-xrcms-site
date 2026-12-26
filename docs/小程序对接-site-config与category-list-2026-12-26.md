# 小程序对接：site/config 与 category/list 接口

> 日期：2026-12-26 · 状态：已上线本地并推送远端 master（服务器拉取后即生效）
> 目的：小程序 `config.js` 里写死的 **公司信息 / 产品栏目（lines）/ catid→名称映射（catNames）/ 首页数据条（stats）** 全部改为启动时从后端拉取，后台修改即时生效，前端不用再发版。

---

## 0. 通用约定（与现有接口一致）

| 项 | 约定 |
|---|---|
| 入口 | `GET /index.php?s=zybiz&c=api&m=dispatch&action=<action>`（手机 UA 命中 `/mobile/index.php`，参数相同） |
| 鉴权 | 请求头 `X-API-Token: <mp端密钥>`（与 product/list 等同一把） |
| 响应体 | `{ "code": 0, "msg": "ok", "data": {...}, "traceId": "..." }`，`code=0` 成功 |
| 失败处理 | 非 0 一律按现有 request.js 的统一错误逻辑走，勿吞错误 |

---

## 1. `GET site/config` —— 站点信息 + 首页数据条

替换 config.js 中的 `site` 与 `stats` 两块写死数据。

### 请求

```
GET /index.php?s=zybiz&c=api&m=dispatch&action=site/config
X-API-Token: <mp端密钥>
```

### 真实返回示例（本地实测）

```json
{
  "code": 0,
  "msg": "ok",
  "data": {
    "site": {
      "brand": "中亿泰昌",
      "company": "深圳市中亿泰昌科技有限公司",
      "tel": "0755-84067419",
      "time": "9:00–19:00",
      "addr": "深圳市龙岗区同心社区新布村阳新路6号",
      "addrShort": "广东省深圳市",
      "email": "nskdons@163.com",
      "fax": "",
      "icp": "粤ICP备2222222号"
    },
    "stats": [
      { "num": "2013", "label": "Brady 博士主持创立" },
      { "num": "300+", "label": "涂镀添加剂型号" },
      { "num": "5+", "label": "高校院所研发合作" },
      { "num": "6+", "label": "第三方检测机构" }
    ]
  },
  "traceId": "20261226-..."
}
```

### 字段说明

| 字段 | 来源（后台可改） | 说明 |
|---|---|---|
| `site.brand` | 网站信息 → 网站名称（SITE_NAME） | 品牌名 |
| `site.company` | 网站信息 → 公司全称 | |
| `site.tel` | 网站信息 → 服务热线 | 建议仍保留本地兜底号 |
| `site.time` | 网站信息 → 上班时间 | |
| `site.addr` / `site.addrShort` | 网站信息 → 详细/简短地址 | |
| `site.email` / `site.fax` | 网站信息 → 邮箱/传真 | 可能为空串 |
| `site.icp` | 网站信息 → 备案号（SITE_ICP） | |
| `stats[]` | 网站信息 → 「首页数据条(JSON)」字段 | JSON 数组 `[{"num":"2013","label":"..."}]`，后台改完保存即生效 |

- 任何单字段后台未填 → 返回空字符串 `""`（不是 null/缺字段，可直接渲染）。
- `stats` 后台未配置 → 返回 `[]`，前端显示兜底或隐藏数据条。

---

## 2. `GET category/list` —— 产品栏目（lines / catNames）

替换 config.js 中的 `lines`（三大类）与 `catNames`（catid→名称映射）。

### 请求

```
GET /index.php?s=zybiz&c=api&m=dispatch&action=category/list
X-API-Token: <mp端密钥>
```

参数：`mid` 可选，仅允许 `product`（默认），无需传。

### 真实返回示例（本地实测）

```json
{
  "code": 0,
  "msg": "ok",
  "data": {
    "list": [
      { "id": 217, "pid": 213, "name": "电镀前处理", "thumb": "", "sort": 0 },
      { "id": 218, "pid": 213, "name": "电镀添加剂", "thumb": "", "sort": 0 },
      { "id": 219, "pid": 213, "name": "后处理与表面防护", "thumb": "", "sort": 0 },
      { "id": 213, "pid": 0, "name": "产品中心", "thumb": "", "sort": 1 }
    ]
  },
  "traceId": "20261226-..."
}
```

### 字段说明与取数建议

| 字段 | 说明 |
|---|---|
| `id` | 栏目 id，即 product/list 的 `catid` |
| `pid` | 父栏目 id，`0` 为顶级 |
| `name` | 栏目名（后台改名即变） |
| `thumb` | 栏目配图**绝对 URL**；未上传时 `""` → 前端回退本地图 |
| `sort` | displayorder 原值，列表已按 `sort asc, id asc` 排好 |

前端取数方式（扁平数组，自行分组）：
- **lines**：取 `pid=213`（或取顶级栏目下挂的子栏目）按 `sort` 排序；副标题 `sub` 当前接口没有（栏目表无此字段），继续用本地文案兜底；
- **catNames**：全量 `list` 做 `id → name` 映射；
- 后台新增/改名/排序栏目后接口自动反映，无需发版。

---

## 3. 错误码（实测）

| 场景 | 响应 |
|---|---|
| 不带 / 错误 X-API-Token | `{"code":40001,"msg":"X-API-Token 无效"}` |
| 对这两个接口发 POST | `{"code":50001,"msg":"请求方式不正确，该接口要求 GET"}` |
| 未知 action | `{"code":40400,"msg":"未知的接口 action"}` |

---

## 4. 对接注意

1. **拉取时机**：建议启动（app onLaunch）拉一次缓存到内存；两个接口都轻量，也可每次进首页刷新。
2. **兜底策略**：接口失败或字段为空时，回退 config.js 现有写死值即可（后端已保证字段齐、类型稳，`""`/`[]` 不是异常）。
3. **热线电话**：`site.tel` 与本地兜底号码若不一致，以接口为准展示。
4. 本次不含首页轮播文案、热门搜索标签（不在范围内）。
5. 手机 UA 走 `/mobile/index.php` 时参数与请求头完全相同，无需特殊处理。
