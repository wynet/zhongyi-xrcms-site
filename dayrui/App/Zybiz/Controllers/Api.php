<?php namespace Phpcmf\Controllers;

/**
 * 小程序/官网 API 统一入口（P0：8 个只读/表单接口）
 *
 * 入口：index.php?s=zybiz&c=api&m=dispatch&action=<action>
 *   GET  action=product/list|product/detail|faq/list|download/list|order/status|order/list|member/profile
 *   POST action=form/submit
 *
 * 鉴权：
 *   app_token  请求头 X-API-Token（所有接口第一步，失败 40001）
 *   user_token 请求头 Authorization: Bearer <token>（user 接口必带，失败 40002）
 *
 * 契约：《小程序接口与架构文档-2026-12-24.md》+《小程序接口文档-P0-2026-12-24.md》
 * 响应：{code, msg, data, traceId}，code=0 成功（勿用基类 _json，其 code 语义为 1=成功）
 *
 * 合规红线：
 *   - payable=0 的产品一律不下发 price（服务端白名单过滤）
 *   - 会员完整手机号任何接口不下发，仅脱敏 138****0000
 *   - 业务规则复用现有 Model（Lead::submit 等），本控制器只做鉴权/参数/响应
 */

class Api extends \Phpcmf\Common {

    /** traceId（联调排障必带） */
    private $traceId = '';

    /** action 白名单：action => [方法, 鉴权(app|user)] */
    private $map = [
        'product/list'   => ['get', 'app'],
        'product/detail' => ['get', 'app'],
        'faq/list'       => ['get', 'app'],
        'download/list'  => ['get', 'app'],
        'form/submit'    => ['post', 'user'],
        'order/status'   => ['get', 'user'],
        'order/list'     => ['get', 'user'],
        'member/profile' => ['get', 'user'],
    ];

    /** 当前登录的小程序用户（_auth_user 成功后填充） */
    private $mpUser = null;

    private $apiDb = null;

    /** 控制器无 $this->db（属 Model 基类），API 层经 _load_db 取连接 */
    private function _db() {
        if ($this->apiDb === null) {
            list($this->apiDb, ) = \Frame\Model::_load_db();
        }
        return $this->apiDb;
    }

    /**
     * 统一分发入口
     */
    public function dispatch() {

        $input = \Phpcmf\Service::L('input');
        $action = dr_safe_replace((string)$input->get('action'));
        $this->traceId = date('Ymd').'-'.substr(sha1(uniqid('', true)), 0, 12);

        if (!isset($this->map[$action])) {
            $this->_out(40400, '未知的接口 action，请对照接口文档');
        }
        list($method, $auth) = $this->map[$action];

        if ($method === 'post' && !IS_POST) {
            $this->_out(50001, '请求方式不正确，该接口要求 POST');
        }
        if ($method === 'get' && IS_POST) {
            $this->_out(50001, '请求方式不正确，该接口要求 GET');
        }

        // 先 app_token 后 user_token（先鉴权后幂等）
        $this->_auth_app();
        if ($auth === 'user') {
            $this->_auth_user();
        }

        // 分发到私有方法（异常统一 50003，IS_DEV 下带错误详情便于联调）
        try {
            $fn = '_api_'.str_replace('/', '_', $action);
            $this->$fn();
        } catch (\Throwable $e) {
            $msg = '服务内部错误';
            if (IS_DEV) {
                $msg .= ': '.$e->getMessage().' @ '.$e->getFile().':'.$e->getLine();
            }
            log_message('error', 'Zybiz API 异常 action='.$action.' : '.$e->getMessage());
            $this->_out(50003, $msg);
        }
    }

    // ==================== 契约输出 ====================

