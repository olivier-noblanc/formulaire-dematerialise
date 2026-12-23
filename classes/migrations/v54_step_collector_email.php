<?php
declare(strict_types=1);

/**
 * v54 — collecteur email rattaché à l'étape + en-têtes de l'outbox workflow.
 *
 * - `steps.collector_email` (TEXT NOT NULL DEFAULT '') : collecteur email
 *   statique rattaché à une étape. Il reçoit un email de collecte quand
 *   l'étape devient active pour une soumission, sans jeton, sans relance et
 *   sans impact sur l'avancement.
 * - `workflow_notifications.cc_email`, `from_email`, `reply_to_email` :
 *   en-têtes optionnels nécessaires aux notifications de collecte (Cc = tous
 *   les destinataires résolus de l'étape, From/Reply-To = demandeur).
 * - Migration du legacy `forms.collector_email` (PR #46, v53) vers les étapes
 *   du formulaire, puis effacement de la colonne formulaire : une seule
 *   source de vérité (étape), sans perte de configuration existante.
 *
 * Migration idempotente : colonnes, données legacy et version sont vérifiées
 * avant écriture.
 */
function apply_migration_v54_step_collector_email(PDO $pdo, int $currentVersion): int
{
    if ($currentVersion >= 54 && $currentVersion < 900) return $currentVersion;

    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) {
        $pdo->beginTransaction();
    }
    try {
        // ── 1. steps.collector_email ──
        $stmt = _dbm_q($pdo, 'PRAGMA table_info(steps)');
        /** @var list<array{name: string}> $stepColumns */
        $stepColumns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt = null;
        $hasStepCollector = false;
        foreach ($stepColumns as $column) {
            if (($column['name'] ?? '') === 'collector_email') {
                $hasStepCollector = true;
                break;
            }
        }
        if (!$hasStepCollector) {
            $pdo->exec("ALTER TABLE steps ADD COLUMN collector_email TEXT NOT NULL DEFAULT ''");
        }

        // ── 2. En-têtes optionnels de l'outbox workflow ──
        $stmt = _dbm_q($pdo, "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'workflow_notifications'");
        $hasNotificationTable = (int) $stmt->fetchColumn() > 0;
        $stmt = null;
        if ($hasNotificationTable) {
            $stmt = _dbm_q($pdo, 'PRAGMA table_info(workflow_notifications)');
            /** @var list<array{name: string}> $notificationColumns */
            $notificationColumns = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $stmt = null;
            $notificationColumnNames = array_column($notificationColumns, 'name');
            $headerColumns = [
                'cc_email' => "ALTER TABLE workflow_notifications ADD COLUMN cc_email TEXT NOT NULL DEFAULT ''",
                'from_email' => "ALTER TABLE workflow_notifications ADD COLUMN from_email TEXT NOT NULL DEFAULT ''",
                'reply_to_email' => "ALTER TABLE workflow_notifications ADD COLUMN reply_to_email TEXT NOT NULL DEFAULT ''",
            ];
            foreach ($headerColumns as $columnName => $ddl) {
                if (!in_array($columnName, $notificationColumnNames, true)) {
                    $pdo->exec($ddl);
                }
            }
        }

        // ── 3. Legacy forms.collector_email → steps.collector_email ──
        $stmt = _dbm_q($pdo, 'PRAGMA table_info(forms)');
        /** @var list<array{name: string}> $formColumns */
        $formColumns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt = null;
        $hasFormCollector = false;
        foreach ($formColumns as $column) {
            if (($column['name'] ?? '') === 'collector_email') {
                $hasFormCollector = true;
                break;
            }
        }
        if ($hasFormCollector) {
            $stmt = $pdo->prepare("SELECT id, collector_email FROM forms WHERE TRIM(COALESCE(collector_email, '')) <> ''");
            $stmt->execute();
            $legacyRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $stmt = null;
            $selectSteps = $pdo->prepare('SELECT COUNT(*) FROM steps WHERE form_id = ?');
            $copyToSteps = $pdo->prepare("UPDATE steps SET collector_email = ? WHERE form_id = ? AND collector_email = ''");
            $clearForm = $pdo->prepare("UPDATE forms SET collector_email = '' WHERE id = ?");
            foreach ($legacyRows as $row) {
                $formId = (string) ($row['id'] ?? '');
                $collector = trim((string) ($row['collector_email'] ?? ''));
                if ($formId === '' || $collector === '') {
                    continue;
                }
                if (filter_var($collector, FILTER_VALIDATE_EMAIL) === false) {
                    continue;
                }
                $selectSteps->execute([$formId]);
                $stepCount = (int) $selectSteps->fetchColumn();
                if ($stepCount > 0) {
                    $copyToSteps->execute([$collector, $formId]);
                    $clearForm->execute([$formId]);
                }
            }
            $selectSteps = null;
            $copyToSteps = null;
            $clearForm = null;
        }

        // ── 4. Vérification ──
        $stmt = _dbm_q($pdo, 'PRAGMA table_info(steps)');
        /** @var list<array{name: string}> $verifyColumns */
        $verifyColumns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt = null;
        $verified = false;
        foreach ($verifyColumns as $column) {
            if (($column['name'] ?? '') === 'collector_email') {
                $verified = true;
                break;
            }
        }
        if (!$verified) {
            throw new RuntimeException('v54: column steps.collector_email missing after migration');
        }

        // Point d'écriture unique de `schema_version` (idempotent, sûr en concurrence).
        _dbm_record_version($pdo, 54);

        if ($ownsTransaction) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownsTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return 54;
}
