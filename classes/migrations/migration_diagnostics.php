<?php
declare(strict_types=1);

/**
 * Diagnostic des échecs de migration SQLite — journal technique structuré.
 *
 * Complément de `schema_version_recorder.php` (point d'écriture unique et
 * idempotent de `schema_version`) : ce module ne fait AUCUNE écriture. Il
 * répond à la question restée ouverte quand une migration échoue : quelle
 * migration, quelle étape, quelle version, pourquoi, et quoi faire.
 *
 * Il fournit :
 *   - `_dbm_failure_payload()` : charge utile complète et classifiée d'un
 *     échec (migration, fonction, fichier, ligne, étape logique, table,
 *     paramètres non sensibles, versions courante/cible/enregistrée,
 *     SQLSTATE, driver code, cause classifiée, action corrective, trace
 *     complète, identifiant de corrélation) ;
 *   - `_dbm_report_migration_failure()` : journal `[DBMIG]` sur une seule
 *     ligne JSON, sans jamais changer le type de l'exception d'origine ;
 *   - `_dbm_migration_failure()` : exception enrichie (même famille
 *     `RuntimeException`, exception d'origine en `previous`) pour les échecs
 *     de type « migration incomplète », où aucun SQL n'est en cause.
 *
 * Confidentialité : aucun secret journalisé (Bearer/token/mot de passe
 * masqués), chemins réduits au relatif projet ou au nom de fichier, base
 * identifiée par son seul nom de fichier — jamais par son chemin complet.
 *
 * @package Migrations
 */

/**
 * Exception de migration enrichie : porte la cause classifiée et l'identifiant
 * de corrélation du journal technique. L'exception d'origine reste accessible
 * via `getPrevious()` — elle n'est jamais avalée.
 */
final class MigrationDiagnosticException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $cause,
        public readonly string $correlationId,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}

/**
 * Racine du projet (dossier contenant classes/) — jamais journalisée telle quelle.
 */
function _dbm_project_root(): string
{
    return dirname(__DIR__, 2);
}

/**
 * Chemin affichable dans le journal : relatif au projet, sinon nom de fichier
 * seul. Un chemin absolu n'est jamais journalisé (il exposerait l'environnement).
 */
function _dbm_display_path(string $path): string
{
    $normalizedPath = str_replace('\\', '/', $path);
    $normalizedRoot = str_replace('\\', '/', _dbm_project_root()) . '/';

    if (str_starts_with($normalizedPath, $normalizedRoot)) {
        return substr($normalizedPath, strlen($normalizedRoot));
    }

    return basename($normalizedPath);
}

/**
 * Identifiant de corrélation du run de migration courant.
 *
 * `$reset = true` en tête de `db_migrate()` : chaque exécution possède son
 * identifiant, retrouvable dans les lignes `[DBMIG]` et dans le message de
 * l'exception enrichie.
 */
function _dbm_correlation_id(bool $reset = false): string
{
    static $correlationId = null;

    if ($reset || !is_string($correlationId)) {
        $correlationId = 'mig-' . bin2hex(random_bytes(6));
    }

    return $correlationId;
}

/**
 * Base de données telle qu'affichable dans le journal : `sqlite:<fichier>`.
 * Jamais le chemin complet, jamais le DSN.
 */
function _dbm_connection_label(PDO $pdo): string
{
    try {
        $statement = $pdo->query('PRAGMA database_list');
        if ($statement === false) {
            return 'sqlite:inconnue';
        }
        /** @var array<int, array<string, mixed>> $databases */
        $databases = $statement->fetchAll(PDO::FETCH_ASSOC);
        $statement = null; // libère le verrou de lecture (SQLITE_LOCKED, cf. AGENTS.md)

        foreach ($databases as $database) {
            $file = $database['file'] ?? null;
            if (is_string($file) && $file !== '' && !str_contains($file, ':memory:')) {
                return 'sqlite:' . basename(str_replace('\\', '/', $file));
            }
        }

        return 'sqlite:memoire';
    } catch (Throwable) {
        // @silent-ok: libellé de diagnostic uniquement — l'absence d'identifiant de connexion ne doit jamais masquer la cause réelle de l'échec
        return 'sqlite:indisponible';
    }
}

