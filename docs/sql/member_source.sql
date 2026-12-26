-- 2026-12-26 会员档案渠道来源标识（mp=小程序 / h5=移动官网 / pc=PC官网 / ''=未知[游客单回调等]）
-- 判定规则：首次建档时按请求 UA 自动探测（miniProgram→mp，Mobile/Android/iPhone→h5，其余→pc，CLI/回调→''）；
-- 已有档案 source 为空时补记首次已知来源，非空不覆盖（保留首次来源）。
ALTER TABLE `dr_zy_member_ext`
    ADD COLUMN `source` varchar(20) NOT NULL DEFAULT '' AFTER `device_id`,
    ADD KEY `idx_source` (`source`);
