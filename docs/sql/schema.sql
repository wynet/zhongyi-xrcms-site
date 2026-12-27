-- ============================================================
-- 中亿泰昌 Zybiz 业务表结构（迅睿 CMS 4.7.4 大众版 / MySQL 5.7+）
-- 生成日期：2026-12-16
-- 说明：仅用于全新安装（不含 DROP TABLE，不会覆盖已有数据）；
--       DBPrefix 需与站点 dr_ 一致。已有库增量升级请手工执行：
--       ALTER TABLE `dr_zy_order`
--         ADD COLUMN `cancel_token` varchar(32) NOT NULL DEFAULT '' COMMENT '取消凭据(V-04,游客防枚举)' AFTER `client_request_id`,
--         ADD COLUMN `refund_pending` tinyint(1) NOT NULL DEFAULT '0' AFTER `cancel_token`,
--         ADD COLUMN `refund_time` int unsigned NOT NULL DEFAULT 0 COMMENT '退款标记时间(B-03)' AFTER `refund_pending`,
--         ADD COLUMN `refund_note` varchar(255) NOT NULL DEFAULT '' COMMENT '退款备注(B-03)' AFTER `refund_time`,
--         ADD COLUMN `refund_operator` varchar(50) NOT NULL DEFAULT '' COMMENT '退款操作人(B-03)' AFTER `refund_note`,
--         ADD KEY `idx_contact_phone` (`contact_phone`),
--         ADD KEY `idx_status` (`status`),
--         ADD KEY `idx_inputtime` (`inputtime`),
--         ADD KEY `idx_paytime` (`paytime`);
--       ALTER TABLE `dr_zy_lead` ADD KEY `idx_ip_time` (`ip`, `inputtime`);
-- ============================================================
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `dr_zy_order` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `order_sn` varchar(32) NOT NULL DEFAULT '' COMMENT '业务单号 ZY+日期+随机',
  `site_id` smallint(5) unsigned NOT NULL DEFAULT '1',
  `uid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '下单会员，0=游客待归并(T2-10)',
  `type` varchar(20) NOT NULL DEFAULT 'product' COMMENT 'sample_freight寄样运费/product标准品直购',
  `product_id` int(10) unsigned NOT NULL DEFAULT '0',
  `sku_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '0=单规格走product.price',
  `num` int(10) unsigned NOT NULL DEFAULT '1',
  `amount` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '应付金额，服务端取价',
  `title` varchar(255) NOT NULL DEFAULT '' COMMENT '支付展示标题',
  `contact_name` varchar(64) NOT NULL DEFAULT '',
  `contact_phone` varchar(32) NOT NULL DEFAULT '',
  `ship_address` varchar(255) NOT NULL DEFAULT '' COMMENT '收货地址(选填,下单时填)',
  `status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '0待支付/1已支付/2已发货/3已完成/4已退款/5已取消',
  `pay_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '官方member_paylog.id',
  `transaction_id` varchar(64) NOT NULL DEFAULT '' COMMENT '微信交易号，回调落',
  `ship_company` varchar(64) NOT NULL DEFAULT '' COMMENT '快递公司',
  `ship_no` varchar(64) NOT NULL DEFAULT '' COMMENT '快递单号',
  `client_request_id` varchar(64) DEFAULT NULL COMMENT '客户端幂等键(API-06),空=NULL',
  `cancel_token` varchar(32) NOT NULL DEFAULT '' COMMENT '取消凭据(V-04,游客防枚举)',
  `refund_pending` tinyint(1) NOT NULL DEFAULT '0',
  `refund_time` int unsigned NOT NULL DEFAULT 0 COMMENT '退款标记时间(B-03)',
  `refund_note` varchar(255) NOT NULL DEFAULT '' COMMENT '退款备注(B-03)',
  `refund_operator` varchar(50) NOT NULL DEFAULT '' COMMENT '退款操作人(B-03)',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0',
  `paytime` int(10) unsigned NOT NULL DEFAULT '0',
  `updatetime` int(10) unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_order_sn` (`order_sn`),
  UNIQUE KEY `uk_client_req` (`client_request_id`),
  KEY `idx_uid_status` (`uid`,`status`),
  KEY `idx_pay_id` (`pay_id`),
  KEY `idx_contact_phone` (`contact_phone`),
  KEY `idx_status` (`status`),
  KEY `idx_inputtime` (`inputtime`),
  KEY `idx_paytime` (`paytime`)
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COMMENT='中亿订单表(T2-08)';
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `dr_zy_product_sku` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `product_id` int(10) unsigned NOT NULL COMMENT '关联 dr_1_product.id',
  `spec` varchar(64) NOT NULL COMMENT '包装规格，如 25kg/1桶',
  `price` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '该规格售价',
  `sort` int(11) NOT NULL DEFAULT '0' COMMENT '展示顺序',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_product_spec` (`product_id`,`spec`),
  KEY `idx_product` (`product_id`)
) ENGINE=InnoDB AUTO_INCREMENT=30 DEFAULT CHARSET=utf8mb4 COMMENT='产品规格子表';
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `dr_zy_lead` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(10) NOT NULL DEFAULT 'quote' COMMENT 'sample寄样/quote报价',
  `name` varchar(64) NOT NULL DEFAULT '' COMMENT '联系人',
  `phone` varchar(32) NOT NULL DEFAULT '' COMMENT '手机号(归并键)',
  `ship_address` varchar(255) NOT NULL DEFAULT '' COMMENT '收货地址(寄样寄送地址,选填)',
  `product_model` varchar(1000) NOT NULL DEFAULT '' COMMENT '需求产品/型号(多选逗号拼接,≤20件)',
  `source_page` varchar(255) NOT NULL DEFAULT '' COMMENT '来源页URL(归因)',
  `note` varchar(500) NOT NULL DEFAULT '' COMMENT '需求备注',
  `follow_status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '0待跟进/1已联系/2已寄样/3已成交/4无效',
  `follow_note` varchar(500) NOT NULL DEFAULT '' COMMENT '跟进备注',
  `uid` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '提交会员',
  `ip` varchar(32) NOT NULL DEFAULT '',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0',
  `updatetime` int(10) unsigned NOT NULL DEFAULT '0',
  `fee_amount` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '邮费金额(0=无需支付)',
  `pay_status` tinyint(4) NOT NULL DEFAULT '0' COMMENT '0无需支付/1待付邮费/2已付邮费',
  `pay_id` int(11) NOT NULL DEFAULT '0' COMMENT '官方流水id',
  `transaction_id` varchar(100) NOT NULL DEFAULT '' COMMENT '微信支付流水号',
  `paid_time` int(11) NOT NULL DEFAULT '0' COMMENT '邮费支付时间',
  PRIMARY KEY (`id`),
  KEY `idx_status` (`follow_status`),
  KEY `idx_phone` (`phone`),
  KEY `idx_type` (`type`),
  KEY `idx_pay_status` (`pay_status`),
  KEY `idx_ip_time` (`ip`,`inputtime`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COMMENT='线索表(T2-07,FR-FORM-01/02/04)';
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `dr_zy_member_ext` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `member_id` int(10) unsigned NOT NULL DEFAULT '0',
  `phone` varchar(32) NOT NULL DEFAULT '',
  `name` varchar(64) NOT NULL DEFAULT '',
  `order_count` int(10) unsigned NOT NULL DEFAULT '0',
  `total_amount` decimal(12,2) NOT NULL DEFAULT '0.00',
  `form_count` int(11) NOT NULL DEFAULT '0' COMMENT '咨询提交次数',
  `first_order_time` int(10) unsigned NOT NULL DEFAULT '0',
  `last_order_time` int(10) unsigned NOT NULL DEFAULT '0',
  `last_form_time` int(10) unsigned NOT NULL DEFAULT '0',
  `rfm_layer` varchar(32) NOT NULL DEFAULT '',
  `labels` text,
  `device_id` varchar(64) NOT NULL DEFAULT '',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0',
  `updatetime` int(10) unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_phone` (`phone`),
  KEY `idx_member` (`member_id`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `dr_my_pay_notify_log` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `pay_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '官方member_paylog.id',
  `out_trade_no` varchar(64) NOT NULL DEFAULT '' COMMENT '商户单号(paylog sn/order_sn)',
  `transaction_id` varchar(64) NOT NULL DEFAULT '' COMMENT '微信交易号',
  `order_sn` varchar(32) NOT NULL DEFAULT '' COMMENT '我方订单号',
  `amount` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '回调金额(用于对账校验)',
  `raw` text COMMENT '回调原始报文',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_out_trans` (`out_trade_no`,`transaction_id`),
  KEY `idx_order_sn` (`order_sn`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COMMENT='支付回调幂等日志(T2-08,API§6.1)';
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `dr_zy_notify_log` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `lead_id` int(10) unsigned NOT NULL DEFAULT '0',
  `channel` varchar(20) NOT NULL DEFAULT 'email',
  `target` varchar(128) NOT NULL DEFAULT '' COMMENT '通知目标(业务员邮箱)',
  `status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '0失败待重试/1成功',
  `error` varchar(500) NOT NULL DEFAULT '',
  `retry_count` int(10) unsigned NOT NULL DEFAULT '0',
  `inputtime` int(10) unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `idx_lead` (`lead_id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COMMENT='通知重试日志(T2-07,FR-FORM-03)';
/*!40101 SET character_set_client = @saved_cs_client */;
