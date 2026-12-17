<?php
declare(strict_types=1);

// 「AIで計画を作る・作り直す」のテスト。一時DBと偽の Gemini を使い、通信はしない。

require_once __DIR__ . '/../../common/tests/test_helpers.php';
require_once __DIR__ . '/../../common/user.php';
require_once __DIR__ . '/../lib/plan_creation.php';
require_once __DIR__ . '/../lib/csrf.php';
require_once __DIR__ . '/../lib/plan_form.php';

commonTestCreateEnvironment();

$pdo = getCommonPdo();
$now = time();
$owner_id = createCommonUser($pdo, $now);
$other_user_id = createCommonUser($pdo, $now);

function insert_plan_test_task(PDO $pdo, int $user_id, string $title, int $now, ?int $deadline = null, string $status = 'pending'): int
{
    $statement = $pdo->prepare(
        'INSERT INTO tasks (user_id, title, memo, deadline, status, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $statement->execute([$user_id, $title, 'テスト用のメモ', $deadline, $status, $now, $now]);
    return (int) $pdo->lastInsertId();
}

function count_plans(PDO $pdo, int $task_id): int
{
    $statement = $pdo->prepare('SELECT COUNT(*) FROM task_plans WHERE task_id = ?');
    $statement->execute([$task_id]);
    return (int) $statement->fetchColumn();
}

// 偽の Gemini：受け取った指示文を記録し、決まった返答を返す
function make_fake_gemini(string $direction, ?string &$received_prompt = null): callable
{
    return function (string $prompt) use ($direction, &$received_prompt): array {
        $received_prompt = $prompt;
        $plan = [
            'direction' => $direction,
            'steps' => [
                ['title' => '範囲を確認する', 'minutes' => 3, 'type' => 'read', 'reason' => '全体を知るため'],
                ['title' => '10語覚える', 'minutes' => 10, 'type' => 'quiz', 'reason' => '少しずつ進めるため'],
            ],
        ];
        return ['ok' => true, 'text' => json_encode($plan, JSON_UNESCAPED_UNICODE)];
    };
}

$must_not_be_called = function (string $prompt): array {
    throw new LogicException('Gemini を呼んではいけない場面で呼ばれました');
};

$deadline = (new DateTimeImmutable('2026-12-20 09:00', new DateTimeZone('Asia/Tokyo')))->getTimestamp();
$task_id = insert_plan_test_task($pdo, $owner_id, '英単語テスト', $now, $deadline);
$other_task_id = insert_plan_test_task($pdo, $other_user_id, '他人のタスク', $now);
$completed_task_id = insert_plan_test_task($pdo, $owner_id, '完了済み', $now, null, 'completed');
$deleted_task_id = insert_plan_test_task($pdo, $owner_id, '削除済み', $now);
$pdo->exec("UPDATE tasks SET deleted_at = {$now} WHERE id = {$deleted_task_id}");
$pdo->prepare('INSERT INTO task_info (task_id, summary, collected_at) VALUES (?, ?, ?)')
    ->execute([$task_id, '出題範囲は1〜3章', $now]);

// --- 計画がまだないタスク ---
commonTestCheck(
    '計画なし：本人の終わっていないタスクだけが出る',
    array_column(find_tasks_without_plan($pdo, $owner_id), 'task_id') === [$task_id]
);

// --- 詳細画面で作成ボタンを出すタスク（ToDo から開いたとき） ---
$found_task = find_task_without_plan($pdo, $owner_id, $task_id);
commonTestCheck('詳細の計画なし：本人の未着手タスクは返る', ($found_task['title'] ?? null) === '英単語テスト');
commonTestCheck('詳細の計画なし：締切も返る', ($found_task['deadline'] ?? null) === $deadline);
// 一覧と同じく、完了済みでは作らない（#43 の判断に合わせる）
foreach (['他人のタスク' => $other_task_id, '完了済み' => $completed_task_id, '削除済み' => $deleted_task_id, '存在しないタスク' => 999999] as $label => $target_task_id) {
    commonTestCheck("詳細の計画なし：{$label}は null", find_task_without_plan($pdo, $owner_id, $target_task_id) === null);
}

// --- 計画を作る ---
$received_prompt = null;
$result = create_plan_for_task($pdo, $owner_id, $task_id, make_fake_gemini('毎日少しずつ', $received_prompt));
commonTestCheck('作成：成功を返す', $result === ['ok' => true, 'task_id' => $task_id]);
$saved_plan = find_suggestion_by_task_id($owner_id, $task_id);
commonTestCheck('作成：方針が保存される', ($saved_plan['direction'] ?? null) === '毎日少しずつ');
commonTestCheck('作成：ステップが順番どおり保存される', array_column($saved_plan['steps'] ?? [], 'title') === ['範囲を確認する', '10語覚える']);
commonTestCheck('作成：ステップは「新規」で始まる', array_unique(array_column($saved_plan['steps'] ?? [], 'status')) === ['new']);
commonTestCheck('作成：締切が日本時間の日付で指示文に入る', str_contains((string) $received_prompt, '2026-12-20'));
commonTestCheck('作成：③の要約が指示文に入る', str_contains((string) $received_prompt, '出題範囲は1〜3章'));
commonTestCheck('作成後：計画なしの一覧から消える', find_tasks_without_plan($pdo, $owner_id) === []);
commonTestCheck('作成後：詳細でも計画なし扱いにならない', find_task_without_plan($pdo, $owner_id, $task_id) === null);

// --- 作り直す ---
$result = create_plan_for_task($pdo, $owner_id, $task_id, make_fake_gemini('週末にまとめて'));
commonTestCheck('作り直し：成功を返す', $result['ok'] === true);
commonTestCheck('作り直し：古い計画も残る', count_plans($pdo, $task_id) === 2);
commonTestCheck('作り直し：新しい計画が表示される', find_suggestion_by_task_id($owner_id, $task_id)['direction'] === '週末にまとめて');

// --- 失敗したときは何も保存しない ---
$failing_gemini = fn (string $prompt): array => ['ok' => false, 'error' => 'Gemini の呼び出しに失敗しました (HTTP 500)'];
$result = create_plan_for_task($pdo, $owner_id, $task_id, $failing_gemini);
commonTestCheck('Gemini の失敗：失敗を返す', $result['ok'] === false);
commonTestCheck('Gemini の失敗：計画は増えない', count_plans($pdo, $task_id) === 2);

$broken_gemini = fn (string $prompt): array => ['ok' => true, 'text' => '{"direction":"方針だけ"}'];
$result = create_plan_for_task($pdo, $owner_id, $task_id, $broken_gemini);
commonTestCheck('返答の形が不正：失敗を返す', $result['ok'] === false);
commonTestCheck('返答の形が不正：計画は増えない', count_plans($pdo, $task_id) === 2);

// --- 本人のタスク以外では Gemini も呼ばない ---
foreach (['他人のタスク' => $other_task_id, '削除済みのタスク' => $deleted_task_id, '存在しないタスク' => 999999] as $label => $target_task_id) {
    $result = create_plan_for_task($pdo, $owner_id, $target_task_id, $must_not_be_called);
    commonTestCheck("{$label}：失敗を返し、保存しない", $result['ok'] === false && count_plans($pdo, $target_task_id) === 0);
}

$in_progress_task_id = insert_plan_test_task($pdo, $owner_id, '進行中', $now, null, 'in_progress');
commonTestCheck('詳細の計画なし：進行中のタスクも返る', (find_task_without_plan($pdo, $owner_id, $in_progress_task_id)['title'] ?? null) === '進行中');

// --- 締切の変換 ---
commonTestCheck('締切なしは null のまま', convert_deadline_to_date(null) === null);
commonTestCheck('締切は日本時間に直す', convert_deadline_to_date($deadline)->format('Y-m-d H:i') === '2026-12-20 09:00');

// --- CSRF トークン ---
$_SESSION = [];
commonTestCheck('CSRF：トークンがまだないときは何も通さない', is_valid_ai_suggest_csrf_token('') === false);
$token = get_ai_suggest_csrf_token();
commonTestCheck('CSRF：同じセッションでは同じトークンを返す', get_ai_suggest_csrf_token() === $token);
commonTestCheck('CSRF：正しいトークンは通す', is_valid_ai_suggest_csrf_token($token) === true);
commonTestCheck('CSRF：違うトークンは通さない', is_valid_ai_suggest_csrf_token('wrong-token') === false);
commonTestCheck('CSRF：空のトークンは通さない', is_valid_ai_suggest_csrf_token('') === false);

// --- 計画作成フォーム ---
$form = render_plan_form('token<"x', 15, 30, 'suggest', 'AIで<計画>を作る');
commonTestCheck('フォーム：create_plan.php に POST する', str_contains($form, 'method="post" action="create_plan.php"'));
commonTestCheck('フォーム：タスクIDを送る', str_contains($form, 'name="task_id" value="15"'));
commonTestCheck('フォーム：空き時間を送る', str_contains($form, 'name="time" value="30"'));
commonTestCheck('フォーム：戻り先を送る', str_contains($form, 'name="return_to" value="suggest"'));
commonTestCheck('フォーム：トークンはエスケープする', str_contains($form, 'value="token&lt;&quot;x"'));
commonTestCheck('フォーム：ボタン名はエスケープする', str_contains($form, '>AIで&lt;計画&gt;を作る</button>'));
commonTestCheck('フォーム：標準は青いボタン', str_contains($form, '<button class="button" type="submit">'));
commonTestCheck('フォーム：確認メッセージなしなら確認しない', !str_contains($form, 'data-confirm'));
$regenerate_form = render_plan_form('t', 15, 30, 'suggest', '作り直す', PLAN_FORM_BUTTON_CLASS_SECONDARY, '本当に"作り直す"？');
commonTestCheck('フォーム：作り直しは枠線のボタン', str_contains($regenerate_form, 'class="button button-secondary"'));
commonTestCheck('フォーム：確認メッセージはエスケープして付ける', str_contains($regenerate_form, 'data-confirm="本当に&quot;作り直す&quot;？"'));

commonTestFinish();
