<?php

declare(strict_types=1);

namespace App\Tests;

use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

/**
 * `schema_version.version` est une PRIMARY KEY : un enregistrement non
 * idempotent provoque `UNIQUE constraint failed: schema_version.version`.
 *
 * Le cas réel (production, IIS) : `db_migrate()` est exécuté à l'ouverture de
 * la première connexion PDO de chaque requête. Deux processus lisent la même
 * version courante, franchissent le même garde, puis le second insère une
 * version déjà commitée par le premier (TOCTOU).
 *
 * Ces tests reproduisent cette fenêtre de course de façon déterministe : la
 * version courante passée à la migration est *périmée* alors que la ligne de
 * version est déjà présente en base — exactement l'état vu par la connexion
 * qui arrive en second.
 *
 * Première version de schéma réelle : 42 (v1 à v41 sont squashées dans la
 * baseline), d'où le nombre de lignes attendu dans `schema_version`.
 */
final class MigrationSchemaVersionRaceTest extends TestCase
{
    /** Version de la baseline (v1..v41 squashées). */
    private const int BASELINE_VERSION = 42;

    /** @var list<string> */
    private array $dbPaths = [];

    protected function tearDown(): void
    {
        foreach ($this->dbPaths as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        $this->dbPaths = [];
    }

    private function newDbPath(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'schema-version-race-');
        self::assertNotFalse($path);
        $this->dbPaths[] = $path;

        return $path;
    }

    private function pdo(string $path): PDO
    {
        require_once dirname(__DIR__, 2) . '/classes/DatabaseMigrations.php';
        $pdo = new PDO('sqlite:' . $path);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('PRAGMA foreign_keys = ON');

        return $pdo;
    }

    private function migratedPdo(): PDO
    {
        $pdo = $this->pdo($this->newDbPath());
        db_migrate($pdo);

        return $pdo;
    }

    /**
     * L'enregistrement d'une version déjà présente ne doit rien insérer et ne
     * doit pas lever : c'est le chemin de la connexion qui perd la course.
     */
    public function testRecordingAnAlreadyRecordedVersionIsANoOp(): void
    {
        $pdo = $this->migratedPdo();

        _dbm_record_version($pdo, 49);
        _dbm_record_version($pdo, 49);

        self::assertSame(
            1,
            (int) $pdo->query('SELECT COUNT(*) FROM schema_version WHERE version = 49')->fetchColumn()
        );
    }

    /**
     * Cause exacte du bug de production : v49 n'a pas de garde `$done` et
     * insérait sa version sans condition. Rejouée avec une version courante
     * périmée (48) alors que la ligne 49 est déjà commitée par un autre
     * processus, elle levait `UNIQUE constraint failed: schema_version.version`.
     */
    public function testV49ReplayWithStaleCurrentVersionDoesNotFail(): void
    {
        $pdo = $this->migratedPdo();

        self::assertSame(49, apply_migration_v49_global_step_closure($pdo, 48));
        self::assertSame(
            1,
            (int) $pdo->query('SELECT COUNT(*) FROM schema_version WHERE version = 49')->fetchColumn()
        );
        self::assertSame(
            \DBM_LATEST_SCHEMA_VERSION,
            (int) $pdo->query('SELECT MAX(version) FROM schema_version')->fetchColumn()
        );
    }

    /**
     * v50 enregistre sa version après un bloc DDL : rejouée avec une version
     * courante périmée, l'enregistrement doit rester un no-op.
     */
    public function testV50ReplayWithStaleCurrentVersionDoesNotFail(): void
    {
        $pdo = $this->migratedPdo();

        self::assertSame(50, apply_migration_v50_workflow_notifications($pdo, 49));
        self::assertSame(
            1,
            (int) $pdo->query('SELECT COUNT(*) FROM schema_version WHERE version = 50')->fetchColumn()
        );
    }

    /**
     * Chemin de ré-application réellement exercé par les migrations gardées
     * (`$done` absent) : le corps rejoue et l'enregistrement reste unique.
     */
    public function testReappliedMigrationRecordsExactlyOneVersionRow(): void
    {
        $pdo = $this->migratedPdo();
        $pdo->exec('DELETE FROM schema_version WHERE version = 48');

        self::assertSame(48, apply_migration_v48($pdo, 47));
        self::assertSame(
            1,
            (int) $pdo->query('SELECT COUNT(*) FROM schema_version WHERE version = 48')->fetchColumn()
        );
    }

    /**
     * L'idempotence ne doit pas masquer une erreur réelle : sans table
     * `schema_version`, l'écriture doit toujours lever.
     */
    public function testRecordingSurfacesRealSchemaErrors(): void
    {
        $pdo = $this->pdo($this->newDbPath());

        $this->expectException(PDOException::class);

        _dbm_record_version($pdo, 49);
    }

    /**
     * `db_migrate()` est rejoué à chaque ouverture de connexion : il doit
     * rester idempotent de bout en bout.
     */
    public function testMigrateIsIdempotentAcrossRepeatedRuns(): void
    {
        $pdo = $this->migratedPdo();

        db_migrate($pdo);
        db_migrate($pdo);

        self::assertSame(
            \DBM_LATEST_SCHEMA_VERSION,
            (int) $pdo->query('SELECT MAX(version) FROM schema_version')->fetchColumn()
        );
        self::assertSame(
            \DBM_LATEST_SCHEMA_VERSION - self::BASELINE_VERSION + 1,
            (int) $pdo->query('SELECT COUNT(*) FROM schema_version')->fetchColumn(),
            'schema_version ne doit contenir aucune version dupliquée'
        );
    }
}
