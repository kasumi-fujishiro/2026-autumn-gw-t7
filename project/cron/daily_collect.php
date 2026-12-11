<?php
// コマンドラインからのみ実行できるようにする
if (PHP_SAPI !== 'cli') {
    exit('CLIから実行してください');
}

require_once __DIR__ . '/../lib/collector.php';

$pdo = getPdo();
$ids = $pdo->query('SELECT id FROM tasks')->fetchAll(PDO::FETCH_COLUMN);

foreach ($ids as $id) {
    $result = runCollect($pdo, (int)$id);
    echo "task {$id}: " . ($result['ok'] ? 'OK' : 'NG ' . $result['error']) . "\n";
    sleep(5); // 無料枠の回数制限に引っかからないよう間隔を空ける
}