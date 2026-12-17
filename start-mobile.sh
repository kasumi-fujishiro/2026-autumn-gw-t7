#!/usr/bin/env bash

set -euo pipefail
umask 077

cd "$(dirname "$0")"

PORT="${1:-8008}"
DATA_ROOT="${FIRSTSTEP_DATA_ROOT:-$HOME/Desktop/2026-autumn-gw-t7-mobile-data}"

if ! [[ "$PORT" =~ ^[0-9]{1,5}$ ]] ||
   (( 10#$PORT < 1024 || 10#$PORT > 65535 )); then
    echo "ポート番号は1024〜65535で指定してください。"
    exit 1
fi

PORT=$((10#$PORT))

if ! command -v php >/dev/null 2>&1; then
    echo "PHPがインストールされていません。"
    exit 1
fi

php -r '
if (PHP_VERSION_ID < 80400) {
    fwrite(STDERR, "PHP 8.4以降が必要です。\n");
    exit(1);
}

foreach (["pdo_sqlite", "session", "mbstring", "curl", "openssl"] as $extension) {
    if (!extension_loaded($extension)) {
        fwrite(STDERR, "必要なPHP拡張機能: $extension\n");
        exit(1);
    }
}
'

if command -v lsof >/dev/null 2>&1 &&
   lsof -nP -iTCP:"$PORT" -sTCP:LISTEN >/dev/null 2>&1; then
    echo "ポート${PORT}は使用中です。"
    exit 1
fi

# MacのLAN内IPアドレスを取得する。
LAN_IP="$(ipconfig getifaddr en0 2>/dev/null || true)"

if [[ -z "$LAN_IP" ]]; then
    echo "Wi-FiのIPアドレスを取得できません。"
    exit 1
fi

echo "信頼できる自宅Wi-Fi内でのみ使用してください。"
echo "HTTP通信のため、個人情報は入力しないでください。"
read -r -p "起動しますか？ [y/N]: " CONFIRM

if [[ "$CONFIRM" != "y" && "$CONFIRM" != "Y" ]]; then
    exit 0
fi

# 保存先を作成する前に検証する。
DATA_ROOT="$(php -r '
$path = $argv[1];
$repo = realpath(getcwd());

if (!str_starts_with($path, "/") ||
    str_contains($path, ";")) {
    exit(1);
}

$path = rtrim($path, "/");

if ($path === "" || is_link($path)) {
    exit(1);
}

$parent = realpath(dirname($path));

if ($parent === false) {
    exit(1);
}

$resolved = $parent . "/" . basename($path);

if (file_exists($path)) {
    $resolved = realpath($path);
}

if ($resolved === false ||
    $resolved === "/" ||
    $resolved === realpath(getenv("HOME")) ||
    $resolved === $repo ||
    str_starts_with($resolved, $repo . "/") ||
    str_starts_with($repo, $resolved . "/") ||
    is_link($resolved . "/sessions")) {
    exit(1);
}

echo $resolved;
' "$DATA_ROOT")" || {
    echo "DB・セッションの保存先が不正です。"
    exit 1
}

mkdir -p -m 700 "$DATA_ROOT/sessions"
chmod 700 "$DATA_ROOT/sessions"

export DB_PATH="$DATA_ROOT/app.sqlite"
export SESSION_SAVE_PATH="$DATA_ROOT/sessions"
export GEMINI_API_KEY=""

export FIRSTSTEP_DEMO=0
unset PHP_CLI_SERVER_WORKERS

php database/init.php

echo ""
echo "===== FirstStep AI ====="
echo "スマホ対応版を起動します。"
echo "URL: http://$LAN_IP:$PORT/front.php"
echo "データは終了後も保存されます。"
echo "終了する場合は Control+C を押してください。"
echo ""

exec php -S "$LAN_IP:$PORT" -t "$PWD" "$PWD/router.php"
