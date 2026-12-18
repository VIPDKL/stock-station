<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
Auth::requireAdmin();
$me = Auth::me();

function clear_quote_cache()
{
    $dir = DATA_DIR . '/cache';
    $n = 0;
    if (is_dir($dir)) {
        foreach (glob($dir . '/*.cache') as $f) {
            if (@unlink($f)) $n++;
        }
    }
    return $n;
}

if (is_post()) {
    verify_csrf();
    $act = (string)input_post('act', '');
    if ($act === 'add') {
        $raw = trim((string)input_post('code', ''));
        $code = Market::code($raw);
        $name = trim((string)input_post('name', ''));
        $market = (string)input_post('market', 'custom');
        $trend = (string)input_post('trend', 'flat');
        $price = (float)input_post('price', 0);
        if (!$code || $name === '') {
            flash('danger', '代码或名称不合法');
        } elseif (Market::stockRow($code)) {
            flash('warning', '该代码已存在');
        } else {
            DB::insert("INSERT INTO " . PREFIX . "stocks
                (code,name,market,seed,source,owner_id,manual_price,manual_pct,trend,is_active,is_deleted,updated_at)
                VALUES (?,?,?,0,'manual',0,?,0,?,1,0,?)",
                [$code, mb_substr($name, 0, 40), $market, $price, $trend, time()]);
            flash('success', '已创建股票 ' . $code . '（' . $name . '）');
        }
    } elseif ($act === 'edit') {
        $code = Market::code((string)input_post('code', ''));
        if ($code) {
            DB::q("UPDATE " . PREFIX . "stocks SET name = ?, market = ?, trend = ?, manual_price = ?, manual_pct = ?, updated_at = ? WHERE code = ?",
                [mb_substr(trim((string)input_post('name', '')), 0, 40), (string)input_post('market', 'custom'),
                 (string)input_post('trend', 'flat'), (float)input_post('price', 0), (float)input_post('pct', 0), time(), $code]);
            flash('success', '已更新 ' . $code);
        }
    } elseif ($act === 'manual') {
        $code = Market::code((string)input_post('code', ''));
        $price = (float)input_post('price', 0);
        $pct = (float)input_post('pct', 0);
        if ($code && $price > 0) {
            DB::q("UPDATE " . PREFIX . "stocks SET manual_price = ?, manual_pct = ?, updated_at = ? WHERE code = ?",
                [$price, $pct, time(), $code]);
            Auth::log('stock_manual', $code . ' 操盘价 ' . $price . ' 涨跌 ' . $pct . '%');
            flash('success', '已设置 ' . $code . ' 操盘价 ' . money($price) . '，涨跌幅 ' . $pct . '%');
        } else {
            flash('danger', '操盘价必须大于 0');
        }
    } elseif ($act === 'delete') {
        $code = Market::code((string)input_post('code', ''));
        DB::q("UPDATE " . PREFIX . "stocks SET is_deleted = 1, deleted_at = ? WHERE code = ?", [time(), $code]);
        Auth::log('stock_delete', $code);
        flash('warning', '已强制删除 ' . $code . '（可在“已删除”中恢复）');
    } elseif ($act === 'restore') {
        $code = Market::code((string)input_post('code', ''));
        DB::q("UPDATE " . PREFIX . "stocks SET is_deleted = 0, deleted_at = 0 WHERE code = ?", [$code]);
        Auth::log('stock_restore', $code);
        flash('success', '已恢复 ' . $code);
    } elseif ($act === 'reset') {
        $code = Market::code((string)input_post('code', ''));
        DB::q("UPDATE " . PREFIX . "stocks SET manual_price = 0, manual_pct = 0, trend = '', source = 'api', updated_at = ? WHERE code = ?", [time(), $code]);
        clear_quote_cache();
        Auth::log('stock_reset', $code);
        flash('success', '已重置 ' . $code . '：清除手动价并恢复 API 同步');
    } elseif ($act === 'sync') {
        $code = Market::code((string)input_post('code', ''));
        clear_quote_cache();
        DB::q("UPDATE " . PREFIX . "stocks SET updated_at = ? WHERE code = ?", [time(), $code]);
        Auth::log('stock_sync', $code);
        flash('success', '已同步 ' . $code . ' 的最新行情');
    } elseif ($act === 'approve') {
        $code = Market::code((string)input_post('code', ''));
        $r = DB::row("SELECT * FROM " . PREFIX . "stocks WHERE code=?", [$code]);
        if ($r && $r['approve_status'] === 'pending') {
            $owner = DB::row("SELECT id, username, cash FROM " . PREFIX . "users WHERE id=?", [(int)$r['applicant_id']]);
            $fee = (float)Setting::get('create_fee', '10000000');
            $dep = (float)Setting::get('stock_deposit', '1000000');
            $minDays = max(1, (int)Setting::get('min_lifetime_days', '30'));
            if (!$owner) {
                flash('danger', '申请人账户不存在');
            } elseif ((float)$owner['cash'] < $fee + $dep) {
                flash('danger', '申请人余额不足（需费用 ' . fmt_money($fee) . ' + 保证金 ' . fmt_money($dep) . '），请先让其充值/盈利后再批准');
            } else {
                DB::begin();
                try {
                    $cash = (float)$owner['cash'] - $fee - $dep;
                    DB::q("UPDATE " . PREFIX . "users SET cash=? WHERE id=?", [$cash, (int)$owner['id']]);
                    DB::insert("INSERT INTO " . PREFIX . "cashflows (user_id,type,amount,balance_after,remark,created_at) VALUES (?,?,?,?,?,?)",
                        [(int)$owner['id'], 'stock_deposit', -($fee + $dep), $cash, '创建自建股票 ' . $code . '：费用 ' . money($fee) . ' + 保证金 ' . money($dep), time()]);
                    $now = time();
                    DB::q("UPDATE " . PREFIX . "stocks SET approve_status='approved', owner_id=applicant_id, source='custom', is_active=1,
                        deposit=?, approved_at=?, end_at=?, history_price=manual_price, updated_at=? WHERE code=?",
                        [$dep, $now, $now + $minDays * 86400, $now, $code]);
                    DB::commit();
                    Mail::send((int)$owner['id'], '股票创建申请已通过',
                        "你申请的 **{$r['name']}（{$code}）** 已通过审批。已扣除创建费用 " . money($fee) . " 元与托管保证金 " . money($dep) . " 元；股票绑定你的余额账户，历史走势将固定不变，最短存续 {$minDays} 天。可在「我的 → 创建与操盘股票」中设置操盘价与走势模式。",
                        'system');
                    Auth::log('stock_approve', $code . ' 批准给 ' . $owner['username'] . '；扣费 ' . money($fee + $dep) . '（含保证金 ' . money($dep) . '）；到期时间 ' . date('Y-m-d', $now + $minDays * 86400));
                    sys_log('stock_approve', '批准自建股票 ' . $code . ' 拥有者=' . $owner['username'] . ' 扣费=' . money($fee + $dep) . ' 保证金=' . money($dep) . ' 最短存续=' . $minDays . '天', (int)$me['id']);
                    flash('success', '已批准 ' . $code . '，拥有者：' . $owner['username'] . '，已扣除费用与保证金');
                } catch (Throwable $ex) {
                    DB::rollback();
                    flash('danger', '批准失败：' . $ex->getMessage());
                }
            }
        }
    } elseif ($act === 'close') {
        $code = Market::code((string)input_post('code', ''));
        $r = DB::row("SELECT * FROM " . PREFIX . "stocks WHERE code=?", [$code]);
        if ($r && (int)$r['settled'] !== 1) {
            $minDays = max(1, (int)Setting::get('min_lifetime_days', '30'));
            $elapsed = (int)$r['approved_at'] > 0 ? time() - (int)$r['approved_at'] : 0;
            $underage = $elapsed < $minDays * 86400;
            // 资金去向：留空=原拥有者；否则按用户名解析
            $payToName = trim((string)input_post('pay_to', ''));
            $payTo = $payToName !== '' ? DB::row("SELECT id, username FROM " . PREFIX . "users WHERE username=? OR id=?", [$payToName, (int)$payToName]) : null;
            $payId = $payTo ? (int)$payTo['id'] : (int)$r['owner_id'];
            $payUser = $payTo ?: DB::row("SELECT id, username FROM " . PREFIX . "users WHERE id=?", [(int)$r['owner_id']]);
            $q = Market::quote($code);
            $price = max((float)$q['price'], 0.01);
            DB::begin();
            try {
                $holds = DB::all("SELECT h.*, u.username FROM " . PREFIX . "holdings h JOIN " . PREFIX . "users u ON u.id=h.user_id WHERE h.code=?", [$code]);
                $cleared = 0;
                foreach ($holds as $h) {
                    $gross = (float)$h['shares'] * $price;
                    DB::q("UPDATE " . PREFIX . "users SET cash=cash+? WHERE id=?", [$gross, (int)$h['user_id']]);
                    $u = DB::row("SELECT cash FROM " . PREFIX . "users WHERE id=?", [(int)$h['user_id']]);
                    DB::insert("INSERT INTO " . PREFIX . "cashflows (user_id,type,amount,balance_after,remark,created_at) VALUES (?,?,?,?,?,?)",
                        [(int)$h['user_id'], 'close_settle', $gross, (float)$u['cash'], '股票结市清算 ' . $code . '：' . (int)$h['shares'] . '股 @ ' . money($price), time()]);
                    DB::q("DELETE FROM " . PREFIX . "holdings WHERE user_id=? AND code=?", [(int)$h['user_id'], $code]);
                    $cleared++;
                }
                $dep = (float)$r['deposit'];
                if ($dep > 0 && $payId > 0) {
                    DB::q("UPDATE " . PREFIX . "users SET cash=cash+? WHERE id=?", [$dep, $payId]);
                    $pu = DB::row("SELECT cash FROM " . PREFIX . "users WHERE id=?", [$payId]);
                    DB::insert("INSERT INTO " . PREFIX . "cashflows (user_id,type,amount,balance_after,remark,created_at) VALUES (?,?,?,?,?,?)",
                        [$payId, 'stock_refund', $dep, (float)$pu['cash'], '股票 ' . $code . ' 托管保证金退还/结算', time()]);
                }
                DB::q("UPDATE " . PREFIX . "stocks SET is_closed=1, settled=1, end_at=?, updated_at=? WHERE code=?", [time(), time(), $code]);
                DB::commit();
                $note = $underage ? '（未满最短存续 ' . $minDays . ' 天，管理员强制结市）' : '';
                Auth::log('stock_close', $code . $note . '；清算持仓 ' . $cleared . ' 人；保证金 ' . money($dep) . ' 结算至 ' . ($payUser['username'] ?? ('#' . $payId)));
                sys_log('stock_close', '强制结市 ' . $code . $note . ' 清算人数=' . $cleared . ' 保证金=' . money($dep) . ' 收款方=' . ($payUser['username'] ?? ('#' . $payId)) . ' 原价=' . money($price), (int)$me['id']);
                if ($payId > 0) {
                    Mail::send($payId, '股票已结市并完成结算',
                        "**{$r['name']}（{$code}）** 已结束交易。托管保证金 " . money($dep) . " 元已结算到你的账户；持有人已按现价 " . money($price) . " 全部清算兑现。", 'system');
                }
                flash('success', '已结市 ' . $code . '：清算 ' . $cleared . ' 名持有人，保证金结算至 ' . ($payUser['username'] ?? ('#' . $payId)));
            } catch (Throwable $ex) {
                DB::rollback();
                flash('danger', '结市失败：' . $ex->getMessage());
            }
        }
    } elseif ($act === 'transfer') {
        $code = Market::code((string)input_post('code', ''));
        $r = DB::row("SELECT * FROM " . PREFIX . "stocks WHERE code=?", [$code]);
        $newName = trim((string)input_post('new_owner', ''));
        $newUser = $newName !== '' ? DB::row("SELECT id, username FROM " . PREFIX . "users WHERE username=? OR id=?", [$newName, (int)$newName]) : null;
        if (!$r) {
            flash('danger', '股票不存在');
        } elseif (!$newUser) {
            flash('danger', '新拥有者账户不存在（请填写用户名或用户 ID）');
        } else {
            $old = DB::row("SELECT id, username FROM " . PREFIX . "users WHERE id=?", [(int)$r['owner_id']]);
            DB::q("UPDATE " . PREFIX . "stocks SET owner_id=?, updated_at=? WHERE code=?", [(int)$newUser['id'], time(), $code]);
            Auth::log('stock_transfer', $code . ' 所有权转移：' . ($old['username'] ?? ('#' . (int)$r['owner_id'])) . ' → ' . $newUser['username']);
            sys_log('stock_transfer', '管理员变更股票 ' . $code . ' 所有权：旧=' . ($old['username'] ?? ('#' . (int)$r['owner_id'])) . ' 新=' . $newUser['username'] . '；后续结算资金归新拥有者', (int)$me['id']);
            Mail::send((int)$newUser['id'], '你已成为股票拥有者',
                "**{$r['name']}（{$code}）** 的所有权已变更到你的账户，后续股票结算资金将归属于你。", 'system');
            flash('success', '所有权已转移至 ' . $newUser['username']);
        }
    } elseif ($act === 'reject') {
        $code = Market::code((string)input_post('code', ''));
        $reason = trim((string)input_post('reason', '不符合建站规范'));
        $r = DB::row("SELECT applicant_id,title FROM " . PREFIX . "stocks WHERE code=?", [$code]);
        DB::q("UPDATE " . PREFIX . "stocks SET approve_status='rejected', apply_reason=? WHERE code=?", [$reason, $code]);
        if ($r && (int)$r['applicant_id'] > 0) {
            Mail::send((int)$r['applicant_id'], '股票创建申请未通过',
                "你申请的股票 **{$code}** 未通过审批，原因：{$reason}。可修改代码与名称后重新提交。", 'system');
        }
        Auth::log('stock_reject', $code . ' 拒绝：' . $reason);
        flash('warning', '已拒绝 ' . $code);
    } elseif ($act === 'bulk_sync') {
        $codes = (array)($_POST['codes'] ?? []);
        $n = 0;
        foreach ($codes as $c) {
            $cc = Market::code((string)$c);
            if ($cc) { DB::q("UPDATE " . PREFIX . "stocks SET updated_at = ? WHERE code = ?", [time(), $cc]); $n++; }
        }
        clear_quote_cache();
        flash('success', '已选择性同步 ' . $n . ' 只股票');
    } elseif ($act === 'sync_all') {
        $n = clear_quote_cache();
        DB::q("UPDATE " . PREFIX . "stocks SET updated_at = ?", [time()]);
        flash('success', '已清空行情缓存（' . $n . ' 个文件）并刷新全部报价');
    } elseif ($act === 'toggle_sync') {
        $v = Setting::get('sync_enabled', '1') === '1' ? '0' : '1';
        Setting::set('sync_enabled', $v);
        flash($v === '1' ? 'success' : 'warning', $v === '1' ? '已恢复外部行情同步' : '已停止外部行情同步：价格将按自主操盘价/本地模拟更新，不再请求外部接口');
    }
    redirect(BASE_URL . 'admin/stocks.php?tab=' . urlencode((string)input_post('tab', 'active')));
}

