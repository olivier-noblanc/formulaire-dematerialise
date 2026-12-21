<?php
declare(strict_types=1);

namespace App\Tests;

use MigrationDiagnosticException;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once dirname(__DIR__, 2) . '/classes/migrations/migration_diagnostics.php';

/**
 * Diagnostic des échecs de migration.
 *
 * Le module ne fait aucune écriture (le point d'écriture unique de
 * `schema_version` reste `_dbm_record_version()`) : il classe la cause d'un
 * échec, produit une ligne de journal `[DBMIG]` sans secret ni chemin absolu,
 * et une exception enrichie pour les échecs sans SQL en cause.
 */
final class MigrationDiagnosticsTest extends TestCase
{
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

    private function pdo(): PDO
    {
        $path = tempnam(sys_get_temp_dir(), 'migration-diag-');
        self::assertNotFalse($path);
        $this->dbPaths[] = $path;

        $pdo = new PDO('sqlite:' . $path);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE schema_version (version INTEGER PRIMARY KEY, applied_at DATETIME)');

        return $pdo;
    }

    /**
     * @return array{
     *   migration: string,
     *   function: string,
     *   file: string,
     *   line: int,
     *   version: int,
     *   current_version: int
     * }
     */
    private function context(int $version, int $currentVersion): array
    {
        return _dbm_migration_context('v49', 'apply_migration_v49_global_step_closure', __FILE__, __LINE__, $version, $currentVersion);
    }

    public function testClassifieUneVersionDejaEnregistreeCommeMigrationRejouee(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("INSERT INTO schema_version (version, applied_at) VALUES (49, datetime('now'))");

        $error = new PDOException(
            'SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed: schema_version.version'
        );

        self::assertSame(
            'migration_rejouee_version_deja_enregistree',
            _dbm_classify_failure($pdo, $this->context(49, 49), $error)
        );
    }

    public function testClassifieUneConcurrenceQuandLaVersionCouranteEstAnterieure(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("INSERT INTO schema_version (version, applied_at) VALUES (49, datetime('now'))");

        $error = new PDOException(
            'SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed: schema_version.version'
        );

        self::assertSame(
            'version_deja_enregistree_concurrence',
            _dbm_classify_failure($pdo, $this->context(49, 48), $error)
        );
    }

    public function testClassifieUneUniciteHorsSchemaVersion(): void
    {
        $pdo = $this->pdo();
        $error = new PDOException('SQLSTATE[23000]: Integrity constraint violation: 19 UNIQUE constraint failed: forms.slug');

        self::assertSame(
            'contrainte_unicite_autre_table',
            _dbm_classify_failure($pdo, $this->context(49, 48), $error)
        );
    }

    public function testClassifieUnVerrouConcurrent(): void
    {
        $pdo = $this->pdo();
        $error = new PDOException('SQLSTATE[HY000]: General error: 5 database is locked');

        self::assertSame('verrou_concurrent', _dbm_classify_failure($pdo, $this->context(49, 48), $error));
    }

    public function testClassifieUneErreurSqlGenerique(): void
    {
        $pdo = $this->pdo();
        $error = new PDOException('SQLSTATE[HY000]: General error: 1 no such column: transition_status');

        self::assertSame('echec_sql', _dbm_classify_failure($pdo, $this->context(49, 48), $error));
    }

    public function testCauseForceePrimaitSurLaClassificationSql(): void
    {
        $pdo = $this->pdo();
        $error = new PDOException('SQLSTATE[HY000]: General error: 1 no such column: transition_status');

        self::assertSame(
            'migration_incomplete',
            _dbm_classify_failure($pdo, $this->context(49, 48), $error, 'migration_incomplete')
        );
    }

