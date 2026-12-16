<?php
declare(strict_types=1);

require_once __DIR__ . '/../connection.php';

const PROGRESS_STATUSES = [
    'pending', 'in_progress', 'completed'
];

const PROGRESS_MAX_TITLE_LENGTH = 200;
const PROGRESS_MAX_NOTE_LENGTH = 2000;
const PROGRESS_MAX_SOURCE_LENGTH = 50;
const PROGRESS_MAX_LIST_LIMIT = 100;

function progressValidateText(
    string $value,
    int $maxLength
): bool {
    return mb_check_encoding($value, 'UTF-8')
        && !str_contains($value, "\0")
        && trim($value) !== ''
        && mb_strlen(trim($value), 'UTF-8') <= $maxLength;
}

/**
 * 本人のタスクの進捗状況を集計する。
 */
function progressGetSummary(
    PDO $pdo,
    int $userId
): array {
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) AS total,
                COALESCE(SUM(status = \'pending\'), 0)
                    AS pending,
                COALESCE(SUM(status = \'in_progress\'), 0)
                    AS in_progress,
                COALESCE(SUM(status = \'completed\'), 0)
                    AS completed
         FROM tasks
         WHERE user_id = :user_id
           AND deleted_at IS NULL'
    );

    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->execute();

    $summary = array_map('intval', $stmt->fetch());

    $summary['completion_rate'] = $summary['total'] === 0
        ? 0
        : (int) round(
            $summary['completed'] / $summary['total'] * 100
        );

    return $summary;
}

/**
 * 本人の進捗履歴を記録する。
 * タスクやステップの現在状態は変更しない。
 */
function progressRecord(
    PDO $pdo,
    int $userId,
    int $taskId,
    ?int $stepId,
    string $title,
    string $status,
    ?string $sourceType,
    ?string $note,
    int $recordedAt
): ?int {
    if (
        !progressValidateText($title, PROGRESS_MAX_TITLE_LENGTH)
        || !in_array($status, PROGRESS_STATUSES, true)
        || ($sourceType !== null
            && !progressValidateText(
                $sourceType, PROGRESS_MAX_SOURCE_LENGTH
            ))
        || ($note !== null
            && !progressValidateText(
                $note, PROGRESS_MAX_NOTE_LENGTH
            ))
        || $recordedAt <= 0
    ) {
        throw new InvalidArgumentException(
            '進捗履歴の形式が不正です。'
        );
    }

    $stmt = $pdo->prepare(
        'INSERT INTO progress_history (
            task_id, step_id, title, status,
            source_type, note, recorded_at
         )
         SELECT t.id, :step_id, :title, :status,
                :source_type, :note, :recorded_at
         FROM tasks AS t
         WHERE t.id = :task_id
           AND t.user_id = :user_id
           AND t.deleted_at IS NULL
           AND (
               :step_id IS NULL
               OR EXISTS (
                   SELECT 1
                   FROM task_steps AS s
                   INNER JOIN task_plans AS p
                       ON p.id = s.plan_id
                   WHERE s.id = :step_id
                     AND p.task_id = t.id
               )
           )'
    );

    $stmt->bindValue(':task_id', $taskId, PDO::PARAM_INT);
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->bindValue(
        ':step_id',
        $stepId,
        $stepId === null ? PDO::PARAM_NULL : PDO::PARAM_INT
    );
    $stmt->bindValue(':title', trim($title), PDO::PARAM_STR);
    $stmt->bindValue(':status', $status, PDO::PARAM_STR);
    $stmt->bindValue(
        ':source_type',
        $sourceType === null ? null : trim($sourceType),
        $sourceType === null ? PDO::PARAM_NULL : PDO::PARAM_STR
    );
    $stmt->bindValue(
        ':note',
        $note === null ? null : trim($note),
        $note === null ? PDO::PARAM_NULL : PDO::PARAM_STR
    );
    $stmt->bindValue(':recorded_at', $recordedAt, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->rowCount() === 1
        ? (int) $pdo->lastInsertId()
        : null;
}

/**
 * 本人の進捗履歴を新しい順に取得する。
 */
function progressGetHistory(
    PDO $pdo,
    int $userId,
    ?int $taskId = null,
    int $limit = 50
): array {
    if ($limit < 1 || $limit > PROGRESS_MAX_LIST_LIMIT) {
        throw new InvalidArgumentException(
            '進捗履歴の取得件数が不正です。'
        );
    }

    $stmt = $pdo->prepare(
        'SELECT h.*
         FROM progress_history AS h
         INNER JOIN tasks AS t ON t.id = h.task_id
         WHERE t.user_id = :user_id
           AND t.deleted_at IS NULL
           AND (:task_id IS NULL OR t.id = :task_id)
         ORDER BY h.recorded_at DESC, h.id DESC
         LIMIT :limit'
    );

    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->bindValue(
        ':task_id',
        $taskId,
        $taskId === null ? PDO::PARAM_NULL : PDO::PARAM_INT
    );
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}
