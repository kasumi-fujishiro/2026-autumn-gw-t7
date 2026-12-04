<?php
declare(strict_types=1);

$failure_count = 0;

function assert_same(mixed $expected, mixed $actual, string $test_name): void
{
    global $failure_count;
    if ($expected === $actual) {
        echo "OK   {$test_name}\n";
        return;
    }
    $failure_count++;
    echo "FAIL {$test_name}\n";
    echo '     期待値: ' . var_export($expected, true) . "\n";
    echo '     実際値: ' . var_export($actual, true) . "\n";
}

// 失敗が1つでもあれば終了コード1にする（後でCIなどで使えるように）
function finish_tests(): void
{
    global $failure_count;
    exit($failure_count > 0 ? 1 : 0);
}