<?php
declare(strict_types=1);

require_once __DIR__ . '/../../common/tests/test_helpers.php';
require_once __DIR__ . '/../../common/user.php';
require_once __DIR__ . '/../repositories/planner.php';
require_once __DIR__
    . '/../../ai-suggest/lib/generated_plan_parser.php';
require_once __DIR__
    . '/../../ai-suggest/lib/recommended_steps.php';

commonTestCreateEnvironment();

$pdo = getCommonPdo();
$now = time();
$userA = createCommonUser($pdo, $now);
$userB = createCommonUser($pdo, $now);

function plannerTestCreateTask(
    PDO $pdo,
    int $userId,
    string $title,
    int $now,
    string $status = 'pending'
): int {
    $stmt = $pdo->prepare(
        'INSERT INTO tasks (
            user_id, title, status, created_at, updated_at
         ) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$userId, $title, $status, $now, $now]);

    return (int) $pdo->lastInsertId();
}

function plannerTestCount(PDO $pdo): array
{
    return [
        (int) $pdo->query(
            'SELECT COUNT(*) FROM task_plans'
        )->fetchColumn(),
        (int) $pdo->query(
            'SELECT COUNT(*) FROM task_steps'
        )->fetchColumn(),
    ];
}

$taskA = plannerTestCreateTask($pdo, $userA, '英語学習', $now);
$taskB = plannerTestCreateTask($pdo, $userB, '数学学習', $now);
$taskDeleted = plannerTestCreateTask($pdo, $userA, '削除対象', $now);
$taskCompleted = plannerTestCreateTask(
    $pdo, $userA, '完了済み', $now, 'completed'
);

$parsed = parse_generated_plan(json_encode([
    'direction' => '基礎から復習する',
    'steps' => [
        [
            'title' => '単語帳を読む',
            'minutes' => 10,
            'type' => 'read',
            'reason' => '基礎を確認するため',
        ],
        [
            'title' => '確認問題を解く',
            'minutes' => 15,
            'type' => 'quiz',
            'reason' => '理解度を確認するため',
        ],
    ],
], JSON_THROW_ON_ERROR));

commonTestCheck('既存パーサーで生成結果を解析できる',
    $parsed['ok'] === true);

$plan = $parsed['plan'];

commonTestCheck('既存パーサーの結果を直接受け付ける',
    plannerValidatePlan($plan));

commonTestCheck('本人のタスクを取得できる',
    plannerGetTask($pdo, $userA, $taskA)['title'] === '英語学習');

commonTestCheck('他人のタスクを取得できない',
    plannerGetTask($pdo, $userA, $taskB) === null);

commonTestCheck('未生成の計画はnullを返す',
    plannerGetLatestPlan($pdo, $userA, $taskA) === null);

commonTestCheck('空の計画を拒否する',
    !plannerValidatePlan([]));

$invalid = $plan;
$invalid['steps'] = [];

commonTestCheck('ステップ0件を拒否する',
    !plannerValidatePlan($invalid));

$invalid['steps'] = array_fill(0, 9, $plan['steps'][0]);

commonTestCheck('ステップ9件を拒否する',
    !plannerValidatePlan($invalid));

$invalid = $plan;
$invalid['steps'][0]['minutes'] = '10';

commonTestCheck('文字列の所要時間を拒否する',
    !plannerValidatePlan($invalid));

$invalid['steps'][0]['minutes'] = 121;

commonTestCheck('121分のステップを拒否する',
    !plannerValidatePlan($invalid));

$invalid = $plan;
$invalid['steps'][0]['type'] = 'invalid';

commonTestCheck('不正な行動タイプを拒否する',
    !plannerValidatePlan($invalid));

$invalid = $plan;
$invalid['direction'] = str_repeat('あ', 301);

commonTestCheck('長すぎる計画方針を拒否する',
    !plannerValidatePlan($invalid));

commonTestCheck('未収集の場合はsummaryが空文字列になる',
    plannerGetTask($pdo, $userA, $taskA)['summary'] === '');

$infoStmt = $pdo->prepare(
    'INSERT INTO task_info (task_id, summary, collected_at)
     VALUES (?, ?, ?)'
);

