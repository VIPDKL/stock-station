<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
$me = Auth::me();

$markets = [
    'all' => '全部', 'cn' => 'A股', 'hk' => '港股', 'us' => '美股', 'fx' => '外汇', 'ds' => '概念', 'custom' => '自定义',
];
$market = (string)($_GET['market'] ?? 'all');
if (!isset($markets[$market])) $market = 'all';
$kw = trim((string)($_GET['q'] ?? ''));
$sort = (string)($_GET['sort'] ?? 'pct_desc');

$rows = Market::stockList($market, $kw, 300);
$codes = array_column($rows, 'code');
$q = $codes ? Market::quotes($codes) : [];

$upCount = 0; $downCount = 0;
foreach ($rows as $r) {
    $pct = isset($q[$r['code']]) ? (float)$q[$r['code']]['pct'] : 0;
    if ($pct > 0) $upCount++; elseif ($pct < 0) $downCount++;
}

usort($rows, function ($a, $b) use ($q, $sort) {
    $pa = isset($q[$a['code']]) ? $q[$a['code']] : null;
    $pb = isset($q[$b['code']]) ? $q[$b['code']] : null;
    switch ($sort) {
        case 'pct_asc':
            return (($pa['pct'] ?? 0) <=> ($pb['pct'] ?? 0));
        case 'price_desc':
            return (($pb['price'] ?? 0) <=> ($pa['price'] ?? 0));
        case 'price_asc':
            return (($pa['price'] ?? 0) <=> ($pb['price'] ?? 0));
        case 'amount_desc':
            return (($pb['amount'] ?? 0) <=> ($pa['amount'] ?? 0));
        default:
            return (($pb['pct'] ?? 0) <=> ($pa['pct'] ?? 0));
    }
});

page_head('行情中心', 'list');
?>
<div class="card">
  <div class="table-head">
    <div>
      <h3 style="margin:0 0 6px">行情中心</h3>
      <p class="muted" style="margin:0">共 <?= count($rows) ?> 个品种 · <span class="up">上涨 <?= $upCount ?></span> · <span class="down">下跌 <?= $downCount ?></span><?= Setting::get('sync_enabled', '1') !== '1' ? ' · <b>外部行情同步已暂停</b>' : '' ?></p>
    </div>
    <form method="get" class="searchbar" style="margin:0">
      <input type="hidden" name="market" value="<?= e($market) ?>">
      <input name="q" value="<?= e($kw) ?>" placeholder="代码或名称关键词" autocomplete="off">
      <select name="sort">
        <option value="pct_desc" <?= $sort === 'pct_desc' ? 'selected' : '' ?>>涨幅从高到低</option>
        <option value="pct_asc" <?= $sort === 'pct_asc' ? 'selected' : '' ?>>涨幅从低到高</option>
        <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>价格从高到低</option>
        <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>价格从低到高</option>
        <option value="amount_desc" <?= $sort === 'amount_desc' ? 'selected' : '' ?>>成交额优先</option>
      </select>
      <button class="btn primary" type="submit">筛选</button>
    </form>
  </div>

  <div class="mkt-tabs" style="margin:0 0 12px">
    <?php foreach ($markets as $k => $v): ?>
      <a class="mkt-tab <?= $market === $k ? 'on' : '' ?>" href="<?= BASE_URL ?>stock/list.php?market=<?= $k ?>&q=<?= urlencode($kw) ?>&sort=<?= e($sort) ?>"><?= $v ?></a>
    <?php endforeach; ?>
  </div>

  <div class="tbl-wrap">
    <table class="tbl tbl-quote">
      <thead><tr><th>名称</th><th>代码</th><th>市场</th><th class="num">最新</th><th class="num">涨跌额</th><th class="num">涨跌幅</th><th class="num">成交额(万)</th><th>操作</th></tr></thead>
      <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="8" class="muted" style="padding:22px">没有匹配的品种</td></tr>
      <?php else: foreach ($rows as $r): $qq = $q[$r['code']] ?? null; $cls = $qq && $qq['pct'] > 0 ? 'up' : ($qq && $qq['pct'] < 0 ? 'down' : 'flat'); ?>
        <tr>
          <td><b><?= e($r['name']) ?></b><?= !empty($r['owner_id']) ? ' <span class="badge">自建</span>' : '' ?></td>
          <td class="muted"><?= e($r['code']) ?></td>
          <td class="muted"><?= e(['a' => 'A股', 'hk' => '港股', 'us' => '美股', 'fx' => '外汇', 'ds' => '概念', 'custom' => '自定义'][$r['market']] ?? 'A股') ?></td>
          <td class="num <?= $cls ?>"><?= $qq ? money($qq['price']) : '--' ?></td>
          <td class="num <?= $cls ?>"><?= $qq ? money($qq['change']) : '--' ?></td>
          <td class="num <?= $cls ?>"><?= $qq ? pct($qq['pct']) : '--' ?></td>
          <td class="num"><?= $qq && $qq['amount'] > 0 ? money($qq['amount'] / 10000, 1) : '—' ?></td>
          <td class="ops">
            <a class="mini" href="<?= BASE_URL ?>stock/detail.php?code=<?= urlencode($r['code']) ?>">K线</a>
            <?php if ($me): ?>
              <a class="mini" href="<?= BASE_URL ?>trade/center.php?code=<?= urlencode($r['code']) ?>&side=buy">买入</a>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php page_foot(); ?>
