<?php
declare(strict_types=1);

/**
 * Database migrations facade.
 *
 * Ce fichier orchestre les migrations SQLite. Toutes les migrations
 * sont désormais dans classes/migrations/ :
 *   - schema_initial.php    : création initiale complète v42 + seeds
 *   - v43.php               : statut submissions NOT NULL
 *   - v44.php               : form_fields.filled_by / visibility NOT NULL
 *   - v45.php               : suppression de l'index unique legacy des
 *                             soumissions actives
 *   - v46.php               : contrainte CHECK sur alert_rules.notify_who
 *   - v47.php               : ordres entiers >= 0 et destinataires durcis
 *   - v48.php               : unicité de form_fields.field_name par formulaire
 *   - v49_global_step_closure.php      : verrou d'étape (validation globale)
 *   - v50_workflow_notifications.php   : outbox transactionnelle des envois
 *   - schema_version_recorder.php      : enregistrement idempotent de la
 *                                        version (point d'écriture unique)
 *   - migration_diagnostics.php        : journal [DBMIG] structuré (cause
 *                                        classifiée, corrélation, redaction)
 *                                        des échecs de migration
 *
 * Les versions v1 à v41 sont squashées dans la baseline 42.
 *
 * @package Migrations
 */

/**
 * Dernière version de schéma produite par db_migrate().
 *
 * Source unique de vérité : une nouvelle migration incrémente cette constante.
 * Les tests assertent cette constante au lieu de recopier un numéro en dur.
 */
const DBM_LATEST_SCHEMA_VERSION = 50;

// ── Chargement des modules de migration ──
require_once __DIR__ . '/migrations/schema_version_recorder.php';
require_once __DIR__ . '/migrations/migration_diagnostics.php';
require_once __DIR__ . '/migrations/schema_initial.php';
require_once __DIR__ . '/migrations/v43.php';
require_once __DIR__ . '/migrations/v44.php';
require_once __DIR__ . '/migrations/v45.php';
require_once __DIR__ . '/migrations/v46.php';
require_once __DIR__ . '/migrations/v47.php';
require_once __DIR__ . '/migrations/v48.php';
require_once __DIR__ . '/migrations/v49_global_step_closure.php';
require_once __DIR__ . '/migrations/v50_workflow_notifications.php';

// ── Helper query (utilisé par toutes les migrations) ──

/**
 * Exécute une requête SQL sur la connexion PDO et vérifie le résultat.
 * Centralise les ->query() avec check false.
 *
 * @param PDO    $pdo Connexion PDO
 * @param string $sql  Requête SQL
 * @return PDOStatement Statement exécutable
 * @throws PDOException Si la requête échoue
 */
function _dbm_q(PDO $pdo, string $sql): PDOStatement {
    $stmt = $pdo->query($sql);
    if ($stmt === false) {
        throw new PDOException("Échec de la requête: {$sql}");
    }
    return $stmt;
}

// ── Migration orchestrator ──

/**
 * Libellé lisible d'une migration pour le diagnostic d'échec.
 *
 * @param callable(PDO, int): int $migration
 */
function _dbm_callable_name(callable $migration): string
{
    if (is_string($migration)) {
        return $migration;
    }

    if ($migration instanceof Closure) {
        $reflection = new ReflectionFunction($migration);
        $file = $reflection->getFileName();

        return 'closure@' . ($file === false ? '?' : basename($file)) . ':' . $reflection->getStartLine();
    }

    return 'callable';
}

/**
 * Execute one migration and refuse to continue unless it reaches its target.
 *
 * En cas d'échec, le contexte technique est journalisé en une ligne `[DBMIG]`
 * structurée (cause classifiée, versions, corrélation, message et trace
 * redactés) puis l'exception d'origine est **relancée telle quelle** : le type
 * attendu par les appelants (`PDOException`, `RuntimeException`) est préservé
 * et aucune erreur réelle n'est avalée.
 *
 * Une migration qui n'atteint pas sa cible est un échec du type « migration
 * incomplète » : aucune SQL n'étant en cause, l'exception levée est enrichie
 * (`MigrationDiagnosticException`, même famille `RuntimeException`).
 *
 * @param callable(PDO, int): int $migration
 */
function _dbm_apply_required(PDO $pdo, int $current_version, callable $migration, int $target_version): int
{
    $context = _dbm_migration_context(
        'v' . $target_version,
        _dbm_callable_name($migration),
        __FILE__,
        __LINE__,
        $target_version,
        $current_version,
    );

    try {
        $next_version = $migration($pdo, $current_version);
    } catch (Throwable $e) {
        _dbm_report_migration_failure($pdo, $context, $e, 'execute_migration');

        throw $e;
    }

    // A database may already be beyond this migration; that is a successful
    // no-op. Only a returned lower version means the migration failed.
    if ($next_version < $target_version) {
        throw _dbm_migration_failure(
            $pdo,
            $context,
            new RuntimeException(
                "Migration v{$target_version} did not reach version {$target_version} (retour: v{$next_version})"
            ),
            'apply_required',
            'migration_incomplete',
        );
    }

    return $next_version;
}

/**
 * Applique toutes les migrations SQLite dans l'ordre.
 *
 * Étapes : baseline v42 puis migrations v43 à v50.
 *
 * Un identifiant de corrélation est ouvert par exécution. Tout échec non déjà
 * journalisé par `_dbm_apply_required()` (baseline comprise) est journalisé ici
 * en une ligne `[DBMIG]`, puis l'exception d'origine est relancée inchangée.
 *
 * @param PDO $pdo Connexion PDO
 */
function db_migrate(PDO $pdo): void
{
    _dbm_correlation_id(true);

    try {
        $current_version = apply_schema_initial($pdo);
        $current_version = _dbm_apply_required($pdo, $current_version, 'apply_migration_v43', 43);
        $current_version = _dbm_apply_required($pdo, $current_version, 'apply_migration_v44', 44);
        $current_version = _dbm_apply_required($pdo, $current_version, 'apply_migration_v45', 45);
        $current_version = _dbm_apply_required($pdo, $current_version, 'apply_migration_v46', 46);
        _dbm_apply_required($pdo, $current_version, 'apply_migration_v47', 47);
        _dbm_apply_required($pdo, $current_version, 'apply_migration_v48', 48);
        $current_version = _dbm_apply_required($pdo, $current_version, 'apply_migration_v49_global_step_closure', 49);
        _dbm_apply_required($pdo, $current_version, 'apply_migration_v50_workflow_notifications', DBM_LATEST_SCHEMA_VERSION);
    } catch (Throwable $e) {
        _dbm_report_migration_failure(
            $pdo,
            _dbm_migration_context(
                'db_migrate',
                'db_migrate',
                __FILE__,
                __LINE__,
                0,
                _dbm_current_schema_version($pdo),
            ),
            $e,
            'db_migrate',
        );
        _dbm_log_run_abort($pdo, $e);

        throw $e;
    }
}
