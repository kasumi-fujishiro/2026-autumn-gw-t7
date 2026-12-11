<?php
declare(strict_types=1);

// Gemini の返答（文字列）を検証し、④のデータの形に整える。
// AIは決めた形どおりに返さないことがあるため、ここで弾いて画面やDBに変な値を入れないようにする。

// ステップが多すぎると「最初の一歩」の手軽さが失われるため、上限を設ける
const GENERATED_PLAN_MIN_STEP_COUNT = 1;
const GENERATED_PLAN_MAX_STEP_COUNT = 8;
// ①⇔④の取り決め（空き時間 1〜120分）に収まる長さにする
const GENERATED_STEP_MIN_MINUTES = 1;
const GENERATED_STEP_MAX_MINUTES = 120;
// スマホのカードに収まる長さの目安
const GENERATED_STEP_TITLE_MAX_LENGTH = 100;
const GENERATED_STEP_REASON_MAX_LENGTH = 200;
const GENERATED_DIRECTION_MAX_LENGTH = 300;
const GENERATED_STEP_TYPES = ['read', 'quiz', 'write', 'choose'];
const GENERATED_STEP_INITIAL_STATUS = 'new';

/**
 * 成功：['ok' => true, 'plan' => ['direction' => ..., 'steps' => [...]]]
 * 失敗：['ok' => false, 'error' => 理由]
 * ③の collectInfo() と同じく、例外ではなく ok で結果を返す（呼び出し側で扱いを揃えるため）。
 */
function parse_generated_plan(string $response_text): array
{
    try {
        $decoded = json_decode(remove_code_fence($response_text), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            throw new InvalidArgumentException('返答がJSONのオブジェクトではありません');
        }
        return [
            'ok' => true,
            'plan' => [
                'direction' => validate_generated_text($decoded['direction'] ?? null, GENERATED_DIRECTION_MAX_LENGTH, 'direction'),
                'steps' => validate_generated_steps($decoded['steps'] ?? null),
            ],
        ];
    } catch (JsonException $exception) {
        return ['ok' => false, 'error' => '返答をJSONとして読めません'];
    } catch (InvalidArgumentException $exception) {
        return ['ok' => false, 'error' => $exception->getMessage()];
    }
}

/**
 * 「```json ... ```」で囲まれて返ってくることがあるため、囲みを外す。
 */
function remove_code_fence(string $response_text): string
{
    if (preg_match('/^\s*```(?:json)?\s*(.*?)\s*```\s*$/su', $response_text, $matches) === 1) {
        return $matches[1];
    }
    return $response_text;
}

function validate_generated_steps(mixed $raw_steps): array
{
    if (!is_array($raw_steps) || !array_is_list($raw_steps)) {
        throw new InvalidArgumentException('steps が配列ではありません');
    }
    $step_count = count($raw_steps);
    if ($step_count < GENERATED_PLAN_MIN_STEP_COUNT || $step_count > GENERATED_PLAN_MAX_STEP_COUNT) {
        throw new InvalidArgumentException("steps の数が範囲外です（{$step_count}個）");
    }

    $steps = [];
    foreach ($raw_steps as $index => $raw_step) {
        // order は AI に任せず、並び順どおりに1から振り直す（抜けや重複を防ぐため）
        $steps[] = validate_generated_step($raw_step, $index + 1);
    }
    return $steps;
}

function validate_generated_step(mixed $raw_step, int $order): array
{
    if (!is_array($raw_step)) {
        throw new InvalidArgumentException("{$order}番目のステップの形が正しくありません");
    }
    $minutes = $raw_step['minutes'] ?? null;
    // "5" や 5.5 も弾く（文字列や小数をそのまま分数として使わないため）
    if (!is_int($minutes) || $minutes < GENERATED_STEP_MIN_MINUTES || $minutes > GENERATED_STEP_MAX_MINUTES) {
        throw new InvalidArgumentException("{$order}番目のステップの minutes が範囲外です");
    }
    $type = $raw_step['type'] ?? null;
    if (!in_array($type, GENERATED_STEP_TYPES, true)) {
        throw new InvalidArgumentException("{$order}番目のステップの type が不明です");
    }

    // 決めた項目だけを取り出し、AIが余計な項目を足してきても引き継がない
    return [
        'order' => $order,
        'title' => validate_generated_text($raw_step['title'] ?? null, GENERATED_STEP_TITLE_MAX_LENGTH, "{$order}番目のステップの title"),
        'minutes' => $minutes,
        'type' => $type,
        'reason' => validate_generated_text($raw_step['reason'] ?? null, GENERATED_STEP_REASON_MAX_LENGTH, "{$order}番目のステップの reason"),
        'status' => GENERATED_STEP_INITIAL_STATUS,
    ];
}

/**
 * 前後の空白を取り除き、空でなく長すぎない文字列であることを確かめる。
 */
function validate_generated_text(mixed $raw_text, int $max_length, string $field_name): string
{
    if (!is_string($raw_text)) {
        throw new InvalidArgumentException("{$field_name} が文字列ではありません");
    }
    $text = trim($raw_text);
    if ($text === '') {
        throw new InvalidArgumentException("{$field_name} が空です");
    }
    if (mb_strlen($text) > $max_length) {
        throw new InvalidArgumentException("{$field_name} が長すぎます");
    }
    return $text;
}