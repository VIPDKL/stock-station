<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
Auth::requireLogin();
$me = Auth::me();
Mail::collect();

if (is_post()) {
    verify_csrf();
    $act = (string)input_post('act', '');
    if ($act === 'read_all') {
        DB::q("UPDATE " . PREFIX . "messages SET is_read = 1 WHERE to_id = ? AND is_read = 0 AND is_deleted = 0", [$me['id']]);
        flash('success', '全部消息已标记为已读');
    } elseif ($act === 'del') {
        $id = (int)input_post('id', 0);
        $row = DB::row("SELECT deletable FROM " . PREFIX . "messages WHERE id=? AND to_id=?", [$id, $me['id']]);
        if ($row && (int)$row['deletable'] === 1) {
            DB::q("UPDATE " . PREFIX . "messages SET is_deleted = 1 WHERE id = ?", [$id]);
            flash('success', '消息已删除');
        } else {
            flash('danger', '该消息为系统锁定消息，不可删除');
        }
    } elseif ($act === 'del_read') {
        $n = DB::q("UPDATE " . PREFIX . "messages SET is_deleted = 1
            WHERE to_id = ? AND is_read = 1 AND deletable = 1 AND is_deleted = 0", [$me['id']]);
        flash('success', '已清理 ' . $n . ' 条可删除的已读消息');
    } elseif ($act === 'del_all') {
        $n = DB::q("UPDATE " . PREFIX . "messages SET is_deleted = 1
            WHERE to_id = ? AND deletable = 1 AND is_deleted = 0", [$me['id']]);
        flash('success', '已清空 ' . $n . ' 条可删除消息（系统锁定消息保留）');
    }
    redirect(BASE_URL . 'user/mail.php');
}

$filter = (string)($_GET['type'] ?? '');
$where = "to_id = ? AND is_deleted = 0";
$args = [$me['id']];
if (in_array($filter, ['system', 'mail', 'reward', 'tutorial'], true)) {
    $where .= " AND type = ?";
    $args[] = $filter;
}
$list = DB::all("SELECT * FROM " . PREFIX . "messages WHERE $where ORDER BY ephemeral DESC, id DESC LIMIT 200", $args);
$unread = Mail::unreadCount($me['id']);
$total  = (int)DB::val("SELECT COUNT(*) FROM " . PREFIX . "messages WHERE to_id=? AND is_deleted=0", [$me['id']]);
$lockCnt = (int)DB::val("SELECT COUNT(*) FROM " . PREFIX . "messages WHERE to_id=? AND deletable=0 AND is_deleted=0", [$me['id']]);
page_head('消息中心', 'mail');
?>
<div class="card">
  <div class="table-head">
    <div>
      <h3 style="margin:0 0 6px">消息中心
        <span class="tag gold">未读 <?= $unread ?></span>
        <span class="tag gray">共 <?= $total ?></span>
        <?php if ($lockCnt): ?><span class="tag">锁定不可删 <?= $lockCnt ?></span><?php endif; ?>
      </h3>
      <p class="muted" style="margin:0">系统提示、奖励通知与站内信；正文支持 Markdown。锁定消息不可删除，阅后即焚消息阅读后自动消失，到期消息将被自动清理。</p>
    </div>
    <div class="toolbar">
      <a class="btn <?= $filter === '' ? 'primary' : 'ghost' ?> sm" href="<?= BASE_URL ?>user/mail.php">全部</a>
      <a class="btn <?= $filter === 'system' ? 'primary' : 'ghost' ?> sm" href="<?= BASE_URL ?>user/mail.php?type=system">系统</a>
      <a class="btn <?= $filter === 'reward' ? 'primary' : 'ghost' ?> sm" href="<?= BASE_URL ?>user/mail.php?type=reward">奖励</a>
      <a class="btn <?= $filter === 'tutorial' ? 'primary' : 'ghost' ?> sm" href="<?= BASE_URL ?>user/mail.php?type=tutorial">教程</a>
      <form method="post" class="inline"><input type="hidden" name="csrf" value="<?= e(token()) ?>"><input type="hidden" name="act" value="read_all"><button class="btn ghost sm" type="submit">全部已读</button></form>
      <form method="post" class="inline" data-confirm="删除所有可删除的已读消息？"><input type="hidden" name="csrf" value="<?= e(token()) ?>"><input type="hidden" name="act" value="del_read"><button class="btn ghost sm" type="submit">删除已读</button></form>
      <form method="post" class="inline" data-confirm="清空全部可删除消息（系统锁定消息保留）？"><input type="hidden" name="csrf" value="<?= e(token()) ?>"><input type="hidden" name="act" value="del_all"><button class="btn danger sm" type="submit">清空可删</button></form>
    </div>
  </div>

  <?php if (!$list): ?>
    <p class="muted" style="padding:18px 0">暂无消息。注册后会自动收到新手教程。</p>
  <?php else: ?>
    <div class="mail-list">
      <?php foreach ($list as $m): ?>
        <div class="mail-row <?= (int)$m['is_read'] === 0 ? 'unread' : '' ?>">
          <a class="mail-link" href="<?= BASE_URL ?>user/mail_view.php?id=<?= (int)$m['id'] ?>">
            <div class="mail-ico <?= e($m['type']) ?>"><?= $m['type'] === 'reward' ? '¥' : ($m['type'] === 'tutorial' ? '教' : '信') ?></div>
            <div class="mail-main">
              <div class="mail-title">
                <?php if ((int)$m['is_read'] === 0): ?><i class="dot"></i><?php endif; ?>
                <?= e($m['title']) ?>
                <?php if ((int)($m['ephemeral'] ?? 0) === 1): ?><span class="tag">阅后即焚</span><?php endif; ?>
                <?php if ((int)($m['deletable'] ?? 1) === 0): ?><span class="tag gray">锁定</span><?php endif; ?>
              </div>
              <div class="mail-sub">
                <?= e(mb_substr(strip_tags($m['body'] ?? ''), 0, 60)) ?>
                <?php if (!empty($m['expires_at'])): ?>
                  <span class="muted">· 至 <?= date('m-d H:i', (int)$m['expires_at']) ?> 过期</span>
                <?php endif; ?>
              </div>
            </div>
          </a>
          <div class="mail-side">
            <div class="mail-time"><?= date('m-d H:i', (int)$m['created_at']) ?></div>
            <?php if ((int)($m['deletable'] ?? 1) === 1): ?>
              <form method="post" class="inline" data-confirm="删除这条消息？">
                <input type="hidden" name="csrf" value="<?= e(token()) ?>">
                <input type="hidden" name="act" value="del">
                <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                <button class="mini danger" type="submit">删除</button>
              </form>
            <?php else: ?>
              <span class="mini muted">不可删</span>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php page_foot(); ?>
