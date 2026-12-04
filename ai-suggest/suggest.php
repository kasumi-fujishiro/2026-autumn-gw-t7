<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/html.php';
require_once __DIR__ . '/lib/free_time.php';
require_once __DIR__ . '/lib/suggestion_repository.php';

const HTTP_STATUS_NOT_FOUND = 404;

// URLの値はそのまま信用せず、整数かどうか確かめてから使う
$task_id = filter_var($_GET['task_id'] ?? null, FILTER_VALIDATE_INT);
$suggestion = $task_id === false ? null : find_suggestion_by_task_id($task_id);
$free_time_minutes = normalize_free_time_minutes($_GET['time'] ?? null);

if ($suggestion === null) {
    http_response_code(HTTP_STATUS_NOT_FOUND);
    $doable_step_orders = [];
} else {
    $doable_steps = select_steps_within_free_time($suggestion['steps'], $free_time_minutes);
    $doable_step_orders = array_column($doable_steps, 'order');
}

$back_url = 'index.php?' . http_build_query(['time' => $free_time_minutes]);
?>
<!DOCTYPE html>
<html lang="ja">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>FirstStep AI - 提案の詳細</title>
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>
  <div class="app">
    <header class="app-header">
      <a class="back-link" href="<?= escape_html($back_url) ?>" aria-label="タスク選択へ戻る">←</a>
      <h1 class="app-title">AI行動提案</h1>
    </header>
    <main class="app-main">
    <?php if ($suggestion === null): ?>
      <section class="card">
        <p class="card-title">タスクが見つかりません</p>
        <p class="card-sub">削除されたか、URLが間違っている可能性があります。</p>
        <a class="button" href="<?= escape_html($back_url) ?>">タスク選択へ戻る</a>
      </section>
    <?php else: ?>
      <?php $first_step = $suggestion['steps'][0]; ?>
      <section>
        <h2 class="task-title"><?= escape_html($suggestion['task_title']) ?></h2>
        <p class="deadline">締切 <?= $suggestion['deadline']->format('Y年n月j日') ?></p>
      </section>

      <p class="section-label">AIが準備した最初の一歩</p>
      <section class="card card-first-step">
        <span class="badge"><?= $first_step['minutes'] ?>分 ・ <?= escape_html(step_type_label($first_step['type'])) ?></span>
        <p class="card-title"><?= escape_html($first_step['title']) ?></p>
        <p class="card-sub"><?= escape_html($suggestion['first_step_reason']) ?></p>
      </section>

      <p class="section-label">今の空き時間</p>
      <nav class="time-choices">
        <?php foreach (FREE_TIME_CHOICES_MINUTES as $choice_minutes): ?>
          <?php
            $choice_url = 'suggest.php?' . http_build_query([
                'task_id' => $suggestion['task_id'],
                'time' => $choice_minutes,
            ]);
            $choice_class = $choice_minutes === $free_time_minutes ? 'time-choice is-active' : 'time-choice';
          ?>
          <a class="<?= $choice_class ?>" href="<?= escape_html($choice_url) ?>"><?= $choice_minutes ?>分</a>
        <?php endforeach; ?>
      </nav>

      <p class="section-label">細分化したステップ（<?= $free_time_minutes ?>分でできるものを強調）</p>
      <?php if ($doable_step_orders === []): ?>
        <p class="notice">この時間でできる一歩はまだありません。</p>
      <?php endif; ?>
      <ol class="step-list">
        <?php foreach ($suggestion['steps'] as $step): ?>
          <?php $step_class = in_array($step['order'], $doable_step_orders, true) ? 'step is-doable' : 'step'; ?>
          <li class="<?= $step_class ?>">
            <span class="step-order"><?= $step['order'] ?></span>
            <span class="step-title"><?= escape_html($step['title']) ?></span>
            <span class="step-minutes"><?= $step['minutes'] ?>分</span>
          </li>
        <?php endforeach; ?>
      </ol>

      <p class="section-label">今後の方針</p>
      <section class="card">
        <p class="card-sub"><?= escape_html($suggestion['direction']) ?></p>
      </section>
    <?php endif; ?>
    </main>
  </div>
</body>
</html>