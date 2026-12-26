const api = require('./api');

/** 调用微信 JSAPI 支付（仅微信端，失败区分用户取消与真实失败） */
function requestPayment(payParams) {
  return new Promise(function (resolve, reject) {
    if (!payParams || typeof wx.requestPayment !== 'function') {
      reject({ code: -1, msg: '支付参数缺失' });
      return;
    }
    wx.requestPayment({
      timeStamp: payParams.timeStamp,
      nonceStr: payParams.nonceStr,
      package: payParams.package,
      signType: payParams.signType || 'RSA',
      paySign: payParams.paySign,
      success: function (res) {
        resolve(res);
      },
      fail: function (err) {
        const msg = (err && err.errMsg) || '';
        if (msg.indexOf('cancel') !== -1) {
          reject({ cancelled: true });
          return;
        }
        reject({ code: -1, msg: '支付未完成' });
      }
    });
  });
}

function sleep(ms) {
  return new Promise(function (resolve) {
    setTimeout(resolve, ms);
  });
}

/** 支付后轮询寄样邮费状态（≤3 次，间隔 1.5s），以服务端记录为准 */
function waitFormPaid(leadId, clientRequestId) {
  const max = 3;
  let count = 0;
  const params = { leadId: leadId };
  if (clientRequestId) {
    params.clientRequestId = clientRequestId;
  }
  function step() {
    return api.formStatus(params).then(function (body) {
      const d = (body && body.data) || {};
      if (Number(d.payStatus) === 2) {
        return d;
      }
      count += 1;
      if (count >= max) {
        return d;
      }
      return sleep(1500).then(step);
    });
  }
  return step();
}

/**
 * 发起寄样邮费支付：form/pay 取参数 → requestPayment → 轮询 form/status
 * clientRequestId：刚提交、尚未绑定手机号时用于证明该记录归属
 * 返回值：{ paid: true } | { paid: false, cancelled: true } | { paid: false, confirming: true }
 * 接口错误（如 41003）直接 reject，由页面用 friendlyError 提示
 */
function payLeadFee(leadId, clientRequestId) {
  const body = { leadId: leadId };
  if (clientRequestId) {
    body.clientRequestId = clientRequestId;
  }
  return api.formPay(body).then(function (res) {
    const d = (res && res.data) || {};
    const fee = Number(d.fee || 0);
    if (d.paid || Number(d.payStatus) === 2) {
      return { paid: true, payStatus: 2, fee: fee };
    }
    if (!d.payParams) {
      return Promise.reject({ code: 41003, msg: '未获取到支付参数' });
    }
    return requestPayment(d.payParams).then(
      function () {
        return waitFormPaid(leadId, clientRequestId).then(function (s) {
          const ps = Number((s && s.payStatus) || 0);
          const curFee = Number((s && s.fee) || fee || 0);
          if (ps === 2) {
            return { paid: true, payStatus: 2, fee: curFee };
          }
          return { paid: false, confirming: true, payStatus: ps, fee: curFee };
        });
      },
      function (err) {
        if (err && err.cancelled) {
          return { paid: false, cancelled: true, fee: fee };
        }
        return Promise.reject(err || { code: -1, msg: '支付未完成' });
      }
    );
  });
}

function fetchFormStatus(leadId, clientRequestId) {
  const params = { leadId: leadId };
  if (clientRequestId) {
    params.clientRequestId = clientRequestId;
  }
  return api.formStatus(params).then(function (body) {
    return (body && body.data) || {};
  });
}

module.exports = {
  payLeadFee: payLeadFee,
  waitFormPaid: waitFormPaid,
  fetchFormStatus: fetchFormStatus
};
