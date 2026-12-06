
<?php
const TODO_TITLE_MAX_LENGTH = 200;
const TODO_DESCRIPTION_MAX_LENGTH = 2000;
const TODO_CSRF_TOKEN_BYTES = 32;
const TODO_TASK_ID_BYTES = 16;

session_name('TODO_PREVIEW_SESSION');
session_set_cookie_params([
    'path' => '/todo/',
    'httponly' => true,
    'samesite' => 'Lax'
]);
session_start();

if (!isset($_SESSION['todo_tasks'])) {
    $_SESSION['todo_tasks'] = [];
}

if (!isset($_SESSION['todo_csrf_token'])) {
    $_SESSION['todo_csrf_token'] = bin2hex(
        random_bytes(TODO_CSRF_TOKEN_BYTES)
    );
}

$errors = [];

$title = '';
$description = '';
$deadline = '';
$priority = 'medium';

$priorities = [
    'high' => '高',
    'medium' => '中',
    'low' => '低'
];

function todoEscape(string $value): string
{
    return htmlspecialchars(
        $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

// 改行コードを統一してから入力値を取得する
function todoInput(string $key): string
{
    $value = $_POST[$key] ?? '';

    return is_string($value)
        ? trim(str_replace(["\r\n", "\r"], "\n", $value))
        : '';
}

// 不正な形式の入力を空文字列として処理しないようにする
function todoHasInvalidInputType(): bool
{
    $fields = [
        'action',
        'task_id',
        'title',
        'description',
        'deadline',
        'priority'
    ];

    foreach ($fields as $field) {
        if (isset($_POST[$field]) && !is_string($_POST[$field])) {
            return true;
        }
    }

    return false;
}

// HTMLのmaxlengthと同じ基準で入力文字数を計算する
function todoTextLength(string $value): int
{
    return intdiv(
        strlen(mb_convert_encoding($value, 'UTF-16LE', 'UTF-8')),
        2
    );
}

// 不正な日付が保存されないように変換・検証する
function todoParseDeadline(string $value): ?DateTimeImmutable
{
    if ($value === '' || str_contains($value, "\0")) {
        return null;
    }

    $date = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $value
    );

    if (!$date || $date->format('Y-m-d') !== $value) {
        return null;
    }

    return $date;
}

// 内部の日付型を画面表示用の文字列に変換する
function todoFormatDeadline(?DateTimeImmutable $date): string
{
    return $date !== null
        ? $date->format('Y-m-d')
        : '';
}

// データを変更する前にリクエストを検証する
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals(
        $_SESSION['todo_csrf_token'],
        todoInput('csrf_token')
    )) {
        http_response_code(403);
        exit('不正なリクエストです。');
    }

    if (todoHasInvalidInputType()) {
        http_response_code(422);
        exit('入力データの形式が正しくありません。');
    }
}

// 既存のタスクを維持するため、旧形式の締切を変換する
foreach ($_SESSION['todo_tasks'] as $index => $task) {
    if (is_string($task['deadline'])) {
        $_SESSION['todo_tasks'][$index]['deadline'] =
            todoParseDeadline($task['deadline']);
    }
}

// 編集対象のタスクを取得
$editingTask = null;
$editId = $_GET['edit'] ?? '';

if (!is_string($editId)) {
    http_response_code(400);
    exit('編集対象の指定が正しくありません。');
}

if ($editId !== '') {
    foreach ($_SESSION['todo_tasks'] as $task) {
        if ($task['id'] === $editId) {
            $editingTask = $task;
            $title = $task['title'];
            $description = $task['description'];
            $deadline = todoFormatDeadline($task['deadline']);
            $priority = $task['priority'];
            break;
        }
    }

    if ($editingTask === null
        && $_SERVER['REQUEST_METHOD'] === 'GET') {
        http_response_code(404);
        $errors[] = '編集対象のタスクが見つかりません。';
    }
}

// タスクの削除処理
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && todoInput('action') === 'delete') {

    $deleteId = todoInput('task_id');
    $deleted = false;

    foreach ($_SESSION['todo_tasks'] as $index => $task) {
        if ($task['id'] === $deleteId) {
            unset($_SESSION['todo_tasks'][$index]);
            $deleted = true;
            break;
        }
    }

    if (!$deleted) {
        http_response_code(404);
        exit('削除対象のタスクが見つかりません。');
    }

    header('Location: ./', true, 303);
    exit;
}

// タスクの登録・編集処理
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = todoInput('title');
    $description = todoInput('description');
    $deadline = todoInput('deadline');
    $priority = todoInput('priority');

    if ($title === '') {
        $errors[] = 'タスク名を入力してください。';
    }

    if (!mb_check_encoding($title, 'UTF-8')) {
        $errors[] = 'タスク名に不正な文字が含まれています。';
    } elseif (todoTextLength($title) > TODO_TITLE_MAX_LENGTH) {
        $errors[] = 'タスク名が長すぎます。';
    }

    if (!mb_check_encoding($description, 'UTF-8')) {
        $errors[] = '詳細・目的に不正な文字が含まれています。';
    } elseif (
        todoTextLength($description) > TODO_DESCRIPTION_MAX_LENGTH
    ) {
        $errors[] = '詳細・目的が長すぎます。';
    }

    if (!isset($priorities[$priority])) {
        $errors[] = '優先度を正しく選択してください。';
    }

    $deadlineDate = todoParseDeadline($deadline);

    if ($deadline !== '' && $deadlineDate === null) {
        $errors[] = '締切を正しく入力してください。';
    }

    if (!empty($errors)) {
        http_response_code(422);
    }

    // 現在のセッション内に編集対象が存在するか確認する
    $taskId = todoInput('task_id');
    $taskIndex = null;

    if ($taskId !== '') {
        foreach ($_SESSION['todo_tasks'] as $index => $task) {
            if ($task['id'] === $taskId) {
                $taskIndex = $index;
                break;
            }
        }

        if ($taskIndex === null) {
            http_response_code(404);
            $errors[] = '編集対象のタスクが見つかりません。';
        }
    }

    // エラーがなければタスクを保存
    if (empty($errors)) {
        $task = [
            'id' => $taskIndex !== null
                ? $taskId
                : bin2hex(random_bytes(TODO_TASK_ID_BYTES)),
            'title' => $title,
            'description' => $description,
            'deadline' => $deadlineDate,
            'priority' => $priority
        ];

        if ($taskIndex !== null) {
            $_SESSION['todo_tasks'][$taskIndex] = $task;
        } else {
            $_SESSION['todo_tasks'][] = $task;
        }

        // 再読み込みによる二重登録を防止
        header('Location: ./', true, 303);
        exit;
    }
}

$tasks = $_SESSION['todo_tasks'];
