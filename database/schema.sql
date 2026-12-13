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

-- Version 1からVersion 2への更新
-- 関連Issue: #27

CREATE TABLE task_info (
    id INTEGER PRIMARY KEY AUTOINCREMENT,

    task_id INTEGER NOT NULL,

    summary TEXT,

    key_points TEXT
        CHECK (
            key_points IS NULL OR
            CASE
                WHEN json_valid(key_points) = 1
                THEN json_type(key_points) = 'array'
                ELSE 0
            END
        ),

    first_step TEXT,

    sources TEXT
        CHECK (
            sources IS NULL OR
            CASE
                WHEN json_valid(sources) = 1
                THEN json_type(sources) = 'array'
                ELSE 0
            END
        ),

    collected_at INTEGER NOT NULL
        CHECK (typeof(collected_at) = 'integer'),

    FOREIGN KEY (task_id) REFERENCES tasks(id)
        ON DELETE RESTRICT
);

CREATE INDEX idx_task_info_latest
    ON task_info (task_id, collected_at DESC, id DESC);


CREATE TABLE collect_log (
    task_id INTEGER PRIMARY KEY,

    last_at INTEGER NOT NULL
        CHECK (typeof(last_at) = 'integer'),

    FOREIGN KEY (task_id) REFERENCES tasks(id)
        ON DELETE RESTRICT
);


CREATE TABLE task_plans (
    id INTEGER PRIMARY KEY AUTOINCREMENT,

    task_id INTEGER NOT NULL,

    direction TEXT NOT NULL
        CHECK (length(trim(direction)) BETWEEN 1 AND 300),

    created_at INTEGER NOT NULL
        CHECK (typeof(created_at) = 'integer'),

    FOREIGN KEY (task_id) REFERENCES tasks(id)
        ON DELETE RESTRICT
);

CREATE INDEX idx_task_plans_latest
    ON task_plans (task_id, created_at DESC, id DESC);


CREATE TABLE task_steps (
    id INTEGER PRIMARY KEY AUTOINCREMENT,

    plan_id INTEGER NOT NULL,

    title TEXT NOT NULL
        CHECK (length(trim(title)) BETWEEN 1 AND 100),

    step_order INTEGER NOT NULL
        CHECK (
            typeof(step_order) = 'integer'
            AND step_order >= 1
        ),

    minutes INTEGER NOT NULL
        CHECK (
            typeof(minutes) = 'integer'
            AND minutes BETWEEN 1 AND 120
        ),

    remaining_minutes INTEGER
        CHECK (
            remaining_minutes IS NULL OR (
                typeof(remaining_minutes) = 'integer'
                AND remaining_minutes BETWEEN 0 AND minutes
            )
        ),

    type TEXT NOT NULL
        CHECK (type IN ('read', 'quiz', 'write', 'choose')),

    reason TEXT
        CHECK (reason IS NULL OR length(reason) <= 200),

    status TEXT NOT NULL DEFAULT 'new'
        CHECK (status IN ('new', 'in_progress', 'completed')),

    created_at INTEGER NOT NULL
        CHECK (typeof(created_at) = 'integer'),

    updated_at INTEGER NOT NULL
        CHECK (typeof(updated_at) = 'integer'),

    FOREIGN KEY (plan_id) REFERENCES task_plans(id)
        ON DELETE RESTRICT,

    UNIQUE (plan_id, step_order)
);
