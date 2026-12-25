const api = require('./api');

let disabled = false;
const queue = [];
let timer = null;

function flush() {
  timer = null;
  if (disabled || !queue.length) {
    return;
  }
  const batch = queue.splice(0, 20);
  // API-14 一次请求只收一条事件（eventId 幂等），逐条上报
  batch.forEach(function (ev) {
    api.trackEvent(ev).catch(function (err) {
      // 接口不可用（未知 action / 密钥无效）时关闭埋点，不打扰主流程
      if (err && (err.code === 40400 || err.code === 40001)) {
        disabled = true;
        queue.length = 0;
      }
    });
  });
}

/**
 * 行为埋点（API-14，P1）：fire-and-forget，失败静默，不阻塞任何主流程
 * 事件白名单：view_product / view_faq / search / download / form_submit / order_create
 */
function track(event, target) {
  if (disabled || !event) {
    return;
  }
  let deviceId = '';
  try {
    deviceId = getApp().globalData.deviceId || '';
  } catch (e) {}
  queue.push({
    eventId: 'ev-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 10),
    event: event,
    target: String(target || ''),
    deviceId: deviceId,
    ts: Date.now()
  });
  if (!timer) {
    timer = setTimeout(flush, 1200);
  }
}

module.exports = { track: track };
