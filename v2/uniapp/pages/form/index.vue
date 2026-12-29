<template>
  <view class="page">
    <zy-nav :title="pageTitle" theme="light" :back="true" />

    <!-- 成功态 -->
    <view v-if="done" class="done">
      <view class="done-ring"><view class="done-check"></view></view>
      <text class="done-title">{{ doneTitle }}</text>
      <text class="done-p">{{ doneDesc }}</text>
      <text v-if="doneLeadId" class="done-id mono">受理编号 #{{ doneLeadId }}</text>

      <!-- 寄样邮费待支付：与购买一样在线直接支付 -->
      <view v-if="isFeePending" class="fee-box">
        <view class="fee-row">
          <text class="fee-label">寄样邮费</text>
          <text class="fee-amt mono">¥{{ doneFeeText }}</text>
        </view>
        <text class="fee-hint">{{ payConfirming ? '支付结果确认中，可点击下方刷新状态' : '支付后业务专员将尽快安排寄样，后续下单可协商抵扣该笔运费' }}</text>
        <view v-if="payError" class="fee-err">{{ payError }}</view>
        <view
          class="btn btn-pri btn-block fee-btn"
          :class="{ 'btn-disabled': paying }"
          hover-class="pressed"
          @tap="onPayFee"
        >{{ paying ? '支付处理中…' : (payConfirming ? '刷新支付状态' : '立即支付 ¥' + doneFeeText) }}</view>
      </view>

      <view class="done-btns">
        <template v-if="isFeePending">
          <view class="btn btn-ghost" hover-class="pressed" @tap="goRecords">查看寄样记录</view>
          <view class="btn btn-ghost" hover-class="pressed" @tap="goHome">返回首页</view>
        </template>
        <template v-else>
          <view class="btn btn-pri" hover-class="pressed" @tap="goHome">返回首页</view>
          <view v-if="isSample && isFeePaid" class="btn btn-ghost" hover-class="pressed" @tap="goRecords">查看寄样记录</view>
          <view v-else class="btn btn-ghost" hover-class="pressed" @tap="resetForm">再填一条</view>
        </template>
      </view>
      <view v-if="isFeePending || isFeePaid" class="done-link" hover-class="pressed" @tap="resetForm">再填一条</view>
      <view class="done-tel" hover-class="pressed" @tap="callTel">着急？直接致电 0755-84067419</view>
    </view>

    <template v-else>
      <!-- 页头 -->
      <view class="form-head">
        <text class="form-en mono">{{ isSample ? 'SAMPLE REQUEST' : 'QUOTE REQUEST' }}</text>
        <text class="form-title">{{ isSample ? '申请寄样' : '申请报价' }}</text>
        <text class="form-p">{{ isSample ? '提供贴近产线的样品试用，技术工程师一对一跟进调校。' : '描述您的工艺与需求，业务人员将尽快提供正式报价。' }}</text>
      </view>

      <!-- 三步流程提示 -->
      <view class="steps">
        <text class="step on">1 {{ steps[0] }}</text>
        <text class="step-arrow">›</text>
        <text class="step">2 {{ steps[1] }}</text>
        <text class="step-arrow">›</text>
        <text class="step">3 {{ steps[2] }}</text>
      </view>

      <!-- 已选产品（缩略图清单）+ 预估邮费 -->
      <view class="chosen-wrap">
        <view class="chosen-head">
          <text class="chosen-title">{{ isSample ? '已选产品' : '需求产品' }}</text>
          <text class="chosen-sub mono">{{ selectedCount ? selectedCount + ' 件 · 可移除' : '可多选' }}</text>
        </view>
        <view v-if="selectedList.length" class="chosen">
          <view v-for="opt in selectedList" :key="opt.value" class="chosen-item">
            <image v-if="opt.img" class="chosen-img" :src="opt.img" mode="aspectFill" :lazy-load="true" />
            <view class="chosen-tx">
              <text v-if="opt.code" class="chosen-code mono">{{ opt.code }}</text>
              <text class="chosen-name">{{ opt.title || opt.label }}</text>
            </view>
            <text class="chosen-x" @tap.stop="removeSelected(opt.value)">×</text>
          </view>
        </view>
        <view class="add-more" hover-class="pressed" @tap="openProductPicker">{{ selectedList.length ? '＋ 继续添加产品（可搜索、可多选）' : '＋ 选择需求产品（可搜索、可多选）' }}</view>
        <input
          v-if="showManual"
          class="field-input mt16"
          :value="modelInput"
          maxlength="60"
          placeholder="请输入其他产品型号 / 名称"
          placeholder-class="ph"
          placeholder-style="color:#8fa3c0"
          @input="onModelInput"
        />
        <view v-if="isSample && estimateCount > 0" class="fee-est">
          <view class="fee-est-main">
            <text class="fee-est-k">预计寄样邮费</text>
            <text class="fee-est-v mono">¥ {{ estimatedFeeText }}</text>
          </view>
          <view class="fee-est-side">
            <text class="fee-est-line">{{ estimateCount }} 件 × ¥{{ sampleFee }}/件</text>
            <text class="fee-est-line">后续下单可抵扣 · 以提交后计算为准</text>
          </view>
        </view>
      </view>

      <view class="form-card">
        <view v-if="showWxFill" class="wx-fill" hover-class="pressed" @tap="importAddress">
          <view class="wx-fill-badge mono">WX</view>
          <view class="wx-fill-main">
            <text class="wx-fill-title">{{ isSample ? '一键填入微信收货信息' : '一键填入微信联系人' }}</text>
            <text class="wx-fill-sub">{{ isSample ? '自动填写联系人、手机号、收货地区与详细地址，可再修改' : '自动填写联系人姓名与手机号，可再修改' }}</text>
          </view>
          <view class="wx-fill-ar"></view>
        </view>

        <view class="field">
          <view class="field-label">联系人<text class="field-req">*</text></view>
          <input
            class="field-input"
            :value="name"
            maxlength="20"
            placeholder="您的姓名"
            placeholder-class="ph"
            placeholder-style="color:#a9bad2"
            @input="onNameInput"
          />
        </view>

        <view class="field">
          <view class="field-label">手机号<text class="field-req">*</text></view>
          <input
            class="field-input"
            type="number"
            :value="phone"
            maxlength="11"
            placeholder="用于业务联系"
            placeholder-class="ph"
            placeholder-style="color:#a9bad2"
            @input="onPhoneInput"
          />
        </view>

        <template v-if="isSample">
          <view class="field">
            <view class="field-label">收货地区<text class="field-req">*</text></view>
            <view class="addr-row">
              <picker class="addr-picker" mode="region" :value="region" @change="onRegionChange">
                <view class="field-picker" :class="{ 'is-empty': !regionText }">
                  <text class="picker-text">{{ regionText || '选择省 / 市 / 区' }}</text>
                  <view class="field-arrow"></view>
                </view>
              </picker>
              <view class="addr-import" hover-class="pressed" @tap="openAddressBook">地址簿</view>
              <view class="addr-import" hover-class="pressed" @tap="importAddress">微信地址</view>
            </view>
          </view>
          <view class="field">
            <view class="field-label">详细地址<text class="field-req">*</text></view>
            <input
              class="field-input"
              :value="detailAddr"
              maxlength="120"
              placeholder="街道 / 乡镇、门牌号"
              placeholder-class="ph"
              placeholder-style="color:#a9bad2"
              @input="onDetailAddrInput"
            />
          </view>
        </template>

        <view class="field">
          <view class="field-label">备注</view>
          <textarea
            class="field-textarea"
            :value="remark"
            maxlength="500"
            placeholder="基材 / 工艺现状 / 期望膜色"
            placeholder-class="ph"
            placeholder-style="color:#a9bad2"
            @input="onRemarkInput"
          />
        </view>

        <view v-if="errorMsg" class="msg msg-err">{{ errorMsg }}</view>

        <view
          class="btn btn-pri btn-block submit"
          :class="{ 'btn-disabled': submitting }"
          hover-class="pressed"
          @tap="onSubmit"
        >{{ submitting ? '提交中…' : submitText }}</view>
        <text class="form-tip">提交即同意《隐私政策》· 信息仅用于业务跟进</text>
      </view>
    </template>

    <!-- 产品多选弹层 -->
    <view v-if="pickerVisible" class="sheet-mask" @tap="closeProductPicker">
      <view class="sheet" @tap.stop>
        <view class="sheet-head">
          <text class="sheet-title">选择需求产品</text>
          <text class="sheet-sub">可多选，已选 {{ tempSelected.length + (tempManual ? 1 : 0) }} 项</text>
        </view>
        <view class="sheet-search">
          <input
            class="sheet-input"
            :value="productKeyword"
            maxlength="30"
            confirm-type="search"
            placeholder="搜索产品名称 / 型号"
            placeholder-style="color:#a9bad2"
            @input="onProductKeywordInput"
            @confirm="onProductSearchConfirm"
          />
        </view>
        <view class="sheet-cats">
          <view class="sheet-cat" :class="{ on: productCat === 0 }" hover-class="pressed" @tap="onProductCat(0)">全部</view>
          <view
            v-for="c in productCats"
            :key="c.id"
            class="sheet-cat"
            :class="{ on: productCat === c.id }"
            hover-class="pressed"
            @tap="onProductCat(c.id)"
          >{{ c.name }}</view>
        </view>
        <view class="opt opt-manual" :class="{ on: tempManual }" hover-class="pressed" @tap="toggleTempManual">
          <view class="opt-check"><text v-if="tempManual">✓</text></view>
          <text class="opt-text">其他型号 / 手动填写</text>
        </view>
        <scroll-view
          scroll-y
          class="sheet-body"
          :key="productListKey"
          lower-threshold="80"
          @scrolltolower="loadMoreProducts"
        >
          <view
            v-for="opt in productOptions"
            :key="opt.value"
            class="opt"
            :class="{ on: tempSelected.indexOf(opt.value) !== -1 }"
            hover-class="pressed"
            @tap="toggleTemp(opt.value)"
          >
            <view class="opt-check"><text v-if="tempSelected.indexOf(opt.value) !== -1">✓</text></view>
            <image v-if="opt.img" class="opt-img" :src="opt.img" mode="aspectFill" :lazy-load="true" />
            <text class="opt-text">{{ opt.label }}</text>
          </view>
          <view v-if="productLoading" class="sheet-empty">加载中…</view>
          <view v-else-if="productError" class="sheet-empty sheet-retry" hover-class="pressed" @tap="retryProducts">
            {{ productError }}，点击重试
          </view>
          <view v-else-if="!productOptions.length" class="sheet-empty">没有匹配的产品，可勾选上方手动填写</view>
          <view v-else-if="!productHasMore" class="sheet-empty">没有更多了</view>
          <view v-else class="sheet-empty">上拉加载更多</view>
        </scroll-view>
        <view class="sheet-foot">
          <view class="sheet-btn ghost" hover-class="pressed" @tap="closeProductPicker">取消</view>
          <view class="sheet-btn pri" hover-class="pressed" @tap="confirmProductPicker">确定（{{ tempSelected.length + (tempManual ? 1 : 0) }}）</view>
        </view>
      </view>
    </view>
  </view>
