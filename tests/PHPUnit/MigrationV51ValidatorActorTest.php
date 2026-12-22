<?php
declare(strict_types=1);

namespace App\Tests;

use PDO;
use PHPUnit\Framework\TestCase;

/**
 * v51 — traçabilité déterministe de l'acteur validateur réel (durcissement).
 *
 * Contrat vérifié ici (base temporaire, aucun effet sur la base de test
 * partagée) :
 *  - base fraîche : `tokens.done_by` obligatoire dès que `done_at` est posé,
 *    cohérent avec `action` ; `submission_validator_data.filled_by_user` et
 *    `workflow_step_closures.actor` NOT NULL et non vides ;
 *  - base héritée v50 avec acteur récupérable : backfill depuis
 *    `submissions.data.validations[].done_by`, `audit_log` et
 *    `workflow_step_closures.actor`, jamais depuis `tokens.email` ;
 *  - base héritée ambiguë ou incomplète : la migration ÉCHOUE avec un rapport
 *    et ne modifie aucune ligne ;
 *  - reconstruction de table : index et clés étrangères préservés ;
 *  - idempotence et `DBM_LATEST_SCHEMA_VERSION`.
 */
final class MigrationV51ValidatorActorTest extends TestCase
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

    private function newDbPath(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'v51-contract-');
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

    /** Base héritée au niveau v50 (schéma permissif, aucune contrainte v51). */
    private function legacyV50Pdo(): PDO
    {
        $pdo = $this->pdo($this->newDbPath());
        apply_schema_initial($pdo);
        apply_migration_v43($pdo, 42);
        apply_migration_v44($pdo, 43);
        apply_migration_v45($pdo, 44);
        apply_migration_v46($pdo, 45);
        apply_migration_v47($pdo, 46);
        apply_migration_v48($pdo, 47);
        apply_migration_v49_global_step_closure($pdo, 48);
        apply_migration_v50_workflow_notifications($pdo, 49);
        self::assertSame(50, (int) $pdo->query('SELECT MAX(version) FROM schema_version')->fetchColumn());

        return $pdo;
    }

    /** @return list<array<string, mixed>> */
    private function tableInfo(PDO $pdo, string $table): array
    {
        /** @var list<array<string, mixed>> $columns */
        $columns = $pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll(PDO::FETCH_ASSOC);
        return $columns;
    }

    /** @param list<array<string, mixed>> $columns */
    private function column(array $columns, string $name): ?array
    {
        foreach ($columns as $column) {
            if ((string) $column['name'] === $name) {
                return $column;
            }
        }
        return null;
    }

    private function indexSql(PDO $pdo, string $indexName): ?string
    {
        $stmt = $pdo->prepare("SELECT sql FROM sqlite_master WHERE type='index' AND name = ?");
        $stmt->execute([$indexName]);
        $sql = $stmt->fetchColumn();
        $stmt = null;
        return is_string($sql) ? $sql : null;
    }

    private function createFormStepSubmission(PDO $pdo, string $submissionId, string $data = '{}'): void
    {
        $pdo->prepare('INSERT INTO forms (id, slug, label, description, actif) VALUES (?, ?, ?, ?, 1)')
            ->execute(['form-' . $submissionId, 'slug-' . $submissionId, 'Formulaire test', '']);
        $pdo->prepare("INSERT INTO steps (id, form_id, label, ordre, actif, `condition`) VALUES (?, ?, 'Validation', 1, 1, '')")
            ->execute(['step-' . $submissionId, 'form-' . $submissionId]);
        $pdo->prepare('INSERT INTO submissions (id, form_id, data, submitted_by, status) VALUES (?, ?, ?, ?, ?)')
            ->execute([$submissionId, 'form-' . $submissionId, $data, 'agent@test.invalid', 'en_cours']);
    }

    private function createToken(PDO $pdo, string $submissionId, string $id, ?string $doneAt = null, ?string $action = null): void
    {
        $pdo->prepare('INSERT INTO tokens (id, submission_id, step_id, email, token, done_at, action) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$id, $submissionId, 'step-' . $submissionId, 'boite@test.invalid', bin2hex(random_bytes(32)), $doneAt, $action]);
    }

    private function createValidatorData(PDO $pdo, string $submissionId, string $id, ?string $tokenId, string $filledAt): void
    {
        $pdo->prepare('INSERT INTO submission_validator_data (id, submission_id, field_name, field_label, filled_at, filled_by_email, token_id) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$id, $submissionId, 'avis-' . $id, 'Avis', $filledAt, 'boite@test.invalid', $tokenId]);
    }

    private function createClosure(PDO $pdo, string $submissionId, string $closureId, string $tokenId, ?string $actor): void
    {
        $pdo->prepare('INSERT INTO workflow_step_closures (id, submission_id, step_id, token_id, actor, closed_at) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$closureId, $submissionId, 'step-' . $submissionId, $tokenId, $actor, '2026-12-01 08:00:00']);
    }

    private function assertFailsWith(PDO $pdo, string $expectedFragment, callable $operation): void
    {
        try {
            $operation();
            self::fail('La contrainte SQL attendue n\'a pas été déclenchée.');
        } catch (\PDOException $exception) {
            self::assertStringContainsString($expectedFragment, $exception->getMessage());
        }
    }

    public function testFreshDatabaseEnforcesStrictActorInvariants(): void
    {
        $pdo = $this->pdo($this->newDbPath());
        db_migrate($pdo);

        self::assertSame(53, \DBM_LATEST_SCHEMA_VERSION);
        self::assertSame(\DBM_LATEST_SCHEMA_VERSION, (int) $pdo->query('SELECT MAX(version) FROM schema_version')->fetchColumn());

        $tokenColumns = $this->tableInfo($pdo, 'tokens');
        $doneBy = $this->column($tokenColumns, 'done_by');
        self::assertNotNull($doneBy, 'tokens.done_by doit exister.');
        self::assertSame(0, (int) $doneBy['notnull'], 'done_by reste nullable pour un token non traité.');
        self::assertNull($doneBy['dflt_value'], 'Aucun DEFAULT : NULL = contexte non identifié.');
        $tokenColumns = null;

        $validatorColumns = $this->tableInfo($pdo, 'submission_validator_data');
        $filledByUser = $this->column($validatorColumns, 'filled_by_user');
        self::assertNotNull($filledByUser, 'filled_by_user doit exister.');
        self::assertSame(1, (int) $filledByUser['notnull'], 'filled_by_user est obligatoire.');
        $validatorColumns = null;

        $closureColumns = $this->tableInfo($pdo, 'workflow_step_closures');
        $actor = $this->column($closureColumns, 'actor');
        self::assertNotNull($actor, 'workflow_step_closures.actor doit exister.');
        self::assertSame(1, (int) $actor['notnull'], 'actor est obligatoire pour toute closure.');
        $closureColumns = null;

        self::assertNotNull($this->indexSql($pdo, 'idx_tokens_done_by'));
        self::assertNotNull($this->indexSql($pdo, 'idx_svd_filled_by_user'));
        self::assertNotNull($this->indexSql($pdo, 'idx_tokens_active_per_step_email'));

        $this->createFormStepSubmission($pdo, 'sub-v51-fresh');
        $this->createToken($pdo, 'sub-v51-fresh', 'token-fresh');

        // Token traité sans acteur interdit.
        $this->assertFailsWith($pdo, 'CHECK constraint failed', static function () use ($pdo): void {
            $pdo->prepare("UPDATE tokens SET done_at = '2026-12-01 08:00:00', action = 'valider' WHERE id = 'token-fresh'")->execute();
        });
        // Token traité avec acteur vide interdit.
        $this->assertFailsWith($pdo, 'CHECK constraint failed', static function () use ($pdo): void {
            $pdo->prepare("UPDATE tokens SET done_at = '2026-12-01 08:00:00', action = 'valider', done_by = '  ' WHERE id = 'token-fresh'")->execute();
        });
        // Action sans done_at interdite (cohérence done_at/action/done_by).
        $this->assertFailsWith($pdo, 'CHECK constraint failed', static function () use ($pdo): void {
            $pdo->prepare("UPDATE tokens SET action = 'valider' WHERE id = 'token-fresh'")->execute();
        });
        // Cas nominal.
        $pdo->prepare("UPDATE tokens SET done_at = '2026-12-01 08:00:00', action = 'valider', done_by = 'alice@test.invalid' WHERE id = 'token-fresh'")->execute();
        $row = $pdo->query("SELECT done_by, action FROM tokens WHERE id = 'token-fresh'")->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($row);
        self::assertSame('alice@test.invalid', $row['done_by']);
        self::assertSame('valider', $row['action']);

        // Donnée validator sans personne interdite.
        $this->assertFailsWith($pdo, 'NOT NULL constraint failed: submission_validator_data.filled_by_user', static function () use ($pdo): void {
            $pdo->prepare("INSERT INTO submission_validator_data (id, submission_id, field_name, field_label) VALUES ('svd-empty', 'sub-v51-fresh', 'avis', 'Avis')")->execute();
        });
        $this->assertFailsWith($pdo, 'CHECK constraint failed', static function () use ($pdo): void {
            $pdo->prepare("INSERT INTO submission_validator_data (id, submission_id, field_name, field_label, filled_by_user) VALUES ('svd-blank', 'sub-v51-fresh', 'avis2', 'Avis', ' ')")->execute();
        });

        // Closure sans acteur interdite.
        $this->assertFailsWith($pdo, 'NOT NULL constraint failed: workflow_step_closures.actor', static function () use ($pdo): void {
            $pdo->prepare("INSERT INTO workflow_step_closures (id, submission_id, step_id, token_id, closed_at) VALUES ('cl-empty', 'sub-v51-fresh', 'step-sub-v51-fresh', 'token-fresh', '2026-12-01 08:00:00')")->execute();
        });
        $this->assertFailsWith($pdo, 'CHECK constraint failed', static function () use ($pdo): void {
            $pdo->prepare("INSERT INTO workflow_step_closures (id, submission_id, step_id, token_id, actor, closed_at) VALUES ('cl-blank', 'sub-v51-fresh', 'step-sub-v51-fresh', 'token-fresh', '', '2026-12-01 08:00:00')")->execute();
        });
    }

    public function testLegacyDatabaseWithReliableSourcesIsBackfilled(): void
    {
        $pdo = $this->legacyV50Pdo();
        $submissionId = 'sub-v51-backfill';
        $validations = [
            'validations' => [
                // Validation individuelle : même destinataire + même date que done_at.
                ['step_label' => 'Validation', 'email' => 'boite@test.invalid', 'done_by' => 'alice@test.invalid', 'action' => 'valider', 'date' => '2026-12-01 08:00:00'],
                // Portée globale (source de l'acteur de closure).
                ['action' => 'valider_etape', 'scope' => 'global', 'step_id' => 'step-' . $submissionId, 'token_id' => 'token-done', 'done_by' => 'bob@test.invalid', 'date' => '2026-12-02 09:00:00'],
            ],
        ];
        $this->createFormStepSubmission($pdo, $submissionId, json_encode($validations, JSON_THROW_ON_ERROR));
        $this->createToken($pdo, $submissionId, 'token-done', '2026-12-01 08:00:00');
        $this->createToken($pdo, $submissionId, 'token-regenerated', '2026-12-03 10:00:00', 'annule');
        $pdo->prepare("UPDATE tokens SET invalidated_at = '2026-12-03 10:00:00' WHERE id = 'token-regenerated'")->execute();
        // Aucune source de validation pour ce token : seule l'audit le nomme.
        $pdo->prepare("INSERT INTO audit_log (id, action, target, detail, actor, created_at) VALUES ('audit-1', 'token_regenerate', 'token:token-regenerated', 'regénéré', 'admin@test.invalid', '2026-12-03 10:00:00')")->execute();
        $this->createValidatorData($pdo, $submissionId, 'svd-done', 'token-done', '2026-12-01 08:00:00');
        $this->createClosure($pdo, $submissionId, 'closure-done', 'token-done', '');

        self::assertSame(51, apply_migration_v51_validator_actor_traceability($pdo, 50));
        self::assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM schema_version WHERE version = 51')->fetchColumn());

        $done = $pdo->query("SELECT done_by, action, email FROM tokens WHERE id = 'token-done'")->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($done);
        self::assertSame('alice@test.invalid', $done['done_by'], 'Acteur repris de validations[].done_by.');
        self::assertSame('valider', $done['action']);
        self::assertSame('boite@test.invalid', $done['email'], 'La boîte reste la boîte.');

        $regenerated = $pdo->query("SELECT done_by, action FROM tokens WHERE id = 'token-regenerated'")->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($regenerated);
        self::assertSame('admin@test.invalid', $regenerated['done_by'], 'Acteur repris audit_log (token_regenerate).');
        self::assertSame('annule', $regenerated['action']);

        $svd = $pdo->query("SELECT filled_by_user, filled_by_email FROM submission_validator_data WHERE id = 'svd-done'")->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($svd);
        self::assertSame('alice@test.invalid', $svd['filled_by_user']);
        self::assertSame('boite@test.invalid', $svd['filled_by_email']);

        $closure = $pdo->query("SELECT actor FROM workflow_step_closures WHERE id = 'closure-done'")->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($closure);
        self::assertSame('bob@test.invalid', $closure['actor'], 'Acteur repris de la validation globale JSON.');

        // Index recréés et invariant porté par la table (CHECK, sans trigger).
        self::assertNotNull($this->indexSql($pdo, 'idx_tokens_active_per_step_email'));
        self::assertNotNull($this->indexSql($pdo, 'idx_svd_sub_field'));
        $tokensDdl = $pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='tokens'")->fetchColumn();
        self::assertIsString($tokensDdl);
        self::assertStringContainsString('done_by', $tokensDdl);
        self::assertStringContainsString('CHECK', $tokensDdl);

        // Clés étrangères préservées : la cascade RGPD supprime toujours tout.
        $pdo->prepare('DELETE FROM submissions WHERE id = ?')->execute([$submissionId]);
        foreach (['tokens', 'submission_validator_data', 'workflow_step_closures'] as $table) {
            self::assertSame(0, (int) $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn(), 'CASCADE perdu sur ' . $table);
        }

        // Rejeu : idempotent.
        self::assertSame(51, apply_migration_v51_validator_actor_traceability($pdo, 51));
        self::assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM schema_version WHERE version = 51')->fetchColumn());
    }

    public function testBackfillsDelegatedTokenFromDelegateAuditAndToleratesOneSecondOffset(): void
    {
        $pdo = $this->legacyV50Pdo();
        $submissionId = 'sub-v51-delegated';
        $data = json_encode([
            'validations' => [
                // Validation écrite une seconde après tokens.done_at (deux
                // appels gmdate() distincts dans le chemin legacy).
                ['step_label' => 'Validation', 'email' => 'boite@test.invalid', 'done_by' => 'alice@test.invalid', 'action' => 'valider', 'date' => '2026-12-06 10:00:01'],
            ],
        ], JSON_THROW_ON_ERROR);
        $this->createFormStepSubmission($pdo, $submissionId, $data);
        $this->createToken($pdo, $submissionId, 'token-delegated', '2026-12-05 10:00:00');
        $pdo->prepare("UPDATE tokens SET invalidated_at = '2026-12-05 10:00:00' WHERE id = 'token-delegated'")->execute();
        $this->createToken($pdo, $submissionId, 'token-offset', '2026-12-06 10:00:00');

        // Délégation legacy : aucun JSON de validation, seul l'audit porte
        // l'identité authentifiée du délégateur.
        $pdo->prepare("INSERT INTO audit_log (id, action, target, detail, actor, created_at) VALUES ('audit-delegate', 'token_delegate', 'token:token-delegated', 'Token délégué', 'delegator@test.invalid', '2026-12-05 10:00:00')")->execute();

        self::assertSame(51, apply_migration_v51_validator_actor_traceability($pdo, 50));

        $delegated = $pdo->query("SELECT done_by, action FROM tokens WHERE id = 'token-delegated'")->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($delegated);
        self::assertSame('delegator@test.invalid', $delegated['done_by'], 'Acteur repris de audit_log(token_delegate).');
        self::assertSame('annule', $delegated['action']);

        $offset = $pdo->query("SELECT done_by, action FROM tokens WHERE id = 'token-offset'")->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($offset);
        self::assertSame('alice@test.invalid', $offset['done_by'], 'Écart d’une seconde toléré entre done_at et validations[].date.');
        self::assertSame('valider', $offset['action']);
    }

    public function testMigrationFailsWhenProcessedTokenHasNoReliableActor(): void
    {
        $pdo = $this->legacyV50Pdo();
        $this->createFormStepSubmission($pdo, 'sub-v51-incomplete', '{}');
        $this->createToken($pdo, 'sub-v51-incomplete', 'token-no-actor', '2026-12-01 08:00:00');
        // Seule piste : la boîte destinataire, explicitement refusée.
        $pdo->prepare("UPDATE tokens SET email = 'boite@test.invalid' WHERE id = 'token-no-actor'")->execute();

        try {
            apply_migration_v51_validator_actor_traceability($pdo, 50);
            self::fail('La migration doit échouer quand un token traité n\'a pas d\'acteur fiable.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('Migration v51 refusée', $exception->getMessage());
            self::assertStringContainsString('tokens traités sans acteur fiable', $exception->getMessage());
            self::assertStringContainsString('token-no-actor', $exception->getMessage());
        }

        self::assertSame(50, (int) $pdo->query('SELECT MAX(version) FROM schema_version')->fetchColumn());
        self::assertNull($this->column($this->tableInfo($pdo, 'tokens'), 'done_by'), 'Aucune ligne ne doit être modifiée avant le rapport d\'échec.');
        self::assertSame('2026-12-01 08:00:00', (string) $pdo->query("SELECT done_at FROM tokens WHERE id = 'token-no-actor'")->fetchColumn());
        self::assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM tokens')->fetchColumn());
    }

    public function testMigrationFailsWhenActorIsAmbiguous(): void
    {
        $pdo = $this->legacyV50Pdo();
        $submissionId = 'sub-v51-ambiguous';
        $validations = ['validations' => [
            ['email' => 'boite@test.invalid', 'done_by' => 'alice@test.invalid', 'action' => 'valider', 'date' => '2026-12-01 08:00:00'],
            ['email' => 'boite@test.invalid', 'done_by' => 'bruno@test.invalid', 'action' => 'valider', 'date' => '2026-12-01 08:00:00'],
        ]];
        $this->createFormStepSubmission($pdo, $submissionId, json_encode($validations, JSON_THROW_ON_ERROR));
        $this->createToken($pdo, $submissionId, 'token-ambiguous', '2026-12-01 08:00:00');

        try {
            apply_migration_v51_validator_actor_traceability($pdo, 50);
            self::fail('La migration doit échouer quand deux acteurs incompatibles existent.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('plusieurs acteurs incompatibles', $exception->getMessage());
            self::assertStringContainsString('token-ambiguous', $exception->getMessage());
        }

        self::assertSame(50, (int) $pdo->query('SELECT MAX(version) FROM schema_version')->fetchColumn());
    }

    public function testMigrationFailsWhenValidatorDataOrClosureHasNoActor(): void
    {
        $pdo = $this->legacyV50Pdo();
        $submissionId = 'sub-v51-svd-closure';
        $this->createFormStepSubmission($pdo, $submissionId, '{}');
        $this->createToken($pdo, $submissionId, 'token-active');
        $this->createValidatorData($pdo, $submissionId, 'svd-orphan', 'token-active', '2026-12-01 08:00:00');
        $this->createClosure($pdo, $submissionId, 'closure-orphan', 'token-active', null);

        try {
            apply_migration_v51_validator_actor_traceability($pdo, 50);
            self::fail('La migration doit échouer sans personne pour les données validator ni acteur de closure.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('données validator sans personne fiable', $exception->getMessage());
            self::assertStringContainsString('svd-orphan', $exception->getMessage());
            self::assertStringContainsString('clôtures globales sans acteur fiable', $exception->getMessage());
            self::assertStringContainsString('closure-orphan', $exception->getMessage());
        }

        self::assertSame(50, (int) $pdo->query('SELECT MAX(version) FROM schema_version')->fetchColumn());
        self::assertSame(0, (int) $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='tokens_v51'")->fetchColumn());
    }
}