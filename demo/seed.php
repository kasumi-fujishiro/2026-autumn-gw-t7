<?php

declare(strict_types=1);

require_once __DIR__ . '/../common/user.php';
require_once __DIR__ . '/../todo/repository.php';
require_once __DIR__ . '/../database/repositories/collector.php';
require_once __DIR__ . '/../database/repositories/planner.php';
require_once __DIR__ . '/../database/repositories/learning.php';
require_once __DIR__ . '/../database/repositories/notification.php';
require_once __DIR__ . '/../database/repositories/progress.php';

if (
    PHP_SAPI !== 'cli'
    || getenv('FIRSTSTEP_DEMO') !== '1'
) {
    http_response_code(404);
    exit(1);
}

$pdo = getCommonPdo();
$now = time();

$userId = (int) ($argv[1] ?? 0);

if ($userId <= 0 || !commonUserExists($pdo, $userId)) {
    throw new RuntimeException('デモユーザーが存在しません。');
}

$deadline = (new DateTimeImmutable(
    '2026-12-20 23:59:59',
    new DateTimeZone('Asia/Tokyo')
))->getTimestamp();

$taskId = todoCreateTask(
    $userId,
    'AWS資格の勉強',
    'VPCの基礎知識を理解し、確認問題に取り組む。',
    $deadline,
    'high'
);

todoCreateTask(
    $userId,
    'TOEICの英単語復習',
    '覚えていない英単語を確認する。',
    null,
    'medium'
);

todoCreateTask(
    $userId,
    '授業資料の整理',
    '講義資料を読み直して要点をまとめる。',
    null,
    'low'
);

$result = [
    'summary' => 'VPCはAWS上に構築する論理的に分離された仮想ネットワークです。',
    'key_points' => [
        'VPCは仮想ネットワークを構成する。',
        'サブネットはネットワークを分割する。',
        'ルートテーブルは通信経路を定義する。',
    ],
    'first_step' => 'VPCとサブネットの違いを確認する。',
    'sources' => [
        [
            'title' => 'Amazon VPC公式ドキュメント',
            'url' => 'https://docs.aws.amazon.com/vpc/',
        ],
    ],
];

if (!collectorSaveInfo(
    $pdo, $userId, $taskId, $result, $now
)) {
    throw new RuntimeException('収集結果の登録に失敗しました。');
}

$plan = [
    'direction' => 'VPCの基本概念を理解し、確認問題で知識を定着させる。',
    'steps' => [
        [
            'title' => 'VPCの概要を読む',
            'minutes' => 5,
            'type' => 'read',
            'reason' => '最初にネットワーク全体の構成を理解するため。',
        ],
        [
            'title' => 'サブネットについて学ぶ',
            'minutes' => 10,
            'type' => 'read',
            'reason' => 'ネットワークの分割方法を理解するため。',
        ],
        [
            'title' => 'VPCの確認クイズに取り組む',
            'minutes' => 15,
            'type' => 'quiz',
            'reason' => '学習した知識を確認するため。',
        ],
    ],
];

$planId = plannerSavePlan(
    $pdo, $userId, $taskId, $plan, $now
);

if ($planId === null) {
    throw new RuntimeException('行動計画の登録に失敗しました。');
}

$steps = plannerGetSteps($pdo, $userId, $planId);

if (count($steps) !== 3) {
    throw new RuntimeException('ステップの取得に失敗しました。');
}

$contentId = learningSaveContent(
    $pdo,
    $userId,
    $steps[2]['step_id'],
    'VPCの確認クイズ',
    'quiz',
    json_encode(
        require __DIR__ . '/../learning/data/dummy_quiz.php',
        JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    ),
    $now
);

if ($contentId === null) {
    throw new RuntimeException('教材の登録に失敗しました。');
}

$notificationId = notifyCreate(
    $pdo,
    $userId,
    $taskId,
    '行動計画の準備完了',
    'AWS資格の勉強について、3つの行動ステップを準備しました。',
    'planner',
    '/ai-suggest/suggest.php?task_id=' . $taskId,
    $now
);

if ($notificationId === null) {
    throw new RuntimeException('通知の登録に失敗しました。');
}

$progressId = progressRecord(
    $pdo,
    $userId,
    $taskId,
    null,
    'AWS資格の勉強',
    'pending',
    'demo',
    '発表用サンプルデータ',
    $now
);

if ($progressId === null) {
    throw new RuntimeException('進捗の登録に失敗しました。');
}

echo "発表用サンプルデータを登録しました。\n";
echo "タスクID: {$taskId}\n";
echo "計画ID: {$planId}\n";
