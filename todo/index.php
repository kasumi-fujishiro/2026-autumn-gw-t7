
<?php
require_once __DIR__ . '/functions.php';
?>

<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ToDoリスト</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<main class="todo-page">

    <h1>ToDoリスト</h1>
    <p>やるべきことを整理し、最初の一歩につなげよう。</p>

    <section class="todo-section">
        <h2><?= $editingTask !== null ? 'タスク編集' : '新規タスク登録' ?></h2>

        <?php if (!empty($errors)): ?>
            <ul role="alert">
                <?php foreach ($errors as $error): ?>
                    <li><?= todoEscape($error) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <form method="post">

            <?php if ($editingTask !== null): ?>
                <input type="hidden" name="task_id"
                       value="<?= todoEscape($editingTask['id']) ?>">
            <?php endif; ?>

            <input type="hidden" name="csrf_token"
                   value="<?= todoEscape($_SESSION['todo_csrf_token']) ?>">

            <label for="title">タスク名</label>
            <input type="text" id="title" name="title"
                   placeholder="タスク名を入力"
                   value="<?= todoEscape($title) ?>"
                   maxlength="<?= TODO_TITLE_MAX_LENGTH ?>" required>

            <label for="description">詳細・目的</label>
            <textarea id="description" name="description"
                      placeholder="タスクの詳細を入力"
                      maxlength="<?= TODO_DESCRIPTION_MAX_LENGTH ?>"><?= todoEscape($description) ?></textarea>

            <label for="deadline">締切</label>
            <input type="date" id="deadline" name="deadline"
                   value="<?= todoEscape($deadline) ?>">

            <label for="priority">優先度</label>
            <select id="priority" name="priority">
                <?php foreach ($priorities as $value => $label): ?>
                    <option value="<?= todoEscape($value) ?>"
                        <?= $priority === $value ? 'selected' : '' ?>>
                        <?= todoEscape($label) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit">
                <?= $editingTask !== null ? '変更を保存' : '登録する' ?>
            </button>

            <?php if ($editingTask !== null): ?>
                <p><a href="./">キャンセル</a></p>
            <?php endif; ?>

        </form>
    </section>

    <section class="todo-section">
        <h2>タスク一覧</h2>

        <?php if (empty($tasks)): ?>

            <p>登録されたタスクはありません。</p>

        <?php else: ?>

            <?php foreach ($tasks as $task): ?>

                <article>
                    <h3><?= todoEscape($task['title']) ?></h3>

                    <p>
                        <?= nl2br(todoEscape($task['description'])) ?>
                    </p>

                    <p>
                        締切：
                        <?= $task['deadline'] !== null
                            ? todoEscape(todoFormatDeadline($task['deadline']))
                            : '未設定' ?>
                    </p>

                    <p>
                        優先度：
                        <?= todoEscape($priorities[$task['priority']]) ?>
                    </p>

                    <p>
                        <a href="?edit=<?= todoEscape($task['id']) ?>">
                            編集
                        </a>
                    </p>

                    <form method="post" action="./"
                          onsubmit="return confirm('このタスクを削除しますか？');">

                        <input type="hidden" name="action" value="delete">

                        <input type="hidden" name="task_id"
                               value="<?= todoEscape($task['id']) ?>">

                        <input type="hidden" name="csrf_token"
                               value="<?= todoEscape($_SESSION['todo_csrf_token']) ?>">

                        <button type="submit">削除</button>

                    </form>
                </article>

                <hr>

            <?php endforeach; ?>

        <?php endif; ?>

    </section>

</main>

</body>
</html>
