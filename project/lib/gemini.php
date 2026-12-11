<?php
require_once __DIR__ . '/env.php';
loadEnv(__DIR__ . '/../.env');

function collectInfo(string $title, string $memo = ''): array
{
    $apiKey = getenv('GEMINI_API_KEY');
    if (!$apiKey) {
        return ['ok' => false, 'error' => 'APIキーが設定されていません'];
    }

    $model = getenv('GEMINI_MODEL') ?: 'gemini-3.7-flash';
    $url   = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";

    $prompt = <<<EOT
あなたはユーザーのToDoの「最初の一歩」を助けるアシスタントです。
Web検索で関連情報を調べ、必ず次の形式で日本語で出力してください。

タスク：{$title}
メモ：{$memo}

【要点】
- （3つ以内。各40字程度）
【最初の一歩】
（初心者が最初にやるべきことを1つ）

検索結果にある情報だけを使い、推測は書かないでください。
EOT;

    $body = [
        'contents' => [['parts' => [['text' => $prompt]]]],
        'tools'    => [['google_search' => new stdClass()]],
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            "x-goog-api-key: {$apiKey}",
        ],
        CURLOPT_POSTFIELDS     => json_encode($body, JSON_UNESCAPED_UNICODE),
        CURLOPT_TIMEOUT        => 60,
    ]);
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($res === false || $code !== 200) {
        return ['ok' => false, 'error' => "API呼び出しに失敗しました (HTTP {$code})"];
    }

    $data = json_decode($res, true);
    $cand = $data['candidates'][0] ?? null;
    $text = $cand['content']['parts'][0]['text'] ?? '';
    if ($text === '') {
        return ['ok' => false, 'error' => '結果が空でした'];
    }

    // 「要点」と「最初の一歩」を分解
    $keyPoints = [];
    $firstStep = '';
    if (preg_match('/【要点】(.*?)【最初の一歩】(.*)/su', $text, $m)) {
        foreach (preg_split('/\R/u', trim($m[1])) as $line) {
            $line = trim(ltrim(trim($line), "-・* "));
            if ($line !== '') {
                $keyPoints[] = $line;
            }
        }
        $firstStep = trim($m[2]);
    }

    // 出典
    $sources = [];
    foreach ($cand['groundingMetadata']['groundingChunks'] ?? [] as $c) {
        $sources[] = [
            'title' => $c['web']['title'] ?? '',
            'url'   => $c['web']['uri'] ?? '',
        ];
    }

    return [
        'ok'         => true,
        'summary'    => $text,
        'key_points' => $keyPoints,
        'first_step' => $firstStep,
        'sources'    => $sources,
    ];
}