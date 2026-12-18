<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
Auth::requireAdmin();
$me = Auth::me();

if (is_post()) {
    verify_csrf();
    $act = (string)input_post('act', '');
    $id = (int)input_post('id', 0);

    if ($act === 'save') {
        $title = mb_substr(trim((string)input_post('title', '')), 0, 40);
        $desc = mb_substr(trim((string)input_post('description', '')), 0, 250);
        $code = Market::code((string)input_post('code', '')) ?: '';
        $sort = safe_int(input_post('sort', 0), 0, 9999);
        $pub = input_post('is_published', '1') === '1' ? 1 : 0;
        if ($title === '') {
            flash('danger', '话题名称不能为空');
        } elseif ($id > 0 && DB::row("SELECT id FROM " . PREFIX . "comment_topics WHERE id=?", [$id])) {
            DB::q("UPDATE " . PREFIX . "comment_topics SET title=?, description=?, code=?, sort=?, is_published=?, updated_at=? WHERE id=?",
                [$title, $desc, $code, $sort, $pub, time(), $id]);
            Auth::log('topic_edit', '编辑话题 #' . $id . ' ' . $title);
            sys_log('topic_edit', '管理员编辑交流话题 #' . $id . ' ' . $title, (int)$me['id']);
            flash('success', '话题已更新');
        } else {
            DB::insert("INSERT INTO " . PREFIX . "comment_topics (title,description,code,sort,is_published,created_at,updated_at) VALUES (?,?,?,?,?,?,?)",
                [$title, $desc, $code, $sort, $pub, time(), time()]);
            Auth::log('topic_add', '新增话题 ' . $title);
            sys_log('topic_add', '管理员新增交流话题 ' . $title, (int)$me['id']);
            flash('success', '话题已创建');
        }
    } elseif ($act === 'toggle') {
        DB::q("UPDATE " . PREFIX . "comment_topics SET is_published=1-is_published WHERE id=?", [$id]);
        flash('success', '显示状态已切换');
    } elseif ($act === 'delete') {
        DB::q("DELETE FROM " . PREFIX . "comment_topics WHERE id=?", [$id]);
        DB::q("UPDATE " . PREFIX . "comments SET topic_id=0 WHERE topic_id=?", [$id]);
        Auth::log('topic_del', '删除话题 #' . $id);
        sys_log('topic_del', '管理员删除交流话题 #' . $id, (int)$me['id']);
        flash('warning', '话题已删除（其中发言保留为未归类）');
    }
    redirect(BASE_URL . 'admin/topics.php');
}

$list = DB::all("SELECT t.*, (SELECT COUNT(*) FROM " . PREFIX . "comments c WHERE c.topic_id=t.id) AS cnt
    FROM " . PREFIX . "comment_topics t ORDER BY t.sort ASC, t.id ASC");
admin_head('交流话题管理', '22');
?>
<div class="card">
  <div class="table-head">
    <div><h3 style="margin:0 0 6px">板块话题管理</h3>
      <p class="muted" style="margin:0">管理员可在交流大厅开设分类板块；绑定股票代码后仅在该股评论区出现，留空为全局话题。</p></div>
  </div>
  <div class="tbl-wrap"><table class="tbl" style="min-width:860px">
    <thead><tr><th>ID</th><th>话题</th><th>说明</th><th>绑定股票</th><th class="num">发言数</th><th class="num">排序</th><th>状态</th><th class="ops">操作</th></tr></thead>
    <tbody>
    <?php if (!$list): ?><tr><td colspan="8" class="empty">暂无话题，可在下方新增。</td></tr><?php endif; ?>
    <?php foreach ($list as $t): ?>
      <tr>
        <td><?= (int)$t['id'] ?></td>
        <td><b><?= e($t['title']) ?></b></td>
        <td class="muted" style="max-width:260px"><?= e($t['description'] ?: '—') ?></td>
        <td class="mono"><?= e($t['code'] ?: '全局') ?></td>
        <td class="num"><?= (int)$t['cnt'] ?></td>
        <td class="num"><?= (int)$t['sort'] ?></td>
        <td><?= (int)$t['is_published'] ? '<span class="tag ok">显示</span>' : '<span class="tag gray">隐藏</span>' ?></td>
        <td class="ops">
          <form method="post" class="inline">
            <input type="hidden" name="csrf" value="<?= e(token()) ?>"><input type="hidden" name="act" value="toggle"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
            <button class="mini" type="submit"><?= (int)$t['is_published'] ? '隐藏' : '发布' ?></button>
          </form>
          <form method="post" class="inline" data-confirm="删除该话题？发言会保留为未归类。">
            <input type="hidden" name="csrf" value="<?= e(token()) ?>"><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
            <button class="mini danger" type="submit">删除</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>

<div class="card" style="margin-top:16px">
  <h3>新增 / 编辑话题（ID 留空为新增）</h3>
  <form method="post" class="form-grid">
    <input type="hidden" name="csrf" value="<?= e(token()) ?>">
    <input type="hidden" name="act" value="save">
    <label>话题名称<input name="title" maxlength="40" required placeholder="如 大盘闲聊 / 港股讨论 / 新手问答"></label>
    <label>绑定股票代码（留空=全局）<input name="code" placeholder="sh600519，可留空"></label>
    <label class="row-check"><input type="checkbox" name="is_published" value="1" checked> 发布到前台</label>
    <label class="row-check">排序<input name="sort" type="number" min="0" value="0"></label>
    <label style="grid-column:1/-1">话题说明<textarea name="description" rows="2" maxlength="250" placeholder="可选，展示在话题标题下方"></textarea></label>
    <button class="btn primary" type="submit">保存话题</button>
  </form>
</div>
<?php admin_foot(); ?>
