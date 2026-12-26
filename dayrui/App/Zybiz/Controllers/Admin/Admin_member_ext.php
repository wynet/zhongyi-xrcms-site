<?php namespace Phpcmf\Controllers\Admin;

/**
 * 客户档案 / 会员画像（T3 / FR-MEMBER）
 *
 * 列表：分层筛选（活跃成交/沉睡客户/潜在客户/新档案）+ 手机号/姓名搜索
 * 详情：iframe（基本信息 + 动态标签 + 订单历史 + 咨询历史）
 * 编辑：iframe 表单（仅姓名 + 来源；手机号/计数只读）
 * 删除：仅删画像汇总行（订单/咨询/地址簿业务数据不动；同号再活动会重新建档）
 * 分层规则见 Models/Member_ext.php calc_layer()；labels 展示层实时计算不落库
 *
 * O-02：分层筛选已下推 SQL（90 天时间窗用时间戳表达式表达），
 *       LIMIT 分页 + COUNT 单独查，不再全表捞取 PHP array_slice；
 *       仅当前页 20 行仍走 calc_layer() 动态取分层（展示层口径与规则单一来源）
 * F-12：名单导出 CSV（按当前分层/关键词筛选，手机号脱敏）
 */

class Admin_member_ext extends \Phpcmf\Common {

    use Zy_export;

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

    /**
     * 分层 SQL 条件（O-02）——须与 Models/Member_ext::calc_layer() 规则保持同步，
     * calc_layer() 改窗口天数/规则时这里同步改
     */
    private function _layer_where($b, $layer, $t90) {
        switch ($layer) {
            case '活跃成交':
                $b->where('order_count >', 0)->where('last_order_time >=', $t90);
                break;
            case '沉睡客户':
                $b->where('order_count >', 0)->where('last_order_time <', $t90);
                break;
            case '潜在客户':
                $b->where('order_count', 0)->where('form_count >', 0);
                break;
            case '新档案':
                $b->where('order_count', 0)->where('form_count', 0);
                break;
        }
        return $b;
    }

    /** O-02：带筛选的查询构建（COUNT 与取数各建一次，避免复用同一 builder 状态被污染） */
    private function _build_query($layer, $keyword, $source = '') {
        $b = \Phpcmf\Service::M('member_ext', 'zybiz')->db->table('zy_member_ext');
        if ($layer !== '') {
            $this->_layer_where($b, $layer, SYS_TIME - 86400 * 90);
        }
        if ($keyword !== '') {
            $b->groupStart()
                ->like('phone', $keyword)
                ->orLike('name', $keyword)
                ->groupEnd();
        }
        if ($source !== '') {
            $b->where('source', $source);
        }
        return $b;
    }

