<?php

declare(strict_types=1);

/**
 * 共通ナビゲーション。
 * 相対パスの起点は各画面から明示的に指定する。
 */
function renderFirstStepNavigation(
    string $active,
    string $base = './',
    int $minutes = 15
): void {
    $minutes = max(1, min(120, $minutes));

    $items = [
        'home' => [
            'label' => 'ホーム',
            'url' => 'home.php',
            'icon' => '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1z"/>',
        ],
        'todo' => [
            'label' => 'ToDo',
            'url' => 'todo/',
            'icon' => '<path d="m3 6 2 2 4-4M11 6h10M3 12l2 2 4-4M11 12h10M3 18l2 2 4-4M11 18h10"/>',
        ],
        'ai' => [
            'label' => 'AI提案',
            'url' => 'ai-suggest/?time=' . $minutes,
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

        $url = htmlspecialchars(
            $base . $item['url'],
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

        echo '<a href="' . $url . '" class="firststep-nav-item'
            . ($selected ? ' is-active' : '') . '"'
            . ($selected ? ' aria-current="page"' : '') . '>';

        echo '<span class="firststep-nav-icon">';
        echo '<svg viewBox="0 0 24 24" aria-hidden="true">';
        echo $item['icon'];
        echo '</svg></span>';

        echo '<span>' . $item['label'] . '</span>';
        echo '</a>';
    }

    echo '</nav>';
}
