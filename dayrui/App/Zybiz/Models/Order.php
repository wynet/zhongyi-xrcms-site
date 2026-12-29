<?php namespace Phpcmf\Model\Zybiz;

/**
 * 订单模型 —— 中亿 T2-08 订单支付子域
 *
 * 物理表：dr_zy_order（框架 DBPrefix=dr_ + 业务表名 zy_order）
 * 调用方式：\Phpcmf\Service::M('order', 'zybiz')->方法()
 *
 * 状态机（PRD §9.2）：
 *   0 WAIT_PAY  待支付   —— 建单初始态
 *   1 PAYED     已支付   —— 仅支付回调 mark_paid() 翻转（唯一触发点）
 *   2 SHIPPED   已发货   —— 后台操作（T2-09）
 *   3 COMPLETED 已完成   —— 后台操作
 *   4 REFUNDED  已退款   —— 后台操作（走官方退款）
 *   5 CANCELED  已取消   —— 超时/手动取消
 *
 * 约束：
 * - 金额唯一真相：服务端取价（sku.price > product.price），客户端传额一律忽略
 * - payable=1 才允许建单（订单创建层拒绝，合规双兜底之一 FR-PAY-04）
 * - 幂等：client_request_id 唯一索引；回调幂等见 mark_paid()
 */

class Order extends \Phpcmf\Model {

    /** 业务表名 */
    protected $tbl = 'zy_order';

    /** 状态常量 */
    const WAIT_PAY  = 0;
    const PAYED     = 1;
    const SHIPPED   = 2;
    const COMPLETED = 3;
    const REFUNDED  = 4;
    const CANCELED  = 5;

    /** 类型 */
    const TYPE_PRODUCT = 'product';
    const TYPE_FREIGHT = 'sample_freight';

    public static $statusName = [
        0 => '待支付', 1 => '已支付', 2 => '已发货', 3 => '已完成', 4 => '已退款', 5 => '已取消',
    ];

    protected function tb() {
        return $this->db->table($this->tbl);
    }

    /**
     * 服务端取价（唯一价格真相）
     * @return array [ok(bool), price, msg]
     */
    public function resolve_price($productId, $skuId) {

        // 迅睿内容主表按站点分表：dr_1_product = SITE_ID.'_product'
        $product = $this->db->table(SITE_ID.'_product')->where('id', (int)$productId)->get()->getRowArray();
        if (!$product) {
            return [false, 0, '产品不存在'];
        }
        if ((string)$product['payable'] !== '1') {
            return [false, 0, '该产品不可在线支付，请联系销售人员询价'];
        }

        // 计价语义（V-01 修复）：是否有规格以 zy_product_sku 实际数据为准，
        // 有规格产品必须传有效 sku_id（堵 sku_id=0 走 product.price 的低价绕过）
        $skuCount = (int)$this->db->table('zy_product_sku')
            ->where('product_id', (int)$productId)->countAllResults();
        $price = 0;
        if ($skuCount > 0) {
            if ($skuId <= 0) {
                return [false, 0, '该产品有多个规格，请选择规格后购买'];
            }
            $sku = $this->db->table('zy_product_sku')->where('id', (int)$skuId)->where('product_id', (int)$productId)->get()->getRowArray();
            if (!$sku) {
                return [false, 0, '规格不存在'];
            }
            $price = (float)$sku['price'];
        } else {
            // 无规格产品：拒绝携带 sku_id，防止错挂
            if ($skuId > 0) {
                return [false, 0, '该产品无规格选项，请直接购买'];
            }
            $price = (float)$product['price'];
        }

        if ($price <= 0) {
            return [false, 0, '产品价格未设置'];
        }

        return [true, $price, ''];
    }

