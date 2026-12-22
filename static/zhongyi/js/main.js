/* =========================================================
   中亿泰昌 PC 主题交互脚本(zhongyi)—— 方案C
   依赖:原生 ES2017(fetch/Promise),无 jQuery 依赖
   ========================================================= */
var Zy = {
  post: function (url, data) {
    return fetch(url, {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'},
      body: Object.keys(data).map(function (k) {
        return encodeURIComponent(k) + '=' + encodeURIComponent(data[k]);
      }).join('&')
    }).then(function (r) { return r.json(); });
  },
  pollStatus: function (sn, onOk, onFail) {
    // 3 秒轮询,最多 100 次;后端限流 30/分钟,安全
    var n = 0;
    var t = setInterval(function () {
      n++;
      fetch('index.php?s=zybiz&c=order&m=status&sn=' + encodeURIComponent(sn))
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (j.code === 1 && j.data.status > 0) { clearInterval(t); onOk(j.data); }
          if (n >= 100) { clearInterval(t); onFail('超时'); }
        });
    }, 3000);
  },
  // 手机号校验(^1 后 10 位数字)
  isPhone: function (v) {
    return /^1\d{10}$/.test(String(v || '').trim());
  }
};

(function () {
  // IE 检测:明确不支持 IE,输出提示层(检测 IE10/11)
  var isIE = !!window.ActiveXObject || 'ActiveXObject' in window || (!!(window.MSInputMethodContext) && !!document.documentMode);
  if (isIE) {
    var tip = document.createElement('div');
    tip.className = 'zy-ie-tip';
    tip.innerHTML = '您正在使用 IE 浏览器,本站部分展示效果无法呈现。建议使用 Chrome / Edge / Firefox 等现代浏览器访问。';
    (document.body || document.documentElement).appendChild(tip);
  }

  // FAQ 手风琴(首页/单页通用)
  var rows = document.querySelectorAll('.zy-faq-row');
  for (var i = 0; i < rows.length; i++) {
    rows[i].addEventListener('click', function () {
      this.classList.toggle('open');
    });
  }

  // 首页 Hero 快捷标签:点击带入搜索框并提交
  var heroForm = document.getElementById('zy-hero-form');
  var heroKw = document.getElementById('zy-hero-kw');
  if (heroForm && heroKw) {
    var tags = document.querySelectorAll('.zy-hero-tags span');
    for (var j = 0; j < tags.length; j++) {
      tags[j].addEventListener('click', function () {
        heroKw.value = this.textContent;
        heroForm.submit();
      });
    }
  }

  // 右侧悬浮服务条:二维码弹层(桌面悬停展开,触屏点击开关,点击空白处关闭)+ 回到顶部
  var fbBar = document.getElementById('zy-floatbar');
  if (fbBar) {
    var qrItems = document.querySelectorAll('#zy-fb-qr-wx, #zy-fb-qr-mp');
    for (var q = 0; q < qrItems.length; q++) {
      qrItems[q].addEventListener('click', function (e) {
        e.stopPropagation();
        var wasOpen = this.classList.contains('is-open');
        for (var k = 0; k < qrItems.length; k++) {
          qrItems[k].classList.remove('is-open');
        }
        if (!wasOpen) {
          this.classList.add('is-open');
        }
      });
    }
    document.addEventListener('click', function () {
      for (var k = 0; k < qrItems.length; k++) {
        qrItems[k].classList.remove('is-open');
      }
    });
    var fbTop = document.getElementById('zy-fb-top');
    window.addEventListener('scroll', function () {
      if (window.scrollY > 300) {
        fbTop.classList.add('is-show');
      } else {
        fbTop.classList.remove('is-show');
      }
    });
    fbTop.addEventListener('click', function () {
      window.scrollTo({ top: 0, behavior: 'smooth' });
    });
  }
})();
