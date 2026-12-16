<?php
declare(strict_types=1);

const PLANNER_MAX_STEPS = 8;
const PLANNER_MAX_MINUTES = 120;
const PLANNER_MAX_DIRECTION_LENGTH = 300;
const PLANNER_MAX_TITLE_LENGTH = 100;
const PLANNER_MAX_REASON_LENGTH = 200;
const PLANNER_STEP_TYPES = ['read', 'quiz', 'write', 'choose'];
const PLANNER_STEP_STATUSES = ['new', 'in_progress', 'completed'];

/**
 * AI生成結果をDB保存前に検証する。
 */
function plannerValidateText(
    mixed $value,
    int $maxLength
): bool {
    return is_string($value)
        && mb_check_encoding($value, 'UTF-8')
        && !str_contains($value, "\0")
        && trim($value) !== ''
        && mb_strlen(trim($value), 'UTF-8') <= $maxLength;
}

function plannerValidatePlan(array $plan): bool
{
    if (
        !plannerValidateText(
            $plan['direction'] ?? null,
            PLANNER_MAX_DIRECTION_LENGTH
        )
        || !is_array($plan['steps'] ?? null)
        || !array_is_list($plan['steps'])
        || count($plan['steps']) < 1
        || count($plan['steps']) > PLANNER_MAX_STEPS
    ) {
        return false;
    }

    foreach ($plan['steps'] as $step) {
        if (
            !is_array($step)
            || !plannerValidateText(
                $step['title'] ?? null,
                PLANNER_MAX_TITLE_LENGTH
            )
            || !is_int($step['minutes'] ?? null)
            || $step['minutes'] < 1
            || $step['minutes'] > PLANNER_MAX_MINUTES
            || !in_array(
                $step['type'] ?? null,
                PLANNER_STEP_TYPES,
                true
            )
            || !plannerValidateText(
                $step['reason'] ?? null,
                PLANNER_MAX_REASON_LENGTH
            )
        ) {
            return false;
        }
    }

    return true;
}

/**
 * 計画とステップを一括保存する。
 * 保存できないタスクの場合はnullを返す。
 */
function plannerSavePlan(
    PDO $pdo,
    int $userId,
    int $taskId,
    array $plan,
    int $createdAt
): ?int {
    if (!plannerValidatePlan($plan) || $createdAt <= 0) {
        throw new InvalidArgumentException(
            '行動計画の形式が不正です。'
        );
    }

    if ($pdo->inTransaction()) {
        throw new RuntimeException(
            '既存のトランザクション内では保存できません。'
        );
    }

    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO task_plans (
                task_id, direction, created_at
             )
             SELECT id, :direction, :created_at
             FROM tasks
             WHERE id = :task_id
               AND user_id = :user_id
               AND deleted_at IS NULL'
        );

        $stmt->bindValue(
            ':direction',
            trim($plan['direction']),
            PDO::PARAM_STR
        );
        $stmt->bindValue(':created_at', $createdAt, PDO::PARAM_INT);
        $stmt->bindValue(':task_id', $taskId, PDO::PARAM_INT);
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->execute();

        if ($stmt->rowCount() !== 1) {
            $pdo->rollBack();
            return null;
        }

        $planId = (int) $pdo->lastInsertId();

        $stepStmt = $pdo->prepare(
            'INSERT INTO task_steps (
                plan_id, title, step_order,
                minutes, remaining_minutes,
                type, reason, status,
                created_at, updated_at
             ) VALUES (
                :plan_id, :title, :step_order,
                :minutes, NULL,
                :type, :reason, \'new\',
                :created_at, :updated_at
             )'
        );

        foreach ($plan['steps'] as $index => $step) {
            $stepStmt->bindValue(':plan_id', $planId, PDO::PARAM_INT);
            $stepStmt->bindValue(':title', trim($step['title']), PDO::PARAM_STR);
            $stepStmt->bindValue(':step_order', $index + 1, PDO::PARAM_INT);
            $stepStmt->bindValue(':minutes', $step['minutes'], PDO::PARAM_INT);
            $stepStmt->bindValue(':type', $step['type'], PDO::PARAM_STR);
            $stepStmt->bindValue(':reason', trim($step['reason']), PDO::PARAM_STR);
            $stepStmt->bindValue(':created_at', $createdAt, PDO::PARAM_INT);
            $stepStmt->bindValue(':updated_at', $createdAt, PDO::PARAM_INT);
            $stepStmt->execute();
        }

        $pdo->commit();

        return $planId;
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $exception;
    }
}

/**
 * 本人のステップの状態と残り時間を更新する。
 * タスク自体の状態は変更しない。
 */
function plannerUpdateStepStatus(
    PDO $pdo,
    int $userId,
    int $stepId,
    string $status,
    ?int $remainingMinutes,
    int $updatedAt
): bool {
    if (
        !in_array($status, PLANNER_STEP_STATUSES, true)
        || $updatedAt <= 0
        || ($remainingMinutes !== null
            && ($remainingMinutes < 0
                || $remainingMinutes > PLANNER_MAX_MINUTES))
    ) {
        throw new InvalidArgumentException(
            'ステップの更新内容が不正です。'
        );
    }

    if ($status === 'completed') {
        $remainingMinutes = 0;
    } elseif ($status === 'new') {
        $remainingMinutes = null;
    }

    $stmt = $pdo->prepare(
        'UPDATE task_steps
         SET status = :status,
             remaining_minutes = :remaining,
             updated_at = :updated_at
         WHERE id = :step_id
           AND updated_at <= :updated_at
           AND (:remaining IS NULL OR :remaining <= minutes)
           AND EXISTS (
               SELECT 1
               FROM task_plans AS p
               INNER JOIN tasks AS t ON t.id = p.task_id
               WHERE p.id = task_steps.plan_id
                 AND t.user_id = :user_id
                 AND t.deleted_at IS NULL
           )'
    );

    $stmt->bindValue(':status', $status, PDO::PARAM_STR);
    $stmt->bindValue(
        ':remaining',
        $remainingMinutes,
        $remainingMinutes === null
            ? PDO::PARAM_NULL
            : PDO::PARAM_INT
    );
    $stmt->bindValue(':updated_at', $updatedAt, PDO::PARAM_INT);
    $stmt->bindValue(':step_id', $stepId, PDO::PARAM_INT);
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->rowCount() === 1;
}
