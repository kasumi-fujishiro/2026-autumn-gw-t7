<?php
require_once __DIR__ . '/../lib/collector.php';

header('Content-Type: application/json; charset=utf-8');

$taskId = (int)($_POST['task_id'] ?? $_GET['task_id'] ?? 0);
if ($taskId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'task_idが必要です'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $result = runCollect(getPdo(), $taskId);
} catch (Throwable $e) {
    $result = ['ok' => false, 'error' => 'サーバーエラーが発生しました'];
}

echo json_encode($result, JSON_UNESCAPED_UNICODE);