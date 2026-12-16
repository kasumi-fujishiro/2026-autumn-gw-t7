<?php
declare(strict_types=1);

require_once __DIR__ . '/test_helper.php';
require_once __DIR__ . '/../lib/recommended_steps.php';

// テスト用の小さな提案データを作る（ダミーデータを書き換えてもテストが壊れないように）
function make_test_suggestion(int $task_id, array $steps): array
{
    return ['task_id' => $task_id, 'task_title' => "タスク{$task_id}", 'steps' => $steps];
}

function make_test_step(int $step_id, int $minutes, string $type, string $status, ?int $remaining_minutes = null): array
{
    $step = [
        'step_id' => $step_id, 'order' => 1, 'title' => "ステップ{$step_id}",
        'minutes' => $minutes, 'type' => $type, 'status' => $status, 'reason' => "理由{$step_id}",
    ];
    if ($remaining_minutes !== null) {
        $step['remaining_minutes'] = $remaining_minutes;
    }
    return $step;
}

function step_ids(array $recommended_steps): array
{
    return array_column($recommended_steps, 'step_id');
}

// テスト用データで選択ロジックを確認する。
$dummy_suggestions = require __DIR__ . '/../data/dummy_suggestions.php';
assert_same([102, 201, 301], step_ids(select_recommended_steps($dummy_suggestions, 15, 'all')), '15分・すべて：途中→短い順');
assert_same([102, 201], step_ids(select_recommended_steps($dummy_suggestions, 5, 'all')), '5分：5分以下だけ');
assert_same([], step_ids(select_recommended_steps($dummy_suggestions, 3, 'all')), '3分：収まる一歩がなければ空');
assert_same([102, 201], step_ids(select_recommended_steps($dummy_suggestions, 15, 'read')), '読むだけ：read だけ');
assert_same([301], step_ids(select_recommended_steps($dummy_suggestions, 15, 'active')), '操作・クイズ：quiz/write/choose だけ');

assert_same(
    [
        'task_id' => 1,
        'task_title' => 'AWS資格勉強',
        'step_id' => 102,
        'step_title' => '間違えた問題の解説を読む',
        'minutes' => 4,
        'type' => 'read',
        'reason' => '解いた直後に解説を読むと、間違えた理由を覚えているうちに理解できるため。',
        'status' => 'in_progress',
    ],
    select_recommended_steps($dummy_suggestions, 15, 'all')[0],
    '取り決めた項目で返り、途中のものは残り時間が minutes に入る'
);

// --- 入力の扱い ---
assert_same([102, 201, 301], step_ids(select_recommended_steps($dummy_suggestions, 0, 'all')), '0分は15分として扱う');
assert_same([102, 201, 301], step_ids(select_recommended_steps($dummy_suggestions, 121, 'all')), '121分は15分として扱う');
assert_same([102, 201, 301], step_ids(select_recommended_steps($dummy_suggestions, 120, 'all')), '120分は受け付ける');
assert_same([102, 201, 301], step_ids(select_recommended_steps($dummy_suggestions, 15, 'abc')), '知らないスタイルは「すべて」として扱う');

// --- 次の一歩の選び方 ---
$all_completed = [make_test_suggestion(1, [make_test_step(11, 5, 'read', 'completed')])];
assert_same([], step_ids(select_recommended_steps($all_completed, 15, 'all')), '全部終わったタスクは出さない');

$first_step_too_long = [make_test_suggestion(1, [
    make_test_step(11, 30, 'read', 'new'),
    make_test_step(12, 5, 'read', 'new'),
])];
assert_same([], step_ids(select_recommended_steps($first_step_too_long, 15, 'all')), '次の一歩が収まらなくても後ろに飛ばさない');

$in_progress_is_longer = [
    make_test_suggestion(1, [make_test_step(11, 5, 'read', 'new')]),
    make_test_suggestion(2, [make_test_step(21, 20, 'quiz', 'in_progress', 10)]),
];
assert_same([21, 11], step_ids(select_recommended_steps($in_progress_is_longer, 15, 'all')), '途中のものは長くても先頭');

// --- 残り時間が分からないとき（DB設計：in_progress で remaining_minutes が NULL なら minutes を使う） ---
$in_progress_without_remaining = [make_test_suggestion(1, [make_test_step(11, 10, 'read', 'in_progress')])];
assert_same([10], array_column(select_recommended_steps($in_progress_without_remaining, 15, 'all'), 'minutes'), '残り時間が未設定なら予定の分数を使う');

$step_with_null_remaining = make_test_step(11, 10, 'read', 'in_progress');
$step_with_null_remaining['remaining_minutes'] = null;
$in_progress_with_null_remaining = [make_test_suggestion(1, [$step_with_null_remaining])];
assert_same([10], array_column(select_recommended_steps($in_progress_with_null_remaining, 15, 'all'), 'minutes'), '残り時間が NULL なら予定の分数を使う');

finish_tests();
