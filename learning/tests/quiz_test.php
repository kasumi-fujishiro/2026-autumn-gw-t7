<?php
declare(strict_types=1);

require_once __DIR__ . '/../../ai-suggest/tests/test_helper.php';
require_once __DIR__ . '/../lib/quiz.php';

assert_same(19, normalize_learning_minutes('19'), '範囲内の値はそのまま使う');
assert_same(15, normalize_learning_minutes(null), '未指定なら15分');
assert_same(15, normalize_learning_minutes('0'), '下限未満は15分');
assert_same(15, normalize_learning_minutes('121'), '上限超えは15分');
assert_same(15, normalize_learning_minutes('abc'), '数字でなければ15分');

assert_same(3, question_count_for_minutes(5), '5分は3問');
assert_same(8, question_count_for_minutes(6), '6分は8問');
assert_same(8, question_count_for_minutes(15), '15分は8問');
assert_same(12, question_count_for_minutes(16), '16分は12問');

$questions = require __DIR__ . '/../data/dummy_quiz.php';
assert_same(12, count($questions), '最大の出題数ぶんの問題がある');
$invalid_questions = array_filter($questions, fn (array $question): bool => !isset($question['choices'][$question['answer']]));
assert_same([], $invalid_questions, 'すべての正解が選択肢の中にある');

assert_same([0, 1], parse_answers('01', $questions), '回答を配列にする');
assert_same([], parse_answers(null, $questions), '未指定なら空');
assert_same([], parse_answers('09', $questions), '存在しない選択肢があれば空');
assert_same([], parse_answers('a', $questions), '数字でなければ空');
assert_same([], parse_answers('00', array_slice($questions, 0, 1)), '問題数より長ければ空');
assert_same([], parse_answers(['0'], $questions), '配列が渡されたら空');

assert_same(1, count_correct_answers([0, 0], $questions), '正解数を数える');
assert_same(0, count_correct_answers([], $questions), '回答がなければ0');

finish_tests();
