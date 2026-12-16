<?php
declare(strict_types=1);

require_once __DIR__ . '/test_helpers.php';
require_once COMMON_TEST_ROOT . '/common/user.php';

$directory = commonTestCreateEnvironment();
$now = time();
$lifetime = COMMON_SESSION_LIFETIME;

$cases = [
    '0秒' => [0, true],
    '29日' => [29 * 86400, true],
    '30日の1秒前' => [$lifetime - 1, true],
    'ちょうど30日' => [$lifetime, false],
    '30日の1秒後' => [$lifetime + 1, false],
    '31日' => [31 * 86400, false]
];

foreach ($cases as $name => [$elapsed, $expected]) {
    $_SESSION = [
        'user_id' => 1,
        'created_at' => $now - $elapsed,
        'last_activity_at' => $now - $elapsed
    ];

    commonTestCheck(
        '有効期限の境界値: ' . $name,
        hasValidCommonUserSession($now) === $expected
    );
}

$valid = [
    'user_id' => 1,
    'created_at' => $now - 10,
    'last_activity_at' => $now
];

$invalidCases = [
    'ユーザーIDが0' => ['user_id' => 0],
    'ユーザーIDが負数' => ['user_id' => -1],
    'ユーザーIDが文字列' => ['user_id' => '1'],
    'ユーザーIDが配列' => ['user_id' => [1]],
    '作成日時が文字列' => ['created_at' => (string) $now],
    '作成日時が0' => ['created_at' => 0],
    '作成日時が未来' => ['created_at' => $now + 1],
    '最終利用日時が文字列' =>
        ['last_activity_at' => (string) $now],
    '最終利用日時が未来' =>
        ['last_activity_at' => $now + 1],
    '作成日時より前の最終利用日時' =>
        ['last_activity_at' => $now - 11]
];

foreach ($invalidCases as $name => $changes) {
    $_SESSION = array_replace($valid, $changes);

    commonTestCheck(
        '異常なセッション情報を拒否: ' . $name,
        !hasValidCommonUserSession($now)
    );
}

foreach (array_keys($valid) as $key) {
    $_SESSION = $valid;
    unset($_SESSION[$key]);

    commonTestCheck(
        '必須情報の欠落を拒否: ' . $key,
        !hasValidCommonUserSession($now)
    );
}

$_SESSION = [];

$pdo = getCommonPdo();
$oldUserId = getCurrentUserId();
$oldSessionId = session_id();

$expired = time() - $lifetime - 1;

$_SESSION['created_at'] = $expired;
$_SESSION['last_activity_at'] = $expired;
$_SESSION['test_marker'] = 'old';

commonTestCheck(
    '期限切れセッションの検出',
    !hasValidCommonUserSession(time())
);

$newUserId = getCurrentUserId();
$newSessionId = session_id();

commonTestCheck(
    '期限切れ後のユーザーID再発行',
    $newUserId !== $oldUserId
);

commonTestCheck(
    '期限切れ後のセッションID再発行',
    $newSessionId !== $oldSessionId
);

commonTestCheck(
    '古いセッション情報を引き継がない',
    !isset($_SESSION['test_marker'])
);

commonTestCheck(
    '新しいセッションが有効',
    hasValidCommonUserSession(time())
);

commonTestCheck(
    '新しいユーザーIDの保存',
    $_SESSION['user_id'] === $newUserId
);

commonTestCheck(
    '新旧ユーザーのDB保持',
    commonUserExists($pdo, $oldUserId)
    && commonUserExists($pdo, $newUserId)
    && commonTestUserCount($pdo) === 2
);

commonTestCheck(
    '新しいセッションの保存',
    session_write_close()
);

clearstatcache();

commonTestCheck(
    '古いセッションファイルの削除',
    !is_file(
        $directory . '/sessions/sess_' . $oldSessionId
    )
);

commonTestCheck(
    '新しいセッションファイルの存在',
    is_file(
        $directory . '/sessions/sess_' . $newSessionId
    )
);

commonTestCheck(
    'DBの整合性',
    $pdo->query('PRAGMA integrity_check')
        ->fetchColumn() === 'ok'
);

commonTestFinish();