/**
 * Masque les valeurs sensibles et les chemins absolus d'un texte journalisé.
 */
function _dbm_redact(string $text): string
{
    $redacted = preg_replace('/(Bearer\s+)\S+/i', '$1<redacted>', $text) ?? $text;
    $redacted = preg_replace(
        '/(token|password|passwd|pwd|secret|api_key|apikey)(\s*[=:]\s*)\S+/i',
        '$1$2<redacted>',
        $redacted
    ) ?? $redacted;

    // Chemins absolus masqués en entier : un chemin complet expose l'environnement.
    return preg_replace('/[A-Za-z]:\\\\[^"\'\s]+/', '<chemin-masque>', $redacted) ?? $redacted;
}

/**
 * Trace complète, sans argument (donc sans valeur métier), chemins relatifs.
 *
 * @return list<string>
 */
function _dbm_trace_lines(Throwable $error): array
{
    $lines = [];

    foreach ($error->getTrace() as $index => $frame) {
        if (!is_array($frame)) {
            continue;
        }

        $functionName = $frame['function'] ?? null;
        $className = $frame['class'] ?? null;
        $file = $frame['file'] ?? null;
        $line = $frame['line'] ?? null;

        $call = (is_string($className) ? $className . '::' : '')
            . (is_string($functionName) ? $functionName : '?');
        $location = is_string($file)
            ? ' (' . _dbm_display_path($file) . ':' . (is_int($line) ? (string) $line : '?') . ')'
            : '';

        $lines[] = '#' . (string) $index . ' ' . $call . '()' . $location;
    }

    return $lines;
}

/**
 * Contexte d'un point de jonction de migration.
 *
 * @return array{
 *   migration: string,
 *   function: string,
 *   file: string,
 *   line: int,
 *   version: int,
 *   current_version: int
 * }
 */
function _dbm_migration_context(
    string $migration,
    string $function,
    string $file,
    int $line,
    int $version,
    int $currentVersion,
): array {
    return [
        'migration' => $migration,
        'function' => $function,
        'file' => $file,
        'line' => $line,
        'version' => $version,
        'current_version' => $currentVersion,
    ];
}

/**
 * État réel de `schema_version` pour une version, lu avant toute conclusion.
 *
 * `known = false` signifie que la lecture elle-même a échoué (base verrouillée,
 * table absente) : l'appelant ne peut alors pas conclure à un doublon.
 *
 * @return array{recorded: bool, known: bool}
 */
function _dbm_schema_version_state(PDO $pdo, int $version): array
{
    try {
        $statement = $pdo->prepare('SELECT COUNT(*) FROM schema_version WHERE version = ?');
        if ($statement === false) {
            return ['recorded' => false, 'known' => false];
        }
        $statement->execute([$version]);
        $count = (int) $statement->fetchColumn();
        $statement = null; // libère le verrou de lecture

        return ['recorded' => $count > 0, 'known' => true];
    } catch (Throwable) {
        // @silent-ok: sonde de diagnostic uniquement — l'échec de lecture est restitué par known=false, jamais avalé côté appelant
        return ['recorded' => false, 'known' => false];
    }
}

/**
 * Version de schéma réellement enregistrée (`MAX(version)`), 0 si illisible.
 *
 * Utilisée pour situer un échec qui ne provient d'aucune étape versionnée.
 */
function _dbm_current_schema_version(PDO $pdo): int
{
    try {
        $statement = $pdo->query('SELECT COALESCE(MAX(version), 0) FROM schema_version');
        if ($statement === false) {
            return 0;
        }
        $version = (int) $statement->fetchColumn();
        $statement = null;

        return $version;
    } catch (Throwable) {
        // @silent-ok: sonde de diagnostic uniquement — une version illisible ne doit jamais masquer l'échec de migration d'origine
        return 0;
    }
}

