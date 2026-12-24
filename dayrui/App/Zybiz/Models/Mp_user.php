<?php namespace Phpcmf\Model\Zybiz;

/**
 * 小程序用户映射模型（API-08/09 落点，P0 先供 user_token 鉴权链路使用）
 *
 * 物理表：dr_zy_mp_user（openid ↔ member_id ↔ user_token）
 * user_token 有效期默认 7 天滑动续期（天数由后台「API 参数配置」下发）；
 * openid 由 P1 登录接口写入，本表不由客户端直接可见。
 */

class Mp_user extends \Phpcmf\Model {

    protected $tbl = 'zy_mp_user';

    protected function tb() {
        return $this->db->table($this->tbl);
    }

    /** 按 user_token 取有效用户行 */
    public function find_by_token($token) {
        return $this->tb()->where('user_token', (string)$token)->get()->getRowArray();
    }

    /**
     * 滑动续期：剩余有效期不足 $ttl 时顺延 $ttl（幂等写，仅 updatetime 变化可见）
     */
    public function renew_if_needed($row, $ttl) {
        if ((int)$row['token_expire'] - SYS_TIME < $ttl) {
            $this->tb()->where('id', (int)$row['id'])->update([
                'token_expire' => SYS_TIME + $ttl,
                'updatetime' => SYS_TIME,
            ]);
        }
    }

    /**
     * （P1）登录落库：按 (site_id, openid) 查/建，签发 user_token
     * @param int $days 有效期天数（后台可配，默认 7）
     * @return array [code, msg, ['userToken'=>, 'expiresIn'=>, 'isNew'=>]]
     */
    public function login_by_openid($openid, $days = 7) {

        $openid = (string)$openid;
        if ($openid === '') {
            return [0, 'openid 为空', []];
        }
        $days = $days > 0 ? (int)$days : 7;
        $ttl = $days * 86400;

        $now = SYS_TIME;
        $row = $this->tb()->where('site_id', SITE_ID)->where('openid', $openid)->get()->getRowArray();
        if ($row) {
            $token = $row['user_token'];
            $expire = (int)$row['token_expire'];
            if ((string)$token === '' || $expire < $now) {
                $token = bin2hex(random_bytes(32));
                $expire = $now + $ttl;
                $this->tb()->where('id', (int)$row['id'])->update([
                    'user_token' => $token,
                    'token_expire' => $expire,
                    'updatetime' => $now,
                ]);
            }
            return [1, 'ok', ['userToken' => $token, 'expiresIn' => $ttl, 'isNew' => false]];
        }

        $token = bin2hex(random_bytes(32));
        $this->tb()->insert([
            'site_id' => SITE_ID,
            'openid' => $openid,
            'member_id' => 0,
            'user_token' => $token,
            'token_expire' => $now + $ttl,
            'inputtime' => $now,
            'updatetime' => $now,
        ]);
        return [1, 'ok', ['userToken' => $token, 'expiresIn' => $ttl, 'isNew' => true]];
    }
}
