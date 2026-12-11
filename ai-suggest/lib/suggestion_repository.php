<?php
declare(strict_types=1);

// 提案データの取り出し口。画面は必ずここを通してデータを取る。
// LLM APIが決まったら、このファイルの中身だけをAPI呼び出しに差し替える。

function find_all_suggestions(): array
{
    // require_once だと2回目以降に true が返ってしまうため、毎回配列が返る require を使う
    return require __DIR__ . '/../data/dummy_suggestions.php';
}

function find_suggestion_by_task_id(int $task_id): ?array
{
    foreach (find_all_suggestions() as $suggestion) {
        if ($suggestion['task_id'] === $task_id) {
            return $suggestion;
        }
    }
    return null;
}