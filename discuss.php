<?php
define('APP_RUN', true);
require __DIR__ . '/includes/bootstrap.php';
discuss_handle('');
$topicId = (int)($_GET['topic'] ?? 0);
page_head('股民交流', 'rank');
echo discuss_html('', $topicId);
page_foot();
