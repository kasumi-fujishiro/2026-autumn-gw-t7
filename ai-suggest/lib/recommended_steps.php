<?php
declare(strict_types=1);

// ①ホームの「AIが準備した最初の一歩」に出す提案を作る。
// 受け渡しの形は docs/decisions.md「①ホーム ⇔ ④AI行動提案：おすすめの一歩」で決めたもの。

require_once __DIR__ . '/free_time.php';
require_once __DIR__ . '/suggestion_repository.php';

// ①の「到着時刻から逆算」（19分など）も受け取れるように、選択肢ではなく範囲で受け付ける
const RECOMMENDATION_MIN_FREE_TIME_MINUTES = 1;
const RECOMMENDATION_MAX_FREE_TIME_MINUTES = 120;

const RIDE_STYLE_ALL = 'all';
// 乗車スタイルごとに、取り組める行動の種類（立ち乗りでは読むだけ、座れたら操作もできる）
const RIDE_STYLE_STEP_TYPES = [
    'read' => ['read'],
    'active' => ['quiz', 'write', 'choose'],
];

const STEP_STATUS_IN_PROGRESS = 'in_progress';
const STEP_STATUS_COMPLETED = 'completed';

/**
 * ①から呼ぶ入口。空き時間と乗車スタイルに合う「次の一歩」を、カード1枚分ずつ返す。
 */
function find_recommended_steps(int $free_time_minutes, string $ride_style): array
{
    return select_recommended_steps(find_all_suggestions(), $free_time_minutes, $ride_style);
}

/**
 * 提案データから、タスクごとに「次にやる1つ」を選び、条件に合うものだけを並べて返す。
 * データを引数で受け取るのは、ダミーデータに左右されずにテストできるようにするため。
 */
function select_recommended_steps(array $suggestions, int $free_time_minutes, string $ride_style): array
{
    $free_time_limit = normalize_recommendation_minutes($free_time_minutes);
    $normalized_style = normalize_ride_style($ride_style);

    $recommended_steps = [];
    foreach ($suggestions as $suggestion) {
        $next_step = find_next_step($suggestion['steps']);
        if ($next_step === null) {
            continue;
        }
        $recommended_step = build_recommended_step($suggestion, $next_step);
        if ($recommended_step['minutes'] <= $free_time_limit
            && is_step_type_allowed($recommended_step['type'], $normalized_style)) {
            $recommended_steps[] = $recommended_step;
        }
    }

    usort($recommended_steps, 'compare_recommended_steps');
    return $recommended_steps;
}

function normalize_recommendation_minutes(int $free_time_minutes): int
{
    if ($free_time_minutes < RECOMMENDATION_MIN_FREE_TIME_MINUTES
        || $free_time_minutes > RECOMMENDATION_MAX_FREE_TIME_MINUTES) {
        return DEFAULT_FREE_TIME_MINUTES;
    }
    return $free_time_minutes;
}

function normalize_ride_style(string $ride_style): string
{
    if (array_key_exists($ride_style, RIDE_STYLE_STEP_TYPES)) {
        return $ride_style;
    }
    return RIDE_STYLE_ALL;
}

/**
 * 完了していない最初のステップを返す。全部終わっていれば null。
 * 収まらないからといって後ろのステップに飛ばさないのは、ステップは順番に進める前提だから。
 */
function find_next_step(array $steps): ?array
{
    foreach ($steps as $step) {
        if ($step['status'] !== STEP_STATUS_COMPLETED) {
            return $step;
        }
    }
    return null;
}

function is_step_type_allowed(string $step_type, string $ride_style): bool
{
    if ($ride_style === RIDE_STYLE_ALL) {
        return true;
    }
    return in_array($step_type, RIDE_STYLE_STEP_TYPES[$ride_style], true);
}

/**
 * 取り決めた形（カード1枚分）にする。途中のステップは、①で「残り○分」と出せるよう残り時間を minutes に入れる。
 * 残り時間が未設定・NULL のときは、共通DB設計に合わせて予定の分数（minutes）を使う。
 */
function build_recommended_step(array $suggestion, array $step): array
{
    $is_in_progress = $step['status'] === STEP_STATUS_IN_PROGRESS;
    return [
        'task_id' => $suggestion['task_id'],
        'task_title' => $suggestion['task_title'],
        'step_id' => $step['step_id'],
        'step_title' => $step['title'],
        'minutes' => $is_in_progress ? ($step['remaining_minutes'] ?? $step['minutes']) : $step['minutes'],
        'type' => $step['type'],
        'reason' => $step['reason'],
        'status' => $step['status'],
    ];
}

/**
 * 途中のものを先頭に、その後は短い順。同じ条件どうしは元の順番のまま（PHP 8 の usort は順番を保つ）。
 */
function compare_recommended_steps(array $step_a, array $step_b): int
{
    $priority_a = $step_a['status'] === STEP_STATUS_IN_PROGRESS ? 0 : 1;
    $priority_b = $step_b['status'] === STEP_STATUS_IN_PROGRESS ? 0 : 1;
    return [$priority_a, $step_a['minutes']] <=> [$priority_b, $step_b['minutes']];
}
