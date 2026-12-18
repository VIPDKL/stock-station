<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
Auth::requireAdmin();

$usersTotal  = (int)DB::row("SELECT COUNT(*) c FROM " . PREFIX . "users")['c'];
$usersActive = (int)DB::row("SELECT COUNT(*) c FROM " . PREFIX . "users WHERE status=1")['c'];
$usersBanned = $usersTotal - $usersActive;
$usersToday  = (int)DB::row("SELECT COUNT(*) c FROM " . PREFIX . "users WHERE created_at>=?", [strtotime('today')])['c'];
$orderTotal  = (int)DB::row("SELECT COUNT(*) c FROM " . PREFIX . "orders")['c'];
$orderToday  = (int)DB::row("SELECT COUNT(*) c FROM " . PREFIX . "orders WHERE created_at>=?", [strtotime('today')])['c'];
$holders     = (int)DB::row("SELECT COUNT(DISTINCT user_id) c FROM " . PREFIX . "holdings WHERE shares>0")['c'];
$annTotal    = (int)DB::row("SELECT COUNT(*) c FROM " . PREFIX . "announcements")['c'];
$sumCash     = (float)(DB::row("SELECT SUM(cash) s FROM " . PREFIX . "users")['s'] ?? 0);

$holds = DB::all("SELECT code, shares, avg_cost FROM " . PREFIX . "holdings WHERE shares>0");
$codes = array_values(array_unique(array_column($holds, 'code')));
$quotes = $codes ? Market::quotes($codes) : [];
$sumMv = 0.0;
foreach ($holds as $h) {
    $p = isset($quotes[$h['code']]['price']) ? (float)$quotes[$h['code']]['price'] : (float)$h['avg_cost'];
    $sumMv += (int)$h['shares'] * $p;
}

$latestUsers = DB::all("SELECT id,username,role,status,cash,created_at FROM " . PREFIX . "users ORDER BY id DESC LIMIT 8");
$latestOrders = DB::all("SELECT o.*, u.username FROM " . PREFIX . "orders o
    LEFT JOIN " . PREFIX . "users u ON u.id=o.user_id ORDER BY o.id DESC LIMIT 10");
$dbVer = DB::pdo()->getAttribute(PDO::ATTR_SERVER_VERSION);
$cacheWritable = is_writable(DATA_DIR . '/cache');
$cacheFiles = glob(DATA_DIR . '/cache/*.cache');
$cacheCount = $cacheFiles ? count($cacheFiles) : 0;
$latestCache = 0;
foreach (($cacheFiles ?: []) as $cf) { $latestCache = max($latestCache, (int)@filemtime($cf)); }
admin_head('仪表盘', 'dash');
?>
<div class="stat-row">
  <div class="card"><div class="metric">注册用户</div><div class="v"><?= $usersTotal ?></div><div class="muted">正常 <?= $usersActive ?> · 禁用 <?= $usersBanned ?> · 今日 +<?= $usersToday ?></div></div>
  <div class="card"><div class="metric">成交笔数</div><div class="v"><?= $orderTotal ?></div><div class="muted">今日 <?= $orderToday ?> 笔 · 持仓用户 <?= $holders ?></div></div>
  <div class="card"><div class="metric">全站资金池</div><div class="v" style="font-size:20px">¥<?= money($sumCash) ?></div><div class="muted">持仓市值 ¥<?= money($sumMv) ?></div></div>
  <div class="card"><div class="metric">全站总资产</div><div class="v" style="font-size:20px">¥<?= money($sumCash + $sumMv) ?></div><div class="muted">公告 <?= $annTotal ?> 条</div></div>
</div>

<div class="grid c4" style="margin-bottom:16px">
  <div class="card"><div class="metric">PHP 版本</div><div class="v" style="font-size:17px"><?= PHP_VERSION ?></div></div>
  <div class="card"><div class="metric">数据库</div><div class="v" style="font-size:17px">MariaDB/MySQL <?= e($dbVer) ?></div></div>
  <div class="card"><div class="metric">行情缓存</div><div class="v" style="font-size:17px"><?= $cacheWritable ? '可写' : '不可写' ?> · <?= $cacheCount ?> 个文件</div><div class="muted">最近刷新 <?= $latestCache ? date('H:i:s', $latestCache) : '—' ?></div></div>
  <div class="card"><div class="metric">站点地址</div><div class="v" style="font-size:13px;word-break:break-all;line-height:1.45"><?= e(site_abs_url()) ?></div><div class="muted">相对根 <?= e(BASE_URL === '' ? '/' : BASE_URL) ?> · 支持二级域名 / 子目录部署</div></div>
</div>

<div class="toolbar">
  <a class="btn primary" href="users.php">用户管理</a>
  <a class="btn ghost" href="announcements.php">公告管理</a>
  <a class="btn ghost" href="settings.php">站点设置</a>
  <a class="btn ghost" href="logs.php">操作日志</a>
  <a class="btn ghost" href="<?= BASE_URL ?>index.php" target="_blank" rel="noopener">打开前台 ↗</a>
  <span class="spacer"></span>
  <span class="count">后台菜单可在「菜单管理」中按角色控制可见性</span>
</div>

<div class="grid c2">
  <div class="card card-flush">
    <h3>最新注册用户 <span class="muted">最近 8 位</span></h3>
    <div class="tbl-wrap"><table class="tbl" style="min-width:560px">
      <thead><tr><th>ID</th><th>用户名</th><th>身份</th><th>状态</th><th class="num">资金余额</th><th>注册时间</th></tr></thead>
      <tbody>
      <?php foreach ($latestUsers as $u): ?>
        <tr>
          <td><?= (int)$u['id'] ?></td>
          <td><a href="user_edit.php?id=<?= (int)$u['id'] ?>"><?= e($u['username']) ?></a></td>
          <td><?= role_label($u['role']) ?></td>
          <td><?= (int)$u['status'] === 1 ? '<span class="tag ok">正常</span>' : '<span class="tag bad">禁用</span>' ?></td>
          <td class="num"><?= money($u['cash']) ?></td>
          <td class="muted"><?= ts_to_date($u['created_at']) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$latestUsers): ?><tr><td colspan="6" class="empty">暂无用户</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>
  <div class="card card-flush">
    <h3>最近成交记录 <span class="muted">最近 10 笔</span></h3>
    <div class="tbl-wrap"><table class="tbl" style="min-width:600px">
      <thead><tr><th>用户</th><th>方向</th><th>代码</th><th class="num">数量</th><th class="num">成交价</th><th>时间</th></tr></thead>
      <tbody>
      <?php foreach ($latestOrders as $o): ?>
        <tr>
          <td><?= e($o['username'] ?? $o['user_id']) ?></td>
          <td><?= $o['side'] === 'buy' ? '<span class="up">买入</span>' : '<span class="down">卖出</span>' ?></td>
          <td class="col-code"><?= e($o['code']) ?></td>
          <td class="num"><?= (int)$o['shares'] ?></td>
          <td class="num"><?= money($o['price']) ?></td>
          <td class="muted"><?= ts_to_date($o['created_at']) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$latestOrders): ?><tr><td colspan="6" class="empty">暂无成交记录</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>
</div>
<?php admin_foot(); ?>
