<?php namespace Phpcmf\Controllers;

/**
 * 订单控制器 —— PC 端下单/结果/mock 回调（T2-08）
 *
 * 路由：
 *   POST index.php?s=zybiz&c=order&m=create   创建订单并返回收银台地址
 *   GET  index.php?s=zybiz&c=order&m=result   支付结果页（按单号查状态）
 *   POST index.php?s=zybiz&c=order&m=mock_notify  仅 IS_DEV：mock 支付回调
 *   POST index.php?s=zybiz&c=order&m=cancel       取消待支付订单
 *
 * 合规：payable=0 的产品在 Order::create / Pay_order::pay_before 双层拒绝；
 *       前台模板层（T2-01 show.html）不渲染可购入口（FR-PAY-04）。
 */

class Order extends \Phpcmf\Common {

    /**
     * 创建订单（PC 表单 AJAX 提交）
     */
    public function create() {

        if (!IS_POST && !IS_AJAX) {
            $this->_json(0, '请求方式不正确');
        }

        $in = \Phpcmf\Service::L('input');
        // V-03：type/amount 不接受客户端传入（前台仅产品直购，金额服务端计价）
        $rt = \Phpcmf\Service::M('pay_lib', 'zybiz')->create_and_pay([
            'type' => 'product',
            'product_id' => (int)$in->post('product_id'),
            'sku_id' => (int)$in->post('sku_id'),
            'num' => (int)$in->post('num'),
            'contact_name' => (string)$in->post('contact_name'),
            'contact_phone' => (string)$in->post('contact_phone'),
            'client_request_id' => (string)$in->post('client_request_id'),
            'uid' => (int)($this->uid ?? 0),
            'username' => (string)($this->member['username'] ?? ''),
        ]);

        if (!$rt[0]) {
            $this->_json(0, $rt[1]);
        }
        $this->_json(1, $rt[1], $rt[2]);
    }

    /**
     * 支付结果页（官方收银台支付完成跳回）
     */
    public function result() {

        $sn = dr_safe_replace((string)\Phpcmf\Service::L('input')->get('sn'));
        $order = $sn ? \Phpcmf\Service::M('order', 'zybiz')->find_by_sn($sn) : null;

        \Phpcmf\Service::V()->assign([
            'order' => $order,
            'status_name' => $order ? (\Phpcmf\Model\Zybiz\Order::$statusName[$order['status']] ?? '未知') : '',
            'meta_title' => '支付结果'.SITE_SEOJOIN.SITE_NAME,
        ]);
        \Phpcmf\Service::V()->display('order_result.html');
    }

    /**
     * 订单支付状态查询（结果页轮询 AJAX，只回状态不回敏感字段）
     */
    public function status() {

        $sn = dr_safe_replace((string)\Phpcmf\Service::L('input')->get('sn'));
        $order = $sn ? \Phpcmf\Service::M('order', 'zybiz')->find_by_sn($sn) : null;
        if (!$order) {
            $this->_json(0, '订单不存在');
        }
        $this->_json(1, 'ok', [
            'status' => (int)$order['status'],
            'paytime' => (int)$order['paytime'],
        ]);
    }

    /**
     * 取消待支付订单
     */
    public function cancel() {

        if (!IS_POST && !IS_AJAX) {
            $this->_json(0, '请求方式不正确');
        }
        $in = \Phpcmf\Service::L('input');
        $sn = (string)$in->post('order_sn');
        $token = (string)$in->post('token');
        $order = $sn ? \Phpcmf\Service::M('order', 'zybiz')->find_by_sn($sn) : null;
        if (!$order) {
            $this->_json(0, '订单不存在');
        }
        if ((int)$order['status'] !== 0) {
            $this->_json(0, '仅待支付订单可取消');
        }
        // V-04：游客订单取消必须凭建单时下发的 cancel_token（防枚举单号取消他人订单）
        if ($token === '' || !hash_equals((string)$order['cancel_token'], $token)) {
            $this->_json(0, '取消凭据无效');
        }
        $rt = \Phpcmf\Service::M('order', 'zybiz')->cancel($order['id'], $token, $this->uid !== null ? (int)$this->uid : null);
        $this->_json($rt ? 1 : 0, $rt ? '订单已取消' : '取消失败');
    }

    /**
     * mock 支付回调（仅 IS_DEV；与真实回调同一官方路径）
     */
    public function mock_notify() {

        if (!IS_DEV) {
            $this->_json(0, 'mock 仅限开发环境');
        }
        if (!IS_POST && !IS_AJAX) {
            $this->_json(0, '请求方式不正确');
        }
        $sn = (string)\Phpcmf\Service::L('input')->post('order_sn');
        $rt = \Phpcmf\Service::M('pay_lib', 'zybiz')->mock_notify($sn);
        $this->_json((int)$rt[0], $rt[1], $rt[2]);
    }

    /**
     * 日终对账（仅 IS_DEV；正式版走后台计划任务 T2-09）
     */
    public function reconcile() {

        if (!IS_DEV) {
            $this->_json(0, '仅限开发环境');
        }
        $day = (string)\Phpcmf\Service::L('input')->get('day');
        $this->_json(1, '对账完成', \Phpcmf\Service::M('pay_lib', 'zybiz')->reconcile($day ?: null));
    }
}
