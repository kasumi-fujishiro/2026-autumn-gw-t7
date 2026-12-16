<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/env.php';

const COMMON_SESSION_NAME = 'FIRSTSTEPSESSION';
const COMMON_SESSION_LIFETIME = 30 * 24 * 60 * 60;
const COMMON_SESSION_GC_PROBABILITY = 1;
const COMMON_SESSION_GC_DIVISOR = 100;

/**
 * 共通セッションの保存先を取得する。
 */
function getCommonSessionSavePath(): string
{
    loadCommonEnv();

    $path = getenv('SESSION_SAVE_PATH');

    if ($path === false || trim($path) === '') {
        throw new RuntimeException(
            'SESSION_SAVE_PATHが設定されていません。'
        );
    }

    if (!str_starts_with($path, '/')) {
        throw new RuntimeException(
            'SESSION_SAVE_PATHには絶対パスを指定してください。'
        );
    }

    // PHPのセッション保存先設定ではセミコロンが特別な意味を持つ。
    if (str_contains($path, ';') || str_contains($path, "\0")) {
        throw new RuntimeException(
            'セッション保存先に使用できない文字が含まれています。'
        );
    }

    if (is_link(rtrim($path, '/'))) {
        throw new RuntimeException(
            'セッション保存先にシンボリックリンクは使用できません。'
        );
    }

    $directory = realpath($path);
    $repository = realpath(__DIR__ . '/..');

    if (
        $directory === false
        || !is_dir($directory)
        || $repository === false
    ) {
        throw new RuntimeException(
            'セッションの保存先を確認できません。'
        );
    }

    if (str_contains($directory, ';')) {
        throw new RuntimeException(
            'セッション保存先に使用できない文字が含まれています。'
        );
    }

    $protectedRoots = [$repository];

    if (PHP_SAPI !== 'cli') {
        $documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';

        if ($documentRoot === '') {
            throw new RuntimeException(
                'Web公開範囲を確認できません。'
            );
        }

        $documentRoot = realpath($documentRoot);

        if ($documentRoot === false) {
            throw new RuntimeException(
                'Web公開範囲を確認できません。'
            );
        }

        $protectedRoots[] = $documentRoot;
    }

    foreach ($protectedRoots as $root) {
        $prefix = rtrim($root, DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR;

        if (
            $directory === $root
            || str_starts_with($directory, $prefix)
        ) {
            throw new RuntimeException(
                'セッションはリポジトリおよびWeb公開範囲の外に配置してください。'
            );
        }
    }

    if (
        !is_readable($directory)
        || !is_writable($directory)
        || !is_executable($directory)
    ) {
        throw new RuntimeException(
            'セッション保存先へのアクセス権限がありません。'
        );
    }

    $permissions = fileperms($directory);

    if (
        $permissions === false
        || ($permissions & 0777) !== 0700
    ) {
        throw new RuntimeException(
            'セッション保存先の権限を700に設定してください。'
        );
    }

    return $directory;
}

/**
 * HTTPS接続かどうかを判定する。
 */
function isCommonSessionHttps(): bool
{
    $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));

    return in_array($https, ['on', '1'], true);
}

/**
 * Cookieの初期発行と更新で共通の属性を使用する。
 */
function getCommonSessionCookieOptions(): array
{
    return [
        'path' => '/',
        'domain' => '',
        'secure' => isCommonSessionHttps(),
        'httponly' => true,
        'samesite' => 'Lax',
    ];
}

/**
 * 共通セッションを開始する。
 */
function startCommonSession(): void
{
    static $initialized = false;

    if (session_status() === PHP_SESSION_ACTIVE) {
        if (session_name() !== COMMON_SESSION_NAME) {
            throw new RuntimeException(
                '別のセッションが既に開始されています。'
            );
        }

        // 同じ名前でも共通設定を経由していないセッションは使用しない。
        if (!$initialized) {
            throw new RuntimeException(
                '共通セッションは専用関数から開始してください。'
            );
        }

        return;
    }

    $initialized = false;

    if (session_status() === PHP_SESSION_DISABLED) {
        throw new RuntimeException(
            'PHPのセッション機能が無効です。'
        );
    }

    if (headers_sent()) {
        throw new RuntimeException(
            'セッションは画面出力前に開始してください。'
        );
    }

    $savePath = getCommonSessionSavePath();

    // 既存機能とは異なる専用のセッション保存環境を使用する。
    $settings = [
        'session.save_handler' => 'files',
        'session.save_path' => $savePath,
        'session.use_strict_mode' => '1',
        'session.use_cookies' => '1',
        'session.use_only_cookies' => '1',
        'session.use_trans_sid' => '0',
        'session.gc_maxlifetime' => (string) COMMON_SESSION_LIFETIME,
        'session.gc_probability' => (string) COMMON_SESSION_GC_PROBABILITY,
        'session.gc_divisor' => (string) COMMON_SESSION_GC_DIVISOR,
        'session.lazy_write' => '0',
    ];

    foreach ($settings as $name => $value) {
        if (ini_set($name, $value) === false) {
            throw new RuntimeException(
                '共通セッションの設定に失敗しました。'
            );
        }
    }

    if (session_name(COMMON_SESSION_NAME) === false) {
        throw new RuntimeException(
            'セッション名の設定に失敗しました。'
        );
    }

    $cookieOptions = getCommonSessionCookieOptions();
    $cookieOptions['lifetime'] = COMMON_SESSION_LIFETIME;

    if (!session_set_cookie_params($cookieOptions)) {
        throw new RuntimeException(
            'セッションCookieの設定に失敗しました。'
        );
    }

    if (!@session_start()) {
        throw new RuntimeException(
            '共通セッションの開始に失敗しました。'
        );
    }

    $initialized = true;
}

/**
 * 継続利用時にCookieの有効期限を更新する。
 */
function refreshCommonSessionCookie(): void
{
    if (
        session_status() !== PHP_SESSION_ACTIVE
        || session_name() !== COMMON_SESSION_NAME
        || session_id() === ''
    ) {
        throw new RuntimeException(
            '共通セッションが開始されていません。'
        );
    }

    startCommonSession();

    if (headers_sent()) {
        throw new RuntimeException(
            'Cookieは画面出力前に更新してください。'
        );
    }

    $cookieOptions = getCommonSessionCookieOptions();
    $cookieOptions['expires'] = time() + COMMON_SESSION_LIFETIME;

    $updated = setcookie(
        COMMON_SESSION_NAME,
        session_id(),
        $cookieOptions
    );

    if (!$updated) {
        throw new RuntimeException(
            'セッションCookieの更新に失敗しました。'
        );
    }
}