</template>

<script>
import api from '../../common/api.js';
import appConfig from '../../common/appConfig.js';
import cfg from '../../common/config.js';
import fmt from '../../common/format.js';
import nav from '../../common/nav.js';
import { getStoredToken, friendlyError, reportTrace } from '../../common/request.js';
import { readContact, saveContact } from '../../common/contact.js';
import { payLeadFee, fetchFormStatus } from '../../common/formPay.js';
import { track } from '../../common/track.js';
import ZyNav from '../../components/zy-nav.vue';

export default {
  components: { ZyNav },
  data() {
    return {
      type: 'quote',
      isSample: false,
      pageTitle: '申请报价',
      productOptions: [],
      productCache: {},
      productCats: [],
      productCat: 0,
      productPage: 1,
      productHasMore: false,
      productLoading: false,
      productError: '',
      productListKey: 0,
      prefillModel: '',
      selectedValues: [],
      tempSelected: [],
      tempManual: false,
      pickerVisible: false,
      productKeyword: '',
      showManual: false,
      modelInput: '',
      name: '',
      phone: '',
      region: [],
      regionText: '',
      detailAddr: '',
      remark: '',
      sourcePage: 'mp:form',
      sampleFee: Number(cfg.sampleFee) || 10,
      canChooseAddr: false,
      submitting: false,
      errorMsg: '',
      done: false,
      doneLeadId: 0,
      doneDup: false,
      doneFee: 0,
      donePayStatus: 0,
      paying: false,
      payConfirming: false,
      payError: ''
    };
  },

  onLoad(options) {
    options = options || {};
    const type = options.type === 'sample' ? 'sample' : 'quote';
    const model = options.model ? decodeURIComponent(options.model) : '';
    const source = options.source ? decodeURIComponent(options.source) : 'mp:form';
    this._clientRequestId = fmt.uuid();
    this.type = type;
    this.isSample = type === 'sample';
    this.pageTitle = type === 'sample' ? '申请寄样' : '申请报价';
    this.modelInput = '';
    this.showManual = false;
    this.sourcePage = source;
    this.canChooseAddr = typeof uni.chooseAddress === 'function';
    this.restoreContact();
    // 产品快捷选择（product/pick-list）：分页 + 服务端搜索 + 分类
    this.prefillModel = model || '';
    this._prefillDone = !model;
    this._prefillBusy = false;
    this._reqSeq = 0;
    this._searchTimer = null;
    const localLines = Array.isArray(cfg.lines) ? cfg.lines : [];
    this.productCats = localLines
      .filter((c) => c && Number(c.id))
      .map((c) => ({ id: Number(c.id), name: c.name || '' }));
    appConfig
      .loadConfig()
      .then((ac) => {
        const lines = (ac && ac.lines) || [];
        if (lines.length) {
          this.productCats = lines.map((c) => ({ id: Number(c.id), name: c.name || '' }));
        }
      })
      .catch(() => {});
    this.reloadProducts();
    this.syncSampleFee();
  },

  onUnload() {
    if (this._searchTimer) {
      clearTimeout(this._searchTimer);
      this._searchTimer = null;
    }
  },

  onShow() {
    this.consumePickedAddress();
    this.syncSampleFee();
  },

  computed: {
    steps() {
      return this.isSample ? ['选产品', '填收货', '付邮费'] : ['填需求', '提交', '等报价'];
    },
    selectedList() {
      return (this.selectedValues || []).map((v) => {
        const hit = (this.productCache && this.productCache[v]) || (this.productOptions || []).find((o) => o.value === v);
        const label = hit ? hit.label : v;
        const parsed = fmt.extractModel(label);
        return {
          value: v,
          label,
          title: parsed.title,
          code: parsed.code,
          img: hit ? hit.img : ''
        };
      });
    },
    selectedCount() {
      return (this.selectedValues || []).length;
    },
    // 预估件数：已选产品 + 手动填写（去重、上限 20，与提交逻辑一致）
    estimateCount() {
      const out = [];
      (this.selectedValues || []).forEach((v) => {
        const s = String(v || '').trim();
        if (s && out.indexOf(s) === -1) out.push(s);
      });
      if (this.showManual) {
        const m = (this.modelInput || '').trim();
        if (m && out.indexOf(m) === -1) out.push(m);
      }
      return out.slice(0, 20).length;
    },
    estimatedFeeText() {
      return fmt.formatMoney(this.estimateCount * this.sampleFee);
    },
    submitText() {
      if (this.isSample) {
        return this.estimateCount > 0 ? '提交并去支付 · ¥' + this.estimatedFeeText : '提交寄样申请';
      }
      return '提交报价申请';
    },
    showWxFill() {
      if (!this.canChooseAddr) return false;
      return !this.name || !this.phone || (this.isSample && (!this.regionText || !this.detailAddr));
    },
    isFeePending() {
      return this.done && this.isSample && Number(this.doneFee) > 0 && Number(this.donePayStatus) === 1;
    },
    isFeePaid() {
      return this.done && this.isSample && Number(this.doneFee) > 0 && Number(this.donePayStatus) === 2;
    },
    doneTitle() {
      if (this.isFeePending) return '请支付寄样邮费';
      if (this.isFeePaid) return '邮费已支付';
      return '提交成功';
    },
    doneDesc() {
      if (this.isSample) {
        if (this.isFeePaid) return '寄样邮费已支付，业务专员将尽快为您安排寄样';
        if (this.isFeePending) return '支付寄样邮费后，业务专员将尽快为您安排寄样';
        return '寄样申请已收到，业务专员将尽快与您确认地址与寄样安排';
      }
      return this.doneDup ? '该申请此前已提交，我们已收到您的需求' : '报价申请已收到，业务人员将尽快与您联系';
    },
    doneFeeText() {
      return fmt.formatMoney(this.doneFee);
    }
  },

  methods: {
    // 预估邮费单价：以后台 site/config.sampleFee 为准（后台调价后预估同步），拿不到用本地兜底
    syncSampleFee() {
      appConfig
        .loadConfig()
        .then((ac) => {
          const n = Number(ac && ac.sampleFee);
          if (n > 0) this.sampleFee = n;
        })
        .catch(() => {});
    },

    restoreContact() {
      const c = readContact();
      if (c.name) this.name = c.name;
      if (c.phone) this.phone = c.phone;
      if (this.isSample) {
        if (Array.isArray(c.region) && c.region.length) {
          this.region = c.region.slice(0);
          this.regionText = c.regionText || c.region.join(' / ');
        }
        if (c.detailAddr) this.detailAddr = c.detailAddr;
      }
      if (!this.name) this.fillNameFromProfile();
    },

    fillNameFromProfile() {
      if (!getStoredToken()) return;
      api
        .memberProfile()
        .then((body) => {
          const p = body && body.data;
          if (p && p.name && !this.name) {
            this.name = String(p.name).trim();
          }
        })
        .catch(() => {});
    },

    // 产品快捷选择：分页 + 服务端搜索 + 推荐排序（product/pick-list）
    reloadProducts() {
      this._reqSeq = (this._reqSeq || 0) + 1;
      this.productPage = 1;
      this.productHasMore = false;
      this.productOptions = [];
      this.productError = '';
      this.productListKey = (this.productListKey || 0) + 1;
      this.fetchProductPage(this._reqSeq, false);
    },

    fetchProductPage(seq, append) {
      const page = append ? this.productPage + 1 : 1;
      const params = { page, pageSize: 20, catid: this.productCat ? this.productCat : 213 };
      const kw = String(this.productKeyword || '').trim().slice(0, 30);
      if (kw) params.kw = kw;
      this.productLoading = true;
      this.productError = '';
      api
        .pickList(params)
        .then((body) => {
          if (seq !== this._reqSeq) return;
          const data = (body && body.data) || {};
          const list = Array.isArray(data.list) ? data.list : [];
          const existing = append ? this.productOptions.slice(0) : [];
          const seen = {};
          existing.forEach((o) => {
            seen[o.value] = 1;
          });
          const nextOpts = [];
          const cache = Object.assign({}, this.productCache);
          list.forEach((raw, idx) => {
            const title = String((raw && raw.title) || '').trim();
            if (!title || seen[title]) return;
            seen[title] = 1;
            const opt = {
              value: title,
              label: title,
              id: raw.id,
              catid: Number(raw.catid) || 0,
              img: fmt.coverUrl(raw.thumb, raw.id, idx)
            };
            nextOpts.push(opt);
            cache[title] = opt;
          });
          this.productCache = cache;
          this.productOptions = append ? existing.concat(nextOpts) : nextOpts;
          const pg = data.pagination || {};
          this.productPage = Number(pg.page) || page;
          this.productHasMore = !!pg.hasMore;
          this.productLoading = false;
          if (!append && !this._prefillDone && this.prefillModel) {
            this.resolvePrefill();
          }
        })
        .catch((err) => {
          if (seq !== this._reqSeq) return;
          reportTrace(err);
          this.productLoading = false;
          this.productError = (err && err.msg) ? String(err.msg) : '加载失败';
          if (!append && !this._prefillDone && this.prefillModel) {
            this.applyPrefillManual();
          }
        });
    },

    loadMoreProducts() {
      if (this.productLoading || !this.productHasMore || this.productError) return;
      this.fetchProductPage(this._reqSeq, true);
    },

    retryProducts() {
      if (this.productError && !this.productOptions.length) {
        this.reloadProducts();
        return;
      }
      if (this.productError) {
        this.productError = '';
        this.loadMoreProducts();
      }
    },

    onProductCat(id) {
      const next = Number(id) || 0;
      if (next === this.productCat) return;
      this.productCat = next;
      this.reloadProducts();
    },

    resolvePrefill() {
      if (this._prefillDone || this._prefillBusy || !this.prefillModel) return;
      const target = this.prefillModel;
      const hit = (this.productOptions || []).find((o) => o.value === target || o.label === target);
      if (hit) {
        this._prefillDone = true;
        if (this.selectedValues.indexOf(hit.value) === -1) {
          this.selectedValues = [hit.value];
        }
        return;
      }
      this._prefillBusy = true;
      const kw = target.slice(0, 30);
      api
        .pickList({ page: 1, pageSize: 20, catid: 213, kw })
        .then((body) => {
          this._prefillBusy = false;
          if (this._prefillDone) return;
          const data = (body && body.data) || {};
          const list = Array.isArray(data.list) ? data.list : [];
          let found = null;
          const cache = Object.assign({}, this.productCache);
          list.forEach((raw, idx) => {
            const title = String((raw && raw.title) || '').trim();
            if (!title) return;
            const opt = {
              value: title,
              label: title,
              id: raw.id,
              catid: Number(raw.catid) || 0,
              img: fmt.coverUrl(raw.thumb, raw.id, idx)
            };
            if (!cache[title]) cache[title] = opt;
            if (!found && title === target) found = opt;
          });
          this.productCache = cache;
          this._prefillDone = true;
          if (found) {
            if (!(this.productOptions || []).some((o) => o.value === found.value)) {
              this.productOptions = [found].concat(this.productOptions || []);
            }
            if (this.selectedValues.indexOf(found.value) === -1) {
              this.selectedValues = [found.value];
            }
          } else {
            this.applyPrefillManual();
          }
        })
        .catch(() => {
          this._prefillBusy = false;
          if (this._prefillDone) return;
          this.applyPrefillManual();
        });
    },

    applyPrefillManual() {
      this._prefillDone = true;
      this.showManual = true;
      this.modelInput = this.prefillModel;
    },

    onNameInput(e) {
      this.name = e.detail.value;
    },

    onPhoneInput(e) {
      this.phone = e.detail.value;
    },

    onRemarkInput(e) {
      this.remark = e.detail.value;
    },

    onModelInput(e) {
      this.modelInput = e.detail.value;
    },

    openProductPicker() {
      this.tempSelected = (this.selectedValues || []).slice(0);
      this.tempManual = !!this.showManual;
      this.productKeyword = '';
      this.productCat = 0;
      this.pickerVisible = true;
      this.reloadProducts();
    },

    closeProductPicker() {
      if (this._searchTimer) {
        clearTimeout(this._searchTimer);
        this._searchTimer = null;
      }
      this.pickerVisible = false;
    },

    onProductKeywordInput(e) {
      this.productKeyword = e.detail.value;
      if (this._searchTimer) clearTimeout(this._searchTimer);
      this._searchTimer = setTimeout(() => {
        this._searchTimer = null;
        if (this.pickerVisible) this.reloadProducts();
      }, 350);
    },

    onProductSearchConfirm() {
      if (this._searchTimer) {
        clearTimeout(this._searchTimer);
        this._searchTimer = null;
      }
      if (this.pickerVisible) this.reloadProducts();
    },

    toggleTemp(val) {
      const idx = this.tempSelected.indexOf(val);
      if (idx !== -1) {
        this.tempSelected.splice(idx, 1);
        return;
      }
      const total = this.tempSelected.length + (this.tempManual ? 1 : 0);
      if (total >= 20) {
        uni.showToast({ title: '最多选择 20 个产品', icon: 'none' });
        return;
      }
      this.tempSelected.push(val);
    },

    toggleTempManual() {
      if (!this.tempManual && this.tempSelected.length >= 20) {
        uni.showToast({ title: '最多选择 20 个产品', icon: 'none' });
        return;
      }
      this.tempManual = !this.tempManual;
    },

    confirmProductPicker() {
      this.selectedValues = this.tempSelected.slice(0);
      this.showManual = !!this.tempManual;
      this.pickerVisible = false;
      this.errorMsg = '';
    },

    removeSelected(val) {
      const idx = this.selectedValues.indexOf(val);
      if (idx !== -1) this.selectedValues.splice(idx, 1);
    },

    onRegionChange(e) {
      const region = e.detail.value || [];
      this.region = region;
      this.regionText = region.join(' / ');
    },

    onDetailAddrInput(e) {
      this.detailAddr = e.detail.value;
    },

    openAddressBook() {
      uni.navigateTo({ url: '/pages/address/list?select=1' });
    },

    consumePickedAddress() {
      let picked = null;
      try {
        picked = uni.getStorageSync('zy_pick_address');
        if (picked) uni.removeStorageSync('zy_pick_address');
      } catch (e) {}
      if (!picked || typeof picked !== 'object') return;
      if (picked.name) this.name = picked.name;
      if (picked.phone) this.phone = picked.phone;
      const region = [picked.province, picked.city, picked.district].filter(Boolean);
      if (region.length) {
        this.region = region;
        this.regionText = region.join(' / ');
      }
      if (picked.detail !== undefined) this.detailAddr = picked.detail || '';
      this.errorMsg = '';
    },

    importAddress() {
      if (typeof uni.chooseAddress !== 'function') {
        uni.showToast({ title: '可手动填写地区与详细地址', icon: 'none' });
        return;
      }
      uni.chooseAddress({
        success: (res) => {
          const region = [res.provinceName, res.cityName, res.countyName].filter(Boolean);
          const detailAddr = res.detailInfo || '';
          this.region = region;
          this.regionText = region.join(' / ');
          this.detailAddr = detailAddr;
          if (res.userName) this.name = res.userName;
          if (res.telNumber) this.phone = res.telNumber;
          saveContact({
            name: this.name,
            phone: this.phone,
            region,
            regionText: this.regionText,
            detailAddr,
            full: region.join('') + detailAddr
          });
        },
        fail: (err) => {
          const msg = (err && err.errMsg) || '';
          if (msg.indexOf('cancel') !== -1) return;
          uni.showToast({ title: '未获取到微信地址，可手动填写', icon: 'none' });
        }
      });
    },

    currentModels() {
      const out = [];
      (this.selectedValues || []).forEach((v) => {
        const s = String(v || '').trim();
        if (s && out.indexOf(s) === -1) out.push(s);
      });
      if (this.showManual) {
        const m = (this.modelInput || '').trim();
        if (m && out.indexOf(m) === -1) out.push(m);
      }
      return out.slice(0, 20);
    },

    showError(msg) {
      this.errorMsg = msg;
    },

    onSubmit() {
      if (this.submitting) return;
      const name = (this.name || '').trim();
      const phone = (this.phone || '').trim();
      this.errorMsg = '';
      if (!name) {
        this.showError('请填写联系人姓名');
        return;
      }
      if (!/^1[3-9]\d{9}$/.test(phone)) {
        this.showError('请填写正确的手机号');
        return;
      }
      let shipAddress = '';
      if (this.isSample) {
        if (!this.regionText) {
          this.showError('请选择收货地区');
          return;
        }
        const detail = (this.detailAddr || '').trim();
        if (!detail) {
          this.showError('请填写详细地址');
          return;
        }
        shipAddress = this.region.join('/') + '/' + detail;
      }
      const productModels = this.currentModels();
      const body = {
        formType: this.type,
        clientRequestId: this._clientRequestId,
        name,
        phone,
        productModel: productModels,
        shipAddress,
        remark: (this.remark || '').trim(),
        sourcePage: this.sourcePage || 'mp:form'
      };
      const contactPatch = { name, phone };
      if (this.isSample) {
        contactPatch.region = this.region;
        contactPatch.regionText = this.regionText;
        contactPatch.detailAddr = this.detailAddr;
      }
      saveContact(contactPatch);
      this.submitting = true;
      api
        .formSubmit(body)
        .then((res) => {
          const d = res.data || {};
          track('form_submit', productModels.join('、') || name);
          this.submitting = false;
          this.done = true;
          this.doneLeadId = d.leadId || 0;
          this.doneDup = !!d.duplicated;
          this.doneFee = Number(d.fee || 0);
          this.donePayStatus = Number(d.payStatus || 0);
          this.paying = false;
          this.payConfirming = false;
          this.payError = '';
        })
        .catch((err) => {
          reportTrace(err);
          this.submitting = false;
          if (err && err.code === 43001) {
            this._clientRequestId = fmt.uuid();
          }
          this.showError(friendlyError(err));
        });
    },

    resetForm() {
      this._clientRequestId = fmt.uuid();
      this.done = false;
      this.doneLeadId = 0;
      this.doneDup = false;
      this.doneFee = 0;
      this.donePayStatus = 0;
      this.paying = false;
      this.payConfirming = false;
      this.payError = '';
      this.errorMsg = '';
      this.remark = '';
    },

    onPayFee() {
      if (this.paying || !this.doneLeadId) return;
      this.payError = '';
      if (this.payConfirming) {
        this.paying = true;
        fetchFormStatus(this.doneLeadId, this._clientRequestId)
          .then((d) => {
            this.paying = false;
            if (Number(d.fee || 0) > 0) this.doneFee = Number(d.fee);
            if (Number(d.payStatus) === 2) {
              this.donePayStatus = 2;
              this.payConfirming = false;
              uni.showToast({ title: '邮费已支付', icon: 'success' });
            } else {
              uni.showToast({ title: '暂未确认到支付结果，请稍后重试', icon: 'none' });
            }
          })
          .catch((err) => {
            reportTrace(err);
            this.paying = false;
            this.payError = friendlyError(err);
          });
        return;
      }
      this.paying = true;
      payLeadFee(this.doneLeadId, this._clientRequestId)
        .then((r) => {
          this.paying = false;
          if (r && Number(r.fee || 0) > 0) this.doneFee = Number(r.fee);
          if (r && r.paid) {
            this.donePayStatus = 2;
            this.payConfirming = false;
            track('form_fee_paid', 'lead:' + this.doneLeadId);
            uni.showToast({ title: '邮费已支付', icon: 'success' });
            return;
          }
          if (r && r.cancelled) {
            uni.showToast({ title: '已取消支付', icon: 'none' });
            return;
          }
          if (r && r.confirming) {
            this.payConfirming = true;
            uni.showToast({ title: '支付确认中，请稍后刷新', icon: 'none' });
          }
        })
        .catch((err) => {
          reportTrace(err);
          this.paying = false;
          this.payError = friendlyError(err);
        });
    },

    goHome() {
      uni.reLaunch({ url: '/pages/index/index' });
    },

    goRecords() {
      uni.navigateTo({ url: '/packageForm/pages/records/index' });
    },

    callTel() {
      nav.callTel();
    }
  }
};
</script>

