<?php
define('APP_RUN', true);
require __DIR__ . '/../includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
if (!IS_INSTALLED) {
    echo json_encode(['code' => 1, 'msg' => '系统尚未安装，请先访问 /install/']);
    exit;
}
function api_out($code, $data = null, $msg = '')
{
    echo json_encode(['code' => $code, 'msg' => $msg, 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_NUMERIC_CHECK);
    exit;
}
