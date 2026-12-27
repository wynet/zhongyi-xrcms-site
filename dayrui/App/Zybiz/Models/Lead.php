<?php namespace Phpcmf\Model\Zybiz;

/**
 * 线索模型（T2-07 / FR-FORM-01/02/03/04）
 *
 * 物理表：dr_zy_lead（线索）+ dr_zy_notify_log（通知重试日志）
 * 提交流程：校验 → 落库 → record_form 会员归并（FR-MEMBER-02）→ 通知业务员（失败不阻塞，落重试日志）
 * 文档原设计走迅睿表单系统 hooks，大众版无 Form 应用 → 绿区自建（与 faq 同先例），
 * 提交钩子等价为本控制器的 submit 后处理链。
 */

class Lead extends \Phpcmf\Model {

    protected $tbl = 'zy_lead';

    /** 跟进状态（FR-FORM-04） */
    const WAIT  = 0; // 待跟进
    const CONTACTED = 1; // 已联系
    const SAMPLED = 2; // 已寄样
    const DEAL = 3; // 已成交
    const INVALID = 4; // 无效

    public static $followName = [
        0 => '待跟进', 1 => '已联系', 2 => '已寄样', 3 => '已成交', 4 => '无效',
    ];

    /** 类型 */
    public static $typeName = [
        'sample' => '寄样', 'quote' => '报价',
    ];

    /** 邮费支付状态 */
    const PAY_NONE = 0; // 无需支付（报价）
    const PAY_WAIT = 1; // 待付邮费（寄样）
    const PAY_PAID = 2; // 已付邮费（寄样）

    public static $payStatusName = [
        0 => '无需支付', 1 => '待付邮费', 2 => '已付邮费',
    ];

    protected function tb() {
        return $this->db->table($this->tbl);
    }

