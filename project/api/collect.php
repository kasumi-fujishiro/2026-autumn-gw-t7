<?php
require_once __DIR__ . '/../lib/collector.php';

header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

// 1. POSTだけ受け付ける（URLを開くだけでは動かない）
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, ['ok' => false, 'error' => 'POSTで呼び出してください']);
}

$taskId = (int)($_POST['task_id'] ?? 0);
if ($taskId <= 0) {
    respond(400, ['ok' => false, 'error' => 'task_idが必要です']);
}

// 2. 同じタスクは一定時間に1回まで（初期値は600秒＝10分）
$envCooldown = getenv('COLLECT_COOLDOWN');
$cooldown = $envCooldown !== false ? (int)$envCooldown : 600;

try {
    $pdo = getPdo();
    $pdo->exec('CREATE TABLE IF NOT EXISTS collect_log (
        task_id INTEGER PRIMARY KEY,
        last_at INTEGER NOT NULL
    )');

    $stmt = $pdo->prepare('SELECT last_at FROM collect_log WHERE task_id = ?');
    $stmt->execute([$taskId]);
    $last = $stmt->fetchColumn();
    $now  = time();

    if ($last !== false && ($now - (int)$last) < $cooldown) {
        $wait = $cooldown - ($now - (int)$last);
        header('Retry-After: ' . $wait);
        respond(429, [
            'ok'    => false,
            'error' => '同じタスクは' . (int)ceil($cooldown / 60) . '分に1回までです。あと約'
                       . (int)ceil($wait / 60) . '分お待ちください',
        ]);
    }

    // 失敗した場合も「実行した」と記録する（失敗連打でAPIを叩かせない）
    $pdo->prepare('DELETE FROM collect_log WHERE task_id = ?')->execute([$taskId]);
    $pdo->prepare('INSERT INTO collect_log (task_id, last_at) VALUES (?, ?)')->execute([$taskId, $now]);

    $result = runCollect($pdo, $taskId);
} catch (Throwable $e) {
    error_log($e->getMessage());
    respond(500, ['ok' => false, 'error' => 'サーバーエラーが発生しました']);
}

respond(200, $result);