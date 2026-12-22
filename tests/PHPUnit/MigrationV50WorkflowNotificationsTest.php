<?php
declare(strict_types=1);

namespace App\Tests;

use PDO;
use PHPUnit\Framework\TestCase;

/**
 * v50 — table d'outbox `workflow_notifications`.
 *
 * Contrat vérifié ici (base temporaire, aucun effet sur la base de test
 * partagée) :
 *  - la table et ses colonnes utiles existent, `idempotency_key` est UNIQUE et
 *    `status` est contraint aux 4 états du worker ;
 *  - une base héritée au niveau v49, sans la table, la reçoit en migrant ;
 *  - la migration est idempotente (rejouable sans perte) ;
 *  - la suppression d'une soumission emporte ses notifications (CASCADE).
 */
final class MigrationV50WorkflowNotificationsTest extends TestCase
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
        $path = tempnam(sys_get_temp_dir(), 'v50-contract-');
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

    private function createSubmission(PDO $pdo, string $submissionId): void
    {
        $pdo->prepare('INSERT INTO forms (id, slug, label, description, actif) VALUES (?, ?, ?, ?, 1)')
            ->execute(['form-' . $submissionId, 'slug-' . $submissionId, 'Formulaire test', '']);
        $pdo->prepare('INSERT INTO submissions (id, form_id, data, submitted_by, status) VALUES (?, ?, ?, ?, ?)')
            ->execute([$submissionId, 'form-' . $submissionId, '{}', 'agent@test.invalid', 'en_cours']);
    }

    private function insertNotification(PDO $pdo, string $id, string $submissionId, string $key, string $status = 'pending'): void
    {
        $pdo->prepare(
            'INSERT INTO workflow_notifications
             (id, submission_id, step_id, token_id, recipient_email, subject, body, idempotency_key, status, created_at)
             VALUES (?, ?, NULL, NULL, ?, ?, ?, ?, ?, ?)'
        )->execute([$id, $submissionId, 'agent@test.invalid', 'Sujet', '<p>Corps</p>', $key, $status, '2026-12-21 10:00:00']);
    }

    public function testMigratedDatabaseHasOutboxTableWithStatusCheckAndUniqueIdempotency(): void
    {
        $pdo = $this->migratedPdo();

        self::assertSame(\DBM_LATEST_SCHEMA_VERSION, (int) $pdo->query('SELECT MAX(version) FROM schema_version')->fetchColumn());

        $columns = $pdo->query('PRAGMA table_info(workflow_notifications)')->fetchAll(PDO::FETCH_ASSOC);
        self::assertNotSame([], $columns, 'La table workflow_notifications doit exister après migration.');
        $names = array_column($columns, 'name');
        foreach (['id', 'submission_id', 'step_id', 'token_id', 'recipient_email', 'subject', 'body', 'idempotency_key', 'status', 'attempts', 'created_at', 'sent_at', 'last_error', 'next_retry_at'] as $expected) {
            self::assertContains($expected, $names, 'Colonne manquante dans workflow_notifications : ' . $expected);
        }
        $columns = null;

        $this->createSubmission($pdo, 'sub-notif-1');
        $this->insertNotification($pdo, 'notif-1', 'sub-notif-1', 'workflow-refusal:sub-notif-1:t1');

        try {
            $this->insertNotification($pdo, 'notif-2', 'sub-notif-1', 'workflow-refusal:sub-notif-1:t1');
            self::fail('idempotency_key doit être UNIQUE : un doublon d\'intention ne doit pas être inséré deux fois.');
        } catch (\PDOException $exception) {
            self::assertStringContainsString('UNIQUE constraint failed', $exception->getMessage());
        }

        try {
            $this->insertNotification($pdo, 'notif-3', 'sub-notif-1', 'workflow-refusal:sub-notif-1:t3', 'bogus');
            self::fail('status doit être contraint à pending/running/sent/failed.');
        } catch (\PDOException $exception) {
            self::assertStringContainsString('CHECK constraint failed', $exception->getMessage());
        }
    }

    public function testLegacyDatabaseAtV49WithoutTheTableReceivesItAndMigrationIsIdempotent(): void
    {
        $pdo = $this->migratedPdo();
        // Simule une base héritée : niveau v49, table d'outbox absente.
        $pdo->exec('DROP TABLE workflow_notifications');
        $pdo->exec('DELETE FROM schema_version WHERE version = 50');

        $version = apply_migration_v50_workflow_notifications($pdo, 49);

        self::assertSame(50, $version);
        self::assertSame(
            1,
            (int) $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='workflow_notifications'")->fetchColumn(),
            'La migration doit créer la table d\'outbox sur une base héritée.'
        );
        self::assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM schema_version WHERE version = 50')->fetchColumn());

        $this->createSubmission($pdo, 'sub-notif-legacy');
        $this->insertNotification($pdo, 'notif-legacy', 'sub-notif-legacy', 'workflow-refusal:sub-notif-legacy:t1');

        // Rejeu : ni erreur, ni perte de la ligne existante.
        self::assertSame(50, apply_migration_v50_workflow_notifications($pdo, 50));
        self::assertSame(
            1,
            (int) $pdo->query("SELECT COUNT(*) FROM workflow_notifications WHERE id = 'notif-legacy'")->fetchColumn(),
            'Rejouer la migration ne doit pas vider l\'outbox.'
        );
        self::assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM schema_version WHERE version = 50')->fetchColumn());
    }

    public function testNotificationIsDeletedWithItsSubmission(): void
    {
        $pdo = $this->migratedPdo();
        $this->createSubmission($pdo, 'sub-notif-cascade');
        $this->insertNotification($pdo, 'notif-cascade', 'sub-notif-cascade', 'workflow-refusal:sub-notif-cascade:t1');

        $pdo->prepare('DELETE FROM submissions WHERE id = ?')->execute(['sub-notif-cascade']);

        self::assertSame(
            0,
            (int) $pdo->query("SELECT COUNT(*) FROM workflow_notifications WHERE id = 'notif-cascade'")->fetchColumn(),
            'ON DELETE CASCADE doit emporter les notifications d\'une soumission supprimée (RGPD).'
        );
    }
}