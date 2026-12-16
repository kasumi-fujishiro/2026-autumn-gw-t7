
<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

const TODO_TEST_URL = 'http://localhost:8000/todo/';
const TODO_TEST_TIMEOUT = 5;

$sessionCookie = '';
$passed = 0;
$failed = 0;

// 通常のブラウザとは別のセッションで検証する
function todoTestRequest(
    string $method = 'GET',
    array $data = [],
    string $query = ''
): array {
    global $sessionCookie;

    $headers = [
        'Content-Type: application/x-www-form-urlencoded'
    ];

    if ($sessionCookie !== '') {
        $headers[] = 'Cookie: ' . $sessionCookie;
    }

    $options = [
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'content' => http_build_query($data),
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => TODO_TEST_TIMEOUT
        ]
    ];

    $context = stream_context_create($options);

    $body = file_get_contents(
        TODO_TEST_URL . $query,
        false,
        $context
    );

    if ($body === false) {
        throw new RuntimeException(
            'PHPサーバーに接続できません。'
        );
    }

    $responseHeaders = $http_response_header ?? [];
    $status = 0;

    foreach ($responseHeaders as $header) {
        if (preg_match('/^HTTP\/\S+ (\d+)/', $header, $matches)) {
            $status = (int) $matches[1];
        }

        if (preg_match(
            '/^Set-Cookie:\s*(FIRSTSTEPSESSION=[^;]+)/i',
            $header,
            $matches
        )) {
            $sessionCookie = $matches[1];
        }
    }

    return [
        'status' => $status,
        'body' => $body
    ];
}

function todoTestCheck(string $name, bool $result): void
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

function todoTestGetCsrfToken(array $response): string
{
    global $sessionCookie;

    preg_match(
        '/name="csrf_token"\s+value="([^"]+)"/',
        $response['body'],
        $matches
    );

    $token = $matches[1] ?? '';

    if ($token === '' || $sessionCookie === '') {
        throw new RuntimeException(
            'テスト用セッションの取得に失敗しました。'
        );
    }

    return $token;
}

function todoTestGetTaskId(array $response): string
{
    preg_match(
        '/\?edit=([1-9][0-9]*)/',
        $response['body'],
        $matches
    );

    $taskId = $matches[1] ?? '';

    if ($taskId === '') {
        throw new RuntimeException(
            'タスクIDの取得に失敗しました。'
        );
    }

    return $taskId;
}

// セッション間のデータ分離を検証するために使用する
function todoTestNewSession(): string
{
    global $sessionCookie;

    $sessionCookie = '';

    return todoTestGetCsrfToken(todoTestRequest());
}

// 実行日に依存せず未来の締切を生成する。
function todoTestFutureDate(int $days = 3): string
{
    return (new DateTimeImmutable(
        'today',
        new DateTimeZone('Asia/Tokyo')
    ))->modify('+' . $days . ' days')->format('Y-m-d');
}

function todoTestTask(string $csrfToken): array
{
    return [
        'csrf_token' => $csrfToken,
        'title' => 'テスト用タスク',
        'description' => '自動テスト',
        'deadline' => todoTestFutureDate(),
        'priority' => 'high'
    ];
}

function todoTestFinish(): void
{
    global $passed, $failed;

    echo "\n";
    echo "成功: {$passed} 件\n";
    echo "失敗: {$failed} 件\n";

    exit($failed === 0 ? 0 : 1);
}
