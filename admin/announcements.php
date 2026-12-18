<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
Auth::requireAdmin();

if (is_post()) {
    verify_csrf();
    $act = input_post('action', '');
    $id  = (int)input_post('id', 0);
    if ($act === 'toggle') {
        DB::q("UPDATE " . PREFIX . "announcements SET is_published=1-is_published, updated_at=? WHERE id=?", [time(), $id]);
        Auth::log('admin_announce', '切换公告 #' . $id . ' 发布状态');
        flash('success', '发布状态已切换');
    } elseif ($act === 'delete') {
        DB::q("DELETE FROM " . PREFIX . "announcements WHERE id=?", [$id]);
        Auth::log('admin_announce', '删除公告 #' . $id);
        flash('info', '公告已删除');
    }
    redirect('announcements.php');
}
$list = DB::all("SELECT * FROM " . PREFIX . "announcements ORDER BY id DESC");
admin_head('公告管理', '20');
?>
<div class="toolbar">
  <a class="btn primary" href="announcement_edit.php">+ 新建公告</a>
  <a class="btn ghost" href="<?= BASE_URL ?>index.php" target="_blank" rel="noopener">前台查看 ↗</a>
  <span class="spacer"></span>
  <span class="count">共 <?= count($list) ?> 条公告 · 已发布 <?= count(array_filter($list, function ($a) { return (int)$a['is_published'] === 1; })) ?> 条</span>
</div>
<div class="tbl-wrap"><table class="tbl" style="min-width:1080px">
  <thead><tr><th>ID</th><th>标题</th><th>正文预览</th><th>状态</th><th class="num">字数</th><th>创建时间</th><th>更新时间</th><th class="ops">操作</th></tr></thead>
  <tbody>
  <?php foreach ($list as $a):
      $plain = trim(preg_replace('/\s+/u', ' ', strip_tags((string)$a['body']))); ?>
    <tr>
      <td><?= (int)$a['id'] ?></td>
      <td><b><?= e($a['title']) ?></b></td>
      <td style="white-space:normal;max-width:420px;min-width:260px">
        <span class="muted"><?= e(mb_substr($plain, 0, 60, 'UTF-8')) ?><?= mb_strlen($plain, 'UTF-8') > 60 ? '…' : '' ?></span>
      </td>
      <td><?= (int)$a['is_published'] === 1 ? '<span class="tag ok">已发布</span>' : '<span class="tag gray">草稿</span>' ?></td>
      <td class="num"><?= mb_strlen($plain, 'UTF-8') ?></td>
      <td class="muted"><?= ts_to_date($a['created_at']) ?></td>
      <td class="muted"><?= ts_to_date($a['updated_at']) ?></td>
      <td>
        <div class="ops">
          <a class="btn small dark" href="announcement_edit.php?id=<?= (int)$a['id'] ?>">编辑</a>
          <form method="post">
            <input type="hidden" name="csrf" value="<?= e(token()) ?>">
            <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
            <input type="hidden" name="action" value="toggle">
            <button class="btn small ghost" type="submit"><?= (int)$a['is_published'] === 1 ? '下线' : '发布' ?></button>
          </form>
          <form method="post" data-confirm="确认删除该公告？该操作不可恢复。">
            <input type="hidden" name="csrf" value="<?= e(token()) ?>">
            <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
            <input type="hidden" name="action" value="delete">
            <button class="btn small danger" type="submit">删除</button>
          </form>
        </div>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$list): ?><tr><td colspan="8" class="empty">暂无公告，点击「新建公告」发布第一条</td></tr><?php endif; ?>
  </tbody>
</table></div>
<?php admin_foot(); ?>
