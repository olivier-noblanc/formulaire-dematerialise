<?php
declare(strict_types=1);

/** Durable transactional outbox for workflow mail intents. */
function apply_migration_v50_workflow_notifications(PDO $pdo, int $currentVersion): int
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS workflow_notifications (
        id TEXT PRIMARY KEY NOT NULL,
        submission_id TEXT NOT NULL REFERENCES submissions(id) ON DELETE CASCADE,
        step_id TEXT REFERENCES steps(id) ON DELETE SET NULL,
        token_id TEXT REFERENCES tokens(id) ON DELETE SET NULL,
        recipient_email TEXT NOT NULL,
        subject TEXT NOT NULL,
        body TEXT NOT NULL,
        idempotency_key TEXT NOT NULL UNIQUE,
        status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'running', 'sent', 'failed')),
        attempts INTEGER NOT NULL DEFAULT 0 CHECK (attempts >= 0),
        created_at DATETIME NOT NULL,
        sent_at DATETIME NULL,
        last_error TEXT NULL,
        next_retry_at DATETIME NULL,
        cc_email TEXT NOT NULL DEFAULT '',
        from_email TEXT NOT NULL DEFAULT '',
        reply_to_email TEXT NOT NULL DEFAULT ''
    )");
    $columns = _dbm_q($pdo, 'PRAGMA table_info(workflow_notifications)')->fetchAll(PDO::FETCH_ASSOC);
    $columnNames = array_column($columns, 'name');
    if (!in_array('next_retry_at', $columnNames, true)) {
        $pdo->exec('ALTER TABLE workflow_notifications ADD COLUMN next_retry_at DATETIME NULL');
    }
    if (!in_array('attempts', $columnNames, true)) {
        $pdo->exec('ALTER TABLE workflow_notifications ADD COLUMN attempts INTEGER NOT NULL DEFAULT 0');
    }
    if (!in_array('cc_email', $columnNames, true)) {
        $pdo->exec("ALTER TABLE workflow_notifications ADD COLUMN cc_email TEXT NOT NULL DEFAULT ''");
    }
    if (!in_array('from_email', $columnNames, true)) {
        $pdo->exec("ALTER TABLE workflow_notifications ADD COLUMN from_email TEXT NOT NULL DEFAULT ''");
    }
    if (!in_array('reply_to_email', $columnNames, true)) {
        $pdo->exec("ALTER TABLE workflow_notifications ADD COLUMN reply_to_email TEXT NOT NULL DEFAULT ''");
    }
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_workflow_notifications_ready ON workflow_notifications(status, next_retry_at, created_at)');
    if ($currentVersion >= 50 && $currentVersion < 900) return $currentVersion;
    _dbm_record_version($pdo, 50);
    return 50;
}
