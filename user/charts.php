<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
Auth::requireLogin();

$me = Auth::me();
$quota = (int)$me['role'] >= 1 ? (int)Setting::get('chart_max', '100') : Level::chartQuota($me['level']);
$cols = isset($_SESSION['chart_cols']) ? (int)$_SESSION['chart_cols'] : 2;
if ($cols < 1 || $cols > 4) $cols = 2;

if (is_post()) {
    verify_csrf();
    $act = (string)input_post('act', '');
    if ($act === 'add') {
        $raw = trim((string)input_post('code', ''));
        $code = Market::code($raw);
        if (!$code) {
            flash('danger', '代码格式不正确，请输入如 sh600519 / hk00700 / usAAPL / fxUSDCNY');
        } else {
            $count = (int)DB::val("SELECT COUNT(*) FROM " . PREFIX . "charts WHERE user_id = ?", [$me['id']]);
            if ($count >= $quota) {
                flash('warning', '已达当前等级上限（' . $quota . ' 格），如需更多请让管理员提升等级');
            } elseif (DB::row("SELECT id FROM " . PREFIX . "charts WHERE user_id = ? AND code = ?", [$me['id'], $code])) {
                flash('warning', '该代码已在你的工作台中');
            } else {
                $st = Market::stockRow($code);
                if (!$st) {
                    DB::insert("INSERT INTO " . PREFIX . "stocks (code,name,market,seed,source,updated_at)
                                VALUES (?,?,?,0,'api',?)", [$code, strtoupper($code), Market::marketOf($code), time()]);
                }
                $pos = (int)DB::val("SELECT COALESCE(MAX(pos),0)+1 FROM " . PREFIX . "charts WHERE user_id = ?", [$me['id']]);
                DB::insert("INSERT INTO " . PREFIX . "charts (user_id,code,pos,cols,height,created_at) VALUES (?,?,?,?,?,?)",
                    [$me['id'], $code, $pos, $cols, 300, time()]);
                flash('success', '已添加 ' . $code . '，图表正在加载');
            }
        }
    } elseif ($act === 'del') {
        DB::q("DELETE FROM " . PREFIX . "charts WHERE id = ? AND user_id = ?",
            [(int)input_post('id', 0), $me['id']]);
        flash('success', '已移除该图表');
    } elseif ($act === 'resize') {
        $h = max(200, min(760, (int)input_post('height', 300)));
        DB::q("UPDATE " . PREFIX . "charts SET height = ? WHERE id = ? AND user_id = ?",
            [$h, (int)input_post('id', 0), $me['id']]);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'height' => $h]);
        exit;
    } elseif ($act === 'cols') {
        $_SESSION['chart_cols'] = max(1, min(4, (int)input_post('cols', 2)));
    } elseif ($act === 'clear') {
        DB::q("DELETE FROM " . PREFIX . "charts WHERE user_id = ?", [$me['id']]);
        flash('success', '工作台已清空');
    }
    redirect(BASE_URL . 'user/charts.php');
}

$rows = DB::all(
    "SELECT c.*, COALESCE(s.name, c.code) AS sname, s.market
     FROM " . PREFIX . "charts c LEFT JOIN " . PREFIX . "stocks s ON s.code = c.code
     WHERE c.user_id = ? ORDER BY c.pos ASC", [$me['id']]
);
$count = count($rows);
page_head('多图表工作台', 'charts');
?>
<link rel="stylesheet" href="<?= e(asset_url('public/css/charts.css')) ?>">
<div class="charts-head card">
  <div>
    <h3 style="margin:0 0 6px">多图表工作台</h3>
    <p class="muted" style="margin:0">同一页面盯多只股票：拖动可平移、滚轮/双指可缩放，底部手柄可调整每个窗口高度。已用 <b><?= $count ?></b> / <?= $quota ?> 格。</p>
  </div>
  <div class="charts-tools">
    <div class="cols-pick" role="group" aria-label="列数">
      <?php for ($i = 1; $i <= 4; $i++): ?>
        <form method="post" class="inline">
          <input type="hidden" name="csrf" value="<?= e(token()) ?>">
          <input type="hidden" name="act" value="cols">
          <input type="hidden" name="cols" value="<?= $i ?>">
          <button class="btn <?= $i === $cols ? 'primary' : 'ghost' ?> sm" type="submit"><?= $i ?> 列</button>
        </form>
      <?php endfor; ?>
    </div>
    <?php if ($count): ?>
      <form method="post" class="inline" data-confirm="确定清空全部图表？">
        <input type="hidden" name="csrf" value="<?= e(token()) ?>">
        <input type="hidden" name="act" value="clear">
        <button class="btn ghost sm" type="submit">清空</button>
      </form>
    <?php endif; ?>
  </div>
