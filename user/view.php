<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';

$id = (int)($_GET['id'] ?? 0);
$uid = trim((string)($_GET['uid'] ?? ''));
if ($uid !== '') {
    $u = DB::row("SELECT * FROM " . PREFIX . "users WHERE uid = ?", [$uid]);
} else {
    $u = DB::row("SELECT * FROM " . PREFIX . "users WHERE id = ?", [$id]);
}
$me = Auth::me();

if (!$u) {
    error_page(404, '找不到该用户主页');
}
$isMe = $me && (int)$me['id'] === (int)$u['id'];

// 邮箱脱敏展示
$maskedEmail = '';
if ($u['email'] && (int)($u['show_email'] ?? 1) === 1) {
    [$name, $dom] = explode('@', $u['email'], 2);
    $maskedEmail = mb_substr($name, 0, 1) . '***@' . mb_substr($dom, 0, 2) . '***';
}
$genderMap = ['male' => '男', 'female' => '女', 'secret' => '保密'];
$regCount = (int)DB::val("SELECT COUNT(*) FROM " . PREFIX . "orders WHERE user_id=?", [(int)$u['id']]);
page_head(($u['nickname'] ?: $u['username']) . ' 的主页', 'rank');
?>
<div class="profile-wrap" style="max-width:860px;margin:0 auto">
  <div class="card profile-card">
    <div class="profile-head">
      <div class="profile-avatar"><?= e(mb_substr($u['nickname'] ?: $u['username'], 0, 1)) ?></div>
      <div class="profile-id">
        <h2 style="margin:0 0 4px"><?= e($u['nickname'] ?: $u['username']) ?>
          <?php if ((int)$u['role'] >= 1): ?><span class="badge">管理</span><?php endif; ?>
          <em class="lv-tag">L<?= (int)$u['level'] ?> · <?= e(Level::name((int)$u['level'])) ?></em>
        </h2>
        <div class="muted mono">@<?= e($u['username']) ?> · UID <?= e($u['uid'] ?: str_pad((string)$u['id'], 16, '0', STR_PAD_LEFT)) ?></div>
        <?php if ($isMe): ?>
          <div class="qty-quick" style="margin-top:10px">
            <a class="btn ghost sm" href="<?= BASE_URL ?>user/profile.php">编辑个人资料</a>
            <button class="btn ghost sm" type="button" onclick="copyHome()">复制主页链接</button>
          </div>
        <?php endif; ?>
      </div>
    </div>
    <div class="kv-list" style="margin-top:16px">
      <div><span>称号</span><b><?= e($u['title'] ?: '—') ?></b></div>
      <div><span>性别</span><b><?= e($genderMap[$u['gender']] ?? '保密') ?></b></div>
      <div><span>邮箱</span><b><?= $maskedEmail !== '' ? e($maskedEmail) : '未公开' ?></b></div>
      <div><span>注册时间</span><b><?= ts_to_date($u['created_at']) ?></b></div>
      <div><span>历史成交笔数</span><b><?= $regCount ?> 笔</b></div>
      <div><span>账号状态</span><b><?= (int)$u['status'] === 1 ? '<span class="up">正常</span>' : ((int)$u['status'] === 2 ? '<span class="muted">已冻结</span>' : '<span class="down">已封禁</span>') ?></b></div>
    </div>
    <?php if (trim((string)$u['intro']) !== ''): ?>
      <h3 style="margin-top:18px">个人简介</h3>
      <div class="md-body"><p><?= nl2br(e($u['intro'])) ?></p></div>
    <?php elseif ($isMe): ?>
      <p class="muted" style="margin-top:14px">还没有写简介，<a href="<?= BASE_URL ?>user/profile.php">去填写一段自我介绍</a>。</p>
    <?php endif; ?>
  </div>

  <div class="card" style="margin-top:14px">
    <h3 style="margin-top:0">公开动态</h3>
    <p class="muted">该页面只展示公开资料与等级信息；账户余额、持仓与流水属于隐私，不对他人公开。
      <a href="<?= BASE_URL ?>discuss.php">前往股民交流大厅 →</a></p>
  </div>
</div>
<script>
function copyHome(){
  var url = location.href;
  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(url).then(function(){ alert('主页链接已复制：' + url); });
  } else {
    var ta=document.createElement('textarea'); ta.value=url; document.body.appendChild(ta);
    ta.select(); try{document.execCommand('copy');}catch(e){} document.body.removeChild(ta);
    alert('主页链接：' + url);
  }
}
</script>
<?php page_foot(); ?>
