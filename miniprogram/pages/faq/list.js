const api = require('../../utils/api');
const fmt = require('../../utils/format');
const req = require('../../utils/request');
const track = require('../../utils/track').track;

Page({
  data: {
    tab: 'faq',
    kwInput: '',
    kw: '',
    faqs: [],
    faqOpen: 0,
    faqPage: 1,
    faqHasMore: false,
    faqTotal: 0,
    faqLoading: true,
    faqError: '',
    faqLoaded: false,
    dls: [],
    dlPage: 1,
    dlHasMore: false,
    dlTotal: 0,
    dlLoading: false,
    dlError: '',
    dlLoaded: false,
    loadingMore: false
  },

  onLoad: function () {
    this._faqSeq = 0;
    this._dlSeq = 0;
  },

  onShow: function () {
    this.syncTab(2);
    const app = getApp();
    const q = app.globalData.faqQuery;
    if (q) {
      app.globalData.faqQuery = null;
      this.setData({ tab: q.tab === 'download' ? 'download' : 'faq', kwInput: '', kw: '' });
    }
    if (this.data.tab === 'faq' && !this.data.faqLoaded) {
      this.reloadFaq();
    } else if (this.data.tab === 'download' && !this.data.dlLoaded) {
      this.reloadDl();
    }
  },

  onPullDownRefresh: function () {
    const p = this.data.tab === 'faq' ? this.reloadFaq() : this.reloadDl();
    p.then(
      function () {
        wx.stopPullDownRefresh();
      },
      function () {
        wx.stopPullDownRefresh();
      }
    );
  },

  onReachBottom: function () {
    if (this.data.loadingMore) {
      return;
    }
    if (this.data.tab === 'faq') {
      this.loadMoreFaq();
    } else {
      this.loadMoreDl();
    }
  },

  syncTab: function (index) {
    if (typeof this.getTabBar === 'function' && this.getTabBar()) {
      this.getTabBar().setData({ selected: index });
    }
  },

  mapFaq: function (raw, index) {
    const n = index + 1;
    return {
      id: raw.id,
      qno: n < 10 ? '0' + n : '' + n,
      question: raw.question || '',
      answer: raw.answer || ''
    };
  },

  mapDl: function (raw) {
    const ext = String(raw.fileExt || '').toUpperCase();
    const sizeText = fmt.formatFileSize(raw.fileSize);
    return {
      id: raw.id,
      title: raw.title || '',
      fileUrl: raw.fileUrl ? fmt.assetUrl(raw.fileUrl) : '',
      hasFile: !!raw.fileUrl,
      ext: ext || 'FILE',
      meta: (sizeText ? sizeText + ' · ' : '') + fmt.formatTime(raw.updatetime, false)
    };
  },

  reloadFaq: function () {
    const self = this;
    const seq = ++this._faqSeq;
    this.setData({
      faqs: [],
      faqOpen: 0,
      faqPage: 1,
      faqHasMore: false,
      faqTotal: 0,
      faqLoading: true,
      faqError: '',
      faqLoaded: true
    });
    const params = { page: 1, pageSize: 10 };
    if (this.data.kw) {
      params.kw = this.data.kw;
    }
    return api
      .faqList(params)
      .then(function (body) {
        if (seq !== self._faqSeq) {
          return;
        }
        const d = body.data || {};
        const list = (d.list || []).map(function (raw, i) {
          return self.mapFaq(raw, i);
        });
        const p = d.pagination || {};
        self.setData({
          faqs: list,
          faqTotal: p.total || 0,
          faqPage: 1,
          faqHasMore: !!p.hasMore,
          faqLoading: false,
          faqOpen: list.length ? 0 : -1
        });
      })
      .catch(function (err) {
        if (seq !== self._faqSeq) {
          return;
        }
        req.reportTrace(err);
        self.setData({ faqLoading: false, faqError: req.friendlyError(err) });
      });
  },

  loadMoreFaq: function () {
    const self = this;
    if (!this.data.faqHasMore || this.data.faqLoading || this.data.loadingMore) {
      return;
    }
    const seq = this._faqSeq;
    const next = this.data.faqPage + 1;
    this.setData({ loadingMore: true });
    const params = { page: next, pageSize: 10 };
    if (this.data.kw) {
      params.kw = this.data.kw;
    }
    api
      .faqList(params)
      .then(function (body) {
        if (seq !== self._faqSeq) {
          return;
        }
        const d = body.data || {};
        const offset = self.data.faqs.length;
        const list = (d.list || []).map(function (raw, i) {
          return self.mapFaq(raw, offset + i);
        });
        const p = d.pagination || {};
        self.setData({
          faqs: self.data.faqs.concat(list),
          faqPage: next,
          faqHasMore: !!p.hasMore,
          loadingMore: false
        });
      })
      .catch(function (err) {
        if (seq !== self._faqSeq) {
          return;
        }
        req.reportTrace(err);
        self.setData({ loadingMore: false });
        wx.showToast({ title: req.friendlyError(err), icon: 'none' });
      });
  },

  reloadDl: function () {
    const self = this;
    const seq = ++this._dlSeq;
    this.setData({
      dls: [],
      dlPage: 1,
      dlHasMore: false,
      dlTotal: 0,
      dlLoading: true,
      dlError: '',
      dlLoaded: true
    });
    const params = { page: 1, pageSize: 10 };
    if (this.data.kw) {
      params.kw = this.data.kw;
    }
    return api
      .downloadList(params)
      .then(function (body) {
        if (seq !== self._dlSeq) {
          return;
        }
        const d = body.data || {};
        const list = (d.list || []).map(function (raw) {
          return self.mapDl(raw);
        });
        const p = d.pagination || {};
        self.setData({
          dls: list,
          dlTotal: p.total || 0,
          dlPage: 1,
          dlHasMore: !!p.hasMore,
          dlLoading: false
        });
      })
      .catch(function (err) {
        if (seq !== self._dlSeq) {
          return;
        }
        req.reportTrace(err);
        self.setData({ dlLoading: false, dlError: req.friendlyError(err) });
      });
  },

  loadMoreDl: function () {
    const self = this;
    if (!this.data.dlHasMore || this.data.dlLoading) {
      return;
    }
    const seq = this._dlSeq;
    const next = this.data.dlPage + 1;
    this.setData({ loadingMore: true });
    const params = { page: next, pageSize: 10 };
    if (this.data.kw) {
      params.kw = this.data.kw;
    }
    api
      .downloadList(params)
      .then(function (body) {
        if (seq !== self._dlSeq) {
          return;
        }
        const d = body.data || {};
        const list = (d.list || []).map(function (raw) {
          return self.mapDl(raw);
        });
        const p = d.pagination || {};
        self.setData({
          dls: self.data.dls.concat(list),
          dlPage: next,
          dlHasMore: !!p.hasMore,
          loadingMore: false
        });
      })
      .catch(function (err) {
        if (seq !== self._dlSeq) {
          return;
        }
        req.reportTrace(err);
        self.setData({ loadingMore: false });
        wx.showToast({ title: req.friendlyError(err), icon: 'none' });
      });
  },

  switchTab: function (e) {
    const tab = e.currentTarget.dataset.tab;
    if (tab === this.data.tab) {
      return;
    }
    this.setData({ tab: tab, loadingMore: false });
    if (tab === 'faq') {
      if (!this.data.faqLoaded || this.data.kw) {
        this.reloadFaq();
      }
    } else if (!this.data.dlLoaded || this.data.kw) {
      this.reloadDl();
    }
  },

  onKeywordInput: function (e) {
    this.setData({ kwInput: e.detail.value });
  },

  onSearch: function () {
    const kw = (this.data.kwInput || '').trim();
    this.setData({ kw: kw });
    if (this.data.tab === 'faq') {
      this.reloadFaq();
    } else {
      this.reloadDl();
    }
  },

  onClearKw: function () {
    this.setData({ kwInput: '', kw: '' });
    if (this.data.tab === 'faq') {
      this.reloadFaq();
    } else {
      this.reloadDl();
    }
  },

  toggleFaq: function (e) {
    const idx = Number(e.currentTarget.dataset.index);
    this.setData({ faqOpen: this.data.faqOpen === idx ? -1 : idx });
  },

  openFile: function (e) {
    const idx = Number(e.currentTarget.dataset.index);
    const item = this.data.dls[idx];
    if (!item) {
      return;
    }
    if (!item.hasFile) {
      wx.showToast({ title: '资料整理中，请稍候', icon: 'none' });
      return;
    }
    track('download', item.title);
    wx.showLoading({ title: '打开中' });
    wx.downloadFile({
      url: item.fileUrl,
      success: function (res) {
        wx.hideLoading();
        if (res.statusCode !== 200 || !res.tempFilePath) {
          wx.showToast({ title: '文件下载失败', icon: 'none' });
          return;
        }
        const opt = {
          filePath: res.tempFilePath,
          showMenu: true,
          fail: function () {
            wx.showToast({ title: '文件打开失败', icon: 'none' });
          }
        };
        if (/^(PDF|DOC|DOCX|XLS|XLSX|PPT|PPTX)$/.test(item.ext)) {
          opt.fileType = item.ext.toLowerCase();
        }
        wx.openDocument(opt);
      },
      fail: function () {
        wx.hideLoading();
        wx.showToast({ title: '文件下载失败', icon: 'none' });
      }
    });
  },

  retry: function () {
    if (this.data.tab === 'faq') {
      this.reloadFaq();
    } else {
      this.reloadDl();
    }
  }
});
