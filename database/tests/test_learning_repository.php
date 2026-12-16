<?php
declare(strict_types=1);

require_once __DIR__ . '/../../common/tests/test_helpers.php';
require_once __DIR__ . '/../../common/user.php';
require_once __DIR__ . '/../repositories/learning.php';
require_once __DIR__ . '/../../learning/lib/quiz.php';

commonTestCreateEnvironment();

$pdo = getCommonPdo();
$now = time();
$userA = createCommonUser($pdo, $now);
$userB = createCommonUser($pdo, $now);

function learningTestCreateStep(
    PDO $pdo,
    int $userId,
    int $now
): array {
    $stmt = $pdo->prepare(
        'INSERT INTO tasks (
            user_id, title, created_at, updated_at
         ) VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([$userId, '学習タスク', $now, $now]);
    $taskId = (int) $pdo->lastInsertId();

    $stmt = $pdo->prepare(
        'INSERT INTO task_plans (
            task_id, direction, created_at
         ) VALUES (?, ?, ?)'
    );
    $stmt->execute([$taskId, '基礎学習', $now]);
    $planId = (int) $pdo->lastInsertId();

    $stmt = $pdo->prepare(
        'INSERT INTO task_steps (
            plan_id, title, step_order, minutes,
            type, created_at, updated_at
         ) VALUES (?, ?, 1, 10, ?, ?, ?)'
    );
    $stmt->execute([
        $planId, '確認問題', 'quiz', $now, $now
    ]);

    return [$taskId, (int) $pdo->lastInsertId()];
}

function learningTestReject(callable $action): bool
{
    try {
        $action();
    } catch (InvalidArgumentException $exception) {
        return true;
    }

    return false;
}

[$taskA, $stepA] = learningTestCreateStep($pdo, $userA, $now);
[$taskB, $stepB] = learningTestCreateStep($pdo, $userB, $now);

$questions = [
    [
        'question' => '1 + 1 は？',
        'choices' => ['1', '2', '3'],
        'answer' => 1,
    ],
    [
        'question' => '2 + 2 は？',
        'choices' => ['3', '4', '5'],
        'answer' => 1,
    ],
];

$content = json_encode(
    $questions,
    JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
);

commonTestCheck('初期状態では個人教材が存在しない',
    learningGetStepContents($pdo, $userA, $stepA) === []);

commonTestCheck('初期状態では共通教材が存在しない',
    learningGetSharedContents($pdo, $userA) === []);

commonTestCheck('初期状態では学習履歴が存在しない',
    learningGetHistory($pdo, $userA) === []);

$contentA = learningSaveContent(
    $pdo, $userA, $stepA, '数学クイズ', 'quiz', $content, $now
);

commonTestCheck('本人のステップに教材を保存できる',
    is_int($contentA) && $contentA > 0);

$saved = learningGetContent($pdo, $userA, $contentA);

commonTestCheck('保存した教材を取得できる',
    $saved['title'] === '数学クイズ');

commonTestCheck('教材本文を変更せず保持する',
    $saved['content'] === $content);

commonTestCheck('教材種別を保持する',
    $saved['content_type'] === 'quiz');

commonTestCheck('他人の教材を取得できない',
    learningGetContent($pdo, $userB, $contentA) === null);

commonTestCheck('他人のステップに教材を保存できない',
    learningSaveContent(
        $pdo, $userA, $stepB, '教材', 'quiz', $content, $now
    ) === null);

commonTestCheck('存在しないステップに保存できない',
    learningSaveContent(
        $pdo, $userA, PHP_INT_MAX, '教材', 'quiz', $content, $now
    ) === null);

commonTestCheck('他人のステップの教材一覧を取得できない',
    learningGetStepContents($pdo, $userB, $stepA) === []);

$contentA2 = learningSaveContent(
    $pdo, $userA, $stepA, '追加教材', 'quiz', $content, $now
);

commonTestCheck('同一日時の教材をIDの降順で取得する',
    array_column(
        learningGetStepContents($pdo, $userA, $stepA), 'id'
    ) === [$contentA2, $contentA]);

$shared = learningSaveSharedContent(
    $pdo, '共通クイズ', 'quiz', $content, $now
);

commonTestCheck('共通教材を登録できる',
    $shared > 0);

commonTestCheck('ユーザーAが共通教材を利用できる',
    learningGetContent($pdo, $userA, $shared) !== null);

commonTestCheck('ユーザーBも共通教材を利用できる',
    learningGetContent($pdo, $userB, $shared) !== null);

commonTestCheck('存在しないユーザーは共通教材を取得できない',
    learningGetContent($pdo, PHP_INT_MAX, $shared) === null);

commonTestCheck('共通教材一覧に個人教材が混ざらない',
    array_column(
        learningGetSharedContents($pdo, $userA), 'id'
    ) === [$shared]);

commonTestCheck('空の教材名を拒否する',
    learningTestReject(fn() => learningSaveSharedContent(
        $pdo, '', 'quiz', $content, $now
    )));

commonTestCheck('空の教材本文を拒否する',
    learningTestReject(fn() => learningSaveSharedContent(
        $pdo, '教材', 'quiz', ' ', $now
    )));

commonTestCheck('長すぎる教材名を拒否する',
    learningTestReject(fn() => learningSaveSharedContent(
        $pdo, str_repeat('あ', 201), 'quiz', $content, $now
    )));

commonTestCheck('容量上限を超える教材を拒否する',
    learningTestReject(fn() => learningSaveSharedContent(
        $pdo, '教材', 'quiz',
        str_repeat('a', LEARNING_DB_MAX_CONTENT_BYTES + 1), $now
    )));

