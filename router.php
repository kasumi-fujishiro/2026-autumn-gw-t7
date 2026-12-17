<?php
declare(strict_types=1);

// 必要な画面とAPIだけをWeb公開対象とする。
const PUBLIC_PHP_ROUTES = [
    '/' => '/front.php',
    '/front.php' => '/front.php',
    '/home.php' => '/home.php',
    '/todo/' => '/todo/index.php',
    '/todo/index.php' => '/todo/index.php',
    '/ai-suggest/' => '/ai-suggest/index.php',
    '/ai-suggest/index.php' => '/ai-suggest/index.php',
    '/ai-suggest/suggest.php' => '/ai-suggest/suggest.php',
    '/ai-suggest/create_plan.php' => '/ai-suggest/create_plan.php',
    '/project/pages/info.php' => '/project/pages/info.php',
    '/project/api/collect.php' => '/project/api/collect.php',
    '/learning/' => '/learning/index.php',
    '/learning/index.php' => '/learning/index.php',
    '/progress.php' => '/progress.php',
    '/notify.php' => '/notify.php',
    '/notify.php/' => '/notify.php',
    '/notify.php/health' => '/notify.php',
    '/notify.php/api/csrf' => '/notify.php',
    '/notify.php/api/notifications' => '/notify.php',
    '/notify.php/api/progress' => '/notify.php',
    '/notify.php/api/progress/history' => '/notify.php',
    '/notify.php/api/next-action' => '/notify.php',
    '/health' => '/notify.php',
    '/api/csrf' => '/notify.php',
    '/api/notifications' => '/notify.php',
    '/api/progress' => '/notify.php',
    '/api/progress/history' => '/notify.php',
    '/api/next-action' => '/notify.php',
];

const PUBLIC_STATIC_FILES = [
    '/common/ui.css',
    '/common/phone-preview.css',
    '/common/ui-state.js',
    '/todo/style.css',
    '/ai-suggest/assets/style.css',
    '/ai-suggest/assets/plan_form.js',
    '/learning/style.css',
];

$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$requestPath = explode('?', $requestUri, 2)[0];

// 曖昧なパス解釈を避け、許可リストとの完全一致で判定する。
// ディレクトリ形式のURLを統一し、相対リンクを維持する。
if (in_array($requestPath, ['/todo', '/ai-suggest', '/learning'], true)) {
    $query = explode('?', $requestUri, 2)[1] ?? '';
    $location = $requestPath . '/' . ($query === '' ? '' : '?' . $query);
    header('Location: ' . $location, true, 308);
    return true;
}

// 通知IDを含む既読更新APIも、既存のID形式に限定する。
$isNotificationReadRoute = preg_match(
    '#\A(?:/notify\.php)?/api/notifications/notif-[a-f0-9]{32}/read\z#',
    $requestPath
) === 1;

if (isset(PUBLIC_PHP_ROUTES[$requestPath]) || $isNotificationReadRoute) {
    $scriptPath = PUBLIC_PHP_ROUTES[$requestPath] ?? '/notify.php';
    $scriptFile = __DIR__ . $scriptPath;

    if (is_file($scriptFile) && realpath($scriptFile) === $scriptFile) {
        $_SERVER['SCRIPT_NAME'] = $scriptPath;
        $_SERVER['PHP_SELF'] = $scriptPath;
        $_SERVER['SCRIPT_FILENAME'] = $scriptFile;

        chdir(dirname($scriptFile));
        require $scriptFile;
        return true;
    }
}

if (in_array($requestPath, PUBLIC_STATIC_FILES, true)) {
    $staticFile = __DIR__ . $requestPath;

    if (is_file($staticFile) && realpath($staticFile) === $staticFile) {
        return false;
    }
}

// 内部ファイルの存在を外部に知らせない。
http_response_code(404);
header('Content-Type: text/plain; charset=UTF-8');
echo 'Not Found';

return true;
