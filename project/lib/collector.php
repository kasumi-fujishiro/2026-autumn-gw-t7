<?php
declare(strict_types=1);

require_once __DIR__ . '/gemini.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../../database/repositories/collector.php';

const DEFAULT_COLLECT_COOLDOWN = 600;

function getCollectCooldown(): int
{
    $value = filter_var(
        getenv('COLLECT_COOLDOWN'),
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    return $value === false
        ? DEFAULT_COLLECT_COOLDOWN
        : $value;
}

function runCollect(PDO $pdo, int $userId, int $taskId): array
{
    $task = collectorGetTask($pdo, $userId, $taskId);

    if ($task === null) {
        return ['ok' => false, 'error' => 'ToDoが見つかりません'];
    }

    $result = collectInfo($task['title'], $task['memo'] ?? '');

    if (!$result['ok']) {
        return $result;
    }

    if (!collectorValidateResult($result)) {
        return ['ok' => false, 'error' => '収集結果の形式が不正です'];
    }

    $saved = collectorSaveInfo(
        $pdo,
        $userId,
        $taskId,
        $result,
        time()
    );

    if (!$saved) {
        return ['ok' => false, 'error' => '収集結果を保存できませんでした'];
    }

    return ['ok' => true];
}
