<?php
declare(strict_types=1);

require_once __DIR__ . '/test_helpers.php';

function aiSchemaReject(PDO $pdo, string $sql): bool
{
    try {
        $pdo->exec($sql);
        return false;
    } catch (PDOException $exception) {
        return (int) ($exception->errorInfo[1] ?? 0) === 19;
    }
}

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
    ) VALUES (
        1, 1, 'AI連携テスト', 1760000000, 1760000000
    );

    INSERT INTO task_info (
        task_id, summary, key_points, sources, collected_at
    ) VALUES
        (1, '最初の収集結果', '[]', '[]', 1760000000),
        (1, '新しい収集結果', '[\"要点\"]', '[]', 1760000100),
        (1, '同時刻の収集結果', NULL, NULL, 1760000100);

    INSERT INTO collect_log (task_id, last_at)
    VALUES (1, 1760000000);

    INSERT INTO task_plans (
        id, task_id, direction, created_at
    ) VALUES
        (1, 1, '最初の計画', 1760000000),
        (2, 1, '新しい計画', 1760000100),
        (3, 1, '同時刻の計画', 1760000100);

    INSERT INTO task_steps (
        plan_id, title, step_order, minutes,
        type, created_at, updated_at
    ) VALUES
        (1, '資料を読む', 1, 10, 'read', 1760000000, 1760000000),
        (1, '問題を解く', 2, 20, 'quiz', 1760000000, 1760000000),
        (2, '文章を書く', 1, 15, 'write', 1760000000, 1760000000),
        (3, '内容を選ぶ', 1, 5, 'choose', 1760000000, 1760000000);
");

dbTestCheck(
    '複数の収集結果を保持',
    (int) $pdo->query(
        'SELECT COUNT(*) FROM task_info'
    )->fetchColumn() === 3
);

