<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
Auth::requireAdmin();

if (is_post()) {
    verify_csrf();
    $act = (string)input_post('act', '');
    if ($act === 'clear_cache') {
        $n = 0;
        foreach (glob(DATA_DIR . '/cache/*.cache') as $f) {
            if (@unlink($f)) $n++;
        }
        flash('success', '已清理行情缓存文件 ' . $n . ' 个（仅缓存，不影响任何用户与资金数据）');
    } elseif ($act === 'clear_logs') {
        $days = max(30, (int)input_post('days', 90));
        $n = (int)DB::val("DELETE FROM " . PREFIX . "logs WHERE created_at < ?", [time() - $days * 86400]);
        flash('success', '已清理 ' . $days . ' 天前的操作日志 ' . $n . ' 条');
    } elseif ($act === 'clear_msgs') {
        $days = max(30, (int)input_post('days', 180));
        $n = (int)DB::val("DELETE FROM " . PREFIX . "messages WHERE is_read = 1 AND created_at < ? AND type <> 'tutorial'", [time() - $days * 86400]);
        flash('success', '已清理 ' . $days . ' 天前已读消息 ' . $n . ' 条（保留教程与未读）');
    } elseif ($act === 'clear_orphan') {
        $n = (int)DB::val("DELETE c FROM " . PREFIX . "charts c LEFT JOIN " . PREFIX . "users u ON u.id = c.user_id WHERE u.id IS NULL");
        $n2 = (int)DB::val("DELETE w FROM " . PREFIX . "watchlist w LEFT JOIN " . PREFIX . "users u ON u.id = w.user_id WHERE u.id IS NULL");
        flash('success', '已清理孤儿图表 ' . $n . ' 条、孤儿自选 ' . $n2 . ' 条');
    }
    redirect(BASE_URL . 'admin/database.php');
}

$dbName = defined('DB_NAME') ? DB_NAME : '';
$ver = '';
$tables = [];
try {
    $ver = (string)DB::val("SELECT VERSION()");
    $raw = DB::all("SELECT TABLE_NAME AS t, TABLE_ROWS AS r, DATA_LENGTH AS d, INDEX_LENGTH AS i
        FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME");
    foreach ($raw as $r) {
        $tables[] = [
            'name' => $r['t'],
            'rows' => (int)$r['r'],
            'size' => ((int)$r['d'] + (int)$r['i']),
        ];
    }
} catch (Throwable $ex) {
}
$cacheFiles = glob(DATA_DIR . '/cache/*.cache');
$cacheSize = 0;
foreach ($cacheFiles as $f) $cacheSize += (int)@filesize($f);
$logCount = (int)DB::val("SELECT COUNT(*) FROM " . PREFIX . "logs");
$msgCount = (int)DB::val("SELECT COUNT(*) FROM " . PREFIX . "messages");

admin_head('数据库维护');
?>
<div class="stat-row">
  <div class="card"><div class="metric">当前数据库</div><div class="v" style="font-size:20px"><?= e($dbName) ?></div><div class="muted"><?= e($ver) ?> · 前缀 <?= e(PREFIX) ?></div></div>
  <div class="card"><div class="metric">数据表</div><div class="v"><?= count($tables) ?></div><div class="muted">InnoDB / utf8mb4</div></div>
  <div class="card"><div class="metric">行情缓存</div><div class="v"><?= count($cacheFiles) ?></div><div class="muted"><?= number_format($cacheSize / 1024, 1) ?> KB（可安全清理）</div></div>
  <div class="card"><div class="metric">日志 / 消息</div><div class="v"><?= $logCount ?> / <?= $msgCount ?></div><div class="muted">按时间清理，不删用户数据</div></div>
</div>

<div class="grid c2" style="margin-top:16px">
  <div class="card">
    <h3>安全清理（只删无用数据）</h3>
    <div class="clean-list">
      <div class="clean-row">
        <div><b>行情缓存文件</b><p class="muted">data/cache/*.cache，过期后会自动重建；删除不影响账号、持仓与订单。</p></div>
        <form method="post"><input type="hidden" name="csrf" value="<?= e(token()) ?>"><input type="hidden" name="act" value="clear_cache"><button class="btn primary sm" type="submit">清理缓存</button></form>
      </div>
      <div class="clean-row">
        <div><b>过期操作日志</b><p class="muted">仅删除指定天数之前登录/操作记录。</p></div>
        <form method="post" class="inline-form"><input type="hidden" name="csrf" value="<?= e(token()) ?>"><input type="hidden" name="act" value="clear_logs"><input name="days" type="number" min="30" value="90" style="width:80px"><button class="btn ghost sm" type="submit">清理</button></form>
      </div>
      <div class="clean-row">
        <div><b>已读站内信</b><p class="muted">只删除已读且超过指定天数的消息，教程与未读消息保留。</p></div>
        <form method="post" class="inline-form"><input type="hidden" name="csrf" value="<?= e(token()) ?>"><input type="hidden" name="act" value="clear_msgs"><input name="days" type="number" min="30" value="180" style="width:80px"><button class="btn ghost sm" type="submit">清理</button></form>
      </div>
      <div class="clean-row">
        <div><b>孤儿数据</b><p class="muted">用户已不存在的图表与自选记录。</p></div>
        <form method="post"><input type="hidden" name="csrf" value="<?= e(token()) ?>"><input type="hidden" name="act" value="clear_orphan"><button class="btn ghost sm" type="submit">清理</button></form>
      </div>
    </div>
    <div class="flash flash-warning" style="margin-top:14px">本页不会删除用户、资金、持仓、订单、公告等核心数据；这些操作均可在日志中追溯。</div>
  </div>

  <div class="card">
    <h3>数据表概览</h3>
    <div class="tbl-wrap">
      <table class="tbl">
        <thead><tr><th>表名</th><th class="num">行数（估算）</th><th class="num">占用</th></tr></thead>
        <tbody>
        <?php foreach ($tables as $t): ?>
          <tr><td class="mono"><?= e($t['name']) ?></td><td class="num"><?= number_format($t['rows']) ?></td><td class="num"><?= number_format($t['size'] / 1024, 1) ?> KB</td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php admin_foot(); ?>
