<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/html.php';
require_once __DIR__ . '/lib/free_time.php';
require_once __DIR__ . '/lib/suggestion_repository.php';
require_once __DIR__ . '/lib/recommended_steps.php';

// ①のホームから time を受け取ったら、詳細画面へそのまま引き継ぐ
$free_time_minutes = normalize_free_time_minutes($_GET['time'] ?? null);
$suggestions = find_all_suggestions();
?>
<!DOCTYPE html>
<html lang="ja">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>FirstStep AI - AI行動提案</title>
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>
  <div class="app">
    <header class="app-header">
      <h1 class="app-title">AI行動提案</h1>
    </header>
    <main class="app-main">
      <p class="section-label">タスクを選ぶと、AIが細分化した手順と最初の一歩を表示します</p>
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
            <span class="deadline">締切 <?= $suggestion['deadline']->format('n/j') ?></span>
          </div>
          <?php if ($next_step === null): ?>
            <p class="card-title">すべてのステップが完了しました 🎉</p>
          <?php else: ?>
            <p class="card-title">最初の一歩：<?= escape_html($next_step['title']) ?></p>
            <p class="card-sub"><?= minutes_left_for_step($next_step) ?>分 ・ <?= escape_html(step_type_label($next_step['type'])) ?></p>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </main>
  </div>
</body>
</html>