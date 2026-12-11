<?php
declare(strict_types=1);

// LLM APIが決まるまでの仮データ。docs/decisions.md の①⇔④の取り決めと、DB設計案（PR #14）の task_steps に合わせている。
// step_id は全タスクを通して一意にする（①の「後で」でステップを特定するため）。
// status：new（未着手）/ in_progress（途中）/ completed（完了）。in_progress のときだけ remaining_minutes（残り時間）を持つ。
// 「AWS資格勉強」は、ホームで「続きから再開する」が出るのを確かめるため、1つ目を完了・2つ目を途中にしている。
return [
    [
        'task_id' => 1,
        'task_title' => 'AWS資格勉強',
        'deadline' => new DateTimeImmutable('2026-12-20'),
        'steps' => [
            [
                'step_id' => 101, 'order' => 1, 'title' => '苦手分野（VPCピアリング）の3問ミニテストを解く',
                'minutes' => 5, 'type' => 'quiz', 'status' => 'completed',
                'reason' => '前回の模試で正答率が低かった分野から始めると、短い時間でも効果が大きいため。',
            ],
            [
                'step_id' => 102, 'order' => 2, 'title' => '間違えた問題の解説を読む',
                'minutes' => 10, 'type' => 'read', 'status' => 'in_progress', 'remaining_minutes' => 4,
                'reason' => '解いた直後に解説を読むと、間違えた理由を覚えているうちに理解できるため。',
            ],
            [
                'step_id' => 103, 'order' => 3, 'title' => '公式ドキュメントのVPCの章を読む',
                'minutes' => 20, 'type' => 'read', 'status' => 'new',
                'reason' => '解説だけでは分からなかった部分を、正確な情報で補えるため。',
            ],
            [
                'step_id' => 104, 'order' => 4, 'title' => '模擬試験を1セット解く',
                'minutes' => 45, 'type' => 'quiz', 'status' => 'new',
                'reason' => '本番と同じ形式で、時間配分に慣れておくため。',
            ],
        ],
        'direction' => '締切まで約2週間。前半で苦手分野を潰し、後半は模擬試験で時間配分に慣れる進め方がおすすめです。',
    ],
    [
        'task_id' => 2,
        'task_title' => '新規事業企画書',
        'deadline' => new DateTimeImmutable('2026-12-15'),
        'steps' => [
            [
                'step_id' => 201, 'order' => 1, 'title' => '類似事例3件の要約を読む',
                'minutes' => 5, 'type' => 'read', 'status' => 'new',
                'reason' => 'いきなり書き始めるより、似た事例を見てから考えると方向性を決めやすいため。',
            ],
            [
                'step_id' => 202, 'order' => 2, 'title' => '企画の目的を3行で書く',
                'minutes' => 10, 'type' => 'write', 'status' => 'new',
                'reason' => '目的が決まると、この後の構成や中身で迷いにくくなるため。',
            ],
            [
                'step_id' => 203, 'order' => 3, 'title' => 'スライド5枚分の構成案を確認する',
                'minutes' => 15, 'type' => 'read', 'status' => 'new',
                'reason' => '全体の流れを先に決めておくと、1枚ずつ作るときに手が止まりにくいため。',
            ],
            [
                'step_id' => 204, 'order' => 4, 'title' => '1枚目（課題と背景）を作る',
                'minutes' => 30, 'type' => 'write', 'status' => 'new',
                'reason' => '課題と背景は、ほかのスライドすべての土台になるため。',
            ],
        ],
        'direction' => 'まず目的と構成を固め、中身は1枚ずつ作ると手が止まりにくくなります。',
    ],
    [
        'task_id' => 3,
        'task_title' => '週末の箱根旅行',
        'deadline' => new DateTimeImmutable('2026-12-12'),
        'steps' => [
            [
                'step_id' => 301, 'order' => 1, 'title' => '条件に合う温泉宿3選を比較して1つ選ぶ',
                'minutes' => 10, 'type' => 'choose', 'status' => 'new',
                'reason' => '宿が決まると、交通手段や予定がそれに合わせて決めやすくなるため。',
            ],
            [
                'step_id' => 302, 'order' => 2, 'title' => 'ロマンスカーと在来線の所要時間・料金を比べる',
                'minutes' => 5, 'type' => 'choose', 'status' => 'new',
                'reason' => '宿のチェックイン時間に合わせて、無理のない移動手段を選ぶため。',
            ],
            [
                'step_id' => 303, 'order' => 3, 'title' => '選んだ宿を予約する',
                'minutes' => 15, 'type' => 'write', 'status' => 'new',
                'reason' => '週末は埋まりやすいので、決めたらすぐ押さえておくため。',
            ],
        ],
        'direction' => '週末まで日がないので、今日中に宿を決めて予約まで進めるのが安心です。',
    ],
];