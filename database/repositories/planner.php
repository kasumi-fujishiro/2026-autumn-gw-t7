<?php
declare(strict_types=1);

require_once __DIR__ . '/../connection.php';
require_once __DIR__ . '/planner_write.php';

/**
 * 本人の有効なタスクを取得する。
 */
function plannerGetTask(
    PDO $pdo,
    int $userId,
    int $taskId
): ?array {
    $stmt = $pdo->prepare(
        'SELECT t.id, t.title, t.memo, t.deadline,
                t.priority, t.status,
                COALESCE((
                    SELECT i.summary
                    FROM task_info AS i
                    WHERE i.task_id = t.id
                    ORDER BY i.collected_at DESC, i.id DESC
                    LIMIT 1
                ), \'\') AS summary
         FROM tasks AS t
         WHERE t.id = :task_id
           AND t.user_id = :user_id
           AND t.deleted_at IS NULL'
    );

    $stmt->bindValue(':task_id', $taskId, PDO::PARAM_INT);
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->execute();

    $task = $stmt->fetch();

    return $task === false ? null : $task;
}

/**
 * 最新の計画を取得する。
 */
function plannerGetLatestPlan(
    PDO $pdo,
    int $userId,
    int $taskId
): ?array {
    $stmt = $pdo->prepare(
        'SELECT p.id AS plan_id, p.task_id,
                t.title AS task_title, t.deadline,
                p.direction, p.created_at
         FROM task_plans AS p
         INNER JOIN tasks AS t ON t.id = p.task_id
         WHERE t.id = :task_id
           AND t.user_id = :user_id
           AND t.deleted_at IS NULL
         ORDER BY p.created_at DESC, p.id DESC
         LIMIT 1'
    );

    $stmt->bindValue(':task_id', $taskId, PDO::PARAM_INT);
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->execute();

    $plan = $stmt->fetch();

    if ($plan === false) {
        return null;
    }

    $plan['steps'] = plannerGetSteps(
        $pdo,
        $userId,
        (int) $plan['plan_id']
    );

    return $plan;
}

/**
 * 計画内のステップを実行順に取得する。
 */
function plannerGetSteps(
    PDO $pdo,
    int $userId,
    int $planId
): array {
    $stmt = $pdo->prepare(
        'SELECT s.id AS step_id, s.plan_id,
                s.step_order AS "order",
                s.title, s.minutes,
                s.remaining_minutes,
                s.type, s.reason, s.status
         FROM task_steps AS s
         INNER JOIN task_plans AS p ON p.id = s.plan_id
         INNER JOIN tasks AS t ON t.id = p.task_id
         WHERE p.id = :plan_id
           AND t.user_id = :user_id
           AND t.deleted_at IS NULL
         ORDER BY s.step_order ASC'
    );

    $stmt->bindValue(':plan_id', $planId, PDO::PARAM_INT);
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

/**
 * 本人の個別ステップを取得する。
 */
function plannerGetStep(
    PDO $pdo,
    int $userId,
    int $stepId
): ?array {
    $stmt = $pdo->prepare(
        'SELECT s.id AS step_id, s.plan_id,
                p.task_id, s.step_order AS "order",
                s.title, s.minutes,
                s.remaining_minutes,
                s.type, s.reason, s.status
         FROM task_steps AS s
         INNER JOIN task_plans AS p ON p.id = s.plan_id
         INNER JOIN tasks AS t ON t.id = p.task_id
         WHERE s.id = :step_id
           AND t.user_id = :user_id
           AND t.deleted_at IS NULL'
    );

    $stmt->bindValue(':step_id', $stepId, PDO::PARAM_INT);
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->execute();

    $step = $stmt->fetch();

    return $step === false ? null : $step;
}

/**
 * 既存のおすすめステップ選択処理に渡せる形式で
 * 未完了タスクの最新計画をまとめて取得する。
 */
function plannerGetSuggestions(
    PDO $pdo,
    int $userId
): array {
    $stmt = $pdo->prepare(
        'SELECT t.id AS task_id,
                t.title AS task_title, t.deadline,
                p.id AS plan_id, p.direction,
                p.created_at,
                s.id AS step_id,
                s.step_order AS "order",
                s.title, s.minutes,
                s.remaining_minutes,
                s.type, s.reason,
                s.status
         FROM tasks AS t
         INNER JOIN task_plans AS p
             ON p.id = (
                 SELECT p2.id
                 FROM task_plans AS p2
                 WHERE p2.task_id = t.id
                 ORDER BY p2.created_at DESC, p2.id DESC
                 LIMIT 1
             )
         INNER JOIN task_steps AS s ON s.plan_id = p.id
         WHERE t.user_id = :user_id
           AND t.deleted_at IS NULL
           AND t.status IN (\'pending\', \'in_progress\')
         ORDER BY t.id ASC, s.step_order ASC'
    );

    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->execute();

    $suggestions = [];

    foreach ($stmt->fetchAll() as $row) {
        $taskId = (int) $row['task_id'];

        if (!isset($suggestions[$taskId])) {
            $suggestions[$taskId] = [
                'task_id' => $taskId,
                'task_title' => $row['task_title'],
                'deadline' => $row['deadline'] === null
                    ? null
                    : (int) $row['deadline'],
                'plan_id' => (int) $row['plan_id'],
                'direction' => $row['direction'],
                'created_at' => (int) $row['created_at'],
                'steps' => [],
            ];
        }

        $suggestions[$taskId]['steps'][] = [
            'step_id' => (int) $row['step_id'],
            'order' => (int) $row['order'],
            'title' => $row['title'],
            'minutes' => (int) $row['minutes'],
            'remaining_minutes' => $row['remaining_minutes'] === null
                ? null
                : (int) $row['remaining_minutes'],
            'type' => $row['type'],
            'reason' => $row['reason'],
            'status' => $row['status'],
        ];
    }

    return array_values($suggestions);
}
