<?php
declare(strict_types=1);

require_once __DIR__ . '/test_helpers.php';

function commonTestWebRequest(
    string $url,
    string $cookie = ''
): array {
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'header' => $cookie === ''
                ? ''
                : 'Cookie: ' . $cookie . "\r\n",
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 5
        ]
    ]);

    $body = file_get_contents($url, false, $context);
    $headers = $http_response_header ?? [];

    $cookies = [];

    foreach ($headers as $header) {
        if (
            stripos(
                $header,
                'Set-Cookie: FIRSTSTEPSESSION='
            ) === 0
        ) {
            $cookies[] = substr($header, 12);
        }
    }

    return [
        'status' => $headers[0] ?? '',
        'body' => $body,
        'json' => json_decode((string) $body, true),
        'cookies' => $cookies
    ];
}

function commonTestCookieValue(array $response): string
{
    return explode(
        ';',
        $response['cookies'][0] ?? ''
    )[0];
}

function commonTestCookieAttributes(
    array $response,
    bool $secure = false
): bool {
    if (count($response['cookies']) !== 1) {
        return false;
    }

    $cookie = $response['cookies'][0];

    return str_contains($cookie, 'Max-Age=2592000')
        && stripos($cookie, '; path=/') !== false
        && stripos($cookie, '; HttpOnly') !== false
        && stripos($cookie, '; SameSite=Lax') !== false
        && stripos($cookie, '; domain=') === false
        && (
            (stripos($cookie, '; secure') !== false)
            === $secure
        );
}

$directory = commonTestCreateEnvironment();
$webRoot = $directory . '/public';

$process = null;
$portSocket = null;

