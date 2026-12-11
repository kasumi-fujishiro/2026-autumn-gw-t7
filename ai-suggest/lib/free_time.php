<?php
declare(strict_types=1);

// ①のホーム画面と同じ選択肢に揃える（①から④へ time をそのまま渡せるようにするため）
const FREE_TIME_CHOICES_MINUTES = [5, 15, 30, 45];
const DEFAULT_FREE_TIME_MINUTES = 15;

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
 * 先頭のステップから順に、合計時間が空き時間に収まる分だけを返す。
 * 途中のステップを飛ばさないのは、細分化したステップは順番に進める前提だから。
 */
function select_steps_within_free_time(array $steps, int $free_time_minutes): array
{
    $selected_steps = [];
    $total_minutes = 0;
    foreach ($steps as $step) {
        $total_minutes += $step['minutes'];
        if ($total_minutes > $free_time_minutes) {
            break;
        }
        $selected_steps[] = $step;
    }
    return $selected_steps;
}