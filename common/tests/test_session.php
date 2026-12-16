<?php
declare(strict_types=1);

require_once __DIR__ . '/test_helpers.php';
require_once COMMON_TEST_ROOT . '/common/session.php';

$directory = commonTestCreateEnvironment();
$savePath = $directory . '/sessions';

commonTestCheck(
    '正常なセッション保存先',
    getCommonSessionSavePath() === $savePath
);

mkdir($directory . '/insecure', 0755);
chmod($directory . '/insecure', 0755);

mkdir($directory . '/invalid;path', 0700);
mkdir($directory . '/invalid;path/nested', 0700);

symlink($savePath, $directory . '/session-link');
symlink(
    $directory . '/invalid;path',
    $directory . '/alias'
);

$invalidPaths = [
    '未設定' => null,
    '空文字' => '',
    '空白のみ' => '   ',
    '相対パス' => 'sessions',
    '存在しない保存先' => $directory . '/missing',
    'ファイルの指定' => $directory . '/app.sqlite',
    '権限755' => $directory . '/insecure',
    'シンボリックリンク' => $directory . '/session-link',
    'セミコロンを含むパス' => $directory . '/invalid;path',
    '正規化後にセミコロンを含むパス' =>
        $directory . '/alias/nested',
    'リポジトリ内の保存先' => COMMON_TEST_ROOT
];

foreach ($invalidPaths as $name => $path) {
    if ($path === null) {
        putenv('SESSION_SAVE_PATH');
    } else {
        putenv('SESSION_SAVE_PATH=' . $path);
    }

    commonTestCheck(
        $name . 'を拒否',
        commonTestReject(
            static fn() => getCommonSessionSavePath()
        )
    );
}

putenv('SESSION_SAVE_PATH=' . $savePath);

commonTestCheck(
    'セッション開始前のCookie更新を拒否',
    commonTestReject(
        static fn() => refreshCommonSessionCookie()
    )
);

startCommonSession();

commonTestCheck(
    '共通セッションの開始',
    session_status() === PHP_SESSION_ACTIVE
);

commonTestCheck(
    '共通セッション名',
    session_name() === COMMON_SESSION_NAME
);

commonTestCheck(
    'セッションIDの発行',
    session_id() !== ''
);

commonTestCheck(
    '専用保存先の使用',
    session_save_path() === $savePath
);

$settings = [
    'session.save_handler' => 'files',
    'session.use_strict_mode' => '1',
    'session.use_cookies' => '1',
    'session.use_only_cookies' => '1',
    'session.use_trans_sid' => '0',
    'session.gc_maxlifetime' => '2592000',
    'session.gc_probability' => '1',
    'session.gc_divisor' => '100',
    'session.lazy_write' => '0'
];

foreach ($settings as $name => $expected) {
    commonTestCheck(
        $name . 'の設定',
        ini_get($name) === $expected
    );
}

$cookie = session_get_cookie_params();

$expectedCookie = [
    'lifetime' => 2592000,
    'path' => '/',
    'domain' => '',
    'httponly' => true,
    'samesite' => 'Lax'
];

foreach ($expectedCookie as $name => $expected) {
    commonTestCheck(
        'Cookie属性: ' . $name,
        $cookie[$name] === $expected
    );
}

$id = session_id();
$_SESSION['test_marker'] = 'preserved';

startCommonSession();

commonTestCheck(
    '再呼び出し時のセッションID維持',
    session_id() === $id
);

commonTestCheck(
    '再呼び出し時のデータ維持',
    $_SESSION['test_marker'] === 'preserved'
);

commonTestCheck(
    'セッションの保存',
    session_write_close()
);

// HTTPS判定はサーバー変数を変更して検証する。
foreach (['on', '1', 'ON', 'off', '0', ''] as $https) {
    $_SERVER['HTTPS'] = $https;

    $expected = in_array(
        strtolower($https),
        ['on', '1'],
        true
    );

    commonTestCheck(
        'HTTPS判定: ' . var_export($https, true),
        getCommonSessionCookieOptions()['secure']
            === $expected
    );
}

// 外部で開始したセッションは別プロセスで検証する。
$sessionFile = var_export(
    COMMON_TEST_ROOT . '/common/session.php',
    true
);

foreach (['EXTERNALSESSION', COMMON_SESSION_NAME] as $name) {
    $externalName = var_export($name, true);

    $code = 'require_once ' . $sessionFile . ';'
        . 'session_save_path(getenv("SESSION_SAVE_PATH"));'
        . 'session_name(' . $externalName . ');'
        . <<<'CODE'
session_start();

$id = session_id();
$_SESSION['marker'] = 'preserved';

$startRejected = false;
$refreshRejected = false;

try {
    startCommonSession();
} catch (RuntimeException $exception) {
    $startRejected = true;
}

try {
    refreshCommonSessionCookie();
} catch (RuntimeException $exception) {
    $refreshRejected = true;
}

$preserved = session_id() === $id
    && $_SESSION['marker'] === 'preserved';

session_write_close();

echo json_encode([
    $startRejected,
    $refreshRejected,
    $preserved
]);
CODE;

    $result = commonTestRunPhp(
        ['-r', $code],
        $directory
    );

    commonTestCheck(
        '外部セッションの拒否と保護: ' . $name,
        $result['exit_code'] === 0
        && json_decode($result['output'], true)
            === [true, true, true]
    );
}

commonTestFinish();
