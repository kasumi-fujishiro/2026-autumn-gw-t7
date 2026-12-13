# ⑤ 実行・学習向け共通DBリポジトリ

## 概要

学習教材と学習履歴を共通SQLiteデータベースで管理する。
既存のlearning配下のファイルは変更していない。

## ファイル構成

- learning.php：取得処理と共通入口
- learning_write.php：入力検証、保存、開始・終了処理

## 利用テーブル

- users
- tasks
- task_plans
- task_steps
- learning_contents
- learning_history

## 提供関数

| 関数 | 用途 |
| --- | --- |
| learningSaveContent | 個人教材の登録 |
| learningSaveSharedContent | 共通教材の登録 |
| learningGetContent | 個別教材の取得 |
| learningGetStepContents | ステップ別教材の取得 |
| learningGetSharedContents | 共通教材一覧の取得 |
| learningStart | 学習開始の記録 |
| learningComplete | 学習終了の記録 |
| learningGetHistoryEntry | 個別履歴の取得 |
| learningGetHistory | 学習履歴一覧の取得 |

## 接続例

learning/index.phpなどから利用する場合。

```php
require_once __DIR__ . '/../common/user.php';
require_once __DIR__
    . '/../database/repositories/learning.php';

$userId = getCurrentUserId();
$pdo = getCommonPdo();
```

ユーザーIDは画面出力前に共通セッションから取得する。
URLやフォームからユーザーIDを受け取らない。

## 教材の保存

```php
$contentId = learningSaveContent(
    $pdo,
    $userId,
    $stepId,
    '確認クイズ',
    'quiz',
    $content,
    time()
);
```

保存成功時は教材IDを返す。
対象ステップが存在しない場合や所有権がない場合、
関連タスクが論理削除済みの場合はnullを返す。

共通教材はlearningSaveSharedContentで登録する。
この関数は信頼できるサーバー側の登録処理専用とし、
一般利用者向けのAPIから直接呼び出さない。

## 学習開始

```php
$historyId = learningStart(
    $pdo,
    $userId,
    $contentId,
    time()
);
```

開始成功時は学習履歴IDを返す。
利用できない教材の場合はnullを返す。

## 学習終了

```php
$result = json_encode([
    'correct' => $correctCount,
    'total' => $questionCount,
], JSON_THROW_ON_ERROR);

$completed = learningComplete(
    $pdo,
    $userId,
    $historyId,
    $result,
    time()
);
```

正答数はサーバー側で検証・計算する。
利用者から送信された正答数をそのまま保存しない。

終了日時とDB内の開始日時から経過秒数を算出する。
この時間は実際の操作時間ではなく開始から終了までの時間。

終了済み履歴の再更新は認めない。
終了条件を満たさない場合はfalseを返す。

## 暫定仕様

- 個人教材はステップを経由して所有権を確認する。
- 共通教材は有効な全ユーザーが利用できる。
- 教材名は200文字以内とする。
- 教材種別は50文字以内とする。
- 教材本文は1MiB以内とする。
- 学習結果は64KiB以内とする。
- 教材本文と学習結果はTEXT形式で保存する。
- JSONを利用する場合は呼び出し側で検証する。
- 学習履歴一覧は初期値50件、最大100件とする。
- 学習開始ごとに独立した履歴を作成する。
- 同じ教材で複数回学習することを認める。
- 論理削除済みタスクの教材と履歴は非表示にする。
- 論理削除後もDB内の学習履歴は保持する。
- ④のステップ状態は自動更新しない。
- ⑥の進捗履歴や通知は自動作成しない。

## セキュリティ上の注意

- 更新リクエストではCSRF対策を行う。
- IDや入力値をサーバー側で検証する。
- 教材本文を表示する際はHTMLエスケープを行う。
- 日時にはサーバー側のtime()を使用する。
- 学習結果はサーバー側で検証する。
- DB例外をそのまま利用者に表示しない。
- 教材の保存容量上限は暫定値とする。

## テスト

```bash
php database/tests/test_learning_repository.php
```

独立した一時DBを使用する。
教材の保存・取得、所有権、共通教材、学習履歴、
二重終了、既存クイズ処理との互換性、
論理削除およびDB整合性を検証する。

## 未対応事項

- 既存画面への実際の接続
- 教材・学習結果の最終的なデータ形式の確定
- 学習開始リクエストの重複防止
- ④⑤⑥間の状態管理・進捗連携
- 複数プロセスによる同時アクセス試験
- 担当者との接続仕様の最終確認
