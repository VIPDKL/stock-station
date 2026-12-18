<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
if (Auth::me()) redirect(BASE_URL . 'index.php');

$err = '';
$oldName = '';
if (is_post()) {
    verify_csrf();
    $oldName = (string)input_post('username', '');
    $r = Auth::attempt($oldName, (string)($_POST['password'] ?? ''));
    if ($r === true) redirect(BASE_URL . 'index.php');
    $err = $r;
}
page_head('登录');
?>
<div class="form-narrow">
  <div class="card">
    <h3>用户登录</h3>
    <?php if ($err): ?><div class="flash flash-danger"><?= e($err) ?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= e(token()) ?>">
      <label>用户名<input name="username" value="<?= e($oldName) ?>" required autofocus autocomplete="username"></label>
      <label>密码<input name="password" type="password" required autocomplete="current-password"></label>
      <button class="btn primary block" type="submit">登 录</button>
    </form>
    <p class="muted" style="margin-top:12px">还没有账号？<a href="<?= BASE_URL ?>user/register.php">立即注册</a></p>
  </div>
</div>
<?php page_foot(); ?>