    /**
     * 前台提交线索（字段压缩到 3 行：联系方式/需求产品/备注，FR-FORM-01/02）
     * @param array $in [type, name, phone, product_model, source_page, note]
     * @return array [code, msg, data]
     */
    public function submit($in) {

        $type = ($in['type'] ?? '') === 'sample' ? 'sample' : 'quote';
        $name = dr_safe_replace(trim((string)($in['name'] ?? '')));
        $phone = dr_safe_replace(trim((string)($in['phone'] ?? '')));

        // 需求产品：兼容多选数组（productModel: ["A","B"]）与旧版单选字符串，逗号拼接存储
        $modelIn = $in['product_model'] ?? '';
        if (is_array($modelIn)) {
            $parts = [];
            foreach ($modelIn as $m) {
                // 逗号是拼接分隔符，项内逗号统一替换为空格
                $m = str_replace([',', '，', "\r", "\n", "\0"], ' ', dr_safe_replace(trim((string)$m)));
                if ($m !== '') {
                    $parts[] = $m;
                }
            }
            $model = implode(',', array_unique($parts));
        } else {
            $model = str_replace(["\r", "\n", "\0"], ' ', dr_safe_replace(trim((string)$modelIn)));
        }

        $source = dr_safe_replace(trim((string)($in['source_page'] ?? '')));
        $note = dr_safe_replace(trim((string)($in['note'] ?? '')));

        if (!preg_match('/^1[3-9][0-9][0-9][0-9][0-9][0-9][0-9][0-9][0-9][0-9]$/', $phone)) {
            return [0, '请填写正确的手机号', []];
        }
        // V-12：姓名/需求产品服务端限长并剔除换行（防超长写入异常与邮件头注入）
        $name = str_replace(["\r", "\n", "\0"], '', $name);
        if ($name === '') {
            return [0, '请填写联系人姓名', []];
        }
        $name = mb_substr($name, 0, 20);
        // 多选产品：逗号拼接后限长 1000 字符（列 varchar(1000)，20 件 × 最长 35 字 + 19 逗号 = 719 也放得下），
        // 再按逗号切回最多 20 件，与 product_count() 计费口径一致（防止存 30 件只按 20 件收邮费）
        $model = mb_substr($model, 0, 1000);
        $modelItems = explode(',', $model);
        if (count($modelItems) > 20) {
            $model = implode(',', array_slice($modelItems, 0, 20));
        }

        // 收货地址（寄样寄送用，寄样必填 / 报价无此字段）：限长 255，剔除换行
        $shipAddress = str_replace(["\r", "\n", "\0"], ' ', dr_safe_replace(trim((string)($in['ship_address'] ?? ''))));
        if (mb_strlen($shipAddress) > 255) {
            $shipAddress = mb_substr($shipAddress, 0, 255);
        }
        if ($type === 'sample' && mb_strlen($shipAddress) < 8) {
            // 寄样必填：至少「省市区+详细」的合理长度（联动选择后拼接不会低于此）
            return [0, '请选择收货地区并填写详细地址', []];
        }

        $now = SYS_TIME;

        // 防刷（公网表单）：同 IP 每小时最多 5 条；同手机号去重——游客 10 分钟，
        // 登录态用户（小程序手机号授权，刷子成本高）缩到 60 秒仅防手抖双击
        // IS_DEV 下跳过，方便本地 mock 测试；上线 IS_DEV=0 自动生效
        // V-06：只用 REMOTE_ADDR（不可伪造头）。若上线部署在可信反代后面，
        // 需在 nginx 配置 realip 模块把真实 IP 写回 REMOTE_ADDR，而不是在代码里信任 XFF
        $dupeWindow = ((int)($in['uid'] ?? 0) > 0) ? 60 : 600;
        if (!IS_DEV) {
            $ip = $_SERVER['REMOTE_ADDR'] ?? '';
            if ($ip === '') {
                return [0, '无法识别请求来源，提交失败', []];
            }
            if ((int)$this->db->table('zy_lead')->where('ip', $ip)->where('inputtime >=', $now - 3600)->countAllResults() >= 5) {
                return [0, '提交过于频繁，请一小时后再试', []];
            }
            $lastPhone = $this->db->table('zy_lead')->where('phone', $phone)->orderBy('inputtime', 'desc')->limit(1)->get()->getRowArray();
            if ($lastPhone && (int)$lastPhone['inputtime'] > $now - $dupeWindow) {
                // B-04：刚提交的是「寄样待付邮费」线索 → 不拦截，重拉收银台（否则线索卡死且无法重试）
                if ((int)$lastPhone['pay_status'] === self::PAY_WAIT && (float)$lastPhone['fee_amount'] > 0) {
                    return $this->_resume_fee_payment($lastPhone, (int)($in['uid'] ?? 0));
                }
                return [0, '该手机号刚刚已提交，我们会尽快联系您，请勿重复提交', []];
            }
        }

        // 寄样需先付邮费：单价（config/custom.php zy_sample_fee）× 产品件数（1688 模式），
        // 后台跟进可改价（改价作废未支付收银台，买家按新金额支付）；报价免费
        $fee = 0.0;
        $payStatus = self::PAY_NONE;
        if ($type === 'sample') {
            $fee = round($this->sample_fee() * $this->product_count($model), 2);
            $payStatus = self::PAY_WAIT;
        }

        try {
            $this->tb()->insert([
                'type' => $type,
                'name' => $name,
                'phone' => $phone,
                'ship_address' => $shipAddress,
                'product_model' => $model,
                'source_page' => mb_substr($source, 0, 255),
                'note' => mb_substr($note, 0, 500),
                'fee_amount' => $fee,
                'pay_status' => $payStatus,
                'follow_status' => self::WAIT,
                'follow_note' => '',
                'uid' => (int)($in['uid'] ?? 0),
                'client_request_id' => mb_substr(dr_safe_replace(trim((string)($in['client_request_id'] ?? ''))), 0, 64),
                'ip' => $_SERVER['REMOTE_ADDR'] ?? '', // V-06：只记录不可伪造的 REMOTE_ADDR
                'inputtime' => $now,
                'updatetime' => $now,
            ]);
        } catch (\Throwable $e) {
            if (IS_DEV) {
                return [0, '提交异常: '.$e->getMessage(), []];
            }
            return [0, '提交失败，请稍后重试', []];
        }
        $leadId = $this->db->insertID();

        // 会员归并（FR-MEMBER-02：表单提交回写会员档案）
        try {
            \Phpcmf\Service::M('member_ext', 'zybiz')->record_form($phone, (int)($in['uid'] ?? 0), $name);
        } catch (\Throwable $e) {
            log_message('error', 'Zybiz线索会员归并失败 lead='.$leadId.' : '.$e->getMessage());
        }

        // 通知业务员（FR-FORM-03：失败不阻塞提交，落重试日志）
        $notify = $this->notify_salesman($leadId, [
            'type' => $type,
            'name' => $name,
            'phone' => $phone,
            'model' => $model,
            'note' => $note,
            'source' => $source,
        ]);

        // 寄样：发起官方支付流水（mark=my-zybiz_lead_fee-{id}），返回收银台地址
        if ($type === 'sample') {
            $rt = \Phpcmf\Service::M('Pay', 'pay')->post([
                'mark' => \Phpcmf\Service::M('lead_fee', 'zybiz')->mid($leadId),
                'uid' => (int)($in['uid'] ?? 0),
                'username' => '',
                'type' => 'weixin', // 与 Pay_lib::PAY_TYPE 一致
                'url' => dr_url('zybiz/lead/index', ['type' => 'sample', 'paid' => 1, 'id' => $leadId]),
                'money' => $fee,
                'title' => '寄样邮费 - '.$name.' '.$phone,
            ]);
            if (!$rt['code']) {
                // N-3：pay_failed 标记，前端据此恢复提交按钮并提示重试
                return [1, '提交成功，收银台拉起失败，请稍后重试或联系客服处理', [
                    'id' => $leadId, 'pay_url' => '', 'pay_failed' => 1, 'notify' => $notify,
                ]];
            }
            $this->tb()->where('id', $leadId)->update([
                'pay_id' => (int)$rt['code'],
                'updatetime' => SYS_TIME,
            ]);
            return [1, '提交成功，请支付寄样邮费 ¥'.number_format($fee, 2), [
                'id' => $leadId,
                'pay_url' => PAY_URL.'index.php?s=pay&id='.(int)$rt['code'],
                'fee' => $fee,
                'notify' => $notify,
            ]];
        }

        return [1, '提交成功，我们会尽快联系您', ['id' => $leadId, 'notify' => $notify]];
    }

