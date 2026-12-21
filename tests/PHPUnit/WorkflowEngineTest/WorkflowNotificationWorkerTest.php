<?php
declare(strict_types=1);

namespace App\Tests\WorkflowEngineTest;

use App\Mail\MailService;
use App\Repository\MailRepository;
use App\Repository\SettingsRepository;
use App\Repository\WorkflowNotificationRepository;
use App\Settings\SettingsService;
use App\Workflow\WorkflowNotificationWorker;

/**
 * WorkflowNotificationWorker::run() — l'outbox `workflow_notifications` n'est
 * émise que par ce worker : `validateToken(..., 'refuser')` se contente de
 * persister l'intention (`pending`), aucun mail ne part à ce moment-là.
 *
 * Le chemin `sent` (SMTP joignable) n'est pas couvert ici : la suite PHPUnit
 * n'embarque pas de faux serveur SMTP (cf. MailOutboxReplayTest, même
 * contrainte). Ce qui est vérifié est le contrat du worker quand l'émission
 * échoue : nouvelle tentative avec backoff, puis échec définitif au plafond de
 * MAX_ATTEMPTS (5), et respect de `next_retry_at`.
 */
final class WorkflowNotificationWorkerTest extends Base
{
    private WorkflowNotificationRepository $notifications;
    private SettingsService $settings;

    /** @var array<string, string> */
    private array $savedSettings = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->notifications = new WorkflowNotificationRepository($this->db);
        $this->settings = new SettingsService(new SettingsRepository($this->db));
        foreach (['smtp_host', 'smtp_from'] as $key) {
            $this->savedSettings[$key] = $this->settings->get($key, '');
        }
        // SMTP non configuré : transmit() retourne 'blocked' sans aucun contact
        // réseau — l'échec reste réessayable, mais déterministe et hors ligne.
        $this->settings->set('smtp_host', '', 'test');
        $this->settings->set('smtp_from', '', 'test');
    }

    protected function tearDown(): void
    {
        foreach ($this->savedSettings as $key => $value) {
            $this->settings->set($key, $value, 'test');
        }
        parent::tearDown();
    }

    public function testRunClaimsPendingNotificationAndSchedulesRetryWhenSmtpIsUnavailable(): void
    {
        $id = $this->enqueue();

        $stats = $this->worker()->run(1);

        self::assertSame(1, $stats['processed']);
        self::assertSame(1, $stats['retry']);
        self::assertSame(0, $stats['sent']);
        self::assertSame(0, $stats['failed']);

        $row = $this->fetch($id);
        self::assertSame('pending', $row['status'], 'Un échec SMTP ne doit pas perdre la notification : elle reste pending pour un nouveau passage.');
        self::assertSame(1, $row['attempts'], 'La revendication doit avoir consommé une tentative.');
        self::assertSame('Aucun hôte SMTP configuré', $row['last_error']);
        self::assertNotNull($row['next_retry_at'], 'Le worker doit planifier le prochain essai (backoff), pas boucler immédiatement.');
        self::assertNull($row['sent_at']);
    }

    public function testRunMarksNotificationFailedOnceMaxAttemptsIsReached(): void
    {
        // 4 tentatives déjà consommées : la revendication porte à 5 = plafond.
        $id = $this->enqueue('pending', 4);

        $stats = $this->worker()->run(1);

        self::assertSame(1, $stats['failed']);
        self::assertSame(0, $stats['retry']);

        $row = $this->fetch($id);
        self::assertSame('failed', $row['status'], 'Au plafond de tentatives, la notification est abandonnée (failed), jamais rejouée indéfiniment.');
        self::assertSame(5, $row['attempts']);
        self::assertNull($row['next_retry_at'], 'Une notification failed ne doit plus être reprogrammée.');
        self::assertNull($row['sent_at']);
    }

    public function testRunLeavesNotificationUntouchedWhileRetryDateIsInTheFuture(): void
    {
        $id = $this->enqueue('pending', 1, gmdate('Y-m-d H:i:s', time() + 3600));

        $this->worker()->run(1);

        $row = $this->fetch($id);
        self::assertSame(1, $row['attempts'], 'Une notification non due (next_retry_at futur) ne doit pas être revendiquée.');
        self::assertSame('pending', $row['status']);
    }

    private function worker(): WorkflowNotificationWorker
    {
        return new WorkflowNotificationWorker(
            $this->notifications,
            new MailService(new MailRepository($this->db), $this->settings),
        );
    }

    /**
     * Enfile une notification pending. `created_at` est antidaté pour que la
     * ligne soit la plus ancienne revendicable, même si un test précédent a
     * laissé une ligne en attente dans la base de test partagée.
     */
    private function enqueue(string $status = 'pending', int $attempts = 0, ?string $nextRetryAt = null): string
    {
        [$formId, $stepId] = $this->createTestForm();
        $submissionId = $this->createTestSubmission($formId);
        $id = \generate_uuid();
        $this->db->getPdo()->prepare(
            'INSERT INTO workflow_notifications
             (id, submission_id, step_id, recipient_email, subject, body, idempotency_key, status, attempts, created_at, next_retry_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $id,
            $submissionId,
            $stepId,
            'agent@test.com',
            'Demande refusée — Test Mutant Form',
            '<p>Motif détaillé</p>',
            'workflow-refusal:' . $submissionId . ':' . $id,
            $status,
            $attempts,
            '2000-01-01 00:00:00',
            $nextRetryAt,
        ]);
        return $id;
    }

    /**
     * @return array{status: string, attempts: int, last_error: string|null, next_retry_at: string|null, sent_at: string|null}
     */
    private function fetch(string $id): array
    {
        $stmt = $this->db->getPdo()->prepare(
            'SELECT status, attempts, last_error, next_retry_at, sent_at FROM workflow_notifications WHERE id = ?'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        $stmt = null; // SQLite : libère le verrou de lecture (piège SQLITE_LOCKED, AGENTS.md)
        self::assertIsArray($row, 'La notification ' . $id . ' doit exister dans workflow_notifications.');
        return [
            'status' => (string) $row['status'],
            'attempts' => (int) $row['attempts'],
            'last_error' => $row['last_error'] === null ? null : (string) $row['last_error'],
            'next_retry_at' => $row['next_retry_at'] === null ? null : (string) $row['next_retry_at'],
            'sent_at' => $row['sent_at'] === null ? null : (string) $row['sent_at'],
        ];
    }
}