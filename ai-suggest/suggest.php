<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/user.php';
require_once __DIR__ . '/lib/html.php';
require_once __DIR__ . '/lib/free_time.php';
require_once __DIR__ . '/lib/suggestion_repository.php';
// 「完了していない最初のステップ」を選ぶ処理は、ホーム向けと同じものを使う
require_once __DIR__ . '/lib/recommended_steps.php';
require_once __DIR__ . '/../learning/lib/session.php';
require_once __DIR__ . '/lib/csrf.php';

const HTTP_STATUS_NOT_FOUND = 404;

// URLの値はそのまま信用せず、整数かどうか確かめてから使う
$task_id = filter_var($_GET['task_id'] ?? null, FILTER_VALIDATE_INT);
// create_plan.php で作り直しに失敗して戻ってきたときだけ、お知らせを出す
$has_plan_error = isset($_GET['plan_error']);

try {
    $user_id = getCurrentUserId();
    $suggestion = $task_id === false || $task_id <= 0
        ? null
        : find_suggestion_by_task_id($user_id, $task_id);
    $task_without_plan = null;

    if ($suggestion === null && $task_id !== false && $task_id > 0) {
        $task = plannerGetTask(getCommonPdo(), $user_id, $task_id);

        if ($task !== null
            && in_array($task['status'], ['pending', 'in_progress'], true)
        ) {
            $task_without_plan = $task;
        }
    }

    $csrf_token = get_ai_suggest_csrf_token();
} catch (RuntimeException | PDOException $exception) {
    http_response_code(500);
    exit('行動提案を取得できませんでした。');
}
$free_time_minutes = normalize_free_time_minutes(
    $_GET['time'] ?? $_SESSION['firststep_ui_time'] ?? null
);

if ($suggestion === null) {
    if ($task_without_plan === null) {
        http_response_code(HTTP_STATUS_NOT_FOUND);
    }
    $doable_step_orders = [];
} else {
    $next_step = find_next_step($suggestion['steps']);
    $doable_steps = select_steps_within_free_time($suggestion['steps'], $free_time_minutes);
    $doable_step_orders = array_column($doable_steps, 'order');
}

$quizUrls = [];

if ($suggestion !== null) {
    try {
        $pdo = getCommonPdo();

        foreach ($suggestion['steps'] as $step) {
            if (
                $step['type'] !== 'quiz'
                || $step['status'] === STEP_STATUS_COMPLETED
                || !in_array($step['order'], $doable_step_orders, true)
            ) {
                continue;
            }

            if (findLearningQuiz($pdo, $user_id, $step['step_id']) !== null) {
                $quizUrls[$step['step_id']] =
                    '../learning/index.php?' . http_build_query([
                        'step_id' => $step['step_id'],
                        'time' => minutes_left_for_step($step),
                    ]);
            }
        }
    } catch (RuntimeException $exception) {
        error_log('Learning content lookup failed.');
    }
}

$back_url = 'index.php?' . http_build_query(['time' => $free_time_minutes]);
?>
<!DOCTYPE html>
<html lang="ja">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title>FirstStep AI - 提案の詳細</title>
  <link rel="stylesheet" href="assets/style.css">
  <link rel="stylesheet" href="../common/ui.css">
