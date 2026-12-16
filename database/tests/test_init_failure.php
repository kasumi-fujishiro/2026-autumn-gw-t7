<?php
declare(strict_types=1);

require_once __DIR__ . '/test_helpers.php';

$directory = dbTestCreateDirectory();
$fixtureRoot = $directory . '/fixture';
$fixtureDatabase = $fixtureRoot . '/database';
$fixtureConfig = $fixtureRoot . '/config';
$dbPath = $directory . '/failed.sqlite';

// 元のファイルが変更されていないことを確認するため、
// テスト開始前のハッシュ値を取得する。
$connectionHash = hash_file(
    'sha256',
    DB_TEST_ROOT . '/connection.php'
);

$initHash = hash_file(
    'sha256',
    DB_TEST_ROOT . '/init.php'
);

$schemaHash = hash_file(
    'sha256',
    DB_TEST_ROOT . '/schema.sql'
);

try {
    // 実際のDBやスキーマを変更せず、
    // 一時ディレクトリ内に検証環境を作成する。
    $prepared = mkdir($fixtureRoot, 0700)
        && mkdir($fixtureDatabase, 0700)
        && mkdir($fixtureConfig, 0700)
        && copy(
            DB_TEST_ROOT . '/../config/env.php',
            $fixtureConfig . '/env.php'
        )
        && copy(
            DB_TEST_ROOT . '/connection.php',
            $fixtureDatabase . '/connection.php'
        )
        && copy(
            DB_TEST_ROOT . '/init.php',
            $fixtureDatabase . '/init.php'
        );

    if ($prepared) {
        // 最初のSQLは正常だが、次のSQLで失敗する。
        $invalidSchema = <<<'SQL'
CREATE TABLE users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    created_at INTEGER NOT NULL
);

CREATE TABLE tasks (
    id INTEGER PRIMARY KEY,
    INVALID SQL SYNTAX !!!
);
SQL;

        $prepared = file_put_contents(
            $fixtureDatabase . '/schema.sql',
            $invalidSchema
        ) !== false;
    }

    dbTestCheck(
        '検証環境の作成',
        $prepared
    );

    if ($prepared) {
        $result = dbTestRunPhp(
            [$fixtureDatabase . '/init.php'],
            $dbPath
        );

        dbTestCheck(
            '不正なスキーマによる初期化失敗',
            $result['exit_code'] === 1
        );

        dbTestCheck(
            '初期化失敗メッセージの確認',
            trim($result['output'])
                === '共通DBの初期化に失敗しました。'
        );

        clearstatcache();

        dbTestCheck(
            '初期化に失敗したDBファイルの削除',
            !file_exists($dbPath)
        );

        dbTestCheck(
            'SQLiteの補助ファイルが残っていないこと',
            !file_exists($dbPath . '-journal')
            && !file_exists($dbPath . '-wal')
            && !file_exists($dbPath . '-shm')
        );

        dbTestCheck(
            '元のconnection.phpが変更されていないこと',
            $connectionHash !== false
            && hash_file(
                'sha256',
                DB_TEST_ROOT . '/connection.php'
            ) === $connectionHash
        );

        dbTestCheck(
            '元のinit.phpが変更されていないこと',
            $initHash !== false
            && hash_file(
                'sha256',
                DB_TEST_ROOT . '/init.php'
            ) === $initHash
        );

        dbTestCheck(
            '元のschema.sqlが変更されていないこと',
            $schemaHash !== false
            && hash_file(
                'sha256',
                DB_TEST_ROOT . '/schema.sql'
            ) === $schemaHash
        );
    }

} finally {
    // 共通テストヘルパーは再帰的な削除を行わないため、
    // 作成した階層を内側から順番に削除する。
    if (is_dir($fixtureDatabase)) {
        dbTestRemoveDirectory($fixtureDatabase);
    }

    if (is_dir($fixtureConfig)) {
        dbTestRemoveDirectory($fixtureConfig);
    }

    if (is_dir($fixtureRoot)) {
        dbTestRemoveDirectory($fixtureRoot);
    }
}

dbTestFinish();
