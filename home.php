<?php
// home.php : ① ホーム画面・ダッシュボード担当（乗車スタイルフィルタ追加版）
require_once __DIR__ . '/common/user.php';
require_once __DIR__ . '/ai-suggest/lib/recommended_steps.php';
require_once __DIR__ . '/learning/lib/session.php';

try {
    $userId = getCurrentUserId();
} catch (RuntimeException $exception) {
    http_response_code(500);
    exit('ユーザー情報の取得に失敗しました。');
}

if (!isset($_SESSION['skipped_ids'])) {
    $_SESSION['skipped_ids'] = [];
}

// スキップ処理
if (isset($_GET['skip'])) {
    $skipId = (int)$_GET['skip'];
    if (!in_array($skipId, $_SESSION['skipped_ids'], true)) {
        $_SESSION['skipped_ids'][] = $skipId;
    }
    $redirectTime  = isset($_GET['time']) ? (int)$_GET['time'] : 15;
    $redirectMode  = (isset($_GET['mode']) && $_GET['mode'] === 'evening') ? 'evening' : 'morning';
    $redirectStyle = in_array($_GET['style'] ?? '', ['all', 'read', 'active'], true) ? $_GET['style'] : 'all';
    header("Location: home.php?time={$redirectTime}&mode={$redirectMode}&style={$redirectStyle}");
    exit;
}

// リセット処理
if (isset($_GET['reset'])) {
    $_SESSION['skipped_ids'] = [];
    header("Location: home.php");
    exit;
}

// 空き時間の取得（デフォルト15分）
$selectedTime = (int)($_SESSION['firststep_ui_time'] ?? 15);
$selectedTime = max(1, min(180, $selectedTime));
$calcNotice = '';

if (isset($_GET['arrival']) && preg_match('/^\d{2}:\d{2}$/', $_GET['arrival'])) {
    $now = new DateTime('now', new DateTimeZone('Asia/Tokyo'));
    $arrival = DateTime::createFromFormat('H:i', $_GET['arrival'], new DateTimeZone('Asia/Tokyo'));
    if ($arrival) {
        if ($arrival < $now) {
            $arrival->modify('+1 day');
        }
        $diffMinutes = (int)round(($arrival->getTimestamp() - $now->getTimestamp()) / 60);
        if ($diffMinutes >= 1 && $diffMinutes <= 180) {
            $selectedTime = $diffMinutes;
            $calcNotice = "{$_GET['arrival']}着（あと{$selectedTime}分）";
        }
    }
} elseif (isset($_GET['time'])) {
    $t = (int)$_GET['time'];
    if ($t >= 1 && $t <= 180) {
        $selectedTime = $t;
    }
}

// 行き・帰りモード
$requestedMode = $_GET['mode'] ?? $_SESSION['firststep_ui_mode'] ?? 'morning';
$commuteMode = $requestedMode === 'evening' ? 'evening' : 'morning';

// 乗車スタイル（all: すべて / read: 読むだけ・立ち乗り / active: 操作・クイズ・座れた時）
$allowedStyles = ['all', 'read', 'active'];
$requestedStyle = $_GET['style'] ?? $_SESSION['firststep_ui_style'] ?? 'all';
$selectedStyle = in_array($requestedStyle, $allowedStyles, true)
    ? $requestedStyle
    : 'all';

$_SESSION['firststep_ui_time'] = $selectedTime;
$_SESSION['firststep_ui_mode'] = $commuteMode;
$_SESSION['firststep_ui_style'] = $selectedStyle;

$styleOptions = [
    'all'    => 'すべて',
    'read'   => '👀 読むだけ',
    'active' => '✍️ 操作・クイズ',
];

$defaultArrival = (new DateTime('+20 minutes', new DateTimeZone('Asia/Tokyo')))->format('H:i');
$timePresets = [5, 15, 30, 45];

