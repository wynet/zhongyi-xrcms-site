import api from './api.js';

/** 调用微信 JSAPI 支付（仅微信小程序端支持，其余端拒绝并交由页面提示） */
function requestPayment(payParams) {
  return new Promise((resolve, reject) => {
    // #ifdef MP-WEIXIN
    if (!payParams || typeof uni.requestPayment !== 'function') {
      reject({ code: -1, msg: '支付参数缺失' });
      return;
    }
    uni.requestPayment({
      provider: 'wxpay',
      timeStamp: String(payParams.timeStamp || ''),
      nonceStr: payParams.nonceStr || '',
      package: payParams.package || '',
      signType: payParams.signType || 'RSA',
      paySign: payParams.paySign || '',
      success: resolve,
      fail: (err) => {
        const msg = (err && err.errMsg) || '';
        reject(msg.indexOf('cancel') !== -1 ? { cancelled: true } : { code: -1, msg: '支付未完成' });
      }
    });
    // #endif
    // #ifndef MP-WEIXIN
    reject({ code: -1, msg: '当前端暂不支持微信支付' });
    // #endif
  });
}

function sleep(ms) {
  return new Promise((resolve) => setTimeout(resolve, ms));
}

/** 支付后轮询寄样邮费状态（≤3 次，间隔 1.5s），以服务端记录为准 */
export function waitFormPaid(leadId, clientRequestId) {
  const max = 3;
  let count = 0;
  const params = { leadId };
  if (clientRequestId) params.clientRequestId = clientRequestId;
  const step = () =>
    api.formStatus(params).then((body) => {
      const d = (body && body.data) || {};
      if (Number(d.payStatus) === 2) return d;
      count += 1;
      if (count >= max) return d;
      return sleep(1500).then(step);
    });
  return step();
}

/**
 * 发起寄样邮费支付：form/pay 取参数 → requestPayment → 轮询 form/status
 * clientRequestId：刚提交、尚未绑定手机号时用于证明该记录归属
 * 返回值：{ paid: true } | { paid: false, cancelled: true } | { paid: false, confirming: true }
 * 接口错误（如 41003）直接 reject，由页面用 friendlyError 提示
 */
export function payLeadFee(leadId, clientRequestId) {
  const body = { leadId };
  if (clientRequestId) body.clientRequestId = clientRequestId;
  return api.formPay(body).then((res) => {
    const d = (res && res.data) || {};
    const fee = Number(d.fee || 0);
    if (d.paid || Number(d.payStatus) === 2) {
      return { paid: true, payStatus: 2, fee };
    }
    if (!d.payParams) {
      return Promise.reject({ code: 41003, msg: '未获取到支付参数' });
    }
    return requestPayment(d.payParams).then(
      () =>
        waitFormPaid(leadId, clientRequestId).then((s) => {
          const ps = Number((s && s.payStatus) || 0);
          const curFee = Number((s && s.fee) || fee || 0);
          return ps === 2
            ? { paid: true, payStatus: 2, fee: curFee }
            : { paid: false, confirming: true, payStatus: ps, fee: curFee };
        }),
      (err) => {
        if (err && err.cancelled) return { paid: false, cancelled: true, fee };
        return Promise.reject(err || { code: -1, msg: '支付未完成' });
      }
    );
  });
}

export function fetchFormStatus(leadId, clientRequestId) {
  const params = { leadId };
  if (clientRequestId) params.clientRequestId = clientRequestId;
  return api.formStatus(params).then((body) => (body && body.data) || {});
}
