<?php
declare(strict_types=1);

require_once __DIR__ . '/../../common/tests/test_helpers.php';
require_once __DIR__ . '/../../common/user.php';
require_once __DIR__ . '/../repository.php';

commonTestCreateEnvironment();

$pdo = getCommonPdo();
$now = time();

$userA = createCommonUser($pdo, $now);
$userB = createCommonUser($pdo, $now);

$taskId = todoCreateTask(
    $userA, 'TOEIC対策', '英単語の復習', null, 'high'
);

$otherTaskId = todoCreateTask(
    $userB, '別ユーザーのタスク', '', null, 'medium'
);

commonTestCheck(
    '登録直後は未着手である',
    todoGetTask($userA, $taskId)['status'] === 'pending'
);

commonTestCheck(
    '登録直後はホームの未完了一覧に表示される',
    count(todoGetPreviewTasks($userA)) === 1
);

commonTestCheck(
    '本人のタスクを完了できる',
    todoSetTaskCompleted($userA, $taskId, true)
);

commonTestCheck(
    '完了状態がDBに保存される',
    todoGetTask($userA, $taskId)['status'] === 'completed'
);

commonTestCheck(
    '完了済みタスクもToDo一覧に残る',
    count(todoGetTasks($userA)) === 1
);

commonTestCheck(
    '完了済みタスクはホームの未完了一覧から除外される',
    todoGetPreviewTasks($userA) === []
);

$summary = progressGetSummary($pdo, $userA);

commonTestCheck(
    '完了件数に反映される',
    $summary['completed'] === 1
);

commonTestCheck(
    '完了率が100パーセントになる',
    $summary['completion_rate'] === 100
);

$history = progressGetHistory($pdo, $userA);

commonTestCheck(
    '完了時に進捗履歴が1件登録される',
    count($history) === 1
);

commonTestCheck(
    '進捗履歴の内容が正しい',
    ($history[0]['status'] ?? null) === 'completed'
        && ($history[0]['source_type'] ?? null) === 'todo'
        && (int) ($history[0]['task_id'] ?? 0) === $taskId
);

commonTestCheck(
    '同じ完了操作を繰り返しても成功する',
    todoSetTaskCompleted($userA, $taskId, true)
);

commonTestCheck(
    '完了操作を繰り返しても履歴が重複しない',
    count(progressGetHistory($pdo, $userA)) === 1
);

commonTestCheck(
    '他人のタスクを完了できない',
    !todoSetTaskCompleted($userA, $otherTaskId, true)
);

commonTestCheck(
    '他人のタスク状態は変化しない',
    todoGetTask($userB, $otherTaskId)['status'] === 'pending'
);

commonTestCheck(
    '他人に進捗履歴が公開されない',
    progressGetHistory($pdo, $userB) === []
);

commonTestCheck(
    '存在しないタスクの完了を拒否する',
    !todoSetTaskCompleted($userA, 999999, true)
);

commonTestCheck(
    '完了済みタスクを未完了に戻せる',
    todoSetTaskCompleted($userA, $taskId, false)
);

commonTestCheck(
    '未着手状態に戻る',
    todoGetTask($userA, $taskId)['status'] === 'pending'
);

commonTestCheck(
    'ホームの未完了一覧に再表示される',
    count(todoGetPreviewTasks($userA)) === 1
);

commonTestCheck(
    '完了率が0パーセントに戻る',
    progressGetSummary($pdo, $userA)['completion_rate'] === 0
);

$history = progressGetHistory($pdo, $userA);

commonTestCheck(
    '未完了への変更も履歴に登録される',
    count($history) === 2
        && $history[0]['status'] === 'pending'
);

commonTestCheck(
    '未完了操作を繰り返しても成功する',
    todoSetTaskCompleted($userA, $taskId, false)
);

commonTestCheck(
    '未完了操作を繰り返しても履歴が重複しない',
    count(progressGetHistory($pdo, $userA)) === 2
);

// 履歴保存時の障害を再現する。
$pdo->exec(
    "CREATE TEMP TRIGGER test_progress_failure
     BEFORE INSERT ON progress_history
     BEGIN
         SELECT RAISE(ABORT, 'Test progress failure');
     END"
);

$rejected = false;

try {
    todoSetTaskCompleted($userA, $taskId, true);
} catch (PDOException $exception) {
    $rejected = str_contains(
        $exception->getMessage(), 'Test progress failure'
    );
}

commonTestCheck(
    '進捗履歴の保存障害を検出する',
    $rejected
);

commonTestCheck(
    '履歴保存失敗時はタスク状態も取り消す',
    todoGetTask($userA, $taskId)['status'] === 'pending'
);

commonTestCheck(
    '保存失敗時に履歴が増えない',
    count(progressGetHistory($pdo, $userA)) === 2
);

commonTestCheck(
    '障害後にトランザクションが残らない',
    !$pdo->inTransaction()
);

$pdo->exec('DROP TRIGGER test_progress_failure');

commonTestCheck(
    '障害解消後は正常に完了できる',
    todoSetTaskCompleted($userA, $taskId, true)
);

commonTestCheck(
    '完了済みタスクを削除できる',
    todoDeleteTask($userA, $taskId)
);

commonTestCheck(
    '削除済みタスクの状態変更を拒否する',
    !todoSetTaskCompleted($userA, $taskId, false)
);

commonTestCheck(
    '削除済みタスクは進捗集計から除外される',
    progressGetSummary($pdo, $userA)['total'] === 0
);

commonTestCheck(
    '削除済みタスクの履歴は非表示になる',
    progressGetHistory($pdo, $userA) === []
);

commonTestCheck(
    '外部キー制約に違反していない',
    $pdo->query('PRAGMA foreign_key_check')->fetchAll() === []
);

commonTestCheck(
    'DBの整合性が維持されている',
    $pdo->query('PRAGMA integrity_check')->fetchColumn() === 'ok'
);

commonTestFinish();
