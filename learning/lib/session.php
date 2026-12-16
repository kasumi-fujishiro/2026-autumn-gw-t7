<?php
declare(strict_types=1);

require_once __DIR__ . '/../../common/user.php';
require_once __DIR__ . '/../../database/repositories/learning.php';
require_once __DIR__ . '/quiz.php';

const LEARNING_CSRF_TOKEN_BYTES = 32;
const LEARNING_MAX_QUESTIONS = 100;

/**
 * DBに保存されたクイズ教材を検証する。
 */
function decodeLearningQuestions(string $content): ?array
{
    try {
        $questions = json_decode(
            $content,
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    } catch (JsonException $exception) {
        return null;
    }

    if (
        !is_array($questions)
        || !array_is_list($questions)
        || count($questions) < 1
        || count($questions) > LEARNING_MAX_QUESTIONS
    ) {
        return null;
    }

    foreach ($questions as $question) {
        if (
            !is_array($question)
            || !is_string($question['question'] ?? null)
            || trim($question['question']) === ''
            || !is_array($question['choices'] ?? null)
            || !array_is_list($question['choices'])
            || count($question['choices']) < 2
            || count($question['choices']) > 10
            || !is_int($question['answer'] ?? null)
            || !isset($question['choices'][$question['answer']])
            || !is_string($question['explanation'] ?? null)
        ) {
            return null;
        }

        foreach ($question['choices'] as $choice) {
            if (!is_string($choice) || trim($choice) === '') {
                return null;
            }
        }
    }

    return $questions;
}

/**
 * 本人が利用可能なクイズ教材を取得する。
 */
function findLearningQuiz(
    PDO $pdo,
    int $userId,
    int $stepId
): ?array {
    $contents = learningGetStepContents(
        $pdo,
        $userId,
        $stepId
    );

    foreach ($contents as $content) {
        if ($content['content_type'] !== 'quiz') {
            continue;
        }

        $questions = decodeLearningQuestions(
            $content['content']
        );

        if ($questions !== null) {
            return [
                'content_id' => (int)$content['id'],
                'title' => $content['title'],
                'questions' => $questions,
            ];
        }
    }

    return null;
}

function getLearningCsrfToken(): string
{
    if (!is_string($_SESSION['learning_csrf_token'] ?? null)) {
        $_SESSION['learning_csrf_token'] = bin2hex(
            random_bytes(LEARNING_CSRF_TOKEN_BYTES)
        );
    }

    return $_SESSION['learning_csrf_token'];
}

function validateLearningCsrfToken(mixed $token): bool
{
    $expected = $_SESSION['learning_csrf_token'] ?? null;

    return is_string($expected)
        && is_string($token)
        && hash_equals($expected, $token);
}

/**
 * 学習開始をDBに記録し、回答管理を初期化する。
 */
function startLearningQuiz(
    PDO $pdo,
    int $userId,
    int $stepId,
    array $quiz,
    int $minutes
): bool {
    $questions = array_slice(
        $quiz['questions'],
        0,
        question_count_for_minutes($minutes)
    );

    if ($questions === []) {
        return false;
    }

    $historyId = learningStart(
        $pdo,
        $userId,
        $quiz['content_id'],
        time()
    );

    if ($historyId === null) {
        return false;
    }

    $_SESSION['learning_quiz'] = [
        'user_id' => $userId,
        'step_id' => $stepId,
        'content_id' => $quiz['content_id'],
        'history_id' => $historyId,
        'title' => $quiz['title'],
        'minutes' => $minutes,
        'questions' => $questions,
        'answers' => [],
        'feedback' => false,
        'completed' => false,
    ];

    return true;
}

/**
 * 回答を順番に記録する。
 */
function answerLearningQuiz(
    array &$state,
    int $questionIndex,
    int $choiceIndex
): bool {
    if ($state['completed'] || $state['feedback']) {
        return false;
    }

    $expectedIndex = count($state['answers']);

    if (
        $questionIndex !== $expectedIndex
        || !isset(
            $state['questions'][$questionIndex]
                ['choices'][$choiceIndex]
        )
    ) {
        return false;
    }

    $state['answers'][] = $choiceIndex;
    $state['feedback'] = true;

    return true;
}

/**
 * 全問回答後に採点結果を保存する。
 */
function finishLearningQuiz(
    PDO $pdo,
    int $userId,
    array &$state
): bool {
    if ($state['user_id'] !== $userId) {
        return false;
    }

    if ($state['completed']) {
        return true;
    }

    $questions = $state['questions'];
    $answers = $state['answers'];

    if (count($answers) !== count($questions)) {
        return false;
    }

    $result = json_encode([
        'correct_count' => count_correct_answers(
            $answers,
            $questions
        ),
        'total_count' => count($questions),
        'answers' => $answers,
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

    $saved = learningComplete(
        $pdo,
        $userId,
        $state['history_id'],
        $result,
        time()
    );

    if (!$saved) {
        // DB保存直後に通信が中断された場合にも、
        // 同じ学習結果を重複保存しない。
        $history = learningGetHistoryEntry(
            $pdo,
            $userId,
            $state['history_id']
        );

        if (
            $history === null
            || $history['completed_at'] === null
            || $history['result'] !== $result
        ) {
            return false;
        }
    }

    $state['completed'] = true;
    $state['feedback'] = false;

    return true;
}
