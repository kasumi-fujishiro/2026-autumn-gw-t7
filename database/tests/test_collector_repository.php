<?php
declare(strict_types=1);

require_once __DIR__ . '/../../common/tests/test_helpers.php';
require_once __DIR__ . '/../../common/user.php';
require_once __DIR__ . '/../../todo/repository.php';
require_once __DIR__ . '/../repositories/collector.php';

commonTestCreateEnvironment();

$pdo = getCommonPdo();
$now = time();
$userA = createCommonUser($pdo, $now);
$userB = createCommonUser($pdo, $now);

$insert = $pdo->prepare(
    'INSERT INTO tasks (
        user_id, title, memo, priority,
        status, created_at, updated_at
     ) VALUES (?, ?, ?, ?, ?, ?, ?)'
);

$insert->execute([
    $userA, '英検対策', '単語の復習',
    'high', 'pending', $now, $now,
]);
$taskA = (int) $pdo->lastInsertId();

$insert->execute([
    $userB, '数学の復習', null,
    'medium', 'pending', $now, $now,
]);
$taskB = (int) $pdo->lastInsertId();

$insert->execute([
    $userA, '削除予定タスク', null,
    'low', 'pending', $now, $now,
]);
$taskDeleted = (int) $pdo->lastInsertId();

$result = [
    'summary' => '英検の学習方法',
    'key_points' => ['単語を覚える', '過去問を解く'],
    'first_step' => '単語帳を開く',
    'sources' => [
        [
            'title' => '参考資料',
            'url' => 'https://example.com/',
        ],
    ],
];

$cooldown = 600;

commonTestCheck(
    '本人のタスクを取得できる',
    collectorGetTask($pdo, $userA, $taskA)['title']
        === '英検対策'
);

commonTestCheck(
    '他人のタスクを取得できない',
    collectorGetTask($pdo, $userA, $taskB) === null
);

commonTestCheck(
    '存在しないタスクを取得できない',
    collectorGetTask($pdo, $userA, 999999) === null
);

commonTestCheck(
    '未収集時はnullを返す',
    collectorGetLatestInfo($pdo, $userA, $taskA) === null
);

commonTestCheck(
    '正常な収集結果を受け付ける',
    collectorValidateResult($result)
);

commonTestCheck(
    '必須項目の不足を拒否する',
    !collectorValidateResult([])
);

$invalid = $result;
$invalid['key_points'] = [123];

commonTestCheck(
    '不正な要点の型を拒否する',
    !collectorValidateResult($invalid)
);

$invalid = $result;
$invalid['sources'] = [['url' => 'https://example.com/']];

commonTestCheck(
    '出典の必須項目不足を拒否する',
    !collectorValidateResult($invalid)
);

commonTestCheck(
    '本人の収集結果を保存できる',
    collectorSaveInfo(
        $pdo, $userA, $taskA, $result, $now
    )
);

$info = collectorGetLatestInfo($pdo, $userA, $taskA);

commonTestCheck(
    '収集結果を取得できる',
    $info['summary'] === $result['summary']
);

commonTestCheck(
    '要点のJSONを正しく保存する',
    json_decode($info['key_points'], true)
        === $result['key_points']
);

commonTestCheck(
    '出典のJSONを正しく保存する',
    json_decode($info['sources'], true)
        === $result['sources']
);

commonTestCheck(
    '収集日時を整数で保存する',
    $info['collected_at'] === $now
);

commonTestCheck(
    '他人のタスクには保存できない',
    !collectorSaveInfo(
        $pdo, $userA, $taskB, $result, $now
    )
);

commonTestCheck(
    '他人の収集結果を取得できない',
    collectorGetLatestInfo($pdo, $userB, $taskA) === null
);

$second = $result;
$second['summary'] = '新しい収集結果';

commonTestCheck(
    '同一秒でも収集履歴を追加できる',
    collectorSaveInfo(
        $pdo, $userA, $taskA, $second, $now
    )
);

commonTestCheck(
    '同一秒の場合はID順で最新結果を取得する',
    collectorGetLatestInfo(
        $pdo, $userA, $taskA
    )['summary'] === '新しい収集結果'
);

commonTestCheck(
    '過去の収集履歴を保持する',
    (int) $pdo->query(
        'SELECT COUNT(*) FROM task_info'
    )->fetchColumn() === 2
);

commonTestCheck(
    '初回収集前の待機時間は0秒',
    collectorGetRetryAfter(
        $pdo, $userA, $taskA, $now, $cooldown
    ) === 0
);

commonTestCheck(
    '初回収集を予約できる',
    collectorReserveCollection(
        $pdo, $userA, $taskA, $now, $cooldown
    )
);

commonTestCheck(
    '同時刻の重複予約を拒否する',
    !collectorReserveCollection(
        $pdo, $userA, $taskA, $now, $cooldown
    )
);

commonTestCheck(
    '残り待機時間を正しく計算する',
    collectorGetRetryAfter(
        $pdo, $userA, $taskA, $now + 100, $cooldown
    ) === 500
);

commonTestCheck(
    '収集間隔経過前の予約を拒否する',
    !collectorReserveCollection(
        $pdo, $userA, $taskA, $now + 599, $cooldown
    )
);

commonTestCheck(
    '収集間隔経過後は予約できる',
    collectorReserveCollection(
        $pdo, $userA, $taskA, $now + 600, $cooldown
    )
);

commonTestCheck(
    '他人のタスクを予約できない',
    !collectorReserveCollection(
        $pdo, $userA, $taskB, $now, $cooldown
    )
);

commonTestCheck(
    '別ユーザーの収集間隔は独立している',
    collectorReserveCollection(
        $pdo, $userB, $taskB, $now, $cooldown
    )
);

commonTestCheck(
    '他人の収集時刻を公開しない',
    collectorGetRetryAfter(
        $pdo, $userB, $taskA, $now, $cooldown
    ) === 0
);

commonTestCheck(
    '削除前のタスクには保存できる',
    collectorSaveInfo(
        $pdo, $userA, $taskDeleted, $result, $now
    )
);

$delete = $pdo->prepare(
    'UPDATE tasks SET deleted_at = ? WHERE id = ?'
);
$delete->execute([$now, $taskDeleted]);

commonTestCheck(
    '論理削除済みタスクを取得できない',
    collectorGetTask(
        $pdo, $userA, $taskDeleted
    ) === null
);

commonTestCheck(
    '削除済みタスクの収集結果を公開しない',
    collectorGetLatestInfo(
        $pdo, $userA, $taskDeleted
    ) === null
);

commonTestCheck(
    '収集中に削除されたタスクへの保存を拒否する',
    !collectorSaveInfo(
        $pdo, $userA, $taskDeleted, $result, $now
    )
);

commonTestCheck(
    '削除済みタスクの収集予約を拒否する',
    !collectorReserveCollection(
        $pdo, $userA, $taskDeleted, $now, $cooldown
    )
);

commonTestCheck(
    '外部キー制約に違反していない',
    $pdo->query('PRAGMA foreign_key_check')
        ->fetchAll() === []
);

commonTestCheck(
    'DBの整合性が維持されている',
    $pdo->query('PRAGMA integrity_check')
        ->fetchColumn() === 'ok'
);

commonTestFinish();
