<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
Auth::requireLogin();
$me = Auth::me();

$back = $_GET['back'] ?? '';
function back_url($back, $code)
{
    if ($back === 'list') return BASE_URL . 'stock/list.php';
    if ($back === 'detail' && $code) return BASE_URL . 'stock/detail.php?code=' . urlencode($code);
    return BASE_URL . 'user/watchlist.php';
}

if (is_post()) {
    verify_csrf();
    $act = input_post('action', '');
    $code = Market::code(input_post('code', ''));
    if ($act === 'add') {
        if (!$code) {
            flash('danger', '股票代码格式无效（如 600000 / sh600000）');
        } else {
            DB::q("INSERT IGNORE INTO " . PREFIX . "watchlist (user_id,code,created_at) VALUES (?,?,?)",
                [$me['id'], $code, time()]);
            if (!DB::row("SELECT code FROM " . PREFIX . "stocks WHERE code=?", [$code])) {
                $q = Market::quote($code);
                DB::q("INSERT IGNORE INTO " . PREFIX . "stocks (code,name,market,seed,updated_at) VALUES (?,?,?,0,?)",
                    [$code, $q['name'] ?? '', substr($code, 0, 2), time()]);
            }
            flash('success', '已加入自选股');
        }
    } elseif ($act === 'remove') {
        DB::q("DELETE FROM " . PREFIX . "watchlist WHERE user_id=? AND code=?", [$me['id'], $code]);
        flash('info', '已移出自选股');
    }
    redirect(back_url($back, $code));
}

$rows = DB::all(
    "SELECT w.code, s.name FROM " . PREFIX . "watchlist w
     LEFT JOIN " . PREFIX . "stocks s ON s.code = w.code
     WHERE w.user_id=? ORDER BY w.id DESC", [$me['id']]
);
$codes = array_column($rows, 'code');
$quotes = $codes ? Market::quotes($codes) : [];
$upN = 0; $downN = 0;
foreach ($quotes as $q) { if ($q['pct'] > 0) $upN++; elseif ($q['pct'] < 0) $downN++; }
page_head('我的自选股', 'watch');
?>
<div class="card" style="margin-bottom:16px">
  <h3>添加自选</h3>
  <form method="post" class="searchbar" style="margin-bottom:10px">
    <input type="hidden" name="csrf" value="<?= e(token()) ?>">
    <input type="hidden" name="action" value="add">
    <input name="code" placeholder="输入6位代码，如 600519" required autocomplete="off" inputmode="numeric">
    <button class="btn primary" type="submit">加入自选</button>
  </form>
  <p class="muted">共 <?= count($rows) ?> 只自选 · 上涨 <span class="up"><?= $upN ?></span> · 下跌 <span class="down"><?= $downN ?></span>。也可在<a href="<?= BASE_URL ?>stock/list.php">行情中心</a>点击「加自选」快速收藏。</p>
</div>
<div class="tbl-wrap"><table class="tbl" style="min-width:920px">
  <thead><tr><th>代码</th><th>名称</th><th class="num">最新价</th><th class="num">涨跌额</th><th class="num">涨跌幅</th>
    <th class="num">最高</th><th class="num">最低</th><th class="ops">操作</th></tr></thead>
  <tbody>
  <?php if (!$rows): ?>
    <tr><td colspan="8" class="empty">暂无自选股，添加后将在此展示实时行情</td></tr>
  <?php endif; ?>
  <?php foreach ($rows as $r): $q = $quotes[$r['code']] ?? null; ?>
    <tr>
      <td class="col-code"><?= e($r['code']) ?></td>
      <td><a href="<?= BASE_URL ?>stock/detail.php?code=<?= e($r['code']) ?>"><?= e($q['name'] ?? '') ?: e($r['name'] ?: Market::six($r['code'])) ?></a></td>
      <td class="num <?= $q && $q['pct'] > 0 ? 'up' : ($q && $q['pct'] < 0 ? 'down' : 'flat') ?>"><?= $q ? money($q['price']) : '--' ?></td>
      <td class="num <?= $q && $q['change'] > 0 ? 'up' : ($q && $q['change'] < 0 ? 'down' : 'flat') ?>"><?= $q ? money($q['change']) : '--' ?></td>
      <td class="num <?= $q && $q['pct'] > 0 ? 'up' : ($q && $q['pct'] < 0 ? 'down' : 'flat') ?>"><?= $q ? pct($q['pct']) : '--' ?></td>
      <td class="num"><?= $q ? money($q['high']) : '--' ?></td>
      <td class="num"><?= $q ? money($q['low']) : '--' ?></td>
      <td>
        <div class="ops">
          <a class="btn small dark" href="<?= BASE_URL ?>stock/detail.php?code=<?= e($r['code']) ?>">行情</a>
          <a class="btn small ghost" href="<?= BASE_URL ?>trade/center.php?code=<?= e($r['code']) ?>&side=buy">买入</a>
          <form method="post" data-confirm="确认移出该自选？">
            <input type="hidden" name="csrf" value="<?= e(token()) ?>">
            <input type="hidden" name="action" value="remove">
            <input type="hidden" name="code" value="<?= e($r['code']) ?>">
            <button class="btn small ghost" type="submit">移除</button>
          </form>
        </div>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php page_foot(); ?>
