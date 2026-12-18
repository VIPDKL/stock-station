<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
Auth::requireAdmin();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$a = $id ? DB::row("SELECT * FROM " . PREFIX . "announcements WHERE id=?", [$id]) : null;

if (is_post()) {
    verify_csrf();
    $title = trim((string)input_post('title', ''));
    $body  = trim((string)($_POST['body'] ?? ''));
    $pub   = isset($_POST['published']) ? 1 : 0;
    $atype = (string)input_post('atype', 'notice');
    if (!in_array($atype, ['notice', 'banner', 'popup', 'modal'], true)) $atype = 'notice';
    $width = max(0, (int)input_post('width', 0));
    $height = max(0, (int)input_post('height', 0));
    $ratio = trim((string)input_post('ratio', ''));
    $pinned = isset($_POST['pinned']) ? 1 : 0;
    $startRaw = trim((string)input_post('start_at', ''));
    $endRaw = trim((string)input_post('end_at', ''));
    $startAt = $startRaw !== '' ? (int)strtotime($startRaw) : 0;
    $endAt = $endRaw !== '' ? (int)strtotime($endRaw) : 0;

    if ($title === '' || $body === '') {
        flash('danger', '标题与内容不能为空');
        redirect('announcement_edit.php?id=' . $id);
    }
    if ($a) {
        DB::q("UPDATE " . PREFIX . "announcements SET title=?,body=?,body_format='md',is_published=?,atype=?,width=?,height=?,ratio=?,pinned=?,start_at=?,end_at=?,updated_at=? WHERE id=?",
            [$title, $body, $pub, $atype, $width, $height, $ratio, $pinned, $startAt, $endAt, time(), $id]);
    } else {
        DB::insert("INSERT INTO " . PREFIX . "announcements
            (title,body,body_format,is_published,atype,width,height,ratio,pinned,start_at,end_at,created_at,updated_at)
            VALUES (?,?,'md',?,?,?,?,?,?,?,?,?,?)",
            [$title, $body, $pub, $atype, $width, $height, $ratio, $pinned, $startAt, $endAt, time(), time()]);
    }
    Auth::log('admin_announce', '保存公告：' . $title);
    flash('success', '公告已保存');
    redirect('announcements.php');
}
admin_head($a ? '编辑公告' : '新建公告', '20');
?>
<div class="grid c2">
  <div class="card">
    <form method="post">
      <input type="hidden" name="csrf" value="<?= e(token()) ?>">
      <input type="hidden" name="id" value="<?= (int)$id ?>">
      <label>标题<input name="title" value="<?= e($a['title'] ?? '') ?>" required></label>
      <label>正文（支持 Markdown：## 标题 / **粗体** / - 列表 / | 表格 |）<textarea name="body" rows="10" required><?= e($a['body'] ?? '') ?></textarea></label>

      <div class="form-grid">
        <label>公告类型
          <select name="atype">
            <option value="notice" <?= ($a['atype'] ?? 'notice') === 'notice' ? 'selected' : '' ?>>普通文字（首页列表）</option>
            <option value="banner" <?= ($a['atype'] ?? '') === 'banner' ? 'selected' : '' ?>>横幅提示</option>
            <option value="popup" <?= ($a['atype'] ?? '') === 'popup' ? 'selected' : '' ?>>弹窗公告</option>
            <option value="modal" <?= ($a['atype'] ?? '') === 'modal' ? 'selected' : '' ?>>强制弹窗（modal）</option>
          </select>
        </label>
        <label>画面比例（自由填写，如 16:9 / 4:3）
          <input name="ratio" value="<?= e($a['ratio'] ?? '') ?>" placeholder="16:9">
        </label>
        <label>弹窗宽度 px（0=默认自适应）
          <input name="width" type="number" min="0" value="<?= (int)($a['width'] ?? 0) ?>">
        </label>
        <label>弹窗高度 px（0=自适应内容）
          <input name="height" type="number" min="0" value="<?= (int)($a['height'] ?? 0) ?>">
        </label>
        <label>开始展示时间（留空=立即）
          <input name="start_at" type="datetime-local" value="<?= (int)($a['start_at'] ?? 0) > 0 ? date('Y-m-d\TH:i', (int)$a['start_at']) : '' ?>">
        </label>
        <label>结束展示时间（留空=长期）
          <input name="end_at" type="datetime-local" value="<?= (int)($a['end_at'] ?? 0) > 0 ? date('Y-m-d\TH:i', (int)$a['end_at']) : '' ?>">
        </label>
      </div>
      <label class="chk-line"><input type="checkbox" name="pinned" style="width:auto" <?= (int)($a['pinned'] ?? 0) === 1 ? 'checked' : '' ?>> 置顶显示</label>
      <label class="chk-line"><input type="checkbox" name="published" style="width:auto" <?= !$a || (int)$a['is_published'] === 1 ? 'checked' : '' ?>> 发布到首页</label>

      <div class="toolbar" style="margin-top:14px">
        <button class="btn primary" type="submit">保存公告</button>
        <a class="btn ghost" href="announcements.php">返回列表</a>
      </div>
    </form>
  </div>

  <div class="card">
    <h3>实时预览</h3>
    <p class="muted">正文按 Markdown 渲染，弹窗类型会在首页以圆角弹窗形式出现。</p>
    <div class="ann-modal-card" style="max-width:100%;max-height:420px;border:1px solid var(--line);box-shadow:none">
      <div class="ann-modal-head"><b><?= e($a['title'] ?? '公告标题示例') ?></b><span class="ann-close">×</span></div>
      <div class="ann-modal-body md-body" style="max-height:340px;overflow:auto">
        <?= Mail::render($a['body'] ?? "## 示例公告\n\n- 支持 **Markdown**\n- 支持列表与表格") ?>
      </div>
    </div>
  </div>
</div>
<?php admin_foot(); ?>
