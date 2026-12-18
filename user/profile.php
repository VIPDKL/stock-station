<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
Auth::requireLogin();
$me = Auth::me();

if (is_post()) {
    verify_csrf();
    $act = input_post('action', '');
    if ($act === 'profile') {
        $email = input_post('email', '') ?: null;
        $nick  = mb_substr((string)input_post('nickname', ''), 0, 30);
        $gender = (string)input_post('gender', 'secret');
        if (!in_array($gender, ['male', 'female', 'secret'], true)) $gender = 'secret';
        $intro = mb_substr(trim((string)input_post('intro', '')), 0, 500);
        $showEmail = isset($_POST['show_email']) ? 1 : 0;
        $unit = (string)input_post('money_unit', 'plain');
        if (!in_array($unit, ['plain', 'wan', 'yi', 'k', 'm'], true)) $unit = 'plain';
        if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('danger', '邮箱格式不正确');
        } elseif ($email && DB::row("SELECT id FROM " . PREFIX . "users WHERE email=? AND id<>?", [$email, $me['id']])) {
            flash('danger', '该邮箱已被其他账号使用');
        } else {
            DB::q("UPDATE " . PREFIX . "users SET email=?, nickname=?, gender=?, intro=?, show_email=?, money_unit=? WHERE id=?",
                [$email, $nick, $gender, $intro, $showEmail, $unit, $me['id']]);
            flash('success', '资料已更新');
        }
        redirect(BASE_URL . 'user/profile.php');
    }
    if ($act === 'pwd') {
        $old = (string)$_POST['old'];
        $n1  = (string)$_POST['new1'];
        $n2  = (string)$_POST['new2'];
        if (!Auth::verifyPassword($old, $me['password_hash'])) {
            flash('danger', '原密码不正确');
        } elseif (strlen($n1) < 6) {
            flash('danger', '新密码至少6位');
        } elseif ($n1 !== $n2) {
            flash('danger', '两次新密码不一致');
        } else {
            DB::q("UPDATE " . PREFIX . "users SET password_hash=? WHERE id=?",
                [Auth::hashPassword($n1), $me['id']]);
            Auth::log('password_change', '修改登录密码');
            flash('success', '密码修改成功，下次登录请使用新密码');
        }
        redirect(BASE_URL . 'user/profile.php');
    }
}
$orderCnt = (int)DB::row("SELECT COUNT(*) c FROM " . PREFIX . "orders WHERE user_id=?", [$me['id']])['c'];
$holdCnt  = (int)DB::row("SELECT COUNT(*) c FROM " . PREFIX . "holdings WHERE user_id=? AND shares>0", [$me['id']])['c'];
page_head('个人中心', 'home');
?>
<div class="grid c3">
  <div class="card">
    <h3>账户信息</h3>
    <div class="kv-list">
      <div><span>用户名</span><b><?= e($me['username']) ?></b></div>
      <div><span>公开 UID</span><b class="mono"><?= e($me['uid'] ?: str_pad((string)$me['id'], 16, '0', STR_PAD_LEFT)) ?></b></div>
      <div><span>称号</span><b><?= e($me['title'] ?: '—') ?></b></div>
      <div><span>股民等级</span><b><span class="lv-tag">L<?= (int)$me['level'] ?></span> <?= e(Level::name((int)$me['level'])) ?></b></div>
      <div><span>性别</span><b><?= ['male' => '男', 'female' => '女', 'secret' => '保密'][$me['gender']] ?? '保密' ?></b></div>
      <div><span>单笔交易限额</span><b><?= fmt_money(Level::tradeLimit((int)$me['level'])) ?></b></div>
      <div><span>我的邀请码</span><b class="mono"><?= e($me['invite_code'] ?: '—') ?></b></div>
      <div><span>模拟资金余额</span><b class="up"><?= fmt_money($me['cash']) ?></b></div>
      <div><span>持仓股票数</span><b><?= $holdCnt ?> 只</b></div>
      <div><span>历史成交笔数</span><b><?= $orderCnt ?> 笔</b></div>
      <div><span>注册时间</span><b><?= ts_to_date($me['created_at']) ?></b></div>
      <div><span>最近登录</span><b><?= ts_to_date($me['last_login_at']) ?></b></div>
    </div>
    <div class="qty-quick" style="margin-top:12px">
      <a class="btn small ghost" href="<?= BASE_URL ?>user/view.php?id=<?= (int)$me['id'] ?>" target="_blank">查看我的公开主页</a>
      <button class="btn small ghost" type="button" onclick="copyMeHome()">复制主页分享链接</button>
    </div>
    <p style="margin-top:14px"><a class="btn small ghost" href="<?= BASE_URL ?>trade/history.php">查看我的流水</a></p>
  </div>
  <div class="card">
    <h3>修改资料</h3>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= e(token()) ?>">
      <input type="hidden" name="action" value="profile">
      <label>昵称<input name="nickname" value="<?= e($me['nickname']) ?>"></label>
      <label>邮箱<input name="email" type="email" value="<?= e($me['email']) ?>"></label>
      <label>性别
        <select name="gender">
          <option value="secret" <?= $me['gender'] === 'secret' ? 'selected' : '' ?>>保密</option>
          <option value="male" <?= $me['gender'] === 'male' ? 'selected' : '' ?>>男</option>
          <option value="female" <?= $me['gender'] === 'female' ? 'selected' : '' ?>>女</option>
        </select>
      </label>
      <label>个人简介（展示在公开主页）<textarea name="intro" rows="3" maxlength="500" placeholder="一句话介绍自己，如风格、偏好市场"><?= e($me['intro'] ?? '') ?></textarea></label>
      <label>资金显示单位
        <select name="money_unit">
          <option value="plain" <?= ($me['money_unit'] ?? 'plain') === 'plain' ? 'selected' : '' ?>>纯数字（¥元）</option>
          <option value="wan" <?= ($me['money_unit'] ?? '') === 'wan' ? 'selected' : '' ?>>万（¥万）</option>
          <option value="yi" <?= ($me['money_unit'] ?? '') === 'yi' ? 'selected' : '' ?>>亿（¥亿）</option>
          <option value="k" <?= ($me['money_unit'] ?? '') === 'k' ? 'selected' : '' ?>>千（K）</option>
          <option value="m" <?= ($me['money_unit'] ?? '') === 'm' ? 'selected' : '' ?>>百万（M）</option>
        </select>
      </label>
      <label class="row-check">
        <input type="checkbox" name="show_email" value="1" <?= !empty($me['show_email']) ? 'checked' : '' ?>>
        在公开主页脱敏显示绑定邮箱
      </label>
      <label>主题
        <select id="theme-select">
          <option value="light">亮色</option>
          <option value="dark">暗色</option>
        </select>
      </label>
      <button class="btn primary" type="submit">保存资料</button>
    </form>
  </div>
  <div class="card">
    <h3>修改密码</h3>
    <form method="post" data-confirm="确认提交修改密码？">
      <input type="hidden" name="csrf" value="<?= e(token()) ?>">
      <input type="hidden" name="action" value="pwd">
      <label>原密码<input name="old" type="password" required></label>
      <label>新密码<input name="new1" type="password" required></label>
      <label>确认新密码<input name="new2" type="password" required></label>
      <button class="btn primary" type="submit">修改密码</button>
    </form>
  </div>
</div>
<script>
function copyMeHome(){
  var url = location.origin + location.pathname.replace(/user\/profile\.php.*$/, 'user/view.php?id=<?= (int)$me['id'] ?>');
  function done(){ alert('主页链接已复制：' + url); }
  if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(url).then(done, done); }
  else { var ta=document.createElement('textarea'); ta.value=url; document.body.appendChild(ta); ta.select(); try{document.execCommand('copy');}catch(e){} document.body.removeChild(ta); done(); }
}
</script>
<?php page_foot(); ?>
