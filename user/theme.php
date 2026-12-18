<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
$me = Auth::me();
$t = (string)($_POST['theme'] ?? '');
if (!in_array($t, ['dark', 'light'], true)) $t = 'light';
if ($me) {
    DB::q("UPDATE " . PREFIX . "users SET theme = ? WHERE id = ?", [$t, $me['id']]);
}
$path = parse_url(BASE_URL, PHP_URL_PATH) ?: '/';
setcookie('stk_theme', $t, time() + 365 * 86400, $path, '', false, false);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['ok' => 1, 'theme' => $t]);
