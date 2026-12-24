-- 小程序 API 数据库变更（P0，2026-12-24）
-- 对应《小程序接口与架构文档-2026-12-24.md》§6
-- 执行：mysql -u<user> -p xrcms474 < docs/sql/mp_api_tables.sql

-- 小程序用户与 openid↔会员映射（API-08 登录 / API-09 手机号）
CREATE TABLE IF NOT EXISTS `dr_zy_mp_user` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `site_id` smallint unsigned NOT NULL DEFAULT 1,
  `openid` varchar(64) NOT NULL DEFAULT '',
  `member_id` int unsigned NOT NULL DEFAULT 0 COMMENT '关联 dr_zy_member_ext.id',
  `user_token` varchar(64) NOT NULL DEFAULT '',
  `token_expire` int unsigned NOT NULL DEFAULT 0,
  `inputtime` int unsigned NOT NULL DEFAULT 0,
  `updatetime` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_site_openid` (`site_id`,`openid`),
  UNIQUE KEY `uk_token` (`user_token`),
  KEY `idx_member` (`member_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='小程序用户映射';

-- 行为埋点流水（API-14，P1）
CREATE TABLE IF NOT EXISTS `dr_zy_member_track` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `site_id` smallint unsigned NOT NULL DEFAULT 1,
  `member_id` int unsigned NOT NULL DEFAULT 0,
  `device_id` varchar(64) NOT NULL DEFAULT '',
  `event_id` varchar(64) NOT NULL DEFAULT '' COMMENT '客户端幂等键',
  `event_name` varchar(64) NOT NULL DEFAULT '',
  `event_target` varchar(128) NOT NULL DEFAULT '',
  `inputtime` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_event_id` (`event_id`),
  KEY `idx_member_time` (`member_id`,`inputtime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='会员行为埋点';

-- 表单幂等键（API-05）：dr_zy_lead 原无此列，先加列再加唯一索引
-- 列允许 NULL：存量线索行 client_request_id=NULL（MySQL 唯一索引不约束 NULL），
-- 仅小程序/官网带幂等键的新请求写入实际值
ALTER TABLE `dr_zy_lead`
  ADD COLUMN `client_request_id` varchar(64) NULL DEFAULT NULL COMMENT '客户端幂等键',
  ADD UNIQUE KEY `uk_client_req` (`client_request_id`);
