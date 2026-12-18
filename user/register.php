<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
if (Auth::me()) redirect(BASE_URL . 'index.php');

$err = '';
$old = ['username' => '', 'email' => '', 'gender' => '', 'invite' => ''];
if (is_post()) {
    verify_csrf();
    $old['username'] = (string)input_post('username', '');
    $old['email']    = (string)input_post('email', '');
    $old['gender']   = (string)input_post('gender', '');
    $old['invite']   = (string)input_post('invite', '');
    $p1 = (string)($_POST['password'] ?? '');
    $p2 = (string)($_POST['password2'] ?? '');
    if ($p1 !== $p2) {
        $err = '两次输入的密码不一致';
    } else {
        $r = Auth::register($old['username'], $p1, $old['email'], $old['gender'], $old['invite']);
        if (is_int($r)) {
            flash('success', '注册成功！模拟资金已到账，新手教程已发送到你的消息中心，请登录查看');
            redirect(BASE_URL . 'user/login.php');
        }
        $err = $r;
    }
}
page_head('注册');
?>
<div class="form-narrow">
  <div class="card">
    <h3>注册新账号</h3>
    <?php if ($err): ?><div class="flash flash-danger"><?= e($err) ?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= e(token()) ?>">
      <label>用户名<input name="username" value="<?= e($old['username']) ?>" required placeholder="2-20位中英文/数字/下划线" autocomplete="username"></label>
      <label>邮箱（选填）<input name="email" type="email" value="<?= e($old['email']) ?>" autocomplete="email"></label>
      <label>性别（必填）
        <span class="seg">
          <input type="radio" id="g-male" name="gender" value="male" <?= $old['gender'] === 'male' ? 'checked' : '' ?> required>
          <label for="g-male">男</label>
          <input type="radio" id="g-female" name="gender" value="female" <?= $old['gender'] === 'female' ? 'checked' : '' ?>>
          <label for="g-female">女</label>
          <input type="radio" id="g-secret" name="gender" value="secret" <?= $old['gender'] === 'secret' ? 'checked' : '' ?>>
          <label for="g-secret">保密</label>
        </span>
      </label>
      <label>邀请码（选填）<input name="invite" value="<?= e($old['invite']) ?>" placeholder="有邀请码可填写，双方都能获得奖励" autocomplete="off"></label>
      <label>密码<input name="password" type="password" required minlength="6" placeholder="至少6位" autocomplete="new-password"></label>
      <label>确认密码<input name="password2" type="password" required minlength="6" autocomplete="new-password"></label>
      <button class="btn primary block" type="submit">注册并领取模拟资金</button>
    </form>
    <p class="muted" style="margin-top:12px">已有账号？<a href="<?= BASE_URL ?>user/login.php">直接登录</a><br>
      新用户自动获得 <?= money(Setting::get('initial_cash', 1000000)) ?> <?= e(Setting::get('currency_symbol', '¥')) ?> 模拟资金<?php if ((float)Setting::get('register_gift', '0') > 0): ?>，另赠注册礼金 <?= money(Setting::get('register_gift', '0')) ?><?php endif; ?>；注册后自动收到新手教程站内信。</p>
  </div>
</div>
<?php page_foot(); ?>
