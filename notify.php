<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Tokyo');

const STORE_FILE = __DIR__ . '/notify_store.json';
const DEFAULT_MINUTES = 10;
const MIN_NOTIFY_MINUTES = 5;
const MAX_SUMMARY_LENGTH = 120;

/**
 * JSONレスポンスとHTTPステータスコードを返却し、以降の処理が走らないよう即座に終了する。
 */
function sendJson(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

/**
 * POST等のリクエストボディからJSONを取得・検証する（不正な形式は400エラーで弾く）。
 */
function getJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        sendJson(['error' => 'Invalid JSON'], 400);
    }
    return $data;
}

/**
 * 保存済みデータをJSONファイルから読み込む。初回起動時のみ動作確認用の初期データを生成する。
 */
function loadStore(): array
{
    if (!file_exists(STORE_FILE)) {
        $initial = [
            'notifications' => [
                [
                    'id' => 'notif-001',
                    'title' => 'AI調査結果がまとまりました',
                    'summary' => '「PHP 設計パターン」の記事3件を要約しました（5分で読めます）。',
                    'is_read' => false,
                    'created_at' => date(DateTimeInterface::ATOM),
                ],
            ],
            'tasks' => [
                ['id' => 101, 'title' => '要件定義の整理', 'status' => 'completed', 'minutes' => 15],
                ['id' => 102, 'title' => '通知APIの仕様確認', 'status' => 'in_progress', 'minutes' => 10],
                ['id' => 103, 'title' => '進捗履歴の表示テスト', 'status' => 'pending', 'minutes' => 5],
            ],
            'history' => [
                [
                    'task_id' => 101,
                    'title' => '要件定義の整理',
                    'status' => 'completed',
                    'recorded_at' => date(DateTimeInterface::ATOM),
                ],
            ],
        ];
        saveStore($initial);
        return $initial;
    }

    $decoded = json_decode((string) file_get_contents(STORE_FILE), true);
    return is_array($decoded) ? $decoded : ['notifications' => [], 'tasks' => [], 'history' => []];
}

/**
 * 変更後のデータをJSONファイルへ保存する（同時アクセスによるデータ破損を防ぐため排他ロックを使用）。
 */
