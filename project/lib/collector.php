<?php
require_once __DIR__ . '/gemini.php';
require_once __DIR__ . '/../db.php';

function runCollect(PDO $pdo, int $taskId): array
{
    $stmt = $pdo->prepare('SELECT id, title, memo FROM tasks WHERE id = ?');
    $stmt->execute([$taskId]);
    $task = $stmt->fetch();
    if (!$task) {
        return ['ok' => false, 'error' => 'ToDoが見つかりません'];
    }

    $result = collectInfo($task['title'], $task['memo'] ?? '');
    if (!$result['ok']) {
        return $result;
    }

    $ins = $pdo->prepare(
        'INSERT INTO task_info (task_id, summary, key_points, first_step, sources, collected_at)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $ins->execute([
        $taskId,
        $result['summary'],
        json_encode($result['key_points'], JSON_UNESCAPED_UNICODE),
        $result['first_step'],
        json_encode($result['sources'], JSON_UNESCAPED_UNICODE),
        date('Y-m-d H:i:s'),
    ]);

    return ['ok' => true];
}