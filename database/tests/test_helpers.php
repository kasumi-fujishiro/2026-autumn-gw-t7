<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

const DB_TEST_ROOT = __DIR__ . '/..';

$passed = 0;
$failed = 0;

// テスト結果を記録する。
function dbTestCheck(string $name, bool $result): void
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

// 実際のDBと分離したテスト専用ディレクトリを作成する。
function dbTestCreateDirectory(): string
{
    $base = realpath(sys_get_temp_dir());

    if ($base === false) {
        throw new RuntimeException(
            '一時ディレクトリを確認できません。'
        );
    }

    $directory = $base . DIRECTORY_SEPARATOR
        . 'common-db-test-' . bin2hex(random_bytes(16));

    if (!mkdir($directory, 0700)) {
        throw new RuntimeException(
            'テスト用ディレクトリを作成できません。'
        );
    }

    // テストが途中で終了した場合も後片付けを行う。
    register_shutdown_function(
        static function () use ($directory): void {
            dbTestRemoveDirectory($directory);
        }
    );

    return $directory;
}

// 作成したテスト専用ディレクトリ内だけを削除する。
function dbTestRemoveDirectory(string $directory): void
{
    if (!is_dir($directory) || is_link($directory)) {
        return;
    }

    $files = scandir($directory);

    if ($files === false) {
        return;
    }

    foreach ($files as $file) {
        if ($file === '.' || $file === '..') {
            continue;
        }

        $path = $directory . DIRECTORY_SEPARATOR . $file;

        if (is_file($path) || is_link($path)) {
            if (!unlink($path)) {
                fwrite(STDERR, "テスト用ファイルを削除できませんでした。\n");
            }
        }
    }

    if (!rmdir($directory)) {
        fwrite(STDERR, "テスト用ディレクトリを削除できませんでした。\n");
    }
}

// 別のPHPプロセスで実行し、終了コードと出力を取得する。
function dbTestRunPhp(
    array $arguments,
    ?string $dbPath
): array {
    $command = [
        PHP_BINARY,
        '-d',
        'error_reporting=E_ALL',
        '-d',
        'display_errors=1',
        ...$arguments
    ];

    $environment = getenv();

    if ($dbPath === null) {
        unset($environment['DB_PATH']);
    } else {
        $environment['DB_PATH'] = $dbPath;
    }

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['redirect', 1]
    ];

    $process = proc_open(
        $command,
        $descriptors,
        $pipes,
        null,
        $environment
    );

    if (!is_resource($process)) {
        throw new RuntimeException(
            'テスト用PHPプロセスを起動できません。'
        );
    }

    fclose($pipes[0]);

    $output = stream_get_contents($pipes[1]);

    fclose($pipes[1]);

    $exitCode = proc_close($process);

    if ($output === false) {
        throw new RuntimeException(
            'テスト結果を取得できません。'
        );
    }

    return [
        'exit_code' => $exitCode,
        'output' => $output
    ];
}

// 既存の初期化処理を使用する。
function dbTestInitialize(string $dbPath): array
{
    return dbTestRunPhp(
        [DB_TEST_ROOT . '/init.php'],
        $dbPath
    );
}

// テスト結果を集計する。
function dbTestFinish(): void
{
    global $passed, $failed;

    echo "\n";
    echo "成功: {$passed} 件\n";
    echo "失敗: {$failed} 件\n";

    exit($failed === 0 ? 0 : 1);
}
