<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
Auth::requireDev(); // 仅开发者角色(role=2)可见
phpinfo();
