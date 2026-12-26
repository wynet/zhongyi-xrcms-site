<template>
  <view class="page ad-edit">
    <zy-nav :title="id ? '编辑收货地址' : '新增收货地址'" theme="light" :back="true" />

    <view v-if="loading" class="loading"><view class="spin"></view>LOADING</view>

    <view v-else-if="loadError" class="state">
      <text class="state-title">地址加载失败</text>
      <view class="state-desc">{{ loadError }}</view>
      <view class="state-btn" hover-class="pressed" @tap="reload">重新加载</view>
    </view>

    <template v-else>
      <view v-if="canChoose" class="ad-wx" hover-class="pressed" @tap="importWx">使用微信收货地址快速填写</view>

      <view class="ad-form">
        <view class="ad-field">
          <text class="ad-label">收货人<text class="ad-req">*</text></text>
          <input
            class="ad-input"
            :value="name"
            maxlength="20"
            placeholder="请输入收货人姓名"
            placeholder-style="color:#a9bad2"
            @input="onNameInput"
          />
        </view>

        <view class="ad-field">
          <text class="ad-label">手机号<text class="ad-req">*</text></text>
          <input
            class="ad-input"
            type="number"
            :value="phone"
            maxlength="11"
            placeholder="请输入收货人手机号"
            placeholder-style="color:#a9bad2"
            @input="onPhoneInput"
          />
        </view>

        <view class="ad-field">
          <text class="ad-label">所在地区<text class="ad-req">*</text></text>
          <picker mode="region" :value="region" @change="onRegionChange">
            <view class="ad-picker" :class="{ empty: !regionText }">
              <text>{{ regionText || '选择省 / 市 / 区' }}</text>
              <view class="ad-arrow"></view>
            </view>
          </picker>
        </view>

        <view class="ad-field">
          <text class="ad-label">详细地址<text class="ad-req">*</text></text>
          <textarea
            class="ad-textarea"
            :value="detail"
            maxlength="150"
            placeholder="街道 / 乡镇、门牌号"
            placeholder-style="color:#a9bad2"
            @input="onDetailInput"
          />
        </view>

        <view class="ad-field ad-switch-row">
          <view class="ad-switch-main">
            <text class="ad-label">设为默认地址</text>
            <text class="ad-hint">下单与寄样时优先带入该地址</text>
          </view>
          <switch :checked="isDefault" color="#2f6fe8" @change="onDefaultChange" />
        </view>
      </view>

      <view v-if="errorMsg" class="msg msg-err ad-err">{{ errorMsg }}</view>

      <view class="ad-save-wrap">
        <view
          class="btn btn-pri btn-block"
          :class="{ 'btn-disabled': saving }"
          hover-class="pressed"
          @tap="onSave"
        >{{ saving ? '保存中…' : '保存地址' }}</view>
      </view>
    </template>
  </view>
</template>

<script>
import api from '../../common/api.js';
import { friendlyError, reportTrace } from '../../common/request.js';
import ZyNav from '../../components/zy-nav.vue';

