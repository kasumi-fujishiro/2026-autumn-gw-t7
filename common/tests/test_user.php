<?php
declare(strict_types=1);

require_once __DIR__ . '/test_helpers.php';
require_once COMMON_TEST_ROOT . '/common/user.php';

$directory = commonTestCreateEnvironment();
$pdo = getCommonPdo();

commonTestCheck(
    '初期ユーザー数が0件',
    commonTestUserCount($pdo) === 0
);

// トランザクション中はユーザー登録を行わない。
$pdo->beginTransaction();

try {
    commonTestCheck(
        'トランザクション中のユーザー登録拒否',
        commonTestReject(
            static fn() => createCommonUser($pdo, time()),
            'トランザクション'
        )
    );

    commonTestCheck(
        'トランザクション中のユーザー識別拒否',
        commonTestReject(
            static fn() => getCurrentUserId(),
            'トランザクション'
        )
    );

    commonTestCheck(
        '拒否後もトランザクションを維持',
        $pdo->inTransaction()
    );

    commonTestCheck(
        '拒否後にセッションを開始していない',
        session_status() === PHP_SESSION_NONE
    );

    commonTestCheck(
        '拒否後にユーザーを登録していない',
        commonTestUserCount($pdo) === 0
    );
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

$userId = getCurrentUserId();
$sessionId = session_id();
$createdAt = $_SESSION['created_at'];
$lastActivity = $_SESSION['last_activity_at'];

commonTestCheck(
    '新規ユーザーIDの発行',
    $userId > 0
);

commonTestCheck(
    'セッションへのユーザーID保存',
    $_SESSION['user_id'] === $userId
);

commonTestCheck(
    'DBへのユーザー登録',
    commonUserExists($pdo, $userId)
);

commonTestCheck(
    'DBユーザー数が1件',
    commonTestUserCount($pdo) === 1
);

commonTestCheck(
    '初回利用時の日時が一致',
    $createdAt === $lastActivity
);

sleep(1);

commonTestCheck(
    '再利用時のユーザーID維持',
    getCurrentUserId() === $userId
);

commonTestCheck(
    '再利用時のセッションID維持',
    session_id() === $sessionId
);

commonTestCheck(
    '作成日時の維持',
    $_SESSION['created_at'] === $createdAt
);

commonTestCheck(
    '最終利用日時の更新',
    $_SESSION['last_activity_at'] > $lastActivity
);

commonTestCheck(
    '重複ユーザー登録の防止',
    commonTestUserCount($pdo) === 1
);

// 継続利用時にもトランザクション中の処理を拒否する。
$previousSession = $_SESSION;

$pdo->beginTransaction();

try {
    commonTestCheck(
        '継続利用中のトランザクション拒否',
        commonTestReject(
            static fn() => getCurrentUserId(),
            'トランザクション'
        )
    );

    commonTestCheck(
        '拒否時にセッションを変更しない',
        $_SESSION === $previousSession
        && session_id() === $sessionId
    );
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

// DBに存在しないユーザーIDを引き継がない。
$_SESSION['user_id'] = PHP_INT_MAX;
$_SESSION['test_marker'] = 'old';

commonTestCheck(
    '存在しないユーザーIDの検出',
    !commonUserExists($pdo, PHP_INT_MAX)
);

$newUserId = getCurrentUserId();

commonTestCheck(
    '存在しないIDからの新規登録',
    $newUserId !== $userId
    && $newUserId !== PHP_INT_MAX
    && commonUserExists($pdo, $newUserId)
);

commonTestCheck(
    'セッションIDの再発行',
    session_id() !== $sessionId
);

commonTestCheck(
    '古いセッション情報の消去',
    !isset($_SESSION['test_marker'])
);

commonTestCheck(
    '以前のユーザーの保持',
    commonUserExists($pdo, $userId)
);

commonTestCheck(
    '最終ユーザー数が2件',
    commonTestUserCount($pdo) === 2
);

commonTestCheck(
    'セッション保存',
    session_write_close()
);

commonTestCheck(
    'タスクへの影響なし',
    (int) $pdo->query(
        'SELECT COUNT(*) FROM tasks'
    )->fetchColumn() === 0
);

commonTestCheck(
    'DBの整合性',
    $pdo->query('PRAGMA integrity_check')
        ->fetchColumn() === 'ok'
);

commonTestFinish();
