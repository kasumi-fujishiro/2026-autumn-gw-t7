<?php
declare(strict_types=1);

require_once __DIR__ . '/common/user.php';
require_once __DIR__ . '/database/repositories/notification.php';
require_once __DIR__ . '/database/repositories/progress.php';

date_default_timezone_set('Asia/Tokyo');

function h(mixed $value): string
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

try {
    $userId = getCurrentUserId();
    $pdo = getCommonPdo();

    if (!is_string($_SESSION['progress_csrf_token'] ?? null)) {
        $_SESSION['progress_csrf_token'] = bin2hex(random_bytes(32));
    }

    $csrfToken = $_SESSION['progress_csrf_token'];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? null;

        if (!is_string($token) || !hash_equals($csrfToken, $token)) {
            http_response_code(403);
            exit('不正なリクエストです。');
        }

        $id = $_POST['notification_id'] ?? null;

        if (
            !is_string($id)
            || !preg_match('/^notif-[a-f0-9]{32}$/D', $id)
        ) {
            http_response_code(400);
            exit('通知IDが不正です。');
        }

        if (!notifyMarkRead($pdo, $userId, $id)) {
            http_response_code(404);
            exit('通知が見つかりません。');
        }

        header('Location: progress.php', true, 303);
        exit;
    }

    $summary = progressGetSummary($pdo, $userId);
    $notifications = notifyGetNotifications($pdo, $userId);
    $unreadCount = notifyGetUnreadCount($pdo, $userId);
    $history = progressGetHistory($pdo, $userId);

} catch (Throwable $exception) {
    error_log('Progress page failed.');
    http_response_code(500);
    exit('進捗情報の取得に失敗しました。');
}

$statusLabels = [
    'pending' => '未着手',
    'in_progress' => '進行中',
    'completed' => '完了',
];

$rate = max(0, min(100, (int)$summary['completion_rate']));
?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>進捗・通知 | FirstStep AI</title>
<style>
* { box-sizing: border-box; }
body {
    margin: 0;
    background: #f5f7fa;
    color: #243247;
    font-family: -apple-system, BlinkMacSystemFont, sans-serif;
    line-height: 1.6;
}
main {
    max-width: 640px;
    margin: auto;
    padding: 24px 16px;
}
header {
    display: flex;
    align-items: center;
    gap: 16px;
    margin-bottom: 24px;
}
h1 { font-size: 23px; margin: 0; }
h2 { font-size: 18px; margin: 0 0 16px; }
h3 { font-size: 16px; margin: 0 0 6px; }
a { color: #345b8c; text-decoration: none; }
section {
    background: white;
    border: 1px solid #e1e6ed;
    border-radius: 14px;
    padding: 20px;
    margin-bottom: 16px;
}
.rate {
    font-size: 36px;
    font-weight: bold;
}
.track {
    height: 10px;
    background: #e7edf4;
    border-radius: 8px;
    overflow: hidden;
}
.fill {
    height: 100%;
    background: #42658b;
}
.stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    text-align: center;
    margin-top: 18px;
}
.stats strong {
    display: block;
    font-size: 22px;
}
.muted { color: #687587; font-size: 13px; }
.item {
    padding: 16px 0;
    border-top: 1px solid #e7ebf0;
}
.item p { margin: 6px 0; }
.notification-link {
    display: inline-block;
    margin-top: 8px;
    font-weight: 600;
    text-decoration: underline;
}
.unread {
    border-left: 3px solid #42658b;
    padding-left: 12px;
}
button {
    background: white;
    color: #345b8c;
    border: 1px solid #b9c8d9;
    border-radius: 8px;
    padding: 7px 14px;
    cursor: pointer;
    margin-top: 8px;
}
</style>
  <link rel="stylesheet" href="./common/ui.css">
</head>
<body class="firststep-ui firststep-content <?= ($_SESSION['firststep_ui_mode'] ?? 'morning') === 'evening' ? 'evening-mode' : '' ?>">
<main class="firststep-progress">
    <header class="app-header">

        <h1 class="app-title">進捗・通知</h1>
    </header>

    <section>
        <h2>タスクの進捗</h2>
        <div class="rate"><?= $rate ?>%</div>
        <div class="track">
            <div class="fill" style="width:<?= $rate ?>%"></div>
        </div>

        <div class="stats">
            <div>
                <strong><?= (int)$summary['total'] ?></strong>
                全タスク
            </div>
            <div>
                <strong><?= (int)$summary['completed'] ?></strong>
                完了
            </div>
            <div>
                <strong><?= (int)$summary['total'] - (int)$summary['completed'] ?></strong>
                未完了
            </div>
        </div>
    </section>

    <section>
        <h2>通知（未読 <?= $unreadCount ?>件）</h2>

        <?php if ($notifications === []): ?>
            <p class="muted">通知はありません。</p>
        <?php endif; ?>

        <?php foreach ($notifications as $notification): ?>
            <div class="item <?= $notification['is_read'] ? '' : 'unread' ?>">
                <h3><?= h($notification['title']) ?></h3>
                <p><?= h($notification['summary']) ?></p>
                <div class="muted">
                    <?= date('Y/m/d H:i', (int)$notification['created_at']) ?>
                    ・<?= $notification['is_read'] ? '既読' : '未読' ?>
                </div>

                <?php
                $targetUrl = $notification['target_url'] ?? null;

                $validTarget = is_string($targetUrl)
                    && notifyValidateTargetUrl($targetUrl)
                    && preg_match(
                        '~\A/(?:project/pages/info\.php\?task_id=|ai-suggest/suggest\.php\?task_id=|learning/index\.php\?step_id=)[1-9][0-9]*\z~',
                        $targetUrl
                    ) === 1;
                ?>

                <?php if ($validTarget): ?>
                    <p>
                        <a class="notification-link"
                           href="<?= h($targetUrl) ?>">
                            詳細を見る
                        </a>
                    </p>
                <?php endif; ?>

                <?php if (!$notification['is_read']): ?>
                    <form method="post">
                        <input type="hidden" name="csrf_token"
                               value="<?= h($csrfToken) ?>">
                        <input type="hidden" name="notification_id"
                               value="<?= h($notification['id']) ?>">
                        <button type="submit">既読にする</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </section>

    <section>
        <h2>進捗履歴</h2>

        <?php if ($history === []): ?>
            <p class="muted">進捗履歴はありません。</p>
        <?php endif; ?>

        <?php foreach ($history as $entry): ?>
            <div class="item">
                <h3><?= h($entry['title']) ?></h3>
                <p><?= h($statusLabels[$entry['status']] ?? $entry['status']) ?></p>
                <div class="muted">
                    <?= date('Y/m/d H:i', (int)$entry['recorded_at']) ?>
                </div>
            </div>
        <?php endforeach; ?>
    </section>
</main>
<?php
require_once __DIR__ . '/./common/ui.php';
renderFirstStepNavigation('progress', './', 15);
?>
</body>
</html>
