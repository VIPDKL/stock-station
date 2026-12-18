<?php
define('APP_RUN', true);
require __DIR__ . '/includes/bootstrap.php';
$me = Auth::me();

$labels = [
    'sh000001' => '上证指数', 'sz399001' => '深证成指', 'sz399006' => '创业板指',
    'sh000300' => '沪深300', 'sh000905' => '中证500',
];
$idx = Market::indices();
$up   = Market::hotList('up', 8);
$down = Market::hotList('down', 8);

$markets = ['a' => 'A股', 'hk' => '港股', 'us' => '美股', 'fx' => '外汇', 'ds' => '概念'];
$mkt = (string)($_GET['m'] ?? 'a');
if (!isset($markets[$mkt])) $mkt = 'a';
$mrows = Market::stockList($mkt === 'a' ? 'cn' : $mkt, '', 14);
$mq = $mrows ? Market::quotes(array_column($mrows, 'code')) : [];

$anns = [];
$popAnn = null;
try {
    $anns = DB::all("SELECT * FROM " . PREFIX . "announcements WHERE is_published = 1
        AND (start_at = 0 OR start_at <= UNIX_TIMESTAMP()) AND (end_at = 0 OR end_at >= UNIX_TIMESTAMP())
        ORDER BY pinned DESC, id DESC LIMIT 3");
    foreach ($anns as $a) {
        if (in_array($a['atype'], ['popup', 'modal'], true)) { $popAnn = $a; break; }
    }
} catch (Throwable $ex) {
}

$myCash = 0; $myMv = 0; $myPnl = 0;
if ($me) {
    $myCash = (float)$me['cash'];
    $hrows = DB::all("SELECT code,shares,avg_cost FROM " . PREFIX . "holdings WHERE user_id=? AND shares>0", [$me['id']]);
    $q = $hrows ? Market::quotes(array_column($hrows, 'code')) : [];
    foreach ($hrows as $h) {
        $p = isset($q[$h['code']]['price']) ? (float)$q[$h['code']]['price'] : 0;
        if ($p > 0) {
            $myMv += $h['shares'] * $p;
            $myPnl += $h['shares'] * ($p - (float)$h['avg_cost']);
        }
    }
}
page_head('首页', 'home');
$cur = Setting::get('currency_symbol', '¥');
?>
<div class="card search-card">
  <div class="searchbar" style="margin:0">
    <input id="global-search" placeholder="输入股票代码或名称，例如 600519 / 茅台 / hk00700 / usAAPL" autocomplete="off">
    <button class="btn primary" id="global-search-btn" type="button">搜索</button>
    <span class="muted hot-line">热门：贵州茅台 600519 · 宁德时代 300750 · 腾讯 hk00700 · 苹果 usAAPL</span>
  </div>
</div>

<!-- 市场概览：当前股票市场 -->
<section class="card market-overview">
  <div class="overview-head">
    <div>
      <h3 style="margin:0 0 4px">当前股票市场</h3>
      <p class="muted" style="margin:0">指数快照与市场切换 · 数据来自公共行情接口</p>
    </div>
    <nav class="mkt-tabs" aria-label="市场切换">
      <?php foreach ($markets as $k => $v): ?>
        <a class="mkt-tab <?= $mkt === $k ? 'on' : '' ?>" href="<?= BASE_URL ?>index.php?m=<?= $k ?>"><?= $v ?></a>
      <?php endforeach; ?>
    </nav>
  </div>
  <div class="grid c4 idx-grid">
    <?php foreach ($labels as $code => $name): $q = $idx[$code] ?? null; ?>
    <div class="idx-card">
      <div class="idx-name"><?= e($name) ?> <span class="muted"><?= e($code) ?></span></div>
      <div class="idx-val <?= $q && $q['pct'] > 0 ? 'up' : ($q && $q['pct'] < 0 ? 'down' : 'flat') ?>">
        <?= $q ? money($q['price']) : '--' ?>
      </div>
      <div class="metric">涨跌 <span class="<?= $q && $q['pct'] > 0 ? 'up' : ($q && $q['pct'] < 0 ? 'down' : 'flat') ?>"><?= $q ? pct($q['pct']) : '--' ?></span></div>
    </div>
    <?php endforeach; ?>
  </div>

  <div class="tbl-wrap" style="margin-top:14px">
    <table class="tbl tbl-market">
      <thead><tr><th>名称</th><th>代码</th><th class="num">最新</th><th class="num">涨跌幅</th><th>操作</th></tr></thead>
      <tbody>
      <?php if (!$mrows): ?>
        <tr><td colspan="5" class="muted" style="padding:18px">该市场暂无品种</td></tr>
      <?php else: foreach ($mrows as $r): $q = $mq[$r['code']] ?? null; ?>
        <tr>
          <td><b><?= e($r['name']) ?></b></td>
          <td class="muted"><?= e($r['code']) ?></td>
          <td class="num"><?= $q ? money($q['price']) : '--' ?></td>
          <td class="num <?= $q && $q['pct'] > 0 ? 'up' : ($q && $q['pct'] < 0 ? 'down' : 'flat') ?>"><?= $q ? pct($q['pct']) : '--' ?></td>
          <td class="ops"><a class="mini" href="<?= BASE_URL ?>stock/detail.php?code=<?= urlencode($r['code']) ?>">K线</a></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- 功能分类 -->
<section class="func-groups">
  <div class="func-group">
    <h4>行情看盘</h4>
    <div class="func-links">
      <a href="<?= BASE_URL ?>stock/list.php">行情中心</a>
      <a href="<?= BASE_URL ?>stock/list.php?market=hk">港股</a>
      <a href="<?= BASE_URL ?>stock/list.php?market=us">美股</a>
      <a href="<?= BASE_URL ?>stock/list.php?market=fx">外汇</a>
      <a href="<?= BASE_URL ?>stock/list.php?market=ds">概念股</a>
    </div>
  </div>
  <div class="func-group">
    <h4>模拟交易</h4>
    <div class="func-links">
      <a href="<?= BASE_URL ?>trade/center.php">交易中心</a>
      <a href="<?= BASE_URL ?>trade/history.php">成交与流水</a>
      <a href="<?= BASE_URL ?>trade/rank.php">收益排行</a>
      <a href="<?= BASE_URL ?>user/watchlist.php">我的自选</a>
    </div>
  </div>
  <div class="func-group">
    <h4>我的工具</h4>
    <div class="func-links">
      <a href="<?= BASE_URL ?>user/charts.php">多图表工作台</a>
      <a href="<?= BASE_URL ?>user/mail.php">消息中心</a>
      <a href="<?= BASE_URL ?>user/profile.php">个人中心</a>
      <?php if ($me && (int)$me['role'] >= 1): ?><a href="<?= BASE_URL ?>admin/index.php">管理后台</a><?php endif; ?>
    </div>
  </div>
  <div class="func-group">
    <h4>帮助与公益</h4>
    <div class="func-links">
      <a href="<?= BASE_URL ?>rescue.php">走失儿童救援指引</a>
      <a href="<?= BASE_URL ?>user/register.php">注册新账号</a>
      <a href="<?= BASE_URL ?>user/login.php">登录</a>
    </div>
  </div>
</section>

<?php if ($me): ?>
<div class="stat-row">
  <div class="card"><div class="metric">可用模拟资金</div><div class="v up"><?= fmt_money($myCash) ?></div><div class="muted">可用于买入的现金</div></div>
  <div class="card"><div class="metric">持仓市值（实时估算）</div><div class="v"><?= fmt_money($myMv) ?></div><div class="muted">按最新价计算</div></div>
  <div class="card"><div class="metric">浮动盈亏</div><div class="v <?= $myPnl > 0 ? 'up' : ($myPnl < 0 ? 'down' : 'flat') ?>"><?= fmt_money($myPnl) ?></div><div class="muted">相对持仓成本</div></div>
  <div class="card"><div class="metric">总资产</div><div class="v"><?= fmt_money($myCash + $myMv) ?></div>
    <div class="metric" style="gap:8px;margin-top:6px">
      <a class="btn small primary" href="<?= BASE_URL ?>trade/center.php">交易中心</a>
      <a class="btn small ghost" href="<?= BASE_URL ?>trade/rank.php">排行榜</a>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if ($anns): ?>
<div class="ann-list">
  <?php foreach ($anns as $a): ?>
    <div class="flash flash-info">
      <b><?= $a['pinned'] ? '置顶 · ' : '' ?>公告：</b><?= e($a['title']) ?>
      — <?= e(mb_substr(trim(preg_replace('/[#*>`|]/u', '', strip_tags((string)($a['body'] ?? '')))), 0, 110)) ?>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="grid c2">
  <div class="card card-flush">
    <h3>涨幅榜 TOP8 <span class="muted">实时</span></h3>
    <?php if (!empty($up['error'])): ?><p class="muted" style="padding:0 18px 8px"><?= e($up['error']) ?></p><?php endif; ?>
    <?php if (empty($up['list'])): ?><p class="muted" style="padding:0 18px 16px">暂无榜单数据</p><?php else: ?>
    <div class="tbl-wrap"><table class="tbl tbl-narrow">
      <thead><tr><th>名称</th><th class="num">最新</th><th class="num">涨跌幅</th><th class="num">成交额(万)</th></tr></thead>
      <tbody>
      <?php foreach ($up['list'] as $r): ?>
        <tr><td><a href="<?= BASE_URL ?>stock/detail.php?code=<?= e($r['code']) ?>"><?= e($r['name']) ?></a><div class="muted"><?= e($r['code']) ?></div></td>
          <td class="num"><?= money($r['price']) ?></td>
          <td class="num up"><?= pct($r['pct']) ?></td>
          <td class="num"><?= money($r['amount'] / 10000, 1) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>
  <div class="card card-flush">
    <h3>跌幅榜 TOP8 <span class="muted">实时</span></h3>
    <?php if (!empty($down['error'])): ?><p class="muted" style="padding:0 18px 8px"><?= e($down['error']) ?></p><?php endif; ?>
    <?php if (empty($down['list'])): ?><p class="muted" style="padding:0 18px 16px">暂无榜单数据</p><?php else: ?>
    <div class="tbl-wrap"><table class="tbl tbl-narrow">
      <thead><tr><th>名称</th><th class="num">最新</th><th class="num">涨跌幅</th><th class="num">成交额(万)</th></tr></thead>
      <tbody>
      <?php foreach ($down['list'] as $r): ?>
        <tr><td><a href="<?= BASE_URL ?>stock/detail.php?code=<?= e($r['code']) ?>"><?= e($r['name']) ?></a><div class="muted"><?= e($r['code']) ?></div></td>
          <td class="num"><?= money($r['price']) ?></td>
          <td class="num down"><?= pct($r['pct']) ?></td>
          <td class="num"><?= money($r['amount'] / 10000, 1) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </div>
</div>

<?php if ($popAnn): ?>
<div class="ann-modal" id="ann-modal" role="dialog" aria-modal="true" aria-label="公告">
  <div class="ann-modal-card" style="<?= (int)$popAnn['width'] > 0 ? 'max-width:' . (int)$popAnn['width'] . 'px' : '' ?>">
    <div class="ann-modal-head">
      <b><?= e($popAnn['title']) ?></b>
      <button type="button" class="ann-close" id="ann-close" aria-label="关闭公告">×</button>
    </div>
    <div class="md-body ann-modal-body" style="<?= (int)$popAnn['height'] > 0 ? 'max-height:' . (int)$popAnn['height'] . 'px;overflow:auto' : '' ?>">
      <?= Mail::render($popAnn['body'] ?? '') ?>
    </div>
  </div>
</div>
<script>
(function () {
  var m = document.getElementById('ann-modal'), c = document.getElementById('ann-close');
  if (!m) return;
  try { if (localStorage.getItem('ann_seen_' + <?= (int)$popAnn['id'] ?>)) { m.parentNode.removeChild(m); return; } } catch (e) {}
  function close() {
    m.className += ' hide';
    try { localStorage.setItem('ann_seen_' + <?= (int)$popAnn['id'] ?>, '1'); } catch (e) {}
    setTimeout(function () { if (m.parentNode) m.parentNode.removeChild(m); }, 200);
  }
  if (c) c.addEventListener('click', close, false);
  m.addEventListener('click', function (ev) { if (ev.target === m) close(); }, false);
})();
</script>
<?php endif; ?>
<?php page_foot(); ?>
