<?php

require_once __DIR__ . '/../common/user.php';
require_once __DIR__ . '/repository.php';

const TODO_TITLE_MAX_LENGTH = 200;
const TODO_DESCRIPTION_MAX_LENGTH = 2000;
const TODO_CSRF_TOKEN_BYTES = 32;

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
        $value,
        new DateTimeZone('Asia/Tokyo')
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

// DBの整数IDとして扱える値だけを受け付ける
function todoParseTaskId(string $value): ?int
{
    if (!preg_match('/\A[1-9][0-9]*\z/', $value)) {
        return null;
    }

    $id = filter_var($value, FILTER_VALIDATE_INT);

    return $id === false ? null : $id;
}

// DBの値を既存画面のデータ形式に合わせる
function todoFormatTask(array $task): array
{
    return [
        'id' => (string) $task['id'],
        'title' => $task['title'],
        'description' => $task['memo'] ?? '',
        'deadline' => $task['deadline'] === null
            ? null
            : (new DateTimeImmutable('@' . $task['deadline']))
                ->setTimezone(new DateTimeZone('Asia/Tokyo')),
        'priority' => $task['priority'],
        'status' => $task['status'],
        'has_plan' => (bool) ($task['has_plan'] ?? false)
    ];
}

try {
    $userId = getCurrentUserId();

    if (!isset($_SESSION['todo_csrf_token'])) {
        $_SESSION['todo_csrf_token'] = bin2hex(
            random_bytes(TODO_CSRF_TOKEN_BYTES)
        );
    }

    $today = new DateTimeImmutable(
        'today',
        new DateTimeZone('Asia/Tokyo')
    );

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

    $isPost = $_SERVER['REQUEST_METHOD'] === 'POST';

    // データ変更前にCSRFと入力形式を検証する
    if ($isPost) {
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

    $editingTask = null;
    $editId = $_GET['edit'] ?? '';

    if (!is_string($editId)) {
        http_response_code(400);
        exit('編集対象の指定が正しくありません。');
    }

    // GETの編集対象は自分のタスクに限定する
    if (!$isPost && $editId !== '') {
        $id = todoParseTaskId($editId);

        $task = $id === null
            ? null
            : todoGetTask($userId, $id);

        if ($task === null) {
            http_response_code(404);
            $errors[] = '編集対象のタスクが見つかりません。';
        } else {
            $editingTask = todoFormatTask($task);
            $title = $editingTask['title'];
            $description = $editingTask['description'];
            $deadline = todoFormatDeadline($editingTask['deadline']);
            $priority = $editingTask['priority'];
        }
    }

    // タスクの論理削除
    if ($isPost && todoInput('action') === 'delete') {
        $id = todoParseTaskId(todoInput('task_id'));

        if ($id === null || !todoDeleteTask($userId, $id)) {
            http_response_code(404);
            exit('削除対象のタスクが見つかりません。');
        }

        header('Location: ./', true, 303);
        exit;
    }

    // タスクの完了・未完了を切り替える。
    if (
        $isPost
        && in_array(
            todoInput('action'),
            ['complete', 'reopen'],
            true
        )
    ) {
        $id = todoParseTaskId(todoInput('task_id'));
        $completed = todoInput('action') === 'complete';

        if (
            $id === null
            || !todoSetTaskCompleted($userId, $id, $completed)
        ) {
            http_response_code(404);
            exit('対象のタスクが見つかりません。');
        }

        header('Location: ./', true, 303);
        exit;
    }

    // タスクの登録・編集
    if ($isPost) {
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

        $taskId = todoInput('task_id');
        $id = null;

        // POSTの編集対象も所有者を確認する
        if ($taskId !== '') {
            $id = todoParseTaskId($taskId);

            $task = $id === null
                ? null
                : todoGetTask($userId, $id);

            if ($task === null) {
                http_response_code(404);
                exit('編集対象のタスクが見つかりません。');
            }

            $editingTask = todoFormatTask($task);
        }

        // 既存の期限切れタスクは締切を維持したまま編集できる。
        $originalDeadline = todoFormatDeadline(
            $editingTask['deadline'] ?? null
        );

        if (
            $deadlineDate !== null
            && $deadlineDate < $today
            && $deadline !== $originalDeadline
        ) {
            $errors[] = '締切は今日以降の日付を指定してください。';
        }

        if (!empty($errors)) {
            http_response_code(422);
        }

        if (empty($errors)) {
            // 締切が変更されていなければ既存の時刻も維持する。
            $timestamp = $deadlineDate?->getTimestamp();

            if (
                $editingTask !== null
                && $deadline === $originalDeadline
            ) {
                $timestamp = $editingTask['deadline']?->getTimestamp();
            }

            if ($id === null) {
                todoCreateTask(
                    $userId,
                    $title,
                    $description,
                    $timestamp,
                    $priority
                );
            } elseif (!todoUpdateTask(
                $userId,
                $id,
                $title,
                $description,
                $timestamp,
                $priority
            )) {
                http_response_code(404);
                exit('編集対象のタスクが見つかりません。');
            }

            // 再読み込みによる二重登録を防止する
            header('Location: ./', true, 303);
            exit;
        }
    }

    $tasks = array_map(
        'todoFormatTask',
        todoGetTasks($userId)
    );

} catch (RuntimeException $e) {
    http_response_code(500);
    exit('タスクの処理に失敗しました。');
}