</div>

<?php if (!$count): ?>
  <div class="card empty-state">
    <p>还没有图表。在下面输入一个代码，立即创建第一格 K 线。</p>
    <p class="muted">示例：sh600519 贵州茅台 · hk00700 腾讯控股 · usAAPL 苹果 · fxUSDCNY 美元/人民币</p>
  </div>
<?php else: ?>
  <div class="multi-grid cols-<?= $cols ?>" id="multi-grid">
    <?php foreach ($rows as $r): ?>
      <section class="mcell" data-code="<?= e($r['code']) ?>" data-id="<?= (int)$r['id'] ?>" style="height:<?= (int)$r['height'] ?>px">
        <header class="mcell-head">
          <div class="mcell-name">
            <b><?= e($r['sname']) ?></b>
            <span class="mcell-code"><?= e($r['code']) ?></span>
          </div>
          <div class="mcell-act">
            <a class="mini" href="<?= BASE_URL ?>stock/detail.php?code=<?= urlencode($r['code']) ?>">详情</a>
            <form method="post" class="inline" data-confirm="移除这张图表？">
              <input type="hidden" name="csrf" value="<?= e(token()) ?>">
              <input type="hidden" name="act" value="del">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button class="mini danger" type="submit" aria-label="移除">移除</button>
            </form>
          </div>
        </header>
        <div class="mchart" data-code="<?= e($r['code']) ?>" data-id="<?= (int)$r['id'] ?>"><span class="mchart-load">加载中…</span></div>
        <div class="mresize" data-id="<?= (int)$r['id'] ?>" title="拖动调整窗口高度" aria-label="拖动调整窗口高度"></div>
      </section>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<div class="card add-more-card">
  <form method="post" class="add-more-form">
    <input type="hidden" name="csrf" value="<?= e(token()) ?>">
    <input type="hidden" name="act" value="add">
    <label class="sr-only" for="add-code">股票代码</label>
    <input id="add-code" name="code" placeholder="输入代码，如 sh600519 / hk00700 / usAAPL" autocomplete="off" required>
    <button class="btn primary" type="submit">添加更多</button>
  </form>
  <p class="muted" style="margin:10px 0 0;font-size:12.5px">支持 A股、港股、美股、外汇与概念代码；每格可单独拖动调整高度。上限 <?= $quota ?> 格。</p>
</div>

