
<?php

require_once __DIR__ . '/test_helpers.php';

// 初期画面
$response = todoTestRequest();

todoTestCheck(
    '初期画面の表示',
    $response['status'] === 200
);

$csrfToken = todoTestGetCsrfToken($response);
$task = todoTestTask($csrfToken);

// 新規登録
$response = todoTestRequest('POST', $task);

todoTestCheck(
    'タスクの新規登録',
    $response['status'] === 303
);

$response = todoTestRequest();

todoTestCheck(
    '登録したタスクの一覧表示',
    str_contains($response['body'], 'テスト用タスク')
);

todoTestCheck(
    '登録した締切の表示',
    str_contains($response['body'], todoTestFutureDate())
);

todoTestCheck(
    '登録した詳細の表示',
    str_contains($response['body'], '自動テスト')
);

$taskId = todoTestGetTaskId($response);

// 編集画面
$response = todoTestRequest(
    'GET',
    [],
    '?edit=' . $taskId
);

todoTestCheck(
    '編集画面の表示',
    $response['status'] === 200
    && str_contains($response['body'], 'タスク編集')
);

todoTestCheck(
    '編集画面への締切の反映',
    str_contains($response['body'], 'value="' . todoTestFutureDate() . '"')
);

// タスクの編集
$editedTask = array_merge($task, [
    'task_id' => $taskId,
    'title' => '編集済みタスク',
    'priority' => 'medium',
    'deadline' => todoTestFutureDate(8)
]);

$response = todoTestRequest(
    'POST',
    $editedTask,
    '?edit=' . $taskId
);

todoTestCheck(
    'タスクの編集',
    $response['status'] === 303
);

$response = todoTestRequest();

todoTestCheck(
    '編集内容の反映',
    str_contains($response['body'], '編集済みタスク')
    && !str_contains($response['body'], 'テスト用タスク')
);

todoTestCheck(
    '締切の変更',
    str_contains($response['body'], todoTestFutureDate(8))
    && !str_contains($response['body'], todoTestFutureDate())
);

todoTestCheck(
    '優先度の変更',
    preg_match('/優先度：\s*中/u', $response['body']) === 1
);

// 締切の解除
$response = todoTestRequest(
    'POST',
    array_merge($editedTask, ['deadline' => '']),
    '?edit=' . $taskId
);

todoTestCheck(
    '締切の解除',
    $response['status'] === 303
);

$response = todoTestRequest();

todoTestCheck(
    '締切解除後の表示',
    str_contains($response['body'], '未設定')
    && !str_contains($response['body'], todoTestFutureDate(8))
);

// 締切なしの新規登録
$response = todoTestRequest(
    'POST',
    array_merge($task, [
        'title' => '締切なしタスク',
        'deadline' => ''
    ])
);

todoTestCheck(
    '締切未設定での新規登録',
    $response['status'] === 303
);

$response = todoTestRequest();

todoTestCheck(
    '複数タスクの一覧表示',
    str_contains($response['body'], '編集済みタスク')
    && str_contains($response['body'], '締切なしタスク')
);

// タスクの削除
$response = todoTestRequest('POST', [
    'action' => 'delete',
    'task_id' => $taskId,
    'csrf_token' => $csrfToken
]);

todoTestCheck(
    'タスクの削除',
    $response['status'] === 303
);

$response = todoTestRequest();

todoTestCheck(
    '指定したタスクだけ削除される',
    !str_contains($response['body'], '編集済みタスク')
    && str_contains($response['body'], '締切なしタスク')
);

// 再読み込みでタスクが重複しないことを確認する
$response = todoTestRequest();

todoTestCheck(
    '再読み込みによる二重登録の防止',
    substr_count(
        $response['body'],
        '<h3>締切なしタスク</h3>'
    ) === 1
);

todoTestFinish();