try {
    mkdir($webRoot, 0700);

    $userFile = var_export(
        COMMON_TEST_ROOT . '/common/user.php',
        true
    );

    $probeCode = '<?php' . "\n"
        . 'require_once ' . $userFile . ';' . "\n"
        . <<<'CODE'
$mode = $_GET['mode'] ?? '';

if ($mode === 'inside') {
    putenv('SESSION_SAVE_PATH=' . __DIR__);

    try {
        getCommonSessionSavePath();
        echo 'ALLOWED';
    } catch (RuntimeException $exception) {
        http_response_code(403);
        echo 'REJECTED';
    }

    exit;
}

if ($mode === 'https') {
    // TLS通信ではなくHTTPSサーバー変数の模擬検証。
    $_SERVER['HTTPS'] = 'on';
}

$userId = getCurrentUserId();

$result = [
    'user_id' => $userId,
    'created_at' => $_SESSION['created_at'],
    'last_activity_at' => $_SESSION['last_activity_at'],
    'users_count' => (int) getCommonPdo()->query(
        'SELECT COUNT(*) FROM users'
    )->fetchColumn()
];

$result['session_saved'] = session_write_close();

header('Content-Type: application/json');
echo json_encode($result);
CODE;

    if (
        file_put_contents(
            $webRoot . '/index.php',
            $probeCode
        ) === false
    ) {
        throw new RuntimeException(
            '検証ページを作成できません。'
        );
    }

    // 固定ポートを避けて空きポートを取得する。
    $portSocket = stream_socket_server(
        'tcp://127.0.0.1:0'
    );

    if ($portSocket === false) {
        throw new RuntimeException(
            '空きポートを取得できません。'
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
            'アドレスを取得できません。'
        );
    }

    $process = proc_open(
        [
            PHP_BINARY,
            '-d', 'error_reporting=E_ALL',
            '-d', 'display_errors=1',
            '-d', 'session.auto_start=0',
            '-S', $address,
            '-t', $webRoot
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
        throw new RuntimeException(
            '検証サーバーを起動できません。'
        );
    }

    fclose($pipes[0]);

    $ready = false;

    for ($attempt = 0; $attempt < 30; $attempt++) {
        if (!proc_get_status($process)['running']) {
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

    commonTestCheck('検証サーバーの起動', $ready);

    if (!$ready) {
        throw new RuntimeException(
            '検証サーバーに接続できません。'
        );
    }

    $url = 'http://' . $address . '/index.php';

    $a = commonTestWebRequest($url);
    $cookieA = commonTestCookieValue($a);

    commonTestCheck(
        '初回HTTPアクセス',
        str_contains($a['status'], ' 200 ')
        && ($a['json']['user_id'] ?? 0) > 0
        && ($a['json']['session_saved'] ?? false) === true
    );

    commonTestCheck(
        '初回Cookie発行数が1件',
        count($a['cookies']) === 1
    );

    commonTestCheck(
        '初回Cookie属性',
        commonTestCookieAttributes($a)
    );

    sleep(1);

    $again = commonTestWebRequest($url, $cookieA);

    commonTestCheck(
        '再アクセス時のユーザーID維持',
        isset($a['json']['user_id'])
        && $a['json']['user_id']
            === ($again['json']['user_id'] ?? null)
    );

    commonTestCheck(
        '再アクセス時のCookie維持',
        $cookieA !== ''
        && commonTestCookieValue($again) === $cookieA
    );

    commonTestCheck(
        '再アクセス時のCookie属性',
        commonTestCookieAttributes($again)
    );

    commonTestCheck(
        '最終利用日時の更新',
        ($again['json']['last_activity_at'] ?? 0)
            > ($a['json']['last_activity_at'] ?? 0)
    );

    commonTestCheck(
        '再アクセス時のCookie有効期限更新',
        count($a['cookies']) === 1
        && count($again['cookies']) === 1
        && preg_match(
            '/expires=([^;]+)/i',
            $a['cookies'][0],
            $before
        ) === 1
        && preg_match(
            '/expires=([^;]+)/i',
            $again['cookies'][0],
            $after
        ) === 1
        && strtotime($after[1]) > strtotime($before[1])
    );

    $b = commonTestWebRequest($url);
    $cookieB = commonTestCookieValue($b);

    commonTestCheck(
        '異なる利用者のユーザーID分離',
        isset($a['json']['user_id'], $b['json']['user_id'])
        && $a['json']['user_id'] !== $b['json']['user_id']
    );

    commonTestCheck(
        '異なる利用者のCookie分離',
        $cookieA !== ''
        && $cookieB !== ''
        && $cookieA !== $cookieB
    );

    $aAgain = commonTestWebRequest($url, $cookieA);
    $bAgain = commonTestWebRequest($url, $cookieB);

    commonTestCheck(
        '複数利用者の継続利用',
        isset($a['json']['user_id'], $b['json']['user_id'])
        && $a['json']['user_id']
            === ($aAgain['json']['user_id'] ?? null)
        && $b['json']['user_id']
            === ($bAgain['json']['user_id'] ?? null)
        && ($bAgain['json']['users_count'] ?? 0) === 2
    );

    $inside = commonTestWebRequest(
        $url . '?mode=inside'
    );

    commonTestCheck(
        'Web公開範囲内の保存先拒否',
        str_contains($inside['status'], ' 403 ')
        && $inside['body'] === 'REJECTED'
    );

    $https = commonTestWebRequest(
        $url . '?mode=https'
    );

    commonTestCheck(
        'HTTPS想定時のSecure属性',
        commonTestCookieAttributes($https, true)
    );

    require_once COMMON_TEST_ROOT
        . '/database/connection.php';

    $pdo = getCommonPdo();

    commonTestCheck(
        'DBユーザー数が3件',
        commonTestUserCount($pdo) === 3
    );

    commonTestCheck(
        'タスクへの影響なし',
        (int) $pdo->query(
            'SELECT COUNT(*) FROM tasks'
        )->fetchColumn() === 0
    );

    commonTestCheck(
        'DBの整合性',
        $pdo->query('PRAGMA integrity_check')
            ->fetchColumn() === 'ok'
    );

} catch (Throwable $exception) {
    commonTestCheck('HTTP検証の実行', false);

    fwrite(
        STDERR,
        'HTTP検証中にエラーが発生しました。' . PHP_EOL
    );
} finally {
    if (is_resource($process)) {
        proc_terminate($process);
        proc_close($process);
    }

    if (is_resource($portSocket)) {
        fclose($portSocket);
    }
}

commonTestFinish();
