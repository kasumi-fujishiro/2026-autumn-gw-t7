<?php
declare(strict_types=1);

const COMMON_ENV_FILE_PATH = __DIR__ . '/../.env';

/**
 * 環境設定を読み込む。
 * 既存の環境変数を優先し、同一ファイルの再読込を防ぐ。
 */
function loadCommonEnv(
    string $path = COMMON_ENV_FILE_PATH
): void {
    static $loadedPaths = [];

    $resolvedPath = realpath($path);

    if ($resolvedPath === false
        || !is_file($resolvedPath)
        || !is_readable($resolvedPath)
        || isset($loadedPaths[$resolvedPath])
    ) {
        return;
    }

    $lines = @file(
        $resolvedPath,
        FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES
    );

    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $line = trim($line);

        if ($line === ''
            || $line[0] === '#'
            || strpos($line, '=') === false
        ) {
            continue;
        }

        [$key, $value] = explode('=', $line, 2);

        $key = trim($key);
        $value = trim($value);

        if (preg_match(
            '/\A[A-Za-z_][A-Za-z0-9_]*\z/',
            $key
        ) !== 1) {
            continue;
        }

        if (strpos($value, "\0") !== false) {
            continue;
        }

        // サーバーや実行環境で設定済みの値を優先する。
        if (getenv($key) !== false) {
            continue;
        }

        putenv($key . '=' . $value);
    }

    $loadedPaths[$resolvedPath] = true;
}

/**
 * 既存の呼び出し形式との互換性を維持する。
 */
function loadEnv(string $path): void
{
    loadCommonEnv($path);
}
