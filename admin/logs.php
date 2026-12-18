<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
Auth::requireAdmin();

$q  = trim((string)($_GET['q'] ?? ''));
$ac = trim((string)($_GET['act'] ?? ''));
$where = [];
$args = [];
if ($q !== '') {
    $where[] = "(username LIKE ? OR detail LIKE ? OR ip LIKE ?)";
    $args[] = '%' . $q . '%'; $args[] = '%' . $q . '%'; $args[] = '%' . $q . '%';
}
if ($ac !== '') {
    $where[] = "action=?";
    $args[] = $ac;
}
$sql = "SELECT * FROM " . PREFIX . "logs" . ($where ? " WHERE " . implode(' AND ', $where) : '') . " ORDER BY id DESC LIMIT 300";
$list = DB::all($sql, $args);
$actions = DB::all("SELECT action, COUNT(*) c FROM " . PREFIX . "logs GROUP BY action ORDER BY c DESC LIMIT 40");
admin_head('操作日志（业务动作）', '50');
?>
<div class="toolbar">
  <form class="searchbar" method="get" style="margin:0;flex:1 1 auto">
    <input name="q" value="<?= e($q) ?>" placeholder="搜索用户名 / 详情 / IP" style="flex:1 1 220px">
    <select name="act" style="flex:0 1 180px">
      <option value="">全部动作</option>
      <?php foreach ($actions as $a): ?>
        <option value="<?= e($a['action']) ?>" <?= $ac === $a['action'] ? 'selected' : '' ?>><?= e($a['action']) ?>（<?= (int)$a['c'] ?>）</option>
      <?php endforeach; ?>
    </select>
    <button class="btn primary" type="submit">筛选</button>
    <?php if ($q !== '' || $ac !== ''): ?><a class="btn ghost" href="logs.php">重置</a><?php endif; ?>
  </form>
  <span class="count"><?= count($list) ?> 条（最多300条）</span>
</div>
<div class="tbl-wrap"><table class="tbl" style="min-width:940px">
  <thead><tr><th>ID</th><th>用户</th><th>动作</th><th>详情</th><th>IP</th><th>时间</th></tr></thead>
  <tbody>
  <?php foreach ($list as $l): ?>
    <tr>
      <td><?= (int)$l['id'] ?></td>
      <td><?= e($l['username']) ?></td>
      <td><a class="tag gray" href="logs.php?act=<?= urlencode($l['action']) ?>" style="text-decoration:none"><?= e($l['action']) ?></a></td>
      <td style="white-space:normal;min-width:280px;max-width:520px"><?= e($l['detail']) ?></td>
      <td class="col-code"><?= e($l['ip']) ?></td>
      <td class="muted"><?= ts_to_date($l['created_at']) ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$list): ?><tr><td colspan="6" class="empty">没有匹配的日志记录</td></tr><?php endif; ?>
  </tbody>
</table></div>
<?php admin_foot(); ?>
