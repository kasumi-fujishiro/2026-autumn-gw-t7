<?php
declare(strict_types=1);

require_once __DIR__ . '/../ai-suggest/lib/html.php';
require_once __DIR__ . '/lib/quiz.php';

$minutes = normalize_learning_minutes($_GET['time'] ?? null);
$all_questions = require __DIR__ . '/data/dummy_quiz.php';
$questions = array_slice($all_questions, 0, question_count_for_minutes($minutes));
$total_count = count($questions);

// 回答はURLに持たせる。まだ何も保存しないので、セッションやDBは使わない
$answers = parse_answers($_GET['answers'] ?? null, $questions);
$answered_count = count($answers);

if ($answered_count > 0 && ($_GET['view'] ?? null) === 'feedback') {
    $screen = 'feedback';
} elseif ($answered_count === $total_count) {
    $screen = 'result';
} else {
    $screen = 'question';
}

function quiz_url(int $minutes, array $answers = [], bool $shows_feedback = false): string
{
    $parameters = ['time' => $minutes];
    if ($answers !== []) {
        $parameters['answers'] = implode('', $answers);
    }
    if ($shows_feedback) {
        $parameters['view'] = 'feedback';
    }
    return 'index.php?' . http_build_query($parameters);
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>FirstStep AI - 学習</title>
  <link rel="stylesheet" href="../ai-suggest/assets/style.css">
  <link rel="stylesheet" href="style.css">
</head>
<body>
  <div class="app">
    <header class="app-header">
      <a class="back-link" href="../home.php?time=<?= $minutes ?>" aria-label="ホームへ戻る">←</a>
      <h1 class="app-title">VPCクイズ</h1>
    </header>
    <main class="app-main">
    <?php if ($screen === 'question'): ?>
      <?php $question = $questions[$answered_count]; ?>
      <p class="section-label"><?= $minutes ?>分コース ・ <?= $answered_count + 1 ?> / <?= $total_count ?>問目</p>
      <section class="card">
        <p class="card-title"><?= escape_html($question['question']) ?></p>
      </section>
      <?php foreach ($question['choices'] as $choice_index => $choice): ?>
        <a class="card card-link" href="<?= escape_html(quiz_url($minutes, [...$answers, $choice_index], true)) ?>"><?= escape_html($choice) ?></a>
      <?php endforeach; ?>
    <?php elseif ($screen === 'feedback'): ?>
      <?php
        $question = $questions[$answered_count - 1];
        $is_correct = $answers[$answered_count - 1] === $question['answer'];
      ?>
      <p class="section-label"><?= $answered_count ?> / <?= $total_count ?>問目</p>
      <section class="card <?= $is_correct ? 'is-correct' : 'is-wrong' ?>">
        <p class="card-title"><?= $is_correct ? '⭕ 正解' : '❌ 不正解' ?></p>
        <p class="card-sub"><?= escape_html($question['question']) ?></p>
        <p class="card-title">答え：<?= escape_html($question['choices'][$question['answer']]) ?></p>
        <p class="card-sub"><?= escape_html($question['explanation']) ?></p>
      </section>
      <a class="button" href="<?= escape_html(quiz_url($minutes, $answers)) ?>"><?= $answered_count === $total_count ? '結果を見る' : '次の問題へ' ?></a>
    <?php else: ?>
      <section class="card card-first-step">
        <p class="card-title"><?= $total_count ?>問中 <?= count_correct_answers($answers, $questions) ?>問正解</p>
        <p class="card-sub">おつかれさまでした。最初の一歩は完了です。</p>
      </section>
      <a class="button" href="<?= escape_html(quiz_url($minutes)) ?>">もう一度解く</a>
      <a class="button" href="../home.php?time=<?= $minutes ?>">ホームへ戻る</a>
    <?php endif; ?>
    </main>
  </div>
</body>
</html>
