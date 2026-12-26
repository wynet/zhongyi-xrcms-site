const cfg = require('../config/index');
const api = require('./api');

/**
 * 运行时站点配置（site/config + category/list）
 * - 启动/进页时拉取后台配置，成功后写本地缓存，下次冷启动先用缓存避免闪动
 * - 接口失败、字段为空时逐项回退 config/index.js，弱网或后端未部署新接口时页面照常展示
 */

const CACHE_KEY = 'zy_site_cfg_v1';
const REFRESH_INTERVAL = 60000;

const DEFAULT_SITE = cfg.site || {};
const DEFAULT_STATS = Array.isArray(cfg.stats) ? cfg.stats : [];
const DEFAULT_LINES = Array.isArray(cfg.lines) ? cfg.lines : [];
const DEFAULT_CAT_NAMES = cfg.catNames || {};
const FALLBACK_IMG = (DEFAULT_LINES[0] && DEFAULT_LINES[0].img) || '';

function pickText(raw, key, fallback) {
  const v = raw && raw[key] !== undefined && raw[key] !== null ? String(raw[key]).trim() : '';
  return v || fallback || '';
}

function normalizeSite(raw) {
  return {
    brand: pickText(raw, 'brand', DEFAULT_SITE.brand),
    company: pickText(raw, 'company', DEFAULT_SITE.company),
    tel: pickText(raw, 'tel', DEFAULT_SITE.tel),
    time: pickText(raw, 'time', DEFAULT_SITE.time),
    addr: pickText(raw, 'addr', DEFAULT_SITE.addr),
    addrShort: pickText(raw, 'addrShort', DEFAULT_SITE.addrShort),
    email: pickText(raw, 'email', DEFAULT_SITE.email),
    fax: pickText(raw, 'fax', DEFAULT_SITE.fax),
    icp: pickText(raw, 'icp', DEFAULT_SITE.icp)
  };
}

function normalizeStats(raw) {
  if (!Array.isArray(raw) || !raw.length) {
    return DEFAULT_STATS.slice();
  }
  const list = [];
  raw.forEach(function (it) {
    if (!it) return;
    const num = it.num !== undefined && it.num !== null ? String(it.num).trim() : '';
    const label = it.label !== undefined && it.label !== null ? String(it.label).trim() : '';
    if (num || label) list.push({ num: num, label: label });
  });
  return list.length ? list : DEFAULT_STATS.slice();
}

function localLineMap() {
  const map = {};
  DEFAULT_LINES.forEach(function (l) {
    if (l && l.id) map[l.id] = l;
  });
  return map;
}

/** 把 category/list 扁平数组转成前端 lines + catNames（取「产品中心」下的子栏目，按 sort,id 排序） */
function buildLines(rawList) {
  if (!Array.isArray(rawList) || !rawList.length) return null;
  const valid = rawList
    .filter(function (c) {
      return c && Number(c.id);
    })
    .map(function (c) {
      return {
        id: Number(c.id),
        pid: Number(c.pid) || 0,
        name: String(c.name || ''),
        thumb: c.thumb ? String(c.thumb) : '',
        sort: Number(c.sort) || 0
      };
    });
  if (!valid.length) return null;

  const catNames = Object.assign({}, DEFAULT_CAT_NAMES);
  valid.forEach(function (c) {
    if (c.name) catNames[c.id] = c.name;
  });

  const sorted = valid.slice().sort(function (a, b) {
    return a.sort - b.sort || a.id - b.id;
  });
  const parent = sorted.find(function (c) {
    return c.pid === 0 && (c.id === 213 || c.name === '产品中心');
  });
  const rootId = parent ? parent.id : 213;
  let children = sorted.filter(function (c) {
    return c.pid === rootId;
  });
  if (!children.length) {
    const ids = Object.keys(localLineMap()).map(Number);
    children = sorted.filter(function (c) {
      return ids.indexOf(c.id) !== -1;
    });
  }
  if (!children.length) {
    return { lines: DEFAULT_LINES.slice(), catNames: catNames };
  }

  const local = localLineMap();
  const lines = children.map(function (c) {
    const def = local[c.id] || {};
    return {
      id: c.id,
      name: c.name || def.name || '',
      sub: def.sub || '',
      img: c.thumb || def.img || FALLBACK_IMG
    };
  });
  return { lines: lines, catNames: catNames };
}

const state = {
  site: normalizeSite(null),
  stats: normalizeStats(null),
  lines: DEFAULT_LINES.slice(),
  catNames: Object.assign({}, DEFAULT_CAT_NAMES)
};

let restored = false;
let lastAttempt = 0;
let inFlight = null;

function restore() {
  if (restored) return;
  restored = true;
  try {
    const saved = wx.getStorageSync(CACHE_KEY);
    if (!saved || typeof saved !== 'object' || !saved.site) return;
    state.site = normalizeSite(saved.site);
    state.stats = normalizeStats(saved.stats);
    if (Array.isArray(saved.lines) && saved.lines.length) state.lines = saved.lines;
    if (saved.catNames && typeof saved.catNames === 'object') {
      state.catNames = Object.assign({}, DEFAULT_CAT_NAMES, saved.catNames);
    }
  } catch (e) {
    // 忽略缓存读取异常
  }
}

function persist() {
  try {
    wx.setStorageSync(CACHE_KEY, {
      site: state.site,
      stats: state.stats,
      lines: state.lines,
      catNames: state.catNames
    });
  } catch (e) {
    // 忽略缓存写入异常
  }
}

/** 同步取当前配置（已合并本地兜底），用于页面初始渲染与事件回调 */
function getConfig() {
  restore();
  return {
    site: Object.assign({}, state.site),
    stats: state.stats.slice(),
    lines: state.lines.slice(),
    catNames: Object.assign({}, state.catNames)
  };
}

/** 拉取后台配置；永不 reject，失败时返回当前（兜底）配置 */
function loadConfig(opts) {
  restore();
  const force = !!(opts && opts.force);
  const now = Date.now();
  if (!force && lastAttempt && now - lastAttempt < REFRESH_INTERVAL) {
    return Promise.resolve(getConfig());
  }
  if (inFlight) return inFlight;
  lastAttempt = now;

  inFlight = Promise.all([
    api
      .siteConfig()
      .then(function (body) {
        return (body && body.data) || null;
      })
      .catch(function () {
        return null;
      }),
    api
      .categoryList()
      .then(function (body) {
        return (body && body.data) || null;
      })
      .catch(function () {
        return null;
      })
  ]).then(function (res) {
    const siteData = res[0];
    const catData = res[1];
    let changed = false;
    if (siteData && siteData.site) {
      state.site = normalizeSite(siteData.site);
      state.stats = normalizeStats(siteData.stats);
      changed = true;
    }
    if (catData && catData.list) {
      const built = buildLines(catData.list);
      if (built) {
        state.lines = built.lines;
        state.catNames = built.catNames;
        changed = true;
      }
    }
    if (changed) persist();
    inFlight = null;
    return getConfig();
  });
  return inFlight;
}

module.exports = {
  getConfig: getConfig,
  loadConfig: loadConfig
};
