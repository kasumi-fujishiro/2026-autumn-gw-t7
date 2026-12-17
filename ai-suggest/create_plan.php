<?php
declare(strict_types=1);

// 「AIで計画を作る」「計画を作り直す」ボタンの送り先。画面は出さず、終わったら別の画面へ移す。

require_once __DIR__ . '/../common/user.php';
require_once __DIR__ . '/lib/free_time.php';
require_once __DIR__ . '/lib/csrf.php';
require_once __DIR__ . '/lib/plan_creation.php';

const HTTP_STATUS_SEE_OTHER = 303;
const HTTP_STATUS_BAD_REQUEST = 400;
const HTTP_STATUS_FORBIDDEN = 403;
const HTTP_STATUS_METHOD_NOT_ALLOWED = 405;
const HTTP_STATUS_INTERNAL_SERVER_ERROR = 500;
// 失敗したときの戻り先。フォームの値をそのまま URL に使わず、決まった画面だけにする
const PLAN_RETURN_PAGES = ['index' => 'index.php', 'suggest' => 'suggest.php'];

// データを作る操作なので、URL を開いただけ（GET）では動かさない
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(HTTP_STATUS_METHOD_NOT_ALLOWED);
    header('Allow: POST');
    exit('この操作はボタンから行ってください。');
}

try {
    // user_id はフォームから受け取らず、セッションから取る
    $user_id = getCurrentUserId();
} catch (RuntimeException $exception) {
    http_response_code(HTTP_STATUS_INTERNAL_SERVER_ERROR);
    exit('計画を作れませんでした。');
}

$submitted_token = $_POST['csrf_token'] ?? '';
if (!is_string($submitted_token) || !is_valid_ai_suggest_csrf_token($submitted_token)) {
    http_response_code(HTTP_STATUS_FORBIDDEN);
    exit('画面を開き直してから、もう一度お試しください。');
}

$task_id = filter_var($_POST['task_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($task_id === false) {
    http_response_code(HTTP_STATUS_BAD_REQUEST);
    exit('タスクの指定が正しくありません。');
}
$free_time_minutes = normalize_free_time_minutes($_POST['time'] ?? null);
$return_to = $_POST['return_to'] ?? '';
$return_page = is_string($return_to) && isset(PLAN_RETURN_PAGES[$return_to])
    ? PLAN_RETURN_PAGES[$return_to]
    : PLAN_RETURN_PAGES['index'];

// Gemini の返事を待つ間（最大60秒）、同じ人の他の画面がセッション待ちで止まらないよう先に閉じる
session_write_close();

try {
    $creation_result = create_plan_for_task(getCommonPdo(), $user_id, $task_id);
} catch (RuntimeException | InvalidArgumentException | PDOException $exception) {
    $creation_result = ['ok' => false, 'error' => '計画の保存に失敗しました'];
}

if ($creation_result['ok'] === true) {
    $next_url = 'suggest.php?' . http_build_query(['task_id' => $task_id, 'time' => $free_time_minutes]);
} else {
    // 理由は画面に出さずログにだけ残す。タスクの中身や APIキーは書かない（AGENTS.md 4章）
    error_log('④ 計画の作成に失敗しました: ' . $creation_result['error']);
    $next_url = $return_page . '?' . http_build_query(
        ['task_id' => $task_id, 'time' => $free_time_minutes, 'plan_error' => 1]
    );
}

header('Location: ' . $next_url, true, HTTP_STATUS_SEE_OTHER);