    /** 统一响应（code=0 成功），不用基类 _json（其语义为 1=成功） */
    private function _out($code, $msg = 'ok', $data = []) {
        header('Content-type: application/json; charset=utf-8');
        echo json_encode([
            'code' => (int)$code,
            'msg' => (string)$msg,
            'data' => $data ? $data : new \stdClass(), // 失败/空时输出 {} 保持对象类型
            'traceId' => $this->traceId,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // ==================== 鉴权 ====================

    /**
     * 密钥配置，读取优先级：
     *   1) 后台「业务 → 接口 → API 参数配置」（Service::M('app')->get_config，
     *      生产环境主配置入口，后台改值即轮换）
     *   2) WEBPATH.config/zy_api.php（线下应急覆盖文件，可选）
     *   3) App 默认 Config/api.php（开发默认值兜底）
     * 后台非空字段覆盖文件值；注意不可用 config/api.php——该文件名被迅睿
     * 框架占用为「访问检测」文件。
     */
    private function _config() {
        static $cfg = null;
        if ($cfg === null) {
            // 开发默认 → 线下文件覆盖
            $prod = WEBPATH.'config/zy_api.php';
            $cfg = is_file($prod) ? require $prod : require APPPATH.'Config/api.php';
            if (!is_array($cfg)) {
                $cfg = [];
            }
            // 后台配置覆盖（非空才生效，避免后台清空某端密钥时误回退）
            $saved = \Phpcmf\Service::M('app')->get_config('zybiz');
            if (is_array($saved['api'] ?? null)) {
                foreach ($saved['api'] as $group => $vals) {
                    if ($group === 'user_token_days') {
                        if ((int)$vals > 0) {
                            $cfg['user_token_days'] = (int)$vals;
                        }
                        continue;
                    }
                    if (!is_array($vals)) {
                        continue;
                    }
                    foreach ($vals as $k => $v) {
                        if ((string)$v !== '') {
                            $cfg[$group][$k] = $v;
                        }
                    }
                }
            }
        }
        return $cfg;
    }

    /** user_token 有效期（天），后台可配，默认 7 */
    private function _token_days() {
        $cfg = $this->_config();
        $d = (int)($cfg['user_token_days'] ?? 7);
        return $d > 0 ? $d : 7;
    }

    /** app_token 校验（任一端密钥有效即通过，端细分由密钥本身隔离） */
    private function _auth_app() {

        $token = (string)($_SERVER['HTTP_X_API_TOKEN'] ?? '');
        if ($token === '') {
            $this->_out(40001, '缺少 X-API-Token 请求头');
        }
        $cfg = $this->_config();
        $valid = [];
        foreach (['mp', 'web', 'admin'] as $end) {
            if (!empty($cfg[$end]['app_token'])) {
                $valid[] = (string)$cfg[$end]['app_token'];
            }
        }
        if (!in_array($token, $valid, true)) {
            $this->_out(40001, 'X-API-Token 无效');
        }
    }

    /** user_token 校验：Bearer token → dr_zy_mp_user，7 天滑动续期 */
    private function _auth_user() {

        $auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
        if (stripos($auth, 'bearer ') !== 0) {
            $this->_out(40002, '缺少 Authorization: Bearer user_token');
        }
        $token = trim(substr($auth, 7));
        if ($token === '') {
            $this->_out(40002, 'user_token 为空');
        }

        $row = \Phpcmf\Service::M('mp_user', 'zybiz')->find_by_token($token);
        if (!$row || (int)$row['token_expire'] < SYS_TIME) {
            $this->_out(40002, 'user_token 无效或已过期');
        }

        // 滑动续期：剩余不足有效期时顺延（天数后台可配）
        \Phpcmf\Service::M('mp_user', 'zybiz')->renew_if_needed($row, $this->_token_days() * 86400);

        // 补充会员手机号（订单按 contact_phone 归并匹配用）
        if ((int)($row['member_id'] ?? 0) > 0) {
            $ext = $this->_db()->table('zy_member_ext')->where('member_id', (int)$row['member_id'])->get()->getRowArray();
            $row['phone'] = (string)($ext['phone'] ?? '');
        } else {
            $row['phone'] = '';
        }

        $this->mpUser = $row;
    }

    // ==================== 分页与限流 ====================

    /** 解析分页参数（pageSize 上限 50，超限静默截断） */
    private function _page(&$page, &$pageSize) {
        $input = \Phpcmf\Service::L('input');
        $page = max(1, (int)$input->get('page'));
        $pageSize = (int)$input->get('pageSize');
        if ($pageSize < 1) {
            $pageSize = 20;
        }
        if ($pageSize > 50) {
            $pageSize = 50;
        }
    }

    /** 文件计数限流（同 Order::_rate_limit 思路），超限直接 50002 */
    private function _rate_limit($key, $max, $window) {

        $dir = ROOTPATH.'cache/zy_rate/';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $file = $dir.$key.'_'.md5($ip).'.tmp';
        $now = SYS_TIME;
        $hits = [];
        if (is_file($file)) {
            $hits = @unserialize((string)@file_get_contents($file));
            if (!is_array($hits)) {
                $hits = [];
            }
        }
        $hits = array_values(array_filter($hits, function ($t) use ($now, $window) {
            return $t > $now - $window;
        }));
        if (count($hits) >= $max) {
            $this->_out(50002, '请求过于频繁，请稍后再试');
        }
        $hits[] = $now;
        @file_put_contents($file, serialize($hits));
    }

    // ==================== API-01 产品列表 ====================

    private function _api_product_list() {

        $input = \Phpcmf\Service::L('input');
        $this->_page($page, $pageSize);

        // catid：支持父栏目展开子栏目（如 213 → 217/218/219）
        $catid = (int)$input->get('catid');
        $catids = [];
        if ($catid > 0) {
            $catids[] = $catid;
            $subs = $this->_db()->table(SITE_ID.'_share_category')->where('pid', $catid)->get()->getResultArray();
            foreach ($subs as $s) {
                $catids[] = (int)$s['id'];
            }
        }

        // 排序白名单（白名单外忽略）
        $sort = dr_safe_replace((string)$input->get('sort'));
        $ord = strtolower((string)$input->get('ord')) === 'desc' ? 'desc' : 'asc';
        $sortMap = ['inputtime' => 1, 'updatetime' => 1, 'displayorder' => 1, 'hits' => 1];
        $order = isset($sortMap[$sort]) ? $sort.' '.$ord : 'displayorder asc, id desc';

        $tb = $this->_db()->table(SITE_ID.'_product')->where('status', 9);
        if ($catids) {
            $tb->whereIn('catid', $catids);
        }
        $kw = dr_safe_replace(trim((string)$input->get('kw')));
        if ($kw !== '') {
            $tb->like('title', $kw);
        }

        $total = $tb->countAllResults(false);
        $rows = $tb->orderBy($order)->limit($pageSize, ($page - 1) * $pageSize)->get()->getResultArray();

        $list = [];
        foreach ($rows as $r) {
            $item = [
                'id' => (int)$r['id'],
                'model' => (string)$r['title'],
                'name' => (string)$r['title'],
                'catid' => (int)$r['catid'],
                'thumb' => (string)$r['thumb'],
                'form' => (string)$r['form'],
                'description' => (string)$r['description'],
                'payable' => (int)$r['payable'],
                'inputtime' => (int)$r['inputtime'],
            ];
            // payable=0 白名单过滤：不下发 price（服务端权威，前端不得自行判断）
            if ($item['payable'] === 1) {
                $item['price'] = (float)$r['price'];
            }
            $list[] = $item;
        }

        $this->_out(0, 'ok', [
            'list' => $list,
            'pagination' => [
                'page' => $page,
                'pageSize' => $pageSize,
                'total' => (int)$total,
                'hasMore' => $page * $pageSize < (int)$total,
            ],
        ]);
    }

    // ==================== API-02 产品详情 ====================

    private function _api_product_detail() {

        $input = \Phpcmf\Service::L('input');
        $id = (int)$input->get('id');
        $model = dr_safe_replace(trim((string)$input->get('model')));

        if ($id <= 0 && $model === '') {
            $this->_out(50001, 'id 或 model 必须二选一');
        }

        $tb = $this->_db()->table(SITE_ID.'_product')->where('status', 9);
        if ($id > 0) {
            $tb->where('id', $id);
        } else {
            $tb->where('title', $model);
        }
        $r = $tb->get()->getRowArray();
        if (!$r) {
            $this->_out(40400, '产品不存在或已下架');
        }

        $data = $this->_db()->table(SITE_ID.'_product_data_0')->where('id', (int)$r['id'])->get()->getRowArray();

        $item = [
            'id' => (int)$r['id'],
            'model' => (string)$r['title'],
            'name' => (string)$r['title'],
            'catid' => (int)$r['catid'],
            'thumb' => (string)$r['thumb'],
            'form' => (string)$r['form'],
            'description' => (string)$r['description'],
            'payable' => (int)$r['payable'],
            'scene' => (string)($data['scene'] ?? ''),
            'content' => (string)($data['content'] ?? ''),
            'params' => $this->_parse_params((string)($data['tech_params'] ?? '')),
            'sdsUrl' => $r['sds_file'] ? (string)dr_get_file($r['sds_file']) : '',
            'images' => [],
        ];
        if ($item['payable'] === 1) {
            $item['price'] = (float)$r['price'];
        }

        // 同栏目推荐（最多 5 条，不含自身；payable 过滤同上）
        $reco = $this->_db()->table(SITE_ID.'_product')
            ->where('status', 9)->where('catid', (int)$r['catid'])->where('id !=', (int)$r['id'])
            ->orderBy('displayorder asc, id desc')->limit(5)->get()->getResultArray();
        $recommend = [];
        foreach ($reco as $c) {
            $one = ['id' => (int)$c['id'], 'model' => (string)$c['title'], 'thumb' => (string)$c['thumb'], 'payable' => (int)$c['payable']];
            if ($one['payable'] === 1) {
                $one['price'] = (float)$c['price'];
            }
            $recommend[] = $one;
        }
        $item['recommend'] = $recommend;

        $this->_out(0, 'ok', $item);
    }

    /** tech_params → [{key,value}]：兼容 JSON / 逐行 key:value 两种存法 */
    private function _parse_params($raw) {

        $raw = trim((string)$raw);
        if ($raw === '') {
            return [];
        }
        $json = json_decode($raw, true);
        if (is_array($json)) {
            $out = [];
            foreach ($json as $k => $v) {
                $out[] = ['key' => (string)$k, 'value' => is_array($v) ? implode('/', $v) : (string)$v];
            }
            return $out;
        }
        $out = [];
        foreach (preg_split('/[\r\n]+|\\|/', $raw) as $line) {
            $line = trim($line);
            if ($line === '' || strpos($line, ':') === false && strpos($line, '：') === false) {
                continue;
            }
            $pos = strpos($line, '：') !== false && (strpos($line, ':') === false || strpos($line, '：') < strpos($line, ':')) ? '：' : ':';
            list($k, $v) = explode($pos, $line, 2);
            $out[] = ['key' => trim($k), 'value' => trim($v)];
        }
        return $out;
    }

    // ==================== API-03 FAQ 列表 ====================

    private function _api_faq_list() {

        $input = \Phpcmf\Service::L('input');
        $this->_page($page, $pageSize);

        $tb = $this->_db()->table(SITE_ID.'_news')->where('status', 9)->where('catid', 214);
        $kw = dr_safe_replace(trim((string)$input->get('kw')));
        if ($kw !== '') {
            $tb->groupStart()->like('title', $kw)->orLike('content', $kw)->groupEnd();
        }

        $total = $tb->countAllResults(false);
        $rows = $tb->orderBy('displayorder asc, id desc')->limit($pageSize, ($page - 1) * $pageSize)->get()->getResultArray();

        $list = [];
        foreach ($rows as $r) {
            $list[] = [
                'id' => (int)$r['id'],
                'question' => (string)$r['title'],
                'answer' => (string)$r['content'],
                'catid' => (int)$r['catid'],
                'inputtime' => (int)$r['inputtime'],
            ];
        }

        $this->_out(0, 'ok', [
            'list' => $list,
            'pagination' => [
                'page' => $page,
                'pageSize' => $pageSize,
                'total' => (int)$total,
                'hasMore' => $page * $pageSize < (int)$total,
            ],
        ]);
    }

    // ==================== API-04 资料列表 ====================

    private function _api_download_list() {

        $input = \Phpcmf\Service::L('input');
        $this->_page($page, $pageSize);

        $tb = $this->_db()->table(SITE_ID.'_news')->where('status', 9)->where('catid', 215);
        $kw = dr_safe_replace(trim((string)$input->get('kw')));
        if ($kw !== '') {
            $tb->like('title', $kw);
        }

        $total = $tb->countAllResults(false);
        $rows = $tb->orderBy('updatetime desc, id desc')->limit($pageSize, ($page - 1) * $pageSize)->get()->getResultArray();

        $list = [];
        foreach ($rows as $r) {
            $fileUrl = '';
            $fileExt = '';
            $fileSize = 0;
            if (!empty($r['sds_file'])) {
                $fileUrl = (string)dr_get_file($r['sds_file']);
                $fileExt = strtolower(pathinfo(trim($r['sds_file']), PATHINFO_EXTENSION));
                // 站内相对路径时尝试取真实文件大小（跨域附件取不到则为 0）
                $path = (string)$r['sds_file'];
                if ($path && $path[0] === '/' && is_file(ROOTPATH.ltrim($path, '/'))) {
                    $fileSize = (int)filesize(ROOTPATH.ltrim($path, '/'));
                }
            }
            $list[] = [
                'id' => (int)$r['id'],
                'title' => (string)$r['title'],
                'fileUrl' => $fileUrl,
                'fileExt' => $fileExt ?: 'pdf',
                'fileSize' => $fileSize,
                'catid' => (int)$r['catid'],
                'updatetime' => (int)$r['updatetime'],
            ];
        }

        // 不返回任何留资字段（资料即点即下，无需留联系方式）
        $this->_out(0, 'ok', [
            'list' => $list,
            'pagination' => [
                'page' => $page,
                'pageSize' => $pageSize,
                'total' => (int)$total,
                'hasMore' => $page * $pageSize < (int)$total,
            ],
        ]);
    }

    // ==================== API-05 寄样/报价提交 ====================

    private function _api_form_submit() {

        // JSON 请求体（兼容表单编码回退）
        $raw = file_get_contents('php://input');
        $body = json_decode((string)$raw, true);
        if (!is_array($body)) {
            $body = $_POST;
        }

        $clientRequestId = dr_safe_replace(trim((string)($body['clientRequestId'] ?? '')));
        if ($clientRequestId === '') {
            $this->_out(50001, 'clientRequestId:required（客户端生成 UUID）');
        }

        $leadM = \Phpcmf\Service::M('lead', 'zybiz');

        // 幂等前置：命中直接返回首次结果
        $dup = $this->_db()->table('zy_lead')->where('client_request_id', $clientRequestId)->get()->getRowArray();
        if ($dup) {
            $this->_out(0, 'ok', $this->_lead_result($dup, true));
        }

        $in = [
            'type' => (string)($body['formType'] ?? ''),
            'name' => (string)($body['name'] ?? ''),
            'phone' => (string)($body['phone'] ?? ''),
            'product_model' => (string)($body['productModel'] ?? ''),
            'source_page' => (string)($body['sourcePage'] ?? ''),
            'note' => (string)($body['remark'] ?? ''),
            'ship_address' => (string)($body['shipAddress'] ?? ''),
            'client_request_id' => $clientRequestId,
            'uid' => (int)($this->mpUser['member_id'] ?? 0),
        ];

        $rt = $leadM->submit($in);
        if (!$rt[0]) {
            // 并发兜底：另一请求先落库并回写幂等键时，按幂等返回首次结果
            $dupLate = $this->_db()->table('zy_lead')->where('client_request_id', $clientRequestId)->get()->getRowArray();
            if ($dupLate) {
                $this->_out(0, 'ok', $this->_lead_result($dupLate, true));
            }
            $this->_out(50001, $rt[1]);
        }

        $leadId = (int)$rt[2]['id'];
        $notifySent = !empty($rt[2]['notify'][0]);
        // 回写幂等键（并发冲突由 uk_client_req 兜底：冲突即另一请求已回写，查回返回）
        try {
            $this->_db()->table('zy_lead')->where('id', $leadId)->update([
                'client_request_id' => $clientRequestId,
                'updatetime' => SYS_TIME,
            ]);
        } catch (\Throwable $e) {
            $dupNow = $this->_db()->table('zy_lead')->where('client_request_id', $clientRequestId)->get()->getRowArray();
            if ($dupNow) {
                $this->_out(0, 'ok', $this->_lead_result($dupNow, true));
            }
        }

        $out = $this->_lead_result($leadM->find_by_id($leadId), false, $notifySent);
        $this->_out(0, $rt[1], $out);
    }

    /** API-05 响应契约字段 + 寄样邮费附加信息（小程序 P1 支付用） */
    private function _lead_result($lead, $duplicated, $notifySent = null) {

        if (!$lead) {
            return ['leadId' => 0, 'duplicated' => (bool)$duplicated, 'notifySent' => false];
        }
        if ($notifySent === null) {
            // 幂等命中/并发兜底路径没有即时通知结果，以邮箱配置存在与否估算
            $notifySent = (bool)\Phpcmf\Service::M('lead', 'zybiz')->salesman_email();
        }
        return [
            'leadId' => (int)$lead['id'],
            'duplicated' => (bool)$duplicated,
            'notifySent' => (bool)$notifySent,
            'formType' => (string)$lead['type'],
            'fee' => (float)$lead['fee_amount'],
            'payStatus' => (int)$lead['pay_status'],
        ];
    }

    // ==================== API-07 订单状态查询 ====================

    private function _api_order_status() {

        $this->_rate_limit('api_order_status', 30, 60);

        $sn = dr_safe_replace((string)\Phpcmf\Service::L('input')->get('orderSn'));
        if ($sn === '') {
            $this->_out(50001, 'orderSn:required');
        }

        $order = \Phpcmf\Service::M('order', 'zybiz')->find_by_sn($sn);
        if (!$order) {
            $this->_out(40400, '订单不存在');
        }
        if (!$this->_is_my_order($order)) {
            $this->_out(40400, '订单不存在'); // 越权与不存在同响应，不泄露存在性
        }

        $statusName = \Phpcmf\Service::M('order', 'zybiz')::$statusName;

        $this->_out(0, 'ok', [
            'orderSn' => (string)$order['order_sn'],
            'status' => (int)$order['status'],
            'statusName' => $statusName[(int)$order['status']] ?? '未知',
            'amount' => (float)$order['amount'],
            'payTime' => (int)$order['paytime'],
            'shipCompany' => (string)$order['ship_company'],
            'shipNo' => (string)$order['ship_no'],
            'refundTime' => (int)$order['refund_time'],
        ]);
    }

    /** 本人订单判定：uid 匹配 or 手机号匹配（member_ext.phone） */
    private function _is_my_order($order) {

        $memberId = (int)($this->mpUser['member_id'] ?? 0);
        if ($memberId > 0 && (int)$order['uid'] === $memberId) {
            return true;
        }
        $phone = (string)($this->mpUser['phone'] ?? '');
        return $phone !== '' && (string)$order['contact_phone'] === $phone;
    }

    // ==================== API-12 订单列表 ====================

    private function _api_order_list() {

        $orderM = \Phpcmf\Service::M('order', 'zybiz'); // 触发模型类加载（静态属性引用前置）
        $input = \Phpcmf\Service::L('input');
        $this->_page($page, $pageSize);
        $this->_rate_limit('api_order_list', 30, 60);

        $memberId = (int)($this->mpUser['member_id'] ?? 0);
        $phone = (string)($this->mpUser['phone'] ?? '');

        $tb = $this->_db()->table('zy_order');
        if ($memberId > 0 && $phone !== '') {
            $tb->groupStart()->where('uid', $memberId)->orWhere('contact_phone', $phone)->groupEnd();
        } elseif ($memberId > 0) {
            $tb->where('uid', $memberId);
        } elseif ($phone !== '') {
            $tb->where('contact_phone', $phone);
        } else {
            $this->_out(0, 'ok', ['list' => [], 'pagination' => ['page' => $page, 'pageSize' => $pageSize, 'total' => 0, 'hasMore' => false]]);
        }

        // status 白名单（0~5）
        $status = \Phpcmf\Service::L('input')->get('status');
        if ($status !== null && $status !== '' && isset($orderM::$statusName[(int)$status])) {
            $tb->where('status', (int)$status);
        }

        $total = $tb->countAllResults(false);
        $rows = $tb->orderBy('inputtime desc, id desc')->limit($pageSize, ($page - 1) * $pageSize)->get()->getResultArray();

        $list = [];
        foreach ($rows as $r) {
            $list[] = [
                'orderSn' => (string)$r['order_sn'],
                'status' => (int)$r['status'],
                'statusName' => $orderM::$statusName[(int)$r['status']] ?? '未知',
                'type' => (string)$r['type'],
                'amount' => (float)$r['amount'],
                'title' => (string)$r['title'],
                'shipAddress' => (string)$r['ship_address'],
                'payTime' => (int)$r['paytime'],
                'inputtime' => (int)$r['inputtime'],
            ];
        }

        $this->_out(0, 'ok', [
            'list' => $list,
            'pagination' => [
                'page' => $page,
                'pageSize' => $pageSize,
                'total' => (int)$total,
                'hasMore' => $page * $pageSize < (int)$total,
            ],
        ]);
    }

    // ==================== API-13 会员概览 ====================

    private function _api_member_profile() {

        $memberId = (int)($this->mpUser['member_id'] ?? 0);
        if ($memberId <= 0) {
            $this->_out(40400, '会员档案未建立，请先完成手机号授权');
        }

        $ext = $this->_db()->table('zy_member_ext')->where('member_id', $memberId)->get()->getRowArray();
        if (!$ext) {
            $this->_out(40400, '会员档案未建立，请先完成手机号授权');
        }

        // 完整手机号任何客户端接口不下发，仅脱敏
        $phone = (string)$ext['phone'];
        $phoneMasked = preg_replace('/^(1[3-9]\d)\d{4}(\d{4})$/', '$1****$2', $phone);

        $labels = [];
        if (!empty($ext['labels'])) {
            $decoded = json_decode((string)$ext['labels'], true);
            if (is_array($decoded)) {
                $labels = array_values(array_map('strval', $decoded));
            }
        }

        $this->_out(0, 'ok', [
            'memberId' => (int)$ext['member_id'],
            'phoneMasked' => $phoneMasked ?: $phone,
            'name' => (string)$ext['name'],
            'orderCount' => (int)$ext['order_count'],
            'totalAmount' => (float)$ext['total_amount'],
            'formCount' => (int)$ext['form_count'],
            'lastOrderTime' => (int)$ext['last_order_time'],
            'rfmLayer' => (string)$ext['rfm_layer'],
            'labels' => $labels,
        ]);
    }
}
