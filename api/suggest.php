<?php
require __DIR__ . '/_init.php';
$q = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($q) < 1) api_out(0, []);
api_out(0, Market::suggest($q));
