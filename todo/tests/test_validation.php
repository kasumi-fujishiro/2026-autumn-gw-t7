
<?php

require_once __DIR__ . '/test_helpers.php';

$csrfToken = todoTestNewSession();
$task = todoTestTask($csrfToken);

// 入力値の検証
$invalidCases = [
    [
        'タスク名の必須チェック',
        ['title' => ''],
        'タスク名を入力してください。'
    ],
    [
        '不正な締切の拒否',
        ['deadline' => '2026-02-30'],
        '締切を正しく入力してください。'
    ],
    [
        '不正な優先度の拒否',
        ['priority' => 'invalid'],
        '優先度を正しく選択してください。'
    ],
    [
        'タスク名201文字の拒否',
        ['title' => str_repeat('a', 201)],
        'タスク名が長すぎます。'
    ],
    [
        '詳細2001文字の拒否',
        ['description' => str_repeat('a', 2001)],
        '詳細・目的が長すぎます。'
    ],
    [
        '日本語201文字の拒否',
        ['title' => str_repeat('あ', 201)],
        'タスク名が長すぎます。'
    ],
    [
        '絵文字101個の拒否',
        ['title' => str_repeat('😀', 101)],
        'タスク名が長すぎます。'
    ],
    [
        '不正なUTF-8のタスク名を拒否',
        ['title' => "\xFF"],
        'タスク名に不正な文字が含まれています。'
    ],
    [
        '不正なUTF-8の詳細を拒否',
        ['description' => "\xFF"],
        '詳細・目的に不正な文字が含まれています。'
    ]
];

foreach ($invalidCases as $case) {
    [$name, $input, $message] = $case;

    $response = todoTestRequest(
        'POST',
        array_merge($task, $input)
    );

    todoTestCheck(
        $name,
        $response['status'] === 422
        && str_contains($response['body'], $message)
    );
}

$response = todoTestRequest();

todoTestCheck(
    '不正な入力によるタスク登録の防止',
    str_contains(
        $response['body'],
        '登録されたタスクはありません。'
    )
);

// 文字数上限の境界値
$validCases = [
    [
        'タスク名200文字の受理',
        ['title' => str_repeat('a', 200)]
    ],
    [
        '詳細2000文字の受理',
        ['description' => str_repeat('a', 2000)]
    ],
    [
        '日本語200文字の受理',
        ['title' => str_repeat('あ', 200)]
    ],
    [
        '絵文字100個の受理',
        ['title' => str_repeat('😀', 100)]
    ]
];

foreach ($validCases as $case) {
    [$name, $input] = $case;

    $response = todoTestRequest(
        'POST',
        array_merge($task, $input)
    );

    todoTestCheck(
        $name,
        $response['status'] === 303
    );
}

// CSRF対策とセッション分離の検証
$csrfToken = todoTestNewSession();
$task = todoTestTask($csrfToken);

$response = todoTestRequest('POST', $task);

todoTestCheck(
    'セキュリティ検証用タスクの登録',
    $response['status'] === 303
);

$response = todoTestRequest();
$taskId = todoTestGetTaskId($response);

// 新規登録時のCSRF検証
$response = todoTestRequest(
    'POST',
    array_merge($task, [
        'csrf_token' => 'invalid',
        'title' => '不正登録タスク'
    ])
);

todoTestCheck(
    '新規登録時の不正なCSRFトークンの拒否',
    $response['status'] === 403
);

// 編集時のCSRF検証
$response = todoTestRequest(
    'POST',
    array_merge($task, [
        'task_id' => $taskId,
        'csrf_token' => 'invalid',
        'title' => '不正編集タスク'
    ])
);

todoTestCheck(
    '編集時の不正なCSRFトークンの拒否',
    $response['status'] === 403
);

// 削除時のCSRF検証
$response = todoTestRequest('POST', [
    'action' => 'delete',
    'task_id' => $taskId,
    'csrf_token' => 'invalid'
]);

todoTestCheck(
    '削除時の不正なCSRFトークンの拒否',
    $response['status'] === 403
);

// 存在しないタスクの編集画面
$response = todoTestRequest(
    'GET',
    [],
    '?edit=invalid'
);

todoTestCheck(
    '存在しないタスクの編集画面を拒否',
    $response['status'] === 404
);

// 存在しないタスクの編集
$response = todoTestRequest(
    'POST',
    array_merge($task, ['task_id' => 'invalid'])
);

todoTestCheck(
    '存在しない編集対象の拒否',
    $response['status'] === 404
    && str_contains(
        $response['body'],
        '編集対象のタスクが見つかりません。'
    )
);

// 存在しないタスクの削除
$response = todoTestRequest('POST', [
    'action' => 'delete',
    'task_id' => 'invalid',
    'csrf_token' => $csrfToken
]);

todoTestCheck(
    '存在しない削除対象の拒否',
    $response['status'] === 404
);

// 別のセッションから操作できないことを確認する
$originalCookie = $sessionCookie;
$otherCsrfToken = todoTestNewSession();

$response = todoTestRequest();

todoTestCheck(
    '異なるセッションのタスクは表示されない',
    !str_contains($response['body'], 'テスト用タスク')
);

$response = todoTestRequest(
    'POST',
    array_merge($task, [
        'csrf_token' => $otherCsrfToken,
        'task_id' => $taskId,
        'title' => '別セッションからの編集'
    ])
);

