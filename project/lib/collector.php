<?php
declare(strict_types=1);

require_once __DIR__ . '/gemini.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../../database/repositories/collector.php';
require_once __DIR__ . '/../../database/repositories/notification.php';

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

function runCollect(
    PDO $pdo,
    int $userId,
    int $taskId,
    ?callable $requestInfo = null
): array {
    $task = collectorGetTask($pdo, $userId, $taskId);

    if ($task === null) {
        return ['ok' => false, 'error' => 'ToDoが見つかりません'];
    }

    $requestInfo = $requestInfo ?? 'collectInfo';
    $result = $requestInfo($task['title'], $task['memo'] ?? '');

    if (!$result['ok']) {
        return $result;
    }

    if (!collectorValidateResult($result)) {
        return ['ok' => false, 'error' => '収集結果の形式が不正です'];
    }

    $now = time();

    if ($pdo->inTransaction()) {
        throw new RuntimeException(
            '既存のトランザクション内では保存できません。'
        );
    }

    // 収集結果と通知の不整合を防ぐため、一括保存する。
    $pdo->beginTransaction();

    try {
        $saved = collectorSaveInfo(
            $pdo,
            $userId,
            $taskId,
            $result,
            $now
        );

        if (!$saved) {
            $pdo->rollBack();
            return [
                'ok' => false,
                'error' => '収集結果を保存できませんでした',
            ];
        }

        $notificationId = notifyCreate(
            $pdo,
            $userId,
            $taskId,
            '情報収集完了',
            '「' . $task['title']
                . '」に関する情報を収集しました。'
                . '収集結果を確認してください。',
            'collector',
            '/project/pages/info.php?task_id=' . $taskId,
            $now
        );

        if ($notificationId === null) {
            $pdo->rollBack();
            return [
                'ok' => false,
                'error' => '通知を保存できませんでした',
            ];
        }

        $pdo->commit();

        return ['ok' => true];
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $exception;
    }
}
