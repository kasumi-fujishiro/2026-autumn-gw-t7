<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/collector.php';
require_once __DIR__ . '/../../common/user.php';

header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, [
        'ok' => false,
        'error' => 'POSTで呼び出してください',
    ]);
}

try {
    $userId = getCurrentUserId();

    $expectedToken = $_SESSION['collector_csrf_token'] ?? null;
    $receivedToken = $_POST['csrf_token'] ?? null;

    if (
        !is_string($expectedToken)
        || !is_string($receivedToken)
        || !hash_equals($expectedToken, $receivedToken)
    ) {
        respond(403, [
            'ok' => false,
            'error' => '不正なリクエストです',
        ]);
    }

    $taskId = filter_var(
        $_POST['task_id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($taskId === false) {
        respond(400, [
            'ok' => false,
            'error' => 'task_idが不正です',
        ]);
    }

    $pdo = getPdo();

    if (collectorGetTask($pdo, $userId, $taskId) === null) {
        respond(404, [
            'ok' => false,
            'error' => 'ToDoが見つかりません',
        ]);
    }

    $cooldown = getCollectCooldown();
    $now = time();

    if (!collectorReserveCollection(
        $pdo,
        $userId,
        $taskId,
        $now,
        $cooldown
    )) {
        if (collectorGetTask($pdo, $userId, $taskId) === null) {
            respond(404, [
                'ok' => false,
                'error' => 'ToDoが見つかりません',
            ]);
        }

        $wait = max(1, collectorGetRetryAfter(
            $pdo,
            $userId,
            $taskId,
            $now,
            $cooldown
        ));

        header('Retry-After: ' . $wait);

        respond(429, [
            'ok' => false,
            'error' => 'あと約' . (int)ceil($wait / 60)
                . '分お待ちください',
        ]);
    }

    // 外部APIの応答待ちで他画面の操作を妨げない。
    session_write_close();

    $result = runCollect($pdo, $userId, $taskId);

    respond(200, $result);

} catch (Throwable $exception) {
    error_log('AI information collection failed.');

    respond(500, [
        'ok' => false,
        'error' => 'サーバーエラーが発生しました',
    ]);
}