// 共通DBから、現在のユーザーに合うおすすめ行動を取得する。
// ホームの既存UIを維持するため、取得結果をカード形式に変換する。
try {
    $recommendedSteps = find_recommended_steps(
        $userId,
        min($selectedTime, RECOMMENDATION_MAX_FREE_TIME_MINUTES),
        $selectedStyle
    );
} catch (RuntimeException $exception) {
    http_response_code(500);
    exit('おすすめ行動の取得に失敗しました。');
}

$typeLabels = [
    'read' => '読むだけ',
    'quiz' => 'クイズ',
    'write' => '書く',
    'choose' => '選ぶ',
];

$filteredTasks = [];

foreach ($recommendedSteps as $step) {
    if (in_array($step['step_id'], $_SESSION['skipped_ids'], true)) {
        continue;
    }

    $isResume = $step['status'] === STEP_STATUS_IN_PROGRESS;
    $minutes = $step['minutes'];
    $typeLabel = $typeLabels[$step['type']] ?? '学習';

    $startUrl = 'ai-suggest/suggest.php?' . http_build_query([
        'task_id' => $step['task_id'],
        'time' => min($selectedTime, 120),
    ]);

    if ($step['type'] === 'read') {
        $startUrl = 'project/pages/info.php?' . http_build_query([
            'task_id' => $step['task_id'],
            'from' => 'home',
        ]);
    } elseif ($step['type'] === 'quiz') {
        $quiz = findLearningQuiz(
            getCommonPdo(), $userId, $step['step_id']
        );

        if ($quiz !== null) {
            $startUrl = 'learning/index.php?' . http_build_query([
                'step_id' => $step['step_id'],
                'time' => $step['minutes'],
            ]);
        }
    }

    $filteredTasks[] = [
        'startUrl' => $startUrl,
        'id' => $step['step_id'],
        'taskId' => $step['task_id'],
        'duration' => $minutes,
        'statusLabel' => $isResume
            ? "再開・残り{$minutes}分"
            : "{$minutes}分・{$typeLabel}",
        'isResume' => $isResume,
        'parentTodo' => $step['task_title'],
        'firstStep' => $step['step_title'],
        'aiPrep' => $step['reason'] ?? '',
    ];
}

