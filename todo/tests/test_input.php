
<?php

require_once __DIR__ . '/test_helpers.php';

$csrfToken = todoTestNewSession();
$task = todoTestTask($csrfToken);

// 文字列以外の入力が保存されないことを確認する
$invalidCases = [
    ['タスク名の配列入力を拒否', ['title' => ['invalid']]],
    ['詳細の配列入力を拒否', ['description' => ['invalid']]],
    ['締切の配列入力を拒否', ['deadline' => ['invalid']]],
    ['優先度の配列入力を拒否', ['priority' => ['invalid']]],
    ['タスクIDの配列入力を拒否', ['task_id' => ['invalid']]],
    ['操作種別の配列入力を拒否', ['action' => ['invalid']]]
];

foreach ($invalidCases as $case) {
    [$name, $input] = $case;

    $response = todoTestRequest(
        'POST',
        array_merge($task, $input)
    );

    todoTestCheck(
        $name,
        $response['status'] === 422
        && str_contains(
            $response['body'],
            '入力データの形式が正しくありません。'
        )
    );
}

// CSRFトークンの入力形式も検証する
$response = todoTestRequest(
    'POST',
    array_merge($task, [
        'csrf_token' => ['invalid']
    ])
);

todoTestCheck(
    'CSRFトークンの配列入力を拒否',
    $response['status'] === 403
);

// 編集画面の不正な指定を拒否する
$response = todoTestRequest(
    'GET',
    [],
    '?edit%5B%5D=invalid'
);

todoTestCheck(
    '編集対象の配列指定を拒否',
    $response['status'] === 400
);

$response = todoTestRequest();

todoTestCheck(
    '不正な入力による新規登録の防止',
    str_contains(
        $response['body'],
        '登録されたタスクはありません。'
    )
);

// 改行を含む文字数の境界値を確認する
$validDescription = str_repeat('a', 1998) . "\r\n" . 'b';

$response = todoTestRequest(
    'POST',
    array_merge($task, [
        'description' => $validDescription
    ])
);

todoTestCheck(
    '改行を含む詳細2000文字の受理',
    $response['status'] === 303
);

$response = todoTestRequest();
$taskId = todoTestGetTaskId($response);

$response = todoTestRequest(
    'GET',
    [],
    '?edit=' . $taskId
);

todoTestCheck(
    '改行コードの統一',
    str_contains(
        $response['body'],
        str_repeat('a', 1998) . "\n" . 'b'
    )
);

$invalidDescription = str_repeat('a', 1999) . "\r\n" . 'b';

$response = todoTestRequest(
    'POST',
    array_merge($task, [
        'description' => $invalidDescription
    ])
);

todoTestCheck(
    '改行を含む詳細2001文字の拒否',
    $response['status'] === 422
    && str_contains(
        $response['body'],
        '詳細・目的が長すぎます。'
    )
);

// 不正な編集によって既存データが変化しないことを確認する
$response = todoTestRequest(
    'POST',
    array_merge($task, [
        'task_id' => $taskId,
        'title' => '不正編集タスク',
        'deadline' => ['invalid']
    ]),
    '?edit=' . $taskId
);

todoTestCheck(
    '不正な入力形式による編集を拒否',
    $response['status'] === 422
);

$response = todoTestRequest();

todoTestCheck(
    '不正な入力による既存データの変更を防止',
    substr_count(
        $response['body'],
        '<h3>テスト用タスク</h3>'
    ) === 1
    && !str_contains(
        $response['body'],
        '不正編集タスク'
    )
    && str_contains(
        $response['body'],
        todoTestFutureDate()
    )
);

todoTestFinish();
