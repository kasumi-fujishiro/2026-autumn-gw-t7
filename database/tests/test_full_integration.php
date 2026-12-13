<?php
declare(strict_types=1);

require_once __DIR__ . '/../../common/tests/test_helpers.php';
require_once __DIR__ . '/../../common/user.php';
require_once __DIR__ . '/../../todo/repository.php';
require_once __DIR__ . '/../repositories/collector.php';
require_once __DIR__ . '/../repositories/planner.php';
require_once __DIR__ . '/../repositories/learning.php';
require_once __DIR__ . '/../repositories/notification.php';
require_once __DIR__ . '/../repositories/progress.php';

commonTestCreateEnvironment();

$pdo = getCommonPdo();
$now = time();

$userA = createCommonUser($pdo, $now);
$userB = createCommonUser($pdo, $now);

commonTestCheck('全リポジトリを同一プロセスで読み込める',
    $pdo instanceof PDO);

commonTestCheck('異なるユーザーを識別できる',
    $userA !== $userB);

// 共通DBに検証用のToDoを登録する。
$stmt = $pdo->prepare(
    'INSERT INTO tasks (
        user_id, title, priority, created_at, updated_at
     ) VALUES (?, ?, ?, ?, ?)'
);

$stmt->execute([
    $userA, '英語の復習', 'high', $now, $now
]);

$taskId = (int) $pdo->lastInsertId();

commonTestCheck('ToDo一覧で登録したタスクを取得できる',
    in_array(
        $taskId,
        array_column(todoGetTasks($userA), 'id'),
        true
    ));

commonTestCheck('ホーム向け取得処理とToDoが連携する',
    in_array(
        $taskId,
        array_column(todoGetPreviewTasks($userA), 'id'),
        true
    ));

commonTestCheck('他ユーザーのホームには表示されない',
    todoGetPreviewTasks($userB) === []);

commonTestCheck('情報収集機能から同じタスクを取得できる',
    collectorGetTask($pdo, $userA, $taskId) !== null);

$info = [
    'summary' => '英単語と英文法を復習する。',
    'key_points' => ['英単語', '英文法'],
    'first_step' => '英単語を確認する。',
    'sources' => [],
];

commonTestCheck('情報収集結果を保存できる',
    collectorSaveInfo(
        $pdo, $userA, $taskId, $info, $now
    ));

commonTestCheck('保存した情報収集結果を取得できる',
    collectorGetLatestInfo(
        $pdo, $userA, $taskId
    )['summary'] === $info['summary']);

commonTestCheck('行動提案機能から同じタスクを取得できる',
    plannerGetTask($pdo, $userA, $taskId) !== null);

$plan = [
    'direction' => '英単語と英文法を順番に確認する。',
    'steps' => [
        [
            'title' => '英単語の確認',
            'minutes' => 5,
            'type' => 'quiz',
            'reason' => '基本語彙を復習するため。',
        ],
        [
            'title' => '英文法の確認',
            'minutes' => 10,
            'type' => 'read',
            'reason' => '文法の理解を深めるため。',
        ],
    ],
];

$planId = plannerSavePlan(
    $pdo, $userA, $taskId, $plan, $now
);

commonTestCheck('同じタスクに行動計画を保存できる',
    is_int($planId) && $planId > 0);

$steps = plannerGetSteps($pdo, $userA, $planId);
$stepId = $steps[0]['step_id'];

commonTestCheck('行動計画のステップを取得できる',
    count($steps) === 2);

$contentId = learningSaveContent(
    $pdo, $userA, $stepId,
    '英単語クイズ', 'quiz', '英単語の確認問題', $now
);

commonTestCheck('行動提案のステップに教材を登録できる',
    is_int($contentId) && $contentId > 0);

$historyId = learningStart(
    $pdo, $userA, $contentId, $now
);

commonTestCheck('登録した教材で学習を開始できる',
    is_int($historyId) && $historyId > 0);

commonTestCheck('学習結果を保存できる',
    learningComplete(
        $pdo, $userA, $historyId, '完了', $now + 60
    ));

commonTestCheck('学習終了だけではステップ状態を変更しない',
    plannerGetStep(
        $pdo, $userA, $stepId
    )['status'] === 'new');

commonTestCheck('行動提案側からステップを完了できる',
    plannerUpdateStepStatus(
        $pdo, $userA, $stepId,
        'completed', 0, $now + 60
    ));

