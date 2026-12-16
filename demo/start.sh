#!/usr/bin/env bash

set -euo pipefail
umask 077

cd "$(dirname "$0")/.."

DEMO_ROOT=$(mktemp -d /tmp/firststep-demo.XXXXXXXX)
SERVER_PID=""

cleanup() {
    if [ -n "$SERVER_PID" ]; then
        kill "$SERVER_PID" 2>/dev/null || true
        wait "$SERVER_PID" 2>/dev/null || true
    fi

    rm -rf -- "$DEMO_ROOT"
}

trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

mkdir -m 700 "$DEMO_ROOT/sessions"

export DB_PATH="$DEMO_ROOT/app.sqlite"
export SESSION_SAVE_PATH="$DEMO_ROOT/sessions"
export FIRSTSTEP_DEMO=1
export GEMINI_API_KEY=""

unset PHP_CLI_SERVER_WORKERS

PORT=8000
BASE_URL="http://localhost:$PORT"

if lsof -nP -iTCP:$PORT -sTCP:LISTEN >/dev/null 2>&1; then
    echo "ポート$PORTは使用中です。"
    exit 1
fi

php database/init.php

php -S localhost:$PORT -t . \
    > "$DEMO_ROOT/server.log" 2>&1 &

SERVER_PID=$!

READY=0

for attempt in $(seq 1 30); do
    if nc -z localhost "$PORT" 2>/dev/null; then
        READY=1
        break
    fi
    sleep 1
done

if [ "$READY" -ne 1 ]; then
    cat "$DEMO_ROOT/server.log"
    exit 1
fi

echo ""
echo "===== ブラウザの接続 ====="
echo "他のlocalhost:8000のタブを閉じてください。"
echo "ブラウザのプライベートウィンドウを開き、"
echo "$BASE_URL/front.php にアクセスしてください。"
echo ""
read -r -p "タイトル画面が表示されたらEnterを押してください: "

USER_ID=$(php -r '
require "database/connection.php";
$users = getCommonPdo()->query(
    "SELECT id FROM users ORDER BY id"
)->fetchAll(PDO::FETCH_COLUMN);
if (count($users) !== 1) {
    fwrite(STDERR, "デモユーザー数: " . count($users) . PHP_EOL);
    exit(1);
}
echo $users[0];
')

php demo/seed.php "$USER_ID"

echo ""
echo "===== 発表用デモ環境 ====="
echo "サンプルデータの登録が完了しました。"
echo "タイトル画面の「はじめる」を押してください。"
echo ""
echo "タイトル: $BASE_URL/front.php"
echo "ToDo: $BASE_URL/todo/"
echo "行動提案: $BASE_URL/ai-suggest/"
echo "ホーム: $BASE_URL/home.php"
echo ""
echo "終了する場合は Control+C を押してください。"

wait "$SERVER_PID"
