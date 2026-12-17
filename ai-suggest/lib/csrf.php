<?php
declare(strict_types=1);

// ④のフォーム用の CSRF 対策。②の todo_csrf_token とぶつからないよう、セッションのキー名を分ける。
// セッションは getCurrentUserId() が始めるので、それより後に呼ぶ。

const AI_SUGGEST_CSRF_SESSION_KEY = 'ai_suggest_csrf_token';
const AI_SUGGEST_CSRF_TOKEN_BYTES = 32;

function get_ai_suggest_csrf_token(): string
{
    if (!isset($_SESSION[AI_SUGGEST_CSRF_SESSION_KEY])) {
        $_SESSION[AI_SUGGEST_CSRF_SESSION_KEY] = bin2hex(random_bytes(AI_SUGGEST_CSRF_TOKEN_BYTES));
    }
    return $_SESSION[AI_SUGGEST_CSRF_SESSION_KEY];
}

function is_valid_ai_suggest_csrf_token(string $submitted_token): bool
{
    $expected_token = $_SESSION[AI_SUGGEST_CSRF_SESSION_KEY] ?? '';
    // 比べる時間から正しいトークンを推測されないよう、hash_equals を使う
    return $expected_token !== '' && hash_equals($expected_token, $submitted_token);
}