    /** O-02：四个分层计数一条 SQL（SUM 布尔表达式），口径同 _layer_where + calc_layer */
    private function _layer_counts($keyword, $source = '') {
        $t90 = SYS_TIME - 86400 * 90;
        $b = $this->_build_query('', $keyword, $source);
        $r = $b->select('
            SUM(order_count > 0 AND last_order_time >= '.$t90.') a,
            SUM(order_count > 0 AND last_order_time < '.$t90.') b,
            SUM(order_count = 0 AND form_count > 0) c,
            SUM(order_count = 0 AND form_count = 0) d', false)
            ->get()->getRowArray();
        return [
            '活跃成交' => (int)($r['a'] ?? 0),
            '沉睡客户' => (int)($r['b'] ?? 0),
            '潜在客户' => (int)($r['c'] ?? 0),
            '新档案' => (int)($r['d'] ?? 0),
        ];
    }

    /** 客户档案列表（O-02：SQL 分页；支持渠道来源筛选 mp/h5/pc） */
    public function index() {

        $input = \Phpcmf\Service::L('input');
        $layer = (string)$input->get('layer');
        $keyword = trim((string)$input->get('keyword'));
        $source = (string)$input->get('source');
        // 分层参数白名单，非法值按全部处理
        if ($layer !== '' && !in_array($layer, $this->layers(), true)) {
            $layer = '';
        }
        if (!in_array($source, ['mp', 'h5', 'pc'], true)) {
            $source = '';
        }

        $M = \Phpcmf\Service::M('member_ext', 'zybiz');
        $page = max(1, (int)$input->get('page'));
        $size = 20;

        $total = $this->_build_query($layer, $keyword, $source)->countAllResults();
        $list = $this->_build_query($layer, $keyword, $source)
            ->orderBy('updatetime', 'desc')
            ->limit($size, ($page - 1) * $size)
            ->get()->getResultArray();

        // 仅当前页走动态分层（展示层口径），不再全表计算
        foreach ($list as &$r) {
            $r['rfm_layer'] = $layer !== '' ? $layer : $M->calc_layer($r);
        }
        unset($r);

        \Phpcmf\Service::V()->assign([
            'list' => $list,
            'total' => $total,
            'mypages' => \Phpcmf\Service::L('input')->table_page(
                dr_url('zybiz/admin_member_ext/index', ['layer' => $layer, 'keyword' => $keyword, 'source' => $source]),
                $total,
                ['curpage' => $page, 'pagesize' => $size],
                $size
            ),
            'layer' => $layer,
            'keyword' => $keyword,
            'source' => $source,
            'layers' => $this->layers(),
            'layerCount' => $this->_layer_counts($keyword, $source),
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

    /** 编辑客户档案（iframe 表单：仅姓名 + 来源；手机号/计数只读） */
    public function edit() {

        $M = \Phpcmf\Service::M('member_ext', 'zybiz');

        if (IS_AJAX_POST) {
            $post = \Phpcmf\Service::L('input')->post('data');
            $rt = $M->admin_edit((int)\Phpcmf\Service::L('input')->post('id'), [
                'name' => (string)($post['name'] ?? ''),
                'source' => (string)($post['source'] ?? ''),
            ]);
            $this->_json((int)$rt[0], $rt[1]);
        }

        $ext = $M->by_id((int)\Phpcmf\Service::L('input')->get('id'));
        if (!$ext) {
            $this->_json(0, '客户档案不存在');
        }
        \Phpcmf\Service::V()->assign(['ext' => $ext]);
        \Phpcmf\Service::V()->display('member_edit.html');
    }

    /** 删除客户档案（仅删画像行；订单/咨询/地址簿业务数据不动） */
    public function delete() {
        $rt = \Phpcmf\Service::M('member_ext', 'zybiz')->remove(
            (int)\Phpcmf\Service::L('input')->post('id')
        );
        $this->_json((int)$rt[0], $rt[1]);
    }

    /**
     * 名单导出 CSV（F-12）：按当前分层/关键词筛选，手机号脱敏，限频
     * 业务员拿"高价值客户名单"用，不含 device_id / labels 等内部字段
     */
    public function export() {

        $this->_export_limit('member');

        $input = \Phpcmf\Service::L('input');
        $layer = (string)$input->get('layer');
        $keyword = trim((string)$input->get('keyword'));
        if ($layer !== '' && !in_array($layer, $this->layers(), true)) {
            $layer = '';
        }

        $M = \Phpcmf\Service::M('member_ext', 'zybiz');
        $rows = $this->_build_query($layer, $keyword)
            ->orderBy('updatetime', 'desc')
            ->limit(5000)
            ->get()->getResultArray();

        $list = [];
        foreach ($rows as $t) {
            $list[] = [
                $t['name'],
                $this->_mask_phone($t['phone']),
                $layer !== '' ? $layer : $M->calc_layer($t),
                (int)$t['order_count'],
                number_format((float)$t['total_amount'], 2, '.', ''),
                $t['last_order_time'] ? dr_date($t['last_order_time'], 'Y-m-d') : '',
                (int)$t['form_count'],
                $t['last_form_time'] ? dr_date($t['last_form_time'], 'Y-m-d') : '',
                dr_date($t['inputtime'], 'Y-m-d'),
            ];
        }
        $this->_csv_download('zy_members_'.date('Ymd_His').'.csv', [
            '姓名', '手机号', '分层', '下单次数', '累计金额', '最近下单', '咨询次数', '最近咨询', '建档时间',
        ], $list);
    }
}
