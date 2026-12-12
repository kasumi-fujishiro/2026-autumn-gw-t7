<?php
declare(strict_types=1);

require_once __DIR__ . '/test_helpers.php';

// 接続先ごとに別のPHPプロセスで検証する。
function dbTestConnection(
    ?string $dbPath,
    string $code
): array {
    $script = 'require_once '
        . var_export(DB_TEST_ROOT . '/connection.php', true)
        . ';' . $code;

    return dbTestRunPhp(
        ['-r', $script],
        $dbPath
    );
}

// 想定した理由で接続が拒否されることを確認する。
function dbTestConnectionRejected(
    ?string $dbPath,
    string $expectedMessage
): bool {
    $result = dbTestConnection(
        $dbPath,
        '
        try {
            getCommonPdo();
            exit(0);
        } catch (RuntimeException $exception) {
            echo $exception->getMessage();
            exit(1);
        }
        '
    );

    return $result['exit_code'] === 1
        && trim($result['output']) === $expectedMessage;
}

$directory = dbTestCreateDirectory();
$dbPath = $directory . '/app.sqlite';

// テスト用DBの初期化
$result = dbTestInitialize($dbPath);

$initialized = $result['exit_code'] === 0
    && is_file($dbPath);

dbTestCheck(
    'テスト用DBの初期化',
    $initialized
);

if (!$initialized) {
    dbTestFinish();
}

// 正常系
$result = dbTestConnection(
    $dbPath,
    '
    $pdo = getCommonPdo();

    echo json_encode([
        "connected" => $pdo instanceof PDO,
        "error_mode" => $pdo->getAttribute(PDO::ATTR_ERRMODE),
        "fetch_mode" => $pdo->getAttribute(PDO::ATTR_DEFAULT_FETCH_MODE),
        "foreign_keys" => (int) $pdo
            ->query("PRAGMA foreign_keys")->fetchColumn(),
        "busy_timeout" => (int) $pdo
            ->query("PRAGMA busy_timeout")->fetchColumn(),
        "schema_version" => (int) $pdo
            ->query("PRAGMA user_version")->fetchColumn(),
        "reused" => $pdo === getCommonPdo()
    ]);
    '
);

$settings = json_decode($result['output'], true);

dbTestCheck(
    'PDOによる接続',
    $result['exit_code'] === 0
    && ($settings['connected'] ?? false) === true
);

dbTestCheck(
    'PDOの例外モード',
    ($settings['error_mode'] ?? null)
        === PDO::ERRMODE_EXCEPTION
);

dbTestCheck(
    'データ取得形式',
    ($settings['fetch_mode'] ?? null)
        === PDO::FETCH_ASSOC
);

dbTestCheck(
    '外部キー制約の有効化',
    ($settings['foreign_keys'] ?? null) === 1
);

dbTestCheck(
    'ロック待機時間',
    ($settings['busy_timeout'] ?? null) === 5000
);

dbTestCheck(
    'スキーマバージョン',
    ($settings['schema_version'] ?? null) === 1
);

dbTestCheck(
    '同一実行内での接続再利用',
    ($settings['reused'] ?? false) === true
);

// 環境変数の異常系
dbTestCheck(
    'DB_PATH未設定時の接続拒否',
    dbTestConnectionRejected(
        null,
        'DB_PATHが設定されていません。'
    )
);

dbTestCheck(
    'DB_PATHが空白の場合の接続拒否',
    dbTestConnectionRejected(
        '   ',
        'DB_PATHが設定されていません。'
    )
);

dbTestCheck(
    '相対パス指定時の接続拒否',
    dbTestConnectionRejected(
        'app.sqlite',
        'DB_PATHには絶対パスを指定してください。'
    )
);

dbTestCheck(
    '存在しないディレクトリへの接続拒否',
    dbTestConnectionRejected(
        $directory . '/missing/app.sqlite',
        'DBの保存先を確認できません。'
    )
);

// リポジトリ内へのDB配置を拒否する。
$repository = realpath(DB_TEST_ROOT . '/..');

dbTestCheck(
    'リポジトリ内のDBへの接続拒否',
    $repository !== false
    && dbTestConnectionRejected(
        $repository . '/common-db-test.sqlite',
        'DBはリポジトリおよびWeb公開範囲の外に配置してください。'
    )
);

// 通常接続ではDBを新規作成しない。
$missingDbPath = $directory . '/missing.sqlite';

dbTestCheck(
    '未初期化DBへの接続拒否',
    dbTestConnectionRejected(
        $missingDbPath,
        '共通DBの初期化が必要です。'
    )
);

dbTestCheck(
    '未初期化DBの自動作成防止',
    !file_exists($missingDbPath)
);

// シンボリックリンク経由の接続を拒否する。
$linkPath = $directory . '/link.sqlite';

$linkCreated = symlink($dbPath, $linkPath);

dbTestCheck(
    'シンボリックリンク経由の接続拒否',
    $linkCreated
    && dbTestConnectionRejected(
        $linkPath,
        'DBにシンボリックリンクは使用できません。'
    )
);

// 不正なスキーマバージョン
$invalidVersionPath = $directory . '/invalid-version.sqlite';

$pdo = new PDO('sqlite:' . $invalidVersionPath);
$pdo->exec('PRAGMA user_version = 999');
$pdo = null;

dbTestCheck(
    '不正なスキーマバージョンの接続拒否',
    dbTestConnectionRejected(
        $invalidVersionPath,
        '共通DBのスキーマバージョンが一致しません。'
    )
);

// バージョンが正しくても必須テーブルがなければ拒否する。
$missingTablePath = $directory . '/missing-table.sqlite';

$pdo = new PDO('sqlite:' . $missingTablePath);
$pdo->exec('PRAGMA user_version = 1');
$pdo->exec(
    'CREATE TABLE users (
        id INTEGER PRIMARY KEY,
        created_at INTEGER NOT NULL
    )'
);
$pdo = null;

dbTestCheck(
    '必須テーブルが存在しない場合の接続拒否',
    dbTestConnectionRejected(
        $missingTablePath,
        '共通DBに必要なテーブルが存在しません。'
    )
);

// SQLiteではないファイルへの接続
$invalidFilePath = $directory . '/invalid.sqlite';

file_put_contents(
    $invalidFilePath,
    'This is not a SQLite database.'
);

dbTestCheck(
    'SQLite以外のファイルへの接続拒否',
    dbTestConnectionRejected(
        $invalidFilePath,
        '共通DBへの接続に失敗しました。'
    )
);

dbTestFinish();
