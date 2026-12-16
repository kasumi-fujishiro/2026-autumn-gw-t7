-- Version 2からVersion 3への更新
-- 関連Issue: #28

CREATE TABLE notifications (
    id TEXT PRIMARY KEY NOT NULL
        CHECK (length(trim(id)) > 0),
    user_id INTEGER NOT NULL,
    task_id INTEGER,
    title TEXT NOT NULL
        CHECK (length(trim(title)) > 0),
    summary TEXT NOT NULL
        CHECK (length(trim(summary)) > 0),
    source_type TEXT,
    target_url TEXT,
    is_read INTEGER NOT NULL DEFAULT 0
        CHECK (is_read IN (0, 1)),
    created_at INTEGER NOT NULL
        CHECK (typeof(created_at) = 'integer'),
    FOREIGN KEY (user_id)
        REFERENCES users(id) ON DELETE RESTRICT,
    FOREIGN KEY (task_id)
        REFERENCES tasks(id) ON DELETE RESTRICT
);

CREATE INDEX idx_notifications_user_read
    ON notifications(user_id, is_read, created_at DESC);

CREATE INDEX idx_notifications_task
    ON notifications(task_id);

CREATE TABLE progress_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    task_id INTEGER NOT NULL,
    step_id INTEGER,
    title TEXT NOT NULL
        CHECK (length(trim(title)) > 0),
    status TEXT NOT NULL
        CHECK (status IN ('pending', 'in_progress', 'completed')),
    source_type TEXT,
    note TEXT,
    recorded_at INTEGER NOT NULL
        CHECK (typeof(recorded_at) = 'integer'),
    FOREIGN KEY (task_id)
        REFERENCES tasks(id) ON DELETE RESTRICT,
    FOREIGN KEY (step_id)
        REFERENCES task_steps(id) ON DELETE RESTRICT
);

CREATE INDEX idx_progress_history_task
    ON progress_history(task_id, recorded_at DESC, id DESC);

CREATE INDEX idx_progress_history_step
    ON progress_history(step_id);

CREATE TABLE learning_contents (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    step_id INTEGER,
    title TEXT NOT NULL
        CHECK (length(trim(title)) > 0),
    content_type TEXT NOT NULL
        CHECK (length(trim(content_type)) > 0),
    content TEXT NOT NULL
        CHECK (length(trim(content)) > 0),
    created_at INTEGER NOT NULL
        CHECK (typeof(created_at) = 'integer'),
    FOREIGN KEY (step_id)
        REFERENCES task_steps(id) ON DELETE RESTRICT
);

CREATE INDEX idx_learning_contents_step
    ON learning_contents(step_id);

CREATE TABLE learning_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    content_id INTEGER NOT NULL,
    result TEXT,
    elapsed_seconds INTEGER
        CHECK (
            elapsed_seconds IS NULL OR (
                typeof(elapsed_seconds) = 'integer'
                AND elapsed_seconds >= 0
            )
        ),
    started_at INTEGER NOT NULL
        CHECK (typeof(started_at) = 'integer'),
    completed_at INTEGER
        CHECK (
            completed_at IS NULL OR (
                typeof(completed_at) = 'integer'
                AND completed_at >= started_at
            )
        ),
    FOREIGN KEY (user_id)
        REFERENCES users(id) ON DELETE RESTRICT,
    FOREIGN KEY (content_id)
        REFERENCES learning_contents(id) ON DELETE RESTRICT
);

CREATE INDEX idx_learning_history_user
    ON learning_history(user_id, started_at DESC, id DESC);

CREATE INDEX idx_learning_history_content
    ON learning_history(content_id);

-- 通知と関連タスクの所有者を一致させる。

CREATE TRIGGER trg_notifications_owner_insert
BEFORE INSERT ON notifications
WHEN NEW.task_id IS NOT NULL
    AND NOT EXISTS (
        SELECT 1 FROM tasks
        WHERE id = NEW.task_id
          AND user_id = NEW.user_id
    )
BEGIN
    SELECT RAISE(ABORT, 'Notification owner mismatch');
END;

