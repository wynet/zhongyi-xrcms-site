const cfg = require('../config/index');

const CODE_RE = /[A-Z]{2,}-[0-9][0-9A-Za-z]*/g;

function pad(n) {
  return n < 10 ? '0' + n : '' + n;
}

/** Unix 秒 → YYYY-MM-DD HH:mm */
function formatTime(ts, withTime) {
  const n = Number(ts);
  if (!n) {
    return '';
  }
  const d = new Date(n * 1000);
  const date = d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
  if (withTime === false) {
    return date;
  }
  return date + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes());
}

function formatDateShort(ts) {
  const n = Number(ts);
  if (!n) {
    return '—';
  }
  const d = new Date(n * 1000);
  return pad(d.getMonth() + 1) + '-' + pad(d.getDate());
}

/** 金额：整数省略小数，否则保留两位 */
function formatMoney(v) {
  const n = Number(v);
  if (!isFinite(n)) {
    return '--';
  }
  if (Math.abs(n - Math.round(n)) < 0.000001) {
    return String(Math.round(n));
  }
  return n.toFixed(2);
}

function formatFileSize(bytes) {
  const n = Number(bytes);
  if (!n || n <= 0) {
    return '';
  }
  if (n < 1024) {
    return n + ' B';
  }
  if (n < 1024 * 1024) {
    return (n / 1024).toFixed(1) + ' KB';
  }
  return (n / 1024 / 1024).toFixed(1) + ' MB';
}

/** 从标题里拆出型号（TC-1601 / 1602）与干净名称（代铬添加剂） */
function extractModel(text) {
  const src = String(text || '').trim();
  const codes = src.match(CODE_RE) || [];
  let code = '';
  if (codes.length === 1) {
    code = codes[0];
  } else if (codes.length > 1) {
    const first = codes[0];
    const dash = first.indexOf('-');
    const prefix = first.slice(0, dash + 1);
    const rest = codes.slice(1, 3).map(function (c) {
      return c.indexOf(prefix) === 0 ? c.slice(prefix.length) : c;
    });
    code = first + ' / ' + rest.join(' / ');
  }
  let title = src;
  if (codes.length) {
    title = src
      .replace(CODE_RE, '')
      .replace(/\s{2,}/g, ' ')
      .replace(/^[\s\/·,，、-]+|[\s\/·,，、-]+$/g, '');
  }
  return { code: code, title: title || src };
}

/** 站点相对路径 → 绝对地址；无图时按 id 轮换本地实拍兜底图 */
function coverUrl(thumb, id, index) {
  if (thumb) {
    if (thumb.indexOf('http://') === 0 || thumb.indexOf('https://') === 0) {
      return thumb;
    }
    return cfg.apiBase + (thumb.charAt(0) === '/' ? thumb : '/' + thumb);
  }
  const seed = Math.abs(parseInt(id, 10) || parseInt(index, 10) + 1 || 1);
  const n = (seed % 11) + 1;
  return '/assets/img/p' + pad(n) + '.jpg';
}

function assetUrl(url) {
  if (!url) {
    return '';
  }
  if (url.indexOf('http://') === 0 || url.indexOf('https://') === 0) {
    return url;
  }
  return cfg.apiBase + (url.charAt(0) === '/' ? url : '/' + url);
}

/** 解码后端富文本里被转义过的 HTML 实体（如 &lt;div&gt;、&quot;） */
function decodeHtmlEntities(str) {
  return String(str || '')
    .replace(/&lt;/gi, '<')
    .replace(/&gt;/gi, '>')
    .replace(/&quot;/gi, '"')
    .replace(/&#0?39;/gi, "'")
    .replace(/&apos;/gi, "'")
    .replace(/&nbsp;/gi, ' ')
    .replace(/&#(\d+);/g, function (m, d) {
      return String.fromCharCode(Number(d));
    })
    .replace(/&#x([0-9a-f]+);/gi, function (m, h) {
      return String.fromCharCode(parseInt(h, 16));
    })
    .replace(/&amp;/gi, '&');
}

/** 富文本：先解实体，再补全图片绝对地址、限制图片宽度、去掉脚本 */
function normalizeHtml(html) {
  if (!html) {
    return '';
  }
  let s = decodeHtmlEntities(html).replace(/\r/g, '');
  s = s.replace(/<script[\s\S]*?<\/script>/gi, '');
  s = s.replace(/(src\s*=\s*["'])\/(?!\/)/gi, '$1' + cfg.apiBase + '/');
  s = s.replace(/<img([^>]*)>/gi, function (m, attrs) {
    const clean = attrs.replace(/\sstyle\s*=\s*(".*?"|'.*?')/gi, '').replace(/\/\s*$/, '');
    return '<img' + clean + ' style="max-width:100%;height:auto;display:block;" />';
  });
  return s;
}

function stripTags(html) {
  return decodeHtmlEntities(html).replace(/<[^>]+>/g, '').replace(/\s+/g, ' ').trim();
}

/** 列表项 → 视图模型（payable=0 服务端不下发 price，这里只按 payable 渲染） */
function mapProduct(raw, index) {
  const src = raw || {};
  const parsed = extractModel(src.name || src.model || '');
  const payable = Number(src.payable) === 1;
  return {
    id: src.id,
    code: parsed.code,
    title: parsed.title,
    rawTitle: src.name || src.model || parsed.title,
    catid: src.catid,
    cover: coverUrl(src.thumb, src.id, index),
    payable: payable,
    price: src.price,
    priceText: payable ? '¥' + formatMoney(src.price) : '询价',
    description: src.description || '',
    form: src.form || ''
  };
}

function uuid() {
  const rand = Math.random().toString(36).slice(2, 10) + Math.random().toString(36).slice(2, 10);
  return 'mp-' + Date.now().toString(36) + '-' + rand;
}

module.exports = {
  formatTime: formatTime,
  formatDateShort: formatDateShort,
  formatMoney: formatMoney,
  formatFileSize: formatFileSize,
  extractModel: extractModel,
  coverUrl: coverUrl,
  assetUrl: assetUrl,
  normalizeHtml: normalizeHtml,
  stripTags: stripTags,
  mapProduct: mapProduct,
  uuid: uuid
};
