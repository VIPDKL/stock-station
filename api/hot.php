<?php
require __DIR__ . '/_init.php';
$dir = $_GET['dir'] === 'down' ? 'down' : 'up';
$n   = isset($_GET['n']) ? max(5, min(50, (int)$_GET['n'])) : 15;
$r = Market::hotList($dir, $n);
api_out(0, ['dir' => $dir, 'error' => $r['error'], 'list' => $r['list']]);
