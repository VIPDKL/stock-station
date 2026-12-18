<?php
defined('APP_RUN') or exit('No direct access');

/** 板块话题列表（已发布） */
function topic_list($code = '')
{
    if ($code !== '') {
        return DB::all("SELECT * FROM " . PREFIX . "comment_topics WHERE is_published=1 AND code=? ORDER BY sort,id", [$code]);
    }
    return DB::all("SELECT * FROM " . PREFIX . "comment_topics WHERE is_published=1 ORDER BY sort,id");
}

/** 社区交流 / 个股评论：纯文本（转义 + 换行），支持板块话题、楼中楼回复、点赞 / 倒赞 */
function discuss_handle($code = '')
{
    if (!is_post()) return;
    verify_csrf();
    $me = Auth::me();
    $act = (string)input_post('act', '');
    $back = BASE_URL . ($code !== '' ? 'stock/detail.php?code=' . urlencode($code) : 'discuss.php');

    if ($act === 'post' && $me) {
        $content = trim((string)input_post('content', ''));
        $topicId = (int)input_post('topic_id', 0);
        $parentId = (int)input_post('parent_id', 0);
        if ($content === '' || mb_strlen($content) > 500) {
            flash('danger', '发言需为 1-500 字');
            redirect($back);
        }
        // 回复必须指向同区已存在的评论
        if ($parentId > 0) {
            $parent = DB::row("SELECT id, code, topic_id FROM " . PREFIX . "comments WHERE id=?", [$parentId]);
            if (!$parent || $parent['code'] !== $code) {
                flash('danger', '回复的内容不存在或不属于本讨论区');
                redirect($back);
            }
            $topicId = (int)$parent['topic_id'];
        }
        DB::insert("INSERT INTO " . PREFIX . "comments (user_id,code,topic_id,parent_id,content,created_at) VALUES (?,?,?,?,?,?)",
            [(int)$me['id'], $code, $topicId, $parentId, mb_substr($content, 0, 500), time()]);
        Auth::log('discuss_post', ($parentId > 0 ? '回复' : '发表') . '交流：' . mb_substr($content, 0, 40));
        sys_log('discuss_post', ($parentId > 0 ? '回复评论 #' . $parentId : '发表交流') . ' code=' . $code, (int)$me['id']);
        flash('success', $parentId > 0 ? '回复已发布' : '发言已发布');
        redirect($back);
    }

    if ($act === 'vote' && $me) {
        $cid = (int)input_post('id', 0);
        $vote = (int)input_post('vote', 1);
        $vote = $vote > 0 ? 1 : -1;
        $row = DB::row("SELECT id FROM " . PREFIX . "comments WHERE id=?", [$cid]);
        if ($row) {
            $old = DB::row("SELECT vote FROM " . PREFIX . "comment_votes WHERE comment_id=? AND user_id=?", [$cid, (int)$me['id']]);
            if (!$old) {
                DB::insert("INSERT INTO " . PREFIX . "comment_votes (comment_id,user_id,vote,created_at) VALUES (?,?,?,?)",
                    [$cid, (int)$me['id'], $vote, time()]);
                DB::q("UPDATE " . PREFIX . "comments SET " . ($vote > 0 ? "like_count=like_count+1" : "dislike_count=dislike_count+1") . " WHERE id=?", [$cid]);
            } elseif ((int)$old['vote'] === $vote) {
                // 重复投同向票 = 取消
                DB::q("DELETE FROM " . PREFIX . "comment_votes WHERE comment_id=? AND user_id=?", [$cid, (int)$me['id']]);
                DB::q("UPDATE " . PREFIX . "comments SET " . ($vote > 0 ? "like_count=GREATEST(like_count-1,0)" : "dislike_count=GREATEST(dislike_count-1,0)") . " WHERE id=?", [$cid]);
            } else {
                DB::q("UPDATE " . PREFIX . "comment_votes SET vote=? WHERE comment_id=? AND user_id=?", [$vote, $cid, (int)$me['id']]);
                DB::q("UPDATE " . PREFIX . "comments SET like_count=GREATEST(like_count-1,0), dislike_count=GREATEST(dislike_count-1,0) WHERE id=?", [$cid]);
                DB::q("UPDATE " . PREFIX . "comments SET " . ($vote > 0 ? "like_count=like_count+1" : "dislike_count=dislike_count+1") . " WHERE id=?", [$cid]);
            }
        }
        redirect($back);
    }

    if ($act === 'del' && $me && (int)$me['role'] >= 1) {
        $cid = (int)input_post('id', 0);
        DB::q("DELETE FROM " . PREFIX . "comment_votes WHERE comment_id=?", [$cid]);
        DB::q("DELETE FROM " . PREFIX . "comments WHERE id=? OR parent_id=?", [$cid, $cid]);
        Auth::log('discuss_del', '删除交流 #' . $cid);
        sys_log('discuss_del', '管理员删除评论 #' . $cid, (int)$me['id']);
        flash('warning', '已删除该条发言及其回复');
        redirect($back);
    }
}

