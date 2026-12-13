<?php
declare(strict_types=1);

require_once __DIR__ . '/test_helpers.php';

// テスト用HTTPリクエストを送信する。
function dbTestWebRequest(string $url): array
{
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'ignore_errors' => true,
            'timeout' => 3
        ]
    ]);

    $body = file_get_contents($url, false, $context);

    return [
        'status' => $http_response_header[0] ?? '',
        'body' => $body
    ];
}

$directory = dbTestCreateDirectory();
$webRoot = $directory . '/public';
$dbPath = $directory . '/app.sqlite';

$process = null;
$portSocket = null;

try {
    // 実際のリポジトリをWeb公開しない。
    $prepared = mkdir($webRoot, 0700)
        && copy(
            DB_TEST_ROOT . '/init.php',
            $webRoot . '/init.php'
        );

    if ($prepared) {
        $connectionPath = var_export(
            realpath(DB_TEST_ROOT . '/connection.php'),
            true
        );

        // DBパスの検証だけを行う専用ページを作成する。
        $probeCode = '<?php' . "\n"
            . 'require_once ' . $connectionPath . ';' . "\n"
            . <<<'PHP'
$mode = $_GET['mode'] ?? '';

if ($mode === 'inside') {
    putenv('DB_PATH=' . __DIR__ . '/test.sqlite');
} elseif ($mode === 'outside') {
    putenv('DB_PATH=' . dirname(__DIR__) . '/app.sqlite');
} else {
    http_response_code(400);
    exit;
}

try {
    getCommonDatabasePath();
    echo 'ALLOWED';
} catch (RuntimeException $exception) {
    http_response_code(403);
    echo $exception->getMessage();
}
PHP;

        $prepared = file_put_contents(
            $webRoot . '/probe.php',
            $probeCode
        ) !== false;
    }

    $prepared = $prepared && copy(
        DB_TEST_ROOT . '/migrate.php',
        $webRoot . '/migrate.php'
    );

    dbTestCheck('検証環境の作成', $prepared);

    if (!$prepared) {
        throw new RuntimeException(
            '検証環境を作成できませんでした。'
        );
    }

    // OSが割り当てた空きポートを使用する。
    $portSocket = stream_socket_server(
        'tcp://127.0.0.1:0'
    );

    if ($portSocket === false) {
        throw new RuntimeException(
            'テスト用ポートを確保できませんでした。'
        );
    }

    $address = stream_socket_get_name(
        $portSocket,
        false
    );

    fclose($portSocket);
    $portSocket = null;

    if ($address === false) {
        throw new RuntimeException(
            'テスト用アドレスを取得できませんでした。'
        );
    }

    $environment = getenv();
    $environment['DB_PATH'] = $dbPath;

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['file', $directory . '/server.log', 'a'],
        2 => ['redirect', 1]
    ];

    $process = proc_open(
        [
            PHP_BINARY,
            '-S',
            $address,
            '-t',
            $webRoot
        ],
        $descriptors,
        $pipes,
        null,
        $environment
    );

    if (!is_resource($process)) {
        throw new RuntimeException(
            'テスト用サーバーを起動できませんでした。'
        );
    }

    fclose($pipes[0]);

    $ready = false;

    // サーバーの起動を最大3秒間待機する。
    for ($attempt = 0; $attempt < 30; $attempt++) {
        $status = proc_get_status($process);

        if (!$status['running']) {
            break;
        }

        $socket = @stream_socket_client(
            'tcp://' . $address,
            $errorCode,
            $errorMessage,
            0.1
        );

        if ($socket !== false) {
            fclose($socket);
            $ready = true;
            break;
        }

        usleep(100000);
    }

    dbTestCheck(
        'テスト用サーバーの起動',
        $ready
    );

    if (!$ready) {
        throw new RuntimeException(
            'テスト用サーバーに接続できませんでした。'
        );
    }

    $baseUrl = 'http://' . $address;

    // Web経由での初期化を拒否する。
    $response = dbTestWebRequest(
        $baseUrl . '/init.php'
    );

    dbTestCheck(
        'Web経由の初期化拒否',
        str_contains($response['status'], ' 403 ')
    );

    dbTestCheck(
        'CLI実行を要求するメッセージ',
        $response['body'] === 'CLIから実行してください。'
    );

    clearstatcache(true, $dbPath);

    dbTestCheck(
        'Web経由でのDB生成防止',
        !file_exists($dbPath)
    );

    // Web経由でのマイグレーションを拒否する。
    $response = dbTestWebRequest(
        $baseUrl . '/migrate.php'
    );

    dbTestCheck(
        'Web経由のマイグレーション拒否',
        str_contains($response['status'], ' 403 ')
    );

    dbTestCheck(
        'マイグレーションのCLI実行要求',
        $response['body'] === 'CLIから実行してください。'
    );

    dbTestCheck(
        'Web経由のマイグレーションによるDB生成防止',
        !file_exists($dbPath)
    );

    // Web公開範囲内のDBパスを拒否する。
    $response = dbTestWebRequest(
        $baseUrl . '/probe.php?mode=inside'
    );

    dbTestCheck(
        'Web公開範囲内のDBパスの拒否',
        str_contains($response['status'], ' 403 ')
        && $response['body']
            === 'DBはリポジトリおよびWeb公開範囲の外に配置してください。'
    );

    // Web公開範囲外のDBパスは許可する。
    $response = dbTestWebRequest(
        $baseUrl . '/probe.php?mode=outside'
    );

    dbTestCheck(
        'Web公開範囲外のDBパスの許可',
        str_contains($response['status'], ' 200 ')
        && $response['body'] === 'ALLOWED'
    );

} catch (Throwable $exception) {
    dbTestCheck(
        'Web安全性テストの実行',
        false
    );

    fwrite(
        STDERR,
        $exception->getMessage() . PHP_EOL
    );

} finally {
    // テストの成否にかかわらずサーバーを停止する。
    if (is_resource($process)) {
        proc_terminate($process);
        proc_close($process);
    }

    if (is_resource($portSocket)) {
        fclose($portSocket);
    }

    if (is_dir($webRoot)) {
        dbTestRemoveDirectory($webRoot);
    }
}

dbTestFinish();
