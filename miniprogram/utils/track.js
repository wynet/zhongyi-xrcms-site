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
  api.trackEvent({ events: batch }).catch(function (err) {
    // P1 未上线：40400/40001 直接关闭埋点，不打扰主流程
    if (err && (err.code === 40400 || err.code === 40001)) {
      disabled = true;
      queue.length = 0;
    }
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
