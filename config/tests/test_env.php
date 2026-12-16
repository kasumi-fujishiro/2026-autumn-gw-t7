<?php
declare(strict_types=1);

require_once __DIR__ . '/../env.php';

$passed = 0;
$failed = 0;

function envTestCheck(string $name, bool $condition): void
{
    global $passed, $failed;

    if ($condition) {
        $passed++;
        echo "[PASS] {$name}\n";
    } else {
        $failed++;
        echo "[FAIL] {$name}\n";
    }
}

$prefix = 'FIRSTSTEP_TEST_' . bin2hex(random_bytes(8)) . '_';

$keys = [];

foreach ([
    'NORMAL', 'EXISTING', 'EMPTY', 'EQUALS',
    'SPACES', 'COMMENT', 'DUPLICATE', 'LATE',
    'LEGACY', 'EXISTING_EMPTY', 'NUL'
] as $name) {
    $keys[$name] = $prefix . $name;
}

$path = tempnam(sys_get_temp_dir(), 'firststep-env-');
$legacyPath = tempnam(sys_get_temp_dir(), 'firststep-legacy-');

register_shutdown_function(
    static function () use ($keys, $path, $legacyPath): void {
        foreach ($keys as $key) {
            putenv($key);
        }

        foreach ([$path, $legacyPath] as $file) {
            if (is_string($file) && is_file($file)) {
                unlink($file);
            }
        }
    }
);

if ($path === false || $legacyPath === false) {
    throw new RuntimeException('一時ファイルの作成に失敗しました。');
}

putenv($keys['EXISTING'] . '=server_value');
putenv($keys['EXISTING_EMPTY'] . '=');

$content = implode("\n", [
    '',
    '# コメント',
    '  # ' . $keys['COMMENT'] . '=ignored',
    $keys['NORMAL'] . '=sample',
    $keys['EXISTING'] . '=file_value',
    $keys['EMPTY'] . '=',
    $keys['EQUALS'] . '=a=b=c',
    '  ' . $keys['SPACES'] . ' = trimmed  ',
    $keys['DUPLICATE'] . '=first',
    $keys['DUPLICATE'] . '=second',
    $keys['EXISTING_EMPTY'] . '=file_value',
    $keys['NUL'] . "=invalid\0value",
    'INVALID LINE',
    'INVALID KEY=value',
    '=invalid',
]);

if (file_put_contents($path, $content) === false) {
    throw new RuntimeException('テスト設定の作成に失敗しました。');
}

loadCommonEnv($path);

envTestCheck(
    '通常の環境変数を読み込める',
    getenv($keys['NORMAL']) === 'sample'
);

envTestCheck(
    '設定済みの環境変数を上書きしない',
    getenv($keys['EXISTING']) === 'server_value'
);

envTestCheck(
    '空文字列を設定できる',
    getenv($keys['EMPTY']) === ''
);

envTestCheck(
    '値に含まれる等号を保持する',
    getenv($keys['EQUALS']) === 'a=b=c'
);

envTestCheck(
    '前後の空白を除去する',
    getenv($keys['SPACES']) === 'trimmed'
);

envTestCheck(
    'コメント行を無視する',
    getenv($keys['COMMENT']) === false
);

envTestCheck(
    '重複する設定は最初の値を優先する',
    getenv($keys['DUPLICATE']) === 'first'
);

envTestCheck(
    '設定済みの空文字列も上書きしない',
    getenv($keys['EXISTING_EMPTY']) === ''
);

envTestCheck(
    'NULLバイトを含む値を拒否する',
    getenv($keys['NUL']) === false
);

envTestCheck(
    '不正な変数名を無視する',
    getenv('INVALID KEY') === false
);

file_put_contents(
    $path,
    "\n" . $keys['LATE'] . '=late',
    FILE_APPEND
);

loadCommonEnv($path);

envTestCheck(
    '同一ファイルを再読み込みしない',
    getenv($keys['LATE']) === false
);

loadCommonEnv($path . '.missing');

envTestCheck(
    '存在しない設定ファイルでも処理を継続する',
    getenv($keys['NORMAL']) === 'sample'
);

file_put_contents(
    $legacyPath,
    $keys['LEGACY'] . '=compatible'
);

loadEnv($legacyPath);

envTestCheck(
    '既存のloadEnv形式で読み込める',
    getenv($keys['LEGACY']) === 'compatible'
);

envTestCheck(
    'デフォルトパスがリポジトリ直下を指す',
    COMMON_ENV_FILE_PATH === __DIR__ . '/../../config/../.env'
        || dirname(__DIR__, 2) . '/.env'
            === dirname(dirname(COMMON_ENV_FILE_PATH)) . '/.env'
        || COMMON_ENV_FILE_PATH === dirname(__DIR__) . '/../.env'
);

echo "\n成功: {$passed} 件\n";
echo "失敗: {$failed} 件\n";

exit($failed === 0 ? 0 : 1);
