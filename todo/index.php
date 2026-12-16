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

<div class="todo-page">

    <header class="todo-header">
        <a href="../home.php" class="todo-back">
            <span aria-hidden="true">‹</span> ホーム
        </a>
        <h1>ToDoリスト</h1>
    </header>

    <main class="todo-main">

        <p class="todo-intro">
            やるべきことを整理し、最初の一歩につなげよう。
        </p>

        <section class="todo-section todo-card">
            <h2><?= $editingTask !== null ? 'タスク編集' : '新規タスク登録' ?></h2>

            <?php if (!empty($errors)): ?>
                <ul class="todo-errors" role="alert">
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

                <button type="submit" class="todo-button">
                    <?= $editingTask !== null ? '変更を保存' : '登録する' ?>
                </button>

                <?php if ($editingTask !== null): ?>
                    <p class="todo-cancel">
                        <a href="./">キャンセル</a>
                    </p>
                <?php endif; ?>

            </form>
        </section>

        <section class="todo-section">
            <h2 class="todo-section-label">タスク一覧</h2>

            <?php if (empty($tasks)): ?>

                <div class="todo-card todo-empty">
                    <p>登録されたタスクはありません。</p>
                </div>

            <?php else: ?>

                <?php foreach ($tasks as $task): ?>

                    <article class="todo-card todo-task">

                        <div class="todo-task-meta">
                            <span class="todo-badge">
                                優先度：
                                <?= todoEscape($priorities[$task['priority']]) ?>
                            </span>

                            <span class="todo-deadline">
                                締切：
                                <?= $task['deadline'] !== null
                                    ? todoEscape(todoFormatDeadline($task['deadline']))
                                    : '未設定' ?>
                            </span>
                        </div>

                        <h3><?= todoEscape($task['title']) ?></h3>

                        <p class="todo-description">
                            <?= nl2br(todoEscape($task['description'])) ?>
                        </p>

                        <div class="todo-task-actions">
                            <a class="todo-edit"
                               href="../project/pages/info.php?task_id=<?= todoEscape($task['id']) ?>">
                                AI情報収集
                            </a>
                            <a class="todo-edit"
                               href="../ai-suggest/suggest.php?task_id=<?= todoEscape($task['id']) ?>">
                                行動提案
                            </a>

                            <a class="todo-edit"
                               href="?edit=<?= todoEscape($task['id']) ?>">
                                編集
                            </a>

                            <form method="post" action="./"
                                  onsubmit="return confirm('このタスクを削除しますか？');">

                                <input type="hidden" name="action" value="delete">

                                <input type="hidden" name="task_id"
                                       value="<?= todoEscape($task['id']) ?>">

                                <input type="hidden" name="csrf_token"
                                       value="<?= todoEscape($_SESSION['todo_csrf_token']) ?>">

                                <button type="submit" class="todo-delete">
                                    削除
                                </button>

                            </form>

                        </div>

                    </article>

                <?php endforeach; ?>

            <?php endif; ?>

        </section>

    </main>

</div>

</body>
</html>
