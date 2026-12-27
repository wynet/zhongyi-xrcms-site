-- ============================================================
-- 产品「首页推荐」字段（2026-12-27）
-- 字段：is_home_rec  Radio  是=1 / 否=0（默认 0），后台产品编辑页可勾选
-- 接口：product/list?is_home_rec=1 只返回推荐产品；=0 只返回非推荐；不传不过滤
--
-- 两种上线方式任选其一：
--   方式 A（推荐，后台操作免 SQL）：
--     后台 → 内容 → 产品 → 模块内容字段 → 添加字段
--     显示名称：首页推荐；字段标识：is_home_rec；字段类型：单选按钮(Radio)
--     主表：是；选项：是|1 换行 否|0；默认值：0；保存后缓存自动更新
--   方式 B（执行本 SQL）：
--     执行本文件后，到后台点一次「更新缓存」（系统 → 更新缓存），刷新字段/表结构缓存
--
-- 幂等：列/字段已存在会自动跳过，可重复执行
-- ============================================================

SET @mid := (SELECT `id` FROM `dr_module` WHERE `dirname` = 'product' LIMIT 1);

-- 1) 主表加列（varchar(255) 与同模块 payable 字段一致）
SET @col := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'dr_1_product' AND COLUMN_NAME = 'is_home_rec'
);
SET @sql := IF(@col = 0,
  "ALTER TABLE `dr_1_product` ADD COLUMN `is_home_rec` varchar(255) DEFAULT '0' COMMENT '首页推荐(1是0否)'",
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2) 存量产品补默认值（否）
UPDATE `dr_1_product` SET `is_home_rec` = '0' WHERE `is_home_rec` IS NULL OR `is_home_rec` = '';

-- 3) 注册字段到模块字段表（后台产品编辑页自动出现「首页推荐」单选框）
INSERT INTO `dr_field`
  (`name`, `fieldname`, `fieldtype`, `relatedid`, `relatedname`, `isedit`, `ismain`, `issystem`, `ismember`, `issearch`, `disabled`, `setting`, `displayorder`)
SELECT
  '首页推荐', 'is_home_rec', 'Radio', @mid, 'module', 0, 1, 0, 1, 0, 0,
  '{"option":{"options":"是|1\\n否|0","value":"0","fieldtype":"VARCHAR","fieldlength":"255","show_type":"0"},"is_right":"0","validate":{"xss":"1","required":"0","isedit":"0"}}',
  0
FROM DUAL
WHERE NOT EXISTS (
  SELECT 1 FROM `dr_field`
  WHERE `relatedname` = 'module' AND `relatedid` = @mid AND `fieldname` = 'is_home_rec'
);

-- 执行后请到后台点一次「更新缓存」，或删除 cache/data/table-field.cache、cache/data/table-1.cache、cache/data/module-1-product.cache 让其重建
