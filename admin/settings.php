<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
Auth::requireAdmin();

if (is_post()) {
    verify_csrf();
    $act = input_post('action', 'save');
    if ($act === 'cacheclear') {
        $n = 0;
        foreach (glob(DATA_DIR . '/cache/*.cache') ?: [] as $f) { @unlink($f); $n++; }
        flash('success', '已清理 ' . $n . ' 个行情缓存文件');
        redirect('settings.php');
    }
    $num = function ($k, $def) {
        $v = (string)($_POST[$k] ?? '');
        return is_numeric($v) ? $v : $def;
    };
    Setting::set('site_name', trim((string)input_post('site_name', '云股行情')));
    Setting::set('site_slogan', trim((string)input_post('site_slogan', '')));
    Setting::set('initial_cash', $num('initial_cash', '1000000'));
    Setting::set('register_gift', $num('register_gift', '0'));
    Setting::set('commission_rate', $num('commission_rate', '0.0003'));
    Setting::set('stamp_rate', $num('stamp_rate', '0.001'));
    Setting::set('min_fee', $num('min_fee', '5'));
    Setting::set('cache_ttl', $num('cache_ttl', '10'));
    Setting::set('reg_enabled', input_post('reg_enabled', '1') === '1' ? '1' : '0');
    Setting::set('invite_enabled', input_post('invite_enabled', '1') === '1' ? '1' : '0');
    Setting::set('invite_reward', $num('invite_reward', '5000'));
    Setting::set('invitee_gift', $num('invitee_gift', '1000'));
    Setting::set('currency_symbol', trim((string)input_post('currency_symbol', '¥')));
    Setting::set('currency_rate', $num('currency_rate', '1'));
    for ($i = 1; $i <= 6; $i++) {
        Setting::set('trade_limit_' . $i, $num('trade_limit_' . $i, (string)(1000000 * $i)));
    }
    Setting::set('chart_max', $num('chart_max', '100'));
    Setting::set('theme_default', input_post('theme_default', 'light') === 'dark' ? 'dark' : 'light');
    Setting::set('sync_enabled', input_post('sync_enabled', '1') === '1' ? '1' : '0');
    Setting::set('fee_account', trim((string)input_post('fee_account', 'null')));
    Setting::set('footer_text', trim((string)($_POST['footer_text'] ?? '')));
    Setting::set('footer_extra', trim((string)($_POST['footer_extra'] ?? 'TG@RSINB666')));

    // v2.1 排行 / 消息生命周期 / 站点形象 / 商业位
    Setting::set('money_unit_default', in_array((string)input_post('money_unit_default', 'plain'), ['plain','wan','yi','k','m'], true)
        ? input_post('money_unit_default', 'plain') : 'plain');
    Setting::set('rank_hide_admin', isset($_POST['rank_hide_admin']) ? '1' : '0');
    Setting::set('msg_deletable_default', isset($_POST['msg_deletable_default']) ? '1' : '0');
    Setting::set('msg_expire_days', $num('msg_expire_days', '30'));
    Setting::set('site_icon', trim((string)input_post('site_icon', '')));
    Setting::set('sponsor_name', trim((string)input_post('sponsor_name', '')));
    Setting::set('sponsor_url', trim((string)input_post('sponsor_url', '')));
    Setting::set('ad_banner', trim((string)input_post('ad_banner', '')));
    Setting::set('friend_links', trim((string)input_post('friend_links', '')));
    flash('success', '站点设置已保存');
    redirect('settings.php');
}
admin_head('站点设置', '30');
?>
<div class="card">
  <form method="post">
    <input type="hidden" name="csrf" value="<?= e(token()) ?>">
    <h3>基础信息</h3>
    <div class="form-grid">
      <label>站点名称<input name="site_name" value="<?= e(Setting::get('site_name', '云股行情')) ?>"></label>
      <label>副标题<input name="site_slogan" value="<?= e(Setting::get('site_slogan', '')) ?>"></label>
      <label>资金单位符号<input name="currency_symbol" value="<?= e(Setting::get('currency_symbol', '¥')) ?>"></label>
      <label>资金换算倍率（1=元，100=分，按需填写）<input name="currency_rate" value="<?= e(Setting::get('currency_rate', '1')) ?>"></label>
      <label>默认主题
        <select name="theme_default">
          <option value="light" <?= Setting::get('theme_default', 'light') === 'light' ? 'selected' : '' ?>>亮色</option>
          <option value="dark" <?= Setting::get('theme_default', 'light') === 'dark' ? 'selected' : '' ?>>暗色</option>
        </select>
      </label>
      <label>外部行情同步
        <select name="sync_enabled">
          <option value="1" <?= Setting::get('sync_enabled', '1') === '1' ? 'selected' : '' ?>>开启（请求公共接口）</option>
          <option value="0" <?= Setting::get('sync_enabled', '1') === '0' ? 'selected' : '' ?>>停止（按操盘价/本地模拟）</option>
        </select>
      </label>
    </div>

    <h3 style="margin-top:18px">资金与邀请</h3>
    <div class="form-grid">
      <label>新用户初始资金<input name="initial_cash" value="<?= e(Setting::get('initial_cash', '1000000')) ?>"></label>
      <label>注册额外礼金<input name="register_gift" value="<?= e(Setting::get('register_gift', '0')) ?>"></label>
      <label>邀请人奖励（每人）<input name="invite_reward" value="<?= e(Setting::get('invite_reward', '5000')) ?>"></label>
      <label>被邀请人礼金<input name="invitee_gift" value="<?= e(Setting::get('invitee_gift', '1000')) ?>"></label>
      <label>邀请码功能
        <select name="invite_enabled">
          <option value="1" <?= Setting::get('invite_enabled', '1') === '1' ? 'selected' : '' ?>>开启</option>
          <option value="0" <?= Setting::get('invite_enabled', '1') === '0' ? 'selected' : '' ?>>关闭</option>
        </select>
      </label>
      <label>手续费归集账户<input name="fee_account" value="<?= e(Setting::get('fee_account', 'null')) ?>"></label>
    </div>

    <h3 style="margin-top:18px">交易费率</h3>
    <div class="form-grid">
      <label>买入佣金费率（0.0003=万三）<input name="commission_rate" value="<?= e(Setting::get('commission_rate', '0.0003')) ?>"></label>
      <label>卖出印花税率（0.001=千一）<input name="stamp_rate" value="<?= e(Setting::get('stamp_rate', '0.001')) ?>"></label>
      <label>单笔最低佣金<input name="min_fee" value="<?= e(Setting::get('min_fee', '5')) ?>"></label>
      <label>行情缓存秒数<input name="cache_ttl" value="<?= e(Setting::get('cache_ttl', '10')) ?>"></label>
      <label>单用户图表上限<input name="chart_max" value="<?= e(Setting::get('chart_max', '100')) ?>"></label>
      <label>自助注册
        <select name="reg_enabled">
          <option value="1" <?= Setting::get('reg_enabled', '1') === '1' ? 'selected' : '' ?>>开放注册</option>
          <option value="0" <?= Setting::get('reg_enabled', '1') === '0' ? 'selected' : '' ?>>关闭注册</option>
        </select>
      </label>
    </div>

    <h3 style="margin-top:18px">1-6 级单笔交易限额</h3>
    <div class="form-grid">
      <?php for ($i = 1; $i <= 6; $i++): ?>
        <label><?= $i ?> 级限额（<?= e(Level::name($i)) ?>）<input name="trade_limit_<?= $i ?>" value="<?= e(Setting::get('trade_limit_' . $i, (string)(1000000 * $i))) ?>"></label>
      <?php endfor; ?>
    </div>

    <h3 style="margin-top:18px">排行与消息策略</h3>
    <div class="form-grid">
      <label>默认资金显示单位
        <select name="money_unit_default">
          <option value="plain" <?= Setting::get('money_unit_default','plain')==='plain'?'selected':'' ?>>纯数字（¥元）</option>
          <option value="wan" <?= Setting::get('money_unit_default','plain')==='wan'?'selected':'' ?>>万</option>
          <option value="yi" <?= Setting::get('money_unit_default','plain')==='yi'?'selected':'' ?>>亿</option>
          <option value="k" <?= Setting::get('money_unit_default','plain')==='k'?'selected':'' ?>>千 K</option>
          <option value="m" <?= Setting::get('money_unit_default','plain')==='m'?'selected':'' ?>>百万 M</option>
        </select>
      </label>
      <label class="row-check" style="align-self:end">
        <input type="checkbox" name="rank_hide_admin" value="1" <?= Setting::get('rank_hide_admin','1')==='1'?'checked':'' ?>>
        排行榜默认隐藏管理员账户（用户也可自行隐藏本人上榜）
      </label>
      <label class="row-check">
        <input type="checkbox" name="msg_deletable_default" value="1" <?= Setting::get('msg_deletable_default','1')==='1'?'checked':'' ?>>
        新消息默认可由用户删除
      </label>
      <label>消息到期自动删除天数（0 = 永不过期）<input name="msg_expire_days" value="<?= e(Setting::get('msg_expire_days','30')) ?>"></label>
    </div>

    <h3 style="margin-top:18px">站点图标 / 赞助商 / 广告位 / 友情链接</h3>
    <div class="form-grid">
      <label>站点图标（填 emoji 如 📈，或填 .svg/.png 的相对/绝对 URL；留空用默认）<input name="site_icon" value="<?= e(Setting::get('site_icon','')) ?>" placeholder="📈 或 /public/favicon.svg"></label>
      <label>赞助商名称<input name="sponsor_name" value="<?= e(Setting::get('sponsor_name','')) ?>" placeholder="选填"></label>
      <label>赞助商网址<input name="sponsor_url" value="<?= e(Setting::get('sponsor_url','')) ?>" placeholder="https://"></label>
      <label>首页广告位文案（纯文本一行，如邀请好友活动）<input name="ad_banner" value="<?= e(Setting::get('ad_banner','')) ?>"></label>
      <label style="grid-column:1/-1">友情链接（每行一条：名称|网址）<textarea name="friend_links" rows="3" placeholder="云股交流|https://example.com&#10;教程中心|https://example.org"><?= e(Setting::get('friend_links','')) ?></textarea></label>
    </div>

    <h3 style="margin-top:18px">页脚</h3>
    <label>页脚声明<textarea name="footer_text" rows="3"><?= e(Setting::get('footer_text', '')) ?></textarea></label>
    <label>联系方式（默认 TG@RSINB666）<input name="footer_extra" value="<?= e(Setting::get('footer_extra', 'TG@RSINB666')) ?>"></label>
    <button class="btn primary" type="submit">保存全部设置</button>
  </form>
</div>
<div class="card" style="margin-top:14px">
  <h3>缓存管理</h3>
  <p class="muted">行情接口结果按缓存秒数落盘于 data/cache，清理后下次访问实时回源；详细清理请到「数据库维护」。</p>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= e(token()) ?>">
    <input type="hidden" name="action" value="cacheclear">
    <button class="btn dark" type="submit">立即清理行情缓存</button>
  </form>
</div>
<?php admin_foot(); ?>