$infoStmt->execute([$taskA, '古い収集結果', $now - 10]);
$infoStmt->execute([$taskA, '新しい収集結果', $now]);

commonTestCheck('最新の収集結果を取得できる',
    plannerGetTask($pdo, $userA, $taskA)['summary']
        === '新しい収集結果');

$infoStmt->execute([$taskA, '同一秒の最新結果', $now]);

commonTestCheck('同一秒の収集結果はID順で判定する',
    plannerGetTask($pdo, $userA, $taskA)['summary']
        === '同一秒の最新結果');

$infoStmt->execute([$taskB, '他人の収集結果', $now + 1]);

commonTestCheck('他人の収集結果が混入しない',
    plannerGetTask($pdo, $userA, $taskA)['summary']
        === '同一秒の最新結果');

$infoStmt->execute([$taskA, null, $now + 2]);

commonTestCheck('最新のsummaryがNULLなら空文字列になる',
    plannerGetTask($pdo, $userA, $taskA)['summary'] === '');

$planId = plannerSavePlan($pdo, $userA, $taskA, $plan, $now);

commonTestCheck('計画を保存できる',
    is_int($planId) && $planId > 0);

$saved = plannerGetLatestPlan($pdo, $userA, $taskA);
commonTestCheck('締切未設定の計画はdeadlineがNULLになる',
    array_key_exists('deadline', $saved)
        && $saved['deadline'] === null);

$deadline = $now + 86400;

$deadlineStmt = $pdo->prepare(
    'UPDATE tasks SET deadline = ? WHERE id = ?'
);
$deadlineStmt->execute([$deadline, $taskA]);

commonTestCheck('最新計画からタスクの締切を取得できる',
    plannerGetLatestPlan($pdo, $userA, $taskA)['deadline']
        === $deadline);

$steps = $saved['steps'];
$stepId = $steps[0]['step_id'];

commonTestCheck('保存した計画を取得できる',
    $saved['plan_id'] === $planId);

commonTestCheck('計画方針を保持する',
    $saved['direction'] === $plan['direction']);

commonTestCheck('全ステップを保存する',
    count($steps) === 2);

commonTestCheck('ステップを実行順に取得する',
    array_column($steps, 'order') === [1, 2]);

commonTestCheck('初期状態はnewになる',
    array_column($steps, 'status') === ['new', 'new']);

commonTestCheck('初期残り時間はNULLになる',
    array_column($steps, 'remaining_minutes') === [null, null]);

commonTestCheck('個別ステップを取得できる',
    plannerGetStep($pdo, $userA, $stepId)['task_id'] === $taskA);

commonTestCheck('他人の計画を保存できない',
    plannerSavePlan($pdo, $userA, $taskB, $plan, $now) === null);

commonTestCheck('他人の計画を取得できない',
    plannerGetLatestPlan($pdo, $userB, $taskA) === null);

commonTestCheck('他人のステップ一覧を取得できない',
    plannerGetSteps($pdo, $userB, $planId) === []);

commonTestCheck('他人の個別ステップを取得できない',
    plannerGetStep($pdo, $userB, $stepId) === null);

commonTestCheck('他人のステップを更新できない',
    !plannerUpdateStepStatus(
        $pdo, $userB, $stepId, 'completed', 0, $now
    ));

commonTestCheck('ステップを進行中に変更できる',
    plannerUpdateStepStatus(
        $pdo, $userA, $stepId, 'in_progress', 4, $now + 1
    ));

commonTestCheck('残り時間を保持する',
    plannerGetStep($pdo, $userA, $stepId)['remaining_minutes'] === 4);

commonTestCheck('予定時間を超える残り時間を拒否する',
    !plannerUpdateStepStatus(
        $pdo, $userA, $stepId, 'in_progress', 11, $now + 2
    ));

commonTestCheck('古い更新日時による変更を拒否する',
    !plannerUpdateStepStatus(
        $pdo, $userA, $stepId, 'in_progress', 5, $now
    ));

$recommendations = select_recommended_steps(
    plannerGetSuggestions($pdo, $userA), 5, 'read'
);