$tab = (string)($_GET['tab'] ?? 'active');
$kw = trim((string)($_GET['q'] ?? ''));
if ($tab === 'deleted') {
    $where = 'is_deleted = 1';
} elseif ($tab === 'pending') {
    $where = "approve_status = 'pending' AND is_deleted = 0";
} else {
    $where = "is_deleted = 0 AND approve_status = 'approved'";
}
$args = [];
if ($kw !== '') {
    $where .= ' AND (code LIKE ? OR name LIKE ?)';
    $args = ['%' . $kw . '%', '%' . $kw . '%'];
}
if ($tab === 'pending') {
    $rows = DB::all("SELECT s.*, u.username AS applicant_name FROM " . PREFIX . "stocks s
        LEFT JOIN " . PREFIX . "users u ON u.id=s.applicant_id
        WHERE $where ORDER BY s.updated_at DESC, s.code ASC LIMIT 200", $args);
} else {
    $rows = DB::all("SELECT s.*, u.username AS owner_name FROM " . PREFIX . "stocks s
        LEFT JOIN " . PREFIX . "users u ON u.id=s.owner_id
        WHERE $where ORDER BY s.updated_at DESC, s.code ASC LIMIT 400", $args);
}
$syncOn = Setting::get('sync_enabled', '1') === '1';
admin_head('股票与行情管理');
?>
<div class="card">
  <div class="table-head">
    <div>
      <h3 style="margin:0 0 6px">股票与行情管理</h3>
      <p class="muted" style="margin:0">外部行情同步：<b class="<?= $syncOn ? 'up' : 'down' ?>"><?= $syncOn ? '开启' : '已停止' ?></b> ·
        <?= $syncOn ? '价格来自公共行情接口' : '价格按自主操盘价/本地模拟更新，不再请求外部 API' ?></p>
    </div>
    <div class="toolbar">
      <form method="post" class="inline">
        <input type="hidden" name="csrf" value="<?= e(token()) ?>">
        <input type="hidden" name="act" value="toggle_sync">
        <button class="btn <?= $syncOn ? 'ghost' : 'primary' ?> sm" type="submit"><?= $syncOn ? '停止外部同步' : '恢复外部同步' ?></button>
      </form>
      <form method="post" class="inline" data-confirm="清空全部行情缓存并刷新报价？只删除缓存文件，不影响数据库。">
        <input type="hidden" name="csrf" value="<?= e(token()) ?>">
        <input type="hidden" name="act" value="sync_all">
        <button class="btn primary sm" type="submit">全部同步 / 更新行价</button>
      </form>
    </div>
  </div>

  <div class="mkt-tabs" style="margin:0 0 12px">
    <a class="mkt-tab <?= $tab === 'active' ? 'on' : '' ?>" href="<?= BASE_URL ?>admin/stocks.php?tab=active">在售品种</a>
    <a class="mkt-tab <?= $tab === 'pending' ? 'on' : '' ?>" href="<?= BASE_URL ?>admin/stocks.php?tab=pending">待审批申请</a>
    <a class="mkt-tab <?= $tab === 'deleted' ? 'on' : '' ?>" href="<?= BASE_URL ?>admin/stocks.php?tab=deleted">已删除（可恢复）</a>
    <form method="get" class="searchbar" style="margin:0;flex:1">
      <input type="hidden" name="tab" value="<?= e($tab) ?>">
      <input name="q" value="<?= e($kw) ?>" placeholder="代码或名称搜索">
      <button class="btn ghost sm" type="submit">搜索</button>
    </form>
  </div>

  <form method="post" id="bulk-form">
    <input type="hidden" name="csrf" value="<?= e(token()) ?>">
    <input type="hidden" name="act" value="bulk_sync">
  </form>
  <?php if ($tab === 'pending'): ?>
  <div class="tbl-wrap"><table class="tbl">
    <thead><tr><th>代码</th><th>名称</th><th>申请人</th><th>建议价/趋势</th><th>申请理由</th><th>操作</th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="6" class="empty">暂无待审批申请</td></tr><?php endif; ?>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td class="mono"><?= e($r['code']) ?></td>
        <td><b><?= e($r['name']) ?></b></td>
        <td><?= e($r['applicant_name'] ?? ('#' . (int)$r['applicant_id'])) ?></td>
        <td class="num"><?= money($r['manual_price']) ?> · <?= e($r['trend'] ?: '震荡') ?></td>
        <td class="muted" style="max-width:320px"><?= e($r['apply_reason'] ?: '—') ?></td>
        <td class="ops">
          <form method="post" class="inline" data-confirm="批准后该用户将成为拥有者并可操盘？">
            <input type="hidden" name="csrf" value="<?= e(token()) ?>">
            <input type="hidden" name="act" value="approve">
            <input type="hidden" name="code" value="<?= e($r['code']) ?>">
            <button class="mini" type="submit">批准</button>
          </form>
          <form method="post" class="inline" data-confirm="拒绝该申请并通知申请人？">
            <input type="hidden" name="csrf" value="<?= e(token()) ?>">
            <input type="hidden" name="act" value="reject">
            <input type="hidden" name="code" value="<?= e($r['code']) ?>">
            <input type="hidden" name="reason" value="代码或名称不符合建站规范，请修改后重试">
            <button class="mini danger" type="submit">拒绝</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php else: ?>
  <div class="tbl-wrap">
    <table class="tbl tbl-admin-stocks">
      <thead>
      <tr>
        <th style="width:34px"><input type="checkbox" id="chk-all" aria-label="全选"></th>
        <th>代码</th><th>名称</th><th>拥有者</th><th>市场</th><th>来源</th><th class="num">操盘价</th><th class="num">涨跌幅</th><th>模式</th><th>状态</th><th>到期</th><th>更新</th><th>操作</th>
      </tr>
      </thead>
      <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="13" class="muted" style="padding:22px">没有记录</td></tr>
      <?php else: foreach ($rows as $r): ?>
        <?php $modeMap = ['flat' => '平盘震荡', 'up' => '定向上涨', 'down' => '定向下跌', 'random' => '随机上下', 'manual' => '手动操盘']; ?>
        <tr>
          <td><input type="checkbox" name="codes[]" form="bulk-form" value="<?= e($r['code']) ?>" class="row-chk"></td>
          <td class="mono"><?= e($r['code']) ?></td>
          <td><b><?= e($r['name']) ?></b><?= (int)$r['owner_id'] ? ' <span class="badge">用户自建</span>' : '' ?></td>
          <td><?= e($r['owner_name'] ?? '—') ?></td>
          <td class="muted"><?= e(['a' => 'A股', 'hk' => '港股', 'us' => '美股', 'fx' => '外汇', 'ds' => '概念', 'custom' => '自定义'][$r['market']] ?? $r['market']) ?></td>
          <td class="muted"><?= $r['source'] === 'api' ? 'API' : ($r['source'] === 'manual' ? '手动' : '自定义') ?></td>
          <td class="num"><?= (float)$r['manual_price'] > 0 ? money($r['manual_price']) : '—' ?></td>
          <td class="num"><?= (float)$r['manual_pct'] != 0 ? pct($r['manual_pct']) : '—' ?></td>
          <td class="muted"><?= e($modeMap[$r['mode']] ?? ($r['mode'] ?: '平盘震荡')) ?></td>
          <td><?php if ((int)$r['is_closed'] === 1): ?><span class="muted">已结市</span><?php elseif ((int)$r['is_deleted'] === 1): ?><span class="down">已删除</span><?php elseif ((int)$r['is_active']): ?><span class="up">在售</span><?php else: ?><span class="muted">停用</span><?php endif; ?></td>
          <td class="muted"><?= (int)$r['end_at'] > 0 ? date('Y-m-d', (int)$r['end_at']) : '—' ?></td>
          <td class="muted"><?= $r['updated_at'] ? date('m-d H:i', (int)$r['updated_at']) : '—' ?></td>
          <td class="ops">
            <?php if ($tab === 'deleted'): ?>
              <form method="post" class="inline"><input type="hidden" name="csrf" value="<?= e(token()) ?>"><input type="hidden" name="act" value="restore"><input type="hidden" name="code" value="<?= e($r['code']) ?>"><button class="mini" type="submit">恢复</button></form>
            <?php else: ?>
              <button class="mini" type="button" onclick="openEdit('<?= e($r['code']) ?>','<?= e(addslashes($r['name'])) ?>','<?= e($r['market']) ?>','<?= e($r['trend']) ?>',<?= (float)$r['manual_price'] ?>)" >编辑</button>
              <form method="post" class="inline"><input type="hidden" name="csrf" value="<?= e(token()) ?>"><input type="hidden" name="act" value="sync"><input type="hidden" name="code" value="<?= e($r['code']) ?>"><button class="mini" type="submit">同步</button></form>
              <?php if ((int)$r['is_closed'] !== 1): ?>
                <button class="mini warn" type="button" onclick="openClose('<?= e($r['code']) ?>')">结市</button>
                <button class="mini" type="button" onclick="openTransfer('<?= e($r['code']) ?>')">转所有权</button>
              <?php endif; ?>
              <form method="post" class="inline" data-confirm="重置该股票？将清除手动操盘价并恢复 API 同步。"><input type="hidden" name="csrf" value="<?= e(token()) ?>"><input type="hidden" name="act" value="reset"><input type="hidden" name="code" value="<?= e($r['code']) ?>"><button class="mini" type="submit">重置</button></form>
              <form method="post" class="inline" data-confirm="强制删除该股票？用户将无法继续交易，数据保留可恢复。"><input type="hidden" name="csrf" value="<?= e(token()) ?>"><input type="hidden" name="act" value="delete"><input type="hidden" name="code" value="<?= e($r['code']) ?>"><button class="mini danger" type="submit">强制删除</button></form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
  <div class="toolbar" style="margin-top:12px">
    <button class="btn primary sm" type="submit" form="bulk-form">选择性同步（勾选项）</button>
    <span class="muted" style="font-size:12.5px">勾选后可只同步指定股票；“重置”会清掉该股票的手动操盘价。</span>
  </div>
</div>

<div class="grid c2" style="margin-top:16px">
  <div class="card">
    <h3>创建新股票代码</h3>
    <form method="post" class="form-grid">
      <input type="hidden" name="csrf" value="<?= e(token()) ?>">
      <input type="hidden" name="act" value="add">
      <label>代码<input name="code" placeholder="如 c0001 或 sh601999" required></label>
      <label>名称<input name="name" placeholder="如 DeepSeek 概念" required></label>
      <label>市场<select name="market">
        <option value="custom">自定义</option><option value="a">A股</option><option value="hk">港股</option><option value="us">美股</option><option value="fx">外汇</option><option value="ds">概念</option>
      </select></label>
      <label>初始价格<input name="price" type="number" step="0.01" min="0" value="10"></label>
      <label>趋势<select name="trend"><option value="up">上行</option><option value="flat" selected>震荡</option><option value="down">下行</option></select></label>
      <button class="btn primary" type="submit">创建股票</button>
    </form>
    <p class="muted" style="margin:10px 0 0;font-size:12.5px">创建后可在“编辑 / 操盘”随时改价与趋势；关闭外部同步后，价格完全按你设定的操盘价运行。</p>
  </div>

  <div class="card">
    <h3>自主操盘（微操盘）</h3>
    <form method="post" class="form-grid">
      <input type="hidden" name="csrf" value="<?= e(token()) ?>">
      <input type="hidden" name="act" value="manual">
      <label>股票代码<input name="code" placeholder="sh600519 / c0001" required></label>
      <label>操盘价<input name="price" type="number" step="0.01" min="0.01" required></label>
      <label>涨跌幅(%)<input name="pct" type="number" step="0.01" value="0"></label>
      <button class="btn primary" type="submit">设置操盘价</button>
    </form>
    <p class="muted" style="margin:10px 0 0;font-size:12.5px">设置后该代码立即按新价成交；涨跌幅可为负。停止外部同步后，所有品种都进入自主操盘模式。</p>
  </div>
</div>

<div class="ann-modal" id="edit-modal" style="display:none">
  <div class="ann-modal-card" style="max-width:560px">
    <div class="ann-modal-head"><b>编辑股票</b><button type="button" class="ann-close" onclick="closeEdit()">×</button></div>
    <form method="post" class="form-grid" style="padding:16px">
      <input type="hidden" name="csrf" value="<?= e(token()) ?>">
      <input type="hidden" name="act" value="edit">
      <label>代码<input name="code" id="e-code" readonly></label>
      <label>名称<input name="name" id="e-name"></label>
      <label>市场<select name="market" id="e-market">
        <option value="a">A股</option><option value="hk">港股</option><option value="us">美股</option><option value="fx">外汇</option><option value="ds">概念</option><option value="custom">自定义</option>
      </select></label>
      <label>趋势<select name="trend" id="e-trend"><option value="up">上行</option><option value="flat">震荡</option><option value="down">下行</option></select></label>
      <label>手动价<input name="price" id="e-price" type="number" step="0.01" min="0"></label>
      <label>涨跌幅(%)<input name="pct" id="e-pct" type="number" step="0.01"></label>
      <button class="btn primary" type="submit">保存</button>
    </form>
  </div>
</div>

<div class="ann-modal" id="close-modal" style="display:none">
  <div class="ann-modal-card" style="max-width:520px">
    <div class="ann-modal-head"><b>强制结市与结算</b><button type="button" class="ann-close" onclick="closeModal('close-modal')">×</button></div>
    <form method="post" class="form-grid" style="padding:16px" data-confirm="确认结束该股票交易并完成结算？持有人将按现价全部清算。">
      <input type="hidden" name="csrf" value="<?= e(token()) ?>">
      <input type="hidden" name="act" value="close">
      <input type="hidden" name="code" id="c-code">
      <label>资金去向（留空=原拥有者；填用户名或用户 ID）<input name="pay_to" placeholder="留空则结算给原拥有者"></label>
      <p class="muted" style="grid-column:1/-1;font-size:12.5px">结市后：全部持有人按现价清算兑现；托管保证金与结算结余转入指定账户；股票不可再交易。最短存续期不足时仍可由管理员强制结束，并在日志中标注。</p>
      <button class="btn danger" type="submit">确认结市结算</button>
    </form>
  </div>
</div>

<div class="ann-modal" id="transfer-modal" style="display:none">
  <div class="ann-modal-card" style="max-width:520px">
    <div class="ann-modal-head"><b>变更股票所有权</b><button type="button" class="ann-close" onclick="closeModal('transfer-modal')">×</button></div>
    <form method="post" class="form-grid" style="padding:16px">
      <input type="hidden" name="csrf" value="<?= e(token()) ?>">
      <input type="hidden" name="act" value="transfer">
      <input type="hidden" name="code" id="t-code">
      <label>新拥有者（用户名或用户 ID）<input name="new_owner" required placeholder="如 testuser1 或 12"></label>
      <p class="muted" style="grid-column:1/-1;font-size:12.5px">变更后股票余额绑定与后续结算资金归新拥有者；旧→新变更会写入操作日志与系统日志。</p>
      <button class="btn primary" type="submit">确认转移所有权</button>
    </form>
  </div>
</div>
<script>
function openEdit(code, name, market, trend, price) {
  document.getElementById('e-code').value = code;
  document.getElementById('e-name').value = name;
  document.getElementById('e-market').value = market;
  document.getElementById('e-trend').value = trend;
  document.getElementById('e-price').value = price || '';
  document.getElementById('e-pct').value = '';
  document.getElementById('edit-modal').style.display = 'flex';
}
function closeEdit() { document.getElementById('edit-modal').style.display = 'none'; }
function openClose(code) { document.getElementById('c-code').value = code; document.getElementById('close-modal').style.display = 'flex'; }
function openTransfer(code) { document.getElementById('t-code').value = code; document.getElementById('transfer-modal').style.display = 'flex'; }
function closeModal(id) { document.getElementById(id).style.display = 'none'; }
(function () {
  var all = document.getElementById('chk-all');
  if (all) all.addEventListener('change', function () {
    var cs = document.querySelectorAll('.row-chk');
    for (var i = 0; i < cs.length; i++) cs[i].checked = all.checked;
  }, false);
})();
</script>
<?php admin_foot(); ?>
