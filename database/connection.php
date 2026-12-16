<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/env.php';

const COMMON_DB_BUSY_TIMEOUT = 5000;
const COMMON_DB_SCHEMA_VERSION = 3;
const COMMON_DB_REQUIRED_TABLES = [
    'users',
    'tasks',
    'task_info',
    'collect_log',
    'task_plans',
    'task_steps',
    'notifications',
    'progress_history',
    'learning_contents',
    'learning_history',
];

/**
 * DBの保存先を取得し、公開範囲外であることを確認する。
 */
function getCommonDatabasePath(): string
{
    loadCommonEnv();

    $path = getenv('DB_PATH');

    if ($path === false || trim($path) === '') {
        throw new RuntimeException('DB_PATHが設定されていません。');
    }

    if (!str_starts_with($path, '/')) {
        throw new RuntimeException('DB_PATHには絶対パスを指定してください。');
    }

    $directory = realpath(dirname($path));
    $repository = realpath(__DIR__ . '/..');

    if (
        $directory === false ||
        !is_dir($directory) ||
        $repository === false
    ) {
        throw new RuntimeException('DBの保存先を確認できません。');
    }

    $filename = basename($path);

    if (in_array($filename, ['', '.', '..'], true)) {
        throw new RuntimeException('DBファイル名が不正です。');
    }

    $resolvedPath = rtrim($directory, DIRECTORY_SEPARATOR)
        . DIRECTORY_SEPARATOR . $filename;

    // シンボリックリンク経由の接続を防ぐ。
    if (is_link($resolvedPath)) {
        throw new RuntimeException('DBにシンボリックリンクは使用できません。');
    }

    $protectedRoots = [$repository];

    if (PHP_SAPI !== 'cli') {
        $documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';

        if ($documentRoot === '') {
            throw new RuntimeException('Web公開範囲を確認できません。');
        }

        $documentRoot = realpath($documentRoot);

        if ($documentRoot === false) {
            throw new RuntimeException('Web公開範囲を確認できません。');
        }

        $protectedRoots[] = $documentRoot;
    }

    foreach ($protectedRoots as $root) {
        $prefix = rtrim($root, DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR;

        if (
            $resolvedPath === $root ||
            str_starts_with($resolvedPath, $prefix)
        ) {
            throw new RuntimeException(
                'DBはリポジトリおよびWeb公開範囲の外に配置してください。'
            );
        }
    }

    return $resolvedPath;
}

/**
 * 共通DBのバージョンと必須テーブルを確認する。
 */
function validateCommonDatabaseSchema(PDO $pdo): void
{
    $version = (int) $pdo
        ->query('PRAGMA user_version')
        ->fetchColumn();

    if ($version !== COMMON_DB_SCHEMA_VERSION) {
        throw new RuntimeException(
            '共通DBのスキーマバージョンが一致しません。'
        );
    }

    $statement = $pdo->prepare(
        "SELECT COUNT(*) FROM sqlite_master
         WHERE type = 'table' AND name = :name"
    );

    foreach (COMMON_DB_REQUIRED_TABLES as $table) {
        $statement->execute(['name' => $table]);

        if ((int) $statement->fetchColumn() !== 1) {
            throw new RuntimeException(
                '共通DBに必要なテーブルが存在しません。'
            );
        }
    }
}

/**
 * 共通DBに接続する。
 * 通常接続ではDBの新規作成や初期化を行わない。
 */
function getCommonPdo(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $path = getCommonDatabasePath();

    if (!is_file($path)) {
        throw new RuntimeException('共通DBの初期化が必要です。');
    }

    if (!is_readable($path) || !is_writable($path)) {
        throw new RuntimeException(
            '共通DBへのアクセス権限がありません。'
        );
    }

    try {
        $connection = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            (class_exists(\Pdo\Sqlite::class) ? \Pdo\Sqlite::ATTR_OPEN_FLAGS : PDO::SQLITE_ATTR_OPEN_FLAGS) => (class_exists(\Pdo\Sqlite::class) ? \Pdo\Sqlite::OPEN_READWRITE : PDO::SQLITE_OPEN_READWRITE),
        ]);

        $connection->exec('PRAGMA foreign_keys = ON');
        $connection->exec(
            'PRAGMA busy_timeout = ' . COMMON_DB_BUSY_TIMEOUT
        );

        $foreignKeys = (int) $connection
            ->query('PRAGMA foreign_keys')
            ->fetchColumn();

        if ($foreignKeys !== 1) {
            throw new RuntimeException(
                '外部キー制約を有効にできません。'
            );
        }

        validateCommonDatabaseSchema($connection);

        $pdo = $connection;

        return $pdo;
    } catch (PDOException $exception) {
        throw new RuntimeException('共通DBへの接続に失敗しました。');
    }
}
