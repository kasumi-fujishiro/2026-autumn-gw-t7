<?php
declare(strict_types=1);

// 保存容量を無制限にしないための暫定上限。
const LEARNING_DB_MAX_TITLE_LENGTH = 200;
const LEARNING_DB_MAX_TYPE_LENGTH = 50;
const LEARNING_DB_MAX_CONTENT_BYTES = 1048576;
const LEARNING_DB_MAX_RESULT_BYTES = 65536;

function learningValidateContent(
    string $title,
    string $contentType,
    string $content,
    int $createdAt
): void {
    foreach ([$title, $contentType, $content] as $value) {
        if (
            !mb_check_encoding($value, 'UTF-8')
            || str_contains($value, "\0")
            || trim($value) === ''
        ) {
            throw new InvalidArgumentException(
                '学習教材の形式が不正です。'
            );
        }
    }

    if (
        mb_strlen(trim($title), 'UTF-8')
            > LEARNING_DB_MAX_TITLE_LENGTH
        || mb_strlen(trim($contentType), 'UTF-8')
            > LEARNING_DB_MAX_TYPE_LENGTH
        || strlen($content) > LEARNING_DB_MAX_CONTENT_BYTES
        || $createdAt <= 0
    ) {
        throw new InvalidArgumentException(
            '学習教材の保存条件が不正です。'
        );
    }
}

/**
 * 本人のステップに教材を追加する。
 */
function learningSaveContent(
    PDO $pdo,
    int $userId,
    int $stepId,
    string $title,
    string $contentType,
    string $content,
    int $createdAt
): ?int {
    learningValidateContent(
        $title, $contentType, $content, $createdAt
    );

    $stmt = $pdo->prepare(
        'INSERT INTO learning_contents (
            step_id, title, content_type, content, created_at
         )
         SELECT s.id, :title, :content_type, :content, :created_at
         FROM task_steps AS s
         INNER JOIN task_plans AS p ON p.id = s.plan_id
         INNER JOIN tasks AS t ON t.id = p.task_id
         WHERE s.id = :step_id
           AND t.user_id = :user_id
           AND t.deleted_at IS NULL'
    );

    $stmt->bindValue(':step_id', $stepId, PDO::PARAM_INT);
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':title', trim($title), PDO::PARAM_STR);
    $stmt->bindValue(':content_type', trim($contentType), PDO::PARAM_STR);
    $stmt->bindValue(':content', $content, PDO::PARAM_STR);
    $stmt->bindValue(':created_at', $createdAt, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->rowCount() === 1
        ? (int) $pdo->lastInsertId()
        : null;
}

/**
 * 共通教材を登録する。
 * 信頼できるサーバー側の教材登録処理専用。
 */
function learningSaveSharedContent(
    PDO $pdo,
    string $title,
    string $contentType,
    string $content,
    int $createdAt
): int {
    learningValidateContent(
        $title, $contentType, $content, $createdAt
    );

    $stmt = $pdo->prepare(
        'INSERT INTO learning_contents (
            step_id, title, content_type, content, created_at
         ) VALUES (
            NULL, :title, :content_type, :content, :created_at
         )'
    );

    $stmt->bindValue(':title', trim($title), PDO::PARAM_STR);
    $stmt->bindValue(':content_type', trim($contentType), PDO::PARAM_STR);
    $stmt->bindValue(':content', $content, PDO::PARAM_STR);
    $stmt->bindValue(':created_at', $createdAt, PDO::PARAM_INT);
    $stmt->execute();

    return (int) $pdo->lastInsertId();
}

/**
 * 学習開始を記録する。
 */
function learningStart(
    PDO $pdo,
    int $userId,
    int $contentId,
    int $startedAt
): ?int {
    if ($startedAt <= 0) {
        throw new InvalidArgumentException(
            '学習開始日時が不正です。'
        );
    }

    $stmt = $pdo->prepare(
        'INSERT INTO learning_history (
            user_id, content_id, started_at
         )
         SELECT :user_id, c.id, :started_at
         FROM learning_contents AS c
         LEFT JOIN task_steps AS s ON s.id = c.step_id
         LEFT JOIN task_plans AS p ON p.id = s.plan_id
         LEFT JOIN tasks AS t ON t.id = p.task_id
         WHERE c.id = :content_id
           AND EXISTS (
               SELECT 1 FROM users WHERE id = :user_id
           )
           AND (
               c.step_id IS NULL
               OR (
                   t.user_id = :user_id
                   AND t.deleted_at IS NULL
               )
           )'
    );

    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':content_id', $contentId, PDO::PARAM_INT);
    $stmt->bindValue(':started_at', $startedAt, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->rowCount() === 1
        ? (int) $pdo->lastInsertId()
        : null;
}

/**
 * 学習終了を記録する。
 * 経過時間はDB内の開始日時から算出する。
 */
function learningComplete(
    PDO $pdo,
    int $userId,
    int $historyId,
    ?string $result,
    int $completedAt
): bool {
    if (
        $completedAt <= 0
        || ($result !== null && (
            !mb_check_encoding($result, 'UTF-8')
            || str_contains($result, "\0")
            || strlen($result) > LEARNING_DB_MAX_RESULT_BYTES
        ))
    ) {
        throw new InvalidArgumentException(
            '学習終了データが不正です。'
        );
    }

    $stmt = $pdo->prepare(
        'UPDATE learning_history
         SET result = :result,
             completed_at = :completed_at,
             elapsed_seconds = :completed_at - started_at
         WHERE id = :history_id
           AND user_id = :user_id
           AND completed_at IS NULL
           AND started_at <= :completed_at
           AND EXISTS (
               SELECT 1
               FROM learning_contents AS c
               LEFT JOIN task_steps AS s ON s.id = c.step_id
               LEFT JOIN task_plans AS p ON p.id = s.plan_id
               LEFT JOIN tasks AS t ON t.id = p.task_id
               WHERE c.id = learning_history.content_id
                 AND (
                     c.step_id IS NULL
                     OR (
                         t.user_id = :user_id
                         AND t.deleted_at IS NULL
                     )
                 )
           )'
    );

    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':history_id', $historyId, PDO::PARAM_INT);
    $stmt->bindValue(':completed_at', $completedAt, PDO::PARAM_INT);
    $stmt->bindValue(
        ':result',
        $result,
        $result === null ? PDO::PARAM_NULL : PDO::PARAM_STR
    );
    $stmt->execute();

    return $stmt->rowCount() === 1;
}
