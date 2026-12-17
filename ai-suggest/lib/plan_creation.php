<?php
declare(strict_types=1);

// 「AIで計画を作る・作り直す」の中身。画面（create_plan.php）から切り離し、テストで偽の Gemini を渡せるようにする。

require_once __DIR__ . '/suggestion_repository.php';
require_once __DIR__ . '/plan_generator.php';

// ホームのおすすめ（plannerGetSuggestions）と同じく、終わっていないタスクだけを対象にする
const PLAN_TARGET_TASK_STATUSES = ['pending', 'in_progress'];

/**
 * 本人の終わっていないタスクのうち、計画がまだないものを登録順に返す。
 * タスクごとに問い合わせず、1回の SQL でまとめて取る（N+1 を避ける）。
 */
function find_tasks_without_plan(PDO $pdo, int $user_id): array
{
    $statement = $pdo->prepare(
        'SELECT t.id AS task_id, t.title AS task_title, t.deadline
         FROM tasks AS t
         WHERE t.user_id = :user_id
           AND t.deleted_at IS NULL
           AND t.status IN (:status_pending, :status_in_progress)
           AND NOT EXISTS (
               SELECT 1 FROM task_plans AS p WHERE p.task_id = t.id
           )
         ORDER BY t.id ASC'
    );
    $statement->bindValue(':user_id', $user_id, PDO::PARAM_INT);
    $statement->bindValue(':status_pending', PLAN_TARGET_TASK_STATUSES[0], PDO::PARAM_STR);
    $statement->bindValue(':status_in_progress', PLAN_TARGET_TASK_STATUSES[1], PDO::PARAM_STR);
    $statement->execute();

    return $statement->fetchAll();
}

/**
 * 詳細画面で「AIで計画を作る」を出すためのタスクを1件返す。
 * 一覧（find_tasks_without_plan）と同じく、本人の終わっていないタスクで、計画がまだないときだけ返す。
 * 他人・削除済み・完了済み・計画ありのときは null（詳細画面は「タスクが見つかりません」になる）。
 */
function find_task_without_plan(PDO $pdo, int $user_id, int $task_id): ?array
{
    $task = plannerGetTask($pdo, $user_id, $task_id);
    if ($task === null
        || !in_array($task['status'], PLAN_TARGET_TASK_STATUSES, true)
        || plannerGetLatestPlan($pdo, $user_id, $task_id) !== null
    ) {
        return null;
    }
    return $task;
}

/**
 * タスクの計画を Gemini で作り、新しい計画として保存する（作り直しでも古い計画は残る）。
 * 成功：['ok' => true, 'task_id' => …]
 * 失敗：['ok' => false, 'error' => 理由]（理由は画面には出さず、ログ用）
 * $request_gemini は、テストで本物の Gemini を呼ばずに済むよう差し替えるためのもの。
 */
function create_plan_for_task(PDO $pdo, int $user_id, int $task_id, ?callable $request_gemini = null): array
{
    // 他人のタスク・削除済みのタスクは、ここで null になり Gemini も呼ばない
    $task = plannerGetTask($pdo, $user_id, $task_id);
    if ($task === null) {
        return ['ok' => false, 'error' => 'タスクが見つかりません'];
    }

    $generation_result = generate_plan(
        $task['title'],
        $task['memo'] ?? '',
        convert_deadline_to_date($task['deadline']),
        $task['summary'],
        $request_gemini
    );
    if ($generation_result['ok'] !== true) {
        return $generation_result;
    }

    // Gemini を待つ間にタスクが消された場合は、保存せず null が返る
    $plan_id = plannerSavePlan($pdo, $user_id, $task_id, $generation_result['plan'], time());
    if ($plan_id === null) {
        return ['ok' => false, 'error' => 'タスクが見つかりません'];
    }
    return ['ok' => true, 'task_id' => $task_id];
}

// DB の締切（UNIX タイムスタンプ）を、Gemini への指示文で使う日本時間の日付に直す
function convert_deadline_to_date(?int $deadline): ?DateTimeImmutable
{
    if ($deadline === null) {
        return null;
    }
    return (new DateTimeImmutable('@' . $deadline))->setTimezone(new DateTimeZone(SUGGESTION_TIMEZONE));
}
