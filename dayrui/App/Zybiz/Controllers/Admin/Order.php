<?php namespace Phpcmf\Controllers\Admin;

/**
 * 中亿订单管理（T2-09 / ADM-03 + ADM-05）
 *
 * 列表：状态筛选 + 单号/手机号搜索
 * 操作：发货（PAYED→SHIPPED）/ 完成（SHIPPED→COMPLETED）/ 退款标记（PAYED|SHIPPED→REFUNDED）
 * 纠错：编辑（仅业务基本信息，状态不走这里）/ 删除（物理删，成交单回冲画像，待退款单禁止删）
 * 日报：订单/官方流水/回调日志三方对账（ADM-05）
 *
 * 退款资金实际在微信商户后台原路退回，此处仅同步状态留痕。
 */

class Order extends \Phpcmf\Common {

    use Zy_export;

    public function __construct() {
        parent::__construct();
        \Phpcmf\Service::V()->assign([
            'menu' => \Phpcmf\Service::M('auth')->_admin_menu_top([
                'name' => '订单管理',
                'icon' => 'fa fa-file-text-o',
                'tips' => '中亿订单列表与状态流转',
            ]),
            'menu_btn' => \Phpcmf\Service::M('auth')->_admin_menu([
                '订单列表' => ['zybiz/order/index', 'fa fa-file-text-o'],
                '对账日报' => ['zybiz/order/report', 'fa fa-line-chart'],
                '对账核对' => ['zybiz/order/reconcile', 'fa fa-balance-scale'],
            ]),
            'statusName' => \Phpcmf\Service::M('order', 'zybiz')::$statusName,
        ]);
    }

    /** 订单列表 */
    public function index() {

        $input = \Phpcmf\Service::L('input');
        $status = $input->get('status') !== null && $input->get('status') !== '' ? (int)$input->get('status') : null;
        $keyword = trim((string)$input->get('keyword'));

        $db = \Phpcmf\Service::M('order', 'zybiz')->db->table('zy_order');
        if ($status !== null) {
            $db->where('status', $status);
        }
        if ($keyword !== '') {
            // 单号 / 手机号 / 微信交易号 三路模糊
            $db->groupStart()
                ->like('order_sn', $keyword)
                ->orLike('contact_phone', $keyword)
                ->orLike('transaction_id', $keyword)
                ->groupEnd();
        }

        $total = $db->countAllResults(false);
        $page = max(1, (int)$input->get('page'));
        $size = 20;
        $list = $db->orderBy('id', 'desc')->limit($size, ($page - 1) * $size)->get()->getResultArray();

        // 删除确认弹窗用标记：是否计入会员画像 / 是否有支付记录 / 是否待退款
        foreach ($list as &$r) {
            $st = (int)$r['status'];
            $counted = in_array($st, [1, 2, 3], true);
            $r['is_counted'] = $counted ? 1 : 0;
            $r['is_refund_pending'] = ($st === 5 && (int)$r['refund_pending'] === 1) ? 1 : 0;
            $r['has_pay'] = ($counted || (int)$r['pay_id'] > 0 || (string)$r['transaction_id'] !== '') ? 1 : 0;
        }
        unset($r);

        // 各状态数量（Tab 徽标）
        $statusCount = [];
        foreach (\Phpcmf\Service::M('order', 'zybiz')->db->table('zy_order')->select('status, COUNT(*) c')->groupBy('status')->get()->getResultArray() as $r) {
            $statusCount[(int)$r['status']] = (int)$r['c'];
        }

        \Phpcmf\Service::V()->assign([
            'list' => $list,
            'total' => $total,
            'mypages' => \Phpcmf\Service::L('input')->table_page(
                dr_url('zybiz/order/index', ['status' => $status, 'keyword' => $keyword]),
                $total,
                ['curpage' => $page, 'pagesize' => $size],
                $size
            ),
            'status' => $status,
            'keyword' => $keyword,
            'statusCount' => $statusCount,
        ]);
        \Phpcmf\Service::V()->display('order_list.html');
    }

