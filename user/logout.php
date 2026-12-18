<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
Auth::logout();
flash('info', '已安全退出登录');
redirect(BASE_URL . 'index.php');
