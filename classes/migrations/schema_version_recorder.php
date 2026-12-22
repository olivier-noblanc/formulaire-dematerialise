<?php

declare(strict_types=1);

/**
 * Enregistrement idempotent de la version de schéma.
 *
 * Ce module est le point d'écriture UNIQUE de `schema_version` pour toutes les
 * migrations versionnées (v43 → v50). Il vit sous `classes/migrations/` parce
 * qu'il porte une écriture SQL de migration (garde `check_sql_structure.php`).
 *
 * @package Migrations
 */

/**
 * Enregistre une version de schéma dans `schema_version` de façon idempotente
 * et sûre en concurrence.
 *
 * `db_migrate()` est exécuté à l'ouverture de la première connexion PDO de
 * CHAQUE requête (`Database::getPdo()`). Plusieurs processus (requêtes web IIS
 * et cron différé en `register_shutdown_function`) peuvent donc lire la même
 * version courante et franchir le même garde `version < N` avant que le premier
 * n'ait commité. Un `INSERT INTO schema_version ... VALUES (N, ...)` brut
 * échouait alors en `UNIQUE constraint failed: schema_version.version` :
 * la version courante est lue HORS transaction, l'écriture arrive APRÈS le
 * commit du concurrent (TOCTOU), et la PRIMARY KEY refuse le doublon.
 *
 * `INSERT ... SELECT ... WHERE NOT EXISTS` est atomique sous le verrou
 * d'écriture SQLite : la connexion qui arrive en second relit l'état déjà
 * commité et n'insère aucune ligne. Rien n'est masqué pour autant — un schéma
 * absent ou corrompu lève toujours une exception.
 *
 * @param PDO $pdo     Connexion PDO (transaction ouverte ou non)
 * @param int $version Version de schéma à enregistrer
 * @throws PDOException Si l'écriture échoue réellement
 */
function _dbm_record_version(PDO $pdo, int $version): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO schema_version (version, applied_at)'
        . " SELECT :version_once, datetime('now')"
        . ' WHERE NOT EXISTS (SELECT 1 FROM schema_version WHERE version = :version_check)'
    );
    if ($stmt === false) {
        throw new PDOException("Échec de la préparation de l'enregistrement de schema_version v{$version}");
    }
    $stmt->execute([':version_once' => $version, ':version_check' => $version]);
    // Libère le statement (verrou de lecture intra-processus, cf. SQLITE_LOCKED).
    $stmt = null;
}
