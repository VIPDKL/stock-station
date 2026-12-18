<?php
require __DIR__ . '/_init.php';
$raw = isset($_GET['codes']) ? explode(',', (string)$_GET['codes']) : [];
$codes = array_filter(array_map(function ($c) { return Market::code($c); }, $raw));
if (!$codes) api_out(1, null, '缺少 codes 参数');
api_out(0, Market::quotes($codes));
