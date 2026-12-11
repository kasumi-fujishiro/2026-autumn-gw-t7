<?php
declare(strict_types=1);

require_once __DIR__ . '/test_helper.php';
require_once __DIR__ . '/../lib/step_generation_prompt.php';

$prompt = build_step_generation_prompt('AWS資格勉強', 'SAAに合格したい', new DateTimeImmutable('2026-12-20'), 'VPCの出題が多い');
assert_same(true, str_contains($prompt, 'タスク名：AWS資格勉強'), 'タスク名が入る');
assert_same(true, str_contains($prompt, 'メモ：SAAに合格したい'), 'メモが入る');
assert_same(true, str_contains($prompt, '締切：2026-12-20'), '締切が日付で入る');
assert_same(true, str_contains($prompt, '事前に集めた情報：VPCの出題が多い'), '③の収集結果が入る');
assert_same(true, str_contains($prompt, '1〜8 個'), 'ステップ数の上限が検証側と同じ');
assert_same(true, str_contains($prompt, 'read / quiz / write / choose'), 'type の候補が検証側と同じ');

$empty_prompt = build_step_generation_prompt('旅行', '', null);
assert_same(true, str_contains($empty_prompt, '締切：未設定'), '締切がなければ「未設定」');
assert_same(true, str_contains($empty_prompt, 'メモ：なし'), 'メモが空なら「なし」');
assert_same(true, str_contains($empty_prompt, '事前に集めた情報：なし'), '収集結果がなければ「なし」');

finish_tests();