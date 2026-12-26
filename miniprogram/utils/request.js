const cfg = require('../config/index');

const TOKEN_KEY = 'zy_user_token';
let loginTask = null;

function getStoredToken() {
  return wx.getStorageSync(TOKEN_KEY) || cfg.devUserToken || '';
}

function setStoredToken(token) {
  if (token) {
    wx.setStorageSync(TOKEN_KEY, token);
  }
}

function clearStoredToken() {
  wx.removeStorageSync(TOKEN_KEY);
}

let apiPathCache = '';

/**
 * ThinkCMF 对手机 UA 访问 /index.php 会 301 到 /mobile/index.php，
 * 小程序跟随 301 时会把 POST 降级为 GET，导致接口报「请求方式不正确，该接口要求 POST」。
 * 因此手机端直连 /mobile/index.php，PC 端微信（windows/mac/linux）走 /index.php。
 */
function getApiPath() {
  if (apiPathCache) {
    return apiPathCache;
  }
  let platform = '';
  try {
    const info = wx.getSystemInfoSync();
    platform = String((info && info.platform) || '').toLowerCase();
  } catch (e) {
    // 获取失败时按移动端处理
  }
  apiPathCache =
    platform === 'windows' || platform === 'mac' || platform === 'linux'
      ? cfg.apiPathPc || cfg.apiPath
      : cfg.apiPath;
  return apiPathCache;
}

/**
 * 基础请求：统一拼入口、带 X-API-Token / Bearer，统一 {code,msg,data,traceId}
 */
function rawRequest(opt) {
  const action = opt.action;
  const method = opt.method || 'GET';
  const data = opt.data || {};
  const header = {
    'X-API-Token': cfg.appToken,
    'Content-Type': 'application/json'
  };
  const token = opt.auth ? getStoredToken() : '';
  if (token) {
    header.Authorization = 'Bearer ' + token;
  }
  // POST 显式序列化 JSON（服务端按 application/json 解析）
  const payload = method === 'POST' ? JSON.stringify(data) : data;

  return new Promise(function (resolve, reject) {
    wx.request({
      url: cfg.apiBase + getApiPath() + action,
      method: method,
      data: payload,
      header: header,
      timeout: opt.timeout || 15000,
      dataType: 'json',
      success: function (res) {
        const body = res.data || {};
        // 业务错误可能伴随 HTTP 401/429，统一以响应体 code 为准
        if (typeof body.code === 'undefined') {
          var code = res.statusCode || -1;
          if (code === 401) {
            code = 40001;
          } else if (code === 429) {
            code = 50002;
          }
          reject({ code: code, msg: 'HTTP ' + res.statusCode, traceId: '' });
          return;
        }
        if (body.code === 0) {
          resolve(body);
          return;
        }
        reject(body);
      },
      fail: function (err) {
        reject({ code: -1, msg: (err && err.errMsg) || 'network error', traceId: '' });
      }
    });
  });
}

/**
 * 静默登录（API-08，P1）：40002 时重登一次并重放原请求，防死循环
 * P1 未上线时接口会返回 40400/50001，此时保留原错误，不弹窗打扰
 */
function silentLogin() {
  if (loginTask) {
    return loginTask;
  }
  loginTask = new Promise(function (resolve) {
    wx.login({
      success: function (r) {
        if (!r.code) {
          resolve('');
          return;
        }
        rawRequest({ action: 'user/login', method: 'POST', data: { code: r.code } })
          .then(function (body) {
            const token = body.data && body.data.userToken;
            if (token) {
              setStoredToken(token);
              resolve(token);
            } else {
              resolve('');
            }
          })
          .catch(function () {
            resolve('');
          });
      },
      fail: function () {
        resolve('');
      }
    });
  });
  loginTask.then(function () {
    loginTask = null;
  });
  return loginTask;
}

/**
 * 业务请求：自动处理 40002 静默重登一次
 * 返回完整响应体 {code,msg,data,traceId}
 */
