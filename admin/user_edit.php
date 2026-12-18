<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
Auth::requireAdmin();
$me = Auth::me();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$u = DB::row("SELECT * FROM " . PREFIX . "users WHERE id=?", [$id]);
if (!$u) { flash('danger', '用户不存在'); redirect('users.php'); }

if (is_post()) {
    verify_csrf();
    $act = (string)input_post('act', 'profile');

    if ($act === 'profile') {
        $username = trim((string)input_post('username', ''));
        $role = (int)input_post('role', 0);
        if (!in_array($role, [0, 1, 2], true)) $role = 0;
        $level = max(1, min(6, (int)input_post('level', 1)));
        $status = (int)input_post('status', 1);
        if (!in_array($status, [1, 2, 3], true)) $status = 1;
        $reason = mb_substr(trim((string)input_post('ban_reason', '')), 0, 250);
        $untilRaw = trim((string)input_post('ban_until', ''));
        $until = $untilRaw !== '' ? strtotime($untilRaw) : 0;
        $permanent = input_post('ban_permanent', '0') === '1' ? 1 : 0;
        $email = input_post('email', '') ?: null;
        $nick = mb_substr((string)input_post('nickname', ''), 0, 30);
        $title = mb_substr((string)input_post('title', ''), 0, 30);
        $avatar = mb_substr(trim((string)input_post('avatar', '')), 0, 250);
        $gender = (string)input_post('gender', 'secret');
        if (!in_array($gender, ['male', 'female', 'secret'], true)) $gender = 'secret';
        $intro = mb_substr(trim((string)input_post('intro', '')), 0, 500);
        $hideRank = isset($_POST['hide_rank']) ? 1 : 0;
        $showEmail = isset($_POST['show_email']) ? 1 : 0;
        $unit = (string)input_post('money_unit', 'plain');
        if (!in_array($unit, ['plain', 'wan', 'yi', 'k', 'm'], true)) $unit = 'plain';

        if (!preg_match('/^[A-Za-z0-9_\x{4e00}-\x{9fa5}]{2,20}$/u', $username)) {
            flash('danger', '用户名需为2-20位中英文、数字或下划线');
        } elseif (DB::row("SELECT id FROM " . PREFIX . "users WHERE username = ? AND id <> ?", [$username, $id])) {
            flash('danger', '该用户名已被占用');
        } else {
            DB::q("UPDATE " . PREFIX . "users SET username=?, role=?, level=?, status=?, ban_reason=?, ban_until=?, ban_permanent=?,
                    email=?, nickname=?, title=?, avatar=?, gender=?, intro=?, hide_rank=?, show_email=?, money_unit=? WHERE id=?",
                [$username, $role, $level, $status, $reason, $until ?: 0, $permanent,
                 $email, $nick, $title, $avatar, $gender, $intro, $hideRank, $showEmail, $unit, $id]);

            $np = (string)($_POST['new_password'] ?? '');
            if ($np !== '') {
                if (strlen($np) < 6) {
                    flash('danger', '新密码至少6位');
                    redirect('user_edit.php?id=' . $id);
                }
                DB::q("UPDATE " . PREFIX . "users SET password_hash=? WHERE id=?",
                    [Auth::hashPassword($np), $id]);
            }
            Auth::log('user_edit', '编辑用户 #' . $id . ' 等级' . $level . ' 状态' . $status);
            flash('success', '用户资料已更新' . ($np !== '' ? '，密码已重置' : ''));
        }
        redirect('user_edit.php?id=' . $id);
    }

    if ($act === 'balance') {
        $amount = (float)input_post('amount', 0);
        $remark = mb_substr(trim((string)input_post('remark', '管理员调整资金')), 0, 100);
        if ($amount == 0) {
            flash('warning', '金额不能为 0');
        } else {
            DB::q("UPDATE " . PREFIX . "users SET cash = cash + ? WHERE id = ?", [$amount, $id]);
            $bal = (float)DB::val("SELECT cash FROM " . PREFIX . "users WHERE id = ?", [$id]);
            DB::insert("INSERT INTO " . PREFIX . "cashflows (user_id,type,amount,balance_after,remark,created_at)
                VALUES (?,?,?,?,?,?)",
                [$id, $amount > 0 ? 'reward' : 'deduct', $amount, $bal, $remark, time()]);
            if (input_post('notify', '1') === '1') {
                Mail::send($id, ($amount > 0 ? '资金奖励' : '资金扣减') . '通知',
                    '管理员对您的账户进行了资金调整：**' . ($amount > 0 ? '+' : '') . money($amount) . "**\n\n备注：" . $remark . "\n\n当前余额：" . money($bal),
                    'reward', $amount, (int)$me['id']);
            }
            Auth::log('user_balance', '用户 #' . $id . ' 调整 ' . $amount);
            flash('success', '资金已调整：' . ($amount > 0 ? '+' : '') . money($amount) . '，当前余额 ' . money($bal));
        }
        redirect('user_edit.php?id=' . $id);
    }

    if ($act === 'message') {
        $title = trim((string)input_post('title', ''));
        $body = (string)($_POST['body'] ?? '');
        if ($title === '' || $body === '') {
            flash('danger', '标题与正文不能为空');
        } else {
            Mail::send($id, $title, $body, (string)input_post('type', 'system'), 0, (int)$me['id']);
            flash('success', '站内信已发送');
        }
        redirect('user_edit.php?id=' . $id);
    }
}

