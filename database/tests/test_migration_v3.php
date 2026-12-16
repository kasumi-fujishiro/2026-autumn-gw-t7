<?php
declare(strict_types=1);

require_once __DIR__ . '/test_helpers.php';

function v3MigrationOpen(string $path): PDO
{
    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $pdo->exec('PRAGMA foreign_keys = ON');

    return $pdo;
}

function v3MigrationCreate(
    string $path,
    int $version
): PDO {
    $pdo = v3MigrationOpen($path);

    $schema = file_get_contents(
        __DIR__ . '/fixtures/schema_v' . $version . '.sql'
    );

    if ($schema === false || trim($schema) === '') {
        throw new RuntimeException('旧スキーマを取得できません。');
    }

    $pdo->exec($schema);
    $pdo->exec('PRAGMA user_version = ' . $version);

    $pdo->exec("
        INSERT INTO users (id, created_at)
        VALUES (1, 1760000000), (2, 1760000000);

        INSERT INTO tasks (
            id, user_id, title, created_at, updated_at
        ) VALUES
            (1, 1, '保持確認', 1760000000, 1760000000),
            (2, 2, '別ユーザー', 1760000000, 1760000000);

        UPDATE tasks
        SET deleted_at = 1760000100
        WHERE id = 2;
    ");

    if ($version === 2) {
        $pdo->exec("
            INSERT INTO task_info (
                id, task_id, summary, key_points,
                first_step, sources, collected_at
            ) VALUES (
                1, 1, '要約', '[\"要点\"]',
                '最初の一歩', '[]', 1760000000
            );

            INSERT INTO collect_log (task_id, last_at)
            VALUES (1, 1760000000);

            INSERT INTO task_plans (
                id, task_id, direction, created_at
            ) VALUES (1, 1, '学習計画', 1760000000);

            INSERT INTO task_steps (
                id, plan_id, title, step_order, minutes,
                remaining_minutes, type, reason, status,
                created_at, updated_at
            ) VALUES (
                1, 1, 'クイズ', 1, 10,
                5, 'quiz', '理解度確認', 'in_progress',
                1760000000, 1760000100
            );
        ");
    }

    return $pdo;
}

function v3MigrationSchema(PDO $pdo): array
{
    return $pdo->query("
        SELECT type, name, tbl_name, sql
        FROM sqlite_master
        ORDER BY type, name
    ")->fetchAll();
}

function v3MigrationData(PDO $pdo, int $version): array
{
    $tables = ['users', 'tasks'];

    if ($version >= 2) {
        $tables = array_merge($tables, [
            'task_info',
            'collect_log',
            'task_plans',
            'task_steps',
        ]);
    }

    $data = [];

    foreach ($tables as $table) {
        $order = $table === 'collect_log' ? 'task_id' : 'id';

        $data[$table] = $pdo->query(
            "SELECT * FROM {$table} ORDER BY {$order}"
        )->fetchAll();
    }

    $data['sequence'] = $pdo->query(
        'SELECT * FROM sqlite_sequence ORDER BY name'
    )->fetchAll();

    return $data;
}

function v3MigrationRun(string $path): array
{
    return dbTestRunPhp(
        [DB_TEST_ROOT . '/migrate.php'],
        $path
    );
}

function v3MigrationVersion(PDO $pdo): int
{
    return (int) $pdo->query(
        'PRAGMA user_version'
    )->fetchColumn();
}

$directory = dbTestCreateDirectory();
$oldPath = $directory . '/v2.sqlite';
$newPath = $directory . '/v3.sqlite';

$pdo = v3MigrationCreate($oldPath, 2);
$dataBefore = v3MigrationData($pdo, 2);
$pdo = null;

$result = v3MigrationRun($oldPath);

dbTestCheck(
    'Version 2から3への更新',
    $result['exit_code'] === 0
    && str_contains($result['output'], 'Version 2 → 3')
);

if ($result['exit_code'] !== 0) {
    dbTestFinish();
}

$pdo = v3MigrationOpen($oldPath);

dbTestCheck(
    'Version 3への更新確認',
    v3MigrationVersion($pdo) === 3
);

dbTestCheck(
    '既存6テーブルと採番情報の保持',
    v3MigrationData($pdo, 2) === $dataBefore
);

foreach ([
    'notifications',
    'progress_history',
    'learning_contents',
    'learning_history',
] as $table) {
    dbTestCheck(
        $table . 'の追加と初期状態',
        (int) $pdo->query(
            "SELECT COUNT(*) FROM {$table}"
        )->fetchColumn() === 0
    );
}

dbTestCheck(
    '更新後の外部キー整合性',
    $pdo->query('PRAGMA foreign_key_check')->fetchAll() === []
);

dbTestCheck(
    '更新後のDB整合性',
    $pdo->query('PRAGMA integrity_check')->fetchColumn() === 'ok'
);

$updatedSchema = v3MigrationSchema($pdo);
$pdo = null;

$result = dbTestInitialize($newPath);

dbTestCheck(
    'Version 3の新規初期化',
    $result['exit_code'] === 0
);

if ($result['exit_code'] !== 0) {
    dbTestFinish();
}

$pdo = v3MigrationOpen($newPath);

dbTestCheck(
    '新規DBと更新後DBのスキーマ一致',
    v3MigrationSchema($pdo) === $updatedSchema
);

$pdo = null;

$result = v3MigrationRun($oldPath);

dbTestCheck(
    'Version 3への再実行',
    $result['exit_code'] === 0
    && trim($result['output']) === '共通DBは最新バージョンです。'
);

$pdo = v3MigrationOpen($oldPath);

dbTestCheck(
    '再実行後のスキーマ・データ保持',
    v3MigrationSchema($pdo) === $updatedSchema
    && v3MigrationData($pdo, 2) === $dataBefore
);

$pdo = null;

// Version 3の更新途中で衝突させる。
// Version 1からの場合はVersion 2の更新も取り消される。
foreach ([1, 2] as $version) {
    $path = $directory . '/rollback-' . $version . '.sqlite';
    $pdo = v3MigrationCreate($path, $version);

    $pdo->exec(
        'CREATE TABLE learning_history (id INTEGER PRIMARY KEY)'
    );

    $schemaBefore = v3MigrationSchema($pdo);
    $dataBefore = v3MigrationData($pdo, $version);
    $pdo = null;

    $result = v3MigrationRun($path);

    dbTestCheck(
        'Version 3更新途中の失敗検出: ' . $version,
        $result['exit_code'] === 1
    );

    $pdo = v3MigrationOpen($path);

    dbTestCheck(
        '元のバージョン保持: ' . $version,
        v3MigrationVersion($pdo) === $version
    );

    dbTestCheck(
        '更新全体のロールバック: ' . $version,
        v3MigrationSchema($pdo) === $schemaBefore
    );

    dbTestCheck(
        '失敗時の既存データ保持: ' . $version,
        v3MigrationData($pdo, $version) === $dataBefore
    );

    dbTestCheck(
        'ロールバック後の整合性: ' . $version,
        $pdo->query('PRAGMA integrity_check')->fetchColumn() === 'ok'
        && $pdo->query('PRAGMA foreign_key_check')->fetchAll() === []
    );

    $pdo = null;
}

dbTestFinish();
