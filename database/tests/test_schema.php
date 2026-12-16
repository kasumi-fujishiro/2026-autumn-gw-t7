<?php
declare(strict_types=1);

require_once __DIR__ . '/test_helpers.php';
require_once DB_TEST_ROOT . '/connection.php';

// 制約違反によってSQLが拒否されることを確認する。
function dbTestConstraintRejected(callable $operation): bool
{
    try {
        $operation();
        return false;
    } catch (PDOException $exception) {
        return (string) $exception->getCode() === '23000';
    }
}

// テスト用タスクを登録する。
function dbTestInsertTask(PDO $pdo, array $values): int
{
    $statement = $pdo->prepare(
        'INSERT INTO tasks (
            user_id, title, memo, deadline,
            priority, status, created_at,
            updated_at, deleted_at
        ) VALUES (
            :user_id, :title, :memo, :deadline,
            :priority, :status, :created_at,
            :updated_at, :deleted_at
        )'
    );

    $statement->execute($values);

    return (int) $pdo->lastInsertId();
}

$directory = dbTestCreateDirectory();
$dbPath = $directory . '/app.sqlite';

$result = dbTestInitialize($dbPath);

$initialized = $result['exit_code'] === 0
    && is_file($dbPath);

dbTestCheck('テスト用DBの初期化', $initialized);

if (!$initialized) {
    dbTestFinish();
}

// このテストプロセス内だけで接続先を設定する。
putenv('DB_PATH=' . $dbPath);

$pdo = getCommonPdo();
$now = time();

// テーブル構造
$userColumns = $pdo->query(
    'PRAGMA table_info(users)'
)->fetchAll();

$taskColumns = $pdo->query(
    'PRAGMA table_info(tasks)'
)->fetchAll();

dbTestCheck(
    'usersテーブルのカラム構成',
    array_column($userColumns, 'name') === [
        'id', 'created_at'
    ]
);

dbTestCheck(
    'tasksテーブルのカラム構成',
    array_column($taskColumns, 'name') === [
        'id', 'user_id', 'title', 'memo',
        'deadline', 'priority', 'status',
        'created_at', 'updated_at', 'deleted_at'
    ]
);

$indexes = $pdo->query(
    'PRAGMA index_list(tasks)'
)->fetchAll();

dbTestCheck(
    'タスク検索用インデックスの存在',
    in_array(
        'idx_tasks_user_deleted',
        array_column($indexes, 'name'),
        true
    )
);

$indexColumns = $pdo->query(
    'PRAGMA index_info(idx_tasks_user_deleted)'
)->fetchAll();

dbTestCheck(
    'インデックスのカラム構成',
    array_column($indexColumns, 'name')
        === ['user_id', 'deleted_at']
);

// ユーザーの登録
$statement = $pdo->prepare(
    'INSERT INTO users (created_at) VALUES (:created_at)'
);

$statement->execute(['created_at' => $now]);
$userId = (int) $pdo->lastInsertId();

dbTestCheck(
    'ユーザーの登録',
    $userId > 0
);

$statement->execute(['created_at' => $now]);
$secondUserId = (int) $pdo->lastInsertId();

dbTestCheck(
    'ユーザーIDの自動採番',
    $secondUserId > $userId
);

dbTestCheck(
    'ユーザー作成日時のNULL拒否',
    dbTestConstraintRejected(
        fn() => $pdo->prepare(
            'INSERT INTO users (created_at) VALUES (:created_at)'
        )->execute([
            'created_at' => null
        ])
    )
);

dbTestCheck(
    '不正なユーザー作成日時の拒否',
    dbTestConstraintRejected(
        fn() => $pdo->prepare(
            'INSERT INTO users (created_at) VALUES (:created_at)'
        )->execute([
            'created_at' => 'invalid'
        ])
    )
);

// タスクの登録と初期値
$statement = $pdo->prepare(
    'INSERT INTO tasks (
        user_id, title, created_at, updated_at
    ) VALUES (
        :user_id, :title, :created_at, :updated_at
    )'
);

$statement->execute([
    'user_id' => $userId,
    'title' => 'スキーマテスト用タスク',
    'created_at' => $now,
    'updated_at' => $now
]);

$taskId = (int) $pdo->lastInsertId();

$statement = $pdo->prepare(
    'SELECT * FROM tasks WHERE id = :id'
);

$statement->execute(['id' => $taskId]);
$task = $statement->fetch();

dbTestCheck(
    'タスクの登録',
    $task !== false
    && $task['title'] === 'スキーマテスト用タスク'
    && (int) $task['user_id'] === $userId
);

dbTestCheck(
    '優先度の初期値',
    ($task['priority'] ?? null) === 'medium'
);