/**
 * Classe la cause d'un échec à partir du message SQL, de l'état réel de
 * `schema_version` et du contexte de la migration.
 *
 * @param array{
 *   migration: string,
 *   function: string,
 *   file: string,
 *   line: int,
 *   version: int,
 *   current_version: int
 * } $context
 * @param string|null $forcedCause Cause imposée quand aucune classification SQL
 *                                 n'est pertinente (ex. `migration_incomplete`).
 */
function _dbm_classify_failure(
    PDO $pdo,
    array $context,
    Throwable $error,
    ?string $forcedCause = null,
): string {
    if ($forcedCause !== null) {
        return $forcedCause;
    }

    $message = $error->getMessage();
    $isUniqueConstraint = str_contains($message, 'UNIQUE constraint failed')
        || str_contains($message, 'SQLSTATE[23000]');
    $onSchemaVersion = $isUniqueConstraint && str_contains($message, 'schema_version');
    $isLocked = stripos($message, 'database is locked') !== false
        || stripos($message, 'database table is locked') !== false
        || stripos($message, 'database is busy') !== false;

    if ($onSchemaVersion) {
        $state = _dbm_schema_version_state($pdo, $context['version']);

        if ($state['recorded']) {
            return $context['current_version'] >= $context['version']
                ? 'migration_rejouee_version_deja_enregistree'
                : 'version_deja_enregistree_concurrence';
        }

        return 'insertion_doublee_version_absente';
    }

    if ($isUniqueConstraint) {
        return 'contrainte_unicite_autre_table';
    }

    if ($isLocked) {
        return 'verrou_concurrent';
    }

    if ($error instanceof PDOException) {
        return 'echec_sql';
    }

    return 'echec_migration';
}

/**
 * Libellé lisible d'une cause classifiée.
 */
function _dbm_cause_label(string $cause): string
{
    return match ($cause) {
        'migration_incomplete' => "la migration n'a pas atteint sa version cible",
        'migration_rejouee_version_deja_enregistree' => 'version déjà enregistrée : migration rejouée (aucune écriture en double)',
        'version_deja_enregistree_concurrence' => 'version déjà enregistrée pendant exécution : concurrence entre deux écrivains',
        'insertion_doublee_version_absente' => "violation d'unicité sur schema_version.version alors que la version n'apparaît pas après coup",
        'contrainte_unicite_autre_table' => "violation d'unicité sur une autre table que schema_version",
        'verrou_concurrent' => 'base verrouillée par un écrivain concurrent',
        'echec_sql' => 'échec SQL pendant la migration',
        default => 'échec de migration (cause non classée)',
    };
}

/**
 * Action corrective associée à une cause classifiée.
 *
 * @param array{
 *   migration: string,
 *   function: string,
 *   file: string,
 *   line: int,
 *   version: int,
 *   current_version: int
 * } $context
 */
function _dbm_cause_action(string $cause, array $context): string
{
    $version = (string) $context['version'];

    return match ($cause) {
        'migration_incomplete' => "relancer db_migrate() ; si l'échec se répète, comparer SELECT MAX(version) FROM schema_version à la version cible et relire les lignes [DBMIG] du log PHP.",
        'migration_rejouee_version_deja_enregistree' => 'aucune action requise : la version est appliquée. Pour confirmer : SELECT version, applied_at FROM schema_version WHERE version = ' . $version . '.',
        'version_deja_enregistree_concurrence' => "vérifier qu'aucune autre instance ne migre la même base au même moment ; si la version est présente (SELECT version, applied_at FROM schema_version WHERE version = " . $version . '), la migration est appliquée.',
        'insertion_doublee_version_absente' => "relire schema_version (la ligne a pu être annulée par le rollback) et vérifier l'absence de trigger sur schema_version avant de relancer.",
        'contrainte_unicite_autre_table' => "l'unicité violée ne porte pas sur schema_version : lire la table citée dans le message SQL, dédoublonner les lignes, puis relancer.",
        'verrou_concurrent' => "base verrouillée : identifier les connexions concurrentes (autre requête, cron, sauvegarde), vérifier PRAGMA busy_timeout, puis relancer après la fin de l'écriture concurrente.",
        'echec_sql' => "corriger l'erreur SQL d'origine (conservée dans le cadre SQL du journal et dans previous), puis relancer db_migrate().",
        default => "lire la trace complète et l'exception d'origine (previous), puis relancer après correction.",
    };
}

