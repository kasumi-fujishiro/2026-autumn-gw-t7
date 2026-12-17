<?php

declare(strict_types=1);

/**
 * 共通ナビゲーション。
 * 相対パスの起点は各画面から明示的に指定する。
 */
function renderFirstStepNavigation(
    string $active,
    string $base = './',
    int $minutes = 15,
    ?string $resumeUrl = null
): void {
    $minutes = max(1, min(120, (int)(
        $_SESSION['firststep_ui_time'] ?? $minutes
    )));

    $unread = 0;

    if (
        session_status() === PHP_SESSION_ACTIVE
        && is_int($_SESSION['user_id'] ?? null)
        && $_SESSION['user_id'] > 0
    ) {
        try {
            require_once __DIR__ . '/../database/connection.php';
            require_once __DIR__ . '/../database/repositories/notification.php';

            $unread = notifyGetUnreadCount(
                getCommonPdo(),
                $_SESSION['user_id']
            );
        } catch (Throwable $exception) {
            error_log('Navigation unread count lookup failed.');
        }
    }

    $aiListUrl = 'ai-suggest/?time=' . $minutes;

    $defaults = [
        'home' => 'home.php',
        'todo' => 'todo/',
        'ai' => $aiListUrl,
    ];

    $urls = $defaults;

    if (session_status() === PHP_SESSION_ACTIVE
        && isset($defaults[$active])) {
        $_SESSION['firststep_resume'][$active] =
            $resumeUrl ?? $defaults[$active];
    }

    foreach ($defaults as $tab => $defaultUrl) {
        $url = $_SESSION['firststep_resume'][$tab]
            ?? $defaultUrl;

        if (!is_string($url)) {
            continue;
        }

        $path = parse_url($url, PHP_URL_PATH);

        $allowed = [
            'home.php',
            'todo/',
            'ai-suggest/',
            'ai-suggest/suggest.php',
            'project/pages/info.php',
            'learning/index.php',
        ];

        if (!in_array($path, $allowed, true)) {
            continue;
        }

        parse_str(
            parse_url($url, PHP_URL_QUERY) ?? '',
            $params
        );

        $taskId = $params['task_id']
            ?? $params['edit'] ?? null;

        if ($taskId !== null) {
            try {
                require_once __DIR__
                    . '/../todo/repository.php';

                $id = filter_var(
                    $taskId,
                    FILTER_VALIDATE_INT,
                    ['options' => ['min_range' => 1]]
                );

                if (
                    $id === false
                    || todoGetTask(
                        $_SESSION['user_id'], $id
                    ) === null
                ) {
                    unset($_SESSION['firststep_resume'][$tab]);
                    continue;
                }
            } catch (Throwable $exception) {
                continue;
            }
        }

        if ($path === 'learning/index.php') {
            try {
                require_once __DIR__
                    . '/../learning/lib/session.php';

                $stepId = filter_var(
                    $params['step_id'] ?? null,
                    FILTER_VALIDATE_INT,
                    ['options' => ['min_range' => 1]]
                );

                if (
                    $stepId === false
                    || findLearningQuiz(
                        getCommonPdo(),
                        $_SESSION['user_id'],
                        $stepId
                    ) === null
                ) {
                    unset($_SESSION['firststep_resume'][$tab]);
                    continue;
                }
            } catch (Throwable $exception) {
                continue;
            }
        }

        $urls[$tab] = $url;
    }

    $homeUrl = $urls['home'];
    $todoUrl = $urls['todo'];
    $aiUrl = $urls['ai'];

    $items = [
        'home' => [
            'label' => 'ホーム',
            'url' => $homeUrl,
            'icon' => '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/>',
        ],
        'todo' => [
            'label' => 'ToDo',
            'url' => $todoUrl,
            'icon' => '<path d="m3 6 2 2 4-4M11 6h10M3 12l2 2 4-4M11 12h10M3 18l2 2 4-4M11 18h10"/>',
        ],
        'ai' => [
            'label' => 'AI提案',
            'url' => $aiUrl,
            'icon' => '<path d="m12 3 2.5 6.5L21 12l-6.5 2.5L12 21l-2.5-6.5L3 12l6.5-2.5zM5 3v4M3 5h4M19 17v4M17 19h4"/>',
        ],
        'progress' => [
            'label' => '進捗・通知',
            'url' => 'progress.php',
            'icon' => '<path d="M3 3v18h18M8 17v-5M13 17V8M18 17V4"/>',
        ],
    ];

    echo '<nav class="firststep-nav" aria-label="メインナビゲーション">';

    foreach ($items as $key => $item) {
        $selected = $active === $key;

        // 選択中のタブを再度押した場合は一覧へ戻る。
        $destination = $selected
            ? ($defaults[$key] ?? $item['url'])
            : $item['url'];

        $url = htmlspecialchars(
            $base . $destination,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

        echo '<a href="' . $url . '" class="firststep-nav-item'
            . ($selected ? ' is-active' : '') . '"'
            . ($selected ? ' aria-current="page"' : '') . '>';

        echo '<span class="firststep-nav-icon">';
        echo '<svg viewBox="0 0 24 24" aria-hidden="true">';
        echo $item['icon'];
        echo '</svg>';

        if ($key === 'progress' && $unread > 0) {
            $label = $unread > 99 ? '99+' : (string)$unread;

            echo '<span class="firststep-unread-badge" aria-label="未読通知'
                . $unread . '件">' . $label . '</span>';
        }

        echo '</span>';

        echo '<span>' . $item['label'] . '</span>';
        echo '</a>';
    }

    echo '</nav>';
    echo '<script src="'
        . htmlspecialchars($base, ENT_QUOTES, 'UTF-8')
        . 'common/ui-state.js" defer></script>';
}