export default {
  components: { ZyNav },
  data() {
    return {
      id: 0,
      loading: false,
      loadError: '',
      name: '',
      phone: '',
      region: [],
      regionText: '',
      detail: '',
      isDefault: false,
      saving: false,
      errorMsg: '',
      canChoose: false
    };
  },

  onLoad(options) {
    options = options || {};
    this.id = Number(options.id || 0) || 0;
    this.canChoose = typeof uni.chooseAddress === 'function';
    if (this.id > 0) {
      this.loadOne();
    }
  },

  methods: {
    loadOne() {
      this.loading = true;
      this.loadError = '';
      return api
        .addressList()
        .then((body) => {
          const list = (body && body.data && body.data.list) || [];
          const hit = list.find((x) => Number(x.id) === this.id);
          this.loading = false;
          if (!hit) {
            this.loadError = '地址不存在或已删除';
            return;
          }
          this.fill(hit);
        })
        .catch((err) => {
          reportTrace(err);
          this.loading = false;
          if (err && err.code === 40400) {
            this.loadError = '请先在「我的」完成手机号授权';
            return;
          }
          this.loadError = friendlyError(err);
        });
    },

    reload() {
      if (this.id > 0) {
        this.loadOne();
      }
    },

    fill(a) {
      this.name = a.name || '';
      this.phone = a.phone || '';
      const region = [a.province, a.city, a.district].filter(Boolean);
      this.region = region;
      this.regionText = region.join(' / ');
      this.detail = a.detail || '';
      this.isDefault = !!Number(a.isDefault);
      this.errorMsg = '';
    },

    importWx() {
      if (typeof uni.chooseAddress !== 'function') return;
      uni.chooseAddress({
        success: (res) => {
          const region = [res.provinceName, res.cityName, res.countyName].filter(Boolean);
          if (res.userName) this.name = res.userName;
          if (res.telNumber) this.phone = res.telNumber;
          if (region.length) {
            this.region = region;
            this.regionText = region.join(' / ');
          }
          if (res.detailInfo !== undefined) this.detail = res.detailInfo || '';
          this.errorMsg = '';
        },
        fail: (err) => {
          const msg = (err && err.errMsg) || '';
          if (msg.indexOf('cancel') !== -1) return;
          uni.showToast({ title: '未获取到微信地址，请手动填写', icon: 'none' });
        }
      });
    },

    onNameInput(e) {
      this.name = e.detail.value;
    },

    onPhoneInput(e) {
      this.phone = e.detail.value;
    },

    onRegionChange(e) {
      const v = (e.detail && e.detail.value) || [];
      this.region = v;
      this.regionText = v.join(' / ');
      this.errorMsg = '';
    },

    onDetailInput(e) {
      this.detail = e.detail.value;
    },

    onDefaultChange(e) {
      this.isDefault = !!(e.detail && e.detail.value);
    },

    onSave() {
      if (this.saving) return;
      const name = (this.name || '').trim();
      const phone = (this.phone || '').trim();
      const region = Array.isArray(this.region) ? this.region : [];
      const detail = (this.detail || '').trim();
      this.errorMsg = '';
      if (name.length < 2 || name.length > 20) {
        this.errorMsg = '请填写收货人姓名（2-20 字）';
        return;
      }
      if (!/^1[3-9]\d{9}$/.test(phone)) {
        this.errorMsg = '请填写正确的手机号';
        return;
      }
      if (region.length < 3 || !region[0] || !region[1] || !region[2]) {
        this.errorMsg = '请选择完整的省市区';
        return;
      }
      if (detail.length < 2 || detail.length > 150) {
        this.errorMsg = '请填写详细地址（2-150 字）';
        return;
      }
      if ((region.join('') + detail).length > 255) {
        this.errorMsg = '地址过长（合计不超过 255 字）';
        return;
      }
      const body = {
        id: this.id || 0,
        name,
        phone,
        province: region[0],
        city: region[1],
        district: region[2],
        detail,
        isDefault: this.isDefault ? 1 : 0
      };
      this.saving = true;
      api
        .addressSave(body)
        .then(() => {
          this.saving = false;
          uni.showToast({ title: '已保存', icon: 'success' });
          setTimeout(() => {
            uni.navigateBack();
          }, 500);
        })
        .catch((err) => {
          reportTrace(err);
          this.saving = false;
          this.errorMsg = err && err.code === 40400 ? '地址不存在或已删除' : friendlyError(err);
        });
    }
  }
};
</script>

<style scoped>
.ad-edit {
  min-height: 100vh;
  padding-bottom: 80rpx;
}

.ad-wx {
  margin: 24rpx 32rpx 0;
  height: 80rpx;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 18rpx;
  border: 2rpx dashed #9fc0ff;
  background: #f5f9ff;
  color: var(--blue);
  font-size: 25rpx;
  font-weight: 600;
}

.ad-form {
  margin: 24rpx 32rpx 0;
  padding: 8rpx 28rpx 20rpx;
  background: #fff;
  border-radius: 24rpx;
  border: 2rpx solid var(--line);
}

.ad-field {
  padding: 24rpx 0 8rpx;
  border-bottom: 2rpx solid var(--line);
}

.ad-field:last-child {
  border-bottom: 0;
}

.ad-label {
  display: block;
  font-size: 25rpx;
  font-weight: 600;
  color: var(--ink);
}

.ad-req {
  margin-left: 6rpx;
  color: #d4380d;
}

.ad-input,
.ad-picker,
.ad-textarea {
  margin-top: 14rpx;
  width: 100%;
  box-sizing: border-box;
  border-radius: 16rpx;
  border: 2rpx solid #dbe6f6;
  background: #f4f9ff;
  font-size: 28rpx;
  color: var(--ink);
}

.ad-input {
  height: 84rpx;
  padding: 0 22rpx;
}

.ad-picker {
  height: 84rpx;
  padding: 0 22rpx;
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.ad-picker.empty {
  color: #a9bad2;
}

.ad-arrow {
  width: 14rpx;
  height: 14rpx;
  flex-shrink: 0;
  margin-left: 16rpx;
  border-right: 3rpx solid #8fa3c0;
  border-bottom: 3rpx solid #8fa3c0;
  transform: rotate(45deg);
}

.ad-textarea {
  height: 160rpx;
  padding: 18rpx 22rpx;
  line-height: 1.6;
}

.ad-switch-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 20rpx;
  padding-bottom: 20rpx;
}

.ad-switch-main {
  flex: 1;
  min-width: 0;
}

.ad-hint {
  display: block;
  margin-top: 8rpx;
  font-size: 22rpx;
  color: var(--muted);
}

.ad-err {
  margin: 24rpx 32rpx 0;
}

.ad-save-wrap {
  margin: 36rpx 32rpx 0;
}
</style>
