<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
Auth::requireLogin();
$me = Auth::me();
$uid = (int)$me['id'];
$lv = (int)$me['level'];
$isAdmin = (int)$me['role'] >= 1;

$canCreate = $isAdmin || Level::canCreateStock($lv);
$quota = $isAdmin ? 999 : Level::stockQuota($lv);
$canOperate = $isAdmin || Level::canOperate($lv);

if (is_post()) {
    verify_csrf();
    $act = (string)input_post('act', '');

    if ($act === 'submit') {
        if (!$canCreate) {
            flash('danger', '当前 ' . Level::name($lv) . ' 暂无创建股票权限，需达到 2 级及以上；等级由管理员调整');
        } else {
            $used = (int)DB::val("SELECT COUNT(*) FROM " . PREFIX . "stocks WHERE owner_id=? AND approve_status='approved' AND is_deleted=0", [$uid]);
            if ($used >= $quota) {
                flash('danger', '已达本等级创建上限（' . $quota . ' 只），请联系管理员提升等级');
            } else {
                $raw = (string)input_post('code', '');
                $name = trim((string)input_post('name', ''));
                $trend = in_array((string)input_post('trend', 'flat'), ['up', 'flat', 'down'], true) ? (string)input_post('trend', 'flat') : 'flat';
                $mode = in_array((string)input_post('mode', 'flat'), ['up', 'down', 'random', 'flat', 'manual'], true) ? (string)input_post('mode', 'flat') : 'flat';
                $price = (float)input_post('price', 0);
                $reason = mb_substr((string)input_post('reason', ''), 0, 200);
                $code = Market::code($raw);
                if (!$code || !preg_match('/^c[a-z0-9]{2,10}$/', $code)) {
                    flash('danger', '自建代码请以 c 开头，如 c0001、c777，后接 2-10 位数字或字母（不可与 sh/hk/us/fx 公开代码混淆）');
                } elseif (strlen($name) < 2 || mb_strlen($name) > 20) {
                    flash('danger', '股票名称需为 2-20 个字符');
                } elseif (DB::row("SELECT code FROM " . PREFIX . "stocks WHERE code=?", [$code])) {
                    flash('danger', '代码 ' . $code . ' 已被占用，请更换');
                } elseif (DB::row("SELECT code FROM " . PREFIX . "stocks WHERE name=? AND approve_status<>'rejected'", [$name])) {
                    flash('danger', '名称「' . $name . '」已被使用，请更换');
                } else {
                    $createFee = (float)Setting::get('create_fee', '10000000');
                    $deposit   = (float)Setting::get('stock_deposit', '1000000');
                    $meCash    = (float)DB::val("SELECT cash FROM " . PREFIX . "users WHERE id=?", [$uid]);
                    if ($meCash < $createFee + $deposit) {
                        flash('danger', '创建股票需缴纳费用 ' . fmt_money($createFee) . ' + 托管保证金 ' . fmt_money($deposit) . '，合计 ' . fmt_money($createFee + $deposit) . '，当前余额不足');
                    } else {
                        $price = max($price, 0.01);
                        DB::insert("INSERT INTO " . PREFIX . "stocks
                            (code,name,market,seed,source,owner_id,applicant_id,approve_status,apply_reason,trend,mode,manual_price,deposit,history_price,is_active,is_deleted,updated_at)
                            VALUES (?,?,'custom',0,'custom',0,?,'pending',?,?,?,?,?,?,1,0,?)",
                            [$code, mb_substr($name, 0, 20), $uid, $reason, $trend, $mode, $price, $deposit, $price, time()]);
                        Auth::log('stock_apply', '申请创建 ' . $code . '（' . $name . '）');
                        sys_log('stock_apply', '申请创建股票 ' . $code . ' ' . $name . ' 模式=' . $mode, $uid);
                        flash('success', '申请已提交，等待管理员审批；批准时将从你的余额扣除创建费与保证金，通过后你成为该股票拥有者');
                    }
                }
            }
        }
        redirect(BASE_URL . 'user/apply.php');
    }

    if ($act === 'operate') {
        $code = Market::code((string)input_post('code', ''));
        $row = $code ? DB::row("SELECT * FROM " . PREFIX . "stocks WHERE code=?", [$code]) : null;
        $isOwner = $row && (int)$row['owner_id'] === $uid;
        if (!$canOperate || !$isOwner) {
            flash('danger', '仅可操盘本人获批的股票');
        } else {
            $price = (float)input_post('price', 0);
            $pct = (float)input_post('pct', 0);
            $trend = in_array((string)input_post('trend', 'flat'), ['up', 'flat', 'down'], true) ? (string)input_post('trend', 'flat') : 'flat';
            $mode = in_array((string)input_post('mode', 'flat'), ['up', 'down', 'random', 'flat', 'manual'], true) ? (string)input_post('mode', 'flat') : 'flat';
            if ($price <= 0) {
                flash('danger', '操盘价必须大于 0');
            } else {
                $pct = max(-99.0, min(99.0, $pct));
                DB::q("UPDATE " . PREFIX . "stocks SET manual_price=?, manual_pct=?, trend=?, mode=?, updated_at=? WHERE code=?",
                    [$price, $pct, $trend, $mode, time(), $code]);
                Auth::log('self_operate', $code . ' 自操盘价 ' . $price . ' ' . $pct . '% 模式 ' . $mode);
                sys_log('self_operate', '操盘本人股票 ' . $code . ' 模式=' . $mode . ' 价=' . $price, $uid);
                flash('success', '已更新本人股票 ' . $code . '：历史走势保持不变，新行情按所选模式运行');
            }
        }
        redirect(BASE_URL . 'user/apply.php');
    }

    if ($act === 'cancel') {
        $code = Market::code((string)input_post('code', ''));
        DB::q("DELETE FROM " . PREFIX . "stocks WHERE code=? AND applicant_id=? AND approve_status='pending'", [$code, $uid]);
        flash('warning', '已撤回申请 ' . $code);
        redirect(BASE_URL . 'user/apply.php');
    }
}

