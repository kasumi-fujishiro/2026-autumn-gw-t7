# ④ AI行動提案向け共通DBリポジトリ

## 概要

AI行動提案機能が共通SQLiteデータベースを
利用するための独立したリポジトリ。

既存のai-suggest配下のファイルは変更していない。

## ファイル構成

- planner.php：取得処理と共通入口
- planner_write.php：入力検証、保存、更新処理

利用側はplanner.phpのみ読み込めばよい。

## 利用テーブル

- users
- tasks
- task_info
- task_plans
- task_steps

## 提供する関数

| 関数 | 用途 |
| --- | --- |
| plannerGetTask | 本人のタスクと最新の収集結果取得 |
| plannerValidatePlan | 生成計画の形式検証 |
| plannerSavePlan | 計画とステップの一括保存 |
| plannerGetLatestPlan | 締切を含む最新計画の取得 |
| plannerGetSteps | ステップ一覧の取得 |
| plannerGetStep | 個別ステップの取得 |
| plannerGetSuggestions | おすすめ選択用データ取得 |
| plannerUpdateStepStatus | 状態と残り時間の更新 |

## 接続例

ai-suggest/index.phpなどから利用する場合。

```php
require_once __DIR__ . '/../common/user.php';
require_once __DIR__
    . '/../database/repositories/planner.php';

$userId = getCurrentUserId();
$pdo = getCommonPdo();

// taskIdはサーバー側で検証済みの整数とする。
$task = plannerGetTask($pdo, $userId, $taskId);
$plan = plannerGetLatestPlan($pdo, $userId, $taskId);
```

## AI生成結果の保存

既存のparse_generated_planやgenerate_planが返す
成功結果のplan部分を使用できる。

```php
if ($result['ok'] === true) {
    $planId = plannerSavePlan(
        $pdo,
        $userId,
        $taskId,
        $result['plan'],
        time()
    );
}
```

保存成功時は計画IDを返す。
対象タスクが存在しない場合、他人のタスクの場合、
論理削除済みの場合はnullを返す。

不正な入力やDBエラーは例外として扱う。

## おすすめステップとの接続

```php
$suggestions = plannerGetSuggestions($pdo, $userId);

$recommended = select_recommended_steps(
    $suggestions,
    $freeTimeMinutes,
    $rideStyle
);
```

既存のおすすめ選択処理を変更せずに利用できる。
本人の未完了タスクの最新計画のみを取得する。

## ステップの更新

```php
$updated = plannerUpdateStepStatus(
    $pdo,
    $userId,
    $stepId,
    'in_progress',
    5,
    time()
);
```

更新成功時はtrueを返す。
所有権や削除状態、更新日時、残り時間の条件を
満たさない場合はfalseを返す。

## データ形式

- plannerGetTaskは最新のtask_info.summaryを返す。
- 未収集または最新のsummaryがNULLの場合は空文字列を返す。
- 収集結果はcollected_at、idの降順で最新を判定する。
- plannerGetLatestPlanはタスクのdeadlineも返す。
- deadlineはUNIXタイムスタンプの整数またはNULLとする。

- DBのidはstep_idとして取得する。
- DBのstep_orderはorderとして取得する。
- 日時はUNIXタイムスタンプの整数とする。
- ステップは実行順に取得する。
- 計画の再生成時は過去の計画を保持する。
- 同一作成日時の場合はIDの大きい計画を最新とする。

## 暫定仕様

- 生成時のステータスはnewとする。
- 生成時の残り時間はNULLとする。
- completedへの更新時は残り時間を0とする。
- newへの更新時は残り時間をNULLとする。
- ToDo本体の状態は自動更新しない。
- 過去の計画に属するステップも更新可能とする。
- 状態遷移の制限は現時点では設けない。
- 同一秒の更新競合までは防止しない。

状態遷移や進捗履歴との連携は④⑤⑥の担当者間で
確認してから確定する。

## 注意事項

- ユーザーIDは共通セッションから取得する。
- URLやフォームからユーザーIDを受け取らない。
- 更新リクエストではCSRF対策を行う。
- 表示時はHTMLエスケープを行う。
- AI呼び出し中はDBトランザクションを保持しない。
- AI呼び出し前に必要に応じてセッションを解放する。
- DB例外をそのまま利用者に表示しない。
- plannerSavePlanは自身でトランザクションを管理する。

## テスト

```bash
php database/tests/test_planner_repository.php
```

独立した一時DBを使用する。
既存パーサーおよびおすすめ選択処理との互換性、
所有権、論理削除、保存失敗時のロールバックを検証する。
最新の収集結果、未収集時の空文字列、
締切の取得とNULLの扱いも検証する。

## 未対応事項

- 既存画面・APIへの実際の接続
- 実際のGemini APIによる動作確認
- 複数プロセスによる同時アクセス試験
- ④⑤⑥担当者との状態管理仕様の最終確認
