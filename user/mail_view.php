<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
Auth::requireLogin();
$me = Auth::me();
$id = (int)($_GET['id'] ?? 0);
$m = DB::row("SELECT * FROM " . PREFIX . "messages WHERE id = ? AND to_id = ? AND is_deleted = 0", [$id, $me['id']]);
if (!$m) {
    header('Location: ' . BASE_URL . 'user/mail.php');
    exit;
}
// 阅后即焚：阅读即软删除，不保留在列表
if ((int)($m['ephemeral'] ?? 0) === 1) {
    DB::q("UPDATE " . PREFIX . "messages SET is_read = 1, is_deleted = 1 WHERE id = ?", [$id]);
    flash('warning', '该临时消息已阅后即焚，自动删除');
    header('Location: ' . BASE_URL . 'user/mail.php');
    exit;
}
if (!(int)$m['is_read']) {
    DB::q("UPDATE " . PREFIX . "messages SET is_read = 1 WHERE id = ?", [$id]);
}
page_head($m['title'], 'mail');
?>
<div class="card mail-detail">
  <div class="mail-detail-head">
    <a class="btn ghost sm" href="<?= BASE_URL ?>user/mail.php">← 返回消息列表</a>
    <span class="badge"><?= e($m['type'] === 'reward' ? '奖励' : ($m['type'] === 'tutorial' ? '教程' : '系统')) ?></span>
    <?php if ((int)($m['deletable'] ?? 1) === 0): ?><span class="tag gray">系统锁定 · 不可删除</span><?php endif; ?>
    <?php if (!empty($m['expires_at'])): ?><span class="tag">到期 <?= date('Y-m-d H:i', (int)$m['expires_at']) ?> 自动删除</span><?php endif; ?>
  </div>
  <h2 class="mail-detail-title"><?= e($m['title']) ?></h2>
  <div class="muted" style="margin-bottom:14px"><?= date('Y-m-d H:i', (int)$m['created_at']) ?><?= (float)$m['amount'] > 0 ? ' · 涉及金额 ' . money($m['amount']) : '' ?></div>
  <div class="md-body">
    <?= Mail::render($m['body'] ?? '') ?>
  </div>
  <?php if ((float)$m['amount'] > 0): ?>
    <div class="flash flash-success" style="margin-top:16px">本消息附带资金变动：<b><?= money($m['amount']) ?></b>（已计入账户余额，可在资金流水查看）</div>
  <?php endif; ?>
  <?php if ((int)($m['deletable'] ?? 1) === 1): ?>
  <form method="post" action="<?= BASE_URL ?>user/mail.php" class="inline" data-confirm="删除这条消息？">
    <input type="hidden" name="csrf" value="<?= e(token()) ?>">
    <input type="hidden" name="act" value="del">
    <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
    <button class="btn ghost sm" type="submit" style="margin-top:14px">删除消息</button>
  </form>
  <?php endif; ?>
</div>
<?php page_foot(); ?>