function request(opt) {
  return rawRequest(opt).catch(function (err) {
    if (err && err.code === 40002 && opt.auth && !opt.noRelogin) {
      return silentLogin().then(function (token) {
        if (token) {
          return rawRequest(opt);
        }
        throw err;
      });
    }
    throw err;
  });
}

/**
 * 把错误码翻译成面向用户的提示（msg 为开发者描述，不直接透出）
 */
function friendlyError(err) {
  const code = err && err.code;
  const msg = (err && err.msg) || '';
  if (code === -1) {
    return '网络异常，请检查网络后重试';
  }
  if (code === 40001) {
    return '服务配置异常，请联系客服';
  }
  if (code === 40002) {
    return '登录状态已失效，请重新进入小程序';
  }
  if (code === 40003) {
    return '请求校验失败，请检查手机时间后重试';
  }
  if (code === 40400) {
    return '内容不存在或已下架';
  }
  if (code === 41001) {
    if (msg.indexOf('数量已达上限') !== -1) return '地址数量已达上限（最多 20 条），请先删除不用的地址';
    if (msg.indexOf('地址过长') !== -1) return '地址过长（合计不超过 255 字）';
    if (msg.indexOf('详细地址') !== -1) return '请填写详细地址（2-150 字）';
    if (msg.indexOf('地址不完整') !== -1) return '请选择完整的省市区';
    if (msg.indexOf('姓名') !== -1) return '请填写正确的收货人姓名（2-20字）';
    if (msg.indexOf('手机号') !== -1) return '请填写正确的手机号';
    if (msg.indexOf('地址') !== -1) return '请填写完整的收货地址';
    if (msg.indexOf('数量') !== -1) return '购买数量超出范围（1-999）';
    if (msg.indexOf('规格') !== -1) return '请选择商品规格';
    if (msg.indexOf('缺少产品') !== -1 || msg.indexOf('产品不存在') !== -1) return '商品信息异常，请返回重新进入';
    return '该产品仅支持询价，请联系客服';
  }
  if (code === 41002) {
    return '订单支付信息异常，请返回重新下单';
  }
  if (code === 41003) {
    return '微信支付暂不可用，请稍后重试或联系客服';
  }
  if (code === 41100) {
    return '登录状态异常，请重新进入小程序';
  }
  if (code === 50101) {
    return '微信授权失败，请稍后重试或联系客服';
  }
  if (code === 42001 || code === 42002) {
    return '订单状态已变化，请刷新后查看';
  }
  if (code === 43001) {
    return '请求冲突，请重新提交';
  }
  if (code === 50001) {
    // 具体业务提示必须先于「手机号」等宽泛关键词判断，否则重复提交提示会被误报为手机号格式错误
    if (msg.indexOf('刚刚已提交') !== -1 || msg.indexOf('请勿重复提交') !== -1) return '该手机号刚刚已提交，请勿重复提交';
    if (msg.indexOf('提交过于频繁') !== -1) return '提交过于频繁，请稍后再试';
    if (msg.indexOf('clientRequestId') !== -1) return '提交标识缺失，请重试';
    if (msg.indexOf('手机号') !== -1) return '请填写正确的手机号';
    if (msg.indexOf('收货') !== -1 || msg.indexOf('地址') !== -1) return '请填写完整的收货地址';
    if (msg.indexOf('请求方式') !== -1) return '请求异常，请重新编译小程序后重试';
    if (msg.indexOf('提交失败') !== -1 || msg.indexOf('提交异常') !== -1) return '提交失败，请稍后重试';
    return '请检查填写内容后重试';
  }
  if (code === 50002) {
    return '操作太频繁，请稍后再试';
  }
  if (code === 50003) {
    return '服务暂时不可用，请稍后重试';
  }
  return '加载失败，请稍后重试';
}

function reportTrace(err) {
  if (err && err.traceId) {
    console.warn('[api]', err.code, err.msg, 'traceId=' + err.traceId);
  }
}

module.exports = {
  request: request,
  rawRequest: rawRequest,
  friendlyError: friendlyError,
  reportTrace: reportTrace,
  getStoredToken: getStoredToken,
  setStoredToken: setStoredToken,
  clearStoredToken: clearStoredToken
};
