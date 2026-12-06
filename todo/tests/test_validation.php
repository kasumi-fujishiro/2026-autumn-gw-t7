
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

todoTestFinish();
