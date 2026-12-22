<?php

declare(strict_types=1);

/**
 * v52 — Option de formulaire : validation globale d'étape.
 *
 * Décision produit : la validation globale d'étape est une option PAR
 * FORMULAIRE, désactivée par défaut (0) pour tous les formulaires existants
 * et nouveaux. Aucune activation implicite, aucun rétro-remplissage à 1.
 *
 * Colonne : `forms.allow_global_step_validation`
 *  - INTEGER NOT NULL DEFAULT 0
 *  - CHECK (allow_global_step_validation IN (0,1))
 *
 * ALTER TABLE ADD COLUMN suffit (aucune reconstruction : SQLite accepte
 * NOT NULL + DEFAULT + CHECK sur un ajout de colonne). La migration est
 * idempotente : la colonne et la version sont vérifiées avant écriture.
 */
function apply_migration_v52_form_global_step_option(PDO $pdo, int $currentVersion): int
{
    if ($currentVersion >= 52 && $currentVersion < 900) return $currentVersion;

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
            if (($column['name'] ?? '') === 'allow_global_step_validation') {
                $exists = true;
                break;
            }
        }

        if (!$exists) {
            $pdo->exec(
                'ALTER TABLE forms ADD COLUMN allow_global_step_validation INTEGER NOT NULL DEFAULT 0 '
                . 'CHECK (allow_global_step_validation IN (0,1))'
            );
        }

        // Aucun UPDATE à 1 : l'activation est un choix admin, jamais un
        // défaut. Tous les formulaires existants gardent la valeur du DEFAULT.
        // Point d'écriture unique de `schema_version` (idempotent, sûr en concurrence).
        _dbm_record_version($pdo, 52);

        if ($ownsTransaction) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownsTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    return 52;
}