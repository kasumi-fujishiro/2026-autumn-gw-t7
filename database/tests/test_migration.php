<?php
declare(strict_types=1);

require_once __DIR__ . '/test_helpers.php';

function migrationTestOpen(string $path): PDO
{
    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $pdo->exec('PRAGMA foreign_keys = ON');

    return $pdo;
}

function migrationTestCreateV1(string $path): PDO
{
    $pdo = migrationTestOpen($path);

    $schema = file_get_contents(
        __DIR__ . '/fixtures/schema_v1.sql'
    );

    if ($schema === false || trim($schema) === '') {
        throw new RuntimeException(
            'Version 1のスキーマを取得できません。'
        );
    }

    $pdo->exec($schema);
    $pdo->exec('PRAGMA user_version = 1');

    $pdo->exec("
        INSERT INTO users (id, created_at)
        VALUES (1, 1760000000), (2, 1760000000);

        INSERT INTO tasks (
            id, user_id, title, memo, deadline,
            priority, status, created_at,
            updated_at, deleted_at
        ) VALUES
        (
            1, 1, '保持確認', 'メモ', 1760100000,
            'high', 'in_progress', 1760000000,
            1760000100, NULL
        ),
        (
            2, 2, '削除済みタスク', NULL, NULL,
            'low', 'completed', 1760000000,
            1760000200, 1760000200
        );
    ");

    return $pdo;
}

function migrationTestVersion(PDO $pdo): int
{
    return (int) $pdo->query(
        'PRAGMA user_version'
    )->fetchColumn();
}

function migrationTestSchema(PDO $pdo): array
{
    return $pdo->query("
        SELECT type, name, tbl_name, sql
        FROM sqlite_master
        ORDER BY type, name
    ")->fetchAll();
}

function migrationTestData(PDO $pdo): array
{
    return [
        'users' => $pdo->query(
            'SELECT * FROM users ORDER BY id'
        )->fetchAll(),
        'tasks' => $pdo->query(
            'SELECT * FROM tasks ORDER BY id'
        )->fetchAll(),
        'sequence' => $pdo->query(
            'SELECT * FROM sqlite_sequence ORDER BY name'
        )->fetchAll(),
    ];
}

function migrationTestRun(string $path): array
{
    return dbTestRunPhp(
        [DB_TEST_ROOT . '/migrate.php'],
        $path
    );
}

$directory = dbTestCreateDirectory();
$oldPath = $directory . '/old.sqlite';
$newPath = $directory . '/new.sqlite';

// Version 1からの更新と既存データ保持
$pdo = migrationTestCreateV1($oldPath);
$dataBefore = migrationTestData($pdo);
$pdo = null;

$result = migrationTestRun($oldPath);

dbTestCheck(
    'Version 1から3への連続更新',
    $result['exit_code'] === 0
);

$pdo = migrationTestOpen($oldPath);

dbTestCheck(
    '更新後のバージョン',
    migrationTestVersion($pdo) === 3
);

dbTestCheck(
    '既存データ・論理削除・採番情報の保持',
    migrationTestData($pdo) === $dataBefore
);

dbTestCheck(
    '更新後の外部キー整合性',
    $pdo->query('PRAGMA foreign_key_check')
        ->fetchAll() === []
);

dbTestCheck(
    '更新後のDB整合性',
    $pdo->query('PRAGMA integrity_check')
        ->fetchColumn() === 'ok'
);

$updatedSchema = migrationTestSchema($pdo);
$pdo = null;

// 更新済みDBに対する再実行
$result = migrationTestRun($oldPath);

dbTestCheck(
    '更新済みDBへの再実行',
    $result['exit_code'] === 0
    && trim($result['output'])
        === '共通DBは最新バージョンです。'
);

$pdo = migrationTestOpen($oldPath);

dbTestCheck(
    '再実行後のスキーマ保持',
    migrationTestSchema($pdo) === $updatedSchema
);

dbTestCheck(
    '再実行後の既存データ保持',
    migrationTestData($pdo) === $dataBefore
);

$pdo = null;

// 新規DBとのスキーマ一致
$result = dbTestInitialize($newPath);

dbTestCheck(
    '比較用の新規DB初期化',
    $result['exit_code'] === 0
);

$pdo = migrationTestOpen($newPath);

dbTestCheck(
    '新規DBと更新済みDBのスキーマ一致',
    migrationTestSchema($pdo) === $updatedSchema
);

$pdo = null;

// 未対応バージョンの拒否
foreach ([0, 999] as $version) {
    $path = $directory . '/version-' . $version . '.sqlite';

    $pdo = migrationTestCreateV1($path);
    $pdo->exec('PRAGMA user_version = ' . $version);

    $schemaBefore = migrationTestSchema($pdo);
    $dataBefore = migrationTestData($pdo);
    $pdo = null;

    $result = migrationTestRun($path);

    dbTestCheck(
        '未対応バージョンの拒否: ' . $version,
        $result['exit_code'] === 1
    );

    $pdo = migrationTestOpen($path);

    dbTestCheck(
        '未対応DBの保持: ' . $version,
        migrationTestVersion($pdo) === $version
        && migrationTestSchema($pdo) === $schemaBefore
        && migrationTestData($pdo) === $dataBefore
    );

    $pdo = null;
}

// 存在しないDBを作成しない。
$missingPath = $directory . '/missing.sqlite';
$result = migrationTestRun($missingPath);

dbTestCheck(
    '未初期化DBの更新拒否',
    $result['exit_code'] === 1
);

dbTestCheck(
    '未初期化DBの自動生成防止',
    !file_exists($missingPath)
);

// Version 1、2、3それぞれの必須テーブル欠損
foreach ([1, 2, 3] as $version) {
    $path = $directory . '/missing-table-' . $version . '.sqlite';

    $pdo = migrationTestOpen($path);
    $pdo->exec('PRAGMA user_version = ' . $version);
    $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY)');
    $schemaBefore = migrationTestSchema($pdo);
    $pdo = null;

    $result = migrationTestRun($path);

    dbTestCheck(
        '必須テーブル欠損の拒否: ' . $version,
        $result['exit_code'] === 1
    );

    $pdo = migrationTestOpen($path);

    dbTestCheck(
        '欠損DBのスキーマ保持: ' . $version,
        migrationTestVersion($pdo) === $version
        && migrationTestSchema($pdo) === $schemaBefore
    );

    $pdo = null;
}

// 更新途中の失敗によるロールバック
$rollbackPath = $directory . '/rollback.sqlite';
$pdo = migrationTestCreateV1($rollbackPath);

// 後続のCREATE TABLEで意図的に衝突させる。
$pdo->exec('CREATE TABLE task_plans (id INTEGER PRIMARY KEY)');

$schemaBefore = migrationTestSchema($pdo);
$dataBefore = migrationTestData($pdo);
$pdo = null;

$result = migrationTestRun($rollbackPath);

dbTestCheck(
    '更新途中の失敗を検出',
    $result['exit_code'] === 1
);

$pdo = migrationTestOpen($rollbackPath);

dbTestCheck(
    '失敗時のバージョン保持',
    migrationTestVersion($pdo) === 1
);

dbTestCheck(
    '追加途中のテーブル・インデックスのロールバック',
    migrationTestSchema($pdo) === $schemaBefore
);

dbTestCheck(
    '失敗時の既存データ保持',
    migrationTestData($pdo) === $dataBefore
);

dbTestCheck(
    'ロールバック後のDB整合性',
    $pdo->query('PRAGMA integrity_check')
        ->fetchColumn() === 'ok'
);

$pdo = null;

dbTestFinish();
