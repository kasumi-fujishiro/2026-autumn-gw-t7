<?php
declare(strict_types=1);

require_once __DIR__ . '/common/user.php';
require_once __DIR__ . '/database/repositories/notification.php';
require_once __DIR__ . '/database/repositories/progress.php';
require_once __DIR__ . '/ai-suggest/lib/recommended_steps.php';

date_default_timezone_set('Asia/Tokyo');

const DEFAULT_MINUTES = 10;
const MIN_NOTIFY_MINUTES = 5;
const MAX_AVAILABLE_MINUTES = 120;
const MAX_SUMMARY_LENGTH = 120;

function sendJson(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
        | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

function getJsonBody(): array
{
    $raw = file_get_contents('php://input', false, null, 0, 65537);

    if ($raw === false || strlen($raw) > 65536) {
        sendJson(['error' => 'Invalid request body'], 400);
    }

    $data = json_decode($raw, true);

    if (!is_array($data) || array_is_list($data)) {
        sendJson(['error' => 'Invalid JSON'], 400);
    }

    return $data;
}

function getNotifyCsrfToken(): string
{
    if (!is_string($_SESSION['notify_csrf_token'] ?? null)) {
        $_SESSION['notify_csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['notify_csrf_token'];
}

function requireNotifyCsrf(): void
{
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;

    if (
        !is_string($token)
        || !hash_equals(getNotifyCsrfToken(), $token)
    ) {
        sendJson(['error' => 'Invalid CSRF token'], 403);
    }
}

function positiveId(mixed $value): int
{
    $id = filter_var(
        $value,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($id === false || is_bool($value)) {
        sendJson(['error' => 'Invalid ID'], 400);
    }

    return $id;
}

function optionalId(mixed $value): ?int
{
    return $value === null ? null : positiveId($value);
}

function formatNotifyDate(int $timestamp): string
{
    return date(DateTimeInterface::ATOM, $timestamp);
}

function formatNotification(array $notification): array
{
    unset($notification['user_id']);

    $notification['created_at'] = formatNotifyDate(
        (int)$notification['created_at']
    );

    return $notification;
}

function formatProgressEntry(array $entry): array
{
    $entry['recorded_at'] = formatNotifyDate(
        (int)$entry['recorded_at']
    );

    return $entry;
}

function calculateProgress(PDO $pdo, int $userId): array
{
    $summary = progressGetSummary($pdo, $userId);

    return [
        'total' => $summary['total'],
        'completed' => $summary['completed'],
        'rate' => $summary['completion_rate'],
    ];
}

function suggestNextAction(
    PDO $pdo,
    int $userId,
    int $minutes
): array {
    if ($minutes >= MIN_NOTIFY_MINUTES) {
        $unread = notifyGetNotifications(
            $pdo, $userId, true, 1
        );

        if ($unread !== []) {
            return [
                'type' => 'notification',
                'message' => '未読の通知があります。まずは内容を確認しましょう。',
                'item' => formatNotification($unread[0]),
            ];
        }
    }

    $steps = find_recommended_steps(
        $userId,
        $minutes,
        'all'
    );

    if ($steps !== []) {
        $step = $steps[0];

        return [
            'type' => 'task',
            'message' => "空き時間{$minutes}分で進められる行動があります。",
            'item' => [
                'id' => $step['task_id'],
                'title' => $step['step_title'],
                'status' => $step['status'],
                'minutes' => $step['minutes'],
                'step_id' => $step['step_id'],
                'task_title' => $step['task_title'],
            ],
        ];
    }

    return [
        'type' => 'rest',
        'message' => '短い時間でできるタスクはありません。休憩しましょう。',
        'item' => null,
    ];
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uriPath = parse_url(
    $_SERVER['REQUEST_URI'] ?? '/',
    PHP_URL_PATH
) ?: '/';

$scriptName = $_SERVER['SCRIPT_NAME'] ?? '';

$path = $scriptName !== ''
    && str_starts_with($uriPath, $scriptName)
    ? (substr($uriPath, strlen($scriptName)) ?: '/')
    : $uriPath;

try {
    if ($method === 'GET' && $path === '/health') {
        getCommonPdo();
        sendJson(['status' => 'ok']);
    }

    $userId = getCurrentUserId();
    $pdo = getCommonPdo();

    if ($method === 'GET' && $path === '/api/csrf') {
        sendJson(['csrf_token' => getNotifyCsrfToken()]);
    }

    if ($method === 'GET' && $path === '/') {
        sendJson([
            'status' => 'running',
            'progress' => calculateProgress($pdo, $userId),
            'next_action' => suggestNextAction(
                $pdo, $userId, DEFAULT_MINUTES
            ),
        ]);
    }

    if ($method === 'GET' && $path === '/api/notifications') {
        sendJson([
            'unread_count' => notifyGetUnreadCount($pdo, $userId),
            'notifications' => array_map(
                'formatNotification',
                notifyGetNotifications($pdo, $userId)
            ),
        ]);
    }

    if ($method === 'POST' && $path === '/api/notifications') {
        requireNotifyCsrf();
        $body = getJsonBody();

        $title = $body['title'] ?? null;
        $summary = $body['summary'] ?? null;

        if (
            !is_string($title)
            || !is_string($summary)
            || !notifyValidateText($title, NOTIFY_MAX_TITLE_LENGTH)
            || !notifyValidateText($summary, NOTIFY_MAX_SUMMARY_LENGTH)
        ) {
            sendJson(['error' => 'Invalid payload'], 400);
        }

        $taskId = optionalId($body['task_id'] ?? null);
        $summary = mb_strimwidth(
            trim($summary), 0, MAX_SUMMARY_LENGTH, '...', 'UTF-8'
        );
        $now = time();

        // 遷移先は外部入力ではなくサーバー側で決定する。
        $targetUrl = $taskId === null
            ? null
            : '/project/pages/info.php?task_id=' . $taskId;

        $id = notifyCreate(
            $pdo,
            $userId,
            $taskId,
            $title,
            $summary,
            'collector',
            $targetUrl,
            $now
        );

        if ($id === null) {
            sendJson(['error' => 'Task not found'], 404);
        }

        sendJson([
            'notification' => [
                'id' => $id,
                'task_id' => $taskId,
                'title' => trim($title),
                'summary' => $summary,
                'source_type' => 'collector',
                'target_url' => $targetUrl,
                'is_read' => false,
                'created_at' => formatNotifyDate($now),
            ],
        ], 201);
    }

    if (
        $method === 'PATCH'
        && preg_match(
            '#^/api/notifications/(notif-[a-f0-9]{32})/read$#',
            $path,
            $matches
        )
    ) {
        requireNotifyCsrf();

        if (!notifyMarkRead($pdo, $userId, $matches[1])) {
            sendJson(['error' => 'Notification not found'], 404);
        }

        $stmt = $pdo->prepare(
            'SELECT * FROM notifications
             WHERE id = :id AND user_id = :user_id'
        );

        $stmt->execute([
            ':id' => $matches[1],
            ':user_id' => $userId,
        ]);

        $notification = $stmt->fetch();

        if ($notification === false) {
            sendJson(['error' => 'Notification not found'], 404);
        }

        $notification['is_read'] = true;

        sendJson([
            'notification' => formatNotification($notification),
        ]);
    }

    if ($method === 'GET' && $path === '/api/progress') {
        sendJson([
            'progress' => calculateProgress($pdo, $userId),
            'history' => array_map(
                'formatProgressEntry',
                progressGetHistory($pdo, $userId)
            ),
        ]);
    }

    if ($method === 'POST' && $path === '/api/progress/history') {
        requireNotifyCsrf();
        $body = getJsonBody();

        $taskId = positiveId($body['task_id'] ?? null);
        $stepId = optionalId($body['step_id'] ?? null);
        $title = $body['title'] ?? null;
        $status = $body['status'] ?? 'completed';

        if (
            !is_string($title)
            || !progressValidateText($title, PROGRESS_MAX_TITLE_LENGTH)
            || !is_string($status)
            || !in_array($status, PROGRESS_STATUSES, true)
        ) {
            sendJson(['error' => 'Invalid payload'], 400);
        }

        $now = time();

        // 履歴の登録とタスクの状態変更は分離する。
        $id = progressRecord(
            $pdo,
            $userId,
            $taskId,
            $stepId,
            $title,
            $status,
            null,
            null,
            $now
        );

        if ($id === null) {
            sendJson(['error' => 'Task or step not found'], 404);
        }

        sendJson([
            'entry' => [
                'id' => $id,
                'task_id' => $taskId,
                'step_id' => $stepId,
                'title' => trim($title),
                'status' => $status,
                'recorded_at' => formatNotifyDate($now),
            ],
            'progress' => calculateProgress($pdo, $userId),
        ], 201);
    }

    if ($method === 'GET' && $path === '/api/next-action') {
        $minutes = filter_var(
            $_GET['available_minutes'] ?? DEFAULT_MINUTES,
            FILTER_VALIDATE_INT,
            ['options' => [
                'min_range' => 1,
                'max_range' => MAX_AVAILABLE_MINUTES,
            ]]
        );

        if ($minutes === false) {
            sendJson(['error' => 'Invalid available_minutes'], 400);
        }

        sendJson([
            'available_minutes' => $minutes,
            'next_action' => suggestNextAction(
                $pdo, $userId, $minutes
            ),
        ]);
    }

    sendJson(['error' => 'Not Found'], 404);

} catch (InvalidArgumentException $exception) {
    sendJson(['error' => 'Invalid payload'], 400);
} catch (Throwable $exception) {
    error_log('Notification API failed.');
    sendJson(['error' => 'Internal Server Error'], 500);
}
