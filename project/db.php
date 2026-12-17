<?php
declare(strict_types=1);

require_once __DIR__ . '/../database/connection.php';

// 既存の呼び出し形式を維持し、共通DBを使用する。
function getPdo(): PDO
{
    return getCommonPdo();
}