    /** 发货（iframe 表单） */
    public function ship() {

        $id = (int)\Phpcmf\Service::L('input')->get('id');

        if (IS_AJAX_POST) {
            $post = \Phpcmf\Service::L('input')->post('data');
            $rt = \Phpcmf\Service::M('order', 'zybiz')->ship($id, $post['company'] ?? '', $post['ship_no'] ?? '');
            $this->_json((int)$rt[0], $rt[1]);
        }

        $order = \Phpcmf\Service::M('order', 'zybiz')->find_by_id($id);
        if (!$order || (int)$order['status'] !== 1) {
            $this->_json(0, '订单不存在或不是「已支付」状态');
        }
        \Phpcmf\Service::V()->assign([
            'order' => $order,
        ]);
        \Phpcmf\Service::V()->display('order_ship.html');
    }

    /** 完成 */
    public function finish() {
        $id = (int)\Phpcmf\Service::L('input')->post('id');
        $rt = \Phpcmf\Service::M('order', 'zybiz')->finish($id);
        $this->_json((int)$rt[0], $rt[1]);
    }

    /** 退款标记（B-03：备注+操作人一并落库留痕） */
    public function refund() {
        $id = (int)\Phpcmf\Service::L('input')->post('id');
        $rt = \Phpcmf\Service::M('order', 'zybiz')->refund(
            $id,
            (string)\Phpcmf\Service::L('input')->post('note'),
            (string)($this->member['username'] ?? '')
        );
        $this->_json((int)$rt[0], $rt[1]);
    }

    /** 编辑订单（iframe 表单：仅业务基本信息，状态仍走发货/完成/退款按钮） */
    public function edit() {

        $M = \Phpcmf\Service::M('order', 'zybiz');

        if (IS_AJAX_POST) {
            $post = \Phpcmf\Service::L('input')->post('data');
            $rt = $M->admin_edit(
                (int)\Phpcmf\Service::L('input')->post('id'),
                is_array($post) ? $post : [],
                (string)($this->member['username'] ?? '')
            );
            $this->_json((int)$rt[0], $rt[1]);
        }

        $order = $M->find_by_id((int)\Phpcmf\Service::L('input')->get('id'));
        if (!$order) {
            $this->_json(0, '订单不存在');
        }
        \Phpcmf\Service::V()->assign([
            'order' => $order,
            'statusName' => $M::$statusName,
        ]);
        \Phpcmf\Service::V()->display('order_edit.html');
    }

    /** 删除订单（物理删除；已支付/发货/完成单同步回冲画像；待退款单禁止删除） */
    public function delete() {
        $rt = \Phpcmf\Service::M('order', 'zybiz')->admin_remove(
            (int)\Phpcmf\Service::L('input')->post('id'),
            (string)($this->member['username'] ?? '')
        );
        $this->_json((int)$rt[0], $rt[1]);
    }

    /**
     * 订单详情（iframe 只读）：整单完整留痕——基础/支付/物流/退款留痕/幂等凭据
     * 含官方流水（member_paylog）回执原文，列表页不展示的字段都在这里看
     */
    public function detail() {

        $id = (int)\Phpcmf\Service::L('input')->get('id');
        $M = \Phpcmf\Service::M('order', 'zybiz');
        $order = $M->find_by_id($id);
        if (!$order) {
            $this->_json(0, '订单不存在');
        }

        // 关联官方流水回执（pay_id → member_paylog），result 为支付网关回执原文
        $paylog = [];
        if ((int)$order['pay_id']) {
            $paylog = $M->db->table('member_paylog')
                ->where('id', (int)$order['pay_id'])
                ->get()->getRowArray() ?: [];
        }

        // 下单会员信息（展示用户名，uid 是内部字段不直接露出）
        $member = [];
        if ((int)$order['uid']) {
            $member = $M->db->table('member')
                ->select('id,username,name,phone')
                ->where('id', (int)$order['uid'])
                ->get()->getRowArray() ?: [];
        }

        \Phpcmf\Service::V()->assign([
            'order' => $order,
            'paylog' => $paylog,
            'member' => $member,
            'statusName' => $M::$statusName,
        ]);
        \Phpcmf\Service::V()->display('order_detail.html');
    }

    /** 对账日报（ADM-05） */
    public function report() {

        $day = (string)\Phpcmf\Service::L('input')->get('day');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
            $day = date('Y-m-d');
        }

        list($orders, $notify, $paylog, $rows, $fee) = \Phpcmf\Service::M('order', 'zybiz')->report_day($day);

