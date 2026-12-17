<?php
declare(strict_types=1);

require_once __DIR__ . '/../ai-suggest/lib/html.php';
require_once __DIR__ . '/lib/quiz.php';
require_once __DIR__ . '/lib/session.php';
require_once __DIR__ . '/lib/quiz_generator.php';

$minutes = normalize_learning_minutes($_GET['time'] ?? null);
$all_questions = require __DIR__ . '/data/dummy_quiz.php';
$questions = array_slice($all_questions, 0, question_count_for_minutes($minutes));
$total_count = count($questions);
$integrated = array_key_exists('step_id', $_GET);
$learningError = null;
$state = null;
$quizTitle = 'VPCクイズ';
$needsGeneration = false;
$generationError = null;

if ($integrated) {
    try {
        $userId = getCurrentUserId();
        $pdo = getCommonPdo();

        $stepId = filter_var(
            $_GET['step_id'],
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($stepId === false) {
            http_response_code(400);
            exit('ステップIDが不正です。');
        }

        $quiz = findLearningQuiz($pdo, $userId, $stepId);

        $csrfToken = getLearningCsrfToken();

        if ($quiz === null) {
            $stepContext = findQuizStepContext($pdo, $userId, $stepId);

            if ($stepContext === null) {
                http_response_code(404);
                exit('利用可能なクイズ教材がありません。');
            }

            $needsGeneration = true;
            $quizTitle = $stepContext['step_title'];

            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                if (
                    !validateLearningCsrfToken($_POST['csrf_token'] ?? null)
                    || ($_POST['action'] ?? '') !== 'generate'
                ) {
                    http_response_code(403);
                    exit('不正なリクエストです。');
                }

                // 開くたびではなく、ボタンを押したときだけGeminiを呼ぶ（利用枠を使いすぎないため）
                $generation = generate_and_save_quiz($pdo, $userId, $stepId);

                if ($generation['ok']) {
                    header(
                        'Location: index.php?' . http_build_query([
                            'time' => $minutes,
                            'step_id' => $stepId,
                        ]),
                        true,
                        303
                    );
                    exit;
                }

                $generationError = $generation['error'];
            }
        } else {
            $quizTitle = $quiz['title'];
        }
        $state = $needsGeneration ? null : ($_SESSION['learning_quiz'] ?? null);

        if (
            !is_array($state)
            || $state['user_id'] !== $userId
            || $state['step_id'] !== $stepId
        ) {
            $state = null;
        }

        if (!$needsGeneration && $_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!validateLearningCsrfToken($_POST['csrf_token'] ?? null)) {
                http_response_code(403);
                exit('不正なリクエストです。');
            }

            $action = $_POST['action'] ?? '';

            if ($action === 'start') {
                if ($state !== null && !$state['completed']) {
                    http_response_code(409);
                    exit('学習中のクイズがあります。');
                }

                if (!startLearningQuiz($pdo, $userId, $stepId, $quiz, $minutes)) {
                    throw new RuntimeException('学習開始に失敗しました。');
                }
            } elseif ($state !== null) {
                if (
                    ($_POST['history_id'] ?? null)
                    !== (string)$state['history_id']
                ) {
                    http_response_code(409);
                    exit('学習画面を再読み込みしてください。');
                }

                if ($action === 'answer') {
                    $questionIndex = filter_var(
                        $_POST['question_index'] ?? null,
                        FILTER_VALIDATE_INT
                    );
                    $choiceIndex = filter_var(
                        $_POST['choice_index'] ?? null,
                        FILTER_VALIDATE_INT
                    );

                    if (
                        $questionIndex === false
                        || $choiceIndex === false
                        || !answerLearningQuiz($state, $questionIndex, $choiceIndex)
                    ) {
                        http_response_code(400);
                        exit('回答が不正です。');
                    }
                } elseif ($action === 'next') {
                    if (!$state['feedback'] || $state['completed']) {
                        http_response_code(409);
                        exit('学習画面を再読み込みしてください。');
                    }

                    if (count($state['answers']) === count($state['questions'])) {
                        if (!finishLearningQuiz($pdo, $userId, $state)) {
                            throw new RuntimeException('学習結果の保存に失敗しました。');
                        }
                    } else {
                        $state['feedback'] = false;
                    }
                } else {
                    http_response_code(400);
                    exit('操作が不正です。');
                }

                $_SESSION['learning_quiz'] = $state;
            } else {
                http_response_code(400);
                exit('学習を開始してください。');
            }

            header(
                'Location: index.php?' . http_build_query([
                    'time' => $minutes,
                    'step_id' => $stepId,
                ]),
                true,
                303
            );
            exit;
        }
    } catch (Throwable $exception) {
        error_log('Learning integration failed.');
        http_response_code(500);
        exit('学習データの処理に失敗しました。');
    }
}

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

