<?php
declare(strict_types=1);

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/../database/connection.php';

/**
 * セッション内のユーザー情報と有効期限を検証する。
 */
function hasValidCommonUserSession(int $now): bool
{
    $userId = $_SESSION['user_id'] ?? null;
    $createdAt = $_SESSION['created_at'] ?? null;
    $lastActivityAt = $_SESSION['last_activity_at'] ?? null;

    if (
        !is_int($userId)
        || $userId <= 0
        || !is_int($createdAt)
        || !is_int($lastActivityAt)
    ) {
        return false;
    }

    if (
        $createdAt <= 0
        || $createdAt > $lastActivityAt
        || $lastActivityAt > $now
    ) {
        return false;
    }

    // GCの実行状況に依存せず、有効期限を判定する。
    return ($now - $lastActivityAt)
        < COMMON_SESSION_LIFETIME;
}

/**
 * 共通DBにユーザーが存在するか確認する。
 */
function commonUserExists(PDO $pdo, int $userId): bool
{
    $statement = $pdo->prepare(
        'SELECT id FROM users WHERE id = :id'
    );

    $statement->bindValue(
        ':id',
        $userId,
        PDO::PARAM_INT
    );

    $statement->execute();

    return $statement->fetchColumn() !== false;
}

/**
 * 新しい匿名ユーザーを共通DBに登録する。
 */
function createCommonUser(PDO $pdo, int $now): int
{
    if ($pdo->inTransaction()) {
        throw new RuntimeException(
            'ユーザー登録はトランザクション開始前に行ってください。'
        );
    }

    $statement = $pdo->prepare(
        'INSERT INTO users (created_at)
         VALUES (:created_at)'
    );

    $statement->bindValue(
        ':created_at',
        $now,
        PDO::PARAM_INT
    );

    $statement->execute();

    $userId = (int) $pdo->lastInsertId();

    if ($userId <= 0) {
        throw new RuntimeException(
            'ユーザーIDの取得に失敗しました。'
        );
    }

    return $userId;
}

/**
 * 現在の匿名ユーザーのIDを取得する。
 */
function getCurrentUserId(): int
{
    if (headers_sent()) {
        throw new RuntimeException(
            'ユーザー識別は画面出力前に行ってください。'
        );
    }

    try {
        $pdo = getCommonPdo();

        // 各機能のロールバックによってユーザー登録が取り消されることを防ぐ。
        if ($pdo->inTransaction()) {
            throw new RuntimeException(
                'ユーザー識別はトランザクション開始前に行ってください。'
            );
        }

        startCommonSession();

        $now = time();

        if (hasValidCommonUserSession($now)) {
            $userId = $_SESSION['user_id'];

            if (commonUserExists($pdo, $userId)) {
                refreshCommonSessionCookie();

                $_SESSION['last_activity_at'] = $now;

                return $userId;
            }
        }

        // 古い利用者のセッション情報を引き継がない。
        $_SESSION = [];

        // 新しい利用者の識別前にセッションIDを更新する。
        if (!@session_regenerate_id(true)) {
            throw new RuntimeException(
                'セッションIDの更新に失敗しました。'
            );
        }

        $userId = createCommonUser($pdo, $now);

        $_SESSION['user_id'] = $userId;
        $_SESSION['created_at'] = $now;
        $_SESSION['last_activity_at'] = $now;

        // ID更新時にCookieが発行されるため、ここでは再発行しない。
        return $userId;

    } catch (PDOException $exception) {
        throw new RuntimeException(
            '共通ユーザー情報の処理に失敗しました。'
        );
    }
}
