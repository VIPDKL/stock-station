<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
$me = Auth::me();

$hideAdmin = Setting::get('rank_hide_admin', '1') === '1';
$sqlUsers = "SELECT id,username,role,cash,level,title,gender,uid FROM " . PREFIX . "users
    WHERE status=1 AND COALESCE(hide_rank,0)=0" . ($hideAdmin ? " AND role=0" : "");
$users = DB::all($sqlUsers);
$hold  = DB::all("SELECT user_id,code,shares,avg_cost FROM " . PREFIX . "holdings WHERE shares>0");
$byUser = [];
$allCodes = [];
foreach ($hold as $h) {
    $byUser[$h['user_id']][] = $h;
    $allCodes[$h['code']] = true;
}
$quotes = Market::quotes(array_keys($allCodes));
$initial = (float)Setting::get('initial_cash', '1000000');

$rows = [];
foreach ($users as $u) {
    $mv = 0; $cost = 0;
    foreach (($byUser[$u['id']] ?? []) as $h) {
        $p = $quotes[$h['code']]['price'] ?? (float)$h['avg_cost'];
        $mv += (int)$h['shares'] * $p;
        $cost += (int)$h['shares'] * (float)$h['avg_cost'];
    }
    $total = (float)$u['cash'] + $mv;
    $rows[] = [
        'id' => $u['id'], 'username' => $u['username'], 'role' => (int)$u['role'],
        'cash' => (float)$u['cash'], 'mv' => $mv, 'cost' => $cost,
        'total' => $total, 'pnl' => $mv - $cost, 'net' => $total - $initial,
        'ret' => $initial > 0 ? ($total - $initial) / $initial * 100 : 0,
    ];
}

$tab = (string)($_GET['tab'] ?? 'wealth');
if (!in_array($tab, ['wealth', 'profit', 'loss'], true)) $tab = 'wealth';
if ($tab === 'profit') {
    $rows = array_values(array_filter($rows, function ($r) { return $r['net'] > 0; }));
    usort($rows, function ($a, $b) { return $b['net'] <=> $a['net']; });
} elseif ($tab === 'loss') {
    $rows = array_values(array_filter($rows, function ($r) { return $r['net'] < 0; }));
    usort($rows, function ($a, $b) { return $a['net'] <=> $b['net']; });
} else {
    usort($rows, function ($a, $b) { return $b['total'] <=> $a['total']; });
}
$allRows = $rows;
$rows = array_slice($rows, 0, 50);
$myRank = 0;
if ($me) {
    foreach ($allRows as $i => $r) { if ((int)$r['id'] === (int)$me['id']) { $myRank = $i + 1; break; } }
}
$tabMeta = [
    'wealth' => ['财富榜', '总资产 = 现金 + 实时持仓市值'],
    'profit' => ['利润榜', '累计盈利最多（净资产高于初始资金）'],
    'loss'   => ['亏损榜', '累计亏损最多（净资产低于初始资金）'],
];
page_head('资产排行榜', 'rank');
?>
<?php if ($me): ?>
<div class="card" style="margin-bottom:16px;padding:14px 16px">
  <div class="metric" style="display:flex;gap:16px;flex-wrap:wrap;align-items:center;font-size:13.5px">
    <span>我的排名：<b style="font-size:19px;color:var(--brand)"><?= $myRank > 0 ? '第 ' . $myRank . ' 名' : '未上榜' ?></b></span>
    <span class="muted">共 <?= count($allRows) ?> 位正常用户参与排名</span>
    <a class="btn small primary" href="<?= BASE_URL ?>trade/center.php">去交易提升排名</a>
  </div>
</div>
<?php endif; ?>

<div class="mkt-tabs" style="margin-bottom:16px">
  <?php foreach ($tabMeta as $k => $m): ?>
    <a class="mkt-tab <?= $tab === $k ? 'on' : '' ?>" href="<?= BASE_URL ?>trade/rank.php?tab=<?= $k ?>"><?= e($m[0]) ?></a>
  <?php endforeach; ?>
</div>

<div class="grid c3" style="margin-bottom:16px">
  <?php foreach (array_slice($rows, 0, 3) as $i => $r): ?>
  <div class="card">
    <div class="metric">第 <?= $i + 1 ?> 名 <?= $i === 0 ? '👑' : '' ?></div>
    <div class="v" style="font-size:20px;font-weight:800;margin:4px 0"><a href="<?= BASE_URL ?>user/view.php?id=<?= (int)$r['id'] ?>"><?= e($r['username']) ?></a> <?= $me && $r['id'] == $me['id'] ? '<span class="tag gold">我</span>' : '' ?></div>
    <div class="metric">总资产 <?= fmt_money($r['total']) ?></div>
    <div class="metric" style="margin-top:6px">累计盈亏 <span class="<?= $r['net'] >= 0 ? 'up' : 'down' ?>"><?= ($r['net'] >= 0 ? '+' : '') . fmt_money($r['net']) ?></span></div>
  </div>
  <?php endforeach; ?>
</div>

<div class="card card-flush">
  <h3 style="padding:16px 18px 0"><?= e($tabMeta[$tab][0]) ?> TOP50 <span class="muted"><?= e($tabMeta[$tab][1]) ?></span></h3>
  <div class="tbl-wrap"><table class="tbl" style="min-width:1020px">
    <thead><tr><th>名次</th><th>用户</th><th>身份</th><th class="num">可用资金</th><th class="num">持仓市值</th>
      <th class="num">浮动盈亏</th><th class="num">累计盈亏</th><th class="num">收益率</th><th class="num">总资产</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $i => $r): ?>
      <tr style="<?= $me && $r['id'] == $me['id'] ? 'background:#fff8e6' : '' ?>">
        <td><span class="rank-no <?= $i < 3 ? 'top' . ($i + 1) : '' ?>"><?= $i + 1 ?></span></td>
        <td><a href="<?= BASE_URL ?>user/view.php?id=<?= (int)$r['id'] ?>"><?= e($r['username']) ?></a><?= $me && $r['id'] == $me['id'] ? ' <span class="tag gold">我</span>' : '' ?></td>
        <td><?= role_label($r['role']) ?></td>
        <td class="num"><?= fmt_money($r['cash']) ?></td>
        <td class="num"><?= fmt_money($r['mv']) ?></td>
        <td class="num <?= $r['pnl'] >= 0 ? 'up' : 'down' ?>"><?= fmt_money($r['pnl']) ?></td>
        <td class="num <?= $r['net'] >= 0 ? 'up' : 'down' ?>"><?= ($r['net'] >= 0 ? '+' : '') . fmt_money($r['net']) ?></td>
        <td class="num <?= $r['ret'] >= 0 ? 'up' : 'down' ?>"><?= pct($r['ret']) ?></td>
        <td class="num"><b><?= fmt_money($r['total']) ?></b></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="9" class="empty">暂无参与排名的用户</td></tr><?php endif; ?>
    </tbody>
  </table></div>
  <p class="muted" style="margin:14px 18px">说明：市值按服务端缓存的最新成交价估算；非交易时段沿用最近收盘价；排行榜每轮访问实时重算，收益率以初始资金 <?= money($initial, 0) ?> 元为基准。</p>
</div>
<?php page_foot(); ?>