todoTestCheck(
    '異なるセッションからの編集を拒否',
    $response['status'] === 404
);

$response = todoTestRequest('POST', [
    'action' => 'delete',
    'task_id' => $taskId,
    'csrf_token' => $otherCsrfToken
]);

todoTestCheck(
    '異なるセッションからの削除を拒否',
    $response['status'] === 404
);

// 元のセッションに戻してデータの整合性を確認する
$sessionCookie = $originalCookie;

$response = todoTestRequest();

todoTestCheck(
    '不正な操作によって既存データが変更されない',
    substr_count(
        $response['body'],
        '<h3>テスト用タスク</h3>'
    ) === 1
    && !str_contains($response['body'], '不正登録タスク')
    && !str_contains($response['body'], '不正編集タスク')
    && !str_contains(
        $response['body'],
        '別セッションからの編集'
    )
);

// HTMLの特殊文字が安全に表示されることを確認する
$response = todoTestRequest(
    'POST',
    array_merge($task, [
        'title' => '<script>test</script>'
    ])
);

$response = todoTestRequest();

todoTestCheck(
    'HTMLのエスケープ',
    str_contains(
        $response['body'],
        '&lt;script&gt;test&lt;/script&gt;'
    )
    && !str_contains(
        $response['body'],
        '<script>test</script>'
    )
);

// 締切日の境界値を日本時間で検証する。
$csrfToken = todoTestNewSession();
$task = todoTestTask($csrfToken);

$today = new DateTimeImmutable(
    'today',
    new DateTimeZone('Asia/Tokyo')
);

$yesterday = $today->modify('-1 day')->format('Y-m-d');
$tomorrow = $today->modify('+1 day')->format('Y-m-d');

$deadlineCases = [
    ['昨日の締切を拒否', $yesterday, 422],
    ['今日の締切を受理', $today->format('Y-m-d'), 303],
    ['明日の締切を受理', $tomorrow, 303],
    ['締切なしを受理', '', 303],
];

foreach ($deadlineCases as [$name, $date, $status]) {
    $response = todoTestRequest(
        'POST',
        array_merge($task, ['deadline' => $date])
    );

    todoTestCheck(
        $name,
        $response['status'] === $status
        && (
            $status !== 422
            || str_contains(
                $response['body'],
                '締切は今日以降の日付を指定してください。'
            )
        )
    );
}

$csrfToken = todoTestNewSession();
$task = todoTestTask($csrfToken);

$response = todoTestRequest(
    'POST',
    array_merge($task, ['deadline' => $tomorrow])
);

todoTestCheck(
    '締切編集の検証用タスクを登録',
    $response['status'] === 303
);

$taskId = todoTestGetTaskId(todoTestRequest());

$response = todoTestRequest(
    'POST',
    array_merge($task, [
        'task_id' => $taskId,
        'deadline' => $yesterday
    ])
);

todoTestCheck(
    '締切を過去の日付へ変更する操作を拒否',
    $response['status'] === 422
);

$response = todoTestRequest(
    'POST',
    array_merge($task, [
        'task_id' => $taskId,
        'deadline' => ''
    ])
);

todoTestCheck(
    '既存タスクの締切解除を受理',
    $response['status'] === 303
);

// 期限切れの既存タスクに対する編集を検証する。
require_once __DIR__ . '/../repository.php';

$csrfToken = todoTestNewSession();
$task = todoTestTask($csrfToken);

$response = todoTestRequest('POST', $task);
$taskId = todoTestGetTaskId(todoTestRequest());

$pdo = getCommonPdo();

$pastTimestamp = $today
    ->modify('-1 day')
    ->setTime(18, 30)
    ->getTimestamp();

// 新規登録では作成できない期限切れ状態を再現する。
$stmt = $pdo->prepare(
    'UPDATE tasks SET deadline = :deadline WHERE id = :id'
);

$stmt->execute([
    ':deadline' => $pastTimestamp,
    ':id' => (int)$taskId,
]);

$response = todoTestRequest(
    'POST',
    array_merge($task, [
        'task_id' => $taskId,
        'title' => '期限切れタスクの編集',
        'deadline' => $yesterday,
        'priority' => 'low',
    ])
);

todoTestCheck(
    '期限切れタスクの締切を維持した編集を受理',
    $response['status'] === 303
);

$stmt = $pdo->prepare(
    'SELECT title, deadline, priority FROM tasks WHERE id = :id'
);
$stmt->execute([':id' => (int)$taskId]);
$saved = $stmt->fetch(PDO::FETCH_ASSOC);
$stmt->closeCursor();
unset($stmt);

todoTestCheck(
    '既存の締切日時と編集内容を正しく保存',
    $saved !== false
    && $saved['title'] === '期限切れタスクの編集'
    && (int)$saved['deadline'] === $pastTimestamp
    && $saved['priority'] === 'low'
);

$response = todoTestRequest(
    'POST',
    array_merge($task, [
        'task_id' => $taskId,
        'deadline' => $today->modify('-2 days')->format('Y-m-d'),
    ])
);

todoTestCheck(
    '期限切れタスクの別の過去日付への変更を拒否',
    $response['status'] === 422
);

$response = todoTestRequest(
    'POST',
    array_merge($task, [
        'task_id' => $taskId,
        'deadline' => $tomorrow,
    ])
);

todoTestCheck(
    '期限切れタスクの未来日付への変更を受理',
    $response['status'] === 303
);

todoTestFinish();
