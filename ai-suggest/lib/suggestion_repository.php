<?php
declare(strict_types=1);

require_once __DIR__ . '/../../database/repositories/planner.php';

// 締切は DB に UNIX タイムスタンプで入っているので、日本時間に直して使う
const SUGGESTION_TIMEZONE = 'Asia/Tokyo';

// 本人の未完了タスクに対する最新の計画を取得する。
function find_all_suggestions(int $user_id): array
{
    return plannerGetSuggestions(getCommonPdo(), $user_id);
}

// 本人の指定タスクに対する最新の計画を取得する。
function find_suggestion_by_task_id(int $user_id, int $task_id): ?array
{
    return plannerGetLatestPlan(
        getCommonPdo(),
        $user_id,
        $task_id
    );
}

// 共通DBのUnixタイムスタンプを日本時間で表示する。
function format_suggestion_deadline(?int $deadline, string $format): string
{
    if ($deadline === null) {
        return '未設定';
    }

    return (new DateTimeImmutable('@' . $deadline))
        ->setTimezone(new DateTimeZone(SUGGESTION_TIMEZONE))
        ->format($format);
}