commonTestCheck('不正な開始日時を拒否する',
    learningTestReject(fn() => learningStart(
        $pdo, $userA, $contentA, 0
    )));

$historyA = learningStart($pdo, $userA, $contentA, $now);

commonTestCheck('本人の学習開始を記録できる',
    is_int($historyA) && $historyA > 0);

$entry = learningGetHistoryEntry($pdo, $userA, $historyA);

commonTestCheck('開始時点では終了日時がNULL',
    $entry['completed_at'] === null);

commonTestCheck('開始時点では経過時間がNULL',
    $entry['elapsed_seconds'] === null);

commonTestCheck('開始時点では結果がNULL',
    $entry['result'] === null);

commonTestCheck('他人の教材で学習を開始できない',
    learningStart($pdo, $userB, $contentA, $now) === null);

commonTestCheck('他人の学習履歴を取得できない',
    learningGetHistoryEntry($pdo, $userB, $historyA) === null);

commonTestCheck('他人の学習履歴を終了できない',
    !learningComplete(
        $pdo, $userB, $historyA, null, $now + 60
    ));

commonTestCheck('開始前の日時で終了できない',
    !learningComplete(
        $pdo, $userA, $historyA, null, $now - 1
    ));

$decoded = json_decode(
    $saved['content'], true, 512, JSON_THROW_ON_ERROR
);
$answers = parse_answers('11', $decoded);
$correct = count_correct_answers($answers, $decoded);

commonTestCheck('既存クイズ処理で教材を利用できる',
    $correct === 2);

$result = json_encode([
    'correct' => $correct,
    'total' => count($decoded),
], JSON_THROW_ON_ERROR);

commonTestCheck('学習終了を記録できる',
    learningComplete(
        $pdo, $userA, $historyA, $result, $now + 60
    ));

$entry = learningGetHistoryEntry($pdo, $userA, $historyA);

commonTestCheck('学習結果を保持する',
    $entry['result'] === $result);

commonTestCheck('経過秒数を開始日時から計算する',
    $entry['elapsed_seconds'] === 60);

commonTestCheck('終了日時を保持する',
    $entry['completed_at'] === $now + 60);

commonTestCheck('同じ学習履歴を二重終了できない',
    !learningComplete(
        $pdo, $userA, $historyA, '上書き', $now + 90
    ));

commonTestCheck('二重終了で結果が変更されない',
    learningGetHistoryEntry(
        $pdo, $userA, $historyA
    )['result'] === $result);

$sharedA = learningStart($pdo, $userA, $shared, $now + 1);
$sharedB = learningStart($pdo, $userB, $shared, $now + 1);

commonTestCheck('共通教材の学習履歴を個別に作成できる',
    $sharedA !== null
    && $sharedB !== null
    && $sharedA !== $sharedB);

commonTestCheck('共通教材でも他人の履歴は取得できない',
    learningGetHistoryEntry($pdo, $userA, $sharedB) === null);

commonTestCheck('履歴一覧に他人の履歴が混ざらない',
    array_column(
        learningGetHistory($pdo, $userA), 'id'
    ) === [$sharedA, $historyA]);

commonTestCheck('履歴の取得件数を制限できる',
    count(learningGetHistory($pdo, $userA, 1)) === 1);

commonTestCheck('不正な履歴取得件数を拒否する',
    learningTestReject(fn() => learningGetHistory(
        $pdo, $userA, 101
    )));

$unfinished = learningStart($pdo, $userA, $contentA, $now);

$stmt = $pdo->prepare(
    'SELECT status FROM task_steps WHERE id = ?'
);
$stmt->execute([$stepA]);

commonTestCheck('学習終了でステップ状態を変更しない',
    $stmt->fetchColumn() === 'new');

commonTestCheck('進捗履歴を無断で追加しない',
    (int) $pdo->query(
        'SELECT COUNT(*) FROM progress_history'
    )->fetchColumn() === 0);

$stmt = $pdo->prepare(
    'UPDATE tasks SET deleted_at = ? WHERE id = ?'
);
$stmt->execute([$now + 120, $taskA]);

commonTestCheck('削除済みタスクの教材を取得できない',
    learningGetContent($pdo, $userA, $contentA) === null);

commonTestCheck('削除済みタスクの教材一覧を取得できない',
    learningGetStepContents($pdo, $userA, $stepA) === []);

commonTestCheck('削除済みタスクに教材を追加できない',
    learningSaveContent(
        $pdo, $userA, $stepA, '教材', 'quiz', $content, $now
    ) === null);

commonTestCheck('削除済みタスクの学習を開始できない',
    learningStart($pdo, $userA, $contentA, $now) === null);

commonTestCheck('削除済みタスクの学習を終了できない',
    !learningComplete(
        $pdo, $userA, $unfinished, null, $now + 180
    ));

commonTestCheck('削除済みタスクの個別履歴を非表示にする',
    learningGetHistoryEntry($pdo, $userA, $historyA) === null);

commonTestCheck('削除後も共通教材の履歴を取得できる',
    array_column(
        learningGetHistory($pdo, $userA), 'id'
    ) === [$sharedA]);

commonTestCheck('論理削除後も学習履歴自体を保持する',
    (int) $pdo->query(
        'SELECT COUNT(*) FROM learning_history'
    )->fetchColumn() === 4);

commonTestCheck('外部キー制約に違反していない',
    $pdo->query('PRAGMA foreign_key_check')->fetchAll() === []);

commonTestCheck('DBの整合性を維持する',
    $pdo->query('PRAGMA integrity_check')->fetchColumn() === 'ok');

commonTestFinish();