<style>
.form-head {
  padding: 32rpx 32rpx 24rpx;
}

.form-en {
  display: block;
  font-size: 19rpx;
  color: var(--blue);
  letter-spacing: 2rpx;
}

.form-title {
  display: block;
  margin-top: 10rpx;
  font-size: 42rpx;
  font-weight: 800;
  color: var(--ink);
  letter-spacing: 1rpx;
  line-height: 1.3;
}

.form-p {
  display: block;
  margin-top: 12rpx;
  font-size: 24rpx;
  color: var(--muted);
  line-height: 1.75;
}

/* 三步流程 */
.steps {
  display: flex;
  align-items: center;
  gap: 8rpx;
  padding: 0 32rpx 20rpx;
}

.step {
  flex: 1;
  text-align: center;
  height: 54rpx;
  line-height: 54rpx;
  border-radius: 12rpx;
  background: #eaf2fd;
  font-size: 21rpx;
  color: #5b7394;
}

.step.on {
  background: #2f6fe8;
  color: #ffffff;
  font-weight: 700;
}

.step-arrow {
  flex-shrink: 0;
  font-size: 22rpx;
  color: #cfe0f8;
}

/* 已选产品清单 */
.chosen-wrap {
  margin: 0 32rpx 22rpx;
}

.chosen-head {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  margin-bottom: 12rpx;
}

