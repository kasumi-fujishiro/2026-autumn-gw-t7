<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLIから実行してください。');
}

require_once __DIR__ . '/connection.php';

// バージョンごとの更新SQLを管理する。
const COMMON_DB_MIGRATIONS = [
    2 => '002_add_ai_tables.sql',
    3 => '003_add_learning_notify_tables.sql',
];

$pdo = null;
$transactionStarted = false;

try {
    $path = getCommonDatabasePath();

    if (!is_file($path)) {
        throw new RuntimeException(
            '先に共通DBを初期化してください。'
        );
    }

    if (!is_readable($path) || !is_writable($path)) {
        throw new RuntimeException(
            '共通DBへのアクセス権限がありません。'
        );
    }

    // 既存DBのみを開き、新規ファイルの作成を防ぐ。
    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        (class_exists(\Pdo\Sqlite::class) ? \Pdo\Sqlite::ATTR_OPEN_FLAGS : PDO::SQLITE_ATTR_OPEN_FLAGS) => (class_exists(\Pdo\Sqlite::class) ? \Pdo\Sqlite::OPEN_READWRITE : PDO::SQLITE_OPEN_READWRITE),
    ]);

    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec(
        'PRAGMA busy_timeout = ' . COMMON_DB_BUSY_TIMEOUT
    );

    if ((int) $pdo->query('PRAGMA foreign_keys')->fetchColumn() !== 1) {
        throw new RuntimeException(
            '外部キー制約を有効にできません。'
        );
    }

    // 更新処理の競合を防ぐため、先に書き込みロックを取得する。
    $pdo->exec('BEGIN IMMEDIATE');
    $transactionStarted = true;

    $currentVersion = (int) $pdo
        ->query('PRAGMA user_version')
        ->fetchColumn();

    if (
        $currentVersion < 1 ||
        $currentVersion > COMMON_DB_SCHEMA_VERSION
    ) {
        throw new RuntimeException(
            '対応していないスキーマバージョンです。'
        );
    }

    if ($currentVersion === COMMON_DB_SCHEMA_VERSION) {
        validateCommonDatabaseSchema($pdo);

        $pdo->exec('COMMIT');
        $transactionStarted = false;

        echo "共通DBは最新バージョンです。\n";
        exit(0);
    }

    // 既存DBの基本テーブルを確認する。
    $statement = $pdo->prepare(
        "SELECT COUNT(*) FROM sqlite_master
         WHERE type = 'table' AND name = :name"
    );

    $requiredTables = ['users', 'tasks'];

    if ($currentVersion >= 2) {
        $requiredTables = array_merge($requiredTables, [
            'task_info',
            'collect_log',
            'task_plans',
            'task_steps',
        ]);
    }

    foreach ($requiredTables as $table) {
        $statement->execute(['name' => $table]);

        if ((int) $statement->fetchColumn() !== 1) {
            throw new RuntimeException(
                '既存DBに必要なテーブルがありません。'
            );
        }
    }

    $statement->closeCursor();

    // バージョンを飛ばさず、順番に更新する。
    for (
        $version = $currentVersion + 1;
        $version <= COMMON_DB_SCHEMA_VERSION;
        $version++
    ) {
        $filename = COMMON_DB_MIGRATIONS[$version] ?? null;

        if ($filename === null) {
            throw new RuntimeException(
                '必要な更新ファイルが定義されていません。'
            );
        }

        $migrationPath = __DIR__ . '/migrations/' . $filename;

        if (!is_file($migrationPath) || !is_readable($migrationPath)) {
            throw new RuntimeException(
                '更新ファイルを読み込めません。'
            );
        }

        $sql = file_get_contents($migrationPath);

        if ($sql === false || trim($sql) === '') {
            throw new RuntimeException(
                '更新SQLが空または不正です。'
            );
        }

        $pdo->exec($sql);
        $pdo->exec('PRAGMA user_version = ' . $version);
    }

    validateCommonDatabaseSchema($pdo);

    // 更新後の外部キー整合性を確認する。
    $foreignKeyErrors = $pdo
        ->query('PRAGMA foreign_key_check')
        ->fetchAll();

    if ($foreignKeyErrors !== []) {
        throw new RuntimeException(
            '外部キーの整合性確認に失敗しました。'
        );
    }

    $integrity = $pdo
        ->query('PRAGMA integrity_check')
        ->fetchAll(PDO::FETCH_COLUMN);

    if ($integrity !== ['ok']) {
        throw new RuntimeException(
            'DBの整合性確認に失敗しました。'
        );
    }

    $pdo->exec('COMMIT');
    $transactionStarted = false;

    echo "共通DBの更新が完了しました。\n";
    echo "Version {$currentVersion} → "
        . COMMON_DB_SCHEMA_VERSION . "\n";

} catch (Throwable $exception) {
    if ($pdo instanceof PDO && $transactionStarted) {
        try {
            $pdo->exec('ROLLBACK');
        } catch (Throwable $rollbackException) {
            fwrite(
                STDERR,
                "ロールバックの完了を確認できませんでした。\n"
            );
        }
    }

    fwrite(STDERR, "共通DBの更新に失敗しました。\n");
    exit(1);
}
