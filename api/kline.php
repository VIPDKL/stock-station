<?php
require __DIR__ . '/_init.php';
$code = Market::code($_GET['code'] ?? '');
if (!$code) api_out(1, null, '代码无效');
$period = in_array($_GET['period'] ?? '', ['day', 'week', 'month']) ? $_GET['period'] : 'day';
$n = isset($_GET['n']) ? max(30, min(500, (int)$_GET['n'])) : 240;
$r = Market::kline($code, $period, $n);
if ($r['error']) api_out(1, null, $r['error']);
api_out(0, ['code' => $code, 'period' => $period, 'data' => $r['data']]);