<script src="<?= e(asset_url('public/vendor/echarts.min.js')) ?>"></script>
<script>
(function () {
  var grid = document.getElementById('multi-grid');
  if (!grid || typeof echarts === 'undefined') return;

  function css(name, fallback) {
    try {
      var v = getComputedStyle(document.documentElement).getPropertyValue(name);
      return (v || '').trim() || fallback;
    } catch (e) { return fallback; }
  }
  var dark = document.documentElement.getAttribute('data-theme') === 'dark';
  var C = {
    up: css('--up', '#e5484d'),
    down: css('--down', '#12a594'),
    txt: dark ? '#cfd8e3' : '#2a3441',
    sub: dark ? '#7f8b9c' : '#8290a3',
    grid: dark ? '#252d3a' : '#eef1f6'
  };

  function ma(values, n) {
    var out = [];
    for (var i = 0; i < values.length; i++) {
      if (i < n - 1) { out.push('-'); continue; }
      var s = 0;
      for (var j = i - n + 1; j <= i; j++) s += values[j];
      out.push(+(s / n).toFixed(2));
    }
    return out;
  }

  function draw(box, rows) {
    var dates = [], ohlc = [], vol = [], closes = [], vols = [];
    for (var i = 0; i < rows.length; i++) {
      var r = rows[i];
      dates.push(String(r[0]).substr(5));
      ohlc.push([+r[1], +r[2], +r[4], +r[3]]);
      vol.push(+r[5]);
      closes.push(+r[2]);
      vols.push(+r[5]);
    }
    var chart = echarts.init(box, null, { renderer: 'canvas' });
    box.__chart = chart;
    var opt = {
      animation: false,
      backgroundColor: 'transparent',
      textStyle: { color: C.txt },
      grid: [
        { left: 6, right: 50, top: 8, height: '56%' },
        { left: 6, right: 50, top: '74%', height: '16%' }
      ],
      axisPointer: { link: [{ xAxisIndex: 'all' }] },
      tooltip: {
        trigger: 'axis',
        axisPointer: { type: 'cross' },
        backgroundColor: dark ? 'rgba(20,25,34,.92)' : 'rgba(255,255,255,.96)',
        borderColor: C.grid,
        textStyle: { color: C.txt, fontSize: 11 }
      },
      xAxis: [
        { type: 'category', data: dates, gridIndex: 0, boundaryGap: true,
          axisLine: { lineStyle: { color: C.grid } },
          axisLabel: { show: false }, axisTick: { show: false } },
        { type: 'category', data: dates, gridIndex: 1, boundaryGap: true,
          axisLine: { lineStyle: { color: C.grid } },
          axisLabel: { fontSize: 9, color: C.sub, interval: Math.max(1, Math.floor(dates.length / 4)) },
          axisTick: { show: false } }
      ],
      yAxis: [
        { scale: true, gridIndex: 0, splitNumber: 3,
          axisLabel: { fontSize: 9, color: C.sub },
          splitLine: { lineStyle: { color: C.grid, opacity: .7 } } },
        { gridIndex: 1, splitNumber: 1, axisLabel: { show: false },
          splitLine: { show: false }, axisLine: { show: false } }
      ],
      dataZoom: [
        { type: 'inside', xAxisIndex: [0, 1], start: 62, end: 100, zoomOnMouseWheel: true, moveOnMouseMove: true },
        { type: 'slider', xAxisIndex: [0, 1], height: 10, bottom: 2, start: 62, end: 100,
          borderColor: 'transparent', backgroundColor: 'transparent',
          fillerColor: dark ? 'rgba(120,150,200,.18)' : 'rgba(80,120,200,.12)',
          handleStyle: { color: C.sub }, textStyle: { color: C.sub, fontSize: 9 } }
      ],
      series: [
        { name: 'K', type: 'candlestick', data: ohlc,
          itemStyle: { color: C.up, color0: C.down, borderColor: C.up, borderColor0: C.down } },
        { name: 'MA5', type: 'line', data: ma(closes, 5), symbol: 'none', smooth: true,
          lineStyle: { width: 1, color: '#e6a23c', opacity: .9 } },
        { name: 'MA10', type: 'line', data: ma(closes, 10), symbol: 'none', smooth: true,
          lineStyle: { width: 1, color: '#6aa9ff', opacity: .9 } },
        { name: 'MA20', type: 'line', data: ma(closes, 20), symbol: 'none', smooth: true,
          lineStyle: { width: 1, color: '#b07cff', opacity: .85 } },
        { name: 'VOL', type: 'bar', xAxisIndex: 1, yAxisIndex: 1, data: vols,
          itemStyle: { color: function (p) {
            var i = p.dataIndex;
            return (closes[i] >= (i > 0 ? closes[i - 1] : closes[i])) ? C.up : C.down;
          } } }
      ]
    };
    chart.setOption(opt);
    box.__loaded = true;
  }

  function load(box) {
    if (box.__inited) return;
    box.__inited = true;
    var code = box.getAttribute('data-code');
    var req = new XMLHttpRequest();
    req.open('GET', window.APP_BASE + 'api/kline.php?code=' + encodeURIComponent(code) + '&period=day&n=200', true);
    req.onreadystatechange = function () {
      if (req.readyState !== 4) return;
      if (req.status !== 200) { box.innerHTML = '<span class="mchart-err">加载失败</span>'; return; }
      var j;
      try { j = JSON.parse(req.responseText); } catch (e) { box.innerHTML = '<span class="mchart-err">数据解析失败</span>'; return; }
      var d = (j.data && j.data.data) ? j.data.data : [];
      if (!d.length) { box.innerHTML = '<span class="mchart-err">暂无K线数据</span>'; return; }
      box.innerHTML = '';
      draw(box, d);
    };
    req.send();
  }

  var cells = grid.querySelectorAll('.mchart');
  if (window.intersectionObserver !== undefined && 'IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (entries) {
      for (var i = 0; i < entries.length; i++) {
        if (entries[i].isIntersecting) {
          load(entries[i].target);
          io.unobserve(entries[i].target);
        }
      }
    }, { rootMargin: '200px' });
    for (var i = 0; i < cells.length; i++) io.observe(cells[i]);
  } else {
    for (var k = 0; k < cells.length; k++) load(cells[k]);
  }

  // 窗口高度拖动（鼠标 + 触摸统一用 pointer 事件，Firefox/Chrome 均支持）
  var handles = grid.querySelectorAll('.mresize');
  for (var h = 0; h < handles.length; h++) {
    (function (handle) {
      var startY = 0, startH = 0, cell = handle.parentNode, dragging = false;
      function down(ev) {
        ev.preventDefault();
        dragging = true;
        startY = ev.clientY || (ev.touches && ev.touches[0] ? ev.touches[0].clientY : 0);
        startH = cell.offsetHeight;
        handle.setPointerCapture && handle.setPointerCapture(ev.pointerId);
      }
      function move(ev) {
        if (!dragging) return;
        var y = ev.clientY || (ev.touches && ev.touches[0] ? ev.touches[0].clientY : 0);
        var nh = Math.max(200, Math.min(760, startH + (y - startY)));
        cell.style.height = nh + 'px';
        var box = cell.querySelector('.mchart');
        if (box && box.__chart) box.__chart.resize();
        ev.preventDefault();
      }
      function up() {
        if (!dragging) return;
        dragging = false;
        var id = handle.getAttribute('data-id');
        var body = 'act=resize&id=' + encodeURIComponent(id) + '&height=' + cell.offsetHeight +
          '&csrf=' + encodeURIComponent(window.__CSRF || '');
        var x = new XMLHttpRequest();
        x.open('POST', window.APP_BASE + 'user/charts.php', true);
        x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        x.send(body);
      }
      handle.addEventListener('pointerdown', down, false);
      handle.addEventListener('pointermove', move, false);
      handle.addEventListener('pointerup', up, false);
      handle.addEventListener('pointercancel', up, false);
      // 触摸兜底（老 Firefox 无 pointer 事件时）
      if (!window.PointerEvent) {
        handle.addEventListener('touchstart', down, { passive: false });
        handle.addEventListener('touchmove', move, { passive: false });
        handle.addEventListener('touchend', up, false);
      }
    })(handles[h]);
  }

  window.addEventListener('resize', function () {
    for (var i = 0; i < cells.length; i++) {
      if (cells[i].__chart) cells[i].__chart.resize();
    }
  });
  document.addEventListener('visibilitychange', function () {
    if (!document.hidden) {
      for (var i = 0; i < cells.length; i++) if (cells[i].__chart) cells[i].__chart.resize();
    }
  });
  // 主题切换后重载图表配色
  var tt = document.getElementById('theme-toggle');
  if (tt) tt.addEventListener('click', function () { setTimeout(function () { location.reload(); }, 80); });
})();
</script>
<script>window.__CSRF = '<?= e(token()) ?>';</script>
<?php page_foot(); ?>
