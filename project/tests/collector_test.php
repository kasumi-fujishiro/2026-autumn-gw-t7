<?php
declare(strict_types=1);

require_once __DIR__ . '/../../common/tests/test_helpers.php';
require_once __DIR__ . '/../../common/user.php';
require_once __DIR__ . '/../lib/collector.php';

commonTestCreateEnvironment();

$pdo = getCommonPdo();
$now = time();

$userA = createCommonUser($pdo, $now);
$userB = createCommonUser($pdo, $now);

$insert = $pdo->prepare(
    'INSERT INTO tasks (
        user_id, title, memo, priority,
        status, created_at, updated_at
    ) VALUES (?, ?, ?, ?, ?, ?, ?)'
);

$insert->execute([
    $userA, 'TOEIC対策', '英単語の復習',
    'high', 'pending', $now, $now,
]);

$taskId = (int) $pdo->lastInsertId();

$insert->execute([
    $userA, '削除済みタスク', null,
    'low', 'pending', $now, $now,
]);

$deletedTaskId = (int) $pdo->lastInsertId();

$delete = $pdo->prepare(
    'UPDATE tasks SET deleted_at = ? WHERE id = ?'
);
$delete->execute([$now, $deletedTaskId]);

$success = static function (
    string $title,
    string $memo
): array {
    return [
        'ok' => true,
        'summary' => '英単語の学習方法',
        'key_points' => ['毎日復習する'],
        'first_step' => '単語帳を開く',
        'sources' => [],
    ];
};

$failure = static fn(
    string $title,
    string $memo
): array => [
    'ok' => false,
    'error' => '模擬APIエラー',
];

$invalid = static fn(
    string $title,
    string $memo
): array => [
    'ok' => true,
    'summary' => '不正な収集結果',
];

$countInfo = static fn(): int =>
    (int) $pdo->query(
        'SELECT COUNT(*) FROM task_info'
    )->fetchColumn();

$countNotifications = static fn(): int =>
    (int) $pdo->query(
        'SELECT COUNT(*) FROM notifications'
    )->fetchColumn();

// 正常な情報収集と通知登録
$result = runCollect($pdo, $userA, $taskId, $success);

commonTestCheck(
    '正常な情報収集が成功する',
    $result['ok'] === true
);

commonTestCheck(
    '収集結果が1件保存される',
    $countInfo() === 1
);

commonTestCheck(
    '通知が1件自動生成される',
    $countNotifications() === 1
);

$notifications = notifyGetNotifications($pdo, $userA);
$notification = $notifications[0] ?? [];

commonTestCheck(
    '通知タイトルが正しい',
    ($notification['title'] ?? null) === '情報収集完了'
);

commonTestCheck(
    '通知本文にタスク名が含まれる',
    str_contains(
        $notification['summary'] ?? '',
        'TOEIC対策'
    )
);

commonTestCheck(
    '通知が対象タスクに紐づく',
    (int) ($notification['task_id'] ?? 0) === $taskId
);

commonTestCheck(
    '通知元がcollectorである',
    ($notification['source_type'] ?? null) === 'collector'
);

commonTestCheck(
    '通知が未読状態で保存される',
    ($notification['is_read'] ?? null) === false
);

commonTestCheck(
    '通知の遷移先が正しい',
    ($notification['target_url'] ?? null)
        === '/project/pages/info.php?task_id=' . $taskId
);

commonTestCheck(
    '本人の未読件数に反映される',
    notifyGetUnreadCount($pdo, $userA) === 1
);

commonTestCheck(
    '他人には通知が表示されない',
    notifyGetNotifications($pdo, $userB) === []
);

// AI通信失敗
$result = runCollect($pdo, $userA, $taskId, $failure);

commonTestCheck(
    'AI通信失敗を検出する',
    $result['ok'] === false
);

commonTestCheck(
    'AI通信失敗時は追加保存しない',
    $countInfo() === 1 && $countNotifications() === 1
);

// 不正な収集結果
$result = runCollect($pdo, $userA, $taskId, $invalid);

commonTestCheck(
    '不正な収集結果を拒否する',
    $result['ok'] === false
);

commonTestCheck(
    '不正な収集結果では追加保存しない',
    $countInfo() === 1 && $countNotifications() === 1
);

// 所有権・削除状態の確認
$unexpectedRequest = static function (): array {
    throw new RuntimeException(
        'AI処理が呼び出されてはいけません'
    );
};

$result = runCollect(
    $pdo, $userB, $taskId, $unexpectedRequest
);

commonTestCheck(
    '他人のタスクはAI処理前に拒否する',
    $result['ok'] === false
);

$result = runCollect(
    $pdo, $userA, $deletedTaskId, $unexpectedRequest
);

