# ⑥ 進捗・通知向け共通DBリポジトリ

## 概要

通知と進捗履歴を共通SQLiteデータベースで管理する。
既存のnotify.phpとnotify_store.jsonは変更していない。

## ファイル構成

- notification.php：通知の登録・取得・既読管理
- progress.php：タスク集計・進捗履歴の登録・取得

## 提供関数

| 関数 | 用途 |
| --- | --- |
| notifyCreate | 通知登録 |
| notifyGetNotifications | 通知一覧取得 |
| notifyGetUnreadCount | 未読件数取得 |
| notifyMarkRead | 既読更新 |
| progressGetSummary | タスク進捗集計 |
| progressRecord | 進捗履歴登録 |
| progressGetHistory | 進捗履歴取得 |

## 接続例

ルートディレクトリのnotify.phpから利用する場合。

```php
require_once __DIR__ . '/common/user.php';
require_once __DIR__
    . '/database/repositories/notification.php';
require_once __DIR__
    . '/database/repositories/progress.php';

$userId = getCurrentUserId();
$pdo = getCommonPdo();
```

ユーザーIDは画面出力前に共通セッションから取得する。

## 通知登録

```php
$notificationId = notifyCreate(
    $pdo,
    $userId,
    $taskId,
    '情報収集完了',
    '収集した情報を確認してください。',
    'ai_research',
    '/project/pages/info.php?task_id=' . $taskId,
    time()
);
```

上記の遷移先は形式例であり、実際のURLは
接続時に担当者間で確認する。

通知IDはサーバー側で生成する。
登録成功時は文字列の通知IDを返す。
所有権などの条件を満たさない場合はnullを返す。

taskIdがNULLの場合はタスクに紐づかない通知とする。

## 通知一覧と既読管理

```php
$notifications = notifyGetNotifications($pdo, $userId);
$unreadCount = notifyGetUnreadCount($pdo, $userId);

$updated = notifyMarkRead(
    $pdo, $userId, $notificationId
);
```

通知一覧のis_readはbooleanとして返す。
created_atはUNIXタイムスタンプの整数とする。
既存APIの日時形式が必要な場合はAPI側で変換する。

既読操作は繰り返しても既読状態を維持する。

## 進捗集計

```php
$summary = progressGetSummary($pdo, $userId);
```

返却項目は以下のとおり。

- total：全タスク数
- pending：未着手数
- in_progress：進行中数
- completed：完了数
- completion_rate：整数の完了率（0〜100）

論理削除済みタスクは集計対象外とする。

## 進捗履歴

```php
$historyId = progressRecord(
    $pdo,
    $userId,
    $taskId,
    $stepId,
    '確認問題完了',
    'completed',
    'step',
    null,
    time()
);

$history = progressGetHistory($pdo, $userId);
```

stepIdがNULLの場合はタスク単位の履歴とする。

ステップを指定する場合は対象タスクへの所属を確認する。
履歴登録はタスクやステップの状態を自動変更しない。

ステップのnewを進捗履歴に記録する場合は
呼び出し側でpendingに変換する。

状態変更と履歴登録を同時に行う場合は、
担当者間で仕様を確認したうえでトランザクションを使用する。

## 暫定仕様

- 通知タイトルは200文字以内。
- 通知本文と進捗メモは2000文字以内。
- source_typeは50文字以内。
- target_urlは2048バイト以内のアプリ内絶対パス。
- 外部URL、制御文字、バックスラッシュ、
  パーセントエンコードを含む遷移先は許可しない。
- 通知と履歴の取得件数は初期値50件、最大100件。
- 完了率は整数に四捨五入する。
- 論理削除済みタスクの通知と履歴は非表示にする。
- 論理削除後も通知と履歴のデータ自体は保持する。
- 同一日時の通知は文字列ID順で取得する。
- 情報収集成功時の通知自動生成を追加する。
- ToDoの完了・未完了操作時に進捗履歴を自動生成する。
- 自動生成の仕様は担当者間のレビュー対象とする。

## 情報収集完了通知

③の runCollect から既存の notifyCreate を利用する。

- タイトル：情報収集完了
- 本文：対象タスク名と情報収集完了の案内
- source_type：collector
- target_url：/project/pages/info.php?task_id=対象ID
- 初期状態：未読
- 生成条件：情報収集成功1回につき1件
- 収集結果と通知は同一トランザクションで保存する。
- 保存失敗時は両方をロールバックする。
- 既存の所有権確認・論理削除時の非表示を維持する。

同一内容の通知の重複排除は未対応とする。
プッシュ通知・メール通知は今回の対象外とする。


## セキュリティ上の注意

- ユーザーIDはURLやフォームから受け取らない。
- 更新リクエストではCSRF対策を行う。
- 入力値や日時をサーバー側で検証する。
- 表示時にはHTMLエスケープを行う。
- target_urlは接続時に許可された画面か確認する。
- DB例外をそのまま利用者に表示しない。

## テスト

```bash
php database/tests/test_notify_repository.php
```

独立した一時DBを使用する。
通知登録、既読管理、所有権、進捗集計、
ステップ所属確認、論理削除、DB整合性を検証する。

## 未対応事項

- 既存notify.phpへの実際の接続
- 既存JSONデータの移行
- 既存APIのレスポンス形式との最終調整
- 次の行動の提案ロジックとの接続
- 通知・履歴登録の重複防止
- AIステップ・学習結果と進捗履歴の一括更新
- 複数プロセスによる同時アクセス試験
- 担当者間の最終仕様確認


## 情報収集との連携テスト

php project/tests/collector_test.php

検証結果：成功33件、失敗0件。

既存の通知・進捗DBテスト60件も成功した。
実際のGemini通信と複数プロセスによる
同時アクセス試験は未実施。


## ToDo完了・進捗履歴の連携

todoSetTaskCompletedからprogressRecordを利用する。

- source_type：todo
- step_id：NULL
- 完了時：completed
- 未完了時：pending
- 状態変更と履歴登録を同一トランザクションで行う。
- 保存失敗時は両方をロールバックする。
- 同一状態への操作では履歴を追加しない。
- AIステップや学習履歴は変更しない。

追加テスト：

    php todo/tests/test_completion.php

成功34件、失敗0件。
既存の通知・進捗DBテストも60件成功した。
担当者間の最終レビューは未実施。