function h($str) {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title>FirstStep AI - ホーム</title>
  <style>
    :root {
      --primary: #2563eb;
      --primary-soft: #eff6ff;
      --resume: #d97706;
      --resume-soft: #fef3c7;
      --bg: #f8fafc;
      --card-bg: #ffffff;
      --text-main: #0f172a;
      --text-sub: #64748b;
      --border: #e2e8f0;
    }

    body.evening-mode {
      --primary: #6366f1;
      --primary-soft: rgba(99, 102, 241, 0.15);
      --resume: #fbbf24;
      --resume-soft: rgba(251, 191, 36, 0.15);
      --bg: #0f172a;
      --card-bg: #1e293b;
      --text-main: #f8fafc;
      --text-sub: #94a3b8;
      --border: #334155;
    }

    * {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
      font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Hiragino Sans", "Noto Sans JP", sans-serif;
      -webkit-tap-highlight-color: transparent;
    }

    body {
      background-color: #cbd5e1;
      display: flex;
      justify-content: center;
      min-height: 100vh;
    }

    .app-container {
      width: 100%;
      max-width: 414px;
      background-color: var(--bg);
      min-height: 100vh;
      display: flex;
      flex-direction: column;
      position: relative;
      box-shadow: 0 12px 32px rgba(0, 0, 0, 0.12);
      padding-bottom: 84px;
    }

    /* ヘッダー */
    header {
      background-color: var(--card-bg);
      padding: 14px 20px;
      border-bottom: 1px solid var(--border);
      display: flex;
      justify-content: space-between;
      align-items: center;
      position: sticky;
      top: 0;
      z-index: 20;
    }

    .header-left {
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .back-btn {
      color: var(--text-sub);
      text-decoration: none;
      font-size: 18px;
      line-height: 1;
      padding: 4px;
    }

    .header-title {
      font-size: 17px;
      font-weight: 800;
      color: var(--text-main);
    }

    .mode-toggle {
      display: flex;
      background-color: var(--bg);
      padding: 3px;
      border-radius: 999px;
      border: 1px solid var(--border);
    }

    .mode-btn {
      text-decoration: none;
      padding: 5px 12px;
      border-radius: 999px;
      font-size: 12px;
      font-weight: 700;
      color: var(--text-sub);
    }

    .mode-btn.active {
      background-color: var(--card-bg);
      color: var(--text-main);
      box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
    }

    /* メイン領域 */
    main {
      padding: 20px;
      flex: 1;
      display: flex;
      flex-direction: column;
      gap: 22px;
    }

    .time-section-top {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 10px;
    }

    .section-label {
      font-size: 13px;
      font-weight: 700;
      color: var(--text-sub);
    }

    .calc-toggle-btn {
      background: none;
      border: none;
      color: var(--primary);
      font-size: 12px;
      font-weight: 700;
      cursor: pointer;
    }

    /* 1. 空き時間セレクター */
    .time-pills {
      display: grid;
      grid-template-columns: repeat(4, 1fr);
      gap: 10px;
    }

    .time-pill {
      text-decoration: none;
      padding: 12px 0;
      background-color: var(--card-bg);
      border: 1.5px solid var(--border);
      border-radius: 14px;
      text-align: center;
      font-size: 15px;
      font-weight: 800;
      color: var(--text-main);
      transition: all 0.15s;
    }

    .time-pill.active {
      background-color: var(--primary);
      border-color: var(--primary);
      color: #ffffff;
      box-shadow: 0 4px 12px rgba(37, 99, 235, 0.25);
    }

    /* 乗車スタイル（立ち乗り / 座れた時）ピル */
    .style-pills {
      display: flex;
      gap: 8px;
      margin-top: 12px;
      overflow-x: auto;
      scrollbar-width: none;
    }
    .style-pills::-webkit-scrollbar {
      display: none;
    }

    .style-pill {
      text-decoration: none;
      padding: 7px 12px;
      background-color: var(--card-bg);
      border: 1px solid var(--border);
      border-radius: 999px;
      font-size: 12px;
      font-weight: 700;
      color: var(--text-sub);
      white-space: nowrap;
      transition: all 0.15s;
    }

    .style-pill.active {
      background-color: var(--primary-soft);
      border-color: var(--primary);
      color: var(--primary);
    }

    /* 折りたたみ式の到着時刻逆算フォーム */
    .arrival-drawer {
      display: none;
      margin-top: 12px;
      background-color: var(--card-bg);
      padding: 12px 14px;
      border-radius: 14px;
      border: 1px solid var(--border);
      align-items: center;
      justify-content: space-between;
    }

    .arrival-drawer.open {
      display: flex;
    }

    .arrival-input {
      background: var(--bg);
      border: 1px solid var(--border);
      color: var(--text-main);
      border-radius: 8px;
      padding: 6px 10px;
      font-size: 14px;
      font-weight: 700;
    }

    .arrival-submit {
      background: var(--primary);
      color: #ffffff;
      border: none;
      border-radius: 8px;
      padding: 7px 14px;
      font-size: 12.5px;
      font-weight: 700;
      cursor: pointer;
    }

    /* 2. おすすめタスク一覧 */
    .task-list {
      display: flex;
      flex-direction: column;
      gap: 16px;
    }

    .task-card {
      background-color: var(--card-bg);
      border-radius: 18px;
      padding: 18px;
      border: 1px solid var(--border);
      box-shadow: 0 2px 10px rgba(15, 23, 42, 0.03);
    }

    .card-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 10px;
    }

    .pill-badge {
      font-size: 11px;
      font-weight: 700;
      padding: 4px 10px;
      border-radius: 999px;
      background-color: var(--primary-soft);
      color: var(--primary);
    }

    .pill-badge.resume {
      background-color: var(--resume-soft);
      color: var(--resume);
    }

    .skip-link {
      font-size: 12px;
      color: var(--text-sub);
      text-decoration: none;
      padding: 2px 4px;
    }

    .task-title {
      font-size: 16px;
      font-weight: 800;
      color: var(--text-main);
      line-height: 1.45;
      margin-bottom: 8px;
    }

    .task-ai-note {
      font-size: 13px;
      color: var(--text-sub);
      line-height: 1.5;
      margin-bottom: 16px;
    }

    .start-btn {
      width: 100%;
      padding: 13px;
      background-color: var(--primary);
      color: #ffffff;
      border: none;
      border-radius: 12px;
      font-size: 14px;
      font-weight: 700;
      cursor: pointer;
    }

    .start-btn:active {
      opacity: 0.9;
    }

    /* ボトムナビ */
    .bottom-nav {
      position: fixed;
      bottom: 0;
      width: 100%;
      max-width: 414px;
      background-color: var(--card-bg);
      border-top: 1px solid var(--border);
      display: grid;
      grid-template-columns: repeat(4, 1fr);
      padding: 10px 0 14px;
      z-index: 30;
    }

    .nav-item {
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 4px;
      background: none;
      border: none;
      color: var(--text-sub);
      font-size: 11px;
      font-weight: 600;
      cursor: pointer;
      text-decoration: none;
    }

    .nav-item.active {
      color: var(--primary);
    }

    .nav-icon {
      font-size: 20px;
    }

    .toast {
      position: fixed;
      top: 68px;
      left: 50%;
      transform: translateX(-50%);
      background-color: #0f172a;
      color: #fff;
      padding: 10px 18px;
      border-radius: 999px;
      font-size: 12.5px;
      font-weight: 600;
      opacity: 0;
      pointer-events: none;
      transition: opacity 0.25s;
      z-index: 50;
      white-space: nowrap;
    }

    .toast.show {
      opacity: 1;
    }
  </style>
  <link rel="stylesheet" href="./common/ui.css">
</head>
<body class="firststep-ui firststep-home <?= $commuteMode === 'evening' ? 'evening-mode' : '' ?>">

<div class="app-container">
  <!-- ヘッダー -->
  <header>
    <div class="header-left">

      <a href="front.php" class="header-title"
         style="color: inherit; text-decoration: none;"
         aria-label="タイトル画面へ戻る">FirstStep AI</a>
    </div>

    <div class="mode-toggle">
      <a href="home.php?time=<?= $selectedTime ?>&mode=morning&style=<?= h($selectedStyle) ?>"
         class="mode-btn <?= $commuteMode === 'morning' ? 'active' : '' ?>">行き</a>
      <a href="home.php?time=<?= $selectedTime ?>&mode=evening&style=<?= h($selectedStyle) ?>"
         class="mode-btn <?= $commuteMode === 'evening' ? 'active' : '' ?>">帰り</a>
    </div>
  </header>

  <main>
    <!-- 1. 空き時間＆乗車スタイル選択 -->
    <section>
      <div class="time-section-top">
        <span class="section-label">
          今の空き時間 <?= $calcNotice !== '' ? "・{$calcNotice}" : '' ?>
        </span>
        <button type="button" class="calc-toggle-btn" onclick="toggleArrivalDrawer()">
          到着時刻から逆算
        </button>
      </div>

      <div class="time-pills">
        <?php foreach ($timePresets as $minutes): ?>
          <a href="home.php?time=<?= $minutes ?>&mode=<?= h($commuteMode) ?>&style=<?= h($selectedStyle) ?>"
             class="time-pill <?= ($selectedTime === $minutes && $calcNotice === '') ? 'active' : '' ?>">
            <?= $minutes ?>分
          </a>
        <?php endforeach; ?>
      </div>

      <!-- 乗車状況（立ち乗り / 座れた時）フィルタ -->
      <div class="style-pills">
        <?php foreach ($styleOptions as $styleKey => $styleLabel): ?>
          <a href="home.php?time=<?= $selectedTime ?>&mode=<?= h($commuteMode) ?>&style=<?= h($styleKey) ?>"
             class="style-pill <?= $selectedStyle === $styleKey ? 'active' : '' ?>">
            <?= h($styleLabel) ?>
          </a>
        <?php endforeach; ?>
      </div>

      <!-- 必要な時だけ開く逆算フォーム -->
      <form method="get" action="home.php" id="arrivalDrawer"
            class="arrival-drawer <?= $calcNotice !== '' ? 'open' : '' ?>">
        <input type="hidden" name="mode" value="<?= h($commuteMode) ?>">
        <input type="hidden" name="style" value="<?= h($selectedStyle) ?>">
        <span style="font-size: 13px; font-weight: 700; color: var(--text-main);">降りる時刻</span>
        <div style="display: flex; gap: 8px; align-items: center;">
          <input type="time" name="arrival" class="arrival-input"
                 value="<?= h($_GET['arrival'] ?? $defaultArrival) ?>" required>
          <button type="submit" class="arrival-submit">決定</button>
        </div>
      </form>
    </section>

    <!-- 2. おすすめタスク -->
    <section>
      <div class="time-section-top">
        <span class="section-label">AIが準備した最初の一歩（<?= $selectedTime ?>分以内）</span>
        <?php if (!empty($_SESSION['skipped_ids'])): ?>
          <a href="home.php?reset=1" class="calc-toggle-btn">スキップ解除</a>
        <?php endif; ?>
      </div>

      <div class="task-list">
        <?php if (empty($filteredTasks)): ?>
          <div style="text-align:center; padding: 40px 20px; color: var(--text-sub); font-size: 13.5px; background: var(--card-bg); border-radius: 18px; border: 1px solid var(--border);">
            条件に合うタスクがありません。<br>時間や乗車スタイルを広げてみてください。
          </div>
        <?php else: ?>
          <?php foreach ($filteredTasks as $task): ?>
            <div class="task-card">
              <div class="card-header">
                <span class="pill-badge <?= $task['isResume'] ? 'resume' : '' ?>">
                  <?= h($task['parentTodo']) ?> ・ <?= h($task['statusLabel']) ?>
                </span>
                <a href="home.php?time=<?= $selectedTime ?>&mode=<?= h($commuteMode) ?>&style=<?= h($selectedStyle) ?>&skip=<?= (int)$task['id'] ?>"
                   class="skip-link">後で</a>
              </div>

              <div class="task-title"><?= h($task['firstStep']) ?></div>
              <div class="task-ai-note"><?= h($task['aiPrep']) ?></div>

              <button type="button" class="start-btn"
                      onclick="location.href='<?= h($task['startUrl']) ?>'">
                <?= $task['isResume'] ? '続きから再開する' : '始める' ?>
              </button>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </section>
  </main>



  <div id="toast" class="toast"></div>
</div>

<script>
  (() => {
    const drawer = document.getElementById('arrivalDrawer');
    const input = drawer.querySelector('[name="arrival"]');
    const key = 'firststep.arrival.draft';
    let submitting = false;

    try {
      const draft = JSON.parse(sessionStorage.getItem(key));

      if (draft && !drawer.classList.contains('open')) {
        drawer.classList.toggle('open', draft.open === true);
        if (typeof draft.value === 'string') {
          input.value = draft.value;
        }
      }
    } catch (_) {}

    window.addEventListener('pagehide', () => {
      if (submitting) return;

      try {
        sessionStorage.setItem(key, JSON.stringify({
          open: drawer.classList.contains('open'),
          value: input.value
        }));
      } catch (_) {}
    });

    drawer.addEventListener('submit', () => {
      submitting = true;
      try {
        sessionStorage.removeItem(key);
      } catch (_) {}
    });
  })();

  function toggleArrivalDrawer() {
    document.getElementById('arrivalDrawer').classList.toggle('open');
  }

  function showToast(msg) {
    const toast = document.getElementById('toast');
    toast.textContent = msg;
    toast.classList.add('show');
    setTimeout(() => toast.classList.remove('show'), 2200);
  }
</script>

<?php
require_once __DIR__ . '/./common/ui.php';
renderFirstStepNavigation('home', './', $selectedTime);
?>
</body>
</html>