<?php

require_once __DIR__ . '/../database/connection.php';

// 削除されていない自分のタスクを登録順に取得する
function todoGetTasks(int $userId): array
{
    $pdo = getCommonPdo();

    $stmt = $pdo->prepare(
        'SELECT id, title, memo, deadline, priority,
                status, created_at, updated_at
         FROM tasks
         WHERE user_id = :user_id
           AND deleted_at IS NULL
         ORDER BY id ASC'
    );

    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

// ホーム表示用に未完了タスクを最大3件取得する
function todoGetPreviewTasks(int $userId): array
{
    $pdo = getCommonPdo();

    $stmt = $pdo->prepare(
        "SELECT id, title, deadline, priority, status
         FROM tasks
         WHERE user_id = :user_id
           AND deleted_at IS NULL
           AND status IN ('pending', 'in_progress')
         ORDER BY
             CASE priority
                 WHEN 'high' THEN 1
                 WHEN 'medium' THEN 2
                 WHEN 'low' THEN 3
             END ASC,
             CASE WHEN deadline IS NULL THEN 1 ELSE 0 END ASC,
             deadline ASC,
             id ASC
         LIMIT 3"
    );

    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

// 所有者が一致する有効なタスクだけを取得する
function todoGetTask(int $userId, int $taskId): ?array
{
    $pdo = getCommonPdo();

    $stmt = $pdo->prepare(
        'SELECT id, title, memo, deadline, priority,
                status, created_at, updated_at
         FROM tasks
         WHERE id = :id
           AND user_id = :user_id
           AND deleted_at IS NULL'
    );

    $stmt->bindValue(':id', $taskId, PDO::PARAM_INT);
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->execute();

    $task = $stmt->fetch();

    return $task === false ? null : $task;
}

// 登録・編集で共通するパラメータを設定する
function todoBindTaskValues(
    PDOStatement $stmt,
    string $title,
    string $description,
    ?int $deadline,
    string $priority
): void {
    $stmt->bindValue(':title', $title, PDO::PARAM_STR);

    $stmt->bindValue(
        ':memo',
        $description === '' ? null : $description,
        $description === '' ? PDO::PARAM_NULL : PDO::PARAM_STR
    );

    $stmt->bindValue(
        ':deadline',
        $deadline,
        $deadline === null ? PDO::PARAM_NULL : PDO::PARAM_INT
    );

    $stmt->bindValue(':priority', $priority, PDO::PARAM_STR);
}

// 新しいタスクを登録する
function todoCreateTask(
    int $userId,
    string $title,
    string $description,
    ?int $deadline,
    string $priority
): int {
    $pdo = getCommonPdo();
    $now = time();

    $stmt = $pdo->prepare(
        'INSERT INTO tasks (
            user_id,
            title,
            memo,
            deadline,
            priority,
            created_at,
            updated_at
         ) VALUES (
            :user_id,
            :title,
            :memo,
            :deadline,
            :priority,
            :created_at,
            :updated_at
         )'
    );

    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);

    todoBindTaskValues(
        $stmt,
        $title,
        $description,
        $deadline,
        $priority
    );

    $stmt->bindValue(':created_at', $now, PDO::PARAM_INT);
    $stmt->bindValue(':updated_at', $now, PDO::PARAM_INT);

    $stmt->execute();

    return (int) $pdo->lastInsertId();
}

// 進捗状態や登録日時を維持したまま編集する
function todoUpdateTask(
    int $userId,
    int $taskId,
    string $title,
    string $description,
    ?int $deadline,
    string $priority
): bool {
    $pdo = getCommonPdo();

    $stmt = $pdo->prepare(
        'UPDATE tasks
         SET title = :title,
             memo = :memo,
             deadline = :deadline,
             priority = :priority,
             updated_at = :updated_at
         WHERE id = :id
           AND user_id = :user_id
           AND deleted_at IS NULL'
    );

    $stmt->bindValue(':id', $taskId, PDO::PARAM_INT);
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);

    todoBindTaskValues(
        $stmt,
        $title,
        $description,
        $deadline,
        $priority
    );

    $stmt->bindValue(':updated_at', time(), PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->rowCount() === 1;
}

// 関連データを保持するため、物理削除ではなく論理削除する
function todoDeleteTask(int $userId, int $taskId): bool
{
    $pdo = getCommonPdo();
    $now = time();

    $stmt = $pdo->prepare(
        'UPDATE tasks
         SET deleted_at = :deleted_at,
             updated_at = :updated_at
         WHERE id = :id
           AND user_id = :user_id
           AND deleted_at IS NULL'
    );

    $stmt->bindValue(':id', $taskId, PDO::PARAM_INT);
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':deleted_at', $now, PDO::PARAM_INT);
    $stmt->bindValue(':updated_at', $now, PDO::PARAM_INT);

    $stmt->execute();

    return $stmt->rowCount() === 1;
}