CREATE TRIGGER trg_notifications_owner_update
BEFORE UPDATE OF user_id, task_id ON notifications
WHEN NEW.task_id IS NOT NULL
    AND NOT EXISTS (
        SELECT 1 FROM tasks
        WHERE id = NEW.task_id
          AND user_id = NEW.user_id
    )
BEGIN
    SELECT RAISE(ABORT, 'Notification owner mismatch');
END;

-- 進捗履歴のステップが対象タスクに所属することを保証する。

CREATE TRIGGER trg_progress_history_step_insert
BEFORE INSERT ON progress_history
WHEN NEW.step_id IS NOT NULL
    AND NOT EXISTS (
        SELECT 1
        FROM task_steps AS s
        JOIN task_plans AS p ON p.id = s.plan_id
        WHERE s.id = NEW.step_id
          AND p.task_id = NEW.task_id
    )
BEGIN
    SELECT RAISE(ABORT, 'Progress step mismatch');
END;

CREATE TRIGGER trg_progress_history_step_update
BEFORE UPDATE OF task_id, step_id ON progress_history
WHEN NEW.step_id IS NOT NULL
    AND NOT EXISTS (
        SELECT 1
        FROM task_steps AS s
        JOIN task_plans AS p ON p.id = s.plan_id
        WHERE s.id = NEW.step_id
          AND p.task_id = NEW.task_id
    )
BEGIN
    SELECT RAISE(ABORT, 'Progress step mismatch');
END;

-- ステップに紐づく教材はタスク所有者のみが利用する。
-- ステップに紐づかない教材は共通教材として扱う。

CREATE TRIGGER trg_learning_history_owner_insert
BEFORE INSERT ON learning_history
WHEN NOT EXISTS (
    SELECT 1
    FROM learning_contents AS c
    LEFT JOIN task_steps AS s ON s.id = c.step_id
    LEFT JOIN task_plans AS p ON p.id = s.plan_id
    LEFT JOIN tasks AS t ON t.id = p.task_id
    WHERE c.id = NEW.content_id
      AND (c.step_id IS NULL OR t.user_id = NEW.user_id)
)
BEGIN
    SELECT RAISE(ABORT, 'Learning content owner mismatch');
END;

CREATE TRIGGER trg_learning_history_owner_update
BEFORE UPDATE OF user_id, content_id ON learning_history
WHEN NOT EXISTS (
    SELECT 1
    FROM learning_contents AS c
    LEFT JOIN task_steps AS s ON s.id = c.step_id
    LEFT JOIN task_plans AS p ON p.id = s.plan_id
    LEFT JOIN tasks AS t ON t.id = p.task_id
    WHERE c.id = NEW.content_id
      AND (c.step_id IS NULL OR t.user_id = NEW.user_id)
)
BEGIN
    SELECT RAISE(ABORT, 'Learning content owner mismatch');
END;

-- 所有者や所属先の変更による履歴の不整合を防ぐ。
-- 現時点では既存レコードの所属変更を認めない。

CREATE TRIGGER trg_tasks_owner_immutable
BEFORE UPDATE OF user_id ON tasks
WHEN NEW.user_id IS NOT OLD.user_id
BEGIN
    SELECT RAISE(ABORT, 'Task owner cannot be changed');
END;

CREATE TRIGGER trg_task_plans_task_immutable
BEFORE UPDATE OF task_id ON task_plans
WHEN NEW.task_id IS NOT OLD.task_id
BEGIN
    SELECT RAISE(ABORT, 'Plan task cannot be changed');
END;

CREATE TRIGGER trg_task_steps_plan_immutable
BEFORE UPDATE OF plan_id ON task_steps
WHEN NEW.plan_id IS NOT OLD.plan_id
BEGIN
    SELECT RAISE(ABORT, 'Step plan cannot be changed');
END;

CREATE TRIGGER trg_learning_contents_step_immutable
BEFORE UPDATE OF step_id ON learning_contents
WHEN NEW.step_id IS NOT OLD.step_id
    AND EXISTS (
        SELECT 1 FROM learning_history
        WHERE content_id = OLD.id
    )
BEGIN
    SELECT RAISE(ABORT, 'Recorded content step cannot be changed');
END;
