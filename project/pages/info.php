<?php
declare(strict_types=1);

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../../common/user.php';
require_once __DIR__ . '/../../database/repositories/collector.php';

function h(?string $s): string
{
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

function formatCollectedAt(int $timestamp): string
{
    return (new DateTimeImmutable('@' . $timestamp))
        ->setTimezone(new DateTimeZone('Asia/Tokyo'))
        ->format('Y-m-d H:i:s');
}

try {
    $userId = getCurrentUserId();
    $pdo = getPdo();

    $taskId = filter_var(
        $_GET['task_id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($taskId === false) {
        http_response_code(400);
        exit('task_idが不正です。');
    }

    $task = collectorGetTask($pdo, $userId, $taskId);

    if ($task === null) {
        http_response_code(404);
    }

    $info = $task === null
        ? null
        : collectorGetLatestInfo($pdo, $userId, $taskId);

    if (!isset($_SESSION['collector_csrf_token'])) {
        $_SESSION['collector_csrf_token'] = bin2hex(random_bytes(32));
    }

    $csrfToken = $_SESSION['collector_csrf_token'];

    $keyPoints = $info
        ? (json_decode($info['key_points'], true) ?: [])
        : [];

    $sources = $info
        ? (json_decode($info['sources'], true) ?: [])
        : [];

    // 出典リンクには有効なHTTP・HTTPS URLのみを使用する。
    $sources = array_filter($sources, static function ($source): bool {
        $url = $source['url'] ?? null;

        return is_string($url)
            && filter_var($url, FILTER_VALIDATE_URL) !== false
            && in_array(
                strtolower(parse_url($url, PHP_URL_SCHEME) ?? ''),
                ['http', 'https'],
                true
            );
    });

} catch (Throwable $exception) {
    http_response_code(500);
    exit('情報の取得に失敗しました。');
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title>収集した情報</title>
  <style>
    :root {
      --bg: #f4f6fb; --card: #ffffff; --text: #1f2937; --muted: #6b7280;
      --primary: #4f46e5; --primary-soft: #eef2ff;
      --accent1: #6366f1; --accent2: #8b5cf6; --border: #e5e7eb;
    }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      font-family: -apple-system, "Hiragino Sans", "Noto Sans JP", sans-serif;
      background: var(--bg); color: var(--text); line-height: 1.7;
    }
    .wrap { max-width: 640px; margin: 0 auto; padding: 24px 16px 48px; }
    .badge {
      display: inline-block; font-size: 12px; color: var(--primary);
      background: var(--primary-soft); padding: 4px 10px; border-radius: 999px; margin-bottom: 8px;
    }
    h1 { font-size: 24px; margin: 0 0 20px; line-height: 1.4; }
    .card {
      background: var(--card); border: 1px solid var(--border); border-radius: 16px;
      padding: 18px 20px; margin-bottom: 16px; box-shadow: 0 2px 8px rgba(0,0,0,0.04);
    }
    .card h2 { font-size: 14px; margin: 0 0 12px; color: var(--muted); letter-spacing: 0.05em; }
    .step {
      background: linear-gradient(135deg, var(--accent1), var(--accent2));
      color: #fff; border: none; box-shadow: 0 8px 20px rgba(99,102,241,0.3);
    }
    .step h2 { color: rgba(255,255,255,0.85); }
    .step p { margin: 0; font-size: 17px; font-weight: 600; line-height: 1.6; }
    .points { list-style: none; margin: 0; padding: 0; }
    .points li {
      display: flex; gap: 12px; align-items: flex-start;
      padding: 10px 0; border-bottom: 1px solid var(--border);
    }
    .points li:last-child { border-bottom: none; }
    .num {
      flex: none; width: 26px; height: 26px; border-radius: 50%;
      background: var(--primary-soft); color: var(--primary);
      font-size: 13px; font-weight: 700;
      display: flex; align-items: center; justify-content: center; margin-top: 2px;
    }
    .sources { display: flex; flex-wrap: wrap; gap: 8px; }
    .sources a {
      font-size: 13px; color: var(--primary); background: var(--primary-soft);
      text-decoration: none; padding: 6px 12px; border-radius: 999px;
      max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
    }
    .sources a:hover { background: #e0e7ff; }
    .empty { text-align: center; color: var(--muted); padding: 32px 16px; }
    .meta { font-size: 12px; color: var(--muted); text-align: right; margin: 4px 4px 20px; }
    .btn {
      width: 100%; padding: 14px; font-size: 16px; font-weight: 600; color: #fff;
      background: var(--primary); border: none; border-radius: 12px; cursor: pointer;
      display: flex; align-items: center; justify-content: center; gap: 8px;
    }
    .btn:hover { filter: brightness(1.08); }
    .btn:disabled { opacity: 0.7; cursor: wait; }
    .spinner {
      display: none; width: 16px; height: 16px;
      border: 2px solid rgba(255,255,255,0.4); border-top-color: #fff;
      border-radius: 50%; animation: spin 0.8s linear infinite;
    }
    .loading .spinner { display: inline-block; }
    @keyframes spin { to { transform: rotate(360deg); } }
    #msg { text-align: center; font-size: 14px; color: var(--muted); margin-top: 12px; min-height: 1.5em; }
    #msg.error { color: #dc2626; }
  </style>
  <link rel="stylesheet" href="../../common/ui.css">
</head>
<body class="firststep-ui firststep-content <?= ($_SESSION['firststep_ui_mode'] ?? 'morning') === 'evening' ? 'evening-mode' : '' ?>">
<div class="wrap">
  <header class="app-header">
    <a class="back-link"
       href="<?= match ($_GET['from'] ?? '') {
           'home' => '../../home.php',
           'todo' => '../../todo/',
           default => '../../ai-suggest/',
       } ?>"
       aria-label="一覧へ戻る">←</a>
    <h1 class="app-title" style="margin: 0;">AI情報収集</h1>
  </header>
<?php if (!$task): ?>
  <div class="card empty">ToDoが見つかりません。</div>
<?php else: ?>
  <span class="badge">AIが調べました</span>
  <h1><?= h($task['title']) ?></h1>

  <?php if (!$info): ?>
    <div class="card empty">
      まだ情報が収集されていません。<br>
      下のボタンでAIに調べてもらいましょう。
    </div>
  <?php else: ?>
    <div class="card step">
      <h2>🚀 最初の一歩</h2>
      <p><?= nl2br(h($info['first_step'])) ?></p>
    </div>

    <div class="card">
      <h2>📌 要点</h2>
      <ul class="points">
        <?php foreach ($keyPoints as $i => $p): ?>
          <li><span class="num"><?= $i + 1 ?></span><span><?= h($p) ?></span></li>
        <?php endforeach; ?>
      </ul>
    </div>

    <?php if ($sources): ?>
    <div class="card">
      <h2>🔗 出典</h2>
      <div class="sources">
        <?php foreach ($sources as $s): ?>
          <a href="<?= h($s['url']) ?>" target="_blank" rel="noopener"><?= h($s['title'] ?: $s['url']) ?></a>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <div class="meta">取得日時：<?= h(formatCollectedAt((int)$info['collected_at'])) ?></div>
  <?php endif; ?>

  <button id="recollect" class="btn">
    <span class="spinner"></span>
    <span id="label"><?= $info ? '情報を再収集する' : '情報を収集する' ?></span>
  </button>
  <div id="msg"></div>

  <script>
    const btn = document.getElementById('recollect');
    const label = document.getElementById('label');
    const msg = document.getElementById('msg');

    btn.addEventListener('click', async () => {
      btn.disabled = true;
      btn.classList.add('loading');
      label.textContent = '収集中…';
      msg.className = '';
      msg.textContent = '数十秒かかることがあります';
      try {
        const res = await fetch('../api/collect.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams({
            task_id: '<?= (int)$taskId ?>',
            csrf_token: '<?= h($csrfToken) ?>'
          })
        });
        const data = await res.json();
        if (data.ok) {
          location.reload();
          return;
        }
        msg.className = 'error';
        msg.textContent = '失敗しました：' + (data.error || '不明なエラー');
      } catch (err) {
        msg.className = 'error';
        msg.textContent = '通信に失敗しました。あとでもう一度お試しください。';
      }
      btn.disabled = false;
      btn.classList.remove('loading');
      label.textContent = '情報を再収集する';
    });
  </script>
<?php endif; ?>
</div>
<?php
require_once __DIR__ . '/../../common/ui.php';
$origin = match ($_GET['from'] ?? '') {
    'home' => 'home',
    'todo' => 'todo',
    default => 'ai',
};

$resumeUrl = $task !== null
    ? 'project/pages/info.php?' . http_build_query([
        'task_id' => $taskId,
        'from' => $origin,
    ])
    : null;

renderFirstStepNavigation(
    $origin, '../../', 15, $resumeUrl
);
?>
</body>
</html>