/**
 * Charge utile journalisée pour un échec de migration.
 *
 * @param array{
 *   migration: string,
 *   function: string,
 *   file: string,
 *   line: int,
 *   version: int,
 *   current_version: int
 * } $context
 * @return array<string, mixed>
 */
function _dbm_failure_payload(
    PDO $pdo,
    array $context,
    Throwable $error,
    string $step,
    ?string $forcedCause = null,
): array {
    $correlationId = _dbm_correlation_id();
    $state = _dbm_schema_version_state($pdo, $context['version']);
    $recordedLabel = $state['known'] ? ($state['recorded'] ? 'oui' : 'non') : 'inconnu';
    $cause = _dbm_classify_failure($pdo, $context, $error, $forcedCause);
    $previous = $error->getPrevious();

    $sqlState = null;
    $driverCode = null;
    if ($error instanceof PDOException && is_array($error->errorInfo)) {
        $rawSqlState = $error->errorInfo[0] ?? null;
        $sqlState = is_string($rawSqlState) ? $rawSqlState : null;
        $rawDriverCode = $error->errorInfo[1] ?? null;
        $driverCode = is_int($rawDriverCode) || is_string($rawDriverCode) ? $rawDriverCode : null;
    }

    return [
        'event' => 'migration_failure',
        'severity' => 'error',
        'correlation_id' => $correlationId,
        'migration' => $context['migration'],
        'function' => $context['function'],
        'file' => _dbm_display_path($context['file']),
        'line' => $context['line'],
        'step' => $step,
        'table' => 'schema_version',
        'params' => ['version' => $context['version']],
        'version_current' => $context['current_version'],
        'version_target' => $context['version'],
        'version_recorded' => $recordedLabel,
        'connection' => _dbm_connection_label($pdo),
        'cause' => $cause,
        'cause_label' => _dbm_cause_label($cause),
        'action' => _dbm_cause_action($cause, $context),
        'exception_class' => $error::class,
        'sqlstate' => $sqlState,
        'driver_code' => $driverCode,
        'message' => _dbm_redact($error->getMessage()),
        'previous' => $previous === null
            ? null
            : [
                'class' => $previous::class,
                'message' => _dbm_redact($previous->getMessage()),
            ],
        'trace' => _dbm_trace_lines($error),
    ];
}

/**
 * Met en forme une charge utile en ligne de journal `[DBMIG]` (JSON sur une
 * ligne, horodatage UTC ajouté ici).
 *
 * @param array<string, mixed> $payload
 */
function _dbm_payload_line(array $payload): string
{
    $payload['logged_at'] = gmdate('c');
    $encoded = json_encode(
        $payload,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );

    if ($encoded === false) {
        return '[DBMIG] {"event":"journal_encodage_impossible"}';
    }

    return '[DBMIG] ' . $encoded;
}

/**
 * Journalise un échec de migration (une ligne `[DBMIG]`) et renvoie
 * l'identifiant de corrélation associé.
 *
 * N'altère jamais l'exception reçue : l'appelant décide de relancer l'originale
 * (type préservé) ou d'utiliser `_dbm_migration_failure()`.
 *
 * @param array{
 *   migration: string,
 *   function: string,
 *   file: string,
 *   line: int,
 *   version: int,
 *   current_version: int
 * } $context
 */
