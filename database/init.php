<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLIから実行してください。');
}

require_once __DIR__ . '/connection.php';

$pdo = null;
$createdFile = false;

try {
    $path = getCommonDatabasePath();

    // 既存DBの初期化や上書きは行わない。
    if (file_exists($path)) {
        getCommonPdo();

        echo "共通DBは初期化済みです。\n";
        exit(0);
    }

    $schema = file_get_contents(__DIR__ . '/schema.sql');

    if ($schema === false || trim($schema) === '') {
        throw new RuntimeException('スキーマを読み込めません。');
    }

    // 新規DBファイルのアクセス権限を制限する。
    umask(0077);

    // 排他的にファイルを作成し、既存ファイルの上書きを防ぐ。
    $file = @fopen($path, 'x');

    if ($file === false) {
        throw new RuntimeException('DBファイルを作成できません。');
    }

    $createdFile = true;
    fclose($file);

    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec(
        'PRAGMA busy_timeout = ' . COMMON_DB_BUSY_TIMEOUT
    );

    $pdo->beginTransaction();

    $pdo->exec($schema);
    $pdo->exec(
        'PRAGMA user_version = ' . COMMON_DB_SCHEMA_VERSION
    );

    $pdo->commit();

    echo "共通DBの初期化が完了しました。\n";

} catch (Throwable $exception) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $pdo = null;

    if ($createdFile && is_file($path)) {
        if (!@unlink($path)) {
            fwrite(STDERR, "初期化に失敗したDBファイルが残っています。\n");
        }
    }

    fwrite(STDERR, "共通DBの初期化に失敗しました。\n");
    exit(1);
}
