<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/user.php';
require_once __DIR__ . '/lib/html.php';
require_once __DIR__ . '/lib/free_time.php';
require_once __DIR__ . '/lib/suggestion_repository.php';
require_once __DIR__ . '/lib/recommended_steps.php';
require_once __DIR__ . '/lib/plan_creation.php';
require_once __DIR__ . '/lib/csrf.php';

// create_plan.php で失敗して戻ってきたときだけ、お知らせを出す
$has_plan_error = isset($_GET['plan_error']);

try {
    $user_id = getCurrentUserId();
    // ①のホームから time を受け取ったら、詳細画面へそのまま引き継ぐ
    $free_time_minutes = normalize_free_time_minutes(
        $_GET['time'] ?? $_SESSION['firststep_ui_time'] ?? null
    );
    $suggestions = find_all_suggestions($user_id);
    $tasks_without_plan = find_tasks_without_plan(getCommonPdo(), $user_id);
    $csrf_token = get_ai_suggest_csrf_token();
} catch (RuntimeException | PDOException $exception) {
    http_response_code(500);
    exit('行動提案を取得できませんでした。');
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title>FirstStep AI - AI行動提案</title>
  <link rel="stylesheet" href="assets/style.css">
  <link rel="stylesheet" href="../common/ui.css">
</head>
<body class="firststep-ui firststep-content <?= ($_SESSION['firststep_ui_mode'] ?? 'morning') === 'evening' ? 'evening-mode' : '' ?>">
  <div class="app">
    <header class="app-header">
      <h1 class="app-title">AI行動提案</h1>
    </header>
    <main class="app-main">
      <?php if ($has_plan_error): ?>
        <p class="notice notice-error">計画を作れませんでした。時間をおいてもう一度お試しください。</p>
      <?php endif; ?>
      <p class="section-label">タスクを選ぶと、AIが細分化した手順と最初の一歩を表示します</p>
      <?php if ($suggestions === [] && $tasks_without_plan === []): ?>
        <section class="card">
          <p class="card-title">行動提案はまだありません</p>
          <p class="card-sub">ToDoリストにタスクを登録すると、AIで計画を作れるようになります。</p>
          <a class="button" href="../todo/">ToDoリストへ</a>
        </section>
      <?php endif; ?>
      <?php foreach ($suggestions as $suggestion): ?>
        <?php
        // 完了したステップではなく、次に取り組むステップを「最初の一歩」として出す
          $next_step = find_next_step($suggestion['steps']);
          $detail_url = 'suggest.php?' . http_build_query([
              'task_id' => $suggestion['task_id'],
              'time' => $free_time_minutes,
          ]);
        ?>
        <a class="card card-link" href="<?= escape_html($detail_url) ?>">
          <div class="card-meta">
            <span class="badge"><?= escape_html($suggestion['task_title']) ?></span>
            <span class="deadline">締切 <?= escape_html(format_suggestion_deadline($suggestion['deadline'], 'n/j')) ?></span>
          </div>
          <?php if ($next_step === null): ?>
            <p class="card-title">すべてのステップが完了しました 🎉</p>
          <?php else: ?>
            <p class="card-title">最初の一歩：<?= escape_html($next_step['title']) ?></p>
            <p class="card-sub"><?= minutes_left_for_step($next_step) ?>分 ・ <?= escape_html(step_type_label($next_step['type'])) ?></p>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>

      <?php if ($tasks_without_plan !== []): ?>
        <p class="section-label">計画がまだないタスク</p>
        <?php foreach ($tasks_without_plan as $task): ?>
          <section class="card task-without-plan">
            <div class="card-meta">
              <span class="badge"><?= escape_html($task['task_title']) ?></span>
              <span class="deadline">締切 <?= escape_html(format_suggestion_deadline($task['deadline'], 'n/j')) ?></span>
            </div>
            <form class="plan-form" method="post" action="create_plan.php">
              <input type="hidden" name="csrf_token" value="<?= escape_html($csrf_token) ?>">
              <input type="hidden" name="task_id" value="<?= (int) $task['task_id'] ?>">
              <input type="hidden" name="time" value="<?= $free_time_minutes ?>">
              <input type="hidden" name="return_to" value="index">
              <button class="button" type="submit">AIで計画を作る</button>
            </form>
          </section>
        <?php endforeach; ?>
      <?php endif; ?>
    </main>
  </div>
  <script src="assets/plan_form.js"></script>
<?php
require_once __DIR__ . '/../common/ui.php';
renderFirstStepNavigation('ai', '../', $free_time_minutes);
?>
</body>
</html>