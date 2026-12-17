<?php namespace Phpcmf\Controllers\Admin;

/**
 * 中亿订单管理（T2-09 / ADM-03 + ADM-05）
 *
 * 列表：状态筛选 + 单号/手机号搜索
 * 操作：发货（PAYED→SHIPPED）/ 完成（SHIPPED→COMPLETED）/ 退款标记（PAYED|SHIPPED→REFUNDED）
 * 日报：订单/官方流水/回调日志三方对账（ADM-05）
 *
 * 退款资金实际在微信商户后台原路退回，此处仅同步状态留痕。
 */

class Order extends \Phpcmf\Common {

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
}
