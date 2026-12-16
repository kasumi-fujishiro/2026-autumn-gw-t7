<?php
declare(strict_types=1);

require_once __DIR__ . '/test_helpers.php';
require_once DB_TEST_ROOT . '/connection.php';

// テスト用ユーザーを登録する。
function dbTestTransactionInsertUser(PDO $pdo): int
{
    $statement = $pdo->prepare(
        'INSERT INTO users (created_at)
         VALUES (:created_at)'
    );

    $statement->execute([
        'created_at' => time()
    ]);

    return (int) $pdo->lastInsertId();
}

// テスト用タスクを登録する。
function dbTestTransactionInsertTask(
    PDO $pdo,
    int $userId,
    string $title
): int {
    $now = time();

    $statement = $pdo->prepare(
        'INSERT INTO tasks (
            user_id, title, created_at, updated_at
        ) VALUES (
            :user_id, :title, :created_at, :updated_at
        )'
    );

    $statement->execute([
        'user_id' => $userId,
        'title' => $title,
        'created_at' => $now,
        'updated_at' => $now
    ]);

    return (int) $pdo->lastInsertId();
}

$directory = dbTestCreateDirectory();
$dbPath = $directory . '/app.sqlite';

$result = dbTestInitialize($dbPath);

$initialized = $result['exit_code'] === 0
    && is_file($dbPath);

dbTestCheck(
    'テスト用DBの初期化',
    $initialized
);

if (!$initialized) {
    dbTestFinish();
}

putenv('DB_PATH=' . $dbPath);

$pdo = getCommonPdo();

// 正常なトランザクションとコミット
$pdo->beginTransaction();

dbTestCheck(
    'トランザクションの開始',
    $pdo->inTransaction()
);

$userId = dbTestTransactionInsertUser($pdo);

$taskId = dbTestTransactionInsertTask(
    $pdo,
    $userId,
    'コミット確認用タスク'
);

$pdo->commit();

dbTestCheck(
    'コミット後のトランザクション終了',
    !$pdo->inTransaction()
);

$usersBefore = $pdo->query(
    'SELECT * FROM users ORDER BY id'
)->fetchAll();

$tasksBefore = $pdo->query(
    'SELECT * FROM tasks ORDER BY id'
)->fetchAll();

dbTestCheck(
    'コミット後のユーザー保持',
    count($usersBefore) === 1
    && (int) $usersBefore[0]['id'] === $userId
);

dbTestCheck(
    'コミット後のタスク保持',
    count($tasksBefore) === 1
    && (int) $tasksBefore[0]['id'] === $taskId
    && $tasksBefore[0]['title'] === 'コミット確認用タスク'
);

// 別の接続からも保存済みデータを確認する。
$secondPdo = new PDO('sqlite:' . $dbPath, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    (class_exists(\Pdo\Sqlite::class) ? \Pdo\Sqlite::ATTR_OPEN_FLAGS : PDO::SQLITE_ATTR_OPEN_FLAGS) => (class_exists(\Pdo\Sqlite::class) ? \Pdo\Sqlite::OPEN_READONLY : PDO::SQLITE_OPEN_READONLY)
]);

dbTestCheck(
    '別接続からの保存済みデータ確認',
    $secondPdo->query(
        'SELECT * FROM users ORDER BY id'
    )->fetchAll() === $usersBefore
    && $secondPdo->query(
        'SELECT * FROM tasks ORDER BY id'
    )->fetchAll() === $tasksBefore
);

$secondPdo = null;

// 新規登録のロールバック
$pdo->beginTransaction();

$rollbackUserId = dbTestTransactionInsertUser($pdo);

dbTestTransactionInsertTask(
    $pdo,
    $rollbackUserId,
    'ロールバック確認用タスク'
);

$pdo->rollBack();

dbTestCheck(
    'ロールバック後のトランザクション終了',
    !$pdo->inTransaction()
);

dbTestCheck(
    'ロールバックによるユーザー登録の取り消し',
    $pdo->query(
        'SELECT * FROM users ORDER BY id'
    )->fetchAll() === $usersBefore
);

dbTestCheck(
    'ロールバックによるタスク登録の取り消し',
    $pdo->query(
        'SELECT * FROM tasks ORDER BY id'
    )->fetchAll() === $tasksBefore
);

// 処理途中で制約違反が発生した場合
$pdo->beginTransaction();

$constraintRejected = false;

try {
    $errorUserId = dbTestTransactionInsertUser($pdo);

    dbTestTransactionInsertTask(
        $pdo,
        $errorUserId,
        '制約違反前の正常なタスク'
    );

    // 空のタイトルはCHECK制約によって拒否される。
    dbTestTransactionInsertTask(
        $pdo,
        $errorUserId,
        ''
    );

} catch (PDOException $exception) {
    $constraintRejected =
        (string) $exception->getCode() === '23000';

} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

dbTestCheck(
    'トランザクション内の制約違反検出',
    $constraintRejected
);

dbTestCheck(
    '制約違反後のロールバック',
    !$pdo->inTransaction()
);

dbTestCheck(
    '制約違反前に登録したデータの取り消し',
    $pdo->query(
        'SELECT * FROM users ORDER BY id'
    )->fetchAll() === $usersBefore
    && $pdo->query(
        'SELECT * FROM tasks ORDER BY id'
    )->fetchAll() === $tasksBefore
);

// 更新処理のロールバック
$pdo->beginTransaction();

$statement = $pdo->prepare(
    'UPDATE tasks
     SET title = :title
     WHERE id = :id'
);

$statement->execute([
    'title' => '変更後のタイトル',
    'id' => $taskId
]);

$updated = $statement->rowCount() === 1;

$pdo->rollBack();

dbTestCheck(
    '更新処理のロールバック',
    $updated
    && $pdo->query(
        'SELECT * FROM tasks ORDER BY id'
    )->fetchAll() === $tasksBefore
);

// 削除処理のロールバック
$pdo->beginTransaction();

$statement = $pdo->prepare(
    'DELETE FROM tasks WHERE id = :id'
);

$statement->execute([
    'id' => $taskId
]);

$deleted = $statement->rowCount() === 1;

$pdo->rollBack();

dbTestCheck(
    '削除処理のロールバック',
    $deleted
    && $pdo->query(
        'SELECT * FROM tasks ORDER BY id'
    )->fetchAll() === $tasksBefore
);

// すべての処理後に既存データが保持されているか確認する。
dbTestCheck(
    '既存ユーザーの保持',
    $pdo->query(
        'SELECT * FROM users ORDER BY id'
    )->fetchAll() === $usersBefore
);

dbTestCheck(
    '既存タスクの保持',
    $pdo->query(
        'SELECT * FROM tasks ORDER BY id'
    )->fetchAll() === $tasksBefore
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
