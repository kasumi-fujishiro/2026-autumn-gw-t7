<?php
declare(strict_types=1);

require_once __DIR__ . '/../connection.php';

const NOTIFY_MAX_TITLE_LENGTH = 200;
const NOTIFY_MAX_SUMMARY_LENGTH = 2000;
const NOTIFY_MAX_SOURCE_LENGTH = 50;
const NOTIFY_MAX_URL_LENGTH = 2048;
const NOTIFY_MAX_LIST_LIMIT = 100;

function notifyValidateText(
    string $value,
    int $maxLength
): bool {
    return mb_check_encoding($value, 'UTF-8')
        && !str_contains($value, "\0")
        && trim($value) !== ''
        && mb_strlen(trim($value), 'UTF-8') <= $maxLength;
}

/**
 * 遷移先はアプリ内の絶対パスに限定する。
 */
function notifyValidateTargetUrl(?string $url): bool
{
    if ($url === null) {
        return true;
    }

    return strlen($url) <= NOTIFY_MAX_URL_LENGTH
        && str_starts_with($url, '/')
        && !str_starts_with($url, '//')
        && !str_contains($url, '\\')
        && !str_contains($url, '%')
        && preg_match('/[\x00-\x20\x7f]/', $url) === 0;
}

/**
 * 本人向けの通知を登録する。
 */
function notifyCreate(
    PDO $pdo,
    int $userId,
    ?int $taskId,
    string $title,
    string $summary,
    ?string $sourceType,
    ?string $targetUrl,
    int $createdAt
): ?string {
    if (
        !notifyValidateText($title, NOTIFY_MAX_TITLE_LENGTH)
        || !notifyValidateText($summary, NOTIFY_MAX_SUMMARY_LENGTH)
        || ($sourceType !== null
            && !notifyValidateText(
                $sourceType, NOTIFY_MAX_SOURCE_LENGTH
            ))
        || !notifyValidateTargetUrl($targetUrl)
        || $createdAt <= 0
    ) {
        throw new InvalidArgumentException(
            '通知の形式が不正です。'
        );
    }

    $id = 'notif-' . bin2hex(random_bytes(16));

    $stmt = $pdo->prepare(
        'INSERT INTO notifications (
            id, user_id, task_id, title, summary,
            source_type, target_url, is_read, created_at
         )
         SELECT :id, u.id, :task_id, :title, :summary,
                :source_type, :target_url, 0, :created_at
         FROM users AS u
         WHERE u.id = :user_id
           AND (
               :task_id IS NULL
               OR EXISTS (
                   SELECT 1 FROM tasks
                   WHERE id = :task_id
                     AND user_id = u.id
                     AND deleted_at IS NULL
               )
           )'
    );

    $stmt->bindValue(':id', $id, PDO::PARAM_STR);
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->bindValue(
        ':task_id',
        $taskId,
        $taskId === null ? PDO::PARAM_NULL : PDO::PARAM_INT
    );
    $stmt->bindValue(':title', trim($title), PDO::PARAM_STR);
    $stmt->bindValue(':summary', trim($summary), PDO::PARAM_STR);
    $stmt->bindValue(
        ':source_type',
        $sourceType === null ? null : trim($sourceType),
        $sourceType === null ? PDO::PARAM_NULL : PDO::PARAM_STR
    );
    $stmt->bindValue(
        ':target_url',
        $targetUrl,
        $targetUrl === null ? PDO::PARAM_NULL : PDO::PARAM_STR
    );
    $stmt->bindValue(':created_at', $createdAt, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->rowCount() === 1 ? $id : null;
}

/**
 * 本人の通知一覧を取得する。
 */
function notifyGetNotifications(
    PDO $pdo,
    int $userId,
    bool $unreadOnly = false,
    int $limit = 50
): array {
    if ($limit < 1 || $limit > NOTIFY_MAX_LIST_LIMIT) {
        throw new InvalidArgumentException(
            '通知の取得件数が不正です。'
        );
    }

    $stmt = $pdo->prepare(
        'SELECT n.*
         FROM notifications AS n
         WHERE n.user_id = :user_id
           AND (:unread_only = 0 OR n.is_read = 0)
           AND (
               n.task_id IS NULL
               OR EXISTS (
                   SELECT 1 FROM tasks AS t
                   WHERE t.id = n.task_id
                     AND t.user_id = n.user_id
                     AND t.deleted_at IS NULL
               )
           )
         ORDER BY n.created_at DESC, n.id DESC
         LIMIT :limit'
    );

    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->bindValue(
        ':unread_only', (int) $unreadOnly, PDO::PARAM_INT
    );
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();

    $notifications = $stmt->fetchAll();

    foreach ($notifications as &$notification) {
        $notification['is_read'] = (bool) $notification['is_read'];
    }
    unset($notification);

    return $notifications;
}

/**
 * 本人の未読通知件数を取得する。
 */
function notifyGetUnreadCount(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM notifications AS n
         WHERE n.user_id = :user_id
           AND n.is_read = 0
           AND (
               n.task_id IS NULL
               OR EXISTS (
                   SELECT 1 FROM tasks AS t
                   WHERE t.id = n.task_id
                     AND t.user_id = n.user_id
                     AND t.deleted_at IS NULL
               )
           )'
    );

    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->execute();

    return (int) $stmt->fetchColumn();
}

/**
 * 本人の通知を既読にする。
 */
function notifyMarkRead(
    PDO $pdo,
    int $userId,
    string $notificationId
): bool {
    $stmt = $pdo->prepare(
        'UPDATE notifications
         SET is_read = 1
         WHERE id = :id
           AND user_id = :user_id
           AND (
               task_id IS NULL
               OR EXISTS (
                   SELECT 1 FROM tasks AS t
                   WHERE t.id = notifications.task_id
                     AND t.user_id = notifications.user_id
                     AND t.deleted_at IS NULL
               )
           )'
    );

    $stmt->bindValue(':id', $notificationId, PDO::PARAM_STR);
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->rowCount() === 1;
}
