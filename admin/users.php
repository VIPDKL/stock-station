<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
Auth::requireAdmin();
$me = Auth::me();

if (is_post()) {
    verify_csrf();
    $act = input_post('action', '');
    $id  = (int)input_post('id', 0);
    if ($id === (int)$me['id'] && in_array($act, ['ban', 'unban'], true)) {
        flash('danger', '不能操作当前登录账号状态');
        redirect('users.php');
    }
    if ($act === 'ban') {
        DB::q("UPDATE " . PREFIX . "users SET status=0 WHERE id=?", [$id]);
        Auth::log('admin_ban', '禁用用户 #' . $id);
        flash('success', '账号已禁用');
    } elseif ($act === 'unban') {
        DB::q("UPDATE " . PREFIX . "users SET status=1 WHERE id=?", [$id]);
        Auth::log('admin_unban', '启用用户 #' . $id);
        flash('success', '账号已启用');
    }
    redirect('users.php');
}

$s = trim((string)($_GET['s'] ?? ''));
if ($s !== '') {
    $list = DB::all("SELECT * FROM " . PREFIX . "users WHERE username LIKE ? OR id=? ORDER BY id DESC LIMIT 300",
        ['%' . $s . '%', is_numeric($s) ? (int)$s : 0]);
} else {
    $list = DB::all("SELECT * FROM " . PREFIX . "users ORDER BY id DESC LIMIT 300");
}

// 汇总：持仓数 / 成交笔数 / 持仓市值（一次批量算，避免逐行查库）
$holdCount = [];
foreach (DB::all("SELECT user_id, COUNT(*) c FROM " . PREFIX . "holdings WHERE shares>0 GROUP BY user_id") as $r) {
    $holdCount[(int)$r['user_id']] = (int)$r['c'];
}
$orderCount = [];
foreach (DB::all("SELECT user_id, COUNT(*) c FROM " . PREFIX . "orders GROUP BY user_id") as $r) {
    $orderCount[(int)$r['user_id']] = (int)$r['c'];
}
$allHold = DB::all("SELECT user_id, code, shares, avg_cost FROM " . PREFIX . "holdings WHERE shares>0");
$codes = array_values(array_unique(array_column($allHold, 'code')));
$quotes = $codes ? Market::quotes($codes) : [];
$mvByUser = [];
foreach ($allHold as $h) {
    $p = $quotes[$h['code']]['price'] ?? (float)$h['avg_cost'];
    $mvByUser[(int)$h['user_id']] = ($mvByUser[(int)$h['user_id']] ?? 0) + (int)$h['shares'] * $p;
}
$sumCash = 0; $sumMv = 0;
foreach ($list as $u) {
    $sumCash += (float)$u['cash'];
    $sumMv += (isset($mvByUser[(int)$u['id']]) ? $mvByUser[(int)$u['id']] : 0);
}
admin_head('用户管理', '10');
?>
<div class="stat-row" style="margin-bottom:14px">
  <div class="card"><div class="metric">当前列表用户</div><div class="v"><?= count($list) ?></div></div>
  <div class="card"><div class="metric">列表资金合计</div><div class="v" style="font-size:20px">¥<?= money($sumCash) ?></div></div>
  <div class="card"><div class="metric">列表持仓市值合计</div><div class="v" style="font-size:20px">¥<?= money($sumMv) ?></div></div>
  <div class="card"><div class="metric">列表总资产合计</div><div class="v" style="font-size:20px">¥<?= money($sumCash + $sumMv) ?></div></div>
</div>

<div class="toolbar">
  <form class="searchbar" method="get" style="margin:0;flex:1 1 auto">
    <input name="s" value="<?= e($s) ?>" placeholder="按用户名或用户ID搜索（支持模糊）" style="flex:1 1 240px">
    <button class="btn primary" type="submit">搜索</button>
    <?php if ($s !== ''): ?><a class="btn ghost" href="users.php">清空条件</a><?php endif; ?>
  </form>
  <span class="count">共 <?= count($list) ?> 条（最多显示300条）</span>
</div>
<div class="tbl-wrap"><table class="tbl" style="min-width:1180px">
  <thead><tr>
    <th>ID</th><th>用户名</th><th>邮箱</th><th>身份</th><th>等级</th><th>称号</th><th>状态</th>
    <th class="num">资金余额</th><th class="num">持仓市值</th><th class="num">总资产</th>
    <th class="num">持仓</th><th class="num">成交</th><th>最近登录</th><th>注册时间</th><th class="ops">操作</th>
  </tr></thead>
  <tbody>
  <?php foreach ($list as $u):
      $mv = isset($mvByUser[(int)$u['id']]) ? $mvByUser[(int)$u['id']] : 0;
      $total = (float)$u['cash'] + $mv; ?>
    <tr>
      <td><?= (int)$u['id'] ?></td>
      <td><?= e($u['username']) ?><?= (int)$u['id'] === (int)$me['id'] ? ' <span class="tag gold">我</span>' : '' ?>
        <?php if (!empty($u['nickname']) && $u['nickname'] !== $u['username']): ?>
          <div class="muted"><?= e($u['nickname']) ?></div>
        <?php endif; ?></td>
      <td><?= e($u['email'] ?: '—') ?></td>
      <td><?= role_label($u['role']) ?></td>
      <td><?= (int)$u['role'] >= 1 ? '<span class="muted">—</span>' : '<span class="lv-tag">L' . (int)$u['level'] . '</span>' ?></td>
      <td class="muted"><?= e($u['title'] ?: '—') ?></td>
      <td><?php
        $st = (int)$u['status'];
        if ($st === 1) echo '<span class="tag ok">正常</span>';
        elseif ($st === 2) echo '<span class="tag warn">冻结</span>';
        elseif ($st === 3) echo '<span class="tag bad">封禁' . ((int)$u['ban_permanent'] === 1 ? '·永久' : '') . '</span>';
        else echo '<span class="tag bad">禁用</span>';
      ?></td>
      <td class="num"><?= money($u['cash']) ?></td>
      <td class="num"><?= money($mv) ?></td>
      <td class="num"><b><?= money($total) ?></b></td>
      <td class="num"><?= (int)($holdCount[(int)$u['id']] ?? 0) ?> 只</td>
      <td class="num"><?= (int)($orderCount[(int)$u['id']] ?? 0) ?> 笔</td>
      <td class="muted"><?= ts_to_date($u['last_login_at']) ?><?php if (!empty($u['last_ip'])): ?><div class="muted"><?= e($u['last_ip']) ?></div><?php endif; ?></td>
      <td class="muted"><?= ts_to_date($u['created_at']) ?></td>
      <td>
        <div class="ops">
          <a class="btn small dark" href="user_edit.php?id=<?= (int)$u['id'] ?>">编辑</a>
          <?php if ((int)$u['id'] !== (int)$me['id']): ?>
          <form method="post" data-confirm="确认切换账号状态？">
            <input type="hidden" name="csrf" value="<?= e(token()) ?>">
            <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <input type="hidden" name="action" value="<?= (int)$u['status'] === 1 ? 'ban' : 'unban' ?>">
            <button class="btn small <?= (int)$u['status'] === 1 ? 'ghost' : 'primary' ?>" type="submit"><?= (int)$u['status'] === 1 ? '禁用' : '启用' ?></button>
          </form>
          <?php endif; ?>
        </div>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$list): ?><tr><td colspan="13" class="empty">暂无匹配用户</td></tr><?php endif; ?>
  </tbody>
</table></div>
<?php admin_foot(); ?>
