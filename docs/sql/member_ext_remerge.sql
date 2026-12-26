-- 存量客户档案重算（配合「登录态归并到登录手机号」改造，2026-12-26）
--
-- 背景：改造前订单/咨询按提交时填写的联系人手机号归并建档，登录用户填了
-- 不同手机号会产生两个档案。改造后有登录态统一并入登录手机号档案；
-- 本脚本把存量档案的计数按新口径重算（按档案手机号 OR member_id 收敛）。
--
-- 注意：登录用户曾用其他手机号提交的订单/咨询，会同时存在于
-- 「联系人手机号旧档案」与「登录手机号档案」两个画像中，
-- 建议先在后台用「删除」入口清掉旧的联系人手机号档案（业务数据不受影响），
-- 再执行本脚本，避免同单跨档案重复展示。
--
-- 幂等：可重复执行；结果仅与 zy_lead / zy_order 现状有关。

-- 1) 咨询计数按新口径重算（phone 匹配 或 uid 匹配登录会员）
UPDATE dr_zy_member_ext e
SET form_count = (
        SELECT COUNT(*) FROM dr_zy_lead l
        WHERE l.phone = e.phone OR (e.member_id > 0 AND l.uid = e.member_id)
    ),
    last_form_time = IFNULL((
        SELECT MAX(l.inputtime) FROM dr_zy_lead l
        WHERE l.phone = e.phone OR (e.member_id > 0 AND l.uid = e.member_id)
    ), 0);

-- 2) 订单计数/金额按新口径重算（已支付口径 status IN (1,2,3)，与详情页一致）
UPDATE dr_zy_member_ext e
SET order_count = IFNULL((
        SELECT COUNT(*) FROM dr_zy_order o
        WHERE o.status IN (1,2,3)
          AND (o.contact_phone = e.phone OR (e.member_id > 0 AND o.uid = e.member_id))
    ), 0),
    total_amount = IFNULL((
        SELECT SUM(o.amount) FROM dr_zy_order o
        WHERE o.status IN (1,2,3)
          AND (o.contact_phone = e.phone OR (e.member_id > 0 AND o.uid = e.member_id))
    ), 0),
    first_order_time = IFNULL((
        SELECT MIN(o.paytime) FROM dr_zy_order o
        WHERE o.status IN (1,2,3)
          AND (o.contact_phone = e.phone OR (e.member_id > 0 AND o.uid = e.member_id))
    ), 0),
    last_order_time = IFNULL((
        SELECT MAX(o.paytime) FROM dr_zy_order o
        WHERE o.status IN (1,2,3)
          AND (o.contact_phone = e.phone OR (e.member_id > 0 AND o.uid = e.member_id))
    ), 0);
