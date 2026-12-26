-- 会员收货地址簿（API-17~20，2026-12-26）
-- 对应需求《会员收货地址簿接口》：我的 → 收货地址管理
-- 执行：mysql -u<user> -p xrcms474 < docs/sql/member_address.sql

CREATE TABLE IF NOT EXISTS `dr_zy_member_address` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uid` int unsigned NOT NULL DEFAULT 0 COMMENT '对应 dr_member.id（= member_ext.member_id）',
  `name` varchar(20) NOT NULL DEFAULT '' COMMENT '收货人姓名',
  `phone` varchar(11) NOT NULL DEFAULT '' COMMENT '收货人手机号',
  `province` varchar(30) NOT NULL DEFAULT '' COMMENT '省',
  `city` varchar(30) NOT NULL DEFAULT '' COMMENT '市',
  `district` varchar(30) NOT NULL DEFAULT '' COMMENT '区',
  `detail` varchar(150) NOT NULL DEFAULT '' COMMENT '详细地址',
  `is_default` tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否默认地址',
  `inputtime` int unsigned NOT NULL DEFAULT 0,
  `updatetime` int unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_uid_default` (`uid`,`is_default`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='会员收货地址簿';