$progressId = progressRecord(
    $pdo, $userA, $taskId, $stepId,
    '英単語の確認完了', 'completed',
    'step', null, $now + 60
);

commonTestCheck('同じステップの進捗履歴を登録できる',
    is_int($progressId) && $progressId > 0);

$notificationId = notifyCreate(
    $pdo, $userA, $taskId,
    '学習完了', '英単語の確認が完了しました。',
    'learning', null, $now + 60
);

commonTestCheck('同じタスクに通知を登録できる',
    is_string($notificationId));

commonTestCheck('未読通知を取得できる',
    notifyGetUnreadCount($pdo, $userA) === 1);

commonTestCheck('通知を既読にできる',
    notifyMarkRead($pdo, $userA, $notificationId));

commonTestCheck('既読更新が学習履歴に影響しない',
    learningGetHistoryEntry(
        $pdo, $userA, $historyId
    )['elapsed_seconds'] === 60);

commonTestCheck('他ユーザーに情報収集結果が漏れない',
    collectorGetLatestInfo(
        $pdo, $userB, $taskId
    ) === null);

commonTestCheck('他ユーザーに行動計画が漏れない',
    plannerGetLatestPlan(
        $pdo, $userB, $taskId
    ) === null);

commonTestCheck('他ユーザーに学習教材が漏れない',
    learningGetContent(
        $pdo, $userB, $contentId
    ) === null);

commonTestCheck('他ユーザーに学習履歴が漏れない',
    learningGetHistory($pdo, $userB) === []);

commonTestCheck('他ユーザーに進捗履歴が漏れない',
    progressGetHistory($pdo, $userB) === []);

commonTestCheck('他ユーザーに通知が漏れない',
    notifyGetNotifications($pdo, $userB) === []);

commonTestCheck('ステップ完了でToDo全体を自動完了しない',
    progressGetSummary($pdo, $userA)['pending'] === 1);

// 共通DB上の論理削除を各機能が認識することを確認する。
$stmt = $pdo->prepare(
    'UPDATE tasks SET deleted_at = ? WHERE id = ?'
);
$stmt->execute([$now + 120, $taskId]);

commonTestCheck('論理削除後はToDo一覧から除外する',
    todoGetTasks($userA) === []);

commonTestCheck('論理削除後はホームから除外する',
    todoGetPreviewTasks($userA) === []);

commonTestCheck('論理削除後は情報収集結果を取得できない',
    collectorGetLatestInfo(
        $pdo, $userA, $taskId
    ) === null);

commonTestCheck('論理削除後は行動計画を取得できない',
    plannerGetLatestPlan(
        $pdo, $userA, $taskId
    ) === null);

commonTestCheck('論理削除後は教材を取得できない',
    learningGetContent(
        $pdo, $userA, $contentId
    ) === null);

commonTestCheck('論理削除後は学習履歴を非表示にする',
    learningGetHistory($pdo, $userA) === []);

commonTestCheck('論理削除後は進捗履歴を非表示にする',
    progressGetHistory($pdo, $userA) === []);

commonTestCheck('論理削除後は通知を非表示にする',
    notifyGetNotifications($pdo, $userA) === []);

commonTestCheck('論理削除後は進捗集計から除外する',
    progressGetSummary($pdo, $userA)['total'] === 0);

commonTestCheck('論理削除後も全関連データを保持する',
    (int) $pdo->query(
        'SELECT COUNT(*) FROM task_info'
    )->fetchColumn() === 1
    && (int) $pdo->query(
        'SELECT COUNT(*) FROM task_plans'
    )->fetchColumn() === 1
    && (int) $pdo->query(
        'SELECT COUNT(*) FROM task_steps'
    )->fetchColumn() === 2
    && (int) $pdo->query(
        'SELECT COUNT(*) FROM learning_contents'
    )->fetchColumn() === 1
    && (int) $pdo->query(
        'SELECT COUNT(*) FROM learning_history'
    )->fetchColumn() === 1
    && (int) $pdo->query(
        'SELECT COUNT(*) FROM progress_history'
    )->fetchColumn() === 1
    && (int) $pdo->query(
        'SELECT COUNT(*) FROM notifications'
    )->fetchColumn() === 1);

commonTestCheck('全機能の連携後も外部キー制約を維持する',
    $pdo->query('PRAGMA foreign_key_check')->fetchAll() === []);

commonTestCheck('全機能の連携後もDB整合性を維持する',
    $pdo->query('PRAGMA integrity_check')->fetchColumn() === 'ok');

commonTestFinish();
