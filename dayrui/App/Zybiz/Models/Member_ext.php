<?php namespace Phpcmf\Model\Zybiz;

/**
 * 会员扩展档案模型（T2-10 / FR-MEMBER-01/02）
 *
 * 物理表：dr_zy_member_ext
 * 归并规则：phone 唯一索引兜底；同一手机号 → 同一档案，不重复建档
 * 回写规则：支付回调成功事务内累计（重放回调在 notify 幂等层已被拦截，
 *           不会重复累计）；表单提交回写由 T2-07 钩子调用 record_form()
 *
 * 调用方式：\Phpcmf\Service::M('member_ext', 'zybiz')->方法()
 */

class Member_ext extends \Phpcmf\Model {

    protected $tbl = 'zy_member_ext';

    protected function tb() {
        return $this->db->table($this->tbl);
    }

    /**
     * 按手机号归并取档案，不存在则建档（FR-MEMBER-01）
     * member_id 归并优先级：入参 uid > member 表 phone 匹配 > 0（游客待归并）
     * @return array 档案行
     */
    public function find_or_create_by_phone($phone, $uid = 0, $name = '') {

        $phone = dr_safe_replace((string)$phone);
        if ($phone === '') {
            return [];
        }

        $row = $this->tb()->where('phone', $phone)->get()->getRowArray();
        if ($row) {
            // 已有档案：补齐 member_id（入参优先，其次会员表 phone 匹配）/ name
            $upd = [];
            if (!$row['member_id']) {
                $mid = (int)$uid ?: (int)$this->db->table('member')->select('id')->where('phone', $phone)->get()->getRow('id');
                if ($mid) {
                    $upd['member_id'] = $mid;
                }
            }
            if ($name !== '' && $row['name'] !== $name) {
                $upd['name'] = dr_safe_replace($name);
            }
            if ($upd) {
                $upd['updatetime'] = SYS_TIME;
                $this->tb()->where('id', $row['id'])->update($upd);
                $row = array_merge($row, $upd);
            }
            return $row;
        }

        // 新建档：尝试会员表 phone 匹配
        if (!$uid) {
            $uid = (int)$this->db->table('member')->select('id')->where('phone', $phone)->get()->getRow('id');
        }

        try {
            $this->tb()->insert([
                'member_id' => (int)$uid,
                'phone' => $phone,
                'name' => dr_safe_replace((string)$name),
                'order_count' => 0,
                'total_amount' => 0,
                'first_order_time' => 0,
                'last_order_time' => 0,
                'last_form_time' => 0,
                'rfm_layer' => '',
                'labels' => json_encode([], JSON_UNESCAPED_UNICODE),
                'device_id' => '',
                'inputtime' => SYS_TIME,
                'updatetime' => SYS_TIME,
            ]);
            return $this->tb()->where('phone', $phone)->get()->getRowArray();
        } catch (\Throwable $e) {
            // 唯一索引冲突 → 并发建档，回读
            return $this->tb()->where('phone', $phone)->get()->getRowArray() ?: [];
        }
    }

    /**
     * 支付成功累计（FR-MEMBER-02）——仅在回调幂等层之后调用
     * 累计口径：支付成功的订单（含寄样运费）；下单次数/实付金额/最近下单时间
     * @return bool
     */
    public function accumulate_order($phone, $amount, $uid = 0, $name = '', $paytime = 0) {

        $phone = (string)$phone;
        if ($phone === '' || (float)$amount <= 0) {
            return false;
        }
        $paytime = $paytime ?: SYS_TIME;

        $ext = $this->find_or_create_by_phone($phone, $uid, $name);
        if (!$ext) {
            log_message('error', 'Zybiz会员建档失败 phone='.$phone);
            return false;
        }

        $ok = $this->tb()
            ->where('id', $ext['id'])
            ->update([
                'order_count' => (int)$ext['order_count'] + 1,
                'total_amount' => round((float)$ext['total_amount'] + (float)$amount, 2),
                'first_order_time' => $ext['first_order_time'] ?: $paytime,
                'last_order_time' => $paytime,
                'updatetime' => SYS_TIME,
            ]);
        return (bool)$ok;
    }

    /**
     * 表单线索回写（FR-MEMBER-01/02，T2-07 表单钩子调用）
     * 同手机号归并建档 + 更新最近表单时间（线索计数 T3 画像再做）
     */
    public function record_form($phone, $uid = 0, $name = '') {
        $phone = (string)$phone;
        if ($phone === '') {
            return false;
        }
        $ext = $this->find_or_create_by_phone($phone, $uid, $name);
        if (!$ext) {
            return false;
        }
        $this->tb()->where('id', $ext['id'])->update([
            'last_form_time' => SYS_TIME,
            'updatetime' => SYS_TIME,
        ]);
        return true;
    }

    /** 按 member_id 取档案 */
    public function by_member($memberId) {
        return $this->tb()->where('member_id', (int)$memberId)->get()->getRowArray();
    }

    /** 按 phone 取档案 */
    public function by_phone($phone) {
        return $this->tb()->where('phone', dr_safe_replace((string)$phone))->get()->getRowArray();
    }
}
