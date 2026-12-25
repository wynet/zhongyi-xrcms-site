<?php namespace Phpcmf\Model\Zybiz;

/**
 * 微信开放能力封装（小程序登录 / 手机号 / access_token）—— P1
 *
 * 凭据来源（单一可信源）：官方「订单支付 → 支付接口 → 微信支付」配置的
 * 小程序分组 xcx_appid / xcx_appsecret（与 JSAPI 支付同一个 AppId，保证
 * openid 与支付下单的 appid 一致）。官方未配时回退后台「API 参数配置」
 * 的 mp.wx_appid / mp.wx_secret（仅过渡期使用）。
 *
 * 安全红线：
 * - session_key 不落库、不落日志、不通过网络下发（官方已弃用解密方案，勿启用）
 * - code（登录 / 手机号）均为一次性，微信侧用后即弃，重放由微信返回失败
 * - access_token 缓存文件放 WRITEPATH，权限 0600 意图
 */

class Wx extends \Phpcmf\Model {

    /** 凭据：[appid, secret, mchid, key, source]；未配置返回 [0 前缀错误] */
    public function credentials() {

        $cfg = \Phpcmf\Service::C()->member_cache['payapi']['weixin'] ?? [];
        if (is_array($cfg)) {
            $appid = trim((string)($cfg['xcx_appid'] ?? ''));
            $secret = trim((string)($cfg['xcx_appsecret'] ?? ''));
            $mchid = trim((string)($cfg['mchid'] ?? ''));
            $key = trim((string)($cfg['key'] ?? ''));
            if ($appid !== '' && $secret !== '') {
                return [1, 'ok', [
                    'appid' => $appid,
                    'secret' => $secret,
                    'mchid' => $mchid,
                    'key' => $key,
                    'source' => 'payapi',
                ]];
            }
        }

        // 过渡回退：后台「API 参数配置」mp 组
        $ctrl = \Phpcmf\Service::C();
        $mp = is_object($ctrl) && method_exists($ctrl, 'api_config') ? ($ctrl->api_config()['mp'] ?? []) : [];
        $appid = trim((string)($mp['wx_appid'] ?? ''));
        $secret = trim((string)($mp['wx_secret'] ?? ''));
        if ($appid !== '' && $secret !== '') {
            return [1, 'ok', [
                'appid' => $appid,
                'secret' => $secret,
                'mchid' => '',
                'key' => '',
                'source' => 'zy_api',
            ]];
        }

        return [0, '微信小程序凭据未配置：请在官方后台「订单支付→支付接口→微信支付」的小程序分组填写 xcx_appid/xcx_appsecret（或过渡期在「API 参数配置」填写）', []];
    }

    /**
     * 小程序登录：wx.login 的 code 换 openid（code 一次性，微信侧用后即弃）
     * @return array [1, ok, ['openid'=>, 'unionid'=>]] 或 [0, msg, []]
     */
    public function login($code) {

        $code = trim((string)$code);
        if ($code === '' || strlen($code) > 128) {
            return [0, 'code 缺失或非法', []];
        }

        list($ok, $msg, $cred) = $this->credentials();
        if (!$ok) {
            return [0, $msg, []];
        }

        $url = 'https://api.weixin.qq.com/sns/jscode2session?'
            .http_build_query([
                'appid' => $cred['appid'],
                'secret' => $cred['secret'],
                'js_code' => $code,
                'grant_type' => 'authorization_code',
            ]);
        list($ok, $data, $err) = $this->_http('get', $url);
        if (!$ok) {
            return [0, '微信服务不可达：'.$err, []];
        }
        if (!empty($data['errcode'])) {
            // 40029 code 无效 / 45011 频率限制 / -1 系统繁忙
            return [0, '微信登录失败('.$data['errcode'].'): '.($data['errmsg'] ?? ''), []];
        }
        if (empty($data['openid'])) {
            return [0, '微信登录响应异常', []];
        }

        // session_key 有意丢弃（官方已弃用其解密方案；不落库不落日志）
        return [1, 'ok', [
            'openid' => (string)$data['openid'],
            'unionid' => (string)($data['unionid'] ?? ''),
        ]];
    }

    /**
     * 手机号：getPhoneNumber 组件的 phoneCode 换纯手机号（新版官方方案，
     * 不经 session_key 解密；code 一次性，5 分钟有效）
     * @return array [1, ok, ['phone'=>纯手机号]] 或 [0, msg, []]
     */
    public function phone_number($phoneCode, $openid = '') {

        $phoneCode = trim((string)$phoneCode);
        if ($phoneCode === '' || strlen($phoneCode) > 128) {
            return [0, 'phoneCode 缺失或非法', []];
        }

        list($ok, $msg, $cred) = $this->credentials();
        if (!$ok) {
            return [0, $msg, []];
        }

        list($ok, $token, $err) = $this->access_token($cred);
        if (!$ok) {
            return [0, $err, []];
        }

        $body = ['code' => $phoneCode];
        if ($openid !== '') {
            $body['openid'] = $openid; // 官方建议携带，防跨用户核对
        }
        list($ok, $data, $err) = $this->_http('post', 'https://api.weixin.qq.com/wxa/business/getuserphonenumber?access_token='.urlencode($token), $body);
        if (!$ok) {
            return [0, '微信服务不可达：'.$err, []];
        }
        if ((int)($data['errcode'] ?? -1) !== 0) {
            return [0, '手机号获取失败('.$data['errcode'].'): '.($data['errmsg'] ?? ''), []];
        }
        $phone = (string)($data['phone_info']['purePhoneNumber'] ?? '');
        if (!preg_match('/^1[3-9]\d{9}$/', $phone)) {
            return [0, '微信返回的手机号格式异常', []];
        }

        return [1, 'ok', ['phone' => $phone]];
    }

    /** access_token（全局接口凭证），文件缓存复用，提前 300s 失效 */
    protected function access_token($cred) {

        $file = WRITEPATH.'zy_wx_token.json';
        $cache = is_file($file) ? json_decode((string)@file_get_contents($file), true) : null;
        if (is_array($cache)
            && ($cache['appid'] ?? '') === $cred['appid']
            && (int)($cache['expire'] ?? 0) > SYS_TIME + 300
            && trim((string)($cache['token'] ?? '')) !== '') {
            return [1, (string)$cache['token'], ''];
        }

        $url = 'https://api.weixin.qq.com/cgi-bin/token?'.http_build_query([
            'grant_type' => 'client_credential',
            'appid' => $cred['appid'],
            'secret' => $cred['secret'],
        ]);
        list($ok, $data, $err) = $this->_http('get', $url);
        if (!$ok) {
            return [0, '', '微信服务不可达：'.$err];
        }
        if (empty($data['access_token'])) {
            return [0, '', 'access_token 获取失败('.$data['errcode'].'): '.($data['errmsg'] ?? '')];
        }

        @file_put_contents($file, json_encode([
            'appid' => $cred['appid'],
            'token' => (string)$data['access_token'],
            'expire' => SYS_TIME + (int)($data['expires_in'] ?? 7200),
        ]), LOCK_EX);

        return [1, (string)$data['access_token'], ''];
    }

    /** 轻量 HTTP（curl），返回 [ok, 解码后数组, 错误消息] */
    protected function _http($method, $url, $body = null) {

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        if ($method === 'post') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        }
        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if ($errno) {
            return [false, [], $error];
        }
        $data = json_decode((string)$raw, true);
        if (!is_array($data)) {
            return [false, [], '响应非 JSON'];
        }
        return [true, $data, ''];
    }
}
