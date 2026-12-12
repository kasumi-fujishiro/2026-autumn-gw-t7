-- 共通データベースのスキーマ
-- 関連設計書: docs/database-design.md

CREATE TABLE users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    created_at INTEGER NOT NULL
        CHECK (typeof(created_at) = 'integer')
);

CREATE TABLE tasks (
    id INTEGER PRIMARY KEY AUTOINCREMENT,

    user_id INTEGER NOT NULL,

    title TEXT NOT NULL
        CHECK (length(trim(title)) BETWEEN 1 AND 200),

    memo TEXT
        CHECK (memo IS NULL OR length(memo) <= 2000),

    deadline INTEGER
        CHECK (deadline IS NULL OR typeof(deadline) = 'integer'),

    priority TEXT NOT NULL DEFAULT 'medium'
        CHECK (priority IN ('high', 'medium', 'low')),

    status TEXT NOT NULL DEFAULT 'pending'
        CHECK (status IN ('pending', 'in_progress', 'completed')),

    created_at INTEGER NOT NULL
        CHECK (typeof(created_at) = 'integer'),

    updated_at INTEGER NOT NULL
        CHECK (typeof(updated_at) = 'integer'),

    deleted_at INTEGER
        CHECK (deleted_at IS NULL OR typeof(deleted_at) = 'integer'),

    FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE RESTRICT
);

CREATE INDEX idx_tasks_user_deleted
    ON tasks (user_id, deleted_at);