    /**
     * 创建订单（建单层，含 payable 拒绝）
     * @param array $in [type, product_id, sku_id, num, contact_name, contact_phone, client_request_id]
     * @return array [code(1/0), msg, data=[order, order_sn]]
     */
    public function create($in) {

        // V-03：前台仅允许产品直购；sample_freight 运费单通道收口为内部专用（无前台入口）
        if (($in['type'] ?? '') !== self::TYPE_PRODUCT) {
            return [0, '不支持的订单类型', []];
        }
        $type = self::TYPE_PRODUCT;
        $productId = (int)($in['product_id'] ?? 0);
        $skuId = (int)($in['sku_id'] ?? 0);
        $num = (int)($in['num'] ?? 1);
        // 复核 2.4-1：超限直接报错而非静默钳制（避免前端显示金额与实际订单不一致）
        if ($num < 1 || $num > 999) {
            return [0, '购买数量超出上限（1-999）', []];
        }
        $clientReqId = trim((string)($in['client_request_id'] ?? ''));
        // V-11：幂等键格式校验（字母/数字/下划线/中划线，≤64），非法直接报参数错误
        if ($clientReqId !== '' && !preg_match('/^[A-Za-z0-9_\-]{1,64}$/', $clientReqId)) {
            return [0, '请求参数不合法，请刷新页面后重试', []];
        }

        // V-03：联系方式服务端校验（客户端校验仅为体验，此处为准）
        $contactName = trim((string)($in['contact_name'] ?? ''));
        $contactPhone = trim((string)($in['contact_phone'] ?? ''));
        if (mb_strlen($contactName) < 2 || mb_strlen($contactName) > 20) {
            return [0, '请填写正确的联系人姓名（2-20字）', []];
        }
        if (!preg_match('/^1[3-9][0-9][0-9][0-9][0-9][0-9][0-9][0-9][0-9][0-9]$/', $contactPhone)) {
            return [0, '请填写正确的手机号', []];
        }

        // 收货地址（选填）：限长 255，剔除换行
        $shipAddress = str_replace(["\r", "\n", "\0"], ' ', trim((string)($in['ship_address'] ?? '')));
        if (mb_strlen($shipAddress) > 255) {
            $shipAddress = mb_substr($shipAddress, 0, 255);
        }
        if (mb_strlen($shipAddress) < 8) {
            // 必填：至少要求「省市区+详细」的合理长度（联动选择后拼接不会低于此）
            return [0, '请选择收货地区并填写详细地址', []];
        }

        // 幂等：client_request_id 命中直接返回原订单
        if ($clientReqId !== '') {
            $exist = $this->tb()->where('client_request_id', $clientReqId)->get()->getRowArray();
            if ($exist) {
                return [1, '幂等命中', ['order' => $exist, 'idempotent' => 1]];
            }
        }

        if (!$productId) {
            return [0, '缺少产品参数', []];
        }

        list($ok, $price, $msg) = $this->resolve_price($productId, $skuId);
        if (!$ok) {
            return [0, $msg, []];
        }
        $amount = round($price * $num, 2);

        $p = $this->db->table(SITE_ID.'_product')->where('id', $productId)->get()->getRowArray();
        $title = $p ? '产品直购 - '.$p['title'] : '产品直购';

        // 建单（order_sn 唯一索引兜底，冲突重试）
        $now = SYS_TIME;
        for ($i = 0; $i < 3; $i++) {
            // V-07：单号随机段加长到 8 位，降低枚举猜测风险
            $orderSn = 'ZY'.date('YmdHis', $now).str_pad((string)random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
            // V-04：取消凭据（游客无 uid 归属，取消须凭此 token）
            $cancelToken = bin2hex(random_bytes(16));
            try {
                $this->tb()->insert([
                    'order_sn' => $orderSn,
                    'site_id' => SITE_ID,
                    'uid' => (int)($in['uid'] ?? 0),
                    'type' => $type,
                    'product_id' => $productId,
                    'sku_id' => $skuId,
                    'num' => $num,
                    'amount' => $amount,
                    'title' => $title,
                    'contact_name' => dr_safe_replace($contactName),
                    'contact_phone' => dr_safe_replace($contactPhone),
                    'ship_address' => dr_safe_replace($shipAddress),
                    'status' => self::WAIT_PAY,
                    'pay_id' => 0,
                    'transaction_id' => '',
                    // 空幂等键存 NULL：MySQL 唯一索引允许多个 NULL，空串会互相冲突
                    'client_request_id' => $clientReqId !== '' ? $clientReqId : null,
                    'cancel_token' => $cancelToken,
                    'inputtime' => $now,
                    'paytime' => 0,
                    'updatetime' => $now,
                ]);
            } catch (\Throwable $e) {
                if (IS_DEV) {
                    return [0, '建单异常: '.$e->getMessage(), []];
                }
                continue; // order_sn / client_request_id 冲突，重试
            }
            $order = $this->tb()->where('id', $this->db->insertID())->get()->getRowArray();
            return [1, '订单已创建', ['order' => $order, 'idempotent' => 0]];
        }

        return [0, '订单号生成失败，请重试', []];
    }

    /**
     * 支付回调翻转状态（订单状态唯一触发点，原子 + 幂等）
     * 幂等两层：
     *   ① dr_my_pay_notify_log 唯一索引(out_trade_no+transaction_id)（API §6.1）
     *   ② UPDATE ... WHERE status=0 原子翻转，重复回调影响行数为 0
     * @param int    $orderId 订单 id（mark 第三段）
     * @param array  $paylog  官方 member_paylog 行（回调时 result=transaction_id）
     * @return array [code, msg, data]
     */
    public function mark_paid($orderId, $paylog) {

        $orderId = (int)$orderId;
        $order = $this->tb()->where('id', $orderId)->get()->getRowArray();
        if (!$order) {
            return [0, '订单不存在', []];
        }

        $transactionId = (string)($paylog['result'] ?? '');
        $payId = (int)($paylog['id'] ?? 0);
        $outTradeNo = $order['order_sn'];

        // V-05a：桥接流水必须指向本订单（防错单/伪造桥接参数）
        if ((string)($paylog['mid'] ?? '') !== 'my-zybiz_pay_order-'.$orderId) {
            log_message('error', 'Zybiz回调mid不匹配 order='.$outTradeNo.' mid='.dr_safe_replace((string)($paylog['mid'] ?? '')));
            return [0, '回调流水与订单不匹配', []];
        }

        // V-05b：金额双向校验（多付/少付都拦，等值才放行）
        $payValue = abs((float)($paylog['value'] ?? 0));
        if ($payValue <= 0 || abs($payValue - (float)$order['amount']) > 0.001) {
            log_message('error', 'Zybiz回调金额不一致 order='.$outTradeNo.' paylog_value='.$payValue.' amount='.$order['amount']);
            return [0, '回调金额与订单不一致', []];
        }

        // V-02 修复：notify log + 状态翻转 + 档案累计收进同一事务。
        // 任一环节失败即整体回滚并返回失败 → 官方收银台会对微信返回失败 → 微信重试回调，
        // 从机制上杜绝「日志已落但订单没翻」（掉单）。
        $this->db->transStart();
        $dup = false;
        $dbErr = null;
        try {
            // 本机框架实测（复核 2.1）：事务内唯一键冲突会抛 DatabaseException，catch 生效；
            // 双保险：部分 CI4 版本 query() 失败不抛异常只置 transStatus=false，
            // 故同时检查返回值 resultID（失败时为 false），两种框架行为都覆盖。
            $res = $this->db->table('my_pay_notify_log')->insert([
                'pay_id' => $payId,
                'out_trade_no' => $outTradeNo,
                'transaction_id' => $transactionId,
                'order_sn' => $order['order_sn'],
                'amount' => $payValue,
                'raw' => json_encode($paylog, JSON_UNESCAPED_UNICODE),
                'inputtime' => SYS_TIME,
            ]);
            if ($res === false || (is_object($res) && $res->resultID === false)) {
                // 未抛异常但插入失败 → 按 error code 区分幂等/异常
                $err = $this->db->error();
                $errCode = (int)($err['code'] ?? 0);
                if ($errCode === 1062) {
                    $dup = true;
                } elseif ($errCode !== 0) {
                    $dbErr = new \RuntimeException('DB err '.$errCode.': '.($err['message'] ?? ''));
                } else {
                    // R-2：返回 false 但 error() 为空时不能当作成功继续执行
                    $dbErr = new \RuntimeException('DB insert failed with empty error');
                }
            }
        } catch (\Throwable $e) {
            // 只认唯一索引冲突为「重复回调」，其余异常按失败处理
            if (self::_is_duplicate_key($e)) {
                $dup = true;
            } else {
                $dbErr = $e;
            }
        }
        if ($dup || $dbErr) {
            $this->db->transComplete(); // 回滚（事务内无其他写入）
            if ($dup) {
                return $this->_idempotent_reply($orderId, $outTradeNo);
            }
            log_message('error', 'Zybiz回调日志写入异常(已回滚) order='.$outTradeNo.' : '.$dbErr->getMessage());
            return [0, '回调处理异常，请稍后重试', []];
        }

        // 幂等层②：条件翻转（重复回调/并发下 affectedRows=0）
        // 累计仅在「本次翻转成功」时执行——同单二次回调（不同 transaction_id）
        // 虽能过幂等层①，但翻转 affectedRows=0，不会重复累计
        $this->tb()
            ->where('id', $orderId)
            ->where('status', self::WAIT_PAY)
            ->update([
                'status' => self::PAYED,
                'pay_id' => $payId,
                'transaction_id' => $transactionId,
                'paytime' => SYS_TIME,
                'updatetime' => SYS_TIME,
            ]);
        $flipped = (bool)$this->db->affectedRows();

        // 会员档案累计：手机号唯一归并，游客建档待归并（T2-10）
        if ($flipped) {
            \Phpcmf\Service::M('member_ext', 'zybiz')->accumulate_order(
                $order['contact_phone'],
                (float)$order['amount'],
                (int)$order['uid'],
                $order['contact_name'],
                SYS_TIME
            );
        }

        $this->db->transComplete();
        if ($this->db->transStatus() === false) {
            // 整体回滚（含 notify log）→ 官方重试回调，不会掉单
            log_message('error', 'Zybiz回调事务失败(已回滚，待官方重试) order='.$outTradeNo);
            return [0, '订单状态更新失败', []];
        }

        if (!$flipped) {
            // V-02/V-04：翻转 0 行时按订单真实状态决定语义，不再一律返回成功
            $cur = $this->find_by_id($orderId);
            $st = (int)($cur['status'] ?? -1);
            if (in_array($st, [self::PAYED, self::SHIPPED, self::COMPLETED], true)) {
                return [1, '订单此前已支付（幂等命中）', ['order_sn' => $outTradeNo, 'idempotent' => 1]];
            }
            if ($st === self::CANCELED) {
                // 已取消单收到回调 = 钱已收但订单无效 → 落库标记待退款 + 告警，人工走退款
                // 复核 2.2：refund_pending 落库，后台订单可识别并直接标记退款
                $this->tb()->where('id', $orderId)->update([
                    'refund_pending' => 1,
                    'updatetime' => SYS_TIME,
                ]);
                log_message('error', 'Zybiz已取消订单收到支付回调，需人工退款 order='.$outTradeNo.' trans='.$transactionId.' value='.$payValue);
                return [1, '订单已取消但收到回调，已记录待人工退款', ['order_sn' => $outTradeNo, 'refund_pending' => 1]];
            }
            if ($st === self::REFUNDED) {
                log_message('error', 'Zybiz已退款订单收到重复回调 order='.$outTradeNo.' trans='.$transactionId);
                return [1, '订单已退款（幂等忽略）', ['order_sn' => $outTradeNo, 'idempotent' => 1]];
            }
            // 仍处于 WAIT_PAY 却翻转失败（罕见：锁冲突无异常）→ 返回失败让官方重试
            log_message('error', 'Zybiz订单翻转异常(仍待支付) order='.$outTradeNo);
            return [0, '订单状态更新失败', []];
        }

        log_message('debug', 'Zybiz订单已支付 order='.$outTradeNo.' pay_id='.$payId.' trans='.$transactionId);
        return [1, '订单已支付', ['order_sn' => $outTradeNo, 'idempotent' => 0]];
    }

    /** 唯一索引冲突判定（仅 1062 视为幂等命中） */
    protected function _is_duplicate_key($e) {
        $m = (string)$e->getMessage();
        return strpos($m, '1062') !== false || stripos($m, 'Duplicate entry') !== false;
    }

    /**
     * 幂等命中时的回复：回查订单真实状态，确认已支付才返回成功；
     * 状态异常（历史掉单）则返回失败并告警
     */
    protected function _idempotent_reply($orderId, $outTradeNo) {
        $cur = $this->find_by_id($orderId);
        $st = (int)($cur['status'] ?? -1);
        if (in_array($st, [self::PAYED, self::SHIPPED, self::COMPLETED], true)) {
            return [1, '重复回调已忽略（幂等命中）', ['order_sn' => $outTradeNo, 'idempotent' => 1]];
        }
        // R-1：已退款单、已取消但已收款待退款的单，重复回调同样按幂等成功处理
        if ($st === self::REFUNDED) {
            return [1, '订单已退款（幂等忽略）', ['order_sn' => $outTradeNo, 'idempotent' => 1]];
        }
        if ($st === self::CANCELED && (int)($cur['refund_pending'] ?? 0) === 1) {
            return [1, '订单已取消待退款（幂等命中）', ['order_sn' => $outTradeNo, 'refund_pending' => 1]];
        }
        log_message('error', 'Zybiz回调重复但订单未处于已支付态，需人工核对 order='.$outTradeNo.' status='.$st);
        return [0, '重复回调但订单状态异常，需人工核对', []];
    }

    /**
     * 按单号取订单
     */
    public function find_by_sn($orderSn) {
        return $this->tb()->where('order_sn', (string)$orderSn)->get()->getRowArray();
    }

    /**
     * 按主键取订单
     */
    public function find_by_id($id) {
        return $this->tb()->where('id', (int)$id)->get()->getRowArray();
    }

    /**
     * 按主键取单号
     */
    public function sn_by_id($id) {
        $row = $this->find_by_id($id);
        return $row ? $row['order_sn'] : '';
    }

    /**
     * 落官方 pay_id（下单成功后回填）
     */
    public function set_pay_id($orderId, $payId) {
        return $this->tb()->where('id', (int)$orderId)->update([
            'pay_id' => (int)$payId,
            'updatetime' => SYS_TIME,
        ]);
    }

    /**
     * 取消待支付订单（仅 WAIT_PAY 可取消）
     * V-04：游客订单 uid 恒为 0 无法区分归属，取消必须凭建单时下发的 cancel_token
     */
    public function cancel($orderId, $token, $uid = null) {
        $token = (string)$token;
        if ($token === '') {
            return false;
        }
        $q = $this->tb()
            ->where('id', (int)$orderId)
            ->where('status', self::WAIT_PAY)
            ->where('cancel_token', $token);
        if ($uid !== null && (int)$uid > 0) {
            $q->where('uid', (int)$uid);
        }
        $q->update(['status' => self::CANCELED, 'updatetime' => SYS_TIME]);
        return (bool)$this->db->affectedRows();
    }

    /* ================= 后台状态流转（T2-09 / ADM-03） =================
     * 原则：全部用「当前状态条件更新」，affectedRows=0 即流转失败，
     * 防止两人同时操作或重复点击造成跨状态跳变。
     */

    /** 发货：PAYED → SHIPPED（退款前置态也允许拦截） */
    public function ship($orderId, $company, $shipNo) {
        $company = dr_safe_replace((string)$company);
        $shipNo = dr_safe_replace((string)$shipNo);
        if ($company === '' || $shipNo === '') {
            return [0, '快递公司与单号不能为空', []];
        }
        $this->tb()
            ->where('id', (int)$orderId)
            ->where('status', self::PAYED)
            ->update([
                'status' => self::SHIPPED,
                'ship_company' => $company,
                'ship_no' => $shipNo,
                'updatetime' => SYS_TIME,
            ]);
        if (!$this->db->affectedRows()) {
            return [0, '发货失败：订单不是「已支付」状态（可能已被其他操作处理）', []];
        }
        return [1, '发货成功', []];
    }

    /** 完成：SHIPPED → COMPLETED */
    public function finish($orderId) {
        $this->tb()
            ->where('id', (int)$orderId)
            ->where('status', self::SHIPPED)
            ->update(['status' => self::COMPLETED, 'updatetime' => SYS_TIME]);
        if (!$this->db->affectedRows()) {
            return [0, '完成失败：订单不是「已发货」状态', []];
        }
        return [1, '订单已完成', []];
    }

    /**
     * 退款标记：PAYED/SHIPPED → REFUNDED
     * 复核 2.2：CANCELED 且已收款（refund_pending=1，支付回调晚于取消到达）也允许标记退款
     * B-03：退款时间/备注/操作人一并落库留痕
     * N-2：退款回冲会员画像（口径与客户详情一致：退款单不计入成交）
     * 实际资金退回在微信商户后台操作（ADM-03），此处仅后台同步状态留痕
     */
    public function refund($orderId, $note = '', $operator = '') {
        $order = $this->find_by_id($orderId);
        if (!$order) {
            return [0, '订单不存在', []];
        }
        $st = (int)$order['status'];
        $okSet = [self::PAYED, self::SHIPPED];
        if ($st === self::CANCELED) {
            if (!(int)$order['refund_pending']) {
                return [0, '退款失败：该订单未收款，无需退款', []];
            }
            $okSet[] = self::CANCELED; // 已取消但已收款 → 允许标记退款
        } elseif (!in_array($st, $okSet, true)) {
            return [0, '退款失败：仅「已支付/已发货」订单可退款', []];
        }
        $this->tb()
            ->where('id', (int)$orderId)
            ->whereIn('status', $okSet)
            ->update([
                'status' => self::REFUNDED,
                'refund_pending' => 0,
                'refund_time' => SYS_TIME,
                'refund_note' => dr_safe_replace((string)$note),
                'refund_operator' => dr_safe_replace((string)$operator),
                'updatetime' => SYS_TIME,
            ]);
        if (!$this->db->affectedRows()) {
            return [0, '退款失败：状态已变化，请刷新后重试', []];
        }
        // N-2：回冲画像（仅对已累计过的支付单回冲，退款单不再计入成交）
        if (in_array($st, [self::PAYED, self::SHIPPED], true)) {
            \Phpcmf\Service::M('member_ext', 'zybiz')->revoke_order(
                (string)$order['contact_phone'],
                (float)$order['amount'],
                (int)$order['uid']
            );
        }
        log_message('debug', 'Zybiz订单退款标记 order='.$order['order_sn'].' trans='.$order['transaction_id'].' operator='.dr_safe_replace((string)$operator).' note='.dr_safe_replace((string)$note));
        return [1, '已标记退款（请确认微信商户后台已执行原路退回）', []];
    }

    /* ================= 后台编辑 / 删除（管理员纠错） =================
     * 编辑：只改业务基本信息（联系人/手机/地址/商品名/数量/金额/物流），订单号/状态/支付流水/退款留痕不可改；
     *       已累计画像的订单（已支付/已发货/已完成）改手机号或金额 → 回冲旧值再按新值累计。
     * 删除：物理删订单行；已累计画像的订单同步回冲；已取消但已收款待退款（refund_pending=1）禁止删除；
     *       官方流水 member_paylog 与回调日志 my_pay_notify_log 保留不动（对账差异属预期，操作前明确提示）。
     */

    /** 后台编辑订单 @return [code, msg] */
    public function admin_edit($orderId, $data, $operator = '') {

        $order = $this->find_by_id($orderId);
        if (!$order) {
            return [0, '订单不存在或已删除'];
        }

        $name = dr_safe_replace(trim((string)($data['contact_name'] ?? '')));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 20) {
            return [0, '请填写正确的联系人姓名（2-20字）'];
        }
        $phone = trim((string)($data['contact_phone'] ?? ''));
        if (!preg_match('/^1[3-9][0-9]{9}$/', $phone)) {
            return [0, '请填写正确的手机号（11位）'];
        }
        $addr = str_replace(["\r", "\n", "\0"], ' ', trim((string)($data['ship_address'] ?? '')));
        $addr = dr_safe_replace($addr);
        if (mb_strlen($addr) > 255) {
            $addr = mb_substr($addr, 0, 255);
        }
        $title = dr_safe_replace(trim((string)($data['title'] ?? '')));
        if ($title === '' || mb_strlen($title) > 255) {
            return [0, '商品名称不能为空，且不超过 255 字'];
        }
        $num = (int)($data['num'] ?? 0);
        if ($num < 1 || $num > 999) {
            return [0, '数量需为 1-999 的整数'];
        }
        $amountRaw = trim((string)($data['amount'] ?? ''));
        if ($amountRaw === '' || !is_numeric($amountRaw)) {
            return [0, '金额格式不正确'];
        }
        $amount = round((float)$amountRaw, 2);
        if ($amount < 0 || $amount > 9999999.99) {
            return [0, '金额超出允许范围（0 ~ 9999999.99）'];
        }
        $company = dr_safe_replace(trim((string)($data['ship_company'] ?? '')));
        $shipNo = dr_safe_replace(trim((string)($data['ship_no'] ?? '')));
        if (($company !== '' && $shipNo === '') || ($company === '' && $shipNo !== '')) {
            return [0, '快递公司与快递单号需同时填写或同时留空'];
        }
        if (mb_strlen($company) > 64 || mb_strlen($shipNo) > 64) {
            return [0, '快递公司/快递单号不能超过 64 字'];
        }

        $upd = [];
        foreach ([
            'contact_name' => $name,
            'contact_phone' => $phone,
            'ship_address' => $addr,
            'title' => $title,
            'num' => $num,
            'ship_company' => $company,
            'ship_no' => $shipNo,
        ] as $k => $v) {
            if ((string)$order[$k] !== (string)$v) {
                $upd[$k] = $v;
            }
        }
        if (abs((float)$order['amount'] - $amount) > 0.0001) {
            $upd['amount'] = number_format($amount, 2, '.', '');
        }
        if (!$upd) {
            return [1, '内容无变化'];
        }
        $upd['updatetime'] = SYS_TIME;

        // 已累计画像的订单（状态 1/2/3）：改手机号或金额时回冲旧值 → 按新值重新累计
        $counted = in_array((int)$order['status'], [self::PAYED, self::SHIPPED, self::COMPLETED], true);
        $profileSync = $counted && ($phone !== (string)$order['contact_phone'] || isset($upd['amount']));

        $this->db->transStart();
        $this->tb()->where('id', (int)$order['id'])->update($upd);
        if ($profileSync) {
            \Phpcmf\Service::M('member_ext', 'zybiz')->revoke_order(
                (string)$order['contact_phone'],
                (float)$order['amount'],
                (int)$order['uid']
            );
            \Phpcmf\Service::M('member_ext', 'zybiz')->accumulate_order(
                $phone,
                $amount,
                (int)$order['uid'],
                $name,
                (int)$order['paytime'] ?: SYS_TIME
            );
        }
        $this->db->transComplete();
        if ($this->db->transStatus() === false) {
            return [0, '保存失败，请重试'];
        }

        log_message('debug', 'Zybiz订单后台编辑 order='.$order['order_sn'].' operator='.dr_safe_replace((string)$operator).' fields='.implode(',', array_keys($upd)));
        return [1, $profileSync ? '保存成功（已同步调整会员画像累计）' : '保存成功'];
    }

