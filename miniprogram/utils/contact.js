/**
 * 常用联系人 / 收货信息本地记忆（仅存本机，不上云）
 * 申请寄样、申请报价、确认订单共用，避免每次重复填写
 */
const KEY = 'zy_contact';

function readContact() {
  try {
    const v = wx.getStorageSync(KEY);
    return v && typeof v === 'object' ? v : {};
  } catch (e) {
    return {};
  }
}

function saveContact(patch) {
  if (!patch) return;
  const next = Object.assign({}, readContact());
  if (patch.name) next.name = String(patch.name).trim();
  if (patch.phone) next.phone = String(patch.phone).trim();
  if (Array.isArray(patch.region) && patch.region.length) {
    const detail = (patch.detailAddr || '').trim();
    next.region = patch.region.slice(0);
    next.regionText = patch.regionText || patch.region.join(' / ');
    next.detailAddr = detail;
    next.full = patch.full ? String(patch.full).trim() : patch.region.join('') + detail;
  } else if (patch.full) {
    const full = String(patch.full).trim();
    // 新的整段地址与旧记录不同，丢弃旧的省市区/详细地址，避免下次回填错位
    if (next.full && next.full !== full) {
      next.region = [];
      next.regionText = '';
      next.detailAddr = '';
    }
    next.full = full;
  }
  try {
    wx.setStorageSync(KEY, next);
  } catch (e) {}
}

module.exports = {
  readContact: readContact,
  saveContact: saveContact
};
