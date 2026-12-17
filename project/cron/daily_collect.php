<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLIから実行してください');
}

require_once __DIR__ . '/../lib/collector.php';

try {
    $pdo = getPdo();
    $cooldown = getCollectCooldown();

    // 論理削除済み・完了済みのタスクは収集対象外とする。
    $tasks = $pdo->query(
        "SELECT id, user_id
         FROM tasks
         WHERE deleted_at IS NULL
           AND status IN ('pending', 'in_progress')
         ORDER BY id"
    )->fetchAll();

    foreach ($tasks as $task) {
        $taskId = (int)$task['id'];
        $userId = (int)$task['user_id'];

        try {
            if (!collectorReserveCollection(
                $pdo,
                $userId,
                $taskId,
                time(),
                $cooldown
            )) {
                echo "task {$taskId}: SKIP\n";
                continue;
            }

            $result = runCollect($pdo, $userId, $taskId);

            echo "task {$taskId}: "
                . ($result['ok'] ? 'OK' : 'NG')
                . "\n";

            sleep(5);

        } catch (Throwable $exception) {
            echo "task {$taskId}: NG\n";
        }
    }

} catch (Throwable $exception) {
    fwrite(STDERR, "定期収集処理に失敗しました。\n");
    exit(1);
}
