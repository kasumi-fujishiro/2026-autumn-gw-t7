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
    VALUES (1, 1760000000);

    INSERT INTO tasks (
        id, user_id, title, created_at, updated_at
    ) VALUES (1, 1, '学習タスク', 1760000000, 1760000000);

    INSERT INTO task_plans (
        id, task_id, direction, created_at
    ) VALUES (1, 1, '学習計画', 1760000000);

    INSERT INTO task_steps (
        id, plan_id, title, step_order, minutes,
        type, created_at, updated_at
    ) VALUES (
        1, 1, 'クイズ', 1, 10,
        'quiz', 1760000000, 1760000000
    );

    INSERT INTO notifications (
        id, user_id, task_id, title, summary,
        source_type, target_url, created_at
    ) VALUES (
        'notif-001', 1, 1, '通知', '要約',
        'ai_research', '/research/1', 1760000000
    );

    INSERT INTO progress_history (
        id, task_id, step_id, title, status,
        source_type, note, recorded_at
    ) VALUES (
        1, 1, 1, 'クイズ', 'completed',
        'step', '完了', 1760000100
    );

    INSERT INTO learning_contents (
        id, step_id, title, content_type, content, created_at
    ) VALUES (
        1, 1, 'クイズ', 'quiz', '問題データ', 1760000000
    );

    INSERT INTO learning_history (
        id, user_id, content_id, started_at
    ) VALUES (1, 1, 1, 1760000000);
");

foreach ([
    'notifications',
    'progress_history',
    'learning_contents',
    'learning_history',
] as $table) {
    dbTestCheck(
        $table . 'の正常登録',
        (int) $pdo->query(
            "SELECT COUNT(*) FROM {$table}"
        )->fetchColumn() === 1
    );
}

dbTestCheck(
    '通知の未読初期値',
    $pdo->query(
        "SELECT is_read FROM notifications WHERE id = 'notif-001'"
    )->fetchColumn() === 0
);

$pdo->exec(
    "UPDATE notifications SET is_read = 1 WHERE id = 'notif-001'"
);

dbTestCheck(
    '通知の既読化',
    $pdo->query(
        "SELECT is_read FROM notifications WHERE id = 'notif-001'"
    )->fetchColumn() === 1
);

$history = $pdo->query(
    'SELECT * FROM learning_history WHERE id = 1'
)->fetch();

dbTestCheck(
    '学習途中のNULL許容',
    $history['result'] === null
    && $history['elapsed_seconds'] === null
    && $history['completed_at'] === null
);

