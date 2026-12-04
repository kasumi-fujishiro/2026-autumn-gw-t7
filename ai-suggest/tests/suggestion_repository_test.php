<?php
declare(strict_types=1);

require_once __DIR__ . '/test_helper.php';
require_once __DIR__ . '/../lib/suggestion_repository.php';

$all_suggestions = find_all_suggestions();
assert_same(true, count($all_suggestions) > 0, 'ダミーの提案が1件以上ある');
assert_same(count($all_suggestions), count(find_all_suggestions()), '2回呼んでも同じ件数が返る');
assert_same(2, find_suggestion_by_task_id(2)['task_id'], 'IDで提案を1件取れる');
assert_same(null, find_suggestion_by_task_id(999), '存在しないIDならnull');

finish_tests();