/* 云股行情 · 通用交互脚本
   兼容 Chrome/Edge（桌面+安卓）、Firefox（桌面+安卓）、Safari；
   全部使用 ES5 语法与 addEventListener，不依赖任何第三方库。 */
(function () {
  'use strict';

  function ready(fn) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fn, false);
    } else {
      fn();
    }
  }
  function $(id) { return document.getElementById(id); }
  function on(el, ev, fn) { if (el) el.addEventListener(ev, fn, false); }

  /* ---------- 抽屉与侧栏 ---------- */
  var drawer, mask, navToggle, side, sideToggle, mobilebar;
  var isTouchLike = (window.matchMedia && window.matchMedia('(hover: none)').matches) ||
    ('ontouchstart' in window);

  function openDrawer() {
    if (!drawer) return;
    drawer.classList.add('show');
    if (mask) { mask.classList.add('show'); mask.removeAttribute('hidden'); }
    if (navToggle) navToggle.setAttribute('aria-expanded', 'true');
    document.body.style.overflow = 'hidden';
  }
  function closeDrawer() {
    if (!drawer) return;
    drawer.classList.remove('show');
    if (mask) { mask.classList.remove('show'); mask.setAttribute('hidden', 'hidden'); }
    if (navToggle) navToggle.setAttribute('aria-expanded', 'false');
    document.body.style.overflow = '';
  }
  function openSide() {
    if (!side) return;
    side.classList.add('show');
    if (mask) { mask.classList.add('show'); mask.removeAttribute('hidden'); }
    if (sideToggle) sideToggle.setAttribute('aria-expanded', 'true');
    document.body.style.overflow = 'hidden';
  }
  function closeSide() {
    if (!side) return;
    side.classList.remove('show');
    if (mask && !drawer.classList.contains('show')) { mask.classList.remove('show'); mask.setAttribute('hidden', 'hidden'); }
    if (sideToggle) sideToggle.setAttribute('aria-expanded', 'false');
    document.body.style.overflow = '';
  }

  ready(function () {
    drawer = $('nav-drawer');
    mask = $('drawer-mask');
    navToggle = $('nav-toggle');
    side = $('admin-side');
    sideToggle = $('side-toggle');
    mobilebar = document.querySelector('.admin-mobilebar');

    on(navToggle, 'click', function () {
      if (drawer.classList.contains('show')) closeDrawer(); else openDrawer();
    });
    on(sideToggle, 'click', function () {
      if (side.classList.contains('show')) closeSide(); else openSide();
    });
    on(mask, 'click', function () { closeDrawer(); closeSide(); });

    /* 抽屉内链接点击后关闭，避免返回时残留 */
    if (drawer) {
      var links = drawer.getElementsByTagName('a');
      for (var i = 0; i < links.length; i++) {
        on(links[i], 'click', function () { closeDrawer(); });
      }
    }
    if (side) {
      var slinks = side.getElementsByTagName('a');
      for (var j = 0; j < slinks.length; j++) {
        on(slinks[j], 'click', function () { closeSide(); });
      }
    }

    /* 键盘：Esc 关闭 */
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' || e.keyCode === 27) { closeDrawer(); closeSide(); }
    }, false);

    /* 视口变化：回到桌面时清理锁定 */
    var resizeTimer = null;
    window.addEventListener('resize', function () {
      if (resizeTimer) clearTimeout(resizeTimer);
      resizeTimer = setTimeout(function () {
        if (window.innerWidth > 992) { closeDrawer(); closeSide(); }
      }, 150);
    }, false);

    /* 用户下拉：触摸设备用点击切换（无 hover） */
    var topuser = document.querySelector('.topuser');
    if (topuser) {
      var nameEl = topuser.querySelector('.uname');
      on(topuser, 'click', function (e) {
        if (!nameEl) return;
        if (e.target && (e.target.tagName === 'A' || e.target.tagName === 'BUTTON')) return;
        topuser.classList.toggle('open');
      });
      document.addEventListener('click', function (e) {
        if (topuser.contains(e.target)) return;
        topuser.classList.remove('open');
      }, false);
    }

    /* 提示自动淡出（保留 DOM 不打断布局抖动） */
    var flashes = document.querySelectorAll('.flash');
    for (var k = 0; k < flashes.length; k++) {
      (function (f) {
        setTimeout(function () {
          f.style.transition = 'opacity .5s';
          f.style.opacity = '0';
          setTimeout(function () { if (f.parentNode) f.parentNode.removeChild(f); }, 520);
        }, 4600);
      })(flashes[k]);
    }

    /* 危险操作确认 */
    var forms = document.querySelectorAll('form[data-confirm]');
    for (var m = 0; m < forms.length; m++) {
      on(forms[m], 'submit', function (e) {
        if (!window.confirm(this.getAttribute('data-confirm') || '确认执行该操作？')) {
          e.preventDefault();
          return false;
        }
      });
    }

    /* 首页搜索 */
    var s = $('global-search');
    function doSearch() {
      var v = (s && s.value || '').replace(/^\s+|\s+$/g, '');
      if (!v) { if (s) s.focus(); return; }
      window.location.href = (window.APP_BASE || '') + 'stock/list.php?q=' + encodeURIComponent(v);
    }
    on(s, 'keydown', function (e) {
      if (e.key === 'Enter' || e.keyCode === 13) { e.preventDefault(); doSearch(); }
    });
    on($('global-search-btn'), 'click', doSearch);

    /* 数量快捷按钮：100/500/1000/最大 */
    var quicks = document.querySelectorAll('.qty-quick');
    for (var qi = 0; qi < quicks.length; qi++) {
      (function (gz) {
        var targetId = gz.getAttribute('data-target');
        var srcId = gz.getAttribute('data-source');
        var maxVal = parseInt(gz.getAttribute('data-max') || '0', 10);
        var btns = gz.querySelectorAll('button[data-qty]');
        for (var bi = 0; bi < btns.length; bi++) {
          on(btns[bi], 'click', function () {
            var inp = $(targetId);
            if (!inp) return;
            var q = this.getAttribute('data-qty');
            var v;
            if (q === 'max') {
              var sel = srcId ? $(srcId) : null;
              var avail = sel && sel.options[sel.selectedIndex] ? parseInt(sel.options[sel.selectedIndex].getAttribute('data-shares') || '0', 10) : maxVal;
              v = Math.floor(avail / 100) * 100;
              if (v < 100) { v = avail > 0 ? avail : 100; }
            } else {
              v = parseInt(q, 10) || 100;
            }
            inp.value = v;
            inp.focus();
          });
        }
      })(quicks[qi]);
    }

    /* 表格横滚提示：移动端仅在真正溢出时插入，且同一容器只提示一次 */
    if (window.innerWidth <= 768) {
      var wraps = document.querySelectorAll('.tbl-wrap');
      for (var n = 0; n < wraps.length; n++) {
        var prev = wraps[n].previousElementSibling;
        if (prev && prev.className && ('' + prev.className).indexOf('scroll-hint') > -1) continue;
        if (wraps[n].scrollWidth > wraps[n].clientWidth + 4 && wraps[n].parentNode) {
          var hint = document.createElement('p');
          hint.className = 'scroll-hint';
          hint.textContent = '← 表格可左右滑动查看完整列 →';
          wraps[n].parentNode.insertBefore(hint, wraps[n]);
        }
      }
    }

    /* 防止移动端点击 300ms 延迟带来的重复触发：为按钮加禁用节流 */
    var submits = document.querySelectorAll('form');
    for (var p = 0; p < submits.length; p++) {
      (function (form) {
        on(form, 'submit', function () {
          var btns = form.querySelectorAll('button[type="submit"], input[type="submit"]');
          setTimeout(function () {
            for (var q = 0; q < btns.length; q++) { btns[q].disabled = true; }
          }, 0);
          setTimeout(function () {
            for (var r = 0; r < btns.length; r++) { btns[r].disabled = false; }
          }, 8000);
        });
      })(submits[p]);
    }
  });

  /* ---------- 全局工具 ---------- */
  window.$ = $;
  window.fmt = function (n, d) {
    if (n === null || n === undefined || isNaN(n)) return '--';
    var dd = (d === null || d === undefined) ? 2 : d;
    try {
      return Number(n).toLocaleString('zh-CN', { minimumFractionDigits: dd, maximumFractionDigits: dd });
    } catch (e) {
      return Number(n).toFixed(dd);
    }
  };
  window.pctText = function (v) {
    var n = parseFloat(v);
    if (isNaN(n)) return '--';
    return (n >= 0 ? '+' : '') + n.toFixed(2) + '%';
  };

  /* ---------- 主题切换（亮/暗） ---------- */
  (function () {
    var btn = document.getElementById('theme-toggle');
    if (!btn) return;
    function cur() {
      var t = document.documentElement.getAttribute('data-theme');
      return t === 'dark' ? 'dark' : 'light';
    }
    btn.addEventListener('click', function () {
      var next = cur() === 'dark' ? 'light' : 'dark';
      document.documentElement.setAttribute('data-theme', next);
      try { localStorage.setItem('stk_theme', next); } catch (e) {}
      var exp = new Date(); exp.setTime(exp.getTime() + 365 * 86400000);
      document.cookie = 'stk_theme=' + next + ';expires=' + exp.toUTCString() + ';path=/;SameSite=Lax';
      var meta = document.querySelector('meta[name="theme-color"]');
      if (meta) meta.setAttribute('content', next === 'dark' ? '#0f1218' : '#16203a');
      try {
        var x = new XMLHttpRequest();
        x.open('POST', window.APP_BASE + 'user/theme.php', true);
        x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        x.send('theme=' + next);
      } catch (e) {}
    }, false);
  })();

  /* ---------- 通用确认 ---------- */
  (function () {
    var forms = document.querySelectorAll('form[data-confirm]');
    for (var i = 0; i < forms.length; i++) {
      (function (f) {
        f.addEventListener('submit', function (ev) {
          var m = f.getAttribute('data-confirm');
          if (m && !window.confirm(m)) { ev.preventDefault(); return false; }
        }, false);
      })(forms[i]);
    }
  })();
})();
