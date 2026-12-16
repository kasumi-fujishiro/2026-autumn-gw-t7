<?php

declare(strict_types=1);

require_once __DIR__ . '/../../common/tests/test_helpers.php';

function todoPersistenceStartServer(string $directory): array
{
    $socket = stream_socket_server('tcp://127.0.0.1:0');

    if ($socket === false) {
        throw new RuntimeException('空きポートを取得できません。');
    }

    $address = stream_socket_get_name($socket, false);
    fclose($socket);

    if ($address === false) {
        throw new RuntimeException('アドレスを取得できません。');
    }

    $process = proc_open(
        [
            PHP_BINARY,
            '-d', 'error_reporting=E_ALL',
            '-d', 'display_errors=1',
            '-d', 'session.auto_start=0',
            '-d', 'date.timezone=UTC',
            '-S', $address,
            '-t', $directory . '/public'
        ],
        [
            0 => ['pipe', 'r'],
            1 => ['file', $directory . '/server.log', 'a'],
            2 => ['redirect', 1]
        ],
        $pipes,
        null,
        commonTestEnvironment($directory)
    );

    if (!is_resource($process)) {
        throw new RuntimeException('サーバーを起動できません。');
    }

    fclose($pipes[0]);

    for ($attempt = 0; $attempt < 30; $attempt++) {
        if (!proc_get_status($process)['running']) {
            break;
        }

        $connection = @stream_socket_client(
            'tcp://' . $address,
            $errorCode,
            $errorMessage,
            0.1
        );

        if ($connection !== false) {
            fclose($connection);

            return [$process, 'http://' . $address . '/'];
        }

        usleep(100000);
    }

    todoPersistenceStopServer($process);

    throw new RuntimeException('サーバーに接続できません。');
}

function todoPersistenceStopServer($process): void
{
    if (is_resource($process)) {
        proc_terminate($process);
        proc_close($process);
    }
}

function todoPersistenceRequest(
    string $url,
    string $cookie = '',
    ?array $data = null
): array {
    $headers = [
        'Content-Type: application/x-www-form-urlencoded'
    ];

    if ($cookie !== '') {
        $headers[] = 'Cookie: ' . $cookie;
    }

    $context = stream_context_create([
        'http' => [
            'method' => $data === null ? 'GET' : 'POST',
            'header' => implode("\r\n", $headers),
            'content' => $data === null
                ? ''
                : http_build_query($data),
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 5
        ]
    ]);

    $body = file_get_contents($url, false, $context);

    if ($body === false) {
        throw new RuntimeException('HTTP通信に失敗しました。');
    }

    $status = 0;

    foreach ($http_response_header ?? [] as $header) {
        if (preg_match('/^HTTP\/\S+ (\d+)/', $header, $match)) {
            $status = (int) $match[1];
        }

        if (preg_match(
            '/^Set-Cookie:\s*(FIRSTSTEPSESSION=[^;]+)/i',
            $header,
            $match
        )) {
            $cookie = $match[1];
        }
    }

    return [
        'status' => $status,
        'body' => $body,
        'cookie' => $cookie
    ];
}

function todoPersistenceToken(array $response): string
{
    preg_match(
        '/name="csrf_token"\s+value="([^"]+)"/',
        $response['body'],
        $match
    );

    if (empty($match[1]) || $response['cookie'] === '') {
        throw new RuntimeException('セッション取得に失敗しました。');
    }

    return $match[1];
}

$directory = commonTestCreateEnvironment();
$process = null;

