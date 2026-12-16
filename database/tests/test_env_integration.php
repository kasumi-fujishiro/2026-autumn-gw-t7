<?php
declare(strict_types=1);

require_once __DIR__ . '/test_helpers.php';

$directory = dbTestCreateDirectory();
$fixtureRoot = $directory . '/fixture';
$fixtureDatabase = $fixtureRoot . '/database';
$fixtureConfig = $fixtureRoot . '/config';
$envFile = $fixtureRoot . '/.env';
$dbPath = $directory . '/env.sqlite';
$overridePath = $directory . '/override.sqlite';

try {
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
        )
        && copy(
            DB_TEST_ROOT . '/schema.sql',
            $fixtureDatabase . '/schema.sql'
        );

    if (!$prepared) {
        throw new RuntimeException(
            '検証環境を作成できません。'
        );
    }

    $writeEnv = static function (string $content) use ($envFile): void {
        if (file_put_contents($envFile, $content) === false) {
            throw new RuntimeException(
                'テスト用環境設定を作成できません。'
            );
        }
    };

    $writeEnv("DB_PATH={$dbPath}\n");

    $result = dbTestRunPhp(
        [$fixtureDatabase . '/init.php'],
        null
    );

    dbTestCheck(
        '.envによるDB初期化',
        $result['exit_code'] === 0
        && is_file($dbPath)
    );

    $connectionCode = 'require '
        . var_export(
            $fixtureDatabase . '/connection.php',
            true
        )
        . '; echo getCommonPdo()->query("PRAGMA user_version")'
        . '->fetchColumn();';

    $result = dbTestRunPhp(
        ['-r', $connectionCode],
        null
    );

    dbTestCheck(
        '.envによるDB接続',
        $result['exit_code'] === 0
        && trim($result['output']) === '1'
    );

    $result = dbTestRunPhp(
        [$fixtureDatabase . '/init.php'],
        $overridePath
    );

    dbTestCheck(
        '実行環境のDB_PATHを優先',
        $result['exit_code'] === 0
        && is_file($overridePath)
    );

    $writeEnv("# DB_PATH未設定\n");

    $result = dbTestRunPhp(
        [$fixtureDatabase . '/init.php'],
        null
    );

    dbTestCheck(
        'DB_PATH未設定時の拒否',
        $result['exit_code'] === 1
    );

    $writeEnv("DB_PATH=relative.sqlite\n");

    $result = dbTestRunPhp(
        [$fixtureDatabase . '/init.php'],
        null
    );

    dbTestCheck(
        '.envの不正な相対パスを拒否',
        $result['exit_code'] === 1
    );

} finally {
    dbTestRemoveDirectory($fixtureDatabase);
    dbTestRemoveDirectory($fixtureConfig);
    dbTestRemoveDirectory($fixtureRoot);
}

dbTestFinish();
