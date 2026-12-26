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
     * member_id 归并优先级：手机号验证过的 uid > member 表 phone 匹配 > 0（游客待归并）
     * @return array 档案行
     */
    public function find_or_create_by_phone($phone, $uid = 0, $name = '', $source = null) {

        $phone = dr_safe_replace((string)$phone);
        if ($phone === '') {
            return [];
        }
        if ($source === null) {
            $source = $this->detect_source();
        }

        $row = $this->tb()->where('phone', $phone)->get()->getRowArray();
        if ($row) {
            // 已有档案：补齐 member_id（仅补空，已绑定的不改动）
            // V-08：不再覆盖已有姓名，仅补空姓名（防止后来者改写客户档案称呼）
            $upd = [];
            if (!$row['member_id']) {
                $mid = $this->_resolve_member_id($phone, $uid);
                if ($mid) {
                    $upd['member_id'] = $mid;
                }
            }
            if ($name !== '' && (string)$row['name'] === '') {
                $upd['name'] = dr_safe_replace($name);
            }
            // 来源标识：已有档案 source 为空时补记首次已知来源，非空不覆盖
            if ($source === null) {
                $source = $this->detect_source();
            }
            if ($source !== '' && (string)$row['source'] === '') {
                $upd['source'] = $source;
            }
            if ($upd) {
                $upd['updatetime'] = SYS_TIME;
                $this->tb()->where('id', $row['id'])->update($upd);
                $row = array_merge($row, $upd);
            }
            return $row;
        }

        // 新建档：解析会员绑定（V-08：不再直接信任入参 uid，须经手机号验证）
        $mid = $this->_resolve_member_id($phone, $uid);

        try {
            $this->tb()->insert([
                'member_id' => $mid,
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
                'source' => $source,
                'inputtime' => SYS_TIME,
                'updatetime' => SYS_TIME,
            ]);
            return $this->tb()->where('phone', $phone)->get()->getRowArray();
        } catch (\Throwable $e) {
            // 唯一索引冲突 → 并发建档，回读
            return $this->tb()->where('phone', $phone)->get()->getRowArray() ?: [];
        }
    }

    /** 渠道来源自动探测：mp=小程序 / h5=移动官网 / pc=PC官网 / ''=非HTTP上下文（支付回调等，不打标） */
    public function detect_source() {
        $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        if ($ua === '') {
            return '';
        }
        // 微信小程序 wx.request 的 UA 固定含 miniProgram（不区分大小写）
        if (stripos($ua, 'miniProgram') !== false) {
            return 'mp';
        }
        if (preg_match('/Mobile|Android|iPhone|iPad/i', $ua)) {
            return 'h5';
        }
        return 'pc';
    }

    /** V-08 复核：member_id 绑定须经手机号验证——uid 仅在其会员表 phone 与档案 phone 一致时采用；否则按手机号匹配会员 */
    protected function _resolve_member_id($phone, $uid = 0) {
        if ((int)$uid > 0) {
            $mphone = (string)$this->db->table('member')->select('phone')->where('id', (int)$uid)->get()->getRow('phone');
            if ($mphone === $phone) {
                return (int)$uid;
            }
        }
        return (int)$this->db->table('member')->select('id')->where('phone', $phone)->get()->getRow('id');
    }

    /**
     * 档案归并键解析：有登录态（uid>0 且会员有手机号）时并入登录手机号档案，
     * 订单收货/表单联系手机号仅作联系信息，不再另建档案；
     * 未登录（PC/H5 游客）回退按提交手机号建档，原口径不变
     */
    protected function resolve_profile_phone($phone, $uid = 0) {
        if ((int)$uid > 0) {
            $mphone = (string)$this->db->table('member')->select('phone')->where('id', (int)$uid)->get()->getRow('phone');
            if ($mphone !== '') {
                return $mphone;
            }
        }
        return dr_safe_replace((string)$phone);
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

        // 登录态归并到登录手机号档案；游客按收货手机号建档（口径见 resolve_profile_phone）
        $ext = $this->find_or_create_by_phone($this->resolve_profile_phone($phone, $uid), $uid, $name);
        if (!$ext) {
            log_message('error', 'Zybiz会员建档失败 phone='.$phone);
            return false;
        }

        // V-10：原子 SQL 累计（read-then-update 在并发回调下会互相覆盖丢失计数）
        $paytime = (int)$paytime;
        $amount = number_format(round((float)$amount, 2), 2, '.', '');
        $ok = $this->tb()
            ->where('id', $ext['id'])
            ->set('order_count', 'order_count+1', false)
            ->set('total_amount', 'total_amount+'.$amount, false)
            ->set('first_order_time', 'IF(first_order_time=0,'.$paytime.',first_order_time)', false)
            ->set('last_order_time', $paytime)
            ->set('updatetime', SYS_TIME)
            ->update();
        if ($ok) {
            $this->refresh_layer($phone);
        }
        return (bool)$ok;
    }

    /**
     * N-2：退款回冲画像（原子扣减，不为负）
     * 口径与客户详情一致：退款单不计入成交（detail() 排除已退款单）
     * 仅对支付成功时已累计过的单回冲（CANCELED+回调单未累计过，refund() 已区分）
     */
    public function revoke_order($phone, $amount, $uid = 0) {
        // 归并键与 accumulate_order 同口径（登录态回冲登录档案），否则扣减会落错档
        $phone = dr_safe_replace($this->resolve_profile_phone($phone, $uid));
        $amount = number_format(round((float)$amount, 2), 2, '.', '');
        if ($phone === '' || (float)$amount <= 0) {
            return false;
        }
        $this->tb()
            ->where('phone', $phone)
            ->set('order_count', 'GREATEST(order_count-1, 0)', false)
            ->set('total_amount', 'GREATEST(total_amount-'.$amount.', 0)', false)
            ->set('updatetime', SYS_TIME)
            ->update();
        $this->refresh_layer($phone);
        return true;
    }

    /**
     * 表单线索回写（FR-MEMBER-01/02，T2-07 表单钩子调用）
     * 同手机号归并建档 + 累计咨询次数 + 更新最近表单时间 + 刷新分层（T3）
     */
    public function record_form($phone, $uid = 0, $name = '') {
        $phone = (string)$phone;
        if ($phone === '') {
            return false;
        }
        $ext = $this->find_or_create_by_phone($this->resolve_profile_phone($phone, $uid), $uid, $name);
        if (!$ext) {
            return false;
        }
        // V-10：原子 SQL 累计（并发提交下不丢计数）
        $this->tb()->where('id', $ext['id'])
            ->set('form_count', 'form_count+1', false)
            ->set('last_form_time', SYS_TIME)
            ->set('updatetime', SYS_TIME)
            ->update();
        $this->refresh_layer($phone);
        return true;
    }

    /**
     * RFM 简化分层（T3 画像）—— 规则动态计算并落库 rfm_layer
     *   活跃成交：有成交且 90 天内有下单
     *   沉睡客户：有成交但 90 天内无下单
     *   潜在客户：无成交但有咨询
     *   新档案  ：无成交无咨询
     * 标签（labels）不做静态落库，展示层按需计算，避免标签过期
     */
    public function refresh_layer($phone) {
        $ext = $this->by_phone($phone);
        if (!$ext) {
            return '';
        }
        $layer = $this->calc_layer($ext);
        if ($layer !== $ext['rfm_layer']) {
            $this->tb()->where('id', $ext['id'])->update([
                'rfm_layer' => $layer,
                'updatetime' => SYS_TIME,
            ]);
        }
        return $layer;
    }

    /** 分层规则（可单独用于展示层动态计算） */
    public function calc_layer($ext) {
        $orderCount = (int)($ext['order_count'] ?? 0);
        $formCount = (int)($ext['form_count'] ?? 0);
        if ($orderCount > 0) {
            $idle = SYS_TIME - (int)($ext['last_order_time'] ?? 0);
            return $idle <= 86400 * 90 ? '活跃成交' : '沉睡客户';
        }
        if ($formCount > 0) {
            return '潜在客户';
        }
        return '新档案';
    }

    /**
     * 展示层动态标签（不落库，实时计算）
     * @return array
     */
    public function calc_labels($ext) {
        $labels = [];
        $orderCount = (int)($ext['order_count'] ?? 0);
        $formCount = (int)($ext['form_count'] ?? 0);
        if ($orderCount > 0) {
            $labels[] = '已下单 ' . $orderCount . ' 次';
        }
        if ((float)($ext['total_amount'] ?? 0) >= 10000) {
            $labels[] = '大额客户';
        }
        if ($formCount > 0) {
            $labels[] = '咨询 ' . $formCount . ' 次';
        }
        if ($orderCount > 0 && (int)($ext['last_order_time'] ?? 0) && SYS_TIME - (int)$ext['last_order_time'] <= 86400 * 30) {
            $labels[] = '近30天回购';
        }
        if ($formCount > 0 && $orderCount == 0 && (int)($ext['first_order_time'] ?? 0) == 0 && $ext['last_form_time'] && SYS_TIME - $ext['last_form_time'] <= 86400 * 7) {
            $labels[] = '本周新询盘';
        }
        return $labels;
    }

    /** O-13：list_ext 已删（无引用死方法；后台列表控制器自行分页） */

    /** 客户详情：档案 + 订单历史 + 咨询历史（登录用户跨手机号的活动按 uid 一并归入） */
    public function detail($phone) {
        $ext = $this->by_phone($phone);
        if (!$ext) {
            return null;
        }
        $mid = (int)($ext['member_id'] ?? 0);

        $ob = $this->db->table('zy_order')
            ->whereIn('status', [1, 2, 3])
            ->groupStart()
            ->where('contact_phone', $phone);
        if ($mid > 0) {
            $ob->orWhere('uid', $mid);
        }
        $ob->groupEnd();

        $lb = $this->db->table('zy_lead')
            ->groupStart()
            ->where('phone', $phone);
        if ($mid > 0) {
            $lb->orWhere('uid', $mid);
        }
        $lb->groupEnd();

        return [
            'ext' => $ext,
            'layer' => $this->calc_layer($ext),
            'labels' => $this->calc_labels($ext),
            'orders' => $ob->orderBy('paytime', 'desc')->get()->getResultArray(),
            'leads' => $lb->orderBy('inputtime', 'desc')->get()->getResultArray(),
        ];
    }

    /** O-13：by_member 已删（无引用死方法；档案归并统一走 phone） */

    /** 按 phone 取档案 */
    public function by_phone($phone) {
        return $this->tb()->where('phone', dr_safe_replace((string)$phone))->get()->getRowArray();
    }

    /** 按 id 取档案 */
    public function by_id($id) {
        return $this->tb()->where('id', (int)$id)->get()->getRowArray();
    }

    /**
     * 后台编辑档案（仅可改姓名与来源标识）
     * 手机号是归并唯一键不可改；订单/咨询计数由业务回写维护，手工不可改
     * @return [code, msg]
     */
    public function admin_edit($id, $data) {

        $row = $this->by_id($id);
        if (!$row) {
            return [0, '客户档案不存在'];
        }

        $upd = [];
        $name = dr_safe_replace(trim((string)($data['name'] ?? '')));
        if ($name !== (string)$row['name']) {
            $upd['name'] = $name;
        }
        $source = (string)($data['source'] ?? '');
        if (!in_array($source, ['mp', 'h5', 'pc', ''], true)) {
            return [0, '来源标识非法'];
        }
        if ($source !== (string)$row['source']) {
            $upd['source'] = $source;
        }

        if (!$upd) {
            return [1, '内容无变化'];
        }
        $upd['updatetime'] = SYS_TIME;
        $this->tb()->where('id', $row['id'])->update($upd);
        return [1, '保存成功'];
    }

    /**
     * 删除档案（仅删画像汇总行，订单/咨询/地址簿业务数据不动）
     * 注意：同手机号再次下单/提交表单会按 find_or_create_by_phone 重新建档，
     * 且画像计数从零累计（历史订单不会回补），前端须向操作者明确此口径
     * @return [code, msg]
     */
    public function remove($id) {

        $row = $this->by_id($id);
        if (!$row) {
            return [0, '客户档案不存在或已删除'];
        }
        $this->tb()->where('id', $row['id'])->delete();
        return [1, '已删除档案 '.$row['phone'].'（业务数据未动，再次下单会重新建档）'];
    }
}
