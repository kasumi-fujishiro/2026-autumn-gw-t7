<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/session.php';
require_once __DIR__ . '/../../ai-suggest/tests/test_helper.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

// 通常の開発用DBを変更しないよう、独立したDBを使用する。
$testDir = sys_get_temp_dir()
    . '/firststep-learning-test-' . bin2hex(random_bytes(12));

if (!mkdir($testDir, 0700)) {
    throw new RuntimeException('テスト環境の作成に失敗しました。');
}

register_shutdown_function(static function () use ($testDir): void {
    foreach (glob($testDir . '/*') ?: [] as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    rmdir($testDir);
});

putenv('DB_PATH=' . $testDir . '/app.sqlite');

$command = escapeshellarg(PHP_BINARY) . ' '
    . escapeshellarg(__DIR__ . '/../../database/init.php');

exec($command, $output, $exitCode);

if ($exitCode !== 0) {
    throw new RuntimeException('テストDBの初期化に失敗しました。');
}

$pdo = getCommonPdo();
$now = time();

$userId = createCommonUser($pdo, $now);
$otherUserId = createCommonUser($pdo, $now);

$questions = require __DIR__ . '/../data/dummy_quiz.php';
$json = json_encode($questions, JSON_THROW_ON_ERROR);

assert_same(
    $questions,
    decodeLearningQuestions($json),
    '正常なJSON教材を取得できる'
);

assert_same(
    null,
    decodeLearningQuestions('invalid json'),
    '不正なJSONを拒否する'
);

assert_same(
    null,
    decodeLearningQuestions('[]'),
    '空の教材を拒否する'
);

$invalid = $questions;
$invalid[0]['answer'] = 99;

assert_same(
    null,
    decodeLearningQuestions(
        json_encode($invalid, JSON_THROW_ON_ERROR)
    ),
    '存在しない正解番号を拒否する'
);

$_SESSION = [];
$token = getLearningCsrfToken();

assert_same(64, strlen($token), 'CSRFトークンの長さ');
assert_same(true, validateLearningCsrfToken($token), '正しいCSRF');
assert_same(false, validateLearningCsrfToken('invalid'), '不正なCSRF');
assert_same(false, validateLearningCsrfToken(null), 'CSRFなし');
assert_same(false, validateLearningCsrfToken([]), '配列形式のCSRF');

$contentId = learningSaveSharedContent(
    $pdo,
    'VPCクイズ',
    'quiz',
    $json,
    $now
);

$quiz = [
    'content_id' => $contentId,
    'title' => 'VPCクイズ',
    'questions' => $questions,
];

assert_same(
    true,
    startLearningQuiz($pdo, $userId, 0, $quiz, 5),
    '学習開始を記録できる'
);

$state = $_SESSION['learning_quiz'];
$historyId = $state['history_id'];

assert_same(
    3,
    count($state['questions']),
    '5分コースは3問'
);

assert_same(
    true,
    learningGetHistoryEntry($pdo, $userId, $historyId) !== null,
    '本人の学習履歴を取得できる'
);

assert_same(
    null,
    learningGetHistoryEntry($pdo, $otherUserId, $historyId),
    '他人の学習履歴を取得できない'
);

assert_same(
    false,
    answerLearningQuiz($state, 1, 0),
    '回答順序の飛ばしを拒否する'
);

assert_same(
    false,
    answerLearningQuiz($state, 0, 99),
    '存在しない選択肢を拒否する'
);

assert_same(
    false,
    finishLearningQuiz($pdo, $userId, $state),
    '未回答の状態では完了できない'
);

assert_same(
    true,
    answerLearningQuiz($state, 0, 0),
    '1問目の回答を保存できる'
);

assert_same(
    false,
    answerLearningQuiz($state, 0, 0),
    '同じ回答の二重送信を拒否する'
);

$state['feedback'] = false;

assert_same(
    true,
    answerLearningQuiz($state, 1, 1),
    '2問目の回答を保存できる'
);

$state['feedback'] = false;

assert_same(
    true,
    answerLearningQuiz($state, 2, 0),
    '3問目の回答を保存できる'
);

assert_same(
    false,
    finishLearningQuiz($pdo, $otherUserId, $state),
    '他人による学習完了を拒否する'
);

assert_same(
    true,
    finishLearningQuiz($pdo, $userId, $state),
    '学習結果をDBに保存できる'
);

$history = learningGetHistoryEntry($pdo, $userId, $historyId);
$result = json_decode($history['result'], true);

assert_same(2, $result['correct_count'], '正解数は2問');
assert_same(3, $result['total_count'], '出題数は3問');
assert_same([0, 1, 0], $result['answers'], '回答が保存されている');

assert_same(
    true,
    $history['completed_at'] !== null,
    '学習終了日時が保存されている'
);

assert_same(
    true,
    (int)$history['elapsed_seconds'] >= 0,
    '経過時間が保存されている'
);

assert_same(
    true,
    finishLearningQuiz($pdo, $userId, $state),
    '完了済みの処理を安全に再実行できる'
);

$state['completed'] = false;

assert_same(
    true,
    finishLearningQuiz($pdo, $userId, $state),
    'DB保存後の再試行にも対応できる'
);

assert_same(
    1,
    count(learningGetHistory($pdo, $userId)),
    '学習履歴が重複していない'
);

finish_tests();