try {
    // 実際のToDoを読み込む専用の公開ディレクトリを用意する。
    mkdir($directory . '/public', 0700);

    $entry = var_export(
        COMMON_TEST_ROOT . '/todo/index.php',
        true
    );

    file_put_contents(
        $directory . '/public/index.php',
        '<?php require ' . $entry . ';'
    );

    [$process, $url] = todoPersistenceStartServer($directory);

    $initial = todoPersistenceRequest($url);
    $cookie = $initial['cookie'];
    $token = todoPersistenceToken($initial);

    commonTestCheck(
        '初期画面を正常に表示',
        $initial['status'] === 200
    );

    $data = [
        'csrf_token' => $token,
        'title' => '永続化確認タスク',
        'description' => '再起動後も保持する',
        'deadline' => (new DateTimeImmutable('today', new DateTimeZone('Asia/Tokyo')))->modify('+3 days')->format('Y-m-d'),
        'priority' => 'high'
    ];

    $created = todoPersistenceRequest($url, $cookie, $data);

    commonTestCheck(
        'HTTP経由でタスクを登録',
        $created['status'] === 303
    );

    require_once COMMON_TEST_ROOT . '/database/connection.php';

    $pdo = getCommonPdo();
    $task = $pdo->query('SELECT * FROM tasks')->fetch();

    if ($task === false) {
        throw new RuntimeException('登録データがありません。');
    }

    $taskId = (string) $task['id'];

    $expectedDeadline = new DateTimeImmutable(
        (new DateTimeImmutable('today', new DateTimeZone('Asia/Tokyo')))->modify('+3 days')->format('Y-m-d') . ' 00:00:00',
        new DateTimeZone('Asia/Tokyo')
    );

    commonTestCheck(
        'サーバーがUTCでも締切はJST基準',
        $task['deadline'] === $expectedDeadline->getTimestamp()
    );

    todoPersistenceStopServer($process);
    $process = null;

    [$process, $url] = todoPersistenceStartServer($directory);

    $restored = todoPersistenceRequest($url, $cookie);

    commonTestCheck(
        '再起動後も同じCookieを維持',
        $restored['cookie'] === $cookie
    );

    commonTestCheck(
        '再起動後もタスクを表示',
        $restored['status'] === 200
        && str_contains($restored['body'], $data['title'])
        && str_contains($restored['body'], $data['description'])
        && str_contains($restored['body'], $data['deadline'])
    );

    commonTestCheck(
        '再起動後もCSRFトークンを維持',
        todoPersistenceToken($restored) === $token
    );

    commonTestCheck(
        '再起動によるユーザーの重複登録なし',
        commonTestUserCount($pdo) === 1
    );

    foreach (['0', '-1', '1.5', '01', str_repeat('9', 30)] as $id) {
        $response = todoPersistenceRequest(
            $url . '?edit=' . rawurlencode($id),
            $cookie
        );

        commonTestCheck(
            '不正な整数IDを拒否: ' . $id,
            $response['status'] === 404
        );
    }

    $other = todoPersistenceRequest($url);
    $otherToken = todoPersistenceToken($other);

    commonTestCheck(
        '別ユーザーには保存データを表示しない',
        !str_contains($other['body'], $data['title'])
    );

    $denied = todoPersistenceRequest(
        $url,
        $other['cookie'],
        [
            'csrf_token' => $otherToken,
            'action' => 'delete',
            'task_id' => $taskId
        ]
    );

    commonTestCheck(
        '別ユーザーによる削除を拒否',
        $denied['status'] === 404
    );

    commonTestCheck(
        '不正操作後もDBのタスクは変更されない',
        $pdo->query('SELECT * FROM tasks')->fetch() === $task
    );

    $deleted = todoPersistenceRequest(
        $url,
        $cookie,
        [
            'csrf_token' => $token,
            'action' => 'delete',
            'task_id' => $taskId
        ]
    );

    commonTestCheck(
        '再起動後も所有者による削除が可能',
        $deleted['status'] === 303
    );

    $after = $pdo->query('SELECT * FROM tasks')->fetch();

    commonTestCheck(
        'HTTP経由の削除も論理削除になる',
        $after !== false && is_int($after['deleted_at'])
    );

    $list = todoPersistenceRequest($url, $cookie);

    commonTestCheck(
        '論理削除済みタスクを画面から除外',
        $list['status'] === 200
        && !str_contains($list['body'], $data['title'])
    );

    commonTestCheck(
        'DBの整合性を維持',
        $pdo->query('PRAGMA integrity_check')->fetchColumn() === 'ok'
    );

} catch (Throwable $exception) {
    commonTestCheck('HTTP永続化テストの実行', false);
    fwrite(STDERR, "HTTP永続化テスト中にエラーが発生しました。\n");
} finally {
    todoPersistenceStopServer($process);
}

commonTestFinish();
