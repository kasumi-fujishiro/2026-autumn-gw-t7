<?php
declare(strict_types=1);

// ①のホーム画面と同じ選択肢に揃える（①から④へ time をそのまま渡せるようにするため）
const FREE_TIME_CHOICES_MINUTES = [5, 15, 30, 45];
const DEFAULT_FREE_TIME_MINUTES = 15;

// ステップの状態（docs/database-design.md の task_steps.status と同じ値）
const STEP_STATUS_IN_PROGRESS = 'in_progress';
const STEP_STATUS_COMPLETED = 'completed';

/**
 * URLなどから受け取った空き時間を、決められた選択肢のどれかに揃える。
 * 選択肢以外や数字でない値は、①と同じく15分として扱う。
 */
function normalize_free_time_minutes(mixed $raw_minutes): int
{
    $minutes = filter_var($raw_minutes, FILTER_VALIDATE_INT);
    if ($minutes === false || !in_array($minutes, FREE_TIME_CHOICES_MINUTES, true)) {
        return DEFAULT_FREE_TIME_MINUTES;
    }
    return $minutes;
}

/**
 * そのステップを終えるのに、あと何分かかるか。
 * 途中のステップは残り時間を使う。残り時間が未設定のときは予定の分数を使う（DB設計で決めた扱い）。
 */
function minutes_left_for_step(array $step): int
{
    if ($step['status'] === STEP_STATUS_IN_PROGRESS) {
        return $step['remaining_minutes'] ?? $step['minutes'];
    }
    return $step['minutes'];
}

/**
 * 完了していないステップを先頭から順に、合計時間が空き時間に収まる分だけを返す。
 * 途中のステップを飛ばさないのは、細分化したステップは順番に進める前提だから。
 */
function select_steps_within_free_time(array $steps, int $free_time_minutes): array
{
    $selected_steps = [];
    $total_minutes = 0;
    foreach ($steps as $step) {
        if ($step['status'] === STEP_STATUS_COMPLETED) {
            continue;
        }
        $total_minutes += minutes_left_for_step($step);
        if ($total_minutes > $free_time_minutes) {
            break;
        }
        $selected_steps[] = $step;
    }
    return $selected_steps;
}