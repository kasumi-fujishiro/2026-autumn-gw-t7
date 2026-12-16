<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

const COMMON_TEST_ROOT = __DIR__ . '/../..';

$commonTestResults = [];

// ヘッダー処理を妨げないように結果を保持する。
function commonTestCheck(string $name, bool $result): void
{
    global $commonTestResults;

    $commonTestResults[] = [$name, $result];
}

// 想定した例外が発生するか確認する。
function commonTestReject(
    callable $action,
    string $message = ''
): bool {
    try {
        $action();
    } catch (RuntimeException $exception) {
        return $message === ''
            || str_contains($exception->getMessage(), $message);
    }

    return false;
}

// シンボリックリンクをたどらずに一時環境を削除する。
function commonTestRemoveDirectory(string $directory): void
{
    if (is_link($directory) || !is_dir($directory)) {
        return;
    }

    foreach (scandir($directory) as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }

        $path = $directory . '/' . $name;

        if (is_dir($path) && !is_link($path)) {
            commonTestRemoveDirectory($path);
        } else {
            unlink($path);
        }
    }

    rmdir($directory);
}

// 子プロセスにもテスト専用の保存先を使用させる。
function commonTestEnvironment(string $directory): array
{
    $environment = getenv();

    $environment['DB_PATH'] = $directory . '/app.sqlite';
    $environment['SESSION_SAVE_PATH'] = $directory . '/sessions';

    unset($environment['PHP_CLI_SERVER_WORKERS']);

    return $environment;
}

function commonTestRunPhp(
    array $arguments,
    string $directory
): array {
    $process = proc_open(
        [
            PHP_BINARY,
            '-d', 'error_reporting=E_ALL',
            '-d', 'display_errors=1',
            '-d', 'session.auto_start=0',
            ...$arguments
        ],
        [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['redirect', 1]
        ],
        $pipes,
        null,
        commonTestEnvironment($directory)
    );

    if (!is_resource($process)) {
        throw new RuntimeException(
            'テスト用PHPを起動できません。'
        );
    }

    fclose($pipes[0]);

    $output = stream_get_contents($pipes[1]);

    fclose($pipes[1]);

    return [
        'exit_code' => proc_close($process),
        'output' => $output
    ];
}

// 通常の開発環境から独立したDBと保存先を作成する。
function commonTestCreateEnvironment(): string
{
    $base = realpath(sys_get_temp_dir());

    if ($base === false) {
        throw new RuntimeException(
            '一時ディレクトリを確認できません。'
        );
    }

    $directory = $base . '/common-session-test-'
        . bin2hex(random_bytes(16));

    if (!mkdir($directory, 0700)) {
        throw new RuntimeException(
            'テスト環境を作成できません。'
        );
    }

    register_shutdown_function(
        static function () use ($directory): void {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }

            commonTestRemoveDirectory($directory);
        }
    );

    if (!mkdir($directory . '/sessions', 0700)) {
        throw new RuntimeException(
            'セッション保存先を作成できません。'
        );
    }

    $result = commonTestRunPhp(
        [COMMON_TEST_ROOT . '/database/init.php'],
        $directory
    );

    if (
        $result['exit_code'] !== 0
        || !is_file($directory . '/app.sqlite')
    ) {
        throw new RuntimeException(
            'テスト用DBの初期化に失敗しました。'
        );
    }

    putenv('DB_PATH=' . $directory . '/app.sqlite');
    putenv(
        'SESSION_SAVE_PATH=' . $directory . '/sessions'
    );

    return $directory;
}

function commonTestUserCount(PDO $pdo): int
{
    return (int) $pdo->query(
        'SELECT COUNT(*) FROM users'
    )->fetchColumn();
}

function commonTestFinish(): void
{
    global $commonTestResults;

    $passed = 0;
    $failed = 0;

    foreach ($commonTestResults as [$name, $result]) {
        echo ($result ? '[PASS] ' : '[FAIL] ')
            . $name . PHP_EOL;

        if ($result) {
            $passed++;
        } else {
            $failed++;
        }
    }

    echo PHP_EOL;
    echo "成功: {$passed} 件\n";
    echo "失敗: {$failed} 件\n";

    exit($failed === 0 ? 0 : 1);
}
