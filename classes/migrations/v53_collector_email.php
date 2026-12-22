<?php
declare(strict_types=1);

/**
 * v53 — adresse du collecteur email GLPI au niveau du formulaire.
 *
 * `forms.collector_email` stocke une adresse email statique (jamais une
 * référence dynamique `{{...}}`) utilisée comme collecteur de copies pour
 * GLPI. Ce collecteur n'est PAS un destinataire d'étape : il n'apparaît pas
 * dans `step_recipients`, ne reçoit aucun token, aucune relance et aucune
 * validation attendue.
 *
 * Colonne NOT NULL DEFAULT '' pour rester compatible avec les formulaires
 * existants (aucun collecteur configuré = chaîne vide). La migration est
 * idempotente : colonne et version sont vérifiées avant écriture.
 */
function apply_migration_v53_collector_email(PDO $pdo, int $currentVersion): int
{
    if ($currentVersion >= 53 && $currentVersion < 900) return $currentVersion;

    $ownsTransaction = !$pdo->inTransaction();
    if ($ownsTransaction) {
        $pdo->beginTransaction();
    }
    try {
        $stmt = _dbm_q($pdo, 'PRAGMA table_info(forms)');
        /** @var list<array{name: string}> $columns */
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stmt = null;

        $exists = false;
        foreach ($columns as $column) {
            if (($column['name'] ?? '') === 'collector_email') {
                $exists = true;
                break;
            }
        }

        if (!$exists) {
            $pdo->exec("ALTER TABLE forms ADD COLUMN collector_email TEXT NOT NULL DEFAULT ''");
        }

        $stmt = _dbm_q($pdo, 'PRAGMA table_info(forms)');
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
            throw new RuntimeException('v53: column forms.collector_email missing after migration');
        }

        // Point d'écriture unique de `schema_version` (idempotent, sûr en concurrence).
        _dbm_record_version($pdo, 53);

        if ($ownsTransaction) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownsTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return 53;
}