$myApproved = DB::all("SELECT * FROM " . PREFIX . "stocks
    WHERE owner_id=? AND approve_status='approved' AND is_deleted=0 ORDER BY code", [$uid]);
$myPending  = DB::all("SELECT * FROM " . PREFIX . "stocks
    WHERE applicant_id=? AND approve_status='pending' AND is_deleted=0 ORDER BY updated_at DESC", [$uid]);
$used = count($myApproved);
page_head('创建与操盘股票', 'home');
?>
<div class="grid c2">
  <div class="card">
    <h3>申请创建股票</h3>
    <p class="muted" style="margin-top:-4px">
      当前：<b><?= e(Level::name($lv)) ?></b> · 创建配额 <?= $quota ?> 只 · 已用 <?= $used ?> 只 · 剩余 <?= max(0, $quota - $used) ?> 只。
      审批通过后你拥有该股票，可对其微操盘；他人可正常买卖。等级不足时由管理员在后台调整。
    </p>
    <?php if (!$canCreate): ?>
      <div class="flash flash-warning">当前等级不能创建股票（2 级起开放创建 1 只，3 级 3 只，逐级提升；管理员不受限）。</div>
    <?php else: ?>
    <form method="post" class="form-grid">
      <input type="hidden" name="csrf" value="<?= e(token()) ?>">
      <input type="hidden" name="act" value="submit">
      <label>建议代码（c 开头）<input name="code" placeholder="如 c0001 / c8888" required pattern="^[cC][A-Za-z0-9]{2,10}$"></label>
      <label>股票名称<input name="name" placeholder="2-20 字，如 云海新能源" required></label>
      <label>初始操盘价<input name="price" type="number" step="0.01" min="0.01" value="10.00"></label>
      <label>预期趋势
        <select name="trend">
          <option value="flat" selected>震荡</option>
          <option value="up">偏强上行</option>
          <option value="down">偏弱下行</option>
        </select>
      </label>
      <label>走势模式
        <select name="mode">
          <option value="flat" selected>平盘震荡</option>
          <option value="up">定向上涨</option>
          <option value="down">定向下跌</option>
          <option value="random">每根随机上下</option>
          <option value="manual">手动操盘（按设定价）</option>
        </select>
      </label>
      <label style="grid-column:1/-1">申请理由 / 简介<textarea name="reason" rows="2" placeholder="可选，供管理员参考"></textarea></label>
      <button class="btn primary" type="submit">提交创建申请</button>
    </form>
    <?php endif; ?>
  </div>

  <div class="card">
    <h3>我的获批股票 · 微操盘</h3>
    <?php if (!$myApproved): ?>
      <p class="muted">暂无获批股票。审批通过后，此处可设置价格与趋势（停外部同步后按操盘价成交）。</p>
    <?php else: foreach ($myApproved as $s): ?>
      <form method="post" class="form-grid" style="padding:10px 0;border-top:1px solid var(--line-2)">
        <input type="hidden" name="csrf" value="<?= e(token()) ?>">
        <input type="hidden" name="act" value="operate">
        <input type="hidden" name="code" value="<?= e($s['code']) ?>">
        <div style="grid-column:1/-1;font-weight:600"><?= e($s['name']) ?> <span class="muted mono"><?= e($s['code']) ?></span>
          当前价 <?= money($s['manual_price'] > 0 ? $s['manual_price'] : Market::basePrice($s['code'])) ?></div>
        <label>操盘价<input name="price" type="number" step="0.01" min="0.01" value="<?= (float)$s['manual_price'] > 0 ? (float)$s['manual_price'] : Market::basePrice($s['code']) ?>"></label>
        <label>涨跌幅 %<input name="pct" type="number" step="0.01" value="<?= (float)$s['manual_pct'] ?>"></label>
        <label>趋势
          <select name="trend">
            <option value="flat" <?= $s['trend'] === 'flat' ? 'selected' : '' ?>>震荡</option>
            <option value="up" <?= $s['trend'] === 'up' ? 'selected' : '' ?>>上行</option>
            <option value="down" <?= $s['trend'] === 'down' ? 'selected' : '' ?>>下行</option>
          </select>
        </label>
        <label>走势模式
          <select name="mode">
            <?php $sm = $s['mode'] ?: 'flat'; ?>
            <option value="flat" <?= $sm === 'flat' ? 'selected' : '' ?>>平盘震荡</option>
            <option value="up" <?= $sm === 'up' ? 'selected' : '' ?>>定向上涨</option>
            <option value="down" <?= $sm === 'down' ? 'selected' : '' ?>>定向下跌</option>
            <option value="random" <?= $sm === 'random' ? 'selected' : '' ?>>每根随机上下</option>
            <option value="manual" <?= $sm === 'manual' ? 'selected' : '' ?>>手动操盘</option>
          </select>
        </label>
        <button class="btn dark sm" type="submit">保存操盘</button>
      </form>
    <?php endforeach; endif; ?>
  </div>
</div>

<div class="card" style="margin-top:16px">
  <h3>我的申请记录</h3>
  <?php if (!$myPending): ?>
    <p class="muted">没有待审批申请。</p>
  <?php else: ?>
    <div class="tbl-wrap"><table class="tbl">
      <thead><tr><th>代码</th><th>名称</th><th>趋势/价格</th><th>理由</th><th>状态</th><th>操作</th></tr></thead>
      <tbody>
      <?php foreach ($myPending as $p): ?>
        <tr>
          <td class="mono"><?= e($p['code']) ?></td>
          <td><?= e($p['name']) ?></td>
          <td><?= e($p['trend']) ?> / <?= money($p['manual_price']) ?></td>
          <td class="muted"><?= e($p['apply_reason'] ?: '—') ?></td>
          <td><span class="tag gray">待审批</span></td>
          <td>
            <form method="post" class="inline" data-confirm="撤回该申请？">
              <input type="hidden" name="csrf" value="<?= e(token()) ?>">
              <input type="hidden" name="act" value="cancel">
              <input type="hidden" name="code" value="<?= e($p['code']) ?>">
              <button class="mini danger" type="submit">撤回</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</div>
<?php page_foot(); ?>