commonTestCheck('既存おすすめ選択処理に直接渡せる',
    count($recommendations) === 1
    && $recommendations[0]['step_id'] === $stepId
    && $recommendations[0]['minutes'] === 4);

commonTestCheck('ステップを完了できる',
    plannerUpdateStepStatus(
        $pdo, $userA, $stepId, 'completed', null, $now + 3
    ));

commonTestCheck('完了時の残り時間は0になる',
    plannerGetStep($pdo, $userA, $stepId)['remaining_minutes'] === 0);

commonTestCheck('ToDo本体の状態は変更しない',
    plannerGetTask($pdo, $userA, $taskA)['status'] === 'pending');

$recommendations = select_recommended_steps(
    plannerGetSuggestions($pdo, $userA), 20, 'active'
);

commonTestCheck('完了後は次のステップを提案する',
    count($recommendations) === 1
    && $recommendations[0]['step_id'] === $steps[1]['step_id']);

$newPlan = $plan;
$newPlan['direction'] = '新しい学習計画';

$newPlanId = plannerSavePlan(
    $pdo, $userA, $taskA, $newPlan, $now
);

commonTestCheck('同一秒でも新しい計画を保存できる',
    $newPlanId > $planId);

commonTestCheck('同一秒の場合はID順で最新計画を判定する',
    plannerGetLatestPlan($pdo, $userA, $taskA)['plan_id'] === $newPlanId);

commonTestCheck('過去の計画とステップを保持する',
    count(plannerGetSteps($pdo, $userA, $planId)) === 2);

plannerSavePlan($pdo, $userB, $taskB, $plan, $now);
plannerSavePlan($pdo, $userA, $taskCompleted, $plan, $now);
$deletedPlanId = plannerSavePlan(
    $pdo, $userA, $taskDeleted, $plan, $now
);
$deletedStepId = plannerGetSteps(
    $pdo, $userA, $deletedPlanId
)[0]['step_id'];

$stmt = $pdo->prepare(
    'UPDATE tasks SET deleted_at = ? WHERE id = ?'
);
$stmt->execute([$now, $taskDeleted]);

commonTestCheck('削除済みタスクを取得できない',
    plannerGetTask($pdo, $userA, $taskDeleted) === null);

commonTestCheck('削除済みタスクの計画を取得できない',
    plannerGetLatestPlan($pdo, $userA, $taskDeleted) === null);

commonTestCheck('削除済みタスクの計画を保存できない',
    plannerSavePlan($pdo, $userA, $taskDeleted, $plan, $now) === null);

commonTestCheck('削除済みタスクのステップを更新できない',
    !plannerUpdateStepStatus(
        $pdo, $userA, $deletedStepId, 'completed', 0, $now
    ));

commonTestCheck('おすすめ候補は本人の未完了タスクの最新計画のみ',
    array_column(
        plannerGetSuggestions($pdo, $userA), 'plan_id'
    ) === [$newPlanId]);

// 2件目のステップ保存を意図的に失敗させる。
$before = plannerTestCount($pdo);

$pdo->exec(
    "CREATE TEMP TRIGGER planner_test_failure
     BEFORE INSERT ON task_steps
     WHEN NEW.step_order = 2
     BEGIN
         SELECT RAISE(ABORT, 'test rollback');
     END"
);

$failed = false;

try {
    plannerSavePlan($pdo, $userA, $taskA, $plan, $now);
} catch (PDOException $exception) {
    $failed = true;
} finally {
    $pdo->exec('DROP TRIGGER planner_test_failure');
}

commonTestCheck('保存途中のDBエラーを検出する', $failed);

commonTestCheck('失敗時は計画と全ステップをロールバックする',
    plannerTestCount($pdo) === $before);

commonTestCheck('失敗後にトランザクションが残らない',
    !$pdo->inTransaction());

commonTestCheck('外部キー制約に違反していない',
    $pdo->query('PRAGMA foreign_key_check')->fetchAll() === []);

commonTestCheck('DBの整合性を維持する',
    $pdo->query('PRAGMA integrity_check')->fetchColumn() === 'ok');

commonTestFinish();
