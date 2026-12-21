<?php
declare(strict_types=1);

/** Add the durable CAS closure used by global step validation. */
function apply_migration_v49_global_step_closure(PDO $pdo, int $currentVersion): int
{
    if ($currentVersion >= 49 && $currentVersion < 900) return $currentVersion;

    $pdo->beginTransaction();
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS workflow_step_closures (
            id TEXT PRIMARY KEY NOT NULL,
            submission_id TEXT NOT NULL REFERENCES submissions(id) ON DELETE CASCADE,
            step_id TEXT NOT NULL REFERENCES steps(id) ON DELETE CASCADE,
            token_id TEXT NOT NULL REFERENCES tokens(id) ON DELETE CASCADE,
            actor TEXT,
            closed_at DATETIME NOT NULL,
            UNIQUE(submission_id, step_id)
        )");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_workflow_step_closures_submission_step ON workflow_step_closures(submission_id, step_id)');
        $pdo->exec("INSERT INTO schema_version (version, applied_at) VALUES (49, datetime('now'))");
        $pdo->commit();
        return 49;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
