<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/tests/test_helpers.php';

function routerTestRequest(
    string $address,
    string $route,
    string $method = 'GET'
): array {
    $context = stream_context_create([
        'http' => [
            'method' => $method,
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 5,
        ],
    ]);

    $body = file_get_contents(
        'http://' . $address . $route,
        false,
        $context
    );

    $headers = $http_response_header ?? [];

    preg_match(
        '/^HTTP\/\S+ (\d{3})/',
        $headers[0] ?? '',
        $matches
    );

    return [
        'status' => (int) ($matches[1] ?? 0),
        'body' => $body,
        'headers' => $headers,
    ];
}

$directory = commonTestCreateEnvironment();
$process = null;
$socket = null;

try {
    $socket = stream_socket_server('tcp://127.0.0.1:0');

    if ($socket === false) {
        throw new RuntimeException('空きポート取得失敗');
    }

    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $socket = null;

    if ($address === false) {
        throw new RuntimeException('アドレス取得失敗');
    }

    $environment = commonTestEnvironment($directory);
    $environment['GEMINI_API_KEY'] = '';
    $environment['FIRSTSTEP_DEMO'] = '0';

    $process = proc_open(
        [
            PHP_BINARY,
            '-S', $address,
            '-t', COMMON_TEST_ROOT,
            COMMON_TEST_ROOT . '/router.php',
        ],
        [
            0 => ['pipe', 'r'],
            1 => ['file', $directory . '/server.log', 'a'],
            2 => ['redirect', 1],
        ],
        $pipes,
        COMMON_TEST_ROOT,
        $environment
    );

    if (!is_resource($process)) {
        throw new RuntimeException('サーバー起動失敗');
    }

    fclose($pipes[0]);

    $ready = false;

    for ($attempt = 0; $attempt < 30; $attempt++) {
        $connection = @stream_socket_client(
            'tcp://' . $address,
            $errorCode,
            $errorMessage,
            0.1
        );

        if ($connection !== false) {
            fclose($connection);
            $ready = true;
            break;
        }

        usleep(100000);
    }

    commonTestCheck('テストサーバー起動', $ready);

    if (!$ready) {
        throw new RuntimeException('サーバー接続失敗');
    }

    $publicRoutes = [
        '/',
        '/front.php',
        '/home.php',
        '/todo/',
        '/todo/index.php',
        '/ai-suggest/',
        '/ai-suggest/index.php',
        '/learning/',
        '/learning/index.php',
        '/progress.php',
        '/common/ui.css',
        '/common/phone-preview.css',
        '/common/ui-state.js',
        '/todo/style.css',
        '/ai-suggest/assets/style.css',
        '/ai-suggest/assets/plan_form.js',
        '/learning/style.css',
    ];

    foreach ($publicRoutes as $route) {
        $response = routerTestRequest($address, $route);

        commonTestCheck(
            '公開対象 ' . $route,
            $response['status'] === 200
        );
    }

    $privateRoutes = [
        '/.env',
        '/.env.example',
        '/.git/config',
        '/README.md',
        '/AGENTS.md',
        '/database/schema.sql',
        '/database/init.php',
        '/database/migrate.php',
        '/database/connection.php',
        '/config/env.php',
        '/common/session.php',
        '/todo/repository.php',
        '/todo/tests/test_todo.php',
        '/demo/seed.php',
        '/project/cron/daily_collect.php',
        '/router.php',
        '/start.sh',
        '/tests/test_router.php',
        '/notify.php/unknown',
        '/api/unknown',
    ];

    foreach ($privateRoutes as $route) {
        $response = routerTestRequest($address, $route);

        commonTestCheck(
            '非公開対象 ' . $route,
            $response['status'] === 404
        );
    }

    foreach (['/todo', '/ai-suggest', '/learning'] as $route) {
        $response = routerTestRequest($address, $route);

        commonTestCheck(
            'リダイレクト ' . $route,
            $response['status'] === 308
            && in_array(
                'Location: ' . $route . '/',
                $response['headers'],
                true
            )
        );
    }

    $apiRoutes = [
        '/health',
        '/notify.php/health',
        '/notify.php',
        '/api/csrf',
        '/api/notifications',
        '/api/progress',
        '/api/next-action',
        '/notify.php/api/notifications',
        '/notify.php/api/progress',
        '/notify.php/api/next-action',
    ];

    foreach ($apiRoutes as $route) {
        $response = routerTestRequest($address, $route);

        commonTestCheck(
            'API ' . $route,
            $response['status'] === 200
            && is_array(json_decode(
                (string) $response['body'],
                true
            ))
        );
    }

    $response = routerTestRequest($address, '/health');

    commonTestCheck(
        'ヘルスチェックの内容',
        json_decode((string) $response['body'], true)
            === ['status' => 'ok']
    );

    foreach ([
        '/project/api/collect.php',
        '/ai-suggest/create_plan.php',
    ] as $route) {
        $response = routerTestRequest($address, $route);

        commonTestCheck(
            'GETによる更新拒否 ' . $route,
            $response['status'] === 405
        );
    }

    foreach ([
        '/api/notifications',
        '/api/progress/history',
    ] as $route) {
        $response = routerTestRequest(
            $address,
            $route,
            'POST'
        );

        commonTestCheck(
            'CSRFなしの更新拒否 ' . $route,
            $response['status'] === 403
        );
    }

    $response = routerTestRequest(
        $address,
        '/api/notifications/notif-'
            . str_repeat('0', 32) . '/read',
        'PATCH'
    );

    commonTestCheck(
        'CSRFなしの既読更新拒否',
        $response['status'] === 403
    );

} catch (Throwable $exception) {
    commonTestCheck('テスト実行', false);
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
} finally {
    if (is_resource($process)) {
        proc_terminate($process);
        proc_close($process);
    }

    if (is_resource($socket)) {
        fclose($socket);
    }
}

commonTestFinish();
