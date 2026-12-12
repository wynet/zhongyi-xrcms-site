# 外部依赖登记

> 原则：官方插件/框架文件不入 git（随时可整包重装）；一旦本地改动，改动文件加入 .gitignore 白名单入库并注明来源版本。

## pay「支付系统」插件 V2.6

| 项 | 值 |
|---|---|
| 来源 | 迅睿官方应用市场 https://www.xunruicms.com/shop/777.html （免费，开源社区版） |
| 版本 | V2.6（包名：安装包-支付(for迅睿开源版)-v2.6-2026-08-19.zip，官方更新 2026-08-19） |
| 安装方式 | 整包解压到站点根（落 `dayrui/App/Pay/` + `config/pay/`），后台「系统更新→系统配置缓存」执行完成 |
| 安装日期 | 2026-12-12 |
| git 策略 | **不入库**（.gitignore 显式排除）；零改动口径，若日后改插件文件需在此登记 diff |
| 本地改动 | 无 |

## 依赖关系

- 框架支付壳（`Fcms/Control/Api/Pay.php`、`App/Member/Controllers/Pay.php`）require 本插件，未安装时报「没有安装「支付系统」插件」。
- T2-08 支付链路（`dayrui/App/Zybiz/`）通过官方桥接协议依赖本插件：业务模型 mark `my-zybiz_pay_order-{id}`，收银台 `PAY_URL.'index.php?s=pay&id={pay_id}'`，成功回调走 `Pay::paysuccess()` → 业务模型 `success()`。
- 微信支付还需客户侧提供（D6）：MCHID、API V2 密钥、公众号 AppId/AppSecret（已认证服务号且与商户号绑定）、退款证书 apiclient_cert/key.pem → `api/pay/weixin/cert/`。
- 「微信」插件（shop/226）：小程序支付场景官方注明不需要；公众号 JSAPI 网页授权场景联调时再验证是否必装。

## 升级注意

- 重装/升级 pay 插件整包解压覆盖后，需到后台「系统更新」执行「系统配置缓存」+「初始化后台菜单」。
- 升级前 diff 备份当前 `dayrui/App/Pay/`（若登记过本地改动）。
