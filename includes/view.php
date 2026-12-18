<?php
defined('APP_RUN') or exit('No direct access');

function site_name()
{
    return Setting::get('site_name', defined('SITE_NAME') ? SITE_NAME : '云股行情');
}

function role_label($r)
{
    return (int)$r === 2 ? '开发者' : ((int)$r === 1 ? '管理员' : '普通用户');
}

function top_nav()
{
    $me = Auth::me();
    $out = [
        'home'   => ['首页', BASE_URL . 'index.php'],
        'list'   => ['行情', BASE_URL . 'stock/list.php'],
        'charts' => ['多图表', BASE_URL . 'user/charts.php'],
        'trade'  => ['交易', BASE_URL . 'trade/center.php'],
        'rank'   => ['排行', BASE_URL . 'trade/rank.php'],
        'discuss'=> ['交流', BASE_URL . 'discuss.php'],
        'mail'   => ['消息', BASE_URL . 'user/mail.php'],
    ];
    if ($me && ((int)$me['role'] >= 1 || Level::canCreateStock((int)$me['level']))) {
        $out['apply'] = ['建股', BASE_URL . 'user/apply.php'];
    }
    return $out;
}

/** 站点图标：后台可配 emoji 或图片 URL；留空回退默认 SVG */
function favicon_href()
{
    $ic = trim((string)Setting::get('site_icon', ''));
    if ($ic === '' || strtolower($ic) === 'default') return asset_url('public/favicon.svg');
    if (preg_match('#^(https?:)?//#i', $ic) || strpos($ic, '/') === 0
        || preg_match('/\.(svg|png|ico|jpg|jpeg|webp)(\?|$)/i', $ic)) {
        return $ic;
    }
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="14" fill="#16203a"/><text x="32" y="46" font-size="38" text-anchor="middle">' . htmlspecialchars($ic) . '</text></svg>';
    return 'data:image/svg+xml;base64,' . base64_encode($svg);
}

/** 静态资源地址：附加 filemtime 版本号，避免升级后浏览器仍用旧 CSS/JS */
function asset_url($rel)
{
    $abs = dirname(__DIR__) . '/' . ltrim($rel, '/');
    $v = @filemtime($abs);
    return BASE_URL . ltrim($rel, '/') . ($v ? '?v=' . $v : '');
}

/** 由当前请求推断站点根绝对地址（用于后台展示，支持二级域名/子目录） */
function site_abs_url()
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') == 443)
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $scheme = $https ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
    $dir = dirname(dirname($script));
    $base = ($dir === '/' || $dir === '.' || $dir === '\\') ? '' : $dir;
    return $scheme . '://' . $host . $base . '/';
}

/** 当前主题：用户设置 > Cookie > 站点默认 */
function current_theme()
{
    $me = Auth::me();
    if ($me && !empty($me['theme'])) return $me['theme'] === 'dark' ? 'dark' : 'light';
    if (!empty($_COOKIE['stk_theme'])) return $_COOKIE['stk_theme'] === 'dark' ? 'dark' : 'light';
    return Setting::get('theme_default', 'light') === 'dark' ? 'dark' : 'light';
}

/** 公共 <head> 片段：移动端 viewport、主题色、兼容 meta、主题预加载 */
function html_head($title)
{
    $theme = current_theme();
    ?>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="format-detection" content="telephone=no,email=no,address=no">
<meta name="theme-color" content="<?= $theme === 'dark' ? '#0f1218' : '#16203a' ?>">
<meta name="color-scheme" content="light dark">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<title><?= e($title) ?></title>
<link rel="icon" href="<?= e(favicon_href()) ?>">
<link rel="apple-touch-icon" href="<?= e(favicon_href()) ?>">
<link rel="stylesheet" href="<?= e(asset_url('public/css/style.css')) ?>">
<script>
/* 主题：优先本地记忆，避免刷新闪烁 */
(function () {
  try {
    var t = localStorage.getItem('stk_theme');
    if (t === 'dark' || t === 'light') document.documentElement.setAttribute('data-theme', t);
    else document.documentElement.setAttribute('data-theme', '<?= $theme ?>');
  } catch (e) {
    document.documentElement.setAttribute('data-theme', '<?= $theme ?>');
  }
})();
window.APP_BASE = '<?= BASE_URL ?>';
</script>
<?php
}

function theme_button()
{
    ?>
<button class="theme-toggle" type="button" id="theme-toggle" aria-label="切换亮色/暗色主题" title="切换亮色/暗色主题">
  <svg class="ico-moon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M15.6 3.2A8.9 8.9 0 1 0 20.8 12a7.2 7.2 0 0 1-5.2-8.8Z" fill="currentColor"/></svg>
  <svg class="ico-sun" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><circle cx="12" cy="12" r="4.4" fill="currentColor"/><g stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M12 2.2v2.2M12 19.6v2.2M2.2 12h2.2M19.6 12h2.2M4.9 4.9l1.6 1.6M17.5 17.5l1.6 1.6M19.1 4.9l-1.6 1.6M6.5 17.5l-1.6 1.6"/></g></svg>
</button>
<?php
}