dbTestCheck(
    'ステータスの初期値',
    ($task['status'] ?? null) === 'pending'
);

dbTestCheck(
    '任意項目の初期値',
    $task !== false
    && $task['memo'] === null
    && $task['deadline'] === null
    && $task['deleted_at'] === null
);

$validTask = [
    'user_id' => $userId,
    'title' => '正常なタスク',
    'memo' => null,
    'deadline' => null,
    'priority' => 'medium',
    'status' => 'pending',
    'created_at' => $now,
    'updated_at' => $now,
    'deleted_at' => null
];

$secondTaskId = dbTestInsertTask($pdo, $validTask);

dbTestCheck(
    'タスクIDの自動採番',
    $secondTaskId > $taskId
);

dbTestCheck(
    'タイトル1文字の登録',
    dbTestInsertTask(
        $pdo,
        array_replace($validTask, ['title' => 'あ'])
    ) > 0
);

dbTestCheck(
    'タイトル200文字の登録',
    dbTestInsertTask(
        $pdo,
        array_replace($validTask, [
            'title' => str_repeat('あ', 200)
        ])
    ) > 0
);

dbTestCheck(
    'メモ2000文字の登録',
    dbTestInsertTask(
        $pdo,
        array_replace($validTask, [
            'memo' => str_repeat('あ', 2000)
        ])
    ) > 0
);

// CHECK制約・NOT NULL制約
$invalidCases = [
    ['空のタイトルの拒否', 'title', ''],
    ['空白のみのタイトルの拒否', 'title', '   '],
    ['NULLタイトルの拒否', 'title', null],
    ['タイトル201文字の拒否', 'title', str_repeat('あ', 201)],
    ['メモ2001文字の拒否', 'memo', str_repeat('あ', 2001)],
    ['不正な優先度の拒否', 'priority', 'invalid'],
    ['不正なステータスの拒否', 'status', 'invalid'],
    ['不正な締切日時の拒否', 'deadline', 'invalid'],
    ['不正な作成日時の拒否', 'created_at', 'invalid'],
    ['不正な更新日時の拒否', 'updated_at', 'invalid'],
    ['不正な削除日時の拒否', 'deleted_at', 'invalid'],
    ['NULLユーザーIDの拒否', 'user_id', null]
];

foreach ($invalidCases as [$name, $column, $value]) {
    dbTestCheck(
        $name,
        dbTestConstraintRejected(
            fn() => dbTestInsertTask(
                $pdo,
                array_replace($validTask, [
                    $column => $value
                ])
            )
        )
    );
}

// 外部キー制約
dbTestCheck(
    '存在しないユーザーへのタスク登録拒否',
    dbTestConstraintRejected(
        fn() => dbTestInsertTask(
            $pdo,
            array_replace($validTask, [
                'user_id' => $secondUserId + 1
            ])
        )
    )
);

$statement = $pdo->prepare(
    'DELETE FROM users WHERE id = :id'
);

dbTestCheck(
    'タスクを持つユーザーの削除拒否',
    dbTestConstraintRejected(
        fn() => $statement->execute([
            'id' => $userId
        ])
    )
);

// 論理削除に必要なデータベース操作
$statement = $pdo->prepare(
    'UPDATE tasks
     SET deleted_at = :deleted_at,
         updated_at = :updated_at
     WHERE id = :id AND user_id = :user_id'
);

$statement->execute([
    'deleted_at' => $now,
    'updated_at' => $now,
    'id' => $taskId,
    'user_id' => $userId
]);

$statement = $pdo->prepare(
    'SELECT deleted_at FROM tasks WHERE id = :id'
);

$statement->execute(['id' => $taskId]);

dbTestCheck(
    '論理削除日時の保存',
    (int) $statement->fetchColumn() === $now
);

$statement = $pdo->prepare(
    'SELECT id FROM tasks
     WHERE user_id = :user_id
       AND deleted_at IS NULL'
);

$statement->execute(['user_id' => $userId]);

$activeIds = array_map(
    'intval',
    $statement->fetchAll(PDO::FETCH_COLUMN)
);

dbTestCheck(
    '論理削除済みタスクの取得対象からの除外',
    !in_array($taskId, $activeIds, true)
    && in_array($secondTaskId, $activeIds, true)
);

// DBの整合性
dbTestCheck(
    '外部キーの整合性',
    $pdo->query(
        'PRAGMA foreign_key_check'
    )->fetchAll() === []
);

dbTestCheck(
    'データベース全体の整合性',
    $pdo->query(
        'PRAGMA integrity_check'
    )->fetchColumn() === 'ok'
);

dbTestFinish();
