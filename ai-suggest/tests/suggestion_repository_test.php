<?php
declare(strict_types=1);

require_once __DIR__ . '/../../common/tests/test_helpers.php';
require_once __DIR__ . '/../../common/user.php';
require_once __DIR__ . '/../lib/suggestion_repository.php';
require_once __DIR__ . '/../lib/recommended_steps.php';

commonTestCreateEnvironment();

$pdo = getCommonPdo();
$now = time();

$userA = createCommonUser($pdo, $now);
$userB = createCommonUser($pdo, $now);

function createSuggestionTestTask(
    PDO $pdo,
    int $userId,
    string $title,
    int $now,
    ?int $deadline = null,
    string $status = 'pending'
): int {
    $stmt = $pdo->prepare(
        'INSERT INTO tasks (
            user_id, title, deadline, status,
            created_at, updated_at
        ) VALUES (?, ?, ?, ?, ?, ?)'
    );

    $stmt->execute([
        $userId, $title, $deadline,
        $status, $now, $now
    ]);

    return (int) $pdo->lastInsertId();
}

$deadline = (new DateTimeImmutable(
    '2026-12-20 00:00:00',
    new DateTimeZone('Asia/Tokyo')
))->getTimestamp();

$taskA = createSuggestionTestTask(
    $pdo, $userA, '英語学習', $now, $deadline
);

$taskB = createSuggestionTestTask(
    $pdo, $userB, '数学学習', $now
);

$taskWithoutPlan = createSuggestionTestTask(
    $pdo, $userA, '計画未生成', $now
);

$taskCompleted = createSuggestionTestTask(
    $pdo, $userA, '完了済み', $now, null, 'completed'
);

$taskDeleted = createSuggestionTestTask(
    $pdo, $userA, '削除対象', $now
);

$plan = [
    'direction' => '基礎から復習する',
    'steps' => [
        [
            'title' => '単語帳を読む',
            'minutes' => 10,
            'type' => 'read',
            'reason' => '基礎を確認するため',
        ],
        [
            'title' => '確認問題を解く',
            'minutes' => 15,
            'type' => 'quiz',
            'reason' => '理解度を確認するため',
        ],
    ],
];

commonTestCheck(
    '計画未生成時の一覧は空',
    find_all_suggestions($userA) === []
);

commonTestCheck(
    '計画未生成時の詳細はnull',
    find_suggestion_by_task_id(
        $userA, $taskWithoutPlan
    ) === null
);

foreach ([
    [$userA, $taskA],
    [$userB, $taskB],
    [$userA, $taskCompleted],
    [$userA, $taskDeleted],
] as [$userId, $taskId]) {
    if (plannerSavePlan(
        $pdo, $userId, $taskId, $plan, $now
    ) === null) {
        throw new RuntimeException(
            'テスト用計画の保存に失敗しました。'
        );
    }
}

$stmt = $pdo->prepare(
    'UPDATE tasks SET deleted_at = ? WHERE id = ?'
);
$stmt->execute([$now, $taskDeleted]);

$list = find_all_suggestions($userA);

commonTestCheck(
    '本人の未完了タスクだけを一覧取得',
    array_column($list, 'task_id') === [$taskA]
);

commonTestCheck(
    '一覧のタスク名が正しい',
    ($list[0]['task_title'] ?? null) === '英語学習'
);

commonTestCheck(
    '一覧で締切を取得できる',
    ($list[0]['deadline'] ?? null) === $deadline
);

$detail = find_suggestion_by_task_id($userA, $taskA);

commonTestCheck(
    '本人の計画を詳細取得できる',
    ($detail['task_id'] ?? null) === $taskA
);

commonTestCheck(
    '詳細でステップを取得できる',
    count($detail['steps'] ?? []) === 2
);

commonTestCheck(
    '他人の計画を取得できない',
    find_suggestion_by_task_id($userA, $taskB) === null
);

commonTestCheck(
    '削除済みの計画を取得できない',
    find_suggestion_by_task_id(
        $userA, $taskDeleted
    ) === null
);

commonTestCheck(
    '存在しないタスクの詳細はnull',
    find_suggestion_by_task_id($userA, 999999) === null
);

$listB = find_all_suggestions($userB);

commonTestCheck(
    '別ユーザーの一覧も独立している',
    array_column($listB, 'task_id') === [$taskB]
);

commonTestCheck(
    '締切未設定を取得できる',
    isset($listB[0])
    && array_key_exists('deadline', $listB[0])
    && $listB[0]['deadline'] === null
);

commonTestCheck(
    '締切を日本時間で表示できる',
    format_suggestion_deadline(
        $deadline, 'n/j'
    ) === '12/20'
);

commonTestCheck(
    '締切未設定を表示できる',
    format_suggestion_deadline(
        null, 'n/j'
    ) === '未設定'
);

$recommended = find_recommended_steps(
    $userA, 15, 'all'
);

commonTestCheck(
    'おすすめは本人のタスクだけを返す',
    array_column(
        $recommended, 'task_id'
    ) === [$taskA]
);

commonTestCheck(
    '空き時間に収まるステップを返す',
    ($recommended[0]['minutes'] ?? null) === 10
);

commonTestCheck(
    '空き時間不足の場合は空を返す',
    find_recommended_steps(
        $userA, 5, 'all'
    ) === []
);

commonTestCheck(
    '乗車スタイルによる絞り込みを維持',
    find_recommended_steps(
        $userA, 15, 'active'
    ) === []
);

$latestPlan = $plan;
$latestPlan['direction'] = '新しい計画';

plannerSavePlan(
    $pdo, $userA, $taskA, $latestPlan, $now + 1
);

commonTestCheck(
    '詳細では最新の計画を取得する',
    find_suggestion_by_task_id(
        $userA, $taskA
    )['direction'] === '新しい計画'
);

commonTestCheck(
    '一覧では最新の計画だけを取得する',
    count(find_all_suggestions($userA)) === 1
    && find_all_suggestions(
        $userA
    )[0]['direction'] === '新しい計画'
);

commonTestFinish();
