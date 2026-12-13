<?php namespace Phpcmf\Controllers\Admin;

/**
 * 客户档案 / 会员画像（T3 / FR-MEMBER）
 *
 * 列表：分层筛选（活跃成交/沉睡客户/潜在客户/新档案）+ 手机号/姓名搜索
 * 详情：iframe（基本信息 + 动态标签 + 订单历史 + 咨询历史）
 * 分层规则见 Models/Member_ext.php calc_layer()；labels 展示层实时计算不落库
 */

class Admin_member_ext extends \Phpcmf\Common {

    public function __construct() {
        parent::__construct();
        \Phpcmf\Service::V()->assign([
            'menu' => \Phpcmf\Service::M('auth')->_admin_menu_top([
                'name' => '客户档案',
                'icon' => 'fa fa-users',
                'tips' => '会员画像：订单与咨询统一视角',
            ]),
            'menu_btn' => \Phpcmf\Service::M('auth')->_admin_menu([
                '客户列表' => ['zybiz/admin_member_ext/index', 'fa fa-users'],
            ]),
        ]);
    }

    /** 分层定义（筛选 Tab） */
    private function layers() {
        return ['活跃成交', '沉睡客户', '潜在客户', '新档案'];
    }

    /** 客户档案列表 */
    public function index() {

        $input = \Phpcmf\Service::L('input');
        $layer = (string)$input->get('layer');
        $keyword = trim((string)$input->get('keyword'));

        $M = \Phpcmf\Service::M('member_ext', 'zybiz');

        // 全量动态分层（客户量级小；分层规则含 90 天时间窗，SQL 层无法表达）
        $all = $M->db->table('zy_member_ext');
        if ($keyword !== '') {
            $all->groupStart()
                ->like('phone', $keyword)
                ->orLike('name', $keyword)
                ->groupEnd();
        }
        $all = $all->orderBy('updatetime', 'desc')->get()->getResultArray();

        $layerCount = [];
        $rows = [];
        foreach ($all as $r) {
            $ly = $M->calc_layer($r);
            $r['rfm_layer'] = $ly;
            $layerCount[$ly] = ($layerCount[$ly] ?? 0) + 1;
            if ($layer === '' || $layer === $ly) {
                $rows[] = $r;
            }
        }

        // 手动分页
        $total = count($rows);
        $page = max(1, (int)$input->get('page'));
        $size = 20;
        $list = array_slice($rows, ($page - 1) * $size, $size);

        \Phpcmf\Service::V()->assign([
            'list' => $list,
            'total' => $total,
            'mypages' => \Phpcmf\Service::L('input')->table_page(
                dr_url('zybiz/admin_member_ext/index', ['layer' => $layer, 'keyword' => $keyword]),
                $total,
                ['curpage' => max(1, (int)$input->get('page')), 'pagesize' => 20],
                20
            ),
            'layer' => $layer,
            'keyword' => $keyword,
            'layers' => $this->layers(),
            'layerCount' => $layerCount,
        ]);
        \Phpcmf\Service::V()->display('member_list.html');
    }

    /** 客户详情（iframe） */
    public function detail() {

        $phone = dr_safe_replace((string)\Phpcmf\Service::L('input')->get('phone'));
        $data = \Phpcmf\Service::M('member_ext', 'zybiz')->detail($phone);
        if (!$data) {
            $this->_json(0, '客户档案不存在');
        }

        \Phpcmf\Service::V()->assign([
            'ext' => $data['ext'],
            'layer' => $data['layer'],
            'labels' => $data['labels'],
            'orders' => $data['orders'],
            'leads' => $data['leads'],
            'followName' => \Phpcmf\Service::M('lead', 'zybiz')::$followName,
            'typeName' => \Phpcmf\Service::M('lead', 'zybiz')::$typeName,
        ]);
        \Phpcmf\Service::V()->display('member_detail.html');
    }
}
