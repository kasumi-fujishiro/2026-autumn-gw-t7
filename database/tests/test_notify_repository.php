<?php
declare(strict_types=1);

require_once __DIR__ . '/../../common/tests/test_helpers.php';
require_once __DIR__ . '/../../common/user.php';
require_once __DIR__ . '/../repositories/notification.php';
require_once __DIR__ . '/../repositories/progress.php';

commonTestCreateEnvironment();

$pdo = getCommonPdo();
$now = time();
$userA = createCommonUser($pdo, $now);
$userB = createCommonUser($pdo, $now);

function notifyTestTask(
    PDO $pdo,
    int $userId,
    string $status,
    int $now
): int {
    $stmt = $pdo->prepare(
        'INSERT INTO tasks (
            user_id, title, status, created_at, updated_at
         ) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$userId, 'テストタスク', $status, $now, $now]);

    return (int) $pdo->lastInsertId();
}

function notifyTestStep(PDO $pdo, int $taskId, int $now): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO task_plans (
            task_id, direction, created_at
         ) VALUES (?, ?, ?)'
    );
    $stmt->execute([$taskId, '学習計画', $now]);
    $planId = (int) $pdo->lastInsertId();

    $stmt = $pdo->prepare(
        'INSERT INTO task_steps (
            plan_id, title, step_order, minutes,
            type, created_at, updated_at
         ) VALUES (?, ?, 1, 10, ?, ?, ?)'
    );
    $stmt->execute([
        $planId, '確認問題', 'quiz', $now, $now
    ]);

    return (int) $pdo->lastInsertId();
}

function notifyTestReject(callable $action): bool
{
    try {
        $action();
    } catch (InvalidArgumentException $exception) {
        return true;
    }

    return false;
}

commonTestCheck('初期通知一覧は空',
    notifyGetNotifications($pdo, $userA) === []);

commonTestCheck('初期未読件数は0',
    notifyGetUnreadCount($pdo, $userA) === 0);

commonTestCheck('タスク0件の場合の完了率は0',
    progressGetSummary($pdo, $userA)['completion_rate'] === 0);

commonTestCheck('初期進捗履歴は空',
    progressGetHistory($pdo, $userA) === []);

$taskA = notifyTestTask($pdo, $userA, 'pending', $now);
$taskA2 = notifyTestTask($pdo, $userA, 'in_progress', $now);
$taskA3 = notifyTestTask($pdo, $userA, 'completed', $now);
$taskB = notifyTestTask($pdo, $userB, 'completed', $now);

$stepA = notifyTestStep($pdo, $taskA, $now);
$stepA2 = notifyTestStep($pdo, $taskA2, $now);
$stepB = notifyTestStep($pdo, $taskB, $now);

$idA = notifyCreate(
    $pdo, $userA, $taskA,
    '情報収集完了', '確認してください',
    'ai_research', '/project/pages/info.php?task_id=1', $now
);

$idA2 = notifyCreate(
    $pdo, $userA, null,
    'お知らせ', '共通のお知らせ',
    null, null, $now + 1
);

$idB = notifyCreate(
    $pdo, $userB, $taskB,
    '学習完了', '学習結果を確認してください',
    'learning', null, $now
);

commonTestCheck('通知IDを文字列で発行する',
    is_string($idA) && str_starts_with($idA, 'notif-'));

commonTestCheck('通知IDが重複しない',
    count(array_unique([$idA, $idA2, $idB])) === 3);

commonTestCheck('本人の通知のみ取得する',
    array_column(
        notifyGetNotifications($pdo, $userA), 'id'
    ) === [$idA2, $idA]);

commonTestCheck('タスクに紐づかない通知を登録できる',
    notifyGetNotifications($pdo, $userA)[0]['task_id'] === null);

commonTestCheck('初期状態は未読のboolean',
    notifyGetNotifications($pdo, $userA)[0]['is_read'] === false);

commonTestCheck('未読件数を正しく取得する',
    notifyGetUnreadCount($pdo, $userA) === 2);

