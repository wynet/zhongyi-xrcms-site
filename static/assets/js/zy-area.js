/**
 * 中亿 - 省市区三级联动（zy-area）
 * 数据：static/assets/js/zy-area.json（34 省市区名称树，直辖市已拍平）
 * 用法：页面放三个 select（id 传前缀，如 zy-p/zy-c/zy-a）+ 详细地址 input，
 *      调用 zyAreaInit('zy') 初始化；提交时调 zyAreaValue('zy') 取拼接地址
 * 依赖：无（原生 JS，PC/移动端通用）
 */

var _zyAreaData = null;

function zyAreaLoad(cb) {
    if (_zyAreaData) { cb(_zyAreaData); return; }
    // 站点部署在域名根目录（index.php 同级），根相对路径即可；
    // 若改子目录部署需同步改此路径
    var xhr = new XMLHttpRequest();
    xhr.open('GET', '/static/assets/js/zy-area.json?t=' + Date.now().toString().slice(0, 9));
    xhr.onload = function () {
        try {
            _zyAreaData = JSON.parse(xhr.responseText);
            cb(_zyAreaData);
        } catch (e) {
            console.error('zy-area 数据加载失败: ' + (e && e.message ? e.message : e));
        }
    };
    xhr.onerror = function () { console.error('zy-area 数据加载失败'); };
    xhr.send();
}

function zyAreaFill(sel, list, firstText) {
    sel.innerHTML = '';
    var opt = document.createElement('option');
    opt.value = '';
    opt.textContent = firstText;
    sel.appendChild(opt);
    (list || []).forEach(function (it) {
        var o = document.createElement('option');
        o.value = it.n;
        o.textContent = it.n;
        sel.appendChild(o);
    });
    sel.disabled = !list || !list.length;
}

/**
 * 初始化三级联动
 * @param prefix  id 前缀：{prefix}-p / {prefix}-c / {prefix}-a
 * @param dId     详细地址 input 的 id（可选；传入则启用本机地址记忆：
 *                页面加载后自动回填本机上次成功提交的地址）
 */
function zyAreaInit(prefix, dId) {
    var ps = document.getElementById(prefix + '-p');
    var cs = document.getElementById(prefix + '-c');
    var as_ = document.getElementById(prefix + '-a');
    if (!ps || !cs || !as_) return;

    zyAreaLoad(function (data) {
        zyAreaFill(ps, data, '选择省/直辖市');
        zyAreaFill(cs, null, '选择市');
        zyAreaFill(as_, null, '选择区/县');

        ps.onchange = function () {
            var p = data.find(function (x) { return x.n === ps.value; });
            zyAreaFill(cs, p ? p.c : null, '选择市');
            zyAreaFill(as_, null, '选择区/县');
        };
        cs.onchange = function () {
            var p = data.find(function (x) { return x.n === ps.value; });
            var c = p && p.c ? p.c.find(function (x) { return x.n === cs.value; }) : null;
            zyAreaFill(as_, c ? c.c : null, '选择区/县');
        };

        // 本机地址记忆：自动回填上次成功提交的地址（仅本浏览器 localStorage，无隐私泄露面）
        if (dId) {
            try {
                var saved = JSON.parse(localStorage.getItem('zy_last_addr') || '');
                if (saved && saved.p && saved.c && saved.a && document.getElementById(dId)) {
                    // 先填省并触发级联填充市/区 options，再逐级设值
                    ps.value = saved.p;
                    if (ps.value === saved.p) { // option 存在才继续
                        ps.onchange();
                        cs.value = saved.c;
                        if (cs.value === saved.c) {
                            cs.onchange();
                            as_.value = saved.a;
                            if (as_.value === saved.a) {
                                document.getElementById(dId).value = saved.d || '';
                            }
                        }
                    }
                }
            } catch (e) { /* 无记录或格式旧，忽略 */ }
        }
    });
}

/**
 * 取拼接地址：省+市+区+详细；未选全返回空串
 * @param dId 详细地址 input 的 id
 */
function zyAreaValue(prefix, dId) {
    var ps = document.getElementById(prefix + '-p');
    var cs = document.getElementById(prefix + '-c');
    var as_ = document.getElementById(prefix + '-a');
    var d = document.getElementById(dId);
    if (!ps || !cs || !as_ || !d) return '';
    if (!ps.value || !cs.value || !as_.value) return '';
    return ps.value + cs.value + as_.value + d.value.trim();
}

/**
 * 保存当前选择到本机（提交成功后调用，供下次自动回填）
 * @param dId 详细地址 input 的 id
 */
function zyAreaSave(prefix, dId) {
    var ps = document.getElementById(prefix + '-p');
    var cs = document.getElementById(prefix + '-c');
    var as_ = document.getElementById(prefix + '-a');
    var d = document.getElementById(dId);
    if (!ps || !cs || !as_ || !d) return;
    if (!ps.value || !cs.value || !as_.value || !d.value.trim()) return;
    try {
        localStorage.setItem('zy_last_addr', JSON.stringify({
            p: ps.value, c: cs.value, a: as_.value, d: d.value.trim()
        }));
    } catch (e) { /* 隐私模式等 localStorage 不可用，忽略 */ }
}
