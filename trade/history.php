<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
Auth::requireLogin();
$me = Auth::me();
$side = (string)($_GET['side'] ?? '');
$sqlO = "SELECT * FROM " . PREFIX . "orders WHERE user_id=?";
$argsO = [$me['id']];
if ($side === 'buy' || $side === 'sell') { $sqlO .= " AND side=?"; $argsO[] = $side; }
$orders = DB::all($sqlO . " ORDER BY id DESC LIMIT 200", $argsO);
$flows  = DB::all("SELECT * FROM " . PREFIX . "cashflows WHERE user_id=? ORDER BY id DESC LIMIT 200", [$me['id']]);
$sumBuy = 0.0; $sumSell = 0.0; $sumFee = 0.0;
foreach ($orders as $o) {
    if ($o['side'] === 'buy') $sumBuy += (float)$o['amount'] + (float)$o['fee'];
    else $sumSell += (float)$o['amount'] - (float)$o['fee'];
    $sumFee += (float)$o['fee'];
}
page_head('成交与资金流水', 'trade');
?>
<div class="stat-row" style="margin-bottom:16px">
  <div class="card"><div class="metric">成交笔数</div><div class="v"><?= count($orders) ?></div><div class="muted">最多显示200笔</div></div>
  <div class="card"><div class="metric">买入发生额</div><div class="v down" style="font-size:20px">¥<?= money($sumBuy) ?></div><div class="muted">含手续费</div></div>
  <div class="card"><div class="metric">卖出发生额</div><div class="v up" style="font-size:20px">¥<?= money($sumSell) ?></div><div class="muted">已扣税费</div></div>
  <div class="card"><div class="metric">累计手续费/税</div><div class="v" style="font-size:20px">¥<?= money($sumFee) ?></div><div class="muted">佣金+印花税</div></div>
</div>

<div class="toolbar">
  <a class="btn <?= $side === '' ? 'primary' : 'ghost' ?>" href="history.php">全部成交</a>
  <a class="btn <?= $side === 'buy' ? 'primary' : 'ghost' ?>" href="history.php?side=buy">仅买入</a>
  <a class="btn <?= $side === 'sell' ? 'primary' : 'ghost' ?>" href="history.php?side=sell">仅卖出</a>
  <span class="spacer"></span>
  <a class="btn ghost" href="<?= BASE_URL ?>trade/center.php">返回交易中心</a>
</div>

<div class="card card-flush" style="margin-bottom:16px">
  <h3 style="padding:16px 18px 0">成交记录 <span class="muted">最近200笔</span></h3>
  <div class="tbl-wrap"><table class="tbl" style="min-width:1020px">
    <thead><tr><th>时间</th><th>方向</th><th>代码</th><th class="num">成交价</th><th class="num">数量</th>
      <th class="num">手续费/税</th><th class="num">成交金额</th><th class="num">成交后资金</th></tr></thead>
    <tbody>
    <?php foreach ($orders as $o): ?>
      <tr>
        <td class="muted"><?= ts_to_date($o['created_at']) ?></td>
        <td><?= $o['side'] === 'buy' ? '<span class="tag bad">买入</span>' : '<span class="tag ok">卖出</span>' ?></td>
        <td class="col-code"><?= e($o['code']) ?></td>
        <td class="num"><?= money($o['price']) ?></td>
        <td class="num"><?= (int)$o['shares'] ?></td>
        <td class="num"><?= money($o['fee']) ?></td>
        <td class="num"><?= money($o['amount']) ?></td>
        <td class="num"><?= money($o['balance_after']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$orders): ?><tr><td colspan="8" class="empty">暂无成交记录<?= $side ? '（当前筛选条件下）' : '' ?></td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>

<div class="card card-flush">
  <h3 style="padding:16px 18px 0">资金流水 <span class="muted">最近200条</span></h3>
  <div class="tbl-wrap"><table class="tbl" style="min-width:820px">
    <thead><tr><th>时间</th><th>类型</th><th class="num">变动金额</th><th class="num">余额</th><th>备注</th></tr></thead>
    <tbody>
    <?php foreach ($flows as $f): ?>
      <tr>
        <td class="muted"><?= ts_to_date($f['created_at']) ?></td>
        <td><span class="tag gray"><?= e($f['type']) ?></span></td>
        <td class="num <?= (float)$f['amount'] >= 0 ? 'up' : 'down' ?>"><?= money($f['amount']) ?></td>
        <td class="num"><?= money($f['balance_after']) ?></td>
        <td style="white-space:normal;min-width:240px"><?= e($f['remark']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$flows): ?><tr><td colspan="5" class="empty">暂无资金流水</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div>
<?php page_foot(); ?>