        // 三方核对：有效收款订单 + 寄样邮费 vs 官方成功流水（订单+邮费）vs 回调日志
        $paidAmount = $orders['paid']['amount'] ?? 0;
        $paylogAmount = abs(round((float)($paylog['s'] ?? 0), 2));
        $notifyAmount = round((float)($notify['s'] ?? 0), 2);
        $feeAmount = round((float)($fee['s'] ?? 0), 2);
        $feePaylogAmount = round((float)($fee['paylog_s'] ?? 0), 2);
        $totalAmount = round($paidAmount + $feeAmount, 2);
        $totalPaylog = round($paylogAmount + $feePaylogAmount, 2);
        $diff = round($totalAmount - $totalPaylog, 2);
        // 笔数合计在 PHP 侧算好——模板编译器不支持 (a ?? 0) + b 这类混合表达式，会原样输出
        $paylogCount = (int)($paylog['c'] ?? 0) + (int)($fee['paylog_c'] ?? 0);

        \Phpcmf\Service::V()->assign([
            'day' => $day,
            'orders' => $orders,
            'notify' => $notify,
            'paylog' => $paylog,
            'rows' => $rows,
            'fee' => $fee,
            'paidAmount' => $paidAmount,
            'paylogAmount' => $paylogAmount,
            'notifyAmount' => $notifyAmount,
            'feeAmount' => $feeAmount,
            'feePaylogAmount' => $feePaylogAmount,
            'totalAmount' => $totalAmount,
            'totalPaylog' => $totalPaylog,
            'paylogCount' => $paylogCount,
            'diff' => $diff,
        ]);
        \Phpcmf\Service::V()->display('order_report.html');
    }

    /**
     * 对账核对（F-2 生产入口之一）：管理员手动跑任意日期，口径与 reconcile() / cron 一致
     */
    public function reconcile() {

        $day = (string)\Phpcmf\Service::L('input')->get('day');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
            $day = date('Y-m-d', SYS_TIME - 3600 * 24); // 默认昨日
        }
        $r = \Phpcmf\Service::M('pay_lib', 'zybiz')->reconcile($day);
        $r['diff_txt'] = round((float)$r['diff'], 2);
        $r['has_diff'] = abs((float)$r['diff']) > 0.01;

        \Phpcmf\Service::V()->assign([
            'r' => $r,
            'meta_title' => '对账核对',
        ]);
        \Phpcmf\Service::V()->display('order_reconcile.html');
    }

    /**
     * 订单导出 CSV（F-11）：沿用列表筛选条件，手机号脱敏，限频
     * 导出文件不含退款操作人/备注等内部留痕字段，手机号中间四位掩码
     */
    public function export() {

        $this->_export_limit('order');

        $input = \Phpcmf\Service::L('input');
        $status = $input->get('status') !== null && $input->get('status') !== '' ? (int)$input->get('status') : null;
        $keyword = trim((string)$input->get('keyword'));

        $M = \Phpcmf\Service::M('order', 'zybiz');
        $db = $M->db->table('zy_order');
        if ($status !== null) {
            $db->where('status', $status);
        }
        if ($keyword !== '') {
            $db->groupStart()
                ->like('order_sn', $keyword)
                ->orLike('contact_phone', $keyword)
                ->orLike('transaction_id', $keyword)
                ->groupEnd();
        }
        $rows = $db->orderBy('id', 'desc')->limit(5000)->get()->getResultArray();

        $statusName = $M::$statusName;
        $typeName = ['product' => '标准品直购', 'sample_freight' => '寄样运费'];
        $list = [];
        foreach ($rows as $t) {
            $list[] = [
                $t['order_sn'],
                $statusName[(int)$t['status']] ?? (string)$t['status'],
                $typeName[$t['type']] ?? $t['type'],
                $t['title'],
                (int)$t['num'],
                number_format((float)$t['amount'], 2, '.', ''),
                $t['contact_name'],
                $this->_mask_phone($t['contact_phone']),
                $t['ship_company'],
                $t['ship_no'],
                $t['transaction_id'],
                $t['inputtime'] ? dr_date($t['inputtime'], 'Y-m-d H:i:s') : '',
                $t['paytime'] ? dr_date($t['paytime'], 'Y-m-d H:i:s') : '',
            ];
        }
        $this->_csv_download('zy_orders_'.date('Ymd_His').'.csv', [
            '订单号', '状态', '类型', '商品', '数量', '金额', '联系人', '手机号',
            '物流公司', '物流单号', '微信交易号', '下单时间', '支付时间',
        ], $list);
    }
}
