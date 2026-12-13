<?php
declare(strict_types=1);

require_once __DIR__ . '/../connection.php';

/**
 * 本人の有効なタスクを取得する。
 */
function collectorGetTask(
    PDO $pdo,
    int $userId,
    int $taskId
): ?array {
    $stmt = $pdo->prepare(
        'SELECT id, title, memo
         FROM tasks
         WHERE id = :task_id
           AND user_id = :user_id
           AND deleted_at IS NULL'
    );

    $stmt->bindValue(':task_id', $taskId, PDO::PARAM_INT);
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->execute();

    $task = $stmt->fetch();

    return $task === false ? null : $task;
}

/**
 * 本人のタスクに対応する最新の収集結果を取得する。
 */
function collectorGetLatestInfo(
    PDO $pdo,
    int $userId,
    int $taskId
): ?array {
    $stmt = $pdo->prepare(
        'SELECT i.*
         FROM task_info AS i
         INNER JOIN tasks AS t ON t.id = i.task_id
         WHERE t.id = :task_id
           AND t.user_id = :user_id
           AND t.deleted_at IS NULL
         ORDER BY i.collected_at DESC, i.id DESC
         LIMIT 1'
    );

    $stmt->bindValue(':task_id', $taskId, PDO::PARAM_INT);
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->execute();

    $info = $stmt->fetch();

    return $info === false ? null : $info;
}

/**
 * 収集結果のデータ形式を検証する。
 */
function collectorValidateResult(array $result): bool
{
    if (
        !is_string($result['summary'] ?? null)
        || !is_string($result['first_step'] ?? null)
        || !is_array($result['key_points'] ?? null)
        || !is_array($result['sources'] ?? null)
        || !array_is_list($result['key_points'])
        || !array_is_list($result['sources'])
    ) {
        return false;
    }

    foreach ($result['key_points'] as $point) {
        if (!is_string($point)) {
            return false;
        }
    }

    foreach ($result['sources'] as $source) {
        if (
            !is_array($source)
            || !is_string($source['title'] ?? null)
            || !is_string($source['url'] ?? null)
        ) {
            return false;
        }
    }

    return true;
}

/**
 * 保存時にもタスクの所有者と削除状態を確認する。
 */
function collectorSaveInfo(
    PDO $pdo,
    int $userId,
    int $taskId,
    array $result,
    int $collectedAt
): bool {
    if (!collectorValidateResult($result)) {
        throw new InvalidArgumentException(
            '収集結果の形式が不正です。'
        );
    }

    if ($collectedAt <= 0) {
        throw new InvalidArgumentException(
            '収集日時が不正です。'
        );
    }

    $stmt = $pdo->prepare(
        'INSERT INTO task_info (
            task_id, summary, key_points,
            first_step, sources, collected_at
         )
         SELECT id, :summary, :key_points,
                :first_step, :sources, :collected_at
         FROM tasks
         WHERE id = :task_id
           AND user_id = :user_id
           AND deleted_at IS NULL'
    );

    $stmt->bindValue(':task_id', $taskId, PDO::PARAM_INT);
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->bindValue(
        ':summary',
        $result['summary'],
        PDO::PARAM_STR
    );
    $stmt->bindValue(
        ':key_points',
        json_encode(
            $result['key_points'],
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        ),
        PDO::PARAM_STR
    );
    $stmt->bindValue(
        ':first_step',
        $result['first_step'],
        PDO::PARAM_STR
    );
    $stmt->bindValue(
        ':sources',
        json_encode(
            $result['sources'],
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        ),
        PDO::PARAM_STR
    );
    $stmt->bindValue(
        ':collected_at',
        $collectedAt,
        PDO::PARAM_INT
    );

    $stmt->execute();

    return $stmt->rowCount() === 1;
}

/**
 * 収集間隔を検証する。
 */
function collectorValidateTiming(
    int $now,
    int $cooldown
): void {
    if (
        $now <= 0
        || $cooldown <= 0
        || $cooldown > PHP_INT_MAX - $now
    ) {
        throw new InvalidArgumentException(
            '収集時刻または収集間隔が不正です。'
        );
    }
}

/**
 * 収集可能な場合のみ実行時刻を更新する。
 * 確認と更新を一つのSQL文で行う。
 */
function collectorReserveCollection(
    PDO $pdo,
    int $userId,
    int $taskId,
    int $now,
    int $cooldown
): bool {
    collectorValidateTiming($now, $cooldown);

    $stmt = $pdo->prepare(
        'INSERT INTO collect_log (task_id, last_at)
         SELECT id, :now
         FROM tasks
         WHERE id = :task_id
           AND user_id = :user_id
           AND deleted_at IS NULL
         ON CONFLICT(task_id) DO UPDATE
         SET last_at = excluded.last_at
         WHERE collect_log.last_at <= :threshold'
    );

    $stmt->bindValue(':task_id', $taskId, PDO::PARAM_INT);
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':now', $now, PDO::PARAM_INT);
    $stmt->bindValue(
        ':threshold',
        $now - $cooldown,
        PDO::PARAM_INT
    );

    $stmt->execute();

    return $stmt->rowCount() === 1;
}

/**
 * 次回収集までの待機秒数を取得する。
 */
function collectorGetRetryAfter(
    PDO $pdo,
    int $userId,
    int $taskId,
    int $now,
    int $cooldown
): int {
    collectorValidateTiming($now, $cooldown);

    $stmt = $pdo->prepare(
        'SELECT l.last_at
         FROM collect_log AS l
         INNER JOIN tasks AS t ON t.id = l.task_id
         WHERE t.id = :task_id
           AND t.user_id = :user_id
           AND t.deleted_at IS NULL'
    );

    $stmt->bindValue(':task_id', $taskId, PDO::PARAM_INT);
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->execute();

    $last = $stmt->fetchColumn();

    if ($last === false) {
        return 0;
    }

    $elapsed = $now - (int) $last;

    if ($elapsed < 0) {
        return $cooldown;
    }

    return max(0, $cooldown - $elapsed);
}