.chosen-title {
  font-size: 25rpx;
  font-weight: 800;
  color: #14294b;
}

.chosen-sub {
  font-size: 19rpx;
  color: #5b7394;
}

.chosen {
  background: #ffffff;
  border: 2rpx solid #e3edf9;
  border-radius: 20rpx;
  overflow: hidden;
}

.chosen-item {
  display: flex;
  align-items: center;
  padding: 14rpx 18rpx;
  border-bottom: 2rpx solid #f1f6fd;
}

.chosen-item:last-child {
  border-bottom: 0;
}

.chosen-img {
  width: 76rpx;
  height: 84rpx;
  flex-shrink: 0;
  margin-right: 16rpx;
  border-radius: 12rpx;
  background: #eef4fc;
  border: 2rpx solid #e3ecfa;
}

.chosen-tx {
  flex: 1;
  min-width: 0;
}

.chosen-code {
  display: block;
  font-size: 19rpx;
  font-weight: 700;
  color: #2f6fe8;
  line-height: 1.4;
}

.chosen-name {
  display: block;
  margin-top: 2rpx;
  font-size: 25rpx;
  font-weight: 700;
  color: #14294b;
  line-height: 1.4;
  word-break: break-all;
}

.chosen-x {
  flex-shrink: 0;
  padding: 0 10rpx 0 16rpx;
  font-size: 34rpx;
  line-height: 1;
  color: #8fa3c0;
}