function _dbm_report_migration_failure(
    PDO $pdo,
    array $context,
    Throwable $error,
    string $step,
    ?string $forcedCause = null,
): string {
    /** @var array<int, string> $reported Une seule ligne [DBMIG] par exception remontée. */
    static $reported = [];

    if ($error instanceof MigrationDiagnosticException) {
        // Déjà journalisé au premier emballage : pas de double ligne.
        return $error->correlationId;
    }

    $key = spl_object_id($error);
    if (isset($reported[$key])) {
        return $reported[$key];
    }

    $payload = _dbm_failure_payload($pdo, $context, $error, $step, $forcedCause);
    error_log(_dbm_payload_line($payload));

    $correlationId = $payload['correlation_id'] ?? null;
    $reported[$key] = is_string($correlationId) ? $correlationId : _dbm_correlation_id();

    return $reported[$key];
}

/**
 * Charge utile de synthèse d'un run de migration abandonné.
 *
 * Complète la ligne détaillée de l'échec : une seule ligne par run, utile pour
 * savoir sur quelle version de schéma le démarrage s'est arrêté. Elle réutilise
 * la cause déjà classifiée quand l'échec a été enrichi, au lieu de reclasser le
 * seul message SQL.
 *
 * @return array<string, mixed>
 */
function _dbm_run_abort_payload(PDO $pdo, Throwable $error): array
{
    $cause = $error instanceof MigrationDiagnosticException ? $error->cause : 'echec_non_classe';

    return [
        'event' => 'migration_run_aborted',
        'severity' => 'error',
        'correlation_id' => _dbm_correlation_id(),
        'cause' => $cause,
        'cause_label' => _dbm_cause_label($cause),
        'version_current' => _dbm_current_schema_version($pdo),
        'connection' => _dbm_connection_label($pdo),
        'exception_class' => $error::class,
        'message' => _dbm_redact($error->getMessage()),
    ];
}

/**
 * Journalise l'abandon d'un run de migration (une ligne `[DBMIG]`).
 */
function _dbm_log_run_abort(PDO $pdo, Throwable $error): void
{
    error_log(_dbm_payload_line(_dbm_run_abort_payload($pdo, $error)));
}

/**
 * Construit l'exception enrichie d'un échec de migration (journalisée au
 * passage). Réservée aux échecs où aucune exception SQL ne doit être relancée
 * telle quelle — sinon `_dbm_report_migration_failure()` + `throw $error`
 * préserve le type attendu par les appelants.
 *
 * @param array{
 *   migration: string,
 *   function: string,
 *   file: string,
 *   line: int,
 *   version: int,
 *   current_version: int
 * } $context
 */
function _dbm_migration_failure(
    PDO $pdo,
    array $context,
    Throwable $error,
    string $step,
    ?string $forcedCause = null,
): MigrationDiagnosticException {
    if ($error instanceof MigrationDiagnosticException) {
        return $error;
    }

    $correlationId = _dbm_report_migration_failure($pdo, $context, $error, $step, $forcedCause);
    $cause = _dbm_classify_failure($pdo, $context, $error, $forcedCause);
    $state = _dbm_schema_version_state($pdo, $context['version']);
    $recordedLabel = $state['known'] ? ($state['recorded'] ? 'oui' : 'non') : 'inconnu';

    $summary = [
        'Migration ' . $context['migration'] . " échouée à l'étape « " . $step . ' » ('
            . _dbm_display_path($context['file']) . ':' . (string) $context['line'] . ').',
        'Cause: ' . _dbm_cause_label($cause) . '.',
    ];

    $summary[] = $context['version'] > 0
        ? 'Versions: courante=' . (string) $context['current_version']
            . ', cible=' . (string) $context['version']
            . ', enregistrée=' . $recordedLabel . '.'
        : 'Version courante: ' . (string) $context['current_version']
            . " (aucune cible versionnée : échec hors d'une étape de migration).";

    $summary[] = 'Base: ' . _dbm_connection_label($pdo) . '.';
    $summary[] = 'SQL original: ' . _dbm_redact($error::class . ': ' . $error->getMessage());
    $summary[] = 'Corrélation: ' . $correlationId . ' — journal technique: lignes « [DBMIG] » du log PHP.';
    $summary[] = 'Action corrective: ' . _dbm_cause_action($cause, $context);

    return new MigrationDiagnosticException(implode("\n", $summary), $cause, $correlationId, $error);
}