<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
Auth::requireLogin();
if (!is_post()) redirect(BASE_URL . 'trade/center.php');
verify_csrf();
$me = Auth::me();
$code = Market::code(input_post('code', ''));
$shares = (int)input_post('shares', 0);
if (!$code) {
    flash('danger', '请输入有效股票代码');
    redirect(BASE_URL . 'trade/center.php');
}
list($ok, $msg) = Trade::sell($me['id'], $code, $shares);
flash($ok ? 'success' : 'danger', $msg);
Auth::log($ok ? 'trade_sell' : 'trade_sell_fail', $code . ' x' . $shares . ' ' . $msg);
redirect(BASE_URL . 'trade/center.php?code=' . urlencode($code));
