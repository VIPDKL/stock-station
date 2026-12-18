<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
Auth::requireAdmin();

$q      = trim((string)($_GET['q'] ?? ''));
$event  = trim((string)($_GET['event'] ?? ''));
$browser= trim((string)($_GET['browser'] ?? ''));
$from   = trim((string)($_GET['from'] ?? ''));
$to     = trim((string)($_GET['to'] ?? ''));
$where = ['1=1'];
$args = [];
if ($q !== '') {
    $where[] = '(username LIKE ? OR detail LIKE ? OR ip LIKE ? OR token_hash LIKE ?)';
    $args[] = '%' . $q . '%'; $args[] = '%' . $q . '%'; $args[] = '%' . $q . '%'; $args[] = '%' . $q . '%';
}
if ($event !== '') { $where[] = 'event = ?'; $args[] = $event; }
if ($browser !== '') { $where[] = 'browser = ?'; $args[] = $browser; }
if ($from !== '') { $where[] = 'created_at >= ?'; $args[] = strtotime($from . ' 00:00:00') ?: 0; }
if ($to !== '')   { $where[] = 'created_at <= ?'; $args[] = strtotime($to . ' 23:59:59') ?: 0; }

$list = DB::all("SELECT * FROM " . PREFIX . "system_logs WHERE " . implode(' AND ', $where)
    . " ORDER BY id DESC LIMIT 300", $args);
$events = DB::all("SELECT event, COUNT(*) c FROM " . PREFIX . "system_logs GROUP BY event ORDER BY c DESC");
$browsers = DB::all("SELECT DISTINCT browser FROM " . PREFIX . "system_logs WHERE browser<>'' ORDER BY browser");
admin_head('系统日志（安全审计）', '52');
?>
<div class="toolbar">
  <form class="searchbar" method="get" style="margin:0;flex:1 1 auto;flex-wrap:wrap;gap:8px">
    <input name="q" value="<?= e($q) ?>" placeholder="搜索用户名 / 详情 / IP / 令牌哈希" style="flex:1 1 200px">
    <select name="event">
      <option value="">全部事件</option>
      <?php foreach ($events as $e): ?>
        <option value="<?= e($e['event']) ?>" <?= $event === $e['event'] ? 'selected' : '' ?>><?= e($e['event']) ?>（<?= (int)$e['c'] ?>）</option>
      <?php endforeach; ?>
    </select>
    <select name="browser">
      <option value="">全部浏览器</option>
      <?php foreach ($browsers as $b): ?>
        <option value="<?= e($b['browser']) ?>" <?= $browser === $b['browser'] ? 'selected' : '' ?>><?= e($b['browser']) ?></option>
      <?php endforeach; ?>
    </select>
    <input name="from" type="date" value="<?= e($from) ?>" title="起始日期">
    <input name="to" type="date" value="<?= e($to) ?>" title="结束日期">
    <button class="btn primary" type="submit">筛选</button>
    <a class="btn ghost" href="system_logs.php">重置</a>
  </form>
  <span class="count"><?= count($list) ?> 条（最多300条）</span>
</div>
<p class="muted" style="margin:8px 2px">系统日志记录注册、登录成功/失败、封禁拦截、股票申请等安全事件；只保存会话令牌哈希片段与 UA 摘要，绝不记录密码明文。</p>
<div class="tbl-wrap"><table class="tbl" style="min-width:1080px">
  <thead><tr><th>ID</th><th>时间</th><th>用户</th><th>事件</th><th>详情</th><th>浏览器 / 系统</th><th>IP</th><th>令牌哈希</th></tr></thead>
  <tbody>
  <?php foreach ($list as $l): ?>
    <tr>
      <td class="mono"><?= (int)$l['id'] ?></td>
      <td class="mono"><?= date('Y-m-d H:i:s', (int)$l['created_at']) ?></td>
      <td><?= e($l['username'] ?: ('#' . (int)$l['user_id'])) ?></td>
      <td><span class="tag"><?= e($l['event']) ?></span></td>
      <td style="max-width:340px"><?= e($l['detail']) ?></td>
      <td><?= e($l['browser']) ?> / <?= e($l['os']) ?><div class="muted mono" style="max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?= e($l['ua']) ?>"><?= e($l['ua']) ?></div></td>
      <td class="mono"><?= e($l['ip']) ?></td>
      <td class="mono" style="font-size:11px"><?= e(substr($l['token_hash'] ?? '', 0, 16)) ?>…</td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$list): ?><tr><td colspan="8" class="empty">暂无符合条件的系统日志</td></tr><?php endif; ?>
  </tbody>
</table></div>
<?php admin_foot(); ?>
