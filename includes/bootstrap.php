<?php
defined('APP_RUN') or exit('No direct access');

date_default_timezone_set('Asia/Shanghai');

// 目录定位（保证部署在子目录 / 二级域名下均可相对引用）
$__scriptDir = dirname($_SERVER['PHP_SELF'] ?? '/index.php');
$__scriptDir = rtrim($__scriptDir, '/');
$__depth = ($__scriptDir === '' || $__scriptDir === '/') ? 0 : (substr_count(trim($__scriptDir, '/'), '/') + 1);
define('BASE_URL', $__depth ? str_repeat('../', $__depth) : '');
define('DATA_DIR', dirname(__DIR__) . '/data');

session_name('STQSESS');
session_start([
    'cookie_lifetime' => 0,
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'use_strict_mode'  => true,
]);

$configFile = __DIR__ . '/config.php';
$lockFile   = DATA_DIR . '/installed.lock';
define('IS_INSTALLED', is_file($configFile) && is_file($lockFile));

if (IS_INSTALLED) {
    require $configFile;
    require __DIR__ . '/db.php';
    require __DIR__ . '/security.php';
    require __DIR__ . '/settings.php';
    require __DIR__ . '/auth.php';
    require __DIR__ . '/levels.php';
    require __DIR__ . '/mail.php';
    require __DIR__ . '/errorpage.php';
    require __DIR__ . '/market.php';
    require __DIR__ . '/trade.php';
    require __DIR__ . '/discuss.php';
    require __DIR__ . '/view.php';
} else {
    // 未安装：应用页面跳转到安装器；安装器自身不引入本文件
    if (strpos($_SERVER['SCRIPT_NAME'] ?? '', '/install/') === false) {
        $base = $__depth ? str_repeat('../', $__depth) : '';
        header('Location: ' . $base . 'install/index.php');
        exit;
    }
}
