<?php

require_once __DIR__ . '/../../common/tests/test_helpers.php';
require_once __DIR__ . '/../repository.php';

$environment = commonTestCreateEnvironment();
$pdo = getCommonPdo();

$stmt = $pdo->prepare(
    'INSERT INTO users (created_at) VALUES (:created_at)'
);

$stmt->execute([':created_at' => time()]);
$userA = (int) $pdo->lastInsertId();

$stmt->execute([':created_at' => time()]);
$userB = (int) $pdo->lastInsertId();

$passed = 0;
$failed = 0;

function previewCheck(string $name, bool $result): void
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

previewCheck(
    'タスク未登録時は空配列',
    todoGetPreviewTasks($userA) === []
);

$early = 1797711600;
$late = $early + 86400;

$low = todoCreateTask(
    $userA, '優先度低', '', $early, 'low'
);

$medium = todoCreateTask(
    $userA, '優先度中', '', $early, 'medium'
);

$highNull = todoCreateTask(
    $userA, '締切なし', '', null, 'high'
);

$highLate = todoCreateTask(
    $userA, '締切が遅い', '', $late, 'high'
);

$highEarly = todoCreateTask(
    $userA, '締切が早い', '詳細メモ', $early, 'high'
);

$highSame = todoCreateTask(
    $userA, '同じ締切', '', $early, 'high'
);

$other = todoCreateTask(
    $userB, '別ユーザー', '', $early, 'high'
);

$completed = todoCreateTask(
    $userA, '完了済み', '', $early - 86400, 'high'
);

$deleted = todoCreateTask(
    $userA, '削除済み', '', $early - 86400, 'high'
);

$stmt = $pdo->prepare(
    'UPDATE tasks SET status = :status WHERE id = :id'
);

$stmt->execute([
    ':status' => 'completed',
    ':id' => $completed
]);

$stmt->execute([
    ':status' => 'in_progress',
    ':id' => $highEarly
]);

todoDeleteTask($userA, $deleted);

$before = $pdo->query(
    'SELECT * FROM tasks ORDER BY id'
)->fetchAll();

$preview = todoGetPreviewTasks($userA);
$ids = array_column($preview, 'id');

previewCheck('最大3件を取得', count($preview) === 3);

previewCheck(
    '優先度の高いタスクを優先',
    array_column($preview, 'priority') === [
        'high', 'high', 'high'
    ]
);

previewCheck(
    '締切の早い順・同じ締切は登録順',
    $ids === [$highEarly, $highSame, $highLate]
);

previewCheck(
    '進行中のタスクも取得',
    ($preview[0]['status'] ?? null) === 'in_progress'
);

previewCheck(
    '完了済みタスクを除外',
    !in_array($completed, $ids, true)
);

previewCheck(
    '論理削除済みタスクを除外',
    !in_array($deleted, $ids, true)
);

previewCheck(
    '別ユーザーのタスクを除外',
    !in_array($other, $ids, true)
);

previewCheck(
    '別ユーザーの一覧を独立して取得',
    array_column(todoGetPreviewTasks($userB), 'id')
        === [$other]
);

previewCheck(
    'ホーム表示に必要な項目だけを取得',
    array_keys($preview[0] ?? []) === [
        'id', 'title', 'deadline', 'priority', 'status'
    ]
);

previewCheck(
    '取得処理でDBの内容を変更しない',
    $before === $pdo->query(
        'SELECT * FROM tasks ORDER BY id'
    )->fetchAll()
);

previewCheck(
    '既存の一覧取得順を維持',
    array_column(todoGetTasks($userA), 'id') === [
        $low, $medium, $highNull, $highLate,
        $highEarly, $highSame, $completed
    ]
);

todoDeleteTask($userA, $highEarly);
todoDeleteTask($userA, $highSame);

previewCheck(
    '締切なしは同じ優先度の最後',
    array_column(todoGetPreviewTasks($userA), 'id')
        === [$highLate, $highNull, $medium]
);

todoDeleteTask($userA, $highLate);
todoDeleteTask($userA, $highNull);

previewCheck(
    '優先度中を優先度低より先に取得',
    array_column(todoGetPreviewTasks($userA), 'id')
        === [$medium, $low]
);

todoDeleteTask($userA, $medium);
todoDeleteTask($userA, $low);

previewCheck(
    '完了済み・削除済みだけの場合は空配列',
    todoGetPreviewTasks($userA) === []
);

previewCheck(
    'DBの整合性を維持',
    $pdo->query('PRAGMA integrity_check')->fetchColumn()
        === 'ok'
);

echo "\n成功: {$passed} 件\n";
echo "失敗: {$failed} 件\n";

exit($failed === 0 ? 0 : 1);
