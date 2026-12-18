/* 纯原生 Canvas K 线图：日/周/月蜡烛 + MA5/10/20 + 成交量 + 十字光标
   零外部依赖；高度与宽度完全由 CSS 控制（#kline 在 768px/480px 断点自动变矮），
   支持鼠标与触摸操作，兼容桌面/手机 Chrome、Firefox、Safari。 */
(function () {
  var UP = '#e5484d', DOWN = '#0f9d58';

  function movingAvg(src, n) {
    var out = [], sum = 0, i;
    for (i = 0; i < src.length; i++) out[i] = null;
    for (i = 0; i < src.length; i++) {
      sum += src[i].c;
      if (i >= n) sum -= src[i - n].c;
      if (i >= n - 1) out[i] = sum / n;
    }
    return out;
  }

  function Chart(canvas, code, period) {
    this.canvas = canvas;
    this.ctx = canvas.getContext('2d');
    this.code = code;
    this.period = period || 'day';
    this.data = [];
    this.hover = -1;
    this.loading = true;
    this.resize();

    var self = this;
    window.addEventListener('resize', function () {
      self.resize();
      self.draw();
    }, false);

    // 鼠标
    canvas.addEventListener('mousemove', function (e) { self.onMove(e.clientX, e.clientY); }, false);
    canvas.addEventListener('mouseleave', function () { self.hover = -1; self.draw(); }, false);

    // 触摸（横向滑动查看 K 线，阻止页面跟着滚动）
    function touchHandler(e) {
      if (!e.touches || !e.touches.length) return;
      self.onMove(e.touches[0].clientX, e.touches[0].clientY);
      if (e.cancelable) e.preventDefault();
    }
    try {
      canvas.addEventListener('touchstart', touchHandler, { passive: false });
      canvas.addEventListener('touchmove', touchHandler, { passive: false });
    } catch (err) {
      canvas.addEventListener('touchstart', touchHandler, false);
      canvas.addEventListener('touchmove', touchHandler, false);
    }
    canvas.addEventListener('touchend', function () {
      setTimeout(function () { self.hover = -1; self.draw(); }, 2200);
    }, false);

    // 容器尺寸变化（侧栏折叠、窗口缩放、屏幕旋转）
    if (window.ResizeObserver) {
      try {
        this._ro = new ResizeObserver(function () { self.resize(); self.draw(); });
        this._ro.observe(canvas);
      } catch (e2) {}
    }
    this.load();
  }

  Chart.prototype.resize = function () {
    var dpr = window.devicePixelRatio || 1;
    var cw = this.canvas.clientWidth || (this.canvas.parentElement ? this.canvas.parentElement.clientWidth - 28 : 600);
    var ch = this.canvas.clientHeight || 420;
    if (cw < 200) cw = 200;
    if (ch < 200) ch = 260;
    this.W = cw;
    this.H = ch;
    this.canvas.width = Math.round(cw * dpr);
    this.canvas.height = Math.round(ch * dpr);
    // 不设置 style 宽高，交给 CSS（width:100% / 断点 height）控制布局
    var ctx = this.ctx;
    if (ctx.setTransform) ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    else { this.canvas.width = cw; this.canvas.height = ch; }
  };

  Chart.prototype.load = function () {
    var self = this;
    self.loading = true;
    fetch(APP_BASE + 'api/kline.php?code=' + encodeURIComponent(this.code) + '&period=' + this.period)
      .then(function (r) { return r.json(); })
      .then(function (j) {
        self.loading = false;
        if (j.code !== 0 || !j.data || !j.data.data) {
          self.error = j.msg || '历史K线数据获取失败';
          self.data = [];
          self.draw();
          return;
        }
        self.error = null;
        self.data = j.data.data.map(function (k) {
          return { date: k[0], o: +k[1], c: +k[2], h: +k[3], l: +k[4], v: +k[5] };
        });
        self.draw();
      })
      .catch(function (e) {
        self.loading = false;
        self.error = '网络异常：' + (e && e.message ? e.message : '请求失败');
        self.data = [];
        self.draw();
      });
  };

  Chart.prototype.setPeriod = function (p) {
    if (this.period === p) return;
    this.period = p;
    this.data = [];
    this.hover = -1;
    this.draw();
    this.load();
  };

  Chart.prototype.onMove = function (clientX, clientY) {
    if (!this.data.length) return;
    var r = this.canvas.getBoundingClientRect();
    var padL = 8;
    var padR = this.W < 560 ? 50 : 64;
    var innerW = this.W - padL - padR;
    var slot = innerW / this.data.length;
    var x = clientX - r.left;
    var i = Math.floor((x - padL) / slot);
    if (i < 0) i = 0;
    if (i >= this.data.length) i = this.data.length - 1;
    this.hover = i;
    this.draw();
  };

  Chart.prototype.draw = function () {
    var ctx = this.ctx, W = this.W, H = this.H;
    var narrow = W < 560;
    ctx.clearRect(0, 0, W, H);
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, W, H);
    ctx.font = (narrow ? '10px' : '11px') + ' sans-serif';
    ctx.textAlign = 'left';
    ctx.textBaseline = 'alphabetic';

    if (this.error) {
      ctx.fillStyle = '#b42318';
      drawWrapText(ctx, this.error, 16, 40, W - 32, 16);
      return;
    }
    if (this.loading && !this.data.length) {
      ctx.fillStyle = '#7b8aa1';
      ctx.fillText('历史K线加载中…', 16, 40);
      return;
    }
    if (!this.data.length) {
      ctx.fillStyle = '#7b8aa1';
      ctx.fillText('暂无历史K线数据（可能为非交易代码或行情源暂不可用）', 16, 40);
      return;
    }

    var padL = 8, padR = narrow ? 50 : 64, padT = 16, padB = 20;
    var priceH = Math.floor((H - padT - padB) * 0.74);
    var volTop = padT + priceH + 8;
    var volH = H - padB - volTop;
    var n = this.data.length;
    var slot = (W - padL - padR) / n;
    var cw = Math.max(1.5, slot * 0.66);

    var lo = Infinity, hi = -Infinity, i;
    for (i = 0; i < n; i++) {
      if (this.data[i].l < lo) lo = this.data[i].l;
      if (this.data[i].h > hi) hi = this.data[i].h;
    }
    var m5 = movingAvg(this.data, 5), m10 = movingAvg(this.data, 10), m20 = movingAvg(this.data, 20);
    for (i = 0; i < n; i++) {
      if (m20[i] != null) {
        if (m20[i] < lo) lo = m20[i];
        if (m20[i] > hi) hi = m20[i];
      }
    }
    var pad = (hi - lo) * 0.06 || 0.01;
    lo -= pad; hi += pad;
    var yP = function (p) { return padT + priceH * (1 - (p - lo) / (hi - lo)); };

    // 网格 + 右侧价格刻度
    ctx.strokeStyle = '#eef2f7';
    ctx.fillStyle = '#8a97ab';
    for (var g = 0; g <= 5; g++) {
      var gy = padT + priceH * g / 5;
      ctx.beginPath(); ctx.moveTo(padL, gy); ctx.lineTo(W - padR, gy); ctx.stroke();
      var val = hi - (hi - lo) * g / 5;
      ctx.fillText(val.toFixed(2), W - padR + 5, gy + 3);
    }
    // 日期刻度：首尾贴边对齐，避免被画布边缘裁切
    var step = Math.ceil(n / (narrow ? 4 : 8));
    for (var d = 0; d < n; d += step) {
      var dx = padL + slot * d + slot / 2;
      var align = 'center';
      if (d === 0) { dx = padL + 2; align = 'left'; }
      if (d + step >= n) { dx = W - padR - 2; align = 'right'; }
      ctx.textAlign = align;
      ctx.fillText(this.data[d].date.slice(5), dx, H - 5);
    }
    ctx.textAlign = 'left';

    // 成交量
    var vmax = 0;
    for (i = 0; i < n; i++) if (this.data[i].v > vmax) vmax = this.data[i].v;
    for (i = 0; i < n; i++) {
      var k = this.data[i];
      ctx.fillStyle = k.c >= k.o ? UP : DOWN;
      ctx.globalAlpha = 0.5;
      var hgt = vmax ? volH * k.v / vmax : 0;
      ctx.fillRect(padL + slot * i + (slot - cw) / 2, volTop + volH - hgt, cw, hgt);
    }
    ctx.globalAlpha = 1;

    // 蜡烛
    for (i = 0; i < n; i++) {
      var kk = this.data[i];
      var cx = padL + slot * i + slot / 2;
      var col = kk.c >= kk.o ? UP : DOWN;
      ctx.strokeStyle = col;
      ctx.fillStyle = col;
      ctx.beginPath(); ctx.moveTo(cx, yP(kk.h)); ctx.lineTo(cx, yP(kk.l)); ctx.stroke();
      var yO = yP(kk.o), yC = yP(kk.c);
      var top = Math.min(yO, yC), bh = Math.max(1, Math.abs(yC - yO));
      ctx.fillRect(cx - cw / 2, top, cw, bh);
    }

    // 均线
    function drawMA(arr, color) {
      ctx.beginPath();
      ctx.strokeStyle = color;
      ctx.lineWidth = 1;
      var started = false;
      for (var j = 0; j < arr.length; j++) {
        if (arr[j] == null) continue;
        var x = padL + slot * j + slot / 2, y = yP(arr[j]);
        if (started) ctx.lineTo(x, y); else { ctx.moveTo(x, y); started = true; }
      }
      ctx.stroke();
    }
    drawMA(m5, '#f59e0b');
    drawMA(m10, '#2563eb');
    drawMA(m20, '#a855f7');
    ctx.font = (narrow ? '10px' : '11px') + ' sans-serif';
    ctx.fillStyle = '#f59e0b'; ctx.fillText('MA5', padL + 2, padT + 2);
    ctx.fillStyle = '#2563eb'; ctx.fillText('MA10', padL + 32, padT + 2);
    ctx.fillStyle = '#a855f7'; ctx.fillText('MA20', padL + 70, padT + 2);

    // 十字光标 + 信息框
    if (this.hover >= 0 && this.hover < n) {
      var hk = this.data[this.hover];
      var hx = padL + slot * this.hover + slot / 2;
      ctx.strokeStyle = '#94a3b8';
      ctx.setLineDash([4, 3]);
      ctx.beginPath(); ctx.moveTo(hx, padT); ctx.lineTo(hx, volTop + volH); ctx.stroke();
      ctx.beginPath(); ctx.moveTo(padL, yP(hk.c)); ctx.lineTo(W - padR, yP(hk.c)); ctx.stroke();
      ctx.setLineDash([]);

      var pct = hk.o ? (hk.c - hk.o) / hk.o * 100 : 0;
      var lines = [
        hk.date,
        '开 ' + hk.o.toFixed(2) + '  收 ' + hk.c.toFixed(2),
        '高 ' + hk.h.toFixed(2) + '  低 ' + hk.l.toFixed(2),
        '涨跌 ' + (pct >= 0 ? '+' : '') + pct.toFixed(2) + '%',
        '量 ' + (hk.v / 10000).toFixed(1) + '万'
      ];
      var bw = narrow ? Math.min(168, W - 16) : 208;
      var bh2 = narrow ? 92 : 90;
      var bx = hx + 10;
      if (bx + bw > W - 4) bx = hx - bw - 10;
      if (bx < 4) bx = 4;
      var by = padT + 2;
      ctx.fillStyle = 'rgba(16,24,40,.9)';
      ctx.fillRect(bx, by, bw, bh2);
      ctx.fillStyle = '#e5e7eb';
      ctx.font = (narrow ? '10px' : '11px') + ' monospace';
      for (var li = 0; li < lines.length; li++) {
        ctx.fillText(lines[li], bx + 8, by + 16 + li * (narrow ? 17 : 16));
      }
    }
  };

  function drawWrapText(ctx, text, x, y, maxW, lh) {
    var line = '';
    for (var i = 0; i < text.length; i++) {
      var test = line + text.charAt(i);
      if (ctx.measureText(test).width > maxW && line) {
        ctx.fillText(line, x, y);
        line = text.charAt(i);
        y += lh;
      } else {
        line = test;
      }
    }
    if (line) ctx.fillText(line, x, y);
  }

  window.KChart = {
    create: function (canvasId, code, period) {
      var c = document.getElementById(canvasId);
      if (!c || !c.getContext) return null;
      return new Chart(c, code, period);
    }
  };
})();
