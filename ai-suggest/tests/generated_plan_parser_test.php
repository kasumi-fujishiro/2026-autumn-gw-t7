<?php
declare(strict_types=1);

require_once __DIR__ . '/test_helper.php';
require_once __DIR__ . '/../lib/generated_plan_parser.php';

// テスト用の返答を作る。$step_overrides で1つ目のステップの値だけを差し替えられる
function make_test_response(array $step_overrides = [], array $plan_overrides = []): string
{
    $first_step = array_merge(
        ['title' => '類似事例3件の要約を読む', 'minutes' => 5, 'type' => 'read', 'reason' => '方向性を決めやすいため。'],
        $step_overrides
    );
    $plan = array_merge(
        ['direction' => 'まず目的と構成を固めます。', 'steps' => [$first_step, ['title' => '目的を3行で書く', 'minutes' => 10, 'type' => 'write', 'reason' => '迷いにくくなるため。']]],
        $plan_overrides
    );
    return json_encode($plan, JSON_UNESCAPED_UNICODE);
}

function make_test_steps(int $count): array
{
    return array_fill(0, $count, ['title' => '読む', 'minutes' => 5, 'type' => 'read', 'reason' => '理由']);
}

// --- 正しい返答 ---
$result = parse_generated_plan(make_test_response());
assert_same(true, $result['ok'], '正しい返答は ok');
assert_same('まず目的と構成を固めます。', $result['plan']['direction'], 'direction を取り出せる');
assert_same(
    ['order' => 1, 'title' => '類似事例3件の要約を読む', 'minutes' => 5, 'type' => 'read', 'reason' => '方向性を決めやすいため。', 'status' => 'new'],
    $result['plan']['steps'][0],
    'ステップに order と status=new が付く'
);
assert_same(2, $result['plan']['steps'][1]['order'], 'order は1から順に振る');

$fenced_response = "```json\n" . make_test_response() . "\n```";
assert_same(true, parse_generated_plan($fenced_response)['ok'], '```json の囲みがあっても読める');

$with_extra_key = parse_generated_plan(make_test_response(['url' => 'https://example.com']));
assert_same(false, array_key_exists('url', $with_extra_key['plan']['steps'][0]), '決めていない項目は取り込まない');

$with_spaces = parse_generated_plan(make_test_response(['title' => '  読む  ']));
assert_same('読む', $with_spaces['plan']['steps'][0]['title'], '前後の空白は取り除く');

assert_same(true, parse_generated_plan(make_test_response([], ['steps' => make_test_steps(8)]))['ok'], 'ステップ8個は受け付ける');
assert_same(true, parse_generated_plan(make_test_response(['minutes' => 120]))['ok'], '120分は受け付ける');

// --- 壊れた返答 ---
assert_same(false, parse_generated_plan('すみません、分かりません')['ok'], 'JSONでなければ失敗');
assert_same(false, parse_generated_plan('"文字列だけ"')['ok'], 'オブジェクトでなければ失敗');
assert_same(false, parse_generated_plan(make_test_response([], ['direction' => '  ']))['ok'], 'direction が空なら失敗');
assert_same(false, parse_generated_plan(make_test_response([], ['direction' => str_repeat('あ', 301)]))['ok'], 'direction が長すぎれば失敗');
assert_same(false, parse_generated_plan(make_test_response([], ['steps' => []]))['ok'], 'ステップ0個なら失敗');
assert_same(false, parse_generated_plan(make_test_response([], ['steps' => make_test_steps(9)]))['ok'], 'ステップ9個なら失敗');
assert_same(false, parse_generated_plan(make_test_response([], ['steps' => ['a' => make_test_steps(1)[0]]]))['ok'], 'steps が連想配列なら失敗');
assert_same(false, parse_generated_plan(make_test_response(['minutes' => 0]))['ok'], '0分なら失敗');
assert_same(false, parse_generated_plan(make_test_response(['minutes' => 121]))['ok'], '121分なら失敗');
assert_same(false, parse_generated_plan(make_test_response(['minutes' => '5']))['ok'], '分数が文字列なら失敗');
assert_same(false, parse_generated_plan(make_test_response(['minutes' => 5.5]))['ok'], '分数が小数なら失敗');
assert_same(false, parse_generated_plan(make_test_response(['type' => 'watch']))['ok'], '知らない type なら失敗');
assert_same(false, parse_generated_plan(make_test_response(['title' => '']))['ok'], 'title が空なら失敗');
assert_same(false, parse_generated_plan(make_test_response(['title' => str_repeat('あ', 101)]))['ok'], 'title が長すぎれば失敗');
assert_same(false, parse_generated_plan(make_test_response(['reason' => null]))['ok'], 'reason がなければ失敗');

assert_same(
    ['ok' => false, 'error' => '1番目のステップの type が不明です'],
    parse_generated_plan(make_test_response(['type' => 'watch'])),
    '失敗の理由が分かる'
);

finish_tests();