</head>
<body class="firststep-ui firststep-content <?= ($_SESSION['firststep_ui_mode'] ?? 'morning') === 'evening' ? 'evening-mode' : '' ?>">
  <div class="app">
    <header class="app-header">
      <a class="back-link" href="<?= escape_html($back_url) ?>" aria-label="タスク選択へ戻る">←</a>
      <h1 class="app-title">AI行動提案</h1>
    </header>
    <main class="app-main">
    <?php if ($task_without_plan !== null): ?>
      <?php if ($has_plan_error): ?>
        <p class="notice notice-error">計画を作れませんでした。時間をおいてもう一度お試しください。</p>
      <?php endif; ?>

      <section>
        <h2 class="task-title"><?= escape_html($task_without_plan['title']) ?></h2>
        <p class="deadline">締切 <?= escape_html(format_suggestion_deadline(
            $task_without_plan['deadline'] === null
                ? null
                : (int) $task_without_plan['deadline'],
            'Y年n月j日'
        )) ?></p>
      </section>

      <section class="card task-without-plan">
        <p class="card-title">まだ行動計画が作成されていません</p>
        <p class="card-sub">AIがタスクの内容や締切をもとに、取り組む手順を提案します。</p>

        <form class="plan-form" method="post" action="create_plan.php">
          <input type="hidden" name="csrf_token" value="<?= escape_html($csrf_token) ?>">
          <input type="hidden" name="task_id" value="<?= (int) $task_without_plan['id'] ?>">
          <input type="hidden" name="time" value="<?= $free_time_minutes ?>">
          <input type="hidden" name="return_to" value="suggest">
          <button class="button" type="submit">AIで計画を作る</button>
        </form>
      </section>

      <a class="button" href="../project/pages/info.php?task_id=<?= (int) $task_without_plan['id'] ?>">
        AIが収集した情報を見る
      </a>

    <?php elseif ($suggestion === null): ?>
      <section class="card">
        <p class="card-title">タスクが見つかりません</p>
        <p class="card-sub">削除されたか、URLが間違っている可能性があります。</p>
        <a class="button" href="<?= escape_html($back_url) ?>">タスク選択へ戻る</a>
      </section>
    <?php else: ?>
      <?php if ($has_plan_error): ?>
        <p class="notice notice-error">計画を作り直せませんでした。時間をおいてもう一度お試しください。</p>
      <?php endif; ?>
      <section>
        <h2 class="task-title"><?= escape_html($suggestion['task_title']) ?></h2>
        <p class="deadline">締切 <?= escape_html(format_suggestion_deadline($suggestion['deadline'], 'Y年n月j日')) ?></p>
      </section>

      <p class="section-label">AIが準備した最初の一歩</p>
      <?php if ($next_step === null): ?>
        <section class="card">
          <p class="card-title">すべてのステップが完了しました 🎉</p>
        </section>
      <?php elseif ($next_step['status'] === STEP_STATUS_IN_PROGRESS): ?>
        <section class="card card-first-step is-resume">
          <span class="badge">続きから・残り<?= minutes_left_for_step($next_step) ?>分 ・ <?= escape_html(step_type_label($next_step['type'])) ?></span>
          <p class="card-title"><?= escape_html($next_step['title']) ?></p>
          <p class="card-sub"><?= escape_html($next_step['reason'] ?? '') ?></p>
        </section>
      <?php else: ?>
        <section class="card card-first-step">
          <span class="badge"><?= $next_step['minutes'] ?>分 ・ <?= escape_html(step_type_label($next_step['type'])) ?></span>
          <p class="card-title"><?= escape_html($next_step['title']) ?></p>
          <p class="card-sub"><?= escape_html($next_step['reason'] ?? '') ?></p>
        </section>
      <?php endif; ?>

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
      <?php if ($next_step !== null && $doable_step_orders === []): ?>
        <p class="notice">この時間でできる一歩はまだありません。</p>
      <?php endif; ?>
      <ol class="step-list">
        <?php foreach ($suggestion['steps'] as $step): ?>
          <?php
            $step_class = match (true) {
                $step['status'] === STEP_STATUS_COMPLETED => 'step is-completed',
                in_array($step['order'], $doable_step_orders, true) => 'step is-doable',
                default => 'step',
            };
          ?>
          <li class="<?= $step_class ?>">
            <?php if ($step['status'] === STEP_STATUS_COMPLETED): ?>
              <span class="step-order" aria-label="完了">✓</span>
            <?php else: ?>
              <span class="step-order"><?= $step['order'] ?></span>
            <?php endif; ?>
            <span class="step-title">
              <?= escape_html($step['title']) ?>
              <?php if (isset($quizUrls[$step['step_id']])): ?>
                <a href="<?= escape_html($quizUrls[$step['step_id']]) ?>">
                  クイズを開く
                </a>
              <?php endif; ?>
            </span>
            <?php if ($step['status'] === STEP_STATUS_IN_PROGRESS): ?>
              <span class="step-minutes step-in-progress">途中・残り<?= minutes_left_for_step($step) ?>分</span>
            <?php else: ?>
              <span class="step-minutes"><?= $step['minutes'] ?>分</span>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ol>

      <a class="button" href="../project/pages/info.php?task_id=<?= (int)$suggestion['task_id'] ?>">
        AIが収集した情報を見る
      </a>

      <p class="section-label">今後の方針</p>
      <section class="card">
        <p class="card-sub"><?= escape_html($suggestion['direction']) ?></p>
      </section>

      <!-- 作り直すと新しい計画として保存され、古い計画（と進み具合）は表示されなくなる -->
      <form class="plan-form" method="post" action="create_plan.php"
            data-confirm="計画を作り直しますか？今の進み具合は新しい計画に引き継がれません。">
        <input type="hidden" name="csrf_token" value="<?= escape_html($csrf_token) ?>">
        <input type="hidden" name="task_id" value="<?= (int) $suggestion['task_id'] ?>">
        <input type="hidden" name="time" value="<?= $free_time_minutes ?>">
        <input type="hidden" name="return_to" value="suggest">
        <button class="button button-secondary" type="submit">AIで計画を作り直す</button>
      </form>
    <?php endif; ?>
    </main>
  </div>
  <script src="assets/plan_form.js"></script>
<?php
require_once __DIR__ . '/../common/ui.php';
$resumeUrl = $suggestion !== null || $task_without_plan !== null
    ? 'ai-suggest/suggest.php?' . http_build_query([
        'task_id' => $task_id,
        'time' => $free_time_minutes,
    ])
    : null;

renderFirstStepNavigation(
    'ai',
    '../',
    $free_time_minutes,
    $resumeUrl
);
?>
</body>
</html>