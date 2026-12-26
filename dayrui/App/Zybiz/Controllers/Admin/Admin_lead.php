<?php namespace Phpcmf\Controllers\Admin;

/**
 * 线索管理（T2-09 ADM-02 / T2-07 FR-FORM-04）
 * 列表：跟进状态 Tab + 类型筛选 + 手机号/姓名搜索
 * 操作：跟进状态流转（待跟进/已联系/已寄样/已成交/无效）+ 备注
 */

class Admin_lead extends \Phpcmf\Common {

    use Zy_export;

    public function __construct() {
        parent::__construct();
        \Phpcmf\Service::V()->assign([
            'menu' => \Phpcmf\Service::M('auth')->_admin_menu_top([
                'name' => '客户咨询管理',
                'icon' => 'fa fa-handshake-o',
                'tips' => '寄样/报价表单咨询跟进',
            ]),
            'menu_btn' => \Phpcmf\Service::M('auth')->_admin_menu([
                '咨询记录' => ['zybiz/admin_lead/index', 'fa fa-handshake-o'],
            ]),
            'followName' => \Phpcmf\Service::M('lead', 'zybiz')::$followName,
            'typeName' => \Phpcmf\Service::M('lead', 'zybiz')::$typeName,
        ]);
    }

    public function index() {

        $input = \Phpcmf\Service::L('input');
        $status = $input->get('status') !== null && $input->get('status') !== '' ? (int)$input->get('status') : null;
        $type = (string)$input->get('type');
        $keyword = trim((string)$input->get('keyword'));

        $M = \Phpcmf\Service::M('lead', 'zybiz');
        $db = $M->db->table('zy_lead');
        if ($status !== null) {
            $db->where('follow_status', $status);
        }
        if ($type === 'sample' || $type === 'quote') {
            $db->where('type', $type);
        }
        if ($keyword !== '') {
            $db->groupStart()
                ->like('phone', $keyword)
                ->orLike('name', $keyword)
                ->orLike('product_model', $keyword)
                ->groupEnd();
        }

        $total = $db->countAllResults(false);
        $page = max(1, (int)$input->get('page'));
        $size = 20;
        $list = $db->orderBy('id', 'desc')->limit($size, ($page - 1) * $size)->get()->getResultArray();

        // 通知失败待重试数
        $notifyFail = $M->db->table('zy_notify_log')->where('status', 0)->countAllResults();

        // O-01：批量取客户档案（替代模板逐行 by_phone 的 N+1 查询）
        $extMap = [];
        $extPhones = array_values(array_unique(array_filter(array_column($list, 'phone'))));
        if ($extPhones) {
            foreach ($M->db->table('zy_member_ext')->whereIn('phone', $extPhones)->get()->getResultArray() as $e) {
                $extMap[$e['phone']] = $e;
            }
        }

        $statusCount = [];
        foreach ($M->db->table('zy_lead')->select('follow_status, COUNT(*) c')->groupBy('follow_status')->get()->getResultArray() as $r) {
            $statusCount[(int)$r['follow_status']] = (int)$r['c'];
        }

        \Phpcmf\Service::V()->assign([
            'list' => $list,
            'total' => $total,
            'mypages' => \Phpcmf\Service::L('input')->table_page(
                dr_url('zybiz/admin_lead/index', ['status' => $status, 'type' => $type, 'keyword' => $keyword]),
                $total,
                ['curpage' => $page, 'pagesize' => $size],
                $size
            ),
            'status' => $status,
            'type' => $type,
            'keyword' => $keyword,
            'statusCount' => $statusCount,
            'notifyFail' => $notifyFail,
            'extMap' => $extMap,
        ]);
        \Phpcmf\Service::V()->display('lead_list.html');
    }

    /** 跟进（iframe 表单：状态 + 备注） */
    public function follow() {

        $id = (int)\Phpcmf\Service::L('input')->get('id');

        if (IS_AJAX_POST) {
            $post = \Phpcmf\Service::L('input')->post('data');
            $rt = \Phpcmf\Service::M('lead', 'zybiz')->follow(
                $id,
                (int)($post['follow_status'] ?? 0),
                (string)($post['follow_note'] ?? ''),
                $post['fee_amount'] ?? null
            );
            $this->_json((int)$rt[0], $rt[1]);
        }

        $lead = \Phpcmf\Service::M('lead', 'zybiz')->find_by_id($id);
        if (!$lead) {
            $this->_json(0, '咨询记录不存在');
        }
        \Phpcmf\Service::V()->assign([
            'lead' => $lead,
            'prodCount' => \Phpcmf\Service::M('lead', 'zybiz')->product_count((string)$lead['product_model']),
        ]);
        \Phpcmf\Service::V()->display('lead_follow.html');
    }

    /** 重试通知 */
    public function retry_notify() {
        $id = (int)\Phpcmf\Service::L('input')->post('id');
        $rt = \Phpcmf\Service::M('lead', 'zybiz')->retry_notify($id);
        $this->_json((int)$rt[0], $rt[1]);
    }

    /**
     * 线索导出 CSV（F-11）：沿用列表筛选条件，手机号脱敏，限频
     * 业务员跟进名单用，不含 ip / 来源页等内部归因字段
     */
    public function export() {

        $this->_export_limit('lead');

        $input = \Phpcmf\Service::L('input');
        $status = $input->get('status') !== null && $input->get('status') !== '' ? (int)$input->get('status') : null;
        $type = (string)$input->get('type');
        $keyword = trim((string)$input->get('keyword'));

        $M = \Phpcmf\Service::M('lead', 'zybiz');
        $db = $M->db->table('zy_lead');
        if ($status !== null) {
            $db->where('follow_status', $status);
        }
        if ($type === 'sample' || $type === 'quote') {
            $db->where('type', $type);
        }
        if ($keyword !== '') {
            $db->groupStart()
                ->like('phone', $keyword)
                ->orLike('name', $keyword)
                ->orLike('product_model', $keyword)
                ->groupEnd();
        }
        $rows = $db->orderBy('id', 'desc')->limit(5000)->get()->getResultArray();

        $payName = [0 => '无需支付', 1 => '待付邮费', 2 => '已付邮费'];
        $list = [];
        foreach ($rows as $t) {
            $list[] = [
                $M::$typeName[$t['type']] ?? $t['type'],
                $t['name'],
                $this->_mask_phone($t['phone']),
                $t['product_model'],
                $t['note'],
                $M::$followName[(int)$t['follow_status']] ?? (string)$t['follow_status'],
                $t['follow_note'],
                number_format((float)$t['fee_amount'], 2, '.', ''),
                $payName[(int)$t['pay_status']] ?? (string)$t['pay_status'],
                $t['inputtime'] ? dr_date($t['inputtime'], 'Y-m-d H:i:s') : '',
            ];
        }
        $this->_csv_download('zy_leads_'.date('Ymd_His').'.csv', [
            '类型', '联系人', '手机号', '需求产品', '需求备注', '跟进状态', '跟进备注',
            '邮费金额', '邮费状态', '提交时间',
        ], $list);
    }
}
