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
 *   - v51_validator_actor_traceability.php : acteur réel (tokens.done_by,
 *                             submission_validator_data.filled_by_user)
 *   - v52_form_global_step_option.php : option PER-FORM de validation globale
 *   - v53_collector_email.php          : collecteur email GLPI au niveau du formulaire (legacy, migré v54)
 *   - v54_step_collector_email.php     : collecteur email rattaché à l'étape + en-têtes outbox
 *   - schema_version_recorder.php      : enregistrement idempotent de la
 *                                        version (point d'écriture unique)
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
const DBM_LATEST_SCHEMA_VERSION = 54;

// ── Chargement des modules de migration ──
require_once __DIR__ . '/migrations/schema_version_recorder.php';
require_once __DIR__ . '/migrations/schema_initial.php';
require_once __DIR__ . '/migrations/v43.php';
require_once __DIR__ . '/migrations/v44.php';
require_once __DIR__ . '/migrations/v45.php';
require_once __DIR__ . '/migrations/v46.php';
require_once __DIR__ . '/migrations/v47.php';
require_once __DIR__ . '/migrations/v48.php';
require_once __DIR__ . '/migrations/v49_global_step_closure.php';
require_once __DIR__ . '/migrations/v50_workflow_notifications.php';
require_once __DIR__ . '/migrations/v51_validator_actor_traceability.php';
require_once __DIR__ . '/migrations/v52_form_global_step_option.php';
require_once __DIR__ . '/migrations/v53_collector_email.php';
require_once __DIR__ . '/migrations/v54_step_collector_email.php';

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
 * En cas d'échec, le contexte technique (migration, fonction, fichier, ligne,
 * version courante, exception et `previous`) est journalisé puis l'exception
 * d'origine est **relancée telle quelle** : le type attendu par les appelants
 * (`PDOException`, `RuntimeException`) est préservé et aucune erreur réelle
 * n'est avalée.
 *
 * @param callable(PDO, int): int $migration
 */
function _dbm_apply_required(PDO $pdo, int $current_version, callable $migration, int $target_version): int
{
    try {
        $next_version = $migration($pdo, $current_version);
    } catch (Throwable $e) {
        $previous = $e->getPrevious();
        $pid = getmypid();
        error_log(sprintf(
            '[DBM] migration v%d (%s) failed: current=%d file=%s:%d error=%s previous=%s sapi=%s pid=%d',
            $target_version,
            _dbm_callable_name($migration),
            $current_version,
            $e->getFile(),
            $e->getLine(),
            $e::class . ': ' . $e->getMessage(),
            $previous instanceof Throwable
                ? $previous::class . ': ' . $previous->getMessage() . ' in ' . $previous->getFile() . ':' . $previous->getLine()
                : 'none',
            PHP_SAPI,
            $pid === false ? 0 : $pid
        ));

        throw $e;
    }

    // A database may already be beyond this migration; that is a successful
    // no-op. Only a returned lower version means the migration failed.
    if ($next_version < $target_version) {
        throw new RuntimeException("Migration v{$target_version} did not reach version {$target_version}");
    }

    return $next_version;
}

/**
 * Applique toutes les migrations SQLite dans l'ordre.
 *
 * Étapes : baseline v42 puis migrations v43 à v54.
 *
 * @param PDO $pdo Connexion PDO
 */
function db_migrate(PDO $pdo): void {
    $current_version = apply_schema_initial($pdo);
    $current_version = _dbm_apply_required($pdo, $current_version, 'apply_migration_v43', 43);
    $current_version = _dbm_apply_required($pdo, $current_version, 'apply_migration_v44', 44);
    $current_version = _dbm_apply_required($pdo, $current_version, 'apply_migration_v45', 45);
    $current_version = _dbm_apply_required($pdo, $current_version, 'apply_migration_v46', 46);
    _dbm_apply_required($pdo, $current_version, 'apply_migration_v47', 47);
    _dbm_apply_required($pdo, $current_version, 'apply_migration_v48', 48);
    $current_version = _dbm_apply_required($pdo, $current_version, 'apply_migration_v49_global_step_closure', 49);
    $current_version = _dbm_apply_required($pdo, $current_version, 'apply_migration_v50_workflow_notifications', 50);
    $current_version = _dbm_apply_required($pdo, $current_version, 'apply_migration_v51_validator_actor_traceability', 51);
    $current_version = _dbm_apply_required($pdo, $current_version, 'apply_migration_v52_form_global_step_option', 52);
    $current_version = _dbm_apply_required($pdo, $current_version, 'apply_migration_v53_collector_email', 53);
    _dbm_apply_required($pdo, $current_version, 'apply_migration_v54_step_collector_email', DBM_LATEST_SCHEMA_VERSION);
}
