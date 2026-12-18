<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
Auth::requireAdmin();

if (is_post()) {
    verify_csrf();
    $act = input_post('action', '');
    $id  = (int)input_post('id', 0);
    if ($act === 'delete') {
        DB::q("DELETE FROM " . PREFIX . "menus WHERE id=?", [$id]);
        Auth::log('admin_menu', '删除后台菜单 #' . $id);
        flash('info', '菜单项已删除');
    } elseif ($act === 'toggle') {
        DB::q("UPDATE " . PREFIX . "menus SET visible=1-visible WHERE id=?", [$id]);
        flash('success', '显示状态已切换');
    }
    redirect('menus.php');
}
$list = DB::all("SELECT * FROM " . PREFIX . "menus ORDER BY sort ASC, id ASC");
admin_head('菜单管理（后台侧边栏）', '40');
?>
<div class="toolbar">
  <a class="btn primary" href="menu_edit.php">+ 新增菜单项</a>
  <span class="spacer"></span>
  <span class="count">共 <?= count($list) ?> 项 · roles 留空=仅管理员可见</span>
</div>
<div class="card" style="padding:14px 16px;margin-bottom:14px">
  <div class="muted" style="line-height:1.8">
    角色说明：<span class="tag blue">0 普通用户</span> <span class="tag gold">1 管理员</span> <span class="tag gray">2 开发者</span>；
    多个角色用英文逗号分隔（如 <code>1,2</code>）；链接为相对站点根路径（如 <code>admin/users.php</code>）；排序数字越小越靠上。
  </div>
</div>
<div class="tbl-wrap"><table class="tbl" style="min-width:940px">
  <thead><tr><th>ID</th><th>标题</th><th>链接</th><th>可见角色</th><th class="num">排序</th><th>显示</th><th class="ops">操作</th></tr></thead>
  <tbody>
  <?php foreach ($list as $m): ?>
    <tr>
      <td><?= (int)$m['id'] ?></td>
      <td><b><?= e($m['title']) ?></b></td>
      <td><code><?= e($m['url']) ?></code></td>
      <td><?= e($m['roles'] ?: '1,2') ?></td>
      <td class="num"><?= (int)$m['sort'] ?></td>
      <td><?= (int)$m['visible'] === 1 ? '<span class="tag ok">显示</span>' : '<span class="tag gray">隐藏</span>' ?></td>
      <td>
        <div class="ops">
          <a class="btn small dark" href="menu_edit.php?id=<?= (int)$m['id'] ?>">编辑</a>
          <form method="post">
            <input type="hidden" name="csrf" value="<?= e(token()) ?>">
            <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
            <input type="hidden" name="action" value="toggle">
            <button class="btn small ghost" type="submit"><?= (int)$m['visible'] === 1 ? '隐藏' : '显示' ?></button>
          </form>
          <form method="post" data-confirm="确认删除该菜单项？">
            <input type="hidden" name="csrf" value="<?= e(token()) ?>">
            <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
            <input type="hidden" name="action" value="delete">
            <button class="btn small danger" type="submit">删除</button>
          </form>
        </div>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$list): ?><tr><td colspan="7" class="empty">暂无菜单项</td></tr><?php endif; ?>
  </tbody>
</table></div>
<?php admin_foot(); ?>
