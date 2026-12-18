<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
Auth::requireLogin();
$me = Auth::me();

$code = Market::code($_GET['code'] ?? '') ?: '';
$side = (string)($_GET['side'] ?? '');
$asset = Trade::asset($me['id']);

$hrows = DB::all("SELECT h.*, s.name FROM " . PREFIX . "holdings h
    LEFT JOIN " . PREFIX . "stocks s ON s.code=h.code
    WHERE h.user_id=? AND h.shares>0 ORDER BY h.code", [$me['id']]);
$codes = array_column($hrows, 'code');
$quotes = $codes ? Market::quotes($codes) : [];
$recent = DB::all("SELECT * FROM " . PREFIX . "orders WHERE user_id=? ORDER BY id DESC LIMIT 8", [$me['id']]);
$seeds = Market::seedStocks();
$floatPnl = $asset['mv'] - $asset['cost'];
$curQuote = ($code && isset($quotes[$code])) ? $quotes[$code] : ($code ? Market::quote($code) : null);
$myShares = 0;
$myCodeShares = 0;
foreach ($hrows as $h) {
    $myShares += (int)$h['shares'];
    if ($h['code'] === $code) $myCodeShares = (int)$h['shares'];
}
$buyMax = ($curQuote && $curQuote['price'] > 0) ? (int)(floor($asset['cash'] / ($curQuote['price'] * 1.0003) / 100) * 100) : 0;

page_head('交易中心', 'trade');
?>
<div class="stat-row">
  <div class="card"><div class="metric">可用资金</div><div class="v"><?= fmt_money($asset['cash']) ?></div><div class="muted">可随时买入</div></div>
  <div class="card"><div class="metric">持仓市值</div><div class="v"><?= fmt_money($asset['mv']) ?></div><div class="muted">共 <?= count($hrows) ?> 只 · <?= $myShares ?> 股</div></div>
  <div class="card"><div class="metric">浮动盈亏</div><div class="v <?= $floatPnl >= 0 ? 'up' : 'down' ?>"><?= fmt_money($floatPnl) ?></div><div class="muted">持仓成本 <?= fmt_money($asset['cost']) ?></div></div>
  <div class="card"><div class="metric">总资产（现金+市值）</div><div class="v"><?= fmt_money($asset['total']) ?></div>
    <div class="metric" style="gap:8px;margin-top:6px">
      <a class="btn small ghost" href="<?= BASE_URL ?>trade/rank.php">排行榜</a>
      <a class="btn small ghost" href="<?= BASE_URL ?>trade/history.php">流水</a>
    </div>
  </div>
</div>

<?php if ($curQuote): ?>
<div class="card" style="margin-bottom:14px;padding:12px 16px">
  <div class="metric" style="display:flex;gap:16px;flex-wrap:wrap;align-items:center;font-size:13px">
    <b style="font-size:15px;color:var(--txt)"><?= e($curQuote['name']) ?> <span class="muted"><?= e($code) ?></span></b>
    <span class="<?= $curQuote['pct'] > 0 ? 'up' : ($curQuote['pct'] < 0 ? 'down' : 'flat') ?>" style="font-size:20px;font-weight:800"><?= money($curQuote['price']) ?></span>
    <span class="<?= $curQuote['pct'] > 0 ? 'up' : ($curQuote['pct'] < 0 ? 'down' : 'flat') ?>"><?= pct($curQuote['pct']) ?></span>
    <span class="muted">最高 <?= money($curQuote['high']) ?> · 最低 <?= money($curQuote['low']) ?> · 昨收 <?= money($curQuote['prev']) ?></span>
    <a class="btn small dark" href="<?= BASE_URL ?>stock/detail.php?code=<?= e($code) ?>">查看K线</a>
  </div>
</div>
<?php endif; ?>

<div class="grid c2" style="margin-bottom:14px">
  <div class="card">
    <h3 style="border-color:var(--up)">模拟买入</h3>
    <form method="post" action="<?= BASE_URL ?>trade/buy.php" data-confirm="确认按当前市价买入？">
      <input type="hidden" name="csrf" value="<?= e(token()) ?>">
      <label>股票代码
        <input name="code" list="stock-list" value="<?= e($code) ?>" required placeholder="如 600519" autocomplete="off" inputmode="numeric">
      </label>
      <label>买入数量（100股整数倍）
        <input name="shares" id="buy-shares" type="number" min="100" step="100" max="2000000000" value="100" required inputmode="numeric" title="100股整数倍，单笔上限20亿股">
      </label>
      <div class="qty-quick" data-target="buy-shares" data-max="<?= $buyMax ?>">
        <button type="button" class="btn small ghost" data-qty="100">100股</button>
        <button type="button" class="btn small ghost" data-qty="500">500股</button>
        <button type="button" class="btn small ghost" data-qty="1000">1000股</button>
        <button type="button" class="btn small ghost" data-qty="max">最大可买</button>
      </div>
      <p class="muted" style="margin:10px 0 14px">佣金费率 <?= pct((float)Setting::get('commission_rate', '0.0003') * 100) ?>（最低 <?= money(Setting::get('min_fee', 5), 0) ?> 元/笔）；现价为服务端代理的实时行情成交价。<?= $buyMax > 0 ? '当前资金最多可买 ' . $buyMax . ' 股。' : '' ?></p>
      <button class="btn primary block" type="submit">确认买入</button>
    </form>
  </div>
  <div class="card">
    <h3 style="border-color:var(--down)">模拟卖出</h3>
    <form method="post" action="<?= BASE_URL ?>trade/sell.php" data-confirm="确认按当前市价卖出？">
      <input type="hidden" name="csrf" value="<?= e(token()) ?>">
      <label>选择持仓
        <select name="code" id="sell-code" required>
          <option value="">-- 请选择 --</option>
          <?php foreach ($hrows as $h): ?>
            <option value="<?= e($h['code']) ?>" data-shares="<?= (int)$h['shares'] ?>" <?= $code === $h['code'] ? 'selected' : '' ?>>
              <?= e($h['name'] ?: $h['code']) ?>（<?= e($h['code']) ?>）持仓 <?= (int)$h['shares'] ?>股
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>卖出数量（100股整数倍）
        <input name="shares" id="sell-shares" type="number" min="100" step="100" value="100" required inputmode="numeric">
      </label>
      <div class="qty-quick" data-target="sell-shares" data-source="sell-code">
        <button type="button" class="btn small ghost" data-qty="100">100股</button>
        <button type="button" class="btn small ghost" data-qty="500">500股</button>
        <button type="button" class="btn small ghost" data-qty="max">全部可卖</button>
      </div>
      <p class="muted" style="margin:10px 0 14px">卖出收取印花税 <?= pct((float)Setting::get('stamp_rate', '0.001') * 100) ?> + 佣金；无持仓时无法卖出。<b>成本价与浮动盈亏见下表。</b></p>
      <button class="btn danger block" type="submit">确认卖出</button>
    </form>
  </div>
</div>

<datalist id="stock-list">
  <?php foreach ($seeds as $s): ?><option value="<?= e($s['code']) ?>"><?= e($s['name']) ?></option><?php endforeach; ?>
</datalist>

<div class="card card-flush" style="margin-bottom:16px">
  <h3 style="padding:16px 18px 0">我的持仓 <span class="muted">实时市值</span></h3>
  <div class="tbl-wrap"><table class="tbl" style="min-width:1000px">
    <thead><tr><th>代码</th><th>名称</th><th class="num">持仓(股)</th><th class="num">成本价</th><th class="num">现价</th>
      <th class="num">市值</th><th class="num">浮动盈亏</th><th class="num">盈亏率</th><th class="ops">操作</th></tr></thead>
    <tbody>
    <?php if (!$hrows): ?><tr><td colspan="9" class="empty">暂无持仓，可在上方表单买入第一只股票</td></tr><?php endif; ?>
    <?php foreach ($hrows as $h): $q = $quotes[$h['code']] ?? null; $p = ($q['price'] ?? 0) ?: (float)$h['avg_cost'];
          $mv = $h['shares'] * $p; $pnl = $mv - $h['shares'] * (float)$h['avg_cost'];
          $rate = (float)$h['avg_cost'] > 0 ? ($p - (float)$h['avg_cost']) / (float)$h['avg_cost'] * 100 : 0; ?>
      <tr>
        <td class="col-code"><?= e($h['code']) ?></td>
        <td><?= e($h['name'] ?: ($q['name'] ?? $h['code'])) ?></td>
        <td class="num"><?= (int)$h['shares'] ?></td>
        <td class="num"><?= money($h['avg_cost']) ?></td>
        <td class="num"><?= money($p) ?></td>
        <td class="num"><?= money($mv) ?></td>
        <td class="num <?= $pnl >= 0 ? 'up' : 'down' ?>"><?= money($pnl) ?></td>
        <td class="num <?= $rate >= 0 ? 'up' : 'down' ?>"><?= pct($rate) ?></td>
        <td>
          <div class="ops">
            <a class="btn small dark" href="center.php?code=<?= e($h['code']) ?>&side=sell">卖出</a>
            <a class="btn small ghost" href="<?= BASE_URL ?>stock/detail.php?code=<?= e($h['code']) ?>">行情</a>
          </div>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>

<div class="card card-flush">
  <h3 style="padding:16px 18px 0">最近成交 <span class="muted">最近 8 笔</span></h3>
  <div class="tbl-wrap"><table class="tbl" style="min-width:960px">
    <thead><tr><th>方向</th><th>代码</th><th class="num">成交价</th><th class="num">数量</th><th class="num">手续费</th>
      <th class="num">发生金额</th><th class="num">成交后资金</th><th>时间</th></tr></thead>
    <tbody>
    <?php if (!$recent): ?><tr><td colspan="8" class="empty">暂无成交记录</td></tr><?php endif; ?>
    <?php foreach ($recent as $o): ?>
      <tr>
        <td><?= $o['side'] === 'buy' ? '<span class="tag bad">买入</span>' : '<span class="tag ok">卖出</span>' ?></td>
        <td class="col-code"><?= e($o['code']) ?></td>
        <td class="num"><?= money($o['price']) ?></td>
        <td class="num"><?= (int)$o['shares'] ?></td>
        <td class="num"><?= money($o['fee']) ?></td>
        <td class="num"><?= money($o['side'] === 'buy' ? '-' . ((float)$o['amount'] + (float)$o['fee']) : '+' . ((float)$o['amount'] - (float)$o['fee'])) ?></td>
        <td class="num"><?= money($o['balance_after']) ?></td>
        <td class="muted"><?= ts_to_date($o['created_at']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <div style="padding:14px 18px">
    <a class="btn small ghost" href="<?= BASE_URL ?>trade/history.php">查看完整成交与资金流水</a>
  </div>
</div>
<?php page_foot(); ?>