    /** 后台删除订单 @return [code, msg] */
    public function admin_remove($orderId, $operator = '') {

        $order = $this->find_by_id($orderId);
        if (!$order) {
            return [0, '订单不存在或已删除'];
        }
        if ((int)$order['status'] === self::CANCELED && (int)$order['refund_pending'] === 1) {
            return [0, '该订单已取消但已收款待退款，请先标记退款，不可删除'];
        }

        $counted = in_array((int)$order['status'], [self::PAYED, self::SHIPPED, self::COMPLETED], true);
        $hasPay = $counted || (int)$order['pay_id'] > 0 || (string)$order['transaction_id'] !== '';

        $this->db->transStart();
        $this->tb()->where('id', (int)$order['id'])->delete();
        $deleted = (int)$this->db->affectedRows();
        if ($deleted && $counted) {
            \Phpcmf\Service::M('member_ext', 'zybiz')->revoke_order(
                (string)$order['contact_phone'],
                (float)$order['amount'],
                (int)$order['uid']
            );
        }
        $this->db->transComplete();
        if (!$deleted || $this->db->transStatus() === false) {
            return [0, '删除失败，请重试'];
        }

        log_message('debug', 'Zybiz订单后台删除 order='.$order['order_sn'].' status='.$order['status'].' amount='.$order['amount'].' operator='.dr_safe_replace((string)$operator));
        $msg = '已删除订单 '.$order['order_sn'];
        if ($counted) {
            $msg .= '（会员画像计数已回冲）';
        }
        if ($hasPay) {
            $msg .= '；官方支付流水与回调日志保留，对账日报该日可能出现差异';
        }
        return [1, $msg];
    }