.add-more {
  margin-top: 14rpx;
  height: 76rpx;
  line-height: 72rpx;
  text-align: center;
  border: 2rpx dashed #d9b592;
  border-radius: 16rpx;
  background: rgba(248, 235, 221, 0.42);
  color: #2f6fe8;
  font-size: 23rpx;
  font-weight: 600;
  box-sizing: border-box;
}

/* 预估邮费横幅（EST.） */
.fee-est {
  position: relative;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 18rpx;
  margin-top: 18rpx;
  padding: 22rpx 24rpx;
  background: #14294b;
  border-radius: 20rpx;
  overflow: hidden;
}

.fee-est::after {
  content: 'EST.';
  position: absolute;
  right: -8rpx;
  bottom: -18rpx;
  font-family: Georgia, "Times New Roman", serif;
  font-style: italic;
  font-size: 70rpx;
  color: rgba(255, 255, 255, 0.07);
  line-height: 1;
}

.fee-est-main {
  position: relative;
  z-index: 1;
  flex-shrink: 0;
}

.fee-est-k {
  display: block;
  font-size: 19rpx;
  color: #9fc4e8;
  line-height: 1.4;
}

.fee-est-v {
  display: block;
  margin-top: 4rpx;
  font-size: 44rpx;
  font-weight: 800;
  line-height: 1.1;
  color: #9fe8f6;
}