commonTestCheck('他人のタスクへの通知を拒否する',
    notifyCreate(
        $pdo, $userA, $taskB,
        '通知', '本文', null, null, $now
    ) === null);

commonTestCheck('存在しないユーザーへの通知を拒否する',
    notifyCreate(
        $pdo, PHP_INT_MAX, null,
        '通知', '本文', null, null, $now
    ) === null);

commonTestCheck('存在しないタスクへの通知を拒否する',
    notifyCreate(
        $pdo, $userA, PHP_INT_MAX,
        '通知', '本文', null, null, $now
    ) === null);

commonTestCheck('他人の通知を既読にできない',
    !notifyMarkRead($pdo, $userB, $idA));

commonTestCheck('本人の通知を既読にできる',
    notifyMarkRead($pdo, $userA, $idA));

commonTestCheck('既読状態を保持する',
    notifyGetNotifications($pdo, $userA)[1]['is_read'] === true);

commonTestCheck('未読件数が減少する',
    notifyGetUnreadCount($pdo, $userA) === 1);

commonTestCheck('未読通知のみ取得できる',
    array_column(
        notifyGetNotifications($pdo, $userA, true), 'id'
    ) === [$idA2]);

commonTestCheck('既読操作を繰り返しても状態を維持する',
    notifyMarkRead($pdo, $userA, $idA)
    && notifyGetUnreadCount($pdo, $userA) === 1);

commonTestCheck('他人の未読件数に影響しない',
    notifyGetUnreadCount($pdo, $userB) === 1);

commonTestCheck('存在しない通知を既読にできない',
    !notifyMarkRead($pdo, $userA, 'missing'));

commonTestCheck('通知一覧の取得件数を制限できる',
    count(notifyGetNotifications($pdo, $userA, false, 1)) === 1);

commonTestCheck('不正な取得件数を拒否する',
    notifyTestReject(fn() => notifyGetNotifications(
        $pdo, $userA, false, 101
    )));

commonTestCheck('空の通知タイトルを拒否する',
    notifyTestReject(fn() => notifyCreate(
        $pdo, $userA, null, '', '本文', null, null, $now
    )));

commonTestCheck('外部URLを拒否する',
    !notifyValidateTargetUrl('https://example.com'));

commonTestCheck('プロトコル相対URLを拒否する',
    !notifyValidateTargetUrl('//example.com'));

commonTestCheck('危険なURL形式を拒否する',
    !notifyValidateTargetUrl('javascript:alert(1)'));

commonTestCheck('エンコードされた遷移先を拒否する',
    !notifyValidateTargetUrl('/%2fexample.com'));

commonTestCheck('アプリ内パスを許可する',
    notifyValidateTargetUrl('/todo/?task_id=1'));

$summary = progressGetSummary($pdo, $userA);

commonTestCheck('本人のタスクのみ集計する',
    $summary['total'] === 3);

commonTestCheck('未着手タスクを集計する',
    $summary['pending'] === 1);

commonTestCheck('進行中タスクを集計する',
    $summary['in_progress'] === 1);

commonTestCheck('完了タスクを集計する',
    $summary['completed'] === 1);

commonTestCheck('完了率を正しく計算する',
    $summary['completion_rate'] === 33);

commonTestCheck('他ユーザーの集計は独立する',
    progressGetSummary($pdo, $userB)['completion_rate'] === 100);

$historyA = progressRecord(
    $pdo, $userA, $taskA, null,
    '学習開始', 'in_progress', 'task', null, $now
);

$historyA2 = progressRecord(
    $pdo, $userA, $taskA, $stepA,
    '確認問題完了', 'completed',
    'step', '理解度を確認した', $now
);

$historyB = progressRecord(
    $pdo, $userB, $taskB, $stepB,
    '学習完了', 'completed', 'step', null, $now
);

commonTestCheck('タスク単位の進捗を記録できる',
    is_int($historyA) && $historyA > 0);

commonTestCheck('ステップ単位の進捗を記録できる',
    is_int($historyA2) && $historyA2 > $historyA);