    /**
     * 对账日报（ADM-05）：按日统计订单 + 官方流水 + 回调日志三方核对
     * @param string $day Y-m-d
     * @return array [orders汇总, notify汇总, paylog汇总, 明细rows]
     */
    public function report_day($day) {

        $from = strtotime($day . ' 00:00:00');
        $to = strtotime($day . ' 23:59:59');
        if (!$from || !$to) {
            return [[], [], [], []];
        }

        // ① 建单口径（inputtime）：当日新单数/金额 + 当前状态分布（仅展示用，不可重放口径）
        // ② 收款口径（paytime，B-02/O-12）：当日完成支付的有效收款，与 Pay_lib::reconcile() 完全同口径，
        //    历史可重放（paytime/refund_time 落库后不变）
        // ③ 退款口径（refund_time，B-02/B-03）：当日标记退款的单，单列一行
        $orders = [];
        $rows = $this->tb()->where('inputtime >=', $from)->where('inputtime <=', $to)->get()->getResultArray();
        foreach ($rows as $r) {
            $st = (int)$r['status'];
            $orders['total']['count'] = ($orders['total']['count'] ?? 0) + 1;
            $orders['total']['amount'] = round(($orders['total']['amount'] ?? 0) + (float)$r['amount'], 2);
            $key = 'status_'.$st;
            $orders[$key]['count'] = ($orders[$key]['count'] ?? 0) + 1;
            $orders[$key]['amount'] = round(($orders[$key]['amount'] ?? 0) + (float)$r['amount'], 2);
        }

        // 收款口径：paytime 落在当日的有效收款（status 1/2/3，同 reconcile）
        $paidRow = $this->db->table('zy_order')
            ->select('COUNT(*) c, SUM(amount) s', false)
            ->whereIn('status', [self::PAYED, self::SHIPPED, self::COMPLETED])
            ->where('paytime >=', $from)->where('paytime <=', $to)
            ->get()->getRowArray();
        $orders['paid'] = [
            'count' => (int)($paidRow['c'] ?? 0),
            'amount' => round((float)($paidRow['s'] ?? 0), 2),
        ];

        // 退款口径：refund_time 落在当日的退款单
        $refundRow = $this->db->table('zy_order')
            ->select('COUNT(*) c, SUM(amount) s', false)
            ->where('status', self::REFUNDED)
            ->where('refund_time >=', $from)->where('refund_time <=', $to)
            ->get()->getRowArray();
        $orders['refunded'] = [
            'count' => (int)($refundRow['c'] ?? 0),
            'amount' => round((float)($refundRow['s'] ?? 0), 2),
        ];

        // ② 回调日志（以回调落账日为口径）
        $notify = $this->db->table('my_pay_notify_log')
            ->where('inputtime >=', $from)->where('inputtime <=', $to)
            ->select('COUNT(*) c, SUM(amount) s')->get()->getRowArray();

        // ③ 官方 paylog（mid 前缀 my-zybiz_pay_order，成功流水）
        $paylog = $this->db->table('member_paylog')
            ->like('mid', 'my-zybiz_pay_order-', 'after')
            ->where('status', 1)
            ->where('paytime >=', $from)->where('paytime <=', $to)
            ->select('COUNT(*) c, SUM(value) s')->get()->getRowArray();

        // ④ 寄样邮费（zy_lead 口径：当日支付成功 paid_time）
        $feeRows = $this->db->table('zy_lead')
            ->where('pay_status', 2)
            ->where('paid_time >=', $from)->where('paid_time <=', $to)
            ->select('id, name, phone, fee_amount, transaction_id, paid_time')
            ->orderBy('paid_time', 'asc')
            ->get()->getResultArray();
        $fee = [
            'c' => count($feeRows),
            's' => 0,
            'rows' => $feeRows,
        ];
        foreach ($feeRows as $r) {
            $fee['s'] = round($fee['s'] + (float)$r['fee_amount'], 2);
        }

        // ⑤ 官方 paylog 邮费流水（mid 前缀 my-zybiz_lead_fee，成功流水）
        $feePaylog = $this->db->table('member_paylog')
            ->like('mid', 'my-zybiz_lead_fee-', 'after')
            ->where('status', 1)
            ->where('paytime >=', $from)->where('paytime <=', $to)
            ->select('COUNT(*) c, SUM(value) s')->get()->getRowArray();
        $fee['paylog_c'] = (int)($feePaylog['c'] ?? 0);
        $fee['paylog_s'] = abs(round((float)($feePaylog['s'] ?? 0), 2));

        return [$orders, $notify ?: ['c' => 0, 's' => 0], $paylog ?: ['c' => 0, 's' => 0], $rows, $fee];
    }
}
