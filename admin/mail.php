<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
Auth::requireAdmin();
$me = Auth::me();

if (is_post()) {
    verify_csrf();
    $act = (string)input_post('act', '');
    if ($act === 'send') {
        $to = trim((string)input_post('to', ''));
        $title = trim((string)input_post('title', ''));
        $body = (string)($_POST['body'] ?? '');
        $amount = (float)input_post('amount', 0);
        $type = (string)input_post('type', 'system');
        if ($title === '' || $body === '') {
            flash('danger', '标题与正文不能为空');
        } else {
            $targets = [];
            if ($to === '' || $to === 'all') {
                $targets = DB::all("SELECT id, username FROM " . PREFIX . "users WHERE username <> 'null' ORDER BY id");
            } else {
                $u = DB::row("SELECT id, username FROM " . PREFIX . "users WHERE username = ?", [$to]);
                if ($u) $targets[] = $u;
            }
            if (!$targets) {
                flash('danger', '未找到收件人');
            } else {
                $sent = 0;
                foreach ($targets as $t) {
                    Mail::send((int)$t['id'], $title, $body, $type, $amount, (int)$me['id'], 'md', [
                        'deletable' => isset($_POST['deletable']) ? 1 : 0,
                        'ephemeral' => isset($_POST['ephemeral']) ? 1 : 0,
                        'expires_at' => ((int)input_post('expire_days', 0)) > 0
                            ? time() + (int)input_post('expire_days', 0) * 86400 : 0,
                    ]);
                    if ($amount != 0) {
                        DB::q("UPDATE " . PREFIX . "users SET cash = cash + ? WHERE id = ?", [$amount, $t['id']]);
                        $bal = (float)DB::val("SELECT cash FROM " . PREFIX . "users WHERE id = ?", [$t['id']]);
                        DB::insert("INSERT INTO " . PREFIX . "cashflows (user_id,type,amount,balance_after,remark,created_at)
                            VALUES (?,?,?,?,?,?)",
                            [$t['id'], $amount > 0 ? 'reward' : 'deduct', $amount, $bal,
                             mb_substr('管理员' . ($amount > 0 ? '奖励' : '扣款') . '：' . $title, 0, 100), time()]);
                    }
                    $sent++;
                }
                Auth::log('mail_send', '发送 ' . $sent . ' 人，金额 ' . $amount);
                flash('success', '已发送给 ' . $sent . ' 位用户' . ($amount != 0 ? '，资金变动 ' . money($amount) : ''));
            }
        }
    }
    redirect(BASE_URL . 'admin/mail.php');
}

$q = trim((string)($_GET['q'] ?? ''));
$where = '1=1';
$args = [];
if ($q !== '') { $where .= ' AND (m.title LIKE ? OR u.username LIKE ?)'; $args = ['%' . $q . '%', '%' . $q . '%']; }
$list = DB::all("SELECT m.*, u.username AS touname FROM " . PREFIX . "messages m
    LEFT JOIN " . PREFIX . "users u ON u.id = m.to_id
    WHERE $where ORDER BY m.id DESC LIMIT 120", $args);

admin_head('消息与奖励');
?>
<div class="grid c2">
  <div class="card">
    <h3>发送站内信 / 奖励 / 扣款</h3>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= e(token()) ?>">
      <input type="hidden" name="act" value="send">
      <label>收件人（用户名，留空或 all = 全部用户）<input name="to" placeholder="all 或 用户名" autocomplete="off"></label>
      <label>标题<input name="title" placeholder="例如：系统维护通知 / 邀请奖励" required></label>
      <label>类型
        <select name="type">
          <option value="system">系统提示</option>
          <option value="reward">奖励通知</option>
          <option value="mail">普通站内信</option>
        </select>
      </label>
      <label>金额（正数=加钱，负数=扣钱，0=纯消息）<input name="amount" type="number" step="0.01" value="0"></label>
      <label>到期天数（0 = 跟随后台默认策略，到期自动软删）<input name="expire_days" type="number" min="0" value="0"></label>
      <label class="row-check"><input type="checkbox" name="deletable" value="1" checked> 用户可手动删除本消息（取消勾选 = 系统锁定不可删）</label>
      <label class="row-check"><input type="checkbox" name="ephemeral" value="1"> 阅后即焚（用户阅读后立即消失，不可留存）</label>
      <label>正文（支持 Markdown：## 标题、**粗体**、- 列表、| 表格 |）<textarea name="body" rows="8" required placeholder="## 通知&#10;&#10;- 内容一&#10;- 内容二"></textarea></label>
      <button class="btn primary" type="submit">发送并执行资金变动</button>
    </form>
  </div>

  <div class="card">
    <h3>最近发送记录</h3>
    <form method="get" class="searchbar" style="margin:0 0 12px">
      <input name="q" value="<?= e($q) ?>" placeholder="标题或用户名">
      <button class="btn ghost sm" type="submit">搜索</button>
    </form>
    <div class="tbl-wrap">
      <table class="tbl tbl-msg-log">
        <thead><tr><th>收件人</th><th>标题</th><th class="num">金额</th><th>类型</th><th>时间</th></tr></thead>
        <tbody>
        <?php if (!$list): ?>
          <tr><td colspan="5" class="muted" style="padding:18px">暂无记录</td></tr>
        <?php else: foreach ($list as $m): ?>
          <tr>
            <td><?= e($m['touname'] ?: ('#' . (int)$m['to_id'])) ?></td>
            <td><a href="<?= BASE_URL ?>user/mail_view.php?id=<?= (int)$m['id'] ?>"><?= e($m['title']) ?></a></td>
            <td class="num"><?= (float)$m['amount'] != 0 ? money($m['amount']) : '—' ?></td>
            <td class="muted"><?= e($m['type']) ?></td>
            <td class="muted"><?= date('m-d H:i', (int)$m['created_at']) ?></td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php admin_foot(); ?>
