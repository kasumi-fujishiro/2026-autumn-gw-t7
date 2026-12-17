# ③ AI情報収集向け共通DBリポジトリ

## 概要

AI情報収集機能から共通SQLiteデータベースを
利用するための独立したリポジトリ。

既存のAI情報収集機能、画面、Gemini API処理は
変更していない。

## 利用するテーブル

- users
- tasks
- task_info
- collect_log

## 提供する関数

| 関数 | 用途 |
| --- | --- |
| collectorGetTask | 本人の有効なタスク取得 |
| collectorGetLatestInfo | 最新の収集結果取得 |
| collectorValidateResult | 収集結果の形式検証 |
| collectorSaveInfo | 収集結果の保存 |
| collectorValidateTiming | 時刻と収集間隔の検証 |
| collectorReserveCollection | 収集間隔の原子的な確認・更新 |
| collectorGetRetryAfter | 再収集までの待機秒数取得 |

## 接続例

以下はproject/api/配下から利用する場合の例。

```php
require_once __DIR__ . '/../../common/user.php';
require_once __DIR__
    . '/../../database/repositories/collector.php';

$userId = getCurrentUserId();
$pdo = getCommonPdo();

// $taskIdはサーバー側で検証済みの整数とする。
$task = collectorGetTask($pdo, $userId, $taskId);

$info = collectorGetLatestInfo(
    $pdo,
    $userId,
    $taskId
);
```

## 収集結果の形式

```php
$result = [
    'summary' => '概要',
    'key_points' => ['要点1', '要点2'],
    'first_step' => '最初に行うこと',
    'sources' => [
        [
            'title' => '参考資料',
            'url' => 'https://example.com/',
        ],
    ],
];
```

保存時にはcollectorSaveInfoを使用する。
収集日時はUNIXタイムスタンプの整数とする。

## 推奨する接続手順

1. 共通セッションからユーザーIDを取得する。
2. リクエストの入力値とCSRFトークンを検証する。
3. collectorGetTaskで所有権を確認する。
4. collectorReserveCollectionで収集可否を確認する。
5. セッションロックを解放する。
6. 既存のGemini API処理を実行する。
7. 正常な収集結果と通知を同一トランザクションで保存する。

## 通知機能との自動連携

project/lib/collector.php の runCollect を通じて、
情報収集成功時に通知を1件自動生成する。

- 手動収集・定期収集の両方に対応する。
- 通知元は collector とする。
- 通知は対象タスクに紐づけ、未読状態で登録する。
- 遷移先は対象タスクの情報収集画面とする。
- AI通信失敗や不正な収集結果では通知を生成しない。
- 収集結果と通知の保存は同一トランザクションで行う。
- 保存失敗時はロールバックする。
- 既存の収集間隔制限は変更しない。

自動通知の生成条件は担当者間のレビュー対象とする。


収集予約に失敗した場合はタスクの存在と所有権を
再確認し、必要に応じてcollectorGetRetryAfterを使う。

## 注意事項

- ユーザーIDをURLやフォームから受け取らない。
- 論理削除済みタスクは取得・保存対象外とする。
- 収集履歴は上書きせず追加する。
- JSON項目は取得後にデコードする。
- 表示時はHTMLエスケープを行う。
- 出典URLはHTTP/HTTPSなどの安全性を確認する。
- 収集予約はAI処理全体の排他ロックではない。
- API失敗時も収集予約時刻は保持される。
- DB例外や入力例外は呼び出し側で処理する。
- 共通セッションの開始はHTML出力前に行う。

## テスト

リポジトリルートから実行する。

```bash
php database/tests/test_collector_repository.php
```

検証結果：成功34件、失敗0件。

テストには独立した一時DBを使用する。
通常利用するDBや外部APIには接続しない。

## 未対応事項

- 実際のAPI・画面・cronを通じた自動通知の動作確認
- 実際のGemini APIを使用した動作確認
- 複数プロセスによる同時アクセス試験
- ③担当者との接続仕様の最終確認

関連Issue: #30


## 通知自動連携の追加テスト

php project/tests/collector_test.php

検証結果：成功33件、失敗0件。

独立した一時DBと模擬AI応答を使用する。
実際のGemini APIには接続しない。

既存の情報収集DBテスト34件、
通知・進捗DBテスト60件も成功した。