function saveStore(array $store): void
{
    file_put_contents(
        STORE_FILE,
        json_encode($store, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        LOCK_EX
    );
}

/**
 * タスク全体の件数と完了数から、ホーム画面や進捗表示用の達成率（%）を算出する。
 */
function calculateProgress(array $tasks): array
{
    $total = count($tasks);
    if ($total === 0) {
        return ['total' => 0, 'completed' => 0, 'rate' => 0];
    }
    $completed = count(array_filter($tasks, fn($t) => ($t['status'] ?? '') === 'completed'));
    return [
        'total' => $total,
        'completed' => $completed,
        'rate' => (int) round(($completed / $total) * 100),
    ];
}

/**
 * 空き時間に応じて「未読通知の確認 → 時間内に終わる未完了タスク → 休憩」の優先順位で次の行動を提案する。
 */
function suggestNextAction(array $store, int $minutes): array
{
    foreach ($store['notifications'] as $notification) {
        if (empty($notification['is_read']) && $minutes >= MIN_NOTIFY_MINUTES) {
            return [
                'type' => 'notification',
                'message' => '未読のAI調査結果があります。まずは要約を確認しましょう。',
                'item' => $notification,
            ];
        }
    }

    foreach ($store['tasks'] as $task) {
        if (($task['status'] ?? '') !== 'completed' && ($task['minutes'] ?? PHP_INT_MAX) <= $minutes) {
            return [
                'type' => 'task',
                'message' => "空き時間{$minutes}分で進められるタスクがあります。",
                'item' => $task,
            ];
        }
    }

    return [
        'type' => 'rest',
        'message' => '短い時間でできるタスクはありません。休憩しましょう。',
        'item' => null,
    ];
}

// --- ルーティング ---
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$scriptName = $_SERVER['SCRIPT_NAME'] ?? '';

// サブフォルダや /notify.php 経由のアクセスでも後ろのパスを取り出せるようにする
if ($scriptName !== '' && str_starts_with($uriPath, $scriptName)) {
    $path = substr($uriPath, strlen($scriptName)) ?: '/';
} else {
    $path = $uriPath;
}

$store = loadStore();

// notify.php を直接開いたときに動作確認用のデータを返す
if ($method === 'GET' && $path === '/') {
    sendJson([
        'status' => 'running',
        'progress' => calculateProgress($store['tasks']),
        'next_action' => suggestNextAction($store, DEFAULT_MINUTES),
    ]);
}

// 運用監視用のヘルスチェック（AGENTS.md 9章）
if ($method === 'GET' && $path === '/health') {
    sendJson(['status' => 'ok']);
}

// 通知一覧の取得
if ($method === 'GET' && $path === '/api/notifications') {
    $unreadCount = count(array_filter($store['notifications'], fn($n) => empty($n['is_read'])));
    sendJson(['unread_count' => $unreadCount, 'notifications' => $store['notifications']]);
}

// 通知の追加（③ AI情報収集からの連携用）
if ($method === 'POST' && $path === '/api/notifications') {
    $body = getJsonBody();
    $title = trim((string) ($body['title'] ?? ''));
    $summary = trim((string) ($body['summary'] ?? ''));

    if ($title === '' || $summary === '') {
        sendJson(['error' => 'title and summary are required'], 400);
    }

    $notification = [
        'id' => 'notif-' . bin2hex(random_bytes(4)),
        'title' => $title,
        'summary' => mb_strimwidth($summary, 0, MAX_SUMMARY_LENGTH, '...'),
        'is_read' => false,
        'created_at' => date(DateTimeInterface::ATOM),
    ];
    array_unshift($store['notifications'], $notification);
    saveStore($store);
    sendJson(['notification' => $notification], 201);
}

// 通知の既読化
if ($method === 'PATCH' && preg_match('#^/api/notifications/([^/]+)/read$#', $path, $m)) {
    foreach ($store['notifications'] as &$notification) {
        if ($notification['id'] === $m[1]) {
            $notification['is_read'] = true;
            saveStore($store);
            sendJson(['notification' => $notification]);
        }
    }
    sendJson(['error' => 'Notification not found'], 404);
}

// 進捗率・履歴の取得
if ($method === 'GET' && $path === '/api/progress') {
    sendJson([
        'progress' => calculateProgress($store['tasks']),
        'history' => $store['history'],
    ]);
}

// 進捗履歴の記録（② ToDo・⑤ 学習からの連携用）
if ($method === 'POST' && $path === '/api/progress/history') {
    $body = getJsonBody();
    $taskId = filter_var($body['task_id'] ?? null, FILTER_VALIDATE_INT);
    $title = trim((string) ($body['title'] ?? ''));
    $status = (string) ($body['status'] ?? 'completed');

    if ($taskId === false || $title === '' || !in_array($status, ['pending', 'in_progress', 'completed'], true)) {
        sendJson(['error' => 'Invalid payload'], 400);
    }

    $entry = [
        'task_id' => (int) $taskId,
        'title' => $title,
        'status' => $status,
        'recorded_at' => date(DateTimeInterface::ATOM),
    ];
    array_unshift($store['history'], $entry);

    foreach ($store['tasks'] as &$task) {
        if ($task['id'] === (int) $taskId) {
            $task['status'] = $status;
        }
    }

    saveStore($store);
    sendJson(['entry' => $entry, 'progress' => calculateProgress($store['tasks'])], 201);
}

// 空き時間に応じた次の行動提案（① ホーム画面用）
if ($method === 'GET' && $path === '/api/next-action') {
    $minutes = filter_var(
        $_GET['available_minutes'] ?? (string) DEFAULT_MINUTES,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    if ($minutes === false) {
        sendJson(['error' => 'available_minutes must be a positive integer'], 400);
    }
    sendJson(['available_minutes' => $minutes, 'next_action' => suggestNextAction($store, (int) $minutes)]);
}

sendJson(['error' => 'Not Found'], 404);