<?php
declare(strict_types=1);

require_once __DIR__ . '/test_helpers.php';

$directory = dbTestCreateDirectory();
$dbPath = $directory . '/app.sqlite';

$result = dbTestInitialize($dbPath);

dbTestCheck(
    'テスト用DBの初期化',
    $result['exit_code'] === 0
);

if ($result['exit_code'] !== 0) {
    dbTestFinish();
}

$pdo = new PDO('sqlite:' . $dbPath, null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$pdo->exec('PRAGMA foreign_keys = ON');

$pdo->exec("
    INSERT INTO users (id, created_at)
    VALUES (1, 1760000000), (2, 1760000000);

    INSERT INTO tasks (
        id, user_id, title, created_at, updated_at
    ) VALUES
        (1, 1, 'タスクA', 1760000000, 1760000000),
        (2, 2, 'タスクB', 1760000000, 1760000000),
        (3, 1, 'タスクC', 1760000000, 1760000000);

    INSERT INTO task_plans (
        id, task_id, direction, created_at
    ) VALUES
        (1, 1, '計画A', 1760000000),
        (2, 2, '計画B', 1760000000),
        (3, 3, '計画C', 1760000000);

    INSERT INTO task_steps (
        id, plan_id, title, step_order, minutes,
        type, created_at, updated_at
    ) VALUES
        (1, 1, 'ステップA', 1, 5, 'quiz', 1760000000, 1760000000),
        (2, 2, 'ステップB', 1, 5, 'quiz', 1760000000, 1760000000),
        (3, 3, 'ステップC', 1, 5, 'quiz', 1760000000, 1760000000);

    INSERT INTO notifications (
        id, user_id, task_id, title, summary, created_at
    ) VALUES
        ('notif-a', 1, 1, '通知A', '要約', 1760000000),
        ('notif-b', 2, NULL, '共通通知', '要約', 1760000000);

    INSERT INTO progress_history (
        id, task_id, step_id, title, status, recorded_at
    ) VALUES
        (1, 1, 1, '進捗A', 'completed', 1760000000),
        (2, 2, NULL, 'タスク進捗', 'pending', 1760000000);

    INSERT INTO learning_contents (
        id, step_id, title, content_type, content, created_at
    ) VALUES
        (1, 1, '個人教材A', 'quiz', '問題', 1760000000),
        (2, 2, '個人教材B', 'quiz', '問題', 1760000000),
        (3, NULL, '共通教材', 'quiz', '問題', 1760000000),
        (4, NULL, '未使用教材', 'quiz', '問題', 1760000000);

    INSERT INTO learning_history (
        id, user_id, content_id, started_at
    ) VALUES
        (1, 1, 1, 1760000000),
        (2, 2, 2, 1760000000),
        (3, 1, 3, 1760000000),
        (4, 2, 3, 1760000000);
");

dbTestCheck(
    'タスクに紐づかない通知の許容',
    $pdo->query(
        "SELECT COUNT(*) FROM notifications WHERE task_id IS NULL"
    )->fetchColumn() === 1
);

dbTestCheck(
    'タスク単位の進捗履歴の許容',
    $pdo->query(
        'SELECT COUNT(*) FROM progress_history WHERE step_id IS NULL'
    )->fetchColumn() === 1
);

dbTestCheck(
    '共通教材の複数ユーザー利用',
    $pdo->query(
        'SELECT COUNT(DISTINCT user_id)
         FROM learning_history WHERE content_id = 3'
    )->fetchColumn() === 2
);

function relationshipReject(
    PDO $pdo,
    string $sql,
    string $message
): bool {
    $pdo->exec('SAVEPOINT relationship_test');

    try {
        $pdo->exec($sql);
        return false;
    } catch (PDOException $exception) {
        return ($exception->errorInfo[0] ?? null) === '23000'
            && str_contains($exception->getMessage(), $message);
    } finally {
        $pdo->exec('ROLLBACK TO relationship_test');
        $pdo->exec('RELEASE relationship_test');
    }
}

$cases = [
    [
        '別ユーザーの通知登録',
        "INSERT INTO notifications
         (id, user_id, task_id, title, summary, created_at)
         VALUES ('invalid', 2, 1, '通知', '要約', 1760000000)",
        'Notification owner mismatch',
    ],
    [
        '通知所有者の不正更新',
        "UPDATE notifications SET user_id = 2 WHERE id = 'notif-a'",
        'Notification owner mismatch',
    ],
    [
        '通知タスクの不正更新',
        "UPDATE notifications SET task_id = 2 WHERE id = 'notif-a'",
        'Notification owner mismatch',
    ],
    [
        '別タスクのステップ登録',
        "INSERT INTO progress_history
         (task_id, step_id, title, status, recorded_at)
         VALUES (1, 2, '進捗', 'completed', 1760000000)",
        'Progress step mismatch',
    ],
    [
        '同一ユーザーの別タスクのステップ登録',
        "INSERT INTO progress_history
         (task_id, step_id, title, status, recorded_at)
         VALUES (1, 3, '進捗', 'completed', 1760000000)",
        'Progress step mismatch',
    ],
    [
        '進捗タスクの不正更新',
        'UPDATE progress_history SET task_id = 2 WHERE id = 1',
        'Progress step mismatch',
    ],
    [
        '進捗ステップの不正更新',
        'UPDATE progress_history SET step_id = 3 WHERE id = 1',
        'Progress step mismatch',
    ],
    [
        '別ユーザー専用教材の学習記録',
        'INSERT INTO learning_history
         (user_id, content_id, started_at)
         VALUES (2, 1, 1760000000)',
        'Learning content owner mismatch',
    ],
    [
        '学習者の不正更新',
        'UPDATE learning_history SET user_id = 2 WHERE id = 1',
        'Learning content owner mismatch',
    ],
    [
        '学習教材の不正更新',
        'UPDATE learning_history SET content_id = 2 WHERE id = 1',
        'Learning content owner mismatch',
    ],
    [
        'タスク所有者の変更',
        'UPDATE tasks SET user_id = 2 WHERE id = 1',
        'Task owner cannot be changed',
    ],
    [
        '計画の所属タスク変更',
        'UPDATE task_plans SET task_id = 2 WHERE id = 1',
        'Plan task cannot be changed',
    ],
    [
        'ステップの所属計画変更',
        'UPDATE task_steps SET plan_id = 2 WHERE id = 1',
        'Step plan cannot be changed',
    ],
    [
        '記録済み個人教材の所属変更',
        'UPDATE learning_contents SET step_id = 2 WHERE id = 1',
        'Recorded content step cannot be changed',
    ],
    [
        '記録済み共通教材の個人教材化',
        'UPDATE learning_contents SET step_id = 1 WHERE id = 3',
        'Recorded content step cannot be changed',
    ],
    [
        '記録済み個人教材の共通教材化',
        'UPDATE learning_contents SET step_id = NULL WHERE id = 1',
        'Recorded content step cannot be changed',
    ],
];

foreach ($cases as [$name, $sql, $message]) {
    dbTestCheck(
        $name . 'の拒否',
        relationshipReject($pdo, $sql, $message)
    );
}

// 所属を変更しない通常の更新は許容する。
$pdo->exec("
    UPDATE tasks
    SET title = '編集後', user_id = 1, status = 'completed'
    WHERE id = 1;

    UPDATE task_plans
    SET direction = '更新後の計画', task_id = 1
    WHERE id = 1;

    UPDATE task_steps
    SET status = 'completed', remaining_minutes = 0, plan_id = 1
    WHERE id = 1;

    UPDATE learning_contents
    SET step_id = 1
    WHERE id = 4;

    UPDATE learning_contents
    SET title = '教材名更新', step_id = 1
    WHERE id = 1;
");

dbTestCheck(
    '通常のタスク編集',
    $pdo->query(
        'SELECT title FROM tasks WHERE id = 1'
    )->fetchColumn() === '編集後'
);

dbTestCheck(
    '通常の計画更新',
    $pdo->query(
        'SELECT direction FROM task_plans WHERE id = 1'
    )->fetchColumn() === '更新後の計画'
);

dbTestCheck(
    '通常のステップ完了',
    $pdo->query(
        'SELECT status FROM task_steps WHERE id = 1'
    )->fetchColumn() === 'completed'
);

dbTestCheck(
    '未使用教材の所属設定',
    $pdo->query(
        'SELECT step_id FROM learning_contents WHERE id = 4'
    )->fetchColumn() === 1
);

dbTestCheck(
    '記録済み教材の通常編集',
    $pdo->query(
        'SELECT title FROM learning_contents WHERE id = 1'
    )->fetchColumn() === '教材名更新'
);

$pdo->exec(
    'UPDATE tasks SET deleted_at = 1760000200 WHERE id = 1'
);

dbTestCheck(
    '論理削除後も関連履歴を保持',
    $pdo->query(
        'SELECT COUNT(*) FROM progress_history WHERE task_id = 1'
    )->fetchColumn() === 1
    && $pdo->query(
        'SELECT COUNT(*) FROM learning_history WHERE content_id = 1'
    )->fetchColumn() === 1
);

dbTestCheck(
    '外部キー整合性',
    $pdo->query('PRAGMA foreign_key_check')->fetchAll() === []
);

dbTestCheck(
    'DB整合性',
    $pdo->query('PRAGMA integrity_check')->fetchColumn() === 'ok'
);

$pdo = null;

dbTestFinish();
