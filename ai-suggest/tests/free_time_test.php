<?php
declare(strict_types=1);

require_once __DIR__ . '/test_helper.php';
require_once __DIR__ . '/../lib/free_time.php';

// --- normalize_free_time_minutes ---
assert_same(30, normalize_free_time_minutes('30'), '選択肢の値はそのまま使う');
assert_same(45, normalize_free_time_minutes('45'), '最大の選択肢もそのまま使う');
assert_same(15, normalize_free_time_minutes('abc'), '数字でなければ15分');
assert_same(15, normalize_free_time_minutes(null), '未指定なら15分');
assert_same(15, normalize_free_time_minutes('20'), '選択肢以外の数字は15分');

// --- select_steps_within_free_time ---
$sample_steps = [
    ['order' => 1, 'title' => 'ステップ1', 'minutes' => 5],
    ['order' => 2, 'title' => 'ステップ2', 'minutes' => 10],
    ['order' => 3, 'title' => 'ステップ3', 'minutes' => 20],
];
assert_same(array_slice($sample_steps, 0, 2), select_steps_within_free_time($sample_steps, 15), '合計がぴったり収まるところまで返す');
assert_same(array_slice($sample_steps, 0, 1), select_steps_within_free_time($sample_steps, 5), '最初の1つだけ収まる');
assert_same([], select_steps_within_free_time($sample_steps, 3), '1つも収まらなければ空');
assert_same($sample_steps, select_steps_within_free_time($sample_steps, 45), '全部収まれば全部返す');
assert_same([], select_steps_within_free_time([], 15), 'ステップがなければ空');

finish_tests();