function page_head($title = '', $active = '')
{
    $me = Auth::me();
    $nav = top_nav();
    $unread = $me ? Mail::unreadCount($me['id']) : 0;
    ?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme="<?= current_theme() ?>">
<head>
<?php html_head($title ? $title . ' - ' . site_name() : site_name()); ?>
</head>
<body>
<header class="topbar">
  <div class="wrap topbar-in">
    <a class="brand" href="<?= BASE_URL ?>index.php"><?= e(site_name()) ?></a>
    <nav class="mainnav">
      <?php foreach ($nav as $k => $it): ?>
        <a href="<?= $it[1] ?>" class="<?= $k === $active ? 'on' : '' ?>"><?= e($it[0]) ?>
          <?php if ($k === 'mail' && $unread > 0): ?><i class="badge-dot"><?= $unread > 99 ? '99+' : $unread ?></i><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="topuser">
      <?php if ($me): ?>
        <span class="uname"><?= e($me['username']) ?>
          <em class="role-r<?= (int)$me['role'] ?>">[<?= role_label($me['role']) ?>]</em>
          <?php if ((int)$me['role'] < 1): ?><em class="lv-tag">L<?= (int)$me['level'] ?></em><?php endif; ?>
        </span>
        <?php theme_button(); ?>
        <div class="dd">
          <a href="<?= BASE_URL ?>user/profile.php">个人中心</a>
          <a href="<?= BASE_URL ?>user/charts.php">多图表工作台</a>
          <a href="<?= BASE_URL ?>user/mail.php">消息中心<?= $unread ? '（' . $unread . '）' : '' ?></a>
          <a href="<?= BASE_URL ?>user/watchlist.php">我的自选</a>
          <a href="<?= BASE_URL ?>trade/history.php">成交与流水</a>
          <?php if ((int)$me['role'] >= 1): ?><a href="<?= BASE_URL ?>admin/index.php">管理后台</a><?php endif; ?>
          <a href="<?= BASE_URL ?>user/logout.php">退出登录</a>
        </div>
      <?php else: ?>
        <?php theme_button(); ?>
        <a class="btn ghost" href="<?= BASE_URL ?>user/login.php">登录</a>
        <a class="btn primary" href="<?= BASE_URL ?>user/register.php">注册</a>
      <?php endif; ?>
    </div>
    <button class="nav-toggle" type="button" id="nav-toggle" aria-expanded="false" aria-controls="nav-drawer" aria-label="打开菜单">
      <span></span><span></span><span></span>
    </button>
  </div>
</header>

<!-- 移动端抽屉导航（≤992px 显示） -->
<div class="drawer-mask" id="drawer-mask" hidden></div>
<nav class="drawer" id="nav-drawer" aria-label="站点菜单">
  <h4>功能导航</h4>
  <?php foreach ($nav as $k => $it): ?>
    <a href="<?= $it[1] ?>" class="<?= $k === $active ? 'on' : '' ?>"><?= e($it[0]) ?></a>
  <?php endforeach; ?>
  <?php if ($me): ?>
    <h4 style="margin-top:10px">我的账户</h4>
    <a href="<?= BASE_URL ?>user/profile.php">个人中心</a>
    <a href="<?= BASE_URL ?>user/charts.php">多图表工作台</a>
    <a href="<?= BASE_URL ?>user/mail.php">消息中心<?= $unread ? '（' . $unread . '）' : '' ?></a>
    <a href="<?= BASE_URL ?>trade/history.php">成交与资金流水</a>
    <?php if ((int)$me['role'] >= 1): ?><a href="<?= BASE_URL ?>admin/index.php">管理后台</a><?php endif; ?>
    <div class="drawer-foot">
      <a class="btn ghost block" href="<?= BASE_URL ?>user/logout.php">退出登录（<?= e($me['username']) ?>）</a>
    </div>
  <?php else: ?>
    <div class="drawer-foot">
      <a class="btn primary block" href="<?= BASE_URL ?>user/login.php">登录</a>
      <a class="btn ghost block" href="<?= BASE_URL ?>user/register.php">注册新账号</a>
    </div>
  <?php endif; ?>
</nav>

<main class="wrap content">
  <?php foreach (take_flashes() as $f): ?>
    <div class="flash flash-<?= e($f['type']) ?>"><?= e($f['msg']) ?></div>
  <?php endforeach; ?>
<?php }

