# 開発の進め方（CONTRIBUTING）

チーム全員が同じ流れで作業するためのルール。AI利用時のルールは [AGENTS.md](AGENTS.md) を参照。

## ブランチ運用

- `main` は常に動く状態を保つ。**`main` への直接pushは禁止**（PR経由のみ）
- 作業は必ず `main` から作業ブランチを切って行う

```bash
git switch main
git pull
git switch -c feature/todo-create-task
```

### ブランチ名

`<種類>/<担当>-<内容>` の形式にする。

| 種類 | 用途 |
|------|------|
| `feature/` | 新機能 |
| `fix/` | バグ修正 |
| `refactor/` | リファクタリング |
| `docs/` | ドキュメント |
| `chore/` | 設定・ツール変更 |

担当の略称：`home` / `todo` / `ai-research` / `ai-suggest` / `learning` / `notify`

例：`feature/home-free-time-input`、`fix/todo-deadline-sort`

## コミットメッセージ

AGENTS.md「10. チーム開発のルール」に従う。

```
feat: ToDoの締切設定を追加
fix: 優先度でソートされない不具合を修正
chore: ESLintの設定を追加
refactor: タスク一覧の取得処理を共通化
docs: READMEに環境構築手順を追記
```

## Issue

- 作業はIssue単位で管理する。着手前に自分をAssigneeに設定する
- 担当ラベル（`role:1-home` など）を付ける
- 他の担当と連携が必要なもの（API・DBの変更など）は `cross-team` ラベルを付けて共有する

## Pull Request

1. 作業ブランチをpushしてPRを作成する（テンプレートに沿って「何を・なぜ・どう変えたか」を書く）
2. 関連Issueを `Closes #番号` で紐付ける
3. **1人以上のレビュー承認** を得てからマージする（自分のPRは自分でマージしてよいが、承認は他のメンバーから）
4. マージ後、作業ブランチは削除する

### PRを小さく保つ

- 1PR＝1つの変更を基本にする（AGENTS.md「1タスク＝1変更」）
- 他の担当のファイルを変更する場合は、事前にその担当者に相談する

## コンフリクトが起きたら

```bash
git switch main
git pull
git switch <自分のブランチ>
git merge main
# コンフリクトを解消してコミット
```

解消方法が分からない場合や、他の担当のコードに関わる場合は、自己判断せず相談する。