dbTestCheck(
    '最新収集結果を日時・ID順で取得',
    $pdo->query("
        SELECT summary FROM task_info
        WHERE task_id = 1
        ORDER BY collected_at DESC, id DESC
        LIMIT 1
    ")->fetchColumn() === '同時刻の収集結果'
);

dbTestCheck(
    '複数の行動計画を保持',
    (int) $pdo->query(
        'SELECT COUNT(*) FROM task_plans'
    )->fetchColumn() === 3
);

dbTestCheck(
    '最新行動計画を日時・ID順で取得',
    (int) $pdo->query("
        SELECT id FROM task_plans
        WHERE task_id = 1
        ORDER BY created_at DESC, id DESC
        LIMIT 1
    ")->fetchColumn() === 3
);

dbTestCheck(
    'ステップの初期状態',
    (int) $pdo->query("
        SELECT COUNT(*) FROM task_steps
        WHERE status = 'new'
    ")->fetchColumn() === 4
);

dbTestCheck(
    'ステップから所属タスクを取得',
    (int) $pdo->query("
        SELECT p.task_id
        FROM task_steps AS s
        JOIN task_plans AS p ON p.id = s.plan_id
        WHERE s.id = 1
    ")->fetchColumn() === 1
);

dbTestCheck(
    '残り時間のNULLを許可',
    $pdo->query("
        SELECT remaining_minutes
        FROM task_steps WHERE id = 1
    ")->fetchColumn() === null
);

$pdo->exec("
    UPDATE task_steps
    SET remaining_minutes = 5, status = 'in_progress'
    WHERE id = 1
");

dbTestCheck(
    '途中ステップの残り時間を保存',
    (int) $pdo->query("
        SELECT remaining_minutes
        FROM task_steps WHERE id = 1
    ")->fetchColumn() === 5
);

$pdo->exec("
    UPDATE task_steps
    SET remaining_minutes = 0, status = 'completed'
    WHERE id = 1
");

dbTestCheck(
    '残り時間0と完了状態を許可',
    (int) $pdo->query("
        SELECT COUNT(*) FROM task_steps
        WHERE id = 1
        AND remaining_minutes = 0
        AND status = 'completed'
    ")->fetchColumn() === 1
);

// 不正なデータが制約違反として拒否されることを確認する。
$invalidCases = [
    '収集結果の不正なtask_id' =>
        "UPDATE task_info SET task_id = 999 WHERE id = 1",

    '収集結果のtask_id必須' =>
        "UPDATE task_info SET task_id = NULL WHERE id = 1",

    '不正なkey_points JSON' =>
        "UPDATE task_info SET key_points = 'invalid' WHERE id = 1",

    '配列ではないkey_points JSON' =>
        "UPDATE task_info SET key_points = '{}' WHERE id = 1",

    '不正なsources JSON' =>
        "UPDATE task_info SET sources = 'invalid' WHERE id = 1",

    '配列ではないsources JSON' =>
        "UPDATE task_info SET sources = '123' WHERE id = 1",

    '不正な収集日時' =>
        "UPDATE task_info SET collected_at = 'invalid' WHERE id = 1",

    '収集日時必須' =>
        "UPDATE task_info SET collected_at = NULL WHERE id = 1",

    '収集ログの不正なtask_id' =>
        "INSERT INTO collect_log VALUES (999, 1760000000)",

    '収集ログの重複拒否' =>
        "INSERT INTO collect_log VALUES (1, 1760000000)",

    '不正な収集実行日時' =>
        "UPDATE collect_log SET last_at = 'invalid' WHERE task_id = 1",

    '収集実行日時必須' =>
        "UPDATE collect_log SET last_at = NULL WHERE task_id = 1",

    '計画の不正なtask_id' =>
        "UPDATE task_plans SET task_id = 999 WHERE id = 1",

    '計画のtask_id必須' =>
        "UPDATE task_plans SET task_id = NULL WHERE id = 1",

    '空の計画方向' =>
        "UPDATE task_plans SET direction = ' ' WHERE id = 1",

    '計画方向の文字数上限' =>
        "UPDATE task_plans SET direction = '"
        . str_repeat('あ', 301) . "' WHERE id = 1",

    '計画方向必須' =>
        "UPDATE task_plans SET direction = NULL WHERE id = 1",

    '不正な計画作成日時' =>
        "UPDATE task_plans SET created_at = 'invalid' WHERE id = 1",

    'ステップの不正なplan_id' =>
        "UPDATE task_steps SET plan_id = 999 WHERE id = 1",

    'ステップのplan_id必須' =>
        "UPDATE task_steps SET plan_id = NULL WHERE id = 1",

    '空のステップ名' =>
        "UPDATE task_steps SET title = ' ' WHERE id = 1",

    'ステップ名の文字数上限' =>
        "UPDATE task_steps SET title = '"
        . str_repeat('あ', 101) . "' WHERE id = 1",

    'ステップ名必須' =>
        "UPDATE task_steps SET title = NULL WHERE id = 1",

    '順序0の拒否' =>
        "UPDATE task_steps SET step_order = 0 WHERE id = 1",

    '小数の順序を拒否' =>
        "UPDATE task_steps SET step_order = 1.5 WHERE id = 1",

    '同一計画内の順序重複拒否' =>
        "UPDATE task_steps SET step_order = 2 WHERE id = 1",

    '所要時間0の拒否' =>
        "UPDATE task_steps SET minutes = 0 WHERE id = 1",

    '所要時間121分の拒否' =>
        "UPDATE task_steps SET minutes = 121 WHERE id = 1",

    '小数の所要時間を拒否' =>
        "UPDATE task_steps SET minutes = 1.5 WHERE id = 1",

    '負の残り時間を拒否' =>
        "UPDATE task_steps SET remaining_minutes = -1 WHERE id = 1",

    '所要時間を超える残り時間を拒否' =>
        "UPDATE task_steps SET remaining_minutes = 11 WHERE id = 1",

    '小数の残り時間を拒否' =>
        "UPDATE task_steps SET remaining_minutes = 1.5 WHERE id = 1",

    '不正なステップ種別' =>
        "UPDATE task_steps SET type = 'invalid' WHERE id = 1",

    '理由の文字数上限' =>
        "UPDATE task_steps SET reason = '"
        . str_repeat('あ', 201) . "' WHERE id = 1",

    '不正なステップ状態' =>
        "UPDATE task_steps SET status = 'invalid' WHERE id = 1",

    '不正なステップ作成日時' =>
        "UPDATE task_steps SET created_at = 'invalid' WHERE id = 1",

    '不正なステップ更新日時' =>
        "UPDATE task_steps SET updated_at = 'invalid' WHERE id = 1",

    '関連データがあるタスクの物理削除拒否' =>
        "DELETE FROM tasks WHERE id = 1",

    'ステップがある計画の物理削除拒否' =>
        "DELETE FROM task_plans WHERE id = 1",
];

foreach ($invalidCases as $label => $sql) {
    dbTestCheck($label, aiSchemaReject($pdo, $sql));
}

$pdo->exec("
    UPDATE task_steps
    SET minutes = 120, remaining_minutes = 120
    WHERE id = 1
");

dbTestCheck(
    '所要時間と残り時間の上限値を許可',
    (int) $pdo->query("
        SELECT COUNT(*) FROM task_steps
        WHERE id = 1
        AND minutes = 120
        AND remaining_minutes = 120
    ")->fetchColumn() === 1
);

dbTestCheck(
    '外部キー整合性',
    $pdo->query('PRAGMA foreign_key_check')
        ->fetchAll() === []
);

dbTestCheck(
    'DB整合性',
    $pdo->query('PRAGMA integrity_check')
        ->fetchColumn() === 'ok'
);

$pdo = null;

dbTestFinish();