$stat = ['1' => '正常', '2' => '冻结', '3' => '封禁'];
admin_head('编辑用户 #' . $id, '10');
?>
<div class="grid c2">
  <div class="card">
    <h3>账号资料与权限</h3>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= e(token()) ?>">
      <input type="hidden" name="act" value="profile">
      <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
      <div class="form-grid">
        <label>用户名<input name="username" value="<?= e($u['username']) ?>" required></label>
        <label>昵称<input name="nickname" value="<?= e($u['nickname']) ?>"></label>
        <label>称号<input name="title" value="<?= e($u['title']) ?>" placeholder="如：打板王 / 价值投资者"></label>
        <label>性别
          <select name="gender">
            <option value="secret" <?= $u['gender'] === 'secret' ? 'selected' : '' ?>>保密</option>
            <option value="male" <?= $u['gender'] === 'male' ? 'selected' : '' ?>>男</option>
            <option value="female" <?= $u['gender'] === 'female' ? 'selected' : '' ?>>女</option>
          </select>
        </label>
        <label>头像 URL<input name="avatar" value="<?= e($u['avatar']) ?>" placeholder="https://... 或留空"></label>
        <label>邮箱<input name="email" value="<?= e($u['email']) ?>"></label>
      </div>

      <h3 style="margin-top:18px">角色与等级</h3>
      <div class="form-grid">
        <label>身份角色
          <select name="role">
            <option value="0" <?= (int)$u['role'] === 0 ? 'selected' : '' ?>>普通用户</option>
            <option value="1" <?= (int)$u['role'] === 1 ? 'selected' : '' ?>>管理员</option>
            <option value="2" <?= (int)$u['role'] === 2 ? 'selected' : '' ?>>开发者（含 PHP 信息页）</option>
          </select>
        </label>
        <label>股民等级（1-6，仅管理员可改）
          <select name="level">
            <?php for ($i = 1; $i <= 6; $i++): ?>
              <option value="<?= $i ?>" <?= (int)$u['level'] === $i ? 'selected' : '' ?>><?= e(Level::name($i)) ?></option>
            <?php endfor; ?>
          </select>
        </label>
        <label>账号状态
          <select name="status">
            <option value="1" <?= (int)$u['status'] === 1 ? 'selected' : '' ?>>正常</option>
            <option value="2" <?= (int)$u['status'] === 2 ? 'selected' : '' ?>>冻结</option>
            <option value="3" <?= (int)$u['status'] === 3 ? 'selected' : '' ?>>封禁</option>
          </select>
        </label>
      </div>

      <h3 style="margin-top:18px">隐私、展示与个人简介</h3>
      <div class="form-grid">
        <label>公开简介<textarea name="intro" rows="2" maxlength="500"><?= e($u['intro'] ?? '') ?></textarea></label>
        <label>资金显示单位
          <select name="money_unit">
            <?php foreach (['plain' => '纯数字', 'wan' => '万', 'yi' => '亿', 'k' => 'K', 'm' => 'M'] as $uk => $ul): ?>
              <option value="<?= $uk ?>" <?= ($u['money_unit'] ?? 'plain') === $uk ? 'selected' : '' ?>><?= $ul ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="chk-line"><input type="checkbox" name="hide_rank" value="1" <?= !empty($u['hide_rank']) ? 'checked' : '' ?>> 该用户隐藏本人排行（不上榜）</label>
        <label class="chk-line"><input type="checkbox" name="show_email" value="1" <?= !isset($u['show_email']) || (int)$u['show_email'] === 1 ? 'checked' : '' ?>> 公开主页脱敏显示邮箱</label>
      </div>

      <h3 style="margin-top:18px">封禁 / 冻结说明（状态非“正常”时生效）</h3>
      <div class="form-grid">
        <label>理由<input name="ban_reason" value="<?= e($u['ban_reason']) ?>" placeholder="如：恶意刷单 / 违规操作"></label>
        <label>解封时间<input name="ban_until" type="datetime-local" value="<?= (int)$u['ban_until'] > 0 ? date('Y-m-d\TH:i', (int)$u['ban_until']) : '' ?>"></label>
        <label class="chk-line"><input type="checkbox" name="ban_permanent" value="1" <?= (int)$u['ban_permanent'] === 1 ? 'checked' : '' ?>> 永久封禁（忽略解封时间）</label>
      </div>

      <h3 style="margin-top:18px">重置密码</h3>
      <label>新密码（留空不修改）<input name="new_password" type="password" placeholder="至少6位" autocomplete="new-password"></label>
      <button class="btn primary" type="submit">保存资料与权限</button>
      <a class="btn ghost" href="users.php">返回列表</a>
    </form>
  </div>

  <div>
    <div class="card">
      <h3>账号标识与登录审计</h3>
      <div class="kv-list">
        <div><span>公开 UID</span><b class="mono"><?= e($u['uid'] ?: str_pad((string)$u['id'], 16, '0', STR_PAD_LEFT)) ?></b></div>
        <div><span>邀请码</span><b class="mono"><?= e($u['invite_code'] ?: '—') ?></b></div>
        <div><span>最近浏览器</span><b><?= e($u['last_browser'] ?: '未知') ?> / <?= e($u['last_os'] ?: '未知') ?></b></div>
        <div><span>最近登录 IP</span><b class="mono"><?= e($u['last_ip'] ?: '—') ?></b></div>
        <div><span>最近登录时间</span><b><?= ts_to_date($u['last_login_at'] ?? 0) ?></b></div>
        <div><span>注册时间</span><b><?= ts_to_date($u['created_at']) ?></b></div>
      </div>
      <p class="muted" style="font-size:12px;word-break:break-all">UA：<?= e($u['last_ua'] ?: '—') ?></p>
    </div>
    <div class="card" style="margin-top:16px">
      <h3>资金调整（奖励 / 扣款）</h3>
      <p class="muted">当前余额：<b><?= money($u['cash']) ?></b> · 状态：<?= e($stat[(string)(int)$u['status']] ?? '未知') ?></p>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= e(token()) ?>">
        <input type="hidden" name="act" value="balance">
        <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
        <label>金额（正数=加钱，负数=扣钱）<input name="amount" type="number" step="0.01" required></label>
        <label>备注<input name="remark" value="管理员调整资金"></label>
        <label class="chk-line"><input type="checkbox" name="notify" value="1" checked> 同时发送站内信通知</label>
        <button class="btn primary" type="submit">执行资金调整</button>
      </form>
    </div>

    <div class="card" style="margin-top:16px">
      <h3>发送站内信</h3>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= e(token()) ?>">
        <input type="hidden" name="act" value="message">
        <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
        <label>类型
          <select name="type"><option value="system">系统提示</option><option value="mail">站内信</option><option value="reward">奖励通知</option></select>
        </label>
        <label>标题<input name="title" required></label>
        <label>正文（支持 Markdown）<textarea name="body" rows="6" required></textarea></label>
        <button class="btn primary" type="submit">发送</button>
      </form>
    </div>
  </div>
</div>
<?php admin_foot(); ?>
