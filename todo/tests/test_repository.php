<?php

require_once __DIR__ . '/../../common/tests/test_helpers.php';
require_once __DIR__ . '/../repository.php';

$environment = commonTestCreateEnvironment();

$pdo = getCommonPdo();

$now = time();

$stmt = $pdo->prepare(
    'INSERT INTO users (created_at) VALUES (:created_at)'
);

$stmt->execute([':created_at' => $now]);
$userA = (int) $pdo->lastInsertId();

$stmt->execute([':created_at' => $now]);
$userB = (int) $pdo->lastInsertId();

$passed = 0;
$failed = 0;

function repositoryCheck(string $name, bool $result): void
{
    global $passed, $failed;

    if ($result) {
        echo "[PASS] {$name}\n";
        $passed++;
    } else {
        echo "[FAIL] {$name}\n";
        $failed++;
    }
}

repositoryCheck(
    'ユーザーAの初期タスクは空',
    todoGetTasks($userA) === []
);

$deadline = new DateTimeImmutable(
    '2026-12-20 00:00:00',
    new DateTimeZone('Asia/Tokyo')
);

$timestamp = $deadline->getTimestamp();

$taskId = todoCreateTask(
    $userA,
    '英語の勉強',
    '単語を復習する',
    $timestamp,
    'high'
);

repositoryCheck('正の整数IDを発行', $taskId > 0);

$task = todoGetTask($userA, $taskId);

repositoryCheck('登録したタスクを取得', $task !== null);

repositoryCheck(
    'タスク名を保存',
    $task['title'] === '英語の勉強'
);

repositoryCheck(
    '詳細をmemoに保存',
    $task['memo'] === '単語を復習する'
);

repositoryCheck(
    '締切をJST基準の整数で保存',
    $task['deadline'] === $timestamp
);

repositoryCheck(
    '優先度を保存',
    $task['priority'] === 'high'
);

repositoryCheck(
    '初期状態はpending',
    $task['status'] === 'pending'
);

repositoryCheck(
    '登録日時と更新日時を保存',
    is_int($task['created_at'])
    && $task['created_at'] === $task['updated_at']
    && $task['created_at'] >= $now
);

repositoryCheck(
    'ユーザーBの一覧には表示されない',
    todoGetTasks($userB) === []
);

repositoryCheck(
    '別ユーザーからの取得を拒否',
    todoGetTask($userB, $taskId) === null
);

repositoryCheck(
    '別ユーザーからの編集を拒否',
    !todoUpdateTask(
        $userB, $taskId, '変更', '', null, 'low'
    )
);

repositoryCheck(
    '別ユーザーからの削除を拒否',
    !todoDeleteTask($userB, $taskId)
);

repositoryCheck(
    '不正な操作で元のデータが変わらない',
    todoGetTask($userA, $taskId) === $task
);

// 他機能による進捗状態の更新を想定する
$stmt = $pdo->prepare(
    "UPDATE tasks SET status = 'in_progress' WHERE id = :id"
);
$stmt->execute([':id' => $taskId]);

sleep(1);

repositoryCheck(
    '所有者による編集が成功',
    todoUpdateTask(
        $userA,
        $taskId,
        '英語の復習',
        '',
        null,
        'medium'
    )
);

$updated = todoGetTask($userA, $taskId);

repositoryCheck(
    '編集内容が反映される',
    $updated['title'] === '英語の復習'
    && $updated['priority'] === 'medium'
);

repositoryCheck(
    '空の詳細をNULLとして保存',
    $updated['memo'] === null
);

repositoryCheck(
    '締切解除をNULLとして保存',
    $updated['deadline'] === null
);

repositoryCheck(
    '編集時に進捗状態を維持',
    $updated['status'] === 'in_progress'
);

repositoryCheck(
    '編集時に登録日時を維持',
    $updated['created_at'] === $task['created_at']
);

repositoryCheck(
    '編集時に更新日時を更新',
    $updated['updated_at'] > $task['updated_at']
);

$specialTitle = "O'Reilly \"SQL\"";
$secondId = todoCreateTask(
    $userA, $specialTitle, '', null, 'low'
);

repositoryCheck(
    'SQLの特殊文字をそのまま保存',
    todoGetTask($userA, $secondId)['title'] === $specialTitle
);

repositoryCheck(
    'タスクを登録順に取得',
    array_column(todoGetTasks($userA), 'id')
        === [$taskId, $secondId]
);

$otherId = todoCreateTask(
    $userB, '別ユーザーのタスク', '', null, 'medium'
);

repositoryCheck(
    'ユーザーBも独立して登録できる',
    array_column(todoGetTasks($userB), 'id') === [$otherId]
);

repositoryCheck(
    '所有者による削除が成功',
    todoDeleteTask($userA, $taskId)
);

repositoryCheck(
    '削除済みタスクを一覧から除外',
    array_column(todoGetTasks($userA), 'id') === [$secondId]
);

repositoryCheck(
    '削除済みタスクの取得を拒否',
    todoGetTask($userA, $taskId) === null
);

repositoryCheck(
    '削除済みタスクの編集を拒否',
    !todoUpdateTask(
        $userA, $taskId, '再編集', '', null, 'low'
    )
);

repositoryCheck(
    '削除済みタスクの再削除を拒否',
    !todoDeleteTask($userA, $taskId)
);

$stmt = $pdo->prepare(
    'SELECT * FROM tasks WHERE id = :id'
);
$stmt->execute([':id' => $taskId]);

$deleted = $stmt->fetch();

repositoryCheck(
    '論理削除後もDBにレコードが残る',
    $deleted !== false
);

repositoryCheck(
    '削除日時と更新日時を保存',
    is_int($deleted['deleted_at'])
    && $deleted['deleted_at'] === $deleted['updated_at']
);

repositoryCheck(
    '論理削除後も進捗状態を維持',
    $deleted['status'] === 'in_progress'
);

repositoryCheck(
    '別ユーザーのデータに影響しない',
    todoGetTask($userB, $otherId) !== null
);

// 独立したPDO接続から永続化された内容を確認する
$anotherPdo = new PDO(
    'sqlite:' . getenv('DB_PATH'),
    null,
    null,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$stmt = $anotherPdo->prepare(
    'SELECT title FROM tasks WHERE id = :id'
);
$stmt->execute([':id' => $secondId]);

repositoryCheck(
    '別のDB接続でも保存データを取得できる',
    $stmt->fetchColumn() === $specialTitle
);

repositoryCheck(
    'DBの整合性に問題がない',
    $pdo->query('PRAGMA integrity_check')->fetchColumn() === 'ok'
);

echo "\n成功: {$passed} 件\n";
echo "失敗: {$failed} 件\n";

exit($failed === 0 ? 0 : 1);
