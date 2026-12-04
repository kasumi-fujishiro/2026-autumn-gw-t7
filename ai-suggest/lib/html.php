<?php
declare(strict_types=1);

const STEP_TYPE_LABELS = [
    'read' => '読む',
    'quiz' => 'クイズ',
    'write' => '書く',
    'choose' => '選ぶ',
];

// 画面に出す文字は必ずこれを通す（HTMLとして解釈されて画面が崩れたり、XSSになったりするのを防ぐ）
function escape_html(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

function step_type_label(string $type): string
{
    return STEP_TYPE_LABELS[$type] ?? 'その他';
}