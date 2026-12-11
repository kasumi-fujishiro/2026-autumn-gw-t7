<?php
function getPdo(): PDO
{
    $path = __DIR__ . '/todo_app.sqlite';
    $isNew = !file_exists($path);

    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    if ($isNew) {
        // 初回だけテーブルを自動作成（SQLを手で実行する必要なし）
        $pdo->exec("
            CREATE TABLE tasks (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              title TEXT NOT NULL,
              memo TEXT
            );
            INSERT INTO tasks (title, memo) VALUES ('英検2級を受ける', '3か月後に受験したい');

            CREATE TABLE task_info (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              task_id INTEGER NOT NULL,
              summary TEXT,
              key_points TEXT,
              first_step TEXT,
              sources TEXT,
              collected_at TEXT NOT NULL
            );
        ");
    }
    return $pdo;
}