if ($integrated) {
    if ($needsGeneration) {
        $screen = 'generate';
    } elseif ($state === null) {
        $screen = 'start';
    } else {
        $questions = $state['questions'];
        $answers = $state['answers'];
        $minutes = $state['minutes'];
        $quizTitle = $state['title'];
        $total_count = count($questions);
        $answered_count = count($answers);

        $screen = $state['completed']
            ? 'result'
            : ($state['feedback'] ? 'feedback' : 'question');
    }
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
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title>FirstStep AI - 学習</title>
  <link rel="stylesheet" href="../ai-suggest/assets/style.css">
  <link rel="stylesheet" href="style.css">
  <link rel="stylesheet" href="../common/ui.css">
</head>
<body class="firststep-ui firststep-content <?= ($_SESSION['firststep_ui_mode'] ?? 'morning') === 'evening' ? 'evening-mode' : '' ?>">
  <div class="app">
    <header class="app-header">
      <a class="back-link" href="../home.php" aria-label="ホームへ戻る">←</a>
      <h1 class="app-title"><?= escape_html($quizTitle) ?></h1>
    </header>
    <main class="app-main">
    <?php if ($total_count > 0 && $screen !== 'start' && $screen !== 'generate'): ?>
      <div class="firststep-learning-progress">
        <div class="firststep-progress-label">
          <span>学習の進捗</span>
          <span><?= $answered_count ?> / <?= $total_count ?>問</span>
        </div>
        <progress value="<?= $answered_count ?>"
                  max="<?= $total_count ?>"
                  aria-label="学習の進捗"></progress>
      </div>
    <?php endif; ?>
    <?php if ($screen === 'generate'): ?>
      <section class="card">
        <p class="card-title"><?= escape_html($quizTitle) ?></p>
        <p class="card-sub">このステップのクイズはまだありません。AIで作ります（10〜30秒ほどかかります）。</p>
      </section>
      <?php if ($generationError !== null): ?>
        <p class="notice"><?= escape_html($generationError) ?>。もう一度お試しください。</p>
      <?php endif; ?>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= escape_html($csrfToken) ?>">
        <input type="hidden" name="action" value="generate">
        <button class="button" type="submit">AIでクイズを作る</button>
      </form>
    <?php elseif ($screen === 'start'): ?>
      <section class="card">
        <p class="card-title"><?= escape_html($quizTitle) ?></p>
        <p class="card-sub"><?= $minutes ?>分コース</p>
      </section>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= escape_html($csrfToken) ?>">
        <input type="hidden" name="action" value="start">
        <button class="button" type="submit">学習を開始する</button>
      </form>
    <?php elseif ($screen === 'question'): ?>
      <?php $question = $questions[$answered_count]; ?>
      <p class="section-label"><?= $minutes ?>分コース ・ <?= $answered_count + 1 ?> / <?= $total_count ?>問目</p>
      <section class="card">
        <p class="card-title"><?= escape_html($question['question']) ?></p>
      </section>
      <?php foreach ($question['choices'] as $choice_index => $choice): ?>
        <?php if ($integrated): ?>
          <form method="post">
            <input type="hidden" name="csrf_token" value="<?= escape_html($csrfToken) ?>">
            <input type="hidden" name="action" value="answer">
            <input type="hidden" name="history_id" value="<?= $state['history_id'] ?>">
            <input type="hidden" name="question_index" value="<?= $answered_count ?>">
            <button class="card card-link" type="submit" name="choice_index" value="<?= $choice_index ?>"><?= escape_html($choice) ?></button>
          </form>
        <?php else: ?>
          <a class="card card-link" href="<?= escape_html(quiz_url($minutes, [...$answers, $choice_index], true)) ?>"><?= escape_html($choice) ?></a>
        <?php endif; ?>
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
      <?php if ($integrated): ?>
        <form method="post">
          <input type="hidden" name="csrf_token" value="<?= escape_html($csrfToken) ?>">
          <input type="hidden" name="action" value="next">
          <input type="hidden" name="history_id" value="<?= $state['history_id'] ?>">
          <button class="button" type="submit"><?= $answered_count === $total_count ? '結果を見る' : '次の問題へ' ?></button>
        </form>
      <?php else: ?>
        <a class="button" href="<?= escape_html(quiz_url($minutes, $answers)) ?>"><?= $answered_count === $total_count ? '結果を見る' : '次の問題へ' ?></a>
      <?php endif; ?>
    <?php else: ?>
      <section class="card card-first-step">
        <p class="card-title"><?= $total_count ?>問中 <?= count_correct_answers($answers, $questions) ?>問正解</p>
        <p class="card-sub">おつかれさまでした。最初の一歩は完了です。</p>
      </section>
      <?php if ($integrated): ?>
        <form method="post">
          <input type="hidden" name="csrf_token" value="<?= escape_html($csrfToken) ?>">
          <input type="hidden" name="action" value="start">
          <button class="button" type="submit">もう一度解く</button>
        </form>
      <?php else: ?>
        <a class="button" href="<?= escape_html(quiz_url($minutes)) ?>">もう一度解く</a>
      <?php endif; ?>
      <a class="button" href="../home.php">ホームへ戻る</a>
    <?php endif; ?>
    </main>
  </div>
<?php
require_once __DIR__ . '/../common/ui.php';
$resumeUrl = $integrated && $screen !== 'result'
    ? 'learning/index.php?' . http_build_query([
        'step_id' => $stepId,
        'time' => $minutes,
    ])
    : null;

renderFirstStepNavigation('ai', '../', $minutes, $resumeUrl);
?>
</body>
</html>
