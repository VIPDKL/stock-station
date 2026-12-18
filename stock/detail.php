<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
$me = Auth::me();
$code = Market::code($_GET['code'] ?? '');
if (!$code) {
    flash('danger', '股票代码无效');
    redirect(BASE_URL . 'stock/list.php');
}
discuss_handle($code);
$q = Market::quote($code);
$seedName = DB::row("SELECT name FROM " . PREFIX . "stocks WHERE code=?", [$code]);
$name = ($q['name'] ?? '') ?: (($seedName['name'] ?? '') ?: Market::six($code));
$marketName = ['a' => 'A股', 'hk' => '港股', 'us' => '美股', 'fx' => '外汇', 'ds' => '概念', 'custom' => '自定义'][Market::marketOf($code)] ?? 'A股';

$inWatch = false;
$inCharts = false;
$myOrders = [];
if ($me) {
    $inWatch = (bool)DB::row("SELECT id FROM " . PREFIX . "watchlist WHERE user_id=? AND code=?", [$me['id'], $code]);
    $inCharts = (bool)DB::row("SELECT id FROM " . PREFIX . "charts WHERE user_id=? AND code=?", [$me['id'], $code]);
    $myOrders = DB::all("SELECT side,price,shares,fee,amount,created_at FROM " . PREFIX . "orders
        WHERE user_id=? AND code=? ORDER BY id DESC LIMIT 5", [$me['id'], $code]);
}
page_head(($name ?: $code) . ' 行情', 'list');
?>
<div class="card" style="margin-bottom:16px">
  <div class="quote-head">
    <div>
      <div class="qname"><?= e($name) ?> <span class="muted"><?= e($code) ?></span> <span class="badge"><?= e($marketName) ?></span></div>
      <div class="big <?= $q && $q['pct'] > 0 ? 'up' : ($q && $q['pct'] < 0 ? 'down' : 'flat') ?>" id="q-price">
        <?= $q ? money($q['price']) : '--' ?>
      </div>
    </div>
    <div>涨跌额 <span id="q-chg" class="<?= $q && $q['change'] > 0 ? 'up' : ($q && $q['change'] < 0 ? 'down' : 'flat') ?>" style="font-size:18px;font-weight:700"><?= $q ? money($q['change']) : '--' ?></span></div>
    <div>涨跌幅 <span id="q-pct" class="<?= $q && $q['pct'] > 0 ? 'up' : ($q && $q['pct'] < 0 ? 'down' : 'flat') ?>" style="font-size:18px;font-weight:700"><?= $q ? pct($q['pct']) : '--' ?></span></div>
    <div class="muted" id="q-time"><?= $q && !empty($q['time']) && strtotime($q['time']) ? date('Y-m-d H:i:s', strtotime($q['time'])) : '本地定价' ?></div>
  </div>
  <div class="quote-sub">
    <div>昨收 <span id="q-prev"><?= $q ? money($q['prev']) : '--' ?></span></div>
    <div>今开 <span id="q-open"><?= $q ? money($q['open']) : '--' ?></span></div>
    <div>最高 <span id="q-high"><?= $q ? money($q['high']) : '--' ?></span></div>
    <div>最低 <span id="q-low"><?= $q ? money($q['low']) : '--' ?></span></div>
    <div>成交量(手) <span id="q-vol"><?= $q ? money($q['vol'], 0) : '--' ?></span></div>
    <div>成交额(万) <span id="q-amount"><?= $q ? money($q['amount'], 1) : '--' ?></span></div>
  </div>
  <div class="qty-quick" style="margin-top:14px">
    <?php if ($me): ?>
      <a class="btn small primary" href="<?= BASE_URL ?>trade/center.php?code=<?= e($code) ?>&side=buy">买入模拟盘</a>
      <a class="btn small danger" href="<?= BASE_URL ?>trade/center.php?code=<?= e($code) ?>&side=sell">卖出模拟盘</a>
      <form method="post" action="<?= BASE_URL ?>user/watchlist.php?back=detail">
        <input type="hidden" name="csrf" value="<?= e(token()) ?>">
        <input type="hidden" name="action" value="<?= $inWatch ? 'remove' : 'add' ?>">
        <input type="hidden" name="code" value="<?= e($code) ?>">
        <button class="btn small <?= $inWatch ? 'ghost' : 'dark' ?>" type="submit"><?= $inWatch ? '移出自选' : '加入自选' ?></button>
      </form>
      <form method="post" action="<?= BASE_URL ?>user/charts.php">
        <input type="hidden" name="csrf" value="<?= e(token()) ?>">
        <input type="hidden" name="act" value="add">
        <input type="hidden" name="code" value="<?= e($code) ?>">
        <button class="btn small <?= $inCharts ? 'ghost' : 'ghost' ?>" type="submit"><?= $inCharts ? '已在多图表中' : '加入多图表工作台' ?></button>
      </form>
    <?php else: ?>
      <a class="btn small primary" href="<?= BASE_URL ?>user/login.php">登录后可加入自选 / 模拟交易</a>
      <a class="btn small ghost" href="<?= BASE_URL ?>user/register.php">免费注册</a>
    <?php endif; ?>
  </div>
</div>

<div class="chart-wrap chart-ez">
  <div class="chart-toolbar">
    <div class="seg" id="period-seg">
      <button type="button" class="on" data-p="day">日K</button>
      <button type="button" data-p="week">周K</button>
      <button type="button" data-p="month">月K</button>
    </div>
    <div class="seg" id="sub-seg">
      <button type="button" class="on" data-sub="vol">成交量</button>
      <button type="button" data-sub="macd">MACD</button>
      <button type="button" data-sub="kdj">KDJ</button>
      <button type="button" data-sub="rsi">RSI</button>
    </div>
    <span class="muted chart-tip">拖动平移 · 滚轮/双指缩放 · 十字光标查看历史</span>
  </div>
  <div id="kline-ez" class="kline-ez"></div>
</div>

<?php if ($me && $myOrders): ?>
<div class="card" style="margin-top:14px">
  <h3>我在该股票的最近交易</h3>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>方向</th><th class="num">成交价</th><th class="num">数量(股)</th><th class="num">手续费</th><th class="num">金额</th><th>时间</th></tr></thead>
    <tbody>
    <?php foreach ($myOrders as $o): ?>
      <tr>
        <td><?= $o['side'] === 'buy' ? '<span class="up">买入</span>' : '<span class="down">卖出</span>' ?></td>
        <td class="num"><?= money($o['price']) ?></td>
        <td class="num"><?= (int)$o['shares'] ?></td>
        <td class="num"><?= money($o['fee']) ?></td>
        <td class="num"><?= money($o['amount']) ?></td>
        <td><?= ts_to_date($o['created_at']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php endif; ?>

<script src="<?= e(asset_url('public/vendor/echarts.min.js')) ?>"></script>
<script>
(function () {
  var code = '<?= e($code) ?>';
  var period = 'day', sub = 'vol';
  var chart = null, box = document.getElementById('kline-ez');
  var dark = document.documentElement.getAttribute('data-theme') === 'dark';

  function cssv(n, f) {
    try { var v = getComputedStyle(document.documentElement).getPropertyValue(n); return (v || '').trim() || f; } catch (e) { return f; }
  }
  var C = {
    up: cssv('--up', '#e5484d'), down: cssv('--down', '#12a594'),
    txt: dark ? '#cfd8e3' : '#26303c', sub: dark ? '#7f8b9c' : '#7c8898',
    grid: dark ? '#242c38' : '#edf1f6'
  };

  function ema(arr, n) {
    var k = 2 / (n + 1), out = [], prev = null;
    for (var i = 0; i < arr.length; i++) {
      prev = prev === null ? arr[i] : arr[i] * k + prev * (1 - k);
      out.push(prev);
    }
    return out;
  }
  function ma(arr, n) {
    var out = [];
    for (var i = 0; i < arr.length; i++) {
      if (i < n - 1) { out.push('-'); continue; }
      var s = 0;
      for (var j = i - n + 1; j <= i; j++) s += arr[j];
      out.push(+(s / n).toFixed(3));
    }
    return out;
  }
  function macdArr(closes) {
    var e12 = ema(closes, 12), e26 = ema(closes, 26), dif = [], i;
    for (i = 0; i < closes.length; i++) dif.push(e12[i] - e26[i]);
    var dea = ema(dif, 9), hist = [];
    for (i = 0; i < dif.length; i++) hist.push(2 * (dif[i] - dea[i]));
    return { dif: dif, dea: dea, hist: hist };
  }
  function kdjArr(high, low, close) {
    var k = [], d = [], j = [], pk = 50, pd = 50, n = 9;
    for (var i = 0; i < close.length; i++) {
      var hh = -1e18, ll = 1e18;
      for (var x = Math.max(0, i - n + 1); x <= i; x++) { if (high[x] > hh) hh = high[x]; if (low[x] < ll) ll = low[x]; }
      var rsv = hh === ll ? 50 : (close[i] - ll) / (hh - ll) * 100;
      pk = (2 / 3) * pk + (1 / 3) * rsv;
      pd = (2 / 3) * pd + (1 / 3) * pk;
      k.push(+pk.toFixed(2)); d.push(+pd.toFixed(2)); j.push(+(3 * pk - 2 * pd).toFixed(2));
    }
    return { k: k, d: d, j: j };
  }
  function rsiArr(closes, n) {
    var out = [], g = 0, l = 0;
    for (var i = 0; i < closes.length; i++) {
      if (i === 0) { out.push('-'); continue; }
      var ch = closes[i] - closes[i - 1];
      g += Math.max(0, ch); l += Math.max(0, -ch);
      if (i >= n) { var c0 = closes[i - n + 1] - closes[i - n]; g -= Math.max(0, c0); l -= Math.max(0, -c0); }
      out.push(g + l === 0 ? 50 : +(100 * g / (g + l)).toFixed(2));
    }
    return out;
  }

  function subSeries(d, closes, highs, lows) {
    if (sub === 'macd') {
      var m = macdArr(closes);
      return [
        { name: 'DIF', type: 'line', xAxisIndex: 1, yAxisIndex: 1, data: m.dif, symbol: 'none', lineStyle: { width: 1, color: '#e6a23c' } },
        { name: 'DEA', type: 'line', xAxisIndex: 1, yAxisIndex: 1, data: m.dea, symbol: 'none', lineStyle: { width: 1, color: '#6aa9ff' } },
        { name: 'MACD', type: 'bar', xAxisIndex: 1, yAxisIndex: 1, data: m.hist,
          itemStyle: { color: function (p) { return p.value >= 0 ? C.up : C.down; } } }
      ];
    }
    if (sub === 'kdj') {
      var kd = kdjArr(highs, lows, closes);
      return [
        { name: 'K', type: 'line', xAxisIndex: 1, yAxisIndex: 1, data: kd.k, symbol: 'none', lineStyle: { width: 1, color: '#e6a23c' } },
        { name: 'D', type: 'line', xAxisIndex: 1, yAxisIndex: 1, data: kd.d, symbol: 'none', lineStyle: { width: 1, color: '#6aa9ff' } },
        { name: 'J', type: 'line', xAxisIndex: 1, yAxisIndex: 1, data: kd.j, symbol: 'none', lineStyle: { width: 1, color: '#b07cff' } }
      ];
    }
    if (sub === 'rsi') {
      return [
        { name: 'RSI6', type: 'line', xAxisIndex: 1, yAxisIndex: 1, data: rsiArr(closes, 6), symbol: 'none', lineStyle: { width: 1, color: '#e6a23c' } },
        { name: 'RSI12', type: 'line', xAxisIndex: 1, yAxisIndex: 1, data: rsiArr(closes, 12), symbol: 'none', lineStyle: { width: 1, color: '#6aa9ff' } },
        { name: 'RSI24', type: 'line', xAxisIndex: 1, yAxisIndex: 1, data: rsiArr(closes, 24), symbol: 'none', lineStyle: { width: 1, color: '#b07cff' } }
      ];
    }
    // 成交量
    return [{ name: '成交量', type: 'bar', xAxisIndex: 1, yAxisIndex: 1, data: d.map(function (r) { return +r[5]; }),
      itemStyle: { color: function (p) {
        var i = p.dataIndex; return closes[i] >= (i > 0 ? closes[i - 1] : closes[i]) ? C.up : C.down;
      } } }];
  }

  function render(rows) {
    var dates = [], ohlc = [], closes = [], highs = [], lows = [], vols = [];
    for (var i = 0; i < rows.length; i++) {
      var r = rows[i];
      dates.push(String(r[0]));
      ohlc.push([+r[1], +r[2], +r[4], +r[3]]);
      closes.push(+r[2]); highs.push(+r[3]); lows.push(+r[4]); vols.push(+r[5]);
    }
    if (!chart) chart = echarts.init(box, null, { renderer: 'canvas' });
    var series = [
      { name: 'K线', type: 'candlestick', data: ohlc, xAxisIndex: 0, yAxisIndex: 0,
        itemStyle: { color: C.up, color0: C.down, borderColor: C.up, borderColor0: C.down } },
      { name: 'MA5', type: 'line', data: ma(closes, 5), symbol: 'none', smooth: true, lineStyle: { width: 1.2, color: '#e6a23c', opacity: .9 } },
      { name: 'MA10', type: 'line', data: ma(closes, 10), symbol: 'none', smooth: true, lineStyle: { width: 1.2, color: '#6aa9ff', opacity: .9 } },
      { name: 'MA20', type: 'line', data: ma(closes, 20), symbol: 'none', smooth: true, lineStyle: { width: 1.2, color: '#b07cff', opacity: .9 } }
    ].concat(subSeries(rows, closes, highs, lows));

    chart.setOption({
      animation: false,
      backgroundColor: 'transparent',
      textStyle: { color: C.txt },
      legend: { top: 2, left: 8, itemWidth: 12, itemHeight: 8, textStyle: { color: C.sub, fontSize: 10 } },
      grid: [
        { left: 52, right: 62, top: 26, height: '58%' },
        { left: 52, right: 62, top: '72%', height: '18%' }
      ],
      axisPointer: { link: [{ xAxisIndex: 'all' }] },
      tooltip: {
        trigger: 'axis', axisPointer: { type: 'cross' },
        backgroundColor: dark ? 'rgba(18,24,32,.94)' : 'rgba(255,255,255,.97)',
        borderColor: C.grid, textStyle: { color: C.txt, fontSize: 11 },
        formatter: function (params) {
          var p = params[0], idx = p.dataIndex, r = rows[idx];
          if (!r) return '';
          var chg = (+r[2] - +r[1]);
          var pctv = +r[1] ? (chg / +r[1] * 100) : 0;
          var color = chg >= 0 ? '#e5484d' : '#12a594';
          return '<div style="font-size:11px;line-height:1.7">' + r[0] +
            '<br>开 ' + (+r[1]).toFixed(2) + ' 收 <b style="color:' + color + '">' + (+r[2]).toFixed(2) + '</b>' +
            '<br>高 ' + (+r[3]).toFixed(2) + ' 低 ' + (+r[4]).toFixed(2) +
            '<br>涨跌 <b style="color:' + color + '">' + (pctv >= 0 ? '+' : '') + pctv.toFixed(2) + '%</b>' +
            '<br>量 ' + (+r[5]).toLocaleString() + '</div>';
        }
      },
      xAxis: [
        { type: 'category', data: dates, gridIndex: 0, boundaryGap: true, axisLine: { lineStyle: { color: C.grid } }, axisLabel: { show: false }, axisTick: { show: false } },
        { type: 'category', data: dates, gridIndex: 1, boundaryGap: true, axisLine: { lineStyle: { color: C.grid } },
          axisLabel: { fontSize: 9, color: C.sub, hideOverlap: true }, axisTick: { show: false } }
      ],
      yAxis: [
        { scale: true, gridIndex: 0, splitNumber: 4, axisLabel: { fontSize: 10, color: C.sub }, splitLine: { lineStyle: { color: C.grid, opacity: .8 } } },
        { gridIndex: 1, splitNumber: 2, axisLabel: { fontSize: 9, color: C.sub }, splitLine: { lineStyle: { color: C.grid, opacity: .45 } } }
      ],
      dataZoom: [
        { type: 'inside', xAxisIndex: [0, 1], start: 55, end: 100, zoomOnMouseWheel: true, moveOnMouseMove: true, moveOnMouseWheel: false },
        { type: 'slider', xAxisIndex: [0, 1], height: 16, bottom: 8, start: 55, end: 100,
          borderColor: 'transparent', backgroundColor: 'transparent',
          fillerColor: dark ? 'rgba(110,140,200,.20)' : 'rgba(70,110,200,.10)',
          handleStyle: { color: C.sub }, textStyle: { color: C.sub, fontSize: 9 } }
      ],
      series: series
    }, true);
  }

  function fetchData() {
    var x = new XMLHttpRequest();
    x.open('GET', window.APP_BASE + 'api/kline.php?code=' + encodeURIComponent(code) + '&period=' + period + '&n=400', true);
    x.onreadystatechange = function () {
      if (x.readyState !== 4) return;
      if (x.status !== 200) { box.innerHTML = '<p class="muted" style="padding:24px">K线加载失败，请稍后重试</p>'; return; }
      var j;
      try { j = JSON.parse(x.responseText); } catch (e) { return; }
      var d = (j.data && j.data.data) ? j.data.data : [];
      if (!d.length) { box.innerHTML = '<p class="muted" style="padding:24px">暂无K线数据</p>'; return; }
      if (chart) { try { chart.dispose(); } catch (e) {} chart = null; }
      box.innerHTML = '';
      render(d);
    };
    x.send();
  }

  var pbtns = document.querySelectorAll('#period-seg button');
  for (var i = 0; i < pbtns.length; i++) {
    (function (b) {
      b.addEventListener('click', function () {
        for (var k = 0; k < pbtns.length; k++) pbtns[k].classList.remove('on');
        b.classList.add('on');
        period = b.getAttribute('data-p');
        fetchData();
      }, false);
    })(pbtns[i]);
  }
  var sbtns = document.querySelectorAll('#sub-seg button');
  for (var s = 0; s < sbtns.length; s++) {
    (function (b) {
      b.addEventListener('click', function () {
        for (var k = 0; k < sbtns.length; k++) sbtns[k].classList.remove('on');
        b.classList.add('on');
        sub = b.getAttribute('data-sub');
        fetchData();
      }, false);
    })(sbtns[s]);
  }

  window.addEventListener('resize', function () { if (chart) chart.resize(); });
  document.addEventListener('visibilitychange', function () { if (!document.hidden && chart) chart.resize(); });
  fetchData();

  // 报价 5 秒刷新
  function fmt(n, d) { d = d === undefined ? 2 : d; return (n === null || n === undefined || isNaN(n)) ? '--' : Number(n).toFixed(d); }
  function refreshQuote() {
    var r = new XMLHttpRequest();
    r.open('GET', window.APP_BASE + 'api/quote.php?codes=' + encodeURIComponent(code), true);
    r.onreadystatechange = function () {
      if (r.readyState !== 4 || r.status !== 200) return;
      var j; try { j = JSON.parse(r.responseText); } catch (e) { return; }
      var q = j.data && j.data[code];
      if (!q) return;
      function set(id, v, cls) { var el = document.getElementById(id); if (el) { el.textContent = v; if (cls) el.className = cls; } }
      var cls = q.pct > 0 ? 'up' : (q.pct < 0 ? 'down' : 'flat');
      set('q-price', fmt(q.price), 'big ' + cls);
      set('q-chg', fmt(q.change), q.change >= 0 ? 'up' : 'down');
      set('q-pct', (q.pct >= 0 ? '+' : '') + Number(q.pct).toFixed(2) + '%', cls);
      set('q-prev', fmt(q.prev)); set('q-open', fmt(q.open));
      set('q-high', fmt(q.high)); set('q-low', fmt(q.low));
      set('q-vol', fmt(q.vol, 0)); set('q-amount', fmt(q.amount, 1));
    };
    r.send();
  }
  setInterval(refreshQuote, 5000);
})();
</script>
<div style="margin-top:16px"><?= discuss_html($code) ?></div>
<?php page_foot(); ?>
