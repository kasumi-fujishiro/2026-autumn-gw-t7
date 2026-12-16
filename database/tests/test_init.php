<?php
declare(strict_types=1);

require_once __DIR__ . '/test_helpers.php';

$directory = dbTestCreateDirectory();
$dbPath = $directory . '/app.sqlite';

// 初回の初期化
$result = dbTestInitialize($dbPath);

dbTestCheck(
    '初回の初期化成功',
    $result['exit_code'] === 0
);

dbTestCheck(
    'DBファイルの生成',
    is_file($dbPath)
);

dbTestCheck(
    '初期化成功メッセージ',
    trim($result['output'])
        === '共通DBの初期化が完了しました。'
);

if ($result['exit_code'] !== 0 || !is_file($dbPath)) {
    dbTestFinish();
}

// DBファイルのアクセス権限
clearstatcache(true, $dbPath);

$permissions = fileperms($dbPath);

dbTestCheck(
    'DBファイルのアクセス権限',
    $permissions !== false
    && ($permissions & 0777) === 0600
);

// 初期化されたDBの内容を確認する。
$pdo = new PDO('sqlite:' . $dbPath, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    (class_exists(\Pdo\Sqlite::class) ? \Pdo\Sqlite::ATTR_OPEN_FLAGS : PDO::SQLITE_ATTR_OPEN_FLAGS) => (class_exists(\Pdo\Sqlite::class) ? \Pdo\Sqlite::OPEN_READWRITE : PDO::SQLITE_OPEN_READWRITE)
]);

$pdo->exec('PRAGMA foreign_keys = ON');

$tables = $pdo->query(
    "SELECT name FROM sqlite_master WHERE type = 'table'"
)->fetchAll(PDO::FETCH_COLUMN);

dbTestCheck(
    'usersテーブルの生成',
    in_array('users', $tables, true)
);

dbTestCheck(
    'tasksテーブルの生成',
    in_array('tasks', $tables, true)
);

dbTestCheck(
    'スキーマバージョンの設定',
    (int) $pdo->query(
        'PRAGMA user_version'
    )->fetchColumn() === 3
);

dbTestCheck(
    '初期状態のユーザー件数',
    (int) $pdo->query(
        'SELECT COUNT(*) FROM users'
    )->fetchColumn() === 0
);

dbTestCheck(
    '初期状態のタスク件数',
    (int) $pdo->query(
        'SELECT COUNT(*) FROM tasks'
    )->fetchColumn() === 0
);

dbTestCheck(
    'DBの整合性',
    $pdo->query(
        'PRAGMA integrity_check'
    )->fetchColumn() === 'ok'
);

foreach ([
    'task_info',
    'collect_log',
    'task_plans',
    'task_steps',
    'notifications',
    'progress_history',
    'learning_contents',
    'learning_history'
] as $table) {
    dbTestCheck(
        $table . 'テーブルの生成',
        in_array($table, $tables, true)
    );
}

// 再初期化によって既存データが失われないことを確認する。
$now = time();

$statement = $pdo->prepare(
    'INSERT INTO users (created_at)
     VALUES (:created_at)'
);

$statement->execute([
    'created_at' => $now
]);

$userId = (int) $pdo->lastInsertId();

$statement = $pdo->prepare(
    'INSERT INTO tasks (
        user_id,
        title,
        memo,
        created_at,
        updated_at
    ) VALUES (
        :user_id,
        :title,
        :memo,
        :created_at,
        :updated_at
    )'
);

$statement->execute([
    'user_id' => $userId,
    'title' => '初期化テスト用タスク',
    'memo' => '再初期化後も保持する',
    'created_at' => $now,
    'updated_at' => $now
]);

$usersBefore = $pdo->query(
    'SELECT * FROM users ORDER BY id'
)->fetchAll();

$tasksBefore = $pdo->query(
    'SELECT * FROM tasks ORDER BY id'
)->fetchAll();

$statement = null;
$pdo = null;