.fee-est-side {
  position: relative;
  z-index: 1;
  max-width: 54%;
  text-align: right;
}

.fee-est-line {
  display: block;
  font-size: 19rpx;
  line-height: 1.65;
  color: #b6cde6;
}

.form-card {
  margin: 0 32rpx;
  padding: 30rpx 28rpx 34rpx;
  background: #ffffff;
  border: 2rpx solid #e3edf9;
  border-radius: 24rpx;
}

.prefill {
  display: flex;
  align-items: center;
  margin-bottom: 28rpx;
  padding: 18rpx 22rpx;
  background: #f6fafe;
  border: 2rpx solid #e3edf9;
  border-radius: 16rpx;
}

.prefill-label {
  font-size: 21rpx;
  color: var(--muted);
  flex-shrink: 0;
  margin-right: 16rpx;
}

.prefill-val {
  flex: 1;
  min-width: 0;
  font-size: 24rpx;
  font-weight: 700;
  color: var(--cyan);
  word-break: break-all;
}

.wx-fill {
  display: flex;
  align-items: center;
  margin-bottom: 28rpx;
  padding: 20rpx 22rpx;
  background: #f2fbfd;
  border: 2rpx solid #c7e9f0;
  border-radius: 18rpx;
}

.wx-fill-badge {
  width: 64rpx;
  height: 64rpx;
  line-height: 60rpx;
  text-align: center;
  border-radius: 14rpx;
  background: #ffffff;
  border: 2rpx solid #c7e9f0;
  color: #0a7d96;
  font-size: 20rpx;
  font-weight: 700;
  flex-shrink: 0;
  margin-right: 18rpx;
}

