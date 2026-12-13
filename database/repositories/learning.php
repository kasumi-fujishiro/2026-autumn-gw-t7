<?php
declare(strict_types=1);

require_once __DIR__ . '/../connection.php';
require_once __DIR__ . '/learning_write.php';

/**
 * 本人の教材または共通教材を取得する。
 */
function learningGetContent(
    PDO $pdo,
    int $userId,
    int $contentId
): ?array {
    $stmt = $pdo->prepare(
        'SELECT c.*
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

    $stmt->bindValue(':content_id', $contentId, PDO::PARAM_INT);
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->execute();

    $content = $stmt->fetch();

    return $content === false ? null : $content;
}

/**
 * 本人のステップに紐づく教材を取得する。
 */
function learningGetStepContents(
    PDO $pdo,
    int $userId,
    int $stepId
): array {
    $stmt = $pdo->prepare(
        'SELECT c.*
         FROM learning_contents AS c
         INNER JOIN task_steps AS s ON s.id = c.step_id
         INNER JOIN task_plans AS p ON p.id = s.plan_id
         INNER JOIN tasks AS t ON t.id = p.task_id
         WHERE s.id = :step_id
           AND t.user_id = :user_id
           AND t.deleted_at IS NULL
         ORDER BY c.created_at DESC, c.id DESC'
    );

    $stmt->bindValue(':step_id', $stepId, PDO::PARAM_INT);
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

/**
 * 共通教材を取得する。
 */
function learningGetSharedContents(
    PDO $pdo,
    int $userId
): array {
    $stmt = $pdo->prepare(
        'SELECT c.*
         FROM learning_contents AS c
         WHERE c.step_id IS NULL
           AND EXISTS (
               SELECT 1 FROM users WHERE id = :user_id
           )
         ORDER BY c.created_at DESC, c.id DESC'
    );

    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

/**
 * 本人の個別学習履歴を取得する。
 */
function learningGetHistoryEntry(
    PDO $pdo,
    int $userId,
    int $historyId
): ?array {
    $stmt = $pdo->prepare(
        'SELECT h.*, c.title, c.content_type, c.step_id
         FROM learning_history AS h
         INNER JOIN learning_contents AS c
             ON c.id = h.content_id
         LEFT JOIN task_steps AS s ON s.id = c.step_id
         LEFT JOIN task_plans AS p ON p.id = s.plan_id
         LEFT JOIN tasks AS t ON t.id = p.task_id
         WHERE h.id = :history_id
           AND h.user_id = :user_id
           AND (
               c.step_id IS NULL
               OR (
                   t.user_id = :user_id
                   AND t.deleted_at IS NULL
               )
           )'
    );

    $stmt->bindValue(':history_id', $historyId, PDO::PARAM_INT);
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->execute();

    $history = $stmt->fetch();

    return $history === false ? null : $history;
}

/**
 * 本人の学習履歴を新しい順に取得する。
 */
function learningGetHistory(
    PDO $pdo,
    int $userId,
    int $limit = 50
): array {
    if ($limit < 1 || $limit > 100) {
        throw new InvalidArgumentException(
            '学習履歴の取得件数が不正です。'
        );
    }

    $stmt = $pdo->prepare(
        'SELECT h.*, c.title, c.content_type, c.step_id
         FROM learning_history AS h
         INNER JOIN learning_contents AS c
             ON c.id = h.content_id
         LEFT JOIN task_steps AS s ON s.id = c.step_id
         LEFT JOIN task_plans AS p ON p.id = s.plan_id
         LEFT JOIN tasks AS t ON t.id = p.task_id
         WHERE h.user_id = :user_id
           AND (
               c.step_id IS NULL
               OR (
                   t.user_id = :user_id
                   AND t.deleted_at IS NULL
               )
           )
         ORDER BY h.started_at DESC, h.id DESC
         LIMIT :limit'
    );

    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}
