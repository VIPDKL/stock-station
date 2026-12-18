<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
Auth::requireAdmin();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$m = $id ? DB::row("SELECT * FROM " . PREFIX . "menus WHERE id=?", [$id]) : null;

if (is_post()) {
    verify_csrf();
    $title = trim((string)input_post('title', ''));
    $url   = trim((string)input_post('url', ''));
    $roles = trim((string)input_post('roles', ''));
    $sort  = (int)input_post('sort', 0);
    $vis   = isset($_POST['visible']) ? 1 : 0;
    if ($title === '' || $url === '') { flash('danger', '标题与链接不能为空'); redirect('menu_edit.php?id=' . $id); }
    if ($m) {
        DB::q("UPDATE " . PREFIX . "menus SET title=?,url=?,roles=?,sort=?,visible=? WHERE id=?",
            [$title, $url, $roles, $sort, $vis, $id]);
    } else {
        DB::insert("INSERT INTO " . PREFIX . "menus (parent_id,title,url,roles,sort,visible) VALUES (0,?,?,?,?,?)",
            [$title, $url, $roles, $sort, $vis]);
    }
    flash('success', '菜单已保存');
    redirect('menus.php');
}
admin_head($m ? '编辑菜单' : '新增菜单', '40');
?>
<div class="card" style="max-width:560px">
  <form method="post">
    <input type="hidden" name="csrf" value="<?= e(token()) ?>">
    <input type="hidden" name="id" value="<?= (int)$id ?>">
    <label>标题<input name="title" value="<?= e($m['title'] ?? '') ?>" required></label>
    <label>链接（相对根目录，如 admin/users.php）<input name="url" value="<?= e($m['url'] ?? '') ?>" required></label>
    <label>可见角色（留空=管理员1,2；普通用户0不会进入后台）<input name="roles" value="<?= e($m['roles'] ?? '') ?>" placeholder="1,2"></label>
    <label>排序（小在前）<input name="sort" type="number" value="<?= (int)($m['sort'] ?? 0) ?>"></label>
    <label style="display:flex;align-items:center;gap:8px"><input type="checkbox" name="visible" style="width:auto" <?= !$m || (int)$m['visible'] === 1 ? 'checked' : '' ?>> 在侧边栏显示</label>
    <button class="btn primary" type="submit">保存</button>
    <a class="btn ghost" href="menus.php">返回</a>
  </form>
</div>
<?php admin_foot(); ?>
