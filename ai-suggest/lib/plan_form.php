<?php
declare(strict_types=1);

// 「AIで計画を作る・作り直す」ボタンのフォーム。一覧・詳細の3か所で使うので、ここにまとめる。
// 送り先（create_plan.php）が必要とする値を、どの画面でも同じ形で送るため。

require_once __DIR__ . '/html.php';

const PLAN_FORM_BUTTON_CLASS_PRIMARY = 'button';
const PLAN_FORM_BUTTON_CLASS_SECONDARY = 'button button-secondary';

/**
 * $return_to は create_plan.php の PLAN_RETURN_PAGES のキー（'index' か 'suggest'）。
 * $confirm_message を渡すと、送る前に確認ダイアログを出す（assets/plan_form.js が読む）。
 */
function render_plan_form(
    string $csrf_token,
    int $task_id,
    int $free_time_minutes,
    string $return_to,
    string $button_label,
    string $button_class = PLAN_FORM_BUTTON_CLASS_PRIMARY,
    ?string $confirm_message = null
): string {
    $confirm_attribute = $confirm_message === null
        ? ''
        : ' data-confirm="' . escape_html($confirm_message) . '"';

    return '<form class="plan-form" method="post" action="create_plan.php"' . $confirm_attribute . '>'
        . '<input type="hidden" name="csrf_token" value="' . escape_html($csrf_token) . '">'
        . '<input type="hidden" name="task_id" value="' . $task_id . '">'
        . '<input type="hidden" name="time" value="' . $free_time_minutes . '">'
        . '<input type="hidden" name="return_to" value="' . escape_html($return_to) . '">'
        . '<button class="' . escape_html($button_class) . '" type="submit">' . escape_html($button_label) . '</button>'
        . '</form>';
}
