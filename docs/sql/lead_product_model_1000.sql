-- 2026-12-27 寄样需求产品扩容（V2.0.0 配合：productModel 多选 ≤20 件）
-- 背景：原列 varchar(128) + submit 限长 120 字符，20 件产品全名会被截断：
--       当前在售产品标题均长 16 字、最长 35 字，20 件最坏 20×35+19=719 字符。
-- 变更：列宽放宽到 varchar(1000)，submit 限长同步 120→1000；件数上限仍 20（超出截断）。
-- 幂等：MODIFY COLUMN 可重复执行；仅改列定义，已有数据不变。
ALTER TABLE `dr_zy_lead`
    MODIFY COLUMN `product_model` varchar(1000) NOT NULL DEFAULT '' COMMENT '需求产品/型号(多选逗号拼接,≤20件)';
