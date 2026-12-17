<?php
require_once __DIR__ . '/functions.php';
?>

<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>ToDoリスト</title>
    <link rel="stylesheet" href="style.css">
  <link rel="stylesheet" href="../common/ui.css">
</head>
<body class="firststep-ui firststep-content <?= ($_SESSION['firststep_ui_mode'] ?? 'morning') === 'evening' ? 'evening-mode' : '' ?>">

<div class="todo-page">

    <header class="todo-header">

        <h1>ToDoリスト</h1>
    </header>

    <main class="todo-main">

        <p class="todo-intro">
            やるべきことを整理し、最初の一歩につなげよう。
        </p>

        <details class="todo-section todo-editor"
                 <?= ($editingTask !== null || !empty($errors)) ? 'open' : '' ?>>
            <summary class="firststep-primary-button">
                <?= $editingTask !== null ? 'タスクを編集' : '＋ タスクを追加' ?>
            </summary>

            <div class="todo-card todo-editor-body">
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
                       min="<?= todoEscape($today->format('Y-m-d')) ?>"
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
            </div>
        </details>

        <section class="todo-section">
            <div class="todo-list-heading">
                <h2 class="todo-section-label">タスク一覧</h2>
                <span><?= count($tasks) ?>件</span>
            </div>

            <?php if (empty($tasks)): ?>

                <div class="todo-card todo-empty">
                    <p>登録されたタスクはありません。</p>
                </div>

            <?php else: ?>

                <?php foreach ($tasks as $task): ?>

                    <article class="todo-card todo-task<?= $task['status'] === 'completed' ? ' todo-task-completed' : '' ?>">

                        <div class="todo-task-meta">
                            <span class="todo-badge priority-<?= todoEscape($task['priority']) ?>">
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

                        <?php if ($task['status'] === 'completed'): ?>
                            <p class="todo-completed-label">✓ 完了済み</p>
                        <?php endif; ?>

                        <p class="todo-description">
                            <?= nl2br(todoEscape($task['description'])) ?>
                        </p>

                        <div class="todo-task-actions">
                            <a class="todo-edit"
                               href="../project/pages/info.php?task_id=<?= todoEscape($task['id']) ?>&amp;from=todo">
                                AI情報収集
                            </a>
                            <?php if ($task['status'] === 'completed' && !$task['has_plan']): ?>
                                <button type="button" class="todo-edit todo-plan-disabled" disabled>
                                    計画なし
                                </button>
                            <?php else: ?>
                                <a class="todo-edit"
                                   href="../ai-suggest/suggest.php?task_id=<?= todoEscape($task['id']) ?>">
                                    <?= $task['status'] === 'completed' ? '計画を確認' : '行動提案' ?>
                                </a>
                            <?php endif; ?>

                            <form method="post" action="./"
                                  class="todo-status-form">

                                <input type="hidden" name="action"
                                       value="<?= $task['status'] === 'completed' ? 'reopen' : 'complete' ?>">

                                <input type="hidden" name="task_id"
                                       value="<?= todoEscape($task['id']) ?>">

                                <input type="hidden" name="csrf_token"
                                       value="<?= todoEscape($_SESSION['todo_csrf_token']) ?>">

                                <button type="submit"
                                        class="todo-status-button">
                                    <?= $task['status'] === 'completed'
                                        ? '未完了に戻す'
                                        : '✓ 完了する' ?>
                                </button>
                            </form>

                            <details class="todo-action-menu">
                                <summary aria-label="タスクの操作">•••</summary>
                                <div class="todo-menu-content">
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
                            </details>

                        </div>

                    </article>

                <?php endforeach; ?>

            <?php endif; ?>

        </section>

    </main>

</div>

<?php
require_once __DIR__ . '/../common/ui.php';
$resumeUrl = $editingTask !== null
    ? 'todo/?edit=' . (int)$editingTask['id']
    : null;

renderFirstStepNavigation(
    'todo', '../', 15, $resumeUrl
);
?>

<script>
(() => {
    const editor = document.querySelector('.todo-editor');
    const form = editor?.querySelector('form');

    if (!form) return;

    const key = 'firststep.todo.draft.'
        + <?= json_encode(hash('sha256', $_SESSION['todo_csrf_token'])) ?>;
    const editId = form.elements.namedItem('task_id')?.value;
    const draftKey = editId ? key + '.edit.' + editId : key;
    const names = ['title', 'description', 'deadline', 'priority'];
    const hasErrors = <?= !empty($errors) ? 'true' : 'false' ?>;
    let submitting = false;

    function saveDraft() {
        if (submitting) return;

        const draft = { open: editor.open };

        for (const name of names) {
            draft[name] = form.elements.namedItem(name).value;
        }

        try {
            sessionStorage.setItem(draftKey, JSON.stringify(draft));
        } catch (_) {
            // 保存できない場合も通常の登録操作は維持する。
        }
    }

    if (!hasErrors) {
        try {
            const draft = JSON.parse(sessionStorage.getItem(draftKey));

            if (draft && typeof draft === 'object') {
                for (const name of names) {
                    if (typeof draft[name] === 'string') {
                        form.elements.namedItem(name).value = draft[name];
                    }
                }

                editor.open = draft.open === true;
            }
        } catch (_) {
            // 下書きが利用できない場合は初期表示を維持する。
        }
    }

    // 既存の過去の締切だけは変更せずに保存できる。
    const deadlineInput = form.elements.namedItem('deadline');
    const today = <?= json_encode($today->format('Y-m-d')) ?>;
    const originalDeadline = <?= json_encode(
        todoFormatDeadline($editingTask['deadline'] ?? null)
    ) ?>;

    function validateDeadline() {
        const value = deadlineInput.value;

        const unchangedPastDeadline =
            originalDeadline !== '' &&
            originalDeadline < today &&
            value === originalDeadline;

        deadlineInput.min = unchangedPastDeadline
            ? originalDeadline : today;

        deadlineInput.setCustomValidity(
            value !== '' &&
            value < today &&
            !unchangedPastDeadline
                ? '締切は今日以降の日付を指定してください。'
                : ''
        );
    }

    validateDeadline();

    deadlineInput.addEventListener('input', validateDeadline);
    deadlineInput.addEventListener('change', validateDeadline);

    editor.addEventListener('toggle', saveDraft);
    form.addEventListener('input', saveDraft);
    form.addEventListener('change', saveDraft);
    window.addEventListener('pagehide', saveDraft);

    document.querySelector('.todo-cancel a')
        ?.addEventListener('click', () => {
            submitting = true;
            try {
                sessionStorage.removeItem(draftKey);
            } catch (_) {}
        });

    form.addEventListener('submit', () => {
        submitting = true;

        try {
            sessionStorage.removeItem(draftKey);
        } catch (_) {
            // 通常の登録処理を妨げない。
        }
    });
})();
</script>

</body>
</html>