function page_foot()
{
    $footer = Setting::get('footer_text', '本系统仅提供行情展示与模拟交易，不构成任何投资建议，不提供真实证券交易服务。');
    $extra = Setting::get('footer_extra', 'TG@RSINB666');
    $sponsorName = trim((string)Setting::get('sponsor_name', ''));
    $sponsorUrl = trim((string)Setting::get('sponsor_url', ''));
    $adBanner = trim((string)Setting::get('ad_banner', ''));
    $links = [];
    foreach (preg_split('/\r\n|\r|\n/', (string)Setting::get('friend_links', '')) as $line) {
        $line = trim($line);
        if ($line === '') continue;
        [$n, $u] = array_pad(explode('|', $line, 2), 2, '');
        if (trim($n) !== '' && trim($u) !== '') $links[] = [trim($n), trim($u)];
    }
    ?>
</main>
<footer class="footer">
  <div class="wrap">
    <?php if ($adBanner !== ''): ?>
      <div class="footer-ad"><?= e($adBanner) ?></div>
    <?php endif; ?>
    <div><?= e(site_name()) ?> · 行情与模拟交易平台</div>
    <div class="muted" style="margin-top:6px"><?= e($footer) ?></div>
    <?php if ($sponsorName !== ''): ?>
      <div class="footer-sponsor">赞助商：
        <?php if ($sponsorUrl !== ''): ?><a href="<?= e($sponsorUrl) ?>" target="_blank" rel="noopener"><?= e($sponsorName) ?></a>
        <?php else: ?><span><?= e($sponsorName) ?></span><?php endif; ?>
      </div>
    <?php endif; ?>
    <?php if ($links): ?>
      <div class="footer-links">
        <?php foreach ($links as $lk): ?>
          <a href="<?= e($lk[1]) ?>" target="_blank" rel="noopener"><?= e($lk[0]) ?></a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <div class="footer-meta">
      <a href="https://t.me/RSINB666" target="_blank" rel="noopener"><?= e($extra) ?></a>
      <span>© <?= date('Y') ?> <?= e(site_name()) ?></span>
    </div>
  </div>
</footer>
<script src="<?= e(asset_url('public/js/main.js')) ?>"></script>
</body></html>
<?php }

/* ---------------- 后台布局 ---------------- */

function admin_head($title = '', $active = '')
{
    $me = Auth::me();
    $menus = [];
    try {
        $menus = DB::all("SELECT * FROM " . PREFIX . "menus WHERE visible=1 ORDER BY sort ASC, id ASC");
    } catch (Throwable $ex) {
    }
    ?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme="<?= current_theme() ?>">
<head>
<?php html_head($title ? $title . ' - 管理后台' : '管理后台'); ?>
</head>
<body class="admin-body">

<!-- ≤992px：后台顶栏（汉堡 + 标题 + 前台入口） -->
<div class="drawer-mask" id="drawer-mask" hidden></div>
<div class="admin-mobilebar">
  <button type="button" id="side-toggle" aria-expanded="false" aria-controls="admin-side" aria-label="展开后台菜单"><span></span><span></span><span></span></button>
  <span class="ab-title"><?= e($title ?: '管理后台') ?></span>
  <button type="button" class="ab-front" id="admin-to-front" onclick="location.href='<?= BASE_URL ?>index.php'">前台</button>
</div>

<aside class="side" id="admin-side">
  <div class="side-brand"><?= e(site_name()) ?> · 后台</div>
  <nav class="sidenav">
    <a href="<?= BASE_URL ?>admin/index.php" class="<?= $active === 'dash' ? 'on' : '' ?>">仪表盘</a>
    <?php foreach ($menus as $m):
        $allow = trim($m['roles'] ?? '') === '' || in_array((string)(int)$me['role'], explode(',', trim($m['roles'])), true);
        if (!$allow) continue; ?>
      <a href="<?= BASE_URL . ltrim($m['url'], '/') ?>" class="<?= $active === (string)$m['id'] ? 'on' : '' ?>"><?= e($m['title']) ?></a>
    <?php endforeach; ?>
    <a href="<?= BASE_URL ?>index.php">↩ 返回前台</a>
  </nav>
  <div class="side-user"><?= e($me['username']) ?> · <?= role_label($me['role']) ?></div>
</aside>

<div class="admin-main">
  <div class="admin-wrap">
  <?php foreach (take_flashes() as $f): ?>
    <div class="flash flash-<?= e($f['type']) ?>"><?= e($f['msg']) ?></div>
  <?php endforeach; ?>
  <h2 class="page-title"><?= e($title) ?></h2>
<?php }

function admin_foot()
{ ?>
  </div><!-- /admin-wrap -->
</div>
<script src="<?= e(asset_url('public/js/main.js')) ?>"></script>
</body></html>
<?php }
