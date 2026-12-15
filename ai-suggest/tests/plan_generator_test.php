<?php
declare(strict_types=1);

require_once __DIR__ . '/test_helper.php';
require_once __DIR__ . '/../lib/plan_generator.php';

// --- 設定の確認 ---
assert_same(false, read_gemini_settings(false, false)['ok'], 'APIキーが未設定なら失敗');
assert_same(false, read_gemini_settings('  ', false)['ok'], 'APIキーが空白だけなら失敗');
assert_same(
    ['ok' => true, 'api_key' => 'test-key', 'model' => GEMINI_DEFAULT_MODEL],
    read_gemini_settings('test-key', false),
    'モデルが未設定なら初期値を使う'
);
assert_same('gemini-2.5-pro', read_gemini_settings('test-key', 'gemini-2.5-pro')['model'], '指定したモデルを使う');
assert_same(false, read_gemini_settings('test-key', 'gemini/../other')['ok'], 'おかしなモデル名なら失敗');

// --- 計画づくり（本物の Gemini の代わりに、決まった返答を返す関数を渡す） ---
$valid_response_text = json_encode([
    'direction' => 'まず苦手分野を潰します。',
    'steps' => [['title' => 'ミニテストを解く', 'minutes' => 5, 'type' => 'quiz', 'reason' => '弱点が分かるため。']],
], JSON_UNESCAPED_UNICODE);

$sent_prompt = '';
$fake_gemini = function (string $prompt) use (&$sent_prompt, $valid_response_text): array {
    $sent_prompt = $prompt;
    return ['ok' => true, 'text' => $valid_response_text];
};
$result = generate_plan('AWS資格勉強', 'SAAに合格したい', new DateTimeImmutable('2026-12-20'), '', $fake_gemini);
assert_same(true, $result['ok'], '正しい返答なら計画が返る');
assert_same('ミニテストを解く', $result['plan']['steps'][0]['title'], 'ステップを取り出せる');
assert_same(true, str_contains($sent_prompt, 'タスク名：AWS資格勉強'), 'タスク名が指示文に入って送られる');

$failing_gemini = fn (string $prompt): array => ['ok' => false, 'error' => 'Gemini の呼び出しに失敗しました (HTTP 500)'];
assert_same(
    ['ok' => false, 'error' => 'Gemini の呼び出しに失敗しました (HTTP 500)'],
    generate_plan('旅行', '', null, '', $failing_gemini),
    'Gemini のエラーはそのまま返す'
);

$broken_gemini = fn (string $prompt): array => ['ok' => true, 'text' => 'すみません、分かりません'];
assert_same(false, generate_plan('旅行', '', null, '', $broken_gemini)['ok'], '返答が壊れていれば失敗');

finish_tests();