    /**
     * B-04：待付寄样线索重拉收银台（pay_id 已有则复用原流水；无则重新发起）
     * N-3：拉起失败返回 pay_failed 标记，前端据此恢复提交按钮
     */
    protected function _resume_fee_payment($lead, $uid = 0) {
        $leadId = (int)$lead['id'];
        $fee = (float)$lead['fee_amount'];

        if ((int)$lead['pay_id'] > 0) {
            return [1, '该手机号刚提交过，请继续支付寄样邮费 ¥'.number_format($fee, 2), [
                'id' => $leadId,
                'pay_url' => PAY_URL.'index.php?s=pay&id='.(int)$lead['pay_id'],
                'fee' => $fee,
                'resume' => 1,
            ]];
        }

        $rt = \Phpcmf\Service::M('Pay', 'pay')->post([
            'mark' => \Phpcmf\Service::M('lead_fee', 'zybiz')->mid($leadId),
            'uid' => $uid,
            'username' => '',
            'type' => 'weixin',
            'url' => dr_url('zybiz/lead/index', ['type' => 'sample', 'paid' => 1, 'id' => $leadId]),
            'money' => $fee,
            'title' => '寄样邮费 - '.$lead['name'].' '.$lead['phone'],
        ]);
        if (!$rt['code']) {
            return [1, '提交成功，收银台拉起失败，请稍后重试或联系客服', [
                'id' => $leadId, 'pay_url' => '', 'pay_failed' => 1, 'resume' => 1,
            ]];
        }
        $this->tb()->where('id', $leadId)->update([
            'pay_id' => (int)$rt['code'],
            'updatetime' => SYS_TIME,
        ]);
        return [1, '请继续支付寄样邮费 ¥'.number_format($fee, 2), [
            'id' => $leadId,
            'pay_url' => PAY_URL.'index.php?s=pay&id='.(int)$rt['code'],
            'fee' => $fee,
            'resume' => 1,
        ]];
    }

    /** 寄样邮费单价（config/custom.php zy_sample_fee，默认 10 元/件），总额=单价×件数，后台可改价 */
    public function sample_fee() {
        static $fee = null;
        if ($fee === null) {
            $fee = 10.0;
            $custom = WEBPATH.'config/custom.php';
            if (is_file($custom)) {
                $arr = require $custom;
                if (is_array($arr) && isset($arr['zy_sample_fee']) && (float)$arr['zy_sample_fee'] > 0) {
                    $fee = (float)$arr['zy_sample_fee'];
                }
            }
        }
        return $fee;
    }

    /**
     * 需求产品件数（多选逗号拼接后计数），上限 20 件防滥用；
     * 产品留空视为 1 件（旧版单选兼容）
     */
    public function product_count($model) {
        $model = trim((string)$model);
        if ($model === '') {
            return 1;
        }
        return min(substr_count($model, ',') + 1, 20);
    }

    /**
     * 邮费支付成功回调（官方桥接 Pay_lead_fee::success 唯一触发点）
     * 幂等：pay_status 条件更新 1→2，重复回调/重放均只生效一次
     * @return array [code, msg]
     */
    public function mark_fee_paid($leadId, $paylog) {

        $lead = $this->find_by_id($leadId);
        if (!$lead) {
            return [0, '寄样记录不存在'];
        }
        if ((int)$lead['pay_status'] === self::PAY_NONE) {
            return [0, '该记录无需支付邮费'];
        }
        if ((int)$lead['pay_status'] === self::PAY_PAID) {
            return [1, '邮费已支付（幂等跳过）'];
        }

        // V-05：桥接流水必须指向本记录 + 金额双向校验（同订单回调同标准）
        if ((string)($paylog['mid'] ?? '') !== 'my-zybiz_lead_fee-'.(int)$leadId) {
            log_message('error', 'Zybiz邮费回调mid不匹配 lead='.$leadId.' mid='.dr_safe_replace((string)($paylog['mid'] ?? '')));
            return [0, '回调流水与寄样记录不匹配'];
        }
        $payValue = abs((float)($paylog['value'] ?? 0));
        if ($payValue <= 0 || abs($payValue - (float)$lead['fee_amount']) > 0.001) {
            log_message('error', 'Zybiz邮费回调金额不一致 lead='.$leadId.' paylog_value='.$payValue.' fee='.$lead['fee_amount']);
            return [0, '回调金额与邮费不一致'];
        }

        $transId = (string)($paylog['result'] ?? '');
        $this->tb()->where('id', (int)$leadId)->where('pay_status', self::PAY_WAIT)->update([
            'pay_status' => self::PAY_PAID,
            'transaction_id' => $transId,
            'paid_time' => SYS_TIME,
            'updatetime' => SYS_TIME,
        ]);
        if (!$this->db->affectedRows()) {
            // 并发翻转失败 → 说明已被其他回调处理
            return [1, '邮费已支付（并发幂等跳过）'];
        }

        // 邮费到账通知业务员（失败不阻塞，落重试日志）
        $this->notify_salesman($leadId, [
            'type' => $lead['type'],
            'name' => $lead['name'],
            'phone' => $lead['phone'],
            'model' => $lead['product_model'],
            'note' => '【邮费已支付 ¥'.$lead['fee_amount'].'，流水号 '.$transId.'】'.($lead['note'] ? '；原始备注：'.$lead['note'] : ''),
            'source' => $lead['source_page'],
        ]);

        return [1, '邮费支付成功'];
    }