// 初期化の再実行
$result = dbTestInitialize($dbPath);

dbTestCheck(
    '初期化の再実行',
    $result['exit_code'] === 0
);

dbTestCheck(
    '初期化済みメッセージ',
    trim($result['output'])
        === '共通DBは初期化済みです。'
);

$pdo = new PDO('sqlite:' . $dbPath, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    (class_exists(\Pdo\Sqlite::class) ? \Pdo\Sqlite::ATTR_OPEN_FLAGS : PDO::SQLITE_ATTR_OPEN_FLAGS) => (class_exists(\Pdo\Sqlite::class) ? \Pdo\Sqlite::OPEN_READWRITE : PDO::SQLITE_OPEN_READWRITE)
]);

$usersAfter = $pdo->query(
    'SELECT * FROM users ORDER BY id'
)->fetchAll();

$tasksAfter = $pdo->query(
    'SELECT * FROM tasks ORDER BY id'
)->fetchAll();

dbTestCheck(
    '既存ユーザーの保持',
    $usersBefore === $usersAfter
);

dbTestCheck(
    '既存タスクの保持',
    $tasksBefore === $tasksAfter
);

$pdo = null;

// 環境変数と保存先の異常系
$result = dbTestRunPhp(
    [DB_TEST_ROOT . '/init.php'],
    null
);

dbTestCheck(
    'DB_PATH未設定時の初期化失敗',
    $result['exit_code'] === 1
);

$result = dbTestInitialize('app.sqlite');

dbTestCheck(
    '相対パス指定時の初期化失敗',
    $result['exit_code'] === 1
);

$missingPath = $directory . '/missing/app.sqlite';

$result = dbTestInitialize($missingPath);

dbTestCheck(
    '存在しない保存先の指定時の初期化失敗',
    $result['exit_code'] === 1
    && !file_exists($missingPath)
);

// 不正な既存ファイルを上書きしない。
$invalidPath = $directory . '/invalid.sqlite';
$invalidContent = 'This is not a SQLite database.';

file_put_contents($invalidPath, $invalidContent);

$result = dbTestInitialize($invalidPath);

dbTestCheck(
    '不正な既存ファイルの初期化拒否',
    $result['exit_code'] === 1
);

dbTestCheck(
    '不正な既存ファイルの保持',
    is_file($invalidPath)
    && file_get_contents($invalidPath) === $invalidContent
);

// 異なるスキーマバージョンのDBを上書きしない。
$versionPath = $directory . '/invalid-version.sqlite';

$pdo = new PDO('sqlite:' . $versionPath);
$pdo->exec('PRAGMA user_version = 999');
$pdo = null;

$result = dbTestInitialize($versionPath);

dbTestCheck(
    '異なるスキーマバージョンの初期化拒否',
    $result['exit_code'] === 1
);

$pdo = new PDO('sqlite:' . $versionPath, null, null, [
    (class_exists(\Pdo\Sqlite::class) ? \Pdo\Sqlite::ATTR_OPEN_FLAGS : PDO::SQLITE_ATTR_OPEN_FLAGS) => (class_exists(\Pdo\Sqlite::class) ? \Pdo\Sqlite::OPEN_READONLY : PDO::SQLITE_OPEN_READONLY)
]);

dbTestCheck(
    '既存スキーマバージョンの保持',
    (int) $pdo->query(
        'PRAGMA user_version'
    )->fetchColumn() === 999
);

$pdo = null;

// 空の既存ファイルも勝手に初期化しない。
$emptyPath = $directory . '/empty.sqlite';

file_put_contents($emptyPath, '');

$result = dbTestInitialize($emptyPath);

dbTestCheck(
    '空の既存ファイルの初期化拒否',
    $result['exit_code'] === 1
);

clearstatcache(true, $emptyPath);

dbTestCheck(
    '空の既存ファイルの保持',
    is_file($emptyPath)
    && filesize($emptyPath) === 0
);

dbTestFinish();