$pdo->exec("
    UPDATE learning_history
    SET result = '{\"correct_count\":3}',
        elapsed_seconds = 120,
        completed_at = 1760000120
    WHERE id = 1
");

$history = $pdo->query(
    'SELECT * FROM learning_history WHERE id = 1'
)->fetch();

dbTestCheck(
    '学習結果の正常更新',
    $history['elapsed_seconds'] === 120
    && $history['completed_at'] === 1760000120
    && json_decode($history['result'], true) === ['correct_count' => 3]
);

// 制約違反以外のSQLエラーを成功扱いしない。
function learningNotifyReject(
    PDO $pdo,
    string $sql
): bool {
    $pdo->exec('SAVEPOINT constraint_test');

    try {
        $pdo->exec($sql);
        return false;
    } catch (PDOException $exception) {
        return ($exception->errorInfo[0] ?? null) === '23000';
    } finally {
        $pdo->exec('ROLLBACK TO constraint_test');
        $pdo->exec('RELEASE constraint_test');
    }
}

$cases = [
    '通知IDのNULL' =>
        'UPDATE notifications SET id = NULL',
    '通知IDの空文字' =>
        "UPDATE notifications SET id = ''",
    '通知タイトルのNULL' =>
        'UPDATE notifications SET title = NULL',
    '通知タイトルの空文字' =>
        "UPDATE notifications SET title = ' '",
    '通知要約のNULL' =>
        'UPDATE notifications SET summary = NULL',
    '通知要約の空文字' =>
        "UPDATE notifications SET summary = ''",
    '通知既読状態の範囲外' =>
        'UPDATE notifications SET is_read = 2',
    '通知既読状態の負数' =>
        'UPDATE notifications SET is_read = -1',
    '通知既読状態のNULL' =>
        'UPDATE notifications SET is_read = NULL',
    '通知日時の不正型' =>
        "UPDATE notifications SET created_at = 'invalid'",
    '通知日時のNULL' =>
        'UPDATE notifications SET created_at = NULL',
    '通知ユーザーのNULL' =>
        'UPDATE notifications SET user_id = NULL',
    '通知の存在しないタスク' =>
        'UPDATE notifications SET task_id = 999',
    '進捗タイトルのNULL' =>
        'UPDATE progress_history SET title = NULL',
    '進捗タイトルの空文字' =>
        "UPDATE progress_history SET title = ''",
    '進捗状態の不正値' =>
        "UPDATE progress_history SET status = 'invalid'",
    '進捗状態のNULL' =>
        'UPDATE progress_history SET status = NULL',
    '進捗日時の不正型' =>
        'UPDATE progress_history SET recorded_at = 1.5',
    '進捗タスクのNULL' =>
        'UPDATE progress_history SET task_id = NULL',
    '進捗の存在しないステップ' =>
        'UPDATE progress_history SET step_id = 999',
    '教材タイトルの空文字' =>
        "UPDATE learning_contents SET title = ''",
    '教材タイトルのNULL' =>
        'UPDATE learning_contents SET title = NULL',
    '教材種類の空文字' =>
        "UPDATE learning_contents SET content_type = ''",
    '教材種類のNULL' =>
        'UPDATE learning_contents SET content_type = NULL',
    '教材内容の空文字' =>
        "UPDATE learning_contents SET content = ' '",
    '教材内容のNULL' =>
        'UPDATE learning_contents SET content = NULL',
    '教材日時の不正型' =>
        "UPDATE learning_contents SET created_at = 'invalid'",
    '学習時間の負数' =>
        'UPDATE learning_history SET elapsed_seconds = -1',
    '学習時間の小数' =>
        'UPDATE learning_history SET elapsed_seconds = 1.5',
    '学習開始日時のNULL' =>
        'UPDATE learning_history SET started_at = NULL',
    '学習開始日時の不正型' =>
        "UPDATE learning_history SET started_at = 'invalid'",
    '学習完了日時の不正型' =>
        "UPDATE learning_history SET completed_at = 'invalid'",
    '学習開始前の完了' =>
        'UPDATE learning_history SET completed_at = 1759999999',
    '学習者のNULL' =>
        'UPDATE learning_history SET user_id = NULL',
    '教材IDのNULL' =>
        'UPDATE learning_history SET content_id = NULL',
    '存在しない教材' =>
        'UPDATE learning_history SET content_id = 999',
    '参照中のユーザー削除' =>
        'DELETE FROM users WHERE id = 1',
    '参照中のタスク削除' =>
        'DELETE FROM tasks WHERE id = 1',
    '参照中のステップ削除' =>
        'DELETE FROM task_steps WHERE id = 1',
    '参照中の教材削除' =>
        'DELETE FROM learning_contents WHERE id = 1',
];

foreach ($cases as $name => $sql) {
    dbTestCheck(
        $name . 'の拒否',
        learningNotifyReject($pdo, $sql)
    );
}

$pdo->exec("
    UPDATE learning_history
    SET elapsed_seconds = 0,
        completed_at = started_at
");

dbTestCheck(
    '学習時間0秒と同時刻完了の許容',
    $pdo->query(
        'SELECT COUNT(*) FROM learning_history
         WHERE elapsed_seconds = 0
           AND completed_at = started_at'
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