    public function testJournalNeDivulgueNiSecretNiCheminAbsolu(): void
    {
        $pdo = $this->pdo();
        $error = new PDOException(
            'SQLSTATE[23000]: UNIQUE constraint failed: schema_version.version token=supersecret C:\\secret\\db.sqlite'
        );

        $line = _dbm_payload_line(_dbm_failure_payload($pdo, $this->context(49, 48), $error, 'record_schema_version'));

        self::assertStringStartsWith('[DBMIG] ', $line);
        self::assertStringNotContainsString('supersecret', $line);
        self::assertStringNotContainsString('C:\\secret', $line);
        self::assertStringContainsString('<chemin-masque>', $line);
        self::assertStringContainsString('"cause":"insertion_doublee_version_absente"', $line);
        self::assertStringContainsString('"correlation_id":"mig-', $line);
        self::assertStringContainsString('"file":"tests/PHPUnit/MigrationDiagnosticsTest.php"', $line);
        self::assertStringContainsString('"action":', $line);
        // Une seule ligne, exploitable dans un log IIS.
        self::assertStringNotContainsString("\n", $line);
    }

    public function testCorrelationIdStablePendantUnRunEtRegenereAuReset(): void
    {
        $first = _dbm_correlation_id(true);
        self::assertStringStartsWith('mig-', $first);
        self::assertSame($first, _dbm_correlation_id());

        $second = _dbm_correlation_id(true);
        self::assertStringStartsWith('mig-', $second);
        self::assertNotSame($first, $second);
    }

    public function testRapportNeJournaliseQuUneFoisParExceptionEtRendLaCorrelation(): void
    {
        $pdo = $this->pdo();
        $error = new PDOException('SQLSTATE[HY000]: General error: 1 no such table: schema_version_missing');

        $first = _dbm_report_migration_failure($pdo, $this->context(49, 48), $error, 'execute_migration');
        $second = _dbm_report_migration_failure($pdo, $this->context(49, 48), $error, 'db_migrate');

        self::assertStringStartsWith('mig-', $first);
        self::assertSame($first, $second, 'Une même exception ne doit produire qu\'une ligne [DBMIG].');
    }

    public function testExceptionEnrichieConserveLOrigineEtExpliqueLAction(): void
    {
        $pdo = $this->pdo();
        $error = new RuntimeException('Migration v49 did not reach version 49 (retour: v48)');

        $failure = _dbm_migration_failure($pdo, $this->context(49, 48), $error, 'apply_required', 'migration_incomplete');

        self::assertInstanceOf(MigrationDiagnosticException::class, $failure);
        self::assertInstanceOf(RuntimeException::class, $failure, 'Le type attendu par les appelants doit rester un RuntimeException.');
        self::assertSame($error, $failure->getPrevious());
        self::assertSame('migration_incomplete', $failure->cause);
        self::assertStringContainsString("n'a pas atteint sa version cible", $failure->getMessage());
        self::assertStringContainsString('Corrélation: ' . $failure->correlationId, $failure->getMessage());
        self::assertStringContainsString('Action corrective:', $failure->getMessage());
        self::assertStringContainsString('Versions: courante=48, cible=49', $failure->getMessage());
    }

    public function testUneExceptionDejaEnrichieNEstPasReEmballee(): void
    {
        $pdo = $this->pdo();
        $error = new PDOException('SQLSTATE[HY000]: General error: 1 no such table: schema_version_missing');
        $first = _dbm_migration_failure($pdo, $this->context(49, 48), $error, 'execute_migration');

        $second = _dbm_migration_failure($pdo, $this->context(49, 48), $first, 'db_migrate');

        self::assertSame($first, $second, 'Le diagnostic initial ne doit pas être ré-emballé.');
    }

    public function testAbandonDeRunPorteLaCauseEnrichieEtLaVersionAtteinte(): void
    {
        $pdo = $this->pdo();
        $pdo->exec("INSERT INTO schema_version (version, applied_at) VALUES (48, datetime('now'))");
        $error = new PDOException('SQLSTATE[HY000]: General error: 1 no such column: transition_status');
        $enriched = _dbm_migration_failure($pdo, $this->context(49, 48), $error, 'execute_migration');

        $payload = _dbm_run_abort_payload($pdo, $enriched);

        self::assertSame('migration_run_aborted', $payload['event']);
        self::assertSame($enriched->cause, $payload['cause']);
        self::assertSame($enriched->correlationId, $payload['correlation_id']);
        self::assertSame(48, $payload['version_current']);
        self::assertStringStartsWith('[DBMIG] ', _dbm_payload_line($payload));
    }
}