<?php
declare(strict_types=1);

// LLM APIが決まるまでの仮データ。①に提案する予定の「提案データの形」に合わせている。
// steps の先頭（order=1）を「最初の一歩」とし、first_step_reason にその一歩を勧める理由を書く。
return [
    [
        'task_id' => 1,
        'task_title' => 'AWS資格勉強',
        'deadline' => new DateTimeImmutable('2026-12-20'),
        'first_step_reason' => '前回の模試で正答率が低かった分野から始めると、短い時間でも効果が大きいため。',
        'steps' => [
            ['order' => 1, 'title' => '苦手分野（VPCピアリング）の3問ミニテストを解く', 'minutes' => 5, 'type' => 'quiz'],
            ['order' => 2, 'title' => '間違えた問題の解説を読む', 'minutes' => 10, 'type' => 'read'],
            ['order' => 3, 'title' => '公式ドキュメントのVPCの章を読む', 'minutes' => 20, 'type' => 'read'],
            ['order' => 4, 'title' => '模擬試験を1セット解く', 'minutes' => 45, 'type' => 'quiz'],
        ],
        'direction' => '締切まで約2週間。前半で苦手分野を潰し、後半は模擬試験で時間配分に慣れる進め方がおすすめです。',
    ],
    [
        'task_id' => 2,
        'task_title' => '新規事業企画書',
        'deadline' => new DateTimeImmutable('2026-12-15'),
        'first_step_reason' => 'いきなり書き始めるより、似た事例を見てから考えると方向性を決めやすいため。',
        'steps' => [
            ['order' => 1, 'title' => '類似事例3件の要約を読む', 'minutes' => 5, 'type' => 'read'],
            ['order' => 2, 'title' => '企画の目的を3行で書く', 'minutes' => 10, 'type' => 'write'],
            ['order' => 3, 'title' => 'スライド5枚分の構成案を確認する', 'minutes' => 15, 'type' => 'read'],
            ['order' => 4, 'title' => '1枚目（課題と背景）を作る', 'minutes' => 30, 'type' => 'write'],
        ],
        'direction' => 'まず目的と構成を固め、中身は1枚ずつ作ると手が止まりにくくなります。',
    ],
    [
        'task_id' => 3,
        'task_title' => '週末の箱根旅行',
        'deadline' => new DateTimeImmutable('2026-12-12'),
        'first_step_reason' => '宿が決まると、交通手段や予定がそれに合わせて決めやすくなるため。',
        'steps' => [
            ['order' => 1, 'title' => '条件に合う温泉宿3選を比較して1つ選ぶ', 'minutes' => 10, 'type' => 'choose'],
            ['order' => 2, 'title' => 'ロマンスカーと在来線の所要時間・料金を比べる', 'minutes' => 5, 'type' => 'choose'],
            ['order' => 3, 'title' => '選んだ宿を予約する', 'minutes' => 15, 'type' => 'write'],
        ],
        'direction' => '週末まで日がないので、今日中に宿を決めて予約まで進めるのが安心です。',
    ],
];