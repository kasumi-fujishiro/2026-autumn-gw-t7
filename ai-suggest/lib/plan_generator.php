<?php
declare(strict_types=1);

// タスクから「今後の方針」と「ステップ」の計画を Gemini で作る。
// 指示文は step_generation_prompt.php、返答の検証は generated_plan_parser.php を使う。

require_once __DIR__ . '/step_generation_prompt.php';
// .env の読み込みは③と同じ処理を使い、コピーしない
require_once __DIR__ . '/../../project/lib/env.php';

// APIキーはチーム共通で、リポジトリ直下の .env に置く
const ROOT_ENV_FILE_PATH = __DIR__ . '/../../.env';
// ③（project/lib/gemini.php）と同じ初期値にする
const GEMINI_DEFAULT_MODEL = 'gemini-3.7-flash';
// モデル名は URL に入るため、英小文字・数字・「.」「-」以外は受け付けない
const GEMINI_MODEL_NAME_PATTERN = '/\A[a-z0-9.\-]+\z/';
const GEMINI_API_URL_FORMAT = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';
const GEMINI_TIMEOUT_SECONDS = 60;
const HTTP_STATUS_OK = 200;

/**
 * 成功：['ok' => true, 'plan' => ['direction' => ..., 'steps' => [...]]]
 * 失敗：['ok' => false, 'error' => 理由]
 * $request_gemini は、テストで本物の Gemini を呼ばずに済むよう差し替えるためのもの。
 */
function generate_plan(
    string $task_title,
    string $task_memo,
    ?DateTimeImmutable $deadline,
    string $collected_info_summary = '',
    ?callable $request_gemini = null
): array {
    $request_gemini ??= 'request_gemini_with_env_settings';
    $prompt = build_step_generation_prompt($task_title, $task_memo, $deadline, $collected_info_summary);

    $gemini_response = $request_gemini($prompt);
    if ($gemini_response['ok'] !== true) {
        return $gemini_response;
    }
    return parse_generated_plan($gemini_response['text']);
}

/**
 * ルートの .env から設定を読み、確かめてから Gemini を呼ぶ。
 */
function request_gemini_with_env_settings(string $prompt): array
{
    loadEnv(ROOT_ENV_FILE_PATH);
    $settings = read_gemini_settings(getenv('GEMINI_API_KEY'), getenv('GEMINI_MODEL'));
    if ($settings['ok'] !== true) {
        return $settings;
    }
    return request_gemini_json($prompt, $settings['api_key'], $settings['model']);
}

/**
 * 未設定のまま Gemini を呼ばないよう、先に設定を確かめる（AGENTS.md 6章）。
 * getenv() は未設定だと false を返すため、false も受け取る。
 */
function read_gemini_settings(string|false $raw_api_key, string|false $raw_model): array
{
    $api_key = $raw_api_key === false ? '' : trim($raw_api_key);
    if ($api_key === '') {
        return ['ok' => false, 'error' => 'GEMINI_API_KEY が設定されていません（リポジトリ直下の .env を確認してください）'];
    }

    $model = $raw_model === false || trim($raw_model) === '' ? GEMINI_DEFAULT_MODEL : trim($raw_model);
    if (preg_match(GEMINI_MODEL_NAME_PATTERN, $model) !== 1) {
        return ['ok' => false, 'error' => 'GEMINI_MODEL の形式が正しくありません'];
    }
    return ['ok' => true, 'api_key' => $api_key, 'model' => $model];
}

/**
 * Gemini に指示文を送り、返答の文字列を受け取る。
 * APIキーは URL ではなくヘッダーで送る（URL はログなどに残りやすいため）。
 */
function request_gemini_json(string $prompt, string $api_key, string $model): array
{
    $request_body = [
        'contents' => [['parts' => [['text' => $prompt]]]],
        // 説明文などを付けず JSON だけを返してもらい、検証で弾かれにくくする
        'generationConfig' => ['responseMimeType' => 'application/json'],
    ];

    $curl = curl_init(sprintf(GEMINI_API_URL_FORMAT, $model));
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            "x-goog-api-key: {$api_key}",
        ],
        CURLOPT_POSTFIELDS => json_encode($request_body, JSON_UNESCAPED_UNICODE),
        CURLOPT_TIMEOUT => GEMINI_TIMEOUT_SECONDS,
    ]);
    $response_body = curl_exec($curl);
    $status_code = curl_getinfo($curl, CURLINFO_HTTP_CODE);

    if ($response_body === false || $status_code !== HTTP_STATUS_OK) {
        // APIキー・指示文・タスクの内容はログに出さず、ステータス番号だけを残す（AGENTS.md 4章）
        error_log("Gemini API の呼び出しに失敗しました (HTTP {$status_code})");
        return ['ok' => false, 'error' => "Gemini の呼び出しに失敗しました (HTTP {$status_code})"];
    }

    $decoded_response = json_decode($response_body, true);
    $response_text = $decoded_response['candidates'][0]['content']['parts'][0]['text'] ?? '';
    if (!is_string($response_text) || $response_text === '') {
        return ['ok' => false, 'error' => 'Gemini の返答が空でした'];
    }
    return ['ok' => true, 'text' => $response_text];
}