commonTestCheck(
    '削除済みタスクはAI処理前に拒否する',
    $result['ok'] === false
);

$result = runCollect(
    $pdo, $userA, 999999, $unexpectedRequest
);

commonTestCheck(
    '存在しないタスクはAI処理前に拒否する',
    $result['ok'] === false
);

commonTestCheck(
    '無効なタスクでは追加保存しない',
    $countInfo() === 1 && $countNotifications() === 1
);

// 通知登録時のDB障害を再現する。
$pdo->exec(
    "CREATE TEMP TRIGGER test_notification_failure
     BEFORE INSERT ON notifications
     BEGIN
         SELECT RAISE(ABORT, 'Test notification failure');
     END"
);

$rejected = false;

try {
    runCollect($pdo, $userA, $taskId, $success);
} catch (PDOException $exception) {
    $rejected = str_contains(
        $exception->getMessage(),
        'Test notification failure'
    );
}

commonTestCheck(
    '通知登録時のDB障害を検出する',
    $rejected
);

commonTestCheck(
    '通知登録失敗時は収集結果も取り消す',
    $countInfo() === 1 && $countNotifications() === 1
);

commonTestCheck(
    '失敗後にトランザクションが残らない',
    !$pdo->inTransaction()
);

$pdo->exec('DROP TRIGGER test_notification_failure');

// 障害解消後の再実行
$result = runCollect($pdo, $userA, $taskId, $success);

commonTestCheck(
    '障害解消後は正常に保存できる',
    $result['ok'] === true
);

commonTestCheck(
    '収集成功1回につき通知1件を保存する',
    $countInfo() === 2 && $countNotifications() === 2
);

commonTestCheck(
    '外部キー制約に違反していない',
    $pdo->query('PRAGMA foreign_key_check')
        ->fetchAll() === []
);

commonTestCheck(
    'DBの整合性が維持されている',
    $pdo->query('PRAGMA integrity_check')
        ->fetchColumn() === 'ok'
);

// 最大文字数のタスク名でも通知を登録できる。
$longTitle = str_repeat('あ', 200);

$insert->execute([
    $userA, $longTitle, null,
    'medium', 'pending', $now, $now,
]);

$longTaskId = (int) $pdo->lastInsertId();

$result = runCollect(
    $pdo, $userA, $longTaskId, $success
);

commonTestCheck(
    '最大200文字のタスク名でも収集に成功する',
    $result['ok'] === true
);

$longNotifications = array_values(array_filter(
    notifyGetNotifications($pdo, $userA),
    static fn(array $item): bool =>
        (int) $item['task_id'] === $longTaskId
));

commonTestCheck(
    '最大文字数のタスク名でも通知本文が制限内に収まる',
    count($longNotifications) === 1
        && str_contains(
            $longNotifications[0]['summary'], $longTitle
        )
        && mb_strlen(
            $longNotifications[0]['summary'], 'UTF-8'
        ) <= NOTIFY_MAX_SUMMARY_LENGTH
);

// AI応答を待っている間にタスクが削除された場合。
$insert->execute([
    $userA, '収集中の削除テスト', null,
    'medium', 'pending', $now, $now,
]);

$raceTaskId = (int) $pdo->lastInsertId();

$beforeInfo = $countInfo();
$beforeNotifications = $countNotifications();

$deleteDuringCollection = static function (
    string $title,
    string $memo
) use ($delete, $raceTaskId, $now, $success): array {
    $delete->execute([$now, $raceTaskId]);

    return $success($title, $memo);
};

$result = runCollect(
    $pdo, $userA, $raceTaskId, $deleteDuringCollection
);

commonTestCheck(
    '収集中に削除されたタスクへの保存を拒否する',
    $result['ok'] === false
);

commonTestCheck(
    '収集中の削除では結果も通知も追加しない',
    $countInfo() === $beforeInfo
        && $countNotifications() === $beforeNotifications
);

commonTestCheck(
    '収集中の削除後にトランザクションが残らない',
    !$pdo->inTransaction()
);

// 通知生成後にタスクを削除した場合。
$delete->execute([$now, $longTaskId]);

$visibleNotifications = array_filter(
    notifyGetNotifications($pdo, $userA),
    static fn(array $item): bool =>
        (int) $item['task_id'] === $longTaskId
);

commonTestCheck(
    'タスク削除後は自動生成した通知も非表示になる',
    $visibleNotifications === []
);

commonTestCheck(
    '追加テスト後もDBの整合性を維持する',
    $pdo->query('PRAGMA integrity_check')
        ->fetchColumn() === 'ok'
    && $pdo->query('PRAGMA foreign_key_check')
        ->fetchAll() === []
);

commonTestFinish();