function discuss_html($code = '', $topicId = 0)
{
    $me = Auth::me();
    $meId = (int)($me['id'] ?? 0);
    $where = "c.parent_id=0";
    $args = [];
    if ($code !== '') { $where .= ' AND c.code=?'; $args[] = $code; }
    if ($topicId > 0) { $where .= ' AND c.topic_id=?'; $args[] = $topicId; }
    $rows = DB::all("SELECT c.*, u.username, u.level, u.role, u.gender,
        (SELECT vote FROM " . PREFIX . "comment_votes v WHERE v.comment_id=c.id AND v.user_id=?) AS my_vote
        FROM " . PREFIX . "comments c
        JOIN " . PREFIX . "users u ON u.id=c.user_id
        WHERE $where ORDER BY c.id DESC LIMIT 50", array_merge([$meId], $args));

    // 回复：取这些主帖下的全部子回复
    $parentIds = array_column($rows, 'id');
    $replies = [];
    if ($parentIds) {
        $in = implode(',', array_map('intval', $parentIds));
        $rrows = DB::all("SELECT c.*, u.username, u.level, u.role,
            (SELECT vote FROM " . PREFIX . "comment_votes v WHERE v.comment_id=c.id AND v.user_id=?) AS my_vote
            FROM " . PREFIX . "comments c
            JOIN " . PREFIX . "users u ON u.id=c.user_id
            WHERE c.parent_id IN ($in) ORDER BY c.id ASC", [$meId]);
        foreach ($rrows as $r) { $replies[(int)$r['parent_id']][] = $r; }
    }

    $topics = $code === '' ? topic_list('') : [];
    $head = $code !== '' ? '本股交流区' : '股民交流大厅';
    ob_start();
    ?>
<div class="card discuss-box">
  <h3 style="margin-top:0"><?= e($head) ?> <span class="muted" style="font-weight:400;font-size:13px">纯文本发言 · 可回复 · 可点赞 / 倒赞 · 禁止违规与荐股承诺</span></h3>

  <?php if ($code === '' && $topics): ?>
    <div class="discuss-topics">
      <a class="mkt-tab <?= $topicId === 0 ? 'on' : '' ?>" href="<?= BASE_URL ?>discuss.php">全部话题</a>
      <?php foreach ($topics as $t): ?>
        <a class="mkt-tab <?= $topicId === (int)$t['id'] ? 'on' : '' ?>"
           href="<?= BASE_URL ?>discuss.php?topic=<?= (int)$t['id'] ?>"><?= e($t['title']) ?></a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if ($me): ?>
    <form method="post" action="">
      <input type="hidden" name="csrf" value="<?= e(token()) ?>">
      <input type="hidden" name="act" value="post">
      <input type="hidden" name="code" value="<?= e($code) ?>">
      <?php if ($topicId > 0): ?><input type="hidden" name="topic_id" value="<?= (int)$topicId ?>"><?php endif; ?>
      <textarea name="content" rows="2" maxlength="500" required placeholder="说点行情看法 / 心得，1-500 字"></textarea>
      <div class="qty-quick" style="margin-top:8px">
        <button class="btn primary sm" type="submit">发布</button>
      </div>
    </form>
  <?php else: ?>
    <p class="muted">登录后即可发言交流，<a href="<?= BASE_URL ?>user/login.php">去登录</a>。</p>
  <?php endif; ?>

  <div class="discuss-list">
    <?php if (!$rows): ?><p class="muted" style="padding:10px 0">还没有发言，来抢沙发。</p><?php endif; ?>
    <?php foreach ($rows as $r): ?>
      <div class="discuss-item">
        <div class="discuss-head">
          <a class="discuss-user" href="<?= BASE_URL ?>user/view.php?id=<?= (int)$r['user_id'] ?>"><?= e($r['username']) ?></a>
          <?php if ((int)$r['role'] >= 1): ?><span class="badge">管理</span><?php else: ?><em class="lv-tag">L<?= (int)$r['level'] ?></em><?php endif; ?>
          <span class="discuss-time"><?= ts_to_date($r['created_at']) ?></span>
        </div>
        <div class="discuss-content"><?= nl2br(e($r['content'])) ?></div>
        <div class="discuss-actions">
          <form method="post" class="inline discuss-vote">
            <input type="hidden" name="csrf" value="<?= e(token()) ?>">
            <input type="hidden" name="act" value="vote"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="vote" value="1">
            <button class="mini <?= (int)$r['my_vote'] === 1 ? 'up' : 'ghost' ?>" type="submit">👍 <?= (int)$r['like_count'] ?></button>
          </form>
          <form method="post" class="inline discuss-vote">
            <input type="hidden" name="csrf" value="<?= e(token()) ?>">
            <input type="hidden" name="act" value="vote"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="vote" value="-1">
            <button class="mini <?= (int)$r['my_vote'] === -1 ? 'down' : 'ghost' ?>" type="submit">👎 <?= (int)$r['dislike_count'] ?></button>
          </form>
          <?php if ($me): ?>
            <button class="mini ghost" type="button" onclick="discussReply(<?= (int)$r['id'] ?>, '<?= e(addslashes($r['username'])) ?>')">回复</button>
          <?php endif; ?>
          <?php if ($me && (int)$me['role'] >= 1): ?>
            <form method="post" class="inline discuss-del" data-confirm="删除该条发言及其回复？">
              <input type="hidden" name="csrf" value="<?= e(token()) ?>">
              <input type="hidden" name="act" value="del"><input type="hidden" name="code" value="<?= e($code) ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button class="mini danger" type="submit">删</button>
            </form>
          <?php endif; ?>
        </div>

        <?php if (!empty($replies[(int)$r['id']])): ?>
          <div class="discuss-replies">
            <?php foreach ($replies[(int)$r['id']] as $rp): ?>
              <div class="discuss-reply">
                <div class="discuss-head">
                  <a class="discuss-user" href="<?= BASE_URL ?>user/view.php?id=<?= (int)$rp['user_id'] ?>"><?= e($rp['username']) ?></a>
                  <span class="muted">回复 <?= e($r['username']) ?></span>
                  <span class="discuss-time"><?= ts_to_date($rp['created_at']) ?></span>
                </div>
                <div class="discuss-content"><?= nl2br(e($rp['content'])) ?></div>
                <div class="discuss-actions">
                  <form method="post" class="inline discuss-vote">
                    <input type="hidden" name="csrf" value="<?= e(token()) ?>">
                    <input type="hidden" name="act" value="vote"><input type="hidden" name="id" value="<?= (int)$rp['id'] ?>"><input type="hidden" name="vote" value="1">
                    <button class="mini <?= (int)$rp['my_vote'] === 1 ? 'up' : 'ghost' ?>" type="submit">👍 <?= (int)$rp['like_count'] ?></button>
                  </form>
                  <form method="post" class="inline discuss-vote">
                    <input type="hidden" name="csrf" value="<?= e(token()) ?>">
                    <input type="hidden" name="act" value="vote"><input type="hidden" name="id" value="<?= (int)$rp['id'] ?>"><input type="hidden" name="vote" value="-1">
                    <button class="mini <?= (int)$rp['my_vote'] === -1 ? 'down' : 'ghost' ?>" type="submit">👎 <?= (int)$rp['dislike_count'] ?></button>
                  </form>
                  <?php if ($me): ?>
                    <button class="mini ghost" type="button" onclick="discussReply(<?= (int)$rp['id'] ?>, '<?= e(addslashes($rp['username'])) ?>')">回复</button>
                  <?php endif; ?>
                  <?php if ($me && (int)$me['role'] >= 1): ?>
                    <form method="post" class="inline discuss-del" data-confirm="删除该回复？">
                      <input type="hidden" name="csrf" value="<?= e(token()) ?>">
                      <input type="hidden" name="act" value="del"><input type="hidden" name="code" value="<?= e($code) ?>"><input type="hidden" name="id" value="<?= (int)$rp['id'] ?>">
                      <button class="mini danger" type="submit">删</button>
                    </form>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php if ($me): ?>
          <form method="post" class="discuss-reply-form" id="reply-<?= (int)$r['id'] ?>" style="display:none">
            <input type="hidden" name="csrf" value="<?= e(token()) ?>">
            <input type="hidden" name="act" value="post"><input type="hidden" name="code" value="<?= e($code) ?>">
            <input type="hidden" name="parent_id" value="<?= (int)$r['id'] ?>">
            <textarea name="content" rows="2" maxlength="500" required placeholder="回复 <?= e($r['username']) ?>："></textarea>
            <div class="qty-quick" style="margin-top:6px">
              <button class="btn primary sm" type="submit">回复</button>
              <button class="btn ghost sm" type="button" onclick="document.getElementById('reply-<?= (int)$r['id'] ?>').style.display='none'">取消</button>
            </div>
          </form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</div>
<script>
function discussReply(id, name) {
  var f = document.getElementById('reply-' + id);
  if (f) { f.style.display = 'block'; var t = f.querySelector('textarea'); if (t) { t.focus(); t.placeholder = '回复 ' + name + '：'; } }
}
</script>
    <?php
    return ob_get_clean();
}