.wx-fill-main {
  flex: 1;
  min-width: 0;
}

.wx-fill-title {
  display: block;
  font-size: 26rpx;
  font-weight: 700;
  color: var(--ink);
}

.wx-fill-sub {
  display: block;
  margin-top: 4rpx;
  font-size: 21rpx;
  color: var(--muted);
  line-height: 1.6;
}

.wx-fill-ar {
  width: 14rpx;
  height: 14rpx;
  border-top: 2rpx solid #3f98a8;
  border-right: 2rpx solid #3f98a8;
  transform: rotate(45deg);
  margin-left: 16rpx;
  flex-shrink: 0;
}

.picker-text {
  flex: 1;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.addr-row {
  display: flex;
  align-items: center;
  gap: 14rpx;
}

.addr-picker {
  flex: 1;
  min-width: 0;
}

.addr-import {
  flex-shrink: 0;
  height: 88rpx;
  padding: 0 20rpx;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 18rpx;
  border: 2rpx solid #cfe0f8;
  background: #f2f7ff;
  color: #2f6fe8;
  font-size: 23rpx;
  font-weight: 600;
}

.submit {
  margin-top: 12rpx;
  height: 92rpx;
  font-size: 30rpx;
}

.form-tip {
  display: block;
  margin-top: 20rpx;
  text-align: center;
  font-size: 21rpx;
  color: var(--dim);
  line-height: 1.7;
}

/* 成功态 */
.done {
  margin: 42rpx 32rpx 0;
  padding: 64rpx 40rpx 52rpx;
  background: #ffffff;
  border: 2rpx solid var(--line);
  border-radius: 28rpx;
  text-align: center;
}

.done-ring {
  width: 120rpx;
  height: 120rpx;
  margin: 0 auto;
  border-radius: 50%;
  background: #e9f7ee;
  border: 2rpx solid #b7e2c6;
  display: flex;
  align-items: center;
  justify-content: center;
}

.done-check {
  width: 30rpx;
  height: 54rpx;
  border-right: 6rpx solid #1e7b3c;
  border-bottom: 6rpx solid #1e7b3c;
  transform: rotate(45deg) translate(-4rpx, -4rpx);
}

.done-title {
  display: block;
  margin-top: 28rpx;
  font-size: 38rpx;
  font-weight: 800;
  color: var(--ink);
}

.done-p {
  display: block;
  margin-top: 14rpx;
  font-size: 25rpx;
  color: var(--muted);
  line-height: 1.8;
}

.done-id {
  display: inline-block;
  margin-top: 18rpx;
  padding: 6rpx 20rpx;
  border-radius: 20rpx;
  background: #f6fafe;
  border: 2rpx solid #e3edf9;
  font-size: 21rpx;
  color: var(--muted);
}

.done-btns {
  display: flex;
  gap: 20rpx;
  margin-top: 40rpx;
}

.done-btns .btn {
  flex: 1;
}

.fee-box {
  margin-top: 30rpx;
  padding: 24rpx 24rpx 26rpx;
  background: #14294b;
  border: 2rpx solid #14294b;
  border-radius: 20rpx;
  text-align: left;
}

.fee-row {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
}

.fee-label {
  font-size: 25rpx;
  font-weight: 700;
  color: #9fc4e8;
}

.fee-amt {
  font-size: 44rpx;
  font-weight: 800;
  color: #9fe8f6;
  line-height: 1.1;
}

.fee-hint {
  display: block;
  margin-top: 12rpx;
  font-size: 22rpx;
  color: #b6cde6;
  line-height: 1.65;
}

.fee-err {
  margin-top: 14rpx;
  font-size: 22rpx;
  color: #ffb4a8;
  line-height: 1.6;
}

.fee-btn {
  margin-top: 22rpx;
  height: 88rpx;
  font-size: 28rpx;
}

.done-link {
  display: inline-block;
  margin-top: 26rpx;
  font-size: 23rpx;
  color: var(--muted);
  text-decoration: underline;
  text-underline-offset: 6rpx;
}

.done-tel {
  margin-top: 28rpx;
  font-size: 23rpx;
  color: #2f6fe8;
  font-weight: 600;
}

.field-sub {
  margin-left: 8rpx;
  font-size: 22rpx;
  font-weight: 400;
  color: var(--muted);
}

.sheet-mask {
  position: fixed;
  left: 0;
  right: 0;
  top: 0;
  bottom: 0;
  z-index: 900;
  background: rgba(12, 26, 48, 0.48);
  display: flex;
  align-items: flex-end;
}

.sheet {
  width: 100%;
  background: #ffffff;
  border-radius: 28rpx 28rpx 0 0;
  padding: 28rpx 28rpx calc(24rpx + env(safe-area-inset-bottom));
  box-sizing: border-box;
}

.sheet-head {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 20rpx;
}

.sheet-title {
  font-size: 32rpx;
  font-weight: 700;
  color: var(--ink);
}

.sheet-sub {
  font-size: 23rpx;
  color: var(--muted);
}

.sheet-search {
  margin-top: 20rpx;
}

.sheet-input {
  width: 100%;
  height: 76rpx;
  padding: 0 22rpx;
  box-sizing: border-box;
  background: #f6fafe;
  border: 2rpx solid #e3edf9;
  border-radius: 14rpx;
  font-size: 26rpx;
  color: #14294b;
}

.sheet-body {
  height: 50vh;
  margin-top: 8rpx;
  box-sizing: border-box;
}

.opt {
  display: flex;
  align-items: center;
  gap: 18rpx;
  padding: 22rpx 6rpx;
  border-bottom: 2rpx solid #f1f6fd;
}

.opt-img {
  width: 88rpx;
  height: 88rpx;
  flex-shrink: 0;
  border-radius: 14rpx;
  background: #eef4fc;
  border: 2rpx solid #e3ecfa;
}

.opt-manual {
  margin-top: 16rpx;
  padding: 20rpx 16rpx;
  border: 2rpx solid #e3edf9;
  border-radius: 16rpx;
  background: #f6fafe;
}

.opt-manual.on {
  border-color: #cfe0f8;
  background: #f2f7ff;
}

.opt-check {
  width: 36rpx;
  height: 36rpx;
  flex-shrink: 0;
  border-radius: 50%;
  border: 3rpx solid #cfe0f8;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 22rpx;
  font-weight: 700;
  color: #ffffff;
  box-sizing: border-box;
}

.opt.on .opt-check {
  background: #2f6fe8;
  border-color: #2f6fe8;
}

.opt-text {
  flex: 1;
  min-width: 0;
  font-size: 27rpx;
  line-height: 1.55;
  color: var(--ink);
  word-break: break-all;
  white-space: normal;
}

.sheet-empty {
  padding: 40rpx 10rpx;
  text-align: center;
  font-size: 24rpx;
  color: var(--muted);
  line-height: 1.7;
}

.sheet-cats {
  display: flex;
  flex-wrap: wrap;
  gap: 12rpx;
  margin-top: 16rpx;
}

.sheet-cat {
  font-size: 24rpx;
  line-height: 1.4;
  color: #5b7394;
  background: #f6fafe;
  border: 2rpx solid #e3edf9;
  border-radius: 999rpx;
  padding: 8rpx 22rpx;
}

.sheet-cat.on {
  color: #ffffff;
  font-weight: 700;
  background: #2f6fe8;
  border-color: #2f6fe8;
}

.sheet-retry {
  color: #c0392b;
}

.sheet-foot {
  display: flex;
  gap: 20rpx;
  margin-top: 22rpx;
}

.sheet-btn {
  flex: 1;
  height: 84rpx;
  line-height: 84rpx;
  text-align: center;
  border-radius: 18rpx;
  font-size: 28rpx;
  font-weight: 600;
}

.sheet-btn.ghost {
  background: #f6fafe;
  color: #5b7394;
  border: 2rpx solid #e3edf9;
}

.sheet-btn.pri {
  background: #2f6fe8;
  color: #ffffff;
}

</style>
