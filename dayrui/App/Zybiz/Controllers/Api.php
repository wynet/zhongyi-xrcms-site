<?php namespace Phpcmf\Controllers;

/**
 * 小程序/官网 API 统一入口（P0 八接口 + P1 四接口 + P2 管理端三接口 + 寄样邮费三接口 + 公开只读三接口）
 *
 * 入口：index.php?s=zybiz&c=api&m=dispatch&action=<action>
 *   GET  action=product/list|product/detail|product/pick-list|faq/list|download/list|order/status|order/list|member/profile
 *        |export/knowledge|member/insight（P2 管理端）|form/list|form/status|site/config|category/list|address/list
 *   POST action=form/submit|user/login|user/phone|order/create|track/event|member/segment（P2 管理端）|form/pay
 *   form/submit 的 productModel 支持多选数组 ["A","B"] 或旧版单选字符串，服务端逗号拼接存储
 *        |address/save|address/set-default|address/delete
 *
 * 鉴权：
 *   app_token  请求头 X-API-Token（所有接口第一步，失败 40001；public 公开只读接口跳过）
 *   user_token 请求头 Authorization: Bearer <token>（user 接口必带，失败 40002）
 *   admin 档位：X-API-Token 必须为 admin 端密钥（mp/web 密钥即使合法也调不了 P2）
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

    /** action 白名单：action => [方法, 鉴权(app|user|opt|admin|public)] */
    private $map = [
        'product/list'   => ['get', 'app'],
        'product/detail' => ['get', 'app'],
        'product/pick-list' => ['get', 'public'], // 产品快捷选择（匿名公开只读，不校验 X-API-Token）
        'faq/list'       => ['get', 'app'],
        'download/list'  => ['get', 'app'],
        'form/submit'    => ['post', 'user'],
        'form/list'      => ['get', 'user'],      // 我的寄样/报价记录
        'form/status'    => ['get', 'user'],      // 寄样邮费支付状态轮询
        'form/pay'       => ['post', 'user'],     // 寄样邮费 JSAPI 支付参数
        'order/status'   => ['get', 'user'],
        'order/list'     => ['get', 'user'],
        'member/profile' => ['get', 'user'],
        // ---- P1 ----
        'user/login'     => ['post', 'app'],      // 静默登录，签发 user_token
        'user/phone'     => ['post', 'user'],     // 手机号授权（phoneCode 换号 + 会员归并）
        'order/create'   => ['post', 'user'],     // 下单 + JSAPI 支付参数
        'track/event'    => ['post', 'opt'],      // 埋点（user_token 可选）
        // ---- P2（管理端：仅 admin 端密钥可用，与 mp/web 隔离）----
        'export/knowledge' => ['get', 'admin'],   // 产品+FAQ 知识库导出（RAG 灌库）
        'member/insight'   => ['get', 'admin'],   // 会员画像详情 + 行为时间线
        'member/segment'   => ['post', 'admin'],  // 人群圈选查询（预览，不含完整手机号）
        // ---- 会员收货地址簿（全部 user）----
        'address/list'        => ['get', 'user'],   // 地址列表（默认在前）
        'address/save'        => ['post', 'user'],  // 新增/修改地址
        'address/set-default' => ['post', 'user'],  // 设默认地址
        'address/delete'      => ['post', 'user'],  // 删除地址（删默认后自动补默认）
        // ---- 公开只读配置 ----
        'site/config'      => ['get', 'app'],     // 站点信息 + 首页数据条（后台「网站信息」维护）
        'category/list'    => ['get', 'app'],     // 产品栏目扁平列表（后台栏目维护）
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

        // 先 app_token 后 user_token（先鉴权后幂等）；public 为匿名公开只读接口，跳过 X-API-Token
        if ($auth !== 'public') {
            $this->_auth_app();
        }
        if ($auth === 'user') {
            $this->_auth_user();
        } elseif ($auth === 'opt' && isset($_SERVER['HTTP_AUTHORIZATION'])) {
            // opt：user_token 可选，带了就校验（无效直接 40002，不静默降级）
            $this->_auth_user();
        } elseif ($auth === 'admin') {
            // admin：在 app 校验通过的基础上，进一步限定必须为 admin 端密钥
            $this->_auth_admin();
        }

        // 分发到私有方法（异常统一 50003，IS_DEV 下带错误详情便于联调）
        try {
            $fn = '_api_'.str_replace(['/', '-'], '_', $action);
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
    public function api_config() {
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
        $cfg = $this->api_config();
        $d = (int)($cfg['user_token_days'] ?? 7);
        return $d > 0 ? $d : 7;
    }

    /** app_token 校验（任一端密钥有效即通过，端细分由密钥本身隔离） */
    private function _auth_app() {

        $token = (string)($_SERVER['HTTP_X_API_TOKEN'] ?? '');
        if ($token === '') {
            $this->_out(40001, '缺少 X-API-Token 请求头');
        }
        $cfg = $this->api_config();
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

    /**
     * admin 端密钥校验（P2 管理端接口专用）：
     * _auth_app 已确认是合法密钥，此处收紧为「仅 admin 端」，
     * mp/web 端密钥即使合法也不能调管理端接口（端隔离）。
     */
    private function _auth_admin() {

        $token = (string)($_SERVER['HTTP_X_API_TOKEN'] ?? '');
        $admin = (string)($this->api_config()['admin']['app_token'] ?? '');
        if ($admin === '' || !hash_equals($admin, $token)) {
            $this->_out(40001, '该接口仅限管理端密钥调用');
        }
    }

    /** 手机号脱敏（管理端接口同样不下发完整手机号） */
    private function _mask_phone($phone) {
        return preg_replace('/^(1[3-9]\d)\d{4}(\d{4})$/', '$1****$2', (string)$phone) ?: (string)$phone;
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

    /**
     * 真实访客 IP（供限流使用）
     * 默认取 REMOTE_ADDR；仅当 REMOTE_ADDR 命中 config/custom.php 的 zy_trust_proxies
     * （IP 或 IPv4 CIDR，数组或英文逗号分隔）时，才信任 X-Forwarded-For / X-Real-IP，
     * 从 X-Forwarded-For 右侧取第一个非代理 IP（防客户端伪造左侧内容）。
     * 站点直连 OpenResty 时不填该配置即可，行为与之前完全一致。
     */
    private function _client_ip() {

        $remote = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

        static $trusted = null;
        if ($trusted === null) {
            $trusted = [];
            $custom = WEBPATH.'config/custom.php';
            if (is_file($custom)) {
                $arr = require $custom;
                if (is_array($arr) && !empty($arr['zy_trust_proxies'])) {
                    $list = is_array($arr['zy_trust_proxies'])
                        ? $arr['zy_trust_proxies']
                        : explode(',', (string)$arr['zy_trust_proxies']);
                    foreach ($list as $v) {
                        $v = trim((string)$v);
                        if ($v !== '') {
                            $trusted[] = $v;
                        }
                    }
                }
            }
        }
        if (!$trusted) {
            return $remote;
        }

        $in = function ($ip, $rule) {
            if (strpos($rule, '/') === false) {
                return $ip === $rule;
            }
            list($net, $bits) = explode('/', $rule, 2);
            $bits = (int)$bits;
            $ipLong = ip2long($ip);
            $netLong = ip2long($net);
            if ($ipLong === false || $netLong === false || $bits < 0 || $bits > 32) {
                return false;
            }
            $mask = $bits === 0 ? 0 : ((0xFFFFFFFF << (32 - $bits)) & 0xFFFFFFFF);
            return ($ipLong & $mask) === ($netLong & $mask);
        };
        $isTrusted = function ($ip) use ($trusted, $in) {
            foreach ($trusted as $rule) {
                if ($in($ip, $rule)) {
                    return true;
                }
            }
            return false;
        };

        if (!$isTrusted($remote)) {
            return $remote;
        }

        // X-Forwarded-For：从右往左找第一个非受信 IP
        $xff = trim((string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
        if ($xff !== '') {
            $parts = array_reverse(array_map('trim', explode(',', $xff)));
            foreach ($parts as $p) {
                if (strpos($p, ':') !== false && preg_match('/^\[?([0-9a-fA-F:.]+)\]?(?::\d+)?$/', $p, $m)) {
                    $p = $m[1];
                }
                if (filter_var($p, FILTER_VALIDATE_IP)) {
                    if (!$isTrusted($p)) {
                        return $p;
                    }
                }
            }
        }

        $real = trim((string)($_SERVER['HTTP_X_REAL_IP'] ?? ''));
        if ($real !== '' && filter_var($real, FILTER_VALIDATE_IP)) {
            return $real;
        }

        return $remote;
    }

    /** 文件计数限流（同 Order::_rate_limit 思路），超限直接 50002 */
    private function _rate_limit($key, $max, $window) {

        $dir = ROOTPATH.'cache/zy_rate/';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $ip = $this->_client_ip();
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
        // 首页推荐过滤（后台产品编辑页「首页推荐」勾选，is_home_rec=1/0；不传则不过滤）
        $homeRec = trim((string)$input->get('is_home_rec'));
        if ($homeRec === '1' || $homeRec === '0') {
            $tb->where('is_home_rec', $homeRec);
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

    // ==================== 产品快捷选择（公开只读） ====================

    /**
     * GET product/pick-list
     * 匿名可读（不校验 X-API-Token），返回上线产品 id/title/catid/thumb（不含价格）。
     * 排序固定：is_home_rec DESC, displayorder ASC, id DESC
     * catid 沿用 product/list：传父栏目（如 213）展开其直接子栏目；仅允许产品栏目。
     * kw 只对 title 做 LIKE；同 IP 每分钟限 120 次。
     */
    private function _api_product_pick_list() {

        $input = \Phpcmf\Service::L('input');
        $this->_page($page, $pageSize);
        $this->_rate_limit('product_pick_list', 120, 60);

        // catid：仅产品栏目；父栏目展开直接子栏目（与 product/list 同逻辑）
        $catid = (int)$input->get('catid');
        $catids = [];
        if ($catid > 0) {
            $cat = $this->_db()->table(SITE_ID.'_share_category')->where('id', $catid)->get()->getRowArray();
            if (!$cat || (string)$cat['mid'] !== 'product') {
                $this->_out(50001, 'catid 参数不正确，仅支持产品栏目');
            }
            $catids[] = $catid;
            $subs = $this->_db()->table(SITE_ID.'_share_category')
                ->where('pid', $catid)->where('mid', 'product')->get()->getResultArray();
            foreach ($subs as $s) {
                $catids[] = (int)$s['id'];
            }
        }

        // kw：去首尾空格、限长 30 字，只匹配 title
        $kw = dr_safe_replace(trim((string)$input->get('kw')));
        if ($kw !== '') {
            $kw = function_exists('mb_substr') ? mb_substr($kw, 0, 30, 'utf-8') : substr($kw, 0, 90);
        }

        $tb = $this->_db()->table(SITE_ID.'_product')->where('status', 9);
        if ($catids) {
            $tb->whereIn('catid', $catids);
        }
        if ($kw !== '') {
            $tb->like('title', $kw);
        }

        $total = $tb->countAllResults(false);
        $rows = $tb->orderBy('is_home_rec', 'desc')
            ->orderBy('displayorder', 'asc')
            ->orderBy('id', 'desc')
            ->limit($pageSize, ($page - 1) * $pageSize)
            ->get()->getResultArray();

        $list = [];
        foreach ($rows as $r) {
            $list[] = [
                'id' => (int)$r['id'],
                'title' => (string)$r['title'],
                'catid' => (int)$r['catid'],
                'thumb' => $this->_pick_thumb((string)$r['thumb']),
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

    /** pick-list 缩略图：dr_thumb(160×160) 并规范为以 / 开头的站内相对路径；无图返回 "" */
    private function _pick_thumb($thumb) {

        $thumb = trim((string)$thumb);
        if ($thumb === '') {
            return '';
        }
        $url = (string)dr_thumb($thumb, 160, 160);
        // 去掉开发者注释/锚点
        $url = explode('#', $url, 2)[0];
        // 绝对地址 → 站内相对路径
        if (preg_match('#^https?://[^/]+(/.*)?$#i', $url, $m)) {
            $url = isset($m[1]) ? $m[1] : '';
        }
        if ($url === '') {
            return '';
        }
        return $url[0] === '/' ? $url : '/'.ltrim($url, '/');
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
            'product_model' => $body['productModel'] ?? '',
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

    // ==================== 寄样/报价记录与邮费支付（小程序表单增强） ====================

    /**
     * 当前会员是否有权查看/支付该线索：
     * 会员 uid 匹配、或授权手机号匹配，或（刚提交尚未绑定手机号时）携带提交时生成的 clientRequestId 匹配
     */
    private function _lead_owned($lead, $clientRequestId = '') {
        $clientRequestId = trim((string)$clientRequestId);
        if ($clientRequestId !== '' && (string)($lead['client_request_id'] ?? '') !== ''
            && hash_equals((string)$lead['client_request_id'], $clientRequestId)) {
            return true;
        }
        $memberId = (int)($this->mpUser['member_id'] ?? 0);
        $phone = (string)($this->mpUser['phone'] ?? '');
        if ($memberId <= 0 && $phone === '') {
            return false;
        }
        return ($memberId > 0 && (int)$lead['uid'] === $memberId)
            || ($phone !== '' && (string)$lead['phone'] === $phone);
    }

    /** 寄样/报价列表（GET form/list?type=sample|quote&page=&pageSize=） */
    private function _api_form_list() {

        $this->_rate_limit('api_form_list', 30, 60);
        $memberId = (int)($this->mpUser['member_id'] ?? 0);
        $phone = (string)($this->mpUser['phone'] ?? '');
        if ($memberId <= 0 && $phone === '') {
            $this->_out(40400, '会员档案未建立，请先完成手机号授权');
        }

        $input = \Phpcmf\Service::L('input');
        $this->_page($page, $pageSize);
        $type = dr_safe_replace(trim((string)$input->get('type')));
        if ($type !== 'sample' && $type !== 'quote') {
            $type = '';
        }

        $tb = $this->_db()->table('zy_lead');
        $tb->groupStart();
        if ($memberId > 0) {
            $tb->where('uid', $memberId);
        }
        if ($phone !== '') {
            if ($memberId > 0) {
                $tb->orWhere('phone', $phone);
            } else {
                $tb->where('phone', $phone);
            }
        }
        $tb->groupEnd();
        if ($type !== '') {
            $tb->where('type', $type);
        }

        $total = (int)$tb->countAllResults(false);
        $rows = $tb->orderBy('id desc')->limit($pageSize, ($page - 1) * $pageSize)->get()->getResultArray();

        $leadCls = get_class(\Phpcmf\Service::M('lead', 'zybiz'));
        $list = [];
        foreach ($rows as $r) {
            $pt = (int)$r['pay_status'];
            $ft = (int)$r['follow_status'];
            $isSample = (string)$r['type'] === 'sample';
            $fee = (float)$r['fee_amount'];
            $list[] = [
                'leadId' => (int)$r['id'],
                'type' => (string)$r['type'],
                'typeName' => $leadCls::$typeName[$r['type']] ?? '咨询',
                'name' => (string)$r['name'],
                'phoneMasked' => $this->_mask_phone($r['phone']),
                'productModel' => (string)$r['product_model'],
                'followStatus' => $ft,
                'followStatusText' => $leadCls::$followName[$ft] ?? '待跟进',
                'payStatus' => $pt,
                'payStatusText' => $leadCls::$payStatusName[$pt] ?? '',
                'fee' => $fee,
                'createdAt' => (int)$r['inputtime'],
                'paidAt' => (int)($r['paid_time'] ?? 0),
                'canPay' => $isSample && $pt === 1 && $fee > 0,
            ];
        }

        $this->_out(0, 'ok', [
            'list' => $list,
            'pagination' => [
                'page' => $page,
                'pageSize' => $pageSize,
                'total' => $total,
                'hasMore' => $page * $pageSize < $total,
            ],
        ]);
    }

    /** 寄样邮费状态（GET form/status?leadId=） */
    private function _api_form_status() {

        $this->_rate_limit('api_form_status', 60, 60);
        $input = \Phpcmf\Service::L('input');
        $leadId = (int)$input->get('leadId');
        $clientRequestId = dr_safe_replace(trim((string)$input->get('clientRequestId')));
        if ($leadId <= 0) {
            $this->_out(50001, 'leadId:required');
        }
        $lead = \Phpcmf\Service::M('lead', 'zybiz')->find_by_id($leadId);
        if (!$lead || !$this->_lead_owned($lead, $clientRequestId)) {
            $this->_out(40400, '寄样记录不存在');
        }

        $pt = (int)$lead['pay_status'];
        $ft = (int)$lead['follow_status'];
        $fee = (float)$lead['fee_amount'];
        $leadCls = get_class(\Phpcmf\Service::M('lead', 'zybiz'));
        $this->_out(0, 'ok', [
            'leadId' => $leadId,
            'type' => (string)$lead['type'],
            'fee' => $fee,
            'payStatus' => $pt,
            'payStatusText' => $leadCls::$payStatusName[$pt] ?? '',
            'paid' => $pt === 2,
            'canPay' => (string)$lead['type'] === 'sample' && $pt === 1 && $fee > 0,
            'followStatus' => $ft,
            'followStatusText' => $leadCls::$followName[$ft] ?? '待跟进',
        ]);
    }

    /** 寄样邮费 JSAPI 支付参数（POST form/pay，body: leadId） */
    private function _api_form_pay() {

        $raw = file_get_contents('php://input');
        $in = json_decode((string)$raw, true);
        if (!is_array($in)) {
            $in = $_POST;
        }
        $this->_rate_limit('api_form_pay', 20, 60);

        $openid = (string)($this->mpUser['openid'] ?? '');
        if ($openid === '') {
            $this->_out(41100, '请先调用 user/login 完成小程序登录');
        }
        $leadId = (int)($in['leadId'] ?? 0);
        $clientRequestId = dr_safe_replace(trim((string)($in['clientRequestId'] ?? '')));
        if ($leadId <= 0) {
            $this->_out(50001, 'leadId:required');
        }

        $lead = \Phpcmf\Service::M('lead', 'zybiz')->find_by_id($leadId);
        if (!$lead || !$this->_lead_owned($lead, $clientRequestId)) {
            $this->_out(40400, '寄样记录不存在'); // 越权与不存在同响应
        }
        $leadCls = get_class(\Phpcmf\Service::M('lead', 'zybiz'));
        $fee = (float)$lead['fee_amount'];
        if ((string)$lead['type'] !== 'sample' || $fee <= 0) {
            $this->_out(41002, '该申请无需支付寄样邮费');
        }
        $pt = (int)$lead['pay_status'];
        if ($pt === 2) {
            $this->_out(0, '邮费已支付', [
                'leadId' => $leadId,
                'fee' => $fee,
                'payStatus' => 2,
                'payStatusText' => $leadCls::$payStatusName[2] ?? '已付邮费',
                'paid' => true,
                'payParams' => null,
            ]);
        }
        if ($pt !== 1) {
            $this->_out(41002, '当前寄样记录状态不可支付');
        }

        // 待付邮费但历史流水缺失：补建官方流水
        $payId = (int)$lead['pay_id'];
        if ($payId <= 0) {
            $memberId = (int)($this->mpUser['member_id'] ?? 0);
            $post = \Phpcmf\Service::M('Pay', 'pay')->post([
                'mark' => \Phpcmf\Service::M('lead_fee', 'zybiz')->mid($leadId),
                'uid' => $memberId,
                'username' => '',
                'type' => 'weixin',
                'url' => dr_url('zybiz/lead/index', ['type' => 'sample', 'paid' => 1, 'id' => $leadId]),
                'money' => $fee,
                'title' => '寄样邮费 - '.$lead['name'].' '.$lead['phone'],
            ]);
            if (empty($post['code'])) {
                $this->_out(50003, $post['msg'] ?: '支付流水创建失败');
            }
            $payId = (int)$post['code'];
            $this->_db()->table('zy_lead')->where('id', $leadId)->update([
                'pay_id' => $payId,
                'updatetime' => SYS_TIME,
            ]);
        }

        // 复用订单同款 JSAPI 能力（out_trade_no 用官方 paylog pay_sn，回调走官方 paysuccess）
        list($ok, $msg, $data) = \Phpcmf\Service::M('pay_lib', 'zybiz')->jsapi_params([
            'pay_id' => $payId,
            'title' => '寄样邮费 - '.$lead['name'],
            'amount' => $fee,
            'product_id' => 0,
            'order_sn' => 'LEAD'.$leadId,
        ], $openid);
        if (!$ok) {
            $this->_out(41003, $msg);
        }

        $this->_out(0, 'ok', [
            'leadId' => $leadId,
            'fee' => $fee,
            'payStatus' => 1,
            'payStatusText' => $leadCls::$payStatusName[1] ?? '待付邮费',
            'paid' => false,
            'payParams' => $data['payParams'],
        ]);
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

        // 「我的」驾驶舱汇总（与 form/list 同归属口径：uid=会员ID 或 授权手机号）
        // 待付邮费：type=sample 且 pay_status=1 且 fee>0；寄样跟进中：type=sample 且 follow_status∈(1,2)；
        // 待处理报价：type=quote 且 follow_status<2（0 待跟进 / 1 已联系）
        $scope = function () use ($memberId, $phone) {
            $tb = $this->_db()->table('zy_lead');
            $tb->groupStart();
            $tb->where('uid', $memberId);
            if ($phone !== '') {
                $tb->orWhere('phone', $phone);
            }
            $tb->groupEnd();
            return $tb;
        };
        $pend = $scope()->select('COUNT(*) c, COALESCE(SUM(fee_amount), 0) s', false)
            ->where('type', 'sample')->where('pay_status', 1)->where('fee_amount >', 0)
            ->get()->getRowArray();
        $followCount = (int)$scope()->where('type', 'sample')->whereIn('follow_status', [1, 2])->countAllResults();
        $quotePendingCount = (int)$scope()->where('type', 'quote')->where('follow_status <', 2)->countAllResults();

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
            // 驾驶舱汇总（不受 form/list 分页限制，记录数超过一页也不漏算）
            'pendingFeeCount' => (int)($pend['c'] ?? 0),
            'pendingFeeAmount' => round((float)($pend['s'] ?? 0), 2),
            'followCount' => $followCount,
            'quotePendingCount' => $quotePendingCount,
        ]);
    }

    // ==================== P1 ====================

    /** API-08 静默登录：wx.login 的 code → openid → 签发/续期 user_token */
    private function _api_user_login() {

        // JSON 请求体（兼容表单编码回退）
        $raw = file_get_contents('php://input');
        $in = json_decode((string)$raw, true);
        if (!is_array($in)) {
            $in = $_POST;
        }
        // 登录接口按 IP 严限流（防刷 openid 接口）
        $this->_rate_limit('api_user_login', 10, 60);

        list($ok, $msg, $wxData) = \Phpcmf\Service::M('wx', 'zybiz')->login($in['code'] ?? '');
        if (!$ok) {
            // 凭据未配置 vs code 无效，前端都要能区分展示
            $this->_out(50101, $msg);
        }

        list($code, $msg, $data) = \Phpcmf\Service::M('mp_user', 'zybiz')
            ->login_by_openid($wxData['openid'], $this->_token_days());
        if (!$code) {
            $this->_out(50003, $msg);
        }

        $this->_out(0, 'ok', [
            'userToken' => (string)$data['userToken'],
            'expiresIn' => (int)$data['expiresIn'],
            'isNew' => (bool)$data['isNew'],
        ]);
    }

    /** API-09 手机号授权：phoneCode 换纯手机号 → 会员档案归并 → 游客订单归并 */
    private function _api_user_phone() {

        // JSON 请求体（兼容表单编码回退）
        $raw = file_get_contents('php://input');
        $in = json_decode((string)$raw, true);
        if (!is_array($in)) {
            $in = $_POST;
        }
        // 手机号资源包按次计费，严限流防刷
        $this->_rate_limit('api_user_phone', 5, 60);

        $openid = (string)($this->mpUser['openid'] ?? '');
        list($ok, $msg, $wxData) = \Phpcmf\Service::M('wx', 'zybiz')
            ->phone_number($in['phoneCode'] ?? '', $openid);
        if (!$ok) {
            $this->_out(50101, $msg);
        }
        $phone = $wxData['phone'];

        // 会员档案：手机号唯一，建档/复用；member_id 绑定须手机号验证口径（模型内置）
        $extM = \Phpcmf\Service::M('member_ext', 'zybiz');
        $uid = (int)($this->mpUser['member_id'] ?? 0);
        $ext = $extM->find_or_create_by_phone($phone, $uid, '');
        if (!$ext) {
            $this->_out(50003, '会员档案写入失败');
        }

        // 手机号已验证但无对应 ThinkCMF 会员账号时（新手机号首次授权常见）：按官方会员模型创建并回填档案
        $memberId = (int)$ext['member_id'];
        if ($memberId <= 0) {
            $memberId = $this->_ensure_member_by_phone($phone, (string)$ext['name']);
            if ($memberId <= 0) {
                $this->_out(50003, '会员账号创建失败，请稍后重试');
            }
            $this->_db()->table('zy_member_ext')->where('id', (int)$ext['id'])->update([
                'member_id' => $memberId,
                'updatetime' => SYS_TIME,
            ]);
            $ext['member_id'] = $memberId;
        }

        // mp_user ↔ member 绑定（幂等）
        if ((int)$this->mpUser['member_id'] !== $memberId) {
            $this->_db()->table('zy_mp_user')->where('id', (int)$this->mpUser['id'])->update([
                'member_id' => $memberId,
                'updatetime' => SYS_TIME,
            ]);
            $this->mpUser['member_id'] = $memberId;
        }

        // 归并历史游客订单：uid=0 且联系手机号一致（幂等，只补 0 值）
        $merged = 0;
        if ($memberId > 0) {
            $this->_db()->table('zy_order')
                ->where('contact_phone', $phone)
                ->where('uid', 0)
                ->update(['uid' => $memberId, 'updatetime' => SYS_TIME]);
            $merged = $this->_db()->query('SELECT ROW_COUNT()')->getRowArray();
            $merged = (int)($merged['ROW_COUNT()'] ?? 0);

            // 同步归并历史寄样/报价记录：uid=0 且联系手机号一致
            $this->_db()->table('zy_lead')
                ->where('phone', $phone)
                ->where('uid', 0)
                ->update(['uid' => $memberId, 'updatetime' => SYS_TIME]);
        }

        $this->_out(0, 'ok', [
            'memberId' => $memberId,
            'phoneMasked' => preg_replace('/^(1[3-9]\d)\d{4}(\d{4})$/', '$1****$2', $phone),
            'mergedOrders' => max(0, $merged),
        ]);
    }

    /**
     * 微信手机号授权（已验证手机号）但尚无 ThinkCMF 会员账号时，调用官方会员模型注册一个
     * 返回 member.uid；已存在则直接复用，失败返回 0
     */
    private function _ensure_member_by_phone($phone, $name = '') {

        $phone = dr_safe_replace((string)$phone);
        if ($phone === '') {
            return 0;
        }
        $exist = $this->_db()->table('member')->select('id')->where('phone', $phone)->get()->getRow('id');
        if ($exist) {
            return (int)$exist;
        }

        // 随机强密码（该账号仅由微信授权使用，不开放密码登录）
        $password = 'Zy'.bin2hex(random_bytes(6)).'!9';
        $displayName = trim((string)$name);
        if ($displayName === '') {
            $displayName = '用户'.substr($phone, -4);
        }
        $rt = \Phpcmf\Service::M('member')->register(0, [
            'username' => '',
            'phone' => $phone,
            'email' => '',
            'name' => dr_safe_replace($displayName),
            'password' => dr_safe_password($password),
        ]);
        if (!empty($rt['code'])) {
            return (int)$rt['code'];
        }
        // 并发下可能已由其他请求创建，回查一次
        $exist = $this->_db()->table('member')->select('id')->where('phone', $phone)->get()->getRow('id');
        if ($exist) {
            return (int)$exist;
        }
        log_message('error', 'Zybiz 微信手机号授权创建会员失败 phone='.$phone.' msg='.(string)($rt['msg'] ?? ''));
        return 0;
    }

    /** API-06 下单 + JSAPI 支付参数：payable 校验→幂等建单→官方流水→wx.requestPayment 入参 */
    private function _api_order_create() {

        // JSON 请求体（兼容表单编码回退）
        $raw = file_get_contents('php://input');
        $in = json_decode((string)$raw, true);
        if (!is_array($in)) {
            $in = $_POST;
        }
        $this->_rate_limit('api_order_create', 10, 60);

        // openid 必须来自登录态（服务端取，不接受客户端传入，防张冠李戴）
        $openid = (string)($this->mpUser['openid'] ?? '');
        if ($openid === '') {
            $this->_out(41100, '请先调用 user/login 完成小程序登录');
        }

        $memberId = (int)($this->mpUser['member_id'] ?? 0);

        $rt = \Phpcmf\Service::M('order', 'zybiz')->create([
            'type' => 'product',
            'product_id' => (int)($in['productId'] ?? 0),
            'sku_id' => (int)($in['skuId'] ?? 0),
            'num' => (int)($in['num'] ?? 1),
            'contact_name' => (string)($in['contactName'] ?? ''),
            'contact_phone' => (string)($in['contactPhone'] ?? ''),
            'ship_address' => (string)($in['shipAddress'] ?? ''),
            'client_request_id' => (string)($in['clientRequestId'] ?? ''),
            'uid' => $memberId,
            'username' => '',
        ]);
        if (!$rt[0]) {
            // 不可购产品（payable=0）→ 明确错误码 41001，前端据此隐藏购买入口
            $this->_out(41001, $rt[1]);
        }

        $order = $rt[2]['order'];
        $idempotent = !empty($rt[2]['idempotent']);
        $status = (int)$order['status'];

        // 非待支付单：直接回状态，不再拉支付（N-1 同口径）
        if ($status !== 0) {
            $this->_out(0, 'ok', [
                'orderSn' => (string)$order['order_sn'],
                'status' => $status,
                'statusName' => \Phpcmf\Model\Zybiz\Order::$statusName[(int)$status] ?? '未知',
                'amount' => (float)$order['amount'],
                'idempotent' => $idempotent,
                'payParams' => null,
            ]);
        }

        // 待支付单无流水：创建官方 paylog（type=weixin，金额=订单应付）
        $payId = (int)$order['pay_id'];
        if ($payId <= 0 && !$idempotent) {
            $post = \Phpcmf\Service::M('Pay', 'pay')->post([
                'mark' => \Phpcmf\Service::M('pay_order', 'zybiz')->mid((int)$order['id']),
                'uid' => $memberId,
                'username' => '',
                'type' => 'weixin',
                'url' => dr_url('zybiz/order/result', ['sn' => $order['order_sn']]),
                'money' => (float)$order['amount'],
                'title' => $order['title'],
            ]);
            if (empty($post['code'])) {
                $this->_out(50003, $post['msg'] ?: '支付流水创建失败');
            }
            \Phpcmf\Service::M('order', 'zybiz')->set_pay_id((int)$order['id'], (int)$post['code']);
            $payId = (int)$post['code'];
        }
        if ($payId <= 0) {
            // 幂等命中的待支付单也应有 pay_id；没有则要求重新下单
            $this->_out(41002, '订单缺少支付流水，请重新下单');
        }
        $order['pay_id'] = $payId;

        // JSAPI 参数（微信凭据未配置时给出明确错误，前端可引导）
        list($ok, $msg, $data) = \Phpcmf\Service::M('pay_lib', 'zybiz')->jsapi_params($order, $openid);
        if (!$ok) {
            $this->_out(41003, $msg);
        }

        $this->_out(0, 'ok', [
            'orderSn' => (string)$order['order_sn'],
            'status' => 0,
            'statusName' => '待支付',
            'amount' => (float)$order['amount'],
            'idempotent' => $idempotent,
            'payParams' => $data['payParams'],
        ]);
    }

    /** API-14 埋点：eventId 幂等落库，user_token 可选（游客匿名行为也收） */
    private function _api_track_event() {

        // JSON 请求体（兼容表单编码回退）
        $raw = file_get_contents('php://input');
        $in = json_decode((string)$raw, true);
        if (!is_array($in)) {
            $in = $_POST;
        }
        $this->_rate_limit('api_track_event', 60, 60);

        $eventId = trim((string)($in['eventId'] ?? ''));
        $device = trim((string)($in['deviceId'] ?? ''));
        $event = trim((string)($in['event'] ?? ''));
        $target = trim((string)($in['target'] ?? ''));

        // 幂等键格式校验（与订单 clientRequestId 同规则）
        if ($eventId === '' || !preg_match('/^[A-Za-z0-9_\-]{1,64}$/', $eventId)) {
            $this->_out(50001, 'eventId 缺失或格式非法（字母/数字/_/-，≤64）');
        }
        if ($device === '' || strlen($device) > 64) {
            $this->_out(50001, 'deviceId 缺失或超长（≤64）');
        }
        if ($event === '' || mb_strlen($event) > 64) {
            $this->_out(50001, 'event（事件名）缺失或超长（≤64）');
        }
        if (mb_strlen($target) > 128) {
            $this->_out(50001, 'target（事件对象）超长（≤128）');
        }

        // 幂等：event_id 唯一索引，重复事件静默接受（返回 accepted=false）
        $exist = $this->_db()->table('zy_member_track')->where('event_id', $eventId)->countAllResults();
        if ($exist) {
            $this->_out(0, 'ok', ['accepted' => false, 'reason' => 'duplicate']);
        }

        try {
            $this->_db()->table('zy_member_track')->insert([
                'site_id' => SITE_ID,
                'member_id' => (int)($this->mpUser['member_id'] ?? 0),
                'device_id' => dr_safe_replace($device),
                'event_id' => $eventId,
                'event_name' => dr_safe_replace($event),
                'event_target' => dr_safe_replace(mb_substr($target, 0, 128)),
                'inputtime' => SYS_TIME,
            ]);
        } catch (\Throwable $e) {
            // 并发重复：唯一索引冲突视为已接受
            $this->_out(0, 'ok', ['accepted' => false, 'reason' => 'duplicate']);
        }

        $this->_out(0, 'ok', ['accepted' => true]);
    }

    // ==================== P2（管理端）====================

    /**
     * API-11 知识库导出：type=product|faq，updatedAfter 增量，供 RAG 灌库。
     * 产品 = 主表全字段 + 附表（content/scene/tech_params），sds_file 转绝对 URL；
     * FAQ = catid=214 的问答结构化导出。
     * 导出允许更大分页（≤200），其余仍按 _page 语义。
     */
    private function _api_export_knowledge() {

        $input = \Phpcmf\Service::L('input');
        $this->_rate_limit('api_export_knowledge', 10, 60);

        $type = strtolower(dr_safe_replace((string)$input->get('type')));
        if (!in_array($type, ['product', 'faq'], true)) {
            $this->_out(50001, 'type 必须为 product 或 faq');
        }

        // 导出分页：上限 200
        $page = max(1, (int)$input->get('page'));
        $pageSize = (int)$input->get('pageSize');
        if ($pageSize < 1) {
            $pageSize = 100;
        }
        if ($pageSize > 200) {
            $pageSize = 200;
        }

        // updatedAfter：unix 时间戳或 Y-m-d H:i:s（按 updatetime 增量）；
        // 传 0 视为显式全量，与不传同义
        $updatedAfter = 0;
        $ua = trim((string)$input->get('updatedAfter'));
        if ($ua !== '' && $ua !== '0') {
            $updatedAfter = ctype_digit($ua) ? (int)$ua : (int)strtotime($ua);
            if ($updatedAfter <= 0) {
                $this->_out(50001, 'updatedAfter 格式非法（unix 时间戳或 Y-m-d H:i:s）');
            }
        }

        if ($type === 'product') {
            $tb = $this->_db()->table(SITE_ID.'_product')->where('status', 9);
            if ($updatedAfter > 0) {
                $tb->where('updatetime >', $updatedAfter);
            }
            $total = $tb->countAllResults(false);
            $rows = $tb->orderBy('id asc')->limit($pageSize, ($page - 1) * $pageSize)->get()->getResultArray();

            $list = [];
            foreach ($rows as $r) {
                $d = $this->_db()->table(SITE_ID.'_product_data_0')->where('id', (int)$r['id'])->get()->getRowArray();
                $list[] = [
                    'id' => (int)$r['id'],
                    'model' => (string)$r['title'],
                    'name' => (string)$r['title'],
                    'catid' => (int)$r['catid'],
                    'thumb' => (string)$r['thumb'],
                    'form' => (string)$r['form'],
                    'description' => (string)$r['description'],
                    'payable' => (int)$r['payable'],
                    'price' => (int)$r['payable'] === 1 ? (float)$r['price'] : null,
                    'scene' => (string)($d['scene'] ?? ''),
                    'content' => (string)($d['content'] ?? ''),
                    'params' => $this->_parse_params((string)($d['tech_params'] ?? '')),
                    'sdsUrl' => !empty($r['sds_file']) ? (string)dr_get_file($r['sds_file']) : '',
                    'inputtime' => (int)$r['inputtime'],
                    'updatetime' => (int)$r['updatetime'],
                ];
            }
        } else {
            // FAQ：catid=214；该表无 sds_file（见 P0 踩坑），仅问答文本
            $tb = $this->_db()->table(SITE_ID.'_news')->where('status', 9)->where('catid', 214);
            if ($updatedAfter > 0) {
                $tb->where('updatetime >', $updatedAfter);
            }
            $total = $tb->countAllResults(false);
            $rows = $tb->orderBy('id asc')->limit($pageSize, ($page - 1) * $pageSize)->get()->getResultArray();

            $list = [];
            foreach ($rows as $r) {
                $list[] = [
                    'id' => (int)$r['id'],
                    'question' => (string)$r['title'],
                    'answer' => (string)$r['content'],
                    'inputtime' => (int)$r['inputtime'],
                    'updatetime' => (int)$r['updatetime'],
                ];
            }
        }

        $this->_out(0, 'ok', [
            'type' => $type,
            'list' => $list,
            'pagination' => [
                'page' => $page,
                'pageSize' => $pageSize,
                'total' => (int)$total,
                'hasMore' => $page * $pageSize < (int)$total,
                'updatedAfter' => $updatedAfter,
            ],
        ]);
    }

    /** API-15 会员画像详情 + 行为时间线：ext 宽表 + track 聚合 + 派生 lifecycleStage */
    private function _api_member_insight() {

        $input = \Phpcmf\Service::L('input');
        $this->_rate_limit('api_member_insight', 30, 60);

        $memberId = (int)$input->get('memberId');
        if ($memberId <= 0) {
            $this->_out(50001, 'memberId:required');
        }

        $ext = $this->_db()->table('zy_member_ext')->where('member_id', $memberId)->get()->getRowArray();
        if (!$ext) {
            $this->_out(40400, '会员不存在');
        }

        $db = $this->_db();

        // 埋点聚合（track 无数据时各聚合为 0/空，不报错）
        $eventCounts = [];
        $eventTotal = 0;
        foreach ($db->table('zy_member_track')->select('event_name, COUNT(*) AS c')
            ->where('member_id', $memberId)->groupBy('event_name')->get()->getResultArray() as $r) {
            $eventCounts[(string)$r['event_name']] = (int)$r['c'];
            $eventTotal += (int)$r['c'];
        }

        // topCategories：view_product 的 target 聚合（产品 id/型号），topKeywords：search 的 target
        $topCategories = $this->_track_top($memberId, ['view_product'], 5);
        $topKeywords = $this->_track_top($memberId, ['search', 'search_keyword'], 5);

        $lastActive = (int)($db->table('zy_member_track')->selectMax('inputtime')
            ->where('member_id', $memberId)->get()->getRowArray()['inputtime'] ?? 0);

        $labels = [];
        if (!empty($ext['labels'])) {
            $decoded = json_decode((string)$ext['labels'], true);
            if (is_array($decoded)) {
                $labels = array_values(array_map('strval', $decoded));
            }
        }

        // lifecycleStage 派生口径（与 API-16 圈选一致）：
        //   customer=有订单且近180天有成交；dormant=有订单但超180天无成交；
        //   lead=有寄样/报价无订单；new=无任何转化
        $lifecycle = $this->_lifecycle_stage(
            (int)$ext['order_count'], (int)$ext['form_count'], (int)$ext['last_order_time']
        );

        $profile = [
            'memberId' => (int)$ext['member_id'],
            'phoneMasked' => $this->_mask_phone($ext['phone']),
            'name' => (string)$ext['name'],
            'orderCount' => (int)$ext['order_count'],
            'totalAmount' => (float)$ext['total_amount'],
            'formCount' => (int)$ext['form_count'],
            'firstOrderTime' => (int)$ext['first_order_time'],
            'lastOrderTime' => (int)$ext['last_order_time'],
            'lastFormTime' => (int)$ext['last_form_time'],
            'lastActiveTime' => $lastActive,
            'lifecycleStage' => $lifecycle,
            'rfmLayer' => (string)$ext['rfm_layer'],
            'labels' => $labels,
            'track' => [
                'total' => $eventTotal,
                'eventCounts' => $eventCounts,
                'topCategories' => $topCategories,
                'topKeywords' => $topKeywords,
            ],
        ];

        // 行为时间线（倒序分页）
        $tlPage = max(1, (int)$input->get('timelinePage'));
        $tlSize = (int)$input->get('timelinePageSize');
        if ($tlSize < 1) {
            $tlSize = 20;
        }
        if ($tlSize > 50) {
            $tlSize = 50;
        }

        $tb = $db->table('zy_member_track')->where('member_id', $memberId);
        $tlTotal = $tb->countAllResults(false);
        $rows = $tb->orderBy('inputtime desc, id desc')->limit($tlSize, ($tlPage - 1) * $tlSize)->get()->getResultArray();

        $timeline = [];
        foreach ($rows as $r) {
            $timeline[] = [
                'eventName' => (string)$r['event_name'],
                'eventTarget' => (string)$r['event_target'],
                'deviceId' => (string)$r['device_id'],
                'inputtime' => (int)$r['inputtime'],
            ];
        }

        $this->_out(0, 'ok', [
            'profile' => $profile,
            'timeline' => $timeline,
            'timelinePagination' => [
                'page' => $tlPage,
                'pageSize' => $tlSize,
                'total' => (int)$tlTotal,
                'hasMore' => $tlPage * $tlSize < (int)$tlTotal,
            ],
        ]);
    }

    /** track 事件按 target 聚合 Top N（多事件名合并） */
    private function _track_top($memberId, $eventNames, $limit) {

        $db = $this->_db();
        $rows = $db->table('zy_member_track')->select('event_target, COUNT(*) AS c')
            ->where('member_id', $memberId)->whereIn('event_name', $eventNames)
            ->where('event_target !=', '')
            ->groupBy('event_target')->orderBy('c desc')->limit($limit)
            ->get()->getResultArray();

        $out = [];
        foreach ($rows as $r) {
            $out[] = ['target' => (string)$r['event_target'], 'count' => (int)$r['c']];
        }
        return $out;
    }

    /** lifecycleStage 派生（SQL 口径见 _api_member_segment 的 CASE 表达式，两处必须一致） */
    private function _lifecycle_stage($orderCount, $formCount, $lastOrderTime) {

        if ($orderCount > 0) {
            return $lastOrderTime >= SYS_TIME - 180 * 86400 ? 'customer' : 'dormant';
        }
        return $formCount > 0 ? 'lead' : 'new';
    }

    /**
     * API-16 人群圈选查询（预览）：conditions 支持多条件 AND 组合，
     * labels 为任一命中（OR）；仅返回脱敏样本 ≤50 条，不含完整手机号；
     * 人群包保存与名单导出走后台（segmentId 本地恒为 null）。
     */
    private function _api_member_segment() {

        // JSON 请求体（兼容表单编码回退）
        $raw = file_get_contents('php://input');
        $in = json_decode((string)$raw, true);
        if (!is_array($in)) {
            $in = $_POST;
        }
        $this->_rate_limit('api_member_segment', 10, 60);

        $cond = is_array($in['conditions'] ?? null) ? $in['conditions'] : [];

        $page = max(1, (int)($in['page'] ?? 1));
        $pageSize = (int)($in['pageSize'] ?? 20);
        if ($pageSize < 1) {
            $pageSize = 20;
        }
        if ($pageSize > 50) {
            $pageSize = 50;
        }

        $tb = $this->_db()->table('zy_member_ext');

        // labels：JSON 数组文本列，任一命中（LIKE '%"x"%'，OR）
        $labels = array_values(array_filter(array_map(function ($v) {
            return dr_safe_replace(trim((string)$v));
        }, (array)($cond['labels'] ?? []))));
        if ($labels) {
            $tb->groupStart();
            foreach ($labels as $i => $label) {
                $i === 0 ? $tb->like('labels', '"'.$label.'"') : $tb->orLike('labels', '"'.$label.'"');
            }
            $tb->groupEnd();
        }

        // rfmLayer：精确匹配
        $rfm = dr_safe_replace(trim((string)($cond['rfmLayer'] ?? '')));
        if ($rfm !== '') {
            $tb->where('rfm_layer', $rfm);
        }

        // orderCountMin：≥N
        $orderMin = (int)($cond['orderCountMin'] ?? 0);
        if ($orderMin > 0) {
            $tb->where('order_count >=', $orderMin);
        }

        // lastOrderWithinDays：近 N 天有成交（order_count=0 的 last_order_time=0 天然不命中）
        $withinDays = (int)($cond['lastOrderWithinDays'] ?? 0);
        if ($withinDays > 0) {
            $tb->where('last_order_time >=', SYS_TIME - $withinDays * 86400);
        }

        // lifecycleStage：与 _lifecycle_stage 同口径的 SQL 表达（180 天阈值）
        $stage = strtolower(dr_safe_replace(trim((string)($cond['lifecycleStage'] ?? ''))));
        if ($stage !== '') {
            $cutoff = SYS_TIME - 180 * 86400;
            $map = [
                'new' => 'order_count = 0 AND form_count = 0',
                'lead' => 'form_count > 0 AND order_count = 0',
                'customer' => 'order_count > 0 AND last_order_time >= '.$cutoff,
                'dormant' => 'order_count > 0 AND last_order_time < '.$cutoff,
            ];
            if (!isset($map[$stage])) {
                $this->_out(50001, 'lifecycleStage 仅支持 new/lead/customer/dormant');
            }
            $tb->where($map[$stage]);
        }

        $total = $tb->countAllResults(false);
        $rows = $tb->orderBy('total_amount desc, member_id asc')
            ->limit(min(50, $pageSize), ($page - 1) * $pageSize)
            ->get()->getResultArray();

        $sample = [];
        foreach ($rows as $r) {
            $sample[] = [
                'memberId' => (int)$r['member_id'],
                'phoneMasked' => $this->_mask_phone($r['phone']),
                'name' => (string)$r['name'],
                'orderCount' => (int)$r['order_count'],
                'totalAmount' => (float)$r['total_amount'],
                'rfmLayer' => (string)$r['rfm_layer'],
                'lifecycleStage' => $this->_lifecycle_stage(
                    (int)$r['order_count'], (int)$r['form_count'], (int)$r['last_order_time']
                ),
                'labels' => (function () use ($r) {
                    $d = json_decode((string)($r['labels'] ?? ''), true);
                    return is_array($d) ? array_values(array_map('strval', $d)) : [];
                })(),
            ];
        }

        $this->_out(0, 'ok', [
            'total' => (int)$total,
            'sampleList' => $sample,
            'segmentId' => null, // 人群包保存属后台功能，接口仅预览
            'pagination' => [
                'page' => $page,
                'pageSize' => $pageSize,
                'hasMore' => $page * $pageSize < (int)$total,
            ],
        ]);
    }

    // ==================== 公开只读配置 ====================

    /**
     * 公开只读：站点信息与首页数据条（site/config）
     *
     * 数据源：dr_site.setting（param 优先，缺失回退 config），后台保存后即时生效；
     * stats 由后台「网站信息 → 首页数据条(JSON)」维护，落 setting.param.stats。
     * sampleFee：寄样邮费单价（元/件），与 form/pay 实收同源（Lead::sample_fee），供前端预估展示。
     * 仅输出展示字段，不下发任何密钥/密钥类配置。
     */
    private function _api_site_config() {

        $row = $this->_db()->table('site')->where('id', (int)SITE_ID)->get()->getRowArray();
        $setting = $row ? dr_string2array((string)($row['setting'] ?? '')) : [];
        if (!is_array($setting)) {
            $setting = [];
        }
        $param = isset($setting['param']) && is_array($setting['param']) ? $setting['param'] : [];
        $config = isset($setting['config']) && is_array($setting['config']) ? $setting['config'] : [];
        // 框架 Site::config() 会把 dr_site.name/domain 注入 config.SITE_NAME/SITE_DOMAIN，直读表时补齐
        if (empty($config['SITE_NAME'])) {
            $config['SITE_NAME'] = (string)($row['name'] ?? '');
        }
        if (empty($config['SITE_DOMAIN'])) {
            $config['SITE_DOMAIN'] = (string)($row['domain'] ?? '');
        }

        // param 优先，缺失回退 config，再缺失返回空字符串
        $pick = function (array $keys) use ($param, $config) {
            foreach ($keys as $key) {
                foreach ([$param, $config] as $src) {
                    if (isset($src[$key]) && $src[$key] !== '' && $src[$key] !== null) {
                        return (string)$src[$key];
                    }
                }
            }
            return '';
        };

        $site = [
            'brand'     => $pick(['SITE_NAME', 'brand']),
            'company'   => $pick(['company', 'SITE_COMPANY']),
            'tel'       => $pick(['phone', 'tel']),
            'time'      => $pick(['worktime', 'time']),
            'addr'      => $pick(['addr', 'address']),
            'addrShort' => $pick(['addr_short', 'addrShort']),
            'email'     => $pick(['email']),
            'fax'       => $pick(['fax']),
            'icp'       => $pick(['SITE_ICP']),
            // 品牌标识：与 H5/PC 模板 {SITE_LOGO} 同源，小程序 <image> 需绝对地址
            'logo'      => $this->_api_site_logo($config),
        ];

        // 首页数据条：未配置时返回空数组，不报错、不返回 null
        $statsRaw = '';
        foreach ([$param, $config] as $src) {
            if (isset($src['stats']) && $src['stats'] !== '' && $src['stats'] !== null) {
                $statsRaw = $src['stats'];
                break;
            }
        }
        $statsArr = is_array($statsRaw) ? $statsRaw : dr_string2array((string)$statsRaw);
        $stats = [];
        if (is_array($statsArr)) {
            foreach ($statsArr as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $stats[] = [
                    'num'   => isset($item['num']) ? (string)$item['num'] : '',
                    'label' => isset($item['label']) ? (string)$item['label'] : '',
                ];
            }
        }

        // 寄样邮费单价（元/件），与 form/pay 实收同源（Lead::sample_fee() → config/custom.php zy_sample_fee）
        $sampleFee = round((float)\Phpcmf\Service::M('lead', 'zybiz')->sample_fee(), 2);

        $this->_out(0, 'ok', [
            'site'      => $site,
            'stats'     => $stats,
            'sampleFee' => $sampleFee,
        ]);
    }

    /**
     * 公开只读：品牌标识地址（site/config 内部使用）
     *
     * 数据源与框架 Site::config() 的 SITE_LOGO 同源：后台「系统参数 → 网站信息」中的 logo，
     * 这里输出可直接被小程序 <image> 加载的绝对地址（框架默认是相对路径）。
     * 未配置时返回空字符串，由前端降级为文字品牌名。
     */
    private function _api_site_logo(array $config) {

        $logo = trim((string)($config['logo'] ?? ''));
        if ($logo === '') {
            return '';
        }

        // dr_get_file 第二个参数为 1 时返回绝对地址
        $url = trim((string)dr_get_file($logo, 1));
        if ($url === '') {
            return '';
        }
        if (substr($url, 0, 7) === 'http://' || substr($url, 0, 8) === 'https://') {
            return $url;
        }
        if (substr($url, 0, 1) === '/') {
            return rtrim((string)ROOT_URL, '/') . $url;
        }
        return rtrim((string)ROOT_URL, '/') . '/' . $url;
    }

    /**
     * 公开只读：产品栏目扁平列表（category/list）
     *
     * 数据源：dr_<SITE_ID>_share_category，仅启用且显示的 product 栏目；
     * mid 白名单限制为 product，防止任意栏目探测；后台增改栏目后即时反映。
     */
    private function _api_category_list() {

        $input = \Phpcmf\Service::L('input');
        $mid = strtolower(trim(dr_safe_replace((string)$input->get('mid'))));
        $mid = in_array($mid, ['product'], true) ? $mid : 'product';

        $rows = $this->_db()->table(SITE_ID.'_share_category')
            ->where('mid', $mid)
            ->where('disabled', 0)
            ->where('show', 1)
            ->orderBy('displayorder', 'asc')
            ->orderBy('id', 'asc')
            ->get()
            ->getResultArray();

        $list = [];
        foreach ($rows as $r) {
            $thumb = trim((string)($r['thumb'] ?? ''));
            $list[] = [
                'id'    => (int)$r['id'],
                'pid'   => (int)$r['pid'],
                'name'  => (string)$r['name'],
                'thumb' => $thumb === '' ? '' : (string)dr_file($thumb, 1),
                'sort'  => (int)$r['displayorder'],
            ];
        }

        $this->_out(0, 'ok', [
            'list' => $list,
        ]);
    }

    // ==================== 会员收货地址簿 ====================

    /** 地址簿接口公共前置：未建档拒绝（与 member/profile 同口径） */
    private function _addr_member_id() {

        $memberId = (int)($this->mpUser['member_id'] ?? 0);
        if ($memberId <= 0) {
            $this->_out(40400, '会员档案未建立，请先完成手机号授权');
        }
        return $memberId;
    }

    /** API-17 地址列表：默认在前，倒序 */
    private function _api_address_list() {

        $memberId = $this->_addr_member_id();

        $rows = $this->_db()->table('zy_member_address')
            ->where('uid', $memberId)
            ->orderBy('is_default desc, updatetime desc, id desc')
            ->get()->getResultArray();

        $list = [];
        foreach ($rows as $r) {
            $list[] = $this->_addr_out($r);
        }

        $this->_out(0, 'ok', ['list' => $list]);
    }

    /** 单条地址响应结构（full 拼接与订单 shipAddress 同口径：无分隔符） */
    private function _addr_out($r) {

        $full = $r['province'].$r['city'].$r['district'].$r['detail'];
        return [
            'id'        => (int)$r['id'],
            'name'      => (string)$r['name'],
            'phone'     => (string)$r['phone'],
            'province'  => (string)$r['province'],
            'city'      => (string)$r['city'],
            'district'  => (string)$r['district'],
            'detail'    => (string)$r['detail'],
            'isDefault' => (int)$r['is_default'],
            'full'      => $full,
        ];
    }

    /** 地址字段校验：通过返回规范化数组，失败 _out(41001)（msg 含关键词供前端映射） */
    private function _addr_validate($in) {

        // 姓名：2-20 字，去换行
        $name = preg_replace('/[\r\n]+/', '', trim((string)($in['name'] ?? '')));
        $nameLen = mb_strlen($name);
        if ($nameLen < 2 || $nameLen > 20) {
            $this->_out(41001, '姓名不合法（2-20 字）');
        }

        // 手机号：大陆 11 位
        $phone = trim((string)($in['phone'] ?? ''));
        if (!preg_match('/^1[3-9][0-9]{9}$/', $phone)) {
            $this->_out(41001, '手机号格式不正确');
        }

        // 省/市/区：必填，各 ≤30 字，去换行
        $region = [];
        foreach (['province', 'city', 'district'] as $key) {
            $val = preg_replace('/[\r\n]+/', '', trim((string)($in[$key] ?? '')));
            $valLen = mb_strlen($val);
            if ($valLen < 1 || $valLen > 30) {
                $this->_out(41001, '地址不完整（省市区均必填，各不超过 30 字）');
            }
            $region[$key] = $val;
        }

        // 详细地址：2-150 字，去换行
        $detail = preg_replace('/[\r\n]+/', '', trim((string)($in['detail'] ?? '')));
        $detailLen = mb_strlen($detail);
        if ($detailLen < 2 || $detailLen > 150) {
            $this->_out(41001, '详细地址不合法（2-150 字）');
        }

        if ($nameLen + $detailLen > 0 && mb_strlen($region['province'].$region['city'].$region['district'].$detail) > 255) {
            $this->_out(41001, '地址过长（合计不超过 255 字）');
        }

        return [
            'name' => dr_safe_replace($name),
            'phone' => $phone,
            'province' => dr_safe_replace($region['province']),
            'city' => dr_safe_replace($region['city']),
            'district' => dr_safe_replace($region['district']),
            'detail' => dr_safe_replace($detail),
            'is_default' => ((int)($in['isDefault'] ?? 0) === 1) ? 1 : 0,
        ];
    }

    /** API-18 新增/修改地址（事务：默认地址唯一性 + 上限 20 条） */
    private function _api_address_save() {

        $raw = file_get_contents('php://input');
        $in = json_decode((string)$raw, true);
        if (!is_array($in)) {
            $in = $_POST;
        }
        $this->_rate_limit('api_address_save', 10, 60);

        $memberId = $this->_addr_member_id();
        $id = (int)($in['id'] ?? 0);
        $data = $this->_addr_validate($in);

        // 修改时必须是本人地址
        $old = null;
        if ($id > 0) {
            $old = $this->_addr_find($memberId, $id);
        }

        $db = $this->_db();

        // 上限 20 条（新增时检查，事务外查即可——并发超限由 UI 侧低频操作兜底）
        if ($id <= 0) {
            $total = $db->table('zy_member_address')->where('uid', $memberId)->countAllResults();
            if ($total >= 20) {
                $this->_out(41001, '地址数量已达上限（最多 20 条），请先删除不用的地址');
            }
        }

        $db->transBegin();

        try {
            if ($id > 0) {
                // 修改：isDefault=0 且改的是唯一默认 → 保留默认（避免无默认地址）
                if ($data['is_default'] === 0 && (int)$old['is_default'] === 1) {
                    $others = $db->table('zy_member_address')
                        ->where('uid', $memberId)->where('id !=', $id)->where('is_default', 1)
                        ->countAllResults();
                    if ($others === 0) {
                        $data['is_default'] = 1;
                    }
                }
                $data['updatetime'] = SYS_TIME;
                $db->table('zy_member_address')->where('id', $id)->update($data);
            } else {
                // 第一条自动默认
                $data['is_default'] = ($data['is_default'] === 1 || $db->table('zy_member_address')->where('uid', $memberId)->countAllResults() === 0) ? 1 : $data['is_default'];

                $data['uid'] = $memberId;
                $data['inputtime'] = SYS_TIME;
                $data['updatetime'] = SYS_TIME;
                $db->table('zy_member_address')->insert($data);
                $id = (int)$db->insertID();
            }

            // 默认地址唯一化：清掉其它默认
            if ($data['is_default'] === 1) {
                $db->table('zy_member_address')
                    ->where('uid', $memberId)->where('id !=', $id)
                    ->update(['is_default' => 0]);
            }

            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Zybiz API address/save 异常: '.$e->getMessage());
            $this->_out(50003, '地址保存失败，请稍后再试');
        }

        $this->_out(0, 'ok', ['id' => $id, 'isDefault' => (int)$data['is_default']]);
    }

    /** 查本人地址，非本人/不存在统一 40400（不泄露存在性） */
    private function _addr_find($memberId, $id) {

        $row = $this->_db()->table('zy_member_address')
            ->where('id', $id)->where('uid', $memberId)
            ->get()->getRowArray();
        if (!$row) {
            $this->_out(40400, '地址不存在');
        }
        return $row;
    }

    /** API-19 设默认地址（事务：清其它默认 + 设本条） */
    private function _api_address_set_default() {

        $raw = file_get_contents('php://input');
        $in = json_decode((string)$raw, true);
        if (!is_array($in)) {
            $in = $_POST;
        }

        $memberId = $this->_addr_member_id();
        $id = (int)($in['id'] ?? 0);
        $this->_addr_find($memberId, $id); // 非本人/不存在 → 40400

        $db = $this->_db();
        $db->transBegin();
        try {
            $db->table('zy_member_address')->where('uid', $memberId)->update(['is_default' => 0]);
            $db->table('zy_member_address')->where('id', $id)->update([
                'is_default' => 1,
                'updatetime' => SYS_TIME,
            ]);
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Zybiz API address/set-default 异常: '.$e->getMessage());
            $this->_out(50003, '设置失败，请稍后再试');
        }

        $this->_out(0, 'ok', ['id' => $id]);
    }

    /** API-20 删除地址（删默认后剩余最新一条自动补默认） */
    private function _api_address_delete() {

        $raw = file_get_contents('php://input');
        $in = json_decode((string)$raw, true);
        if (!is_array($in)) {
            $in = $_POST;
        }

        $memberId = $this->_addr_member_id();
        $id = (int)($in['id'] ?? 0);
        $row = $this->_addr_find($memberId, $id); // 非本人/不存在 → 40400

        $db = $this->_db();
        $db->transBegin();
        try {
            $db->table('zy_member_address')->where('id', $id)->delete();

            // 删的是默认：剩余最新一条补默认（updatetime desc, id desc 的第一条）
            if ((int)$row['is_default'] === 1) {
                $latest = $db->table('zy_member_address')
                    ->where('uid', $memberId)
                    ->orderBy('updatetime desc, id desc')
                    ->limit(1)->get()->getRowArray();
                if ($latest) {
                    $db->table('zy_member_address')->where('id', (int)$latest['id'])->update([
                        'is_default' => 1,
                        'updatetime' => SYS_TIME,
                    ]);
                }
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'Zybiz API address/delete 异常: '.$e->getMessage());
            $this->_out(50003, '删除失败，请稍后再试');
        }

        $this->_out(0, 'ok', ['id' => $id]);
    }
}