    /**
     * 通知业务员：邮件（FR-FORM-03）。失败/无SMTP配置均落 zy_notify_log 重试日志
     * @param bool $logNew true=写新日志行（首次通知）；false=不写新行（后台重试时复用原日志行，见 V-15）
     * @return array [ok, msg]
     */
    public function notify_salesman($leadId, $d, $logNew = true) {

        // V-12：邮件头不信任换行/控制字符
        foreach (['name', 'phone'] as $k) {
            $d[$k] = str_replace(["\r", "\n", "\0"], ' ', (string)($d[$k] ?? ''));
        }
        $dType = (string)($d['type'] ?? '');
        $typeName = self::$typeName[$dType] ?? $dType;

        $to = $this->salesman_email();
        if (!$to) {
            if ($logNew) {
                $this->_log_notify($leadId, $to, 0, '未配置业务员邮箱（config/custom.php zy_salesman_email）');
            }
            return [0, '未配置业务员邮箱，已落重试日志'];
        }

        $subject = str_replace(["\r", "\n"], ' ', '【中亿泰昌】新咨询：'.$typeName.' - '.$d['name'].' '.$d['phone']);
        $body = "新咨询提交\r\n"
            . '类型：'.$typeName."\r\n"
            . '联系人：'.$d['name']."\r\n"
            . '手机号：'.$d['phone']."\r\n"
            . '需求产品：'.(($d['model'] ?? '') ?: '-')."\r\n"
            . '备注：'.(($d['note'] ?? '') ?: '-')."\r\n"
            . '来源页：'.(($d['source'] ?? '') ?: '-')."\r\n"
            . '时间：'.date('Y-m-d H:i:s')."（后台可跟进处理）";

        try {
            // 正文先转义再换行：用户填写内容进入 HTML 邮件时不会被解释为标签
            $rt = \Phpcmf\Service::M('Email')->sendmail($to, $subject, nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8')));
        } catch (\Throwable $e) {
            $rt = [0, '邮件异常：'.$e->getMessage()];
        }

        $ok = (int)($rt[0] ?? 0) === 1;
        if ($logNew) {
            $this->_log_notify($leadId, $to, $ok ? 1 : 0, $ok ? '' : (string)($rt[1] ?? '发送失败'));
        }
        return $ok ? [1, '通知已发送'] : [0, ($logNew ? '通知失败已落重试日志：' : '通知失败：').($rt[1] ?? '')];
    }

    /** 业务员邮箱（config/custom.php 返回数组键 zy_salesman_email） */
    public function salesman_email() {
        static $email = null;
        if ($email === null) {
            $email = '';
            $custom = WEBPATH.'config/custom.php';
            if (is_file($custom)) {
                $arr = require $custom;
                if (is_array($arr) && !empty($arr['zy_salesman_email'])) {
                    $email = (string)$arr['zy_salesman_email'];
                }
            }
        }
        return $email;
    }

    /** 落通知日志（重试依据） */
    protected function _log_notify($leadId, $target, $status, $error) {
        try {
            $this->db->table('zy_notify_log')->insert([
                'lead_id' => (int)$leadId,
                'channel' => 'email',
                'target' => (string)$target,
                'status' => (int)$status,
                'error' => mb_substr(dr_safe_replace((string)$error), 0, 500),
                'retry_count' => 0,
                'inputtime' => SYS_TIME,
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Zybiz通知日志落库失败 lead='.$leadId);
        }
    }

    /** 重试通知失败记录（后台按钮） */
    public function retry_notify($logId) {
        $log = $this->db->table('zy_notify_log')->where('id', (int)$logId)->get()->getRowArray();
        if (!$log || (int)$log['status'] === 1) {
            return [0, '记录不存在或已发送成功'];
        }
        $lead = $this->find_by_id($log['lead_id']);
        if (!$lead) {
            return [0, '关联记录不存在'];
        }
        // V-15：重试只更新原日志行，不新增日志行（避免待重试计数虚增）
        $rt = $this->notify_salesman($lead['id'], [
            'type' => $lead['type'],
            'name' => $lead['name'],
            'phone' => $lead['phone'],
            'model' => $lead['product_model'],
            'note' => $lead['note'],
            'source' => $lead['source_page'],
        ], false);
        if ((int)$rt[0] === 1) {
            $this->db->table('zy_notify_log')->where('id', (int)$logId)->update([
                'status' => 1,
                'retry_count' => (int)$log['retry_count'] + 1,
                'error' => '',
            ]);
            return [1, '重试发送成功'];
        }
        $this->db->table('zy_notify_log')->where('id', (int)$logId)->update([
            'retry_count' => (int)$log['retry_count'] + 1,
            'error' => mb_substr((string)$rt[1], 0, 500),
        ]);
        return [0, '重试仍失败：'.(string)$rt[1]];
    }

    /**
     * 后台跟进流转（FR-FORM-04）：状态 + 备注（+ 待付寄样线索改邮费，1688 模式）
     * 改价规则：仅「寄样且待付邮费」可改，0=包邮；改价作废未支付收银台（pay_id 置空），
     * 买家下次提交/重拉时按新金额重新发起支付；已支付线索不可改（钱已收）
     */
    public function follow($leadId, $status, $note = '', $fee = null) {
        $status = (int)$status;
        if (!isset(self::$followName[$status])) {
            return [0, '无效的跟进状态'];
        }

        $lead = $this->find_by_id($leadId);
        if (!$lead) {
            return [0, '咨询记录不存在'];
        }

        $upd = [
            'follow_status' => $status,
            'follow_note' => mb_substr(dr_safe_replace((string)$note), 0, 500),
            'updatetime' => SYS_TIME,
        ];

        $feeMsg = '';
        if ($fee !== null && trim((string)$fee) !== '') {
            if ($lead['type'] !== 'sample' || (int)$lead['pay_status'] !== self::PAY_WAIT) {
                return [0, '仅「寄样待付邮费」的线索可修改邮费'];
            }
            $fee = round((float)$fee, 2);
            if ($fee < 0 || $fee > 9999) {
                return [0, '邮费金额非法（0-9999，0 为包邮）'];
            }
            $upd['fee_amount'] = $fee;
            if ((int)$lead['pay_id'] > 0 && (float)$lead['fee_amount'] !== $fee) {
                $upd['pay_id'] = 0; // 作废旧收银台，防止按旧金额支付
            }
            $feeMsg = '，邮费改为 ¥'.number_format($fee, 2);
        }

        $this->tb()->where('id', (int)$leadId)->update($upd);
        return [1, '跟进已保存：'.self::$followName[$status].$feeMsg];
    }

    public function find_by_id($id) {
        return $this->tb()->where('id', (int)$id)->get()->getRowArray();
    }
}