commonTestCheck('同一日時の履歴はID降順で取得する',
    array_column(
        progressGetHistory($pdo, $userA), 'id'
    ) === [$historyA2, $historyA]);

commonTestCheck('他人の進捗履歴が混ざらない',
    array_column(
        progressGetHistory($pdo, $userB), 'id'
    ) === [$historyB]);

commonTestCheck('進捗履歴をタスクで絞り込める',
    count(progressGetHistory($pdo, $userA, $taskA)) === 2
    && progressGetHistory($pdo, $userA, $taskA2) === []);

commonTestCheck('他人のタスクで履歴を絞り込めない',
    progressGetHistory($pdo, $userA, $taskB) === []);

commonTestCheck('他人のタスクに進捗を記録できない',
    progressRecord(
        $pdo, $userA, $taskB, null,
        '履歴', 'completed', null, null, $now
    ) === null);

commonTestCheck('他タスクのステップを紐づけられない',
    progressRecord(
        $pdo, $userA, $taskA, $stepA2,
        '履歴', 'completed', null, null, $now
    ) === null);

commonTestCheck('他人のステップを紐づけられない',
    progressRecord(
        $pdo, $userA, $taskA, $stepB,
        '履歴', 'completed', null, null, $now
    ) === null);

commonTestCheck('不正な進捗状態を拒否する',
    notifyTestReject(fn() => progressRecord(
        $pdo, $userA, $taskA, null,
        '履歴', 'invalid', null, null, $now
    )));

commonTestCheck('履歴の取得件数を制限できる',
    count(progressGetHistory($pdo, $userA, null, 1)) === 1);

commonTestCheck('不正な履歴取得件数を拒否する',
    notifyTestReject(fn() => progressGetHistory(
        $pdo, $userA, null, 0
    )));

commonTestCheck('履歴登録でToDoの状態を変更しない',
    progressGetSummary($pdo, $userA)['pending'] === 1);

$stmt = $pdo->prepare(
    'SELECT status FROM task_steps WHERE id = ?'
);
$stmt->execute([$stepA]);

commonTestCheck('履歴登録でステップ状態を変更しない',
    $stmt->fetchColumn() === 'new');

$stmt = $pdo->prepare(
    'UPDATE tasks SET deleted_at = ? WHERE id = ?'
);
$stmt->execute([$now + 10, $taskA]);

commonTestCheck('削除済みタスクを集計から除外する',
    progressGetSummary($pdo, $userA)['total'] === 2);

commonTestCheck('削除後の完了率を再計算する',
    progressGetSummary($pdo, $userA)['completion_rate'] === 50);

commonTestCheck('削除済みタスクの通知を非表示にする',
    array_column(
        notifyGetNotifications($pdo, $userA), 'id'
    ) === [$idA2]);

commonTestCheck('削除済みタスクの通知を既読にできない',
    !notifyMarkRead($pdo, $userA, $idA));

commonTestCheck('削除済みタスクへの通知登録を拒否する',
    notifyCreate(
        $pdo, $userA, $taskA,
        '通知', '本文', null, null, $now
    ) === null);

commonTestCheck('削除済みタスクの進捗履歴を非表示にする',
    progressGetHistory($pdo, $userA) === []);

commonTestCheck('削除済みタスクへの進捗登録を拒否する',
    progressRecord(
        $pdo, $userA, $taskA, null,
        '履歴', 'completed', null, null, $now
    ) === null);

commonTestCheck('論理削除後も通知データを保持する',
    (int) $pdo->query(
        'SELECT COUNT(*) FROM notifications'
    )->fetchColumn() === 3);

commonTestCheck('論理削除後も進捗履歴を保持する',
    (int) $pdo->query(
        'SELECT COUNT(*) FROM progress_history'
    )->fetchColumn() === 3);

commonTestCheck('外部キー制約に違反していない',
    $pdo->query('PRAGMA foreign_key_check')->fetchAll() === []);

commonTestCheck('DBの整合性を維持する',
    $pdo->query('PRAGMA integrity_check')->fetchColumn() === 'ok');

commonTestFinish();
