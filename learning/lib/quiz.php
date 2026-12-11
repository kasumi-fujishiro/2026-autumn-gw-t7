<?php
declare(strict_types=1);

// 空き時間の範囲と初期値は docs/decisions.md の①⇔④の取り決めに合わせる
const MIN_LEARNING_MINUTES = 1;
const MAX_LEARNING_MINUTES = 120;
const DEFAULT_LEARNING_MINUTES = 15;

const SHORT_SESSION_MAX_MINUTES = 5;
const MIDDLE_SESSION_MAX_MINUTES = 15;
const SHORT_SESSION_QUESTION_COUNT = 3;
const MIDDLE_SESSION_QUESTION_COUNT = 8;
const LONG_SESSION_QUESTION_COUNT = 12;

function normalize_learning_minutes(mixed $raw_minutes): int
{
    $minutes = filter_var($raw_minutes, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => MIN_LEARNING_MINUTES, 'max_range' => MAX_LEARNING_MINUTES],
    ]);
    return $minutes === false ? DEFAULT_LEARNING_MINUTES : $minutes;
}

function question_count_for_minutes(int $minutes): int
{
    if ($minutes <= SHORT_SESSION_MAX_MINUTES) {
        return SHORT_SESSION_QUESTION_COUNT;
    }
    if ($minutes <= MIDDLE_SESSION_MAX_MINUTES) {
        return MIDDLE_SESSION_QUESTION_COUNT;
    }
    return LONG_SESSION_QUESTION_COUNT;
}

/**
 * これまでに選んだ番号を並べた文字列（例："102"）を配列にする。
 * URLは書き換えられるので、形式や長さがおかしければ最初からやり直させる。
 */
function parse_answers(mixed $raw_answers, array $questions): array
{
    if (!is_string($raw_answers) || $raw_answers === '' || strlen($raw_answers) > count($questions)) {
        return [];
    }
    $answers = [];
    foreach (str_split($raw_answers) as $question_index => $character) {
        $choice_index = filter_var($character, FILTER_VALIDATE_INT);
        if ($choice_index === false || !isset($questions[$question_index]['choices'][$choice_index])) {
            return [];
        }
        $answers[] = $choice_index;
    }
    return $answers;
}

function count_correct_answers(array $answers, array $questions): int
{
    $correct_count = 0;
    foreach ($answers as $question_index => $choice_index) {
        if ($questions[$question_index]['answer'] === $choice_index) {
            $correct_count++;
        }
    }
    return $correct_count;
}
