<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\App;
use App\Core\Database;
use App\Repository\WorkflowNotificationRepository;
use PHPUnit\Framework\TestCase;

final class WorkflowNotificationRepositoryTest extends TestCase
{
    private Database $db;
    /** @var list<string> */
    private array $ids = [];
    private ?string $formId = null;
    private ?string $submissionId = null;

    protected function setUp(): void
    {
        $this->db = App::getInstance()->get(Database::class);
    }

    protected function tearDown(): void
    {
        $pdo = $this->db->getPdo();
        if ($pdo->inTransaction()) $pdo->rollBack();
        foreach ($this->ids as $id) {
            $pdo->prepare('DELETE FROM workflow_notifications WHERE id = ?')->execute([$id]);
        }
        if ($this->submissionId !== null) $pdo->prepare('DELETE FROM submissions WHERE id = ?')->execute([$this->submissionId]);
        if ($this->formId !== null) $pdo->prepare('DELETE FROM forms WHERE id = ?')->execute([$this->formId]);
    }

    public function testClaimAndFinalizePendingNotificationAsSent(): void
    {
        $id = $this->insertNotification();
        $repository = new WorkflowNotificationRepository($this->db);

        $claimed = $repository->claim(
            '2026-12-21 10:00:00',
            '2026-12-21 10:15:00',
            20,
            5
        );

        self::assertCount(1, $claimed);
        self::assertSame($id, $claimed[0]['id']);
        self::assertSame(1, $claimed[0]['attempts']);

        self::assertTrue($repository->finalize(
            $id,
            'running',
            'sent',
            '2026-12-21 10:01:00',
            null,
            null
        ));

        $row = $this->db->getPdo()->prepare('SELECT status, attempts, sent_at, next_retry_at FROM workflow_notifications WHERE id = ?');
        $row->execute([$id]);
        $result = $row->fetch(\PDO::FETCH_ASSOC);
        self::assertSame('sent', $result['status']);
        self::assertSame(1, (int) $result['attempts']);
        self::assertSame('2026-12-21 10:01:00', $result['sent_at']);
        self::assertNull($result['next_retry_at']);
    }

    public function testRetryableFailureReturnsPendingWithRetryDateAndEventuallyFailed(): void
    {
        $id = $this->insertNotification();
        $repository = new WorkflowNotificationRepository($this->db);
        $claimed = $repository->claim('2026-12-21 11:00:00', '2026-12-21 11:15:00', 1, 5);
        self::assertCount(1, $claimed);

        self::assertTrue($repository->finalize(
            $id,
            'running',
            'pending',
            '2026-12-21 11:01:00',
            'SMTP unavailable',
            '2026-12-21 11:16:00'
        ));

        $row = $this->db->getPdo()->prepare('SELECT status, next_retry_at, last_error FROM workflow_notifications WHERE id = ?');
        $row->execute([$id]);
        $retry = $row->fetch(\PDO::FETCH_ASSOC);
        self::assertSame('pending', $retry['status']);
        self::assertSame('2026-12-21 11:16:00', $retry['next_retry_at']);
        self::assertSame('SMTP unavailable', $retry['last_error']);

        $this->db->getPdo()->prepare("UPDATE workflow_notifications SET attempts = 5, next_retry_at = '2026-12-21 11:00:00', status = 'running' WHERE id = ?")->execute([$id]);
        self::assertTrue($repository->finalize(
            $id,
            'running',
            'failed',
            '2026-12-21 11:17:00',
            'SMTP unavailable',
            null
        ));
        $status = $this->db->getPdo()->prepare('SELECT status, next_retry_at FROM workflow_notifications WHERE id = ?');
        $status->execute([$id]);
        $terminal = $status->fetch(\PDO::FETCH_ASSOC);
        self::assertSame('failed', $terminal['status']);
        self::assertNull($terminal['next_retry_at']);
    }

    public function testIdempotentWorkflowInsertKeepsOneIntent(): void
    {
        $repository = new \App\Repository\TokenRepository($this->db);
        $this->createSubmission();
        $pdo = $this->db->getPdo();
        self::assertTrue($repository->enqueueWorkflowNotification(
            \generate_uuid(), $this->submissionId, null, null, 'a@example.test', 'Subject', '<p>Body</p>', 'same-key', '2026-12-21 12:00:00'
        ));
        self::assertTrue($repository->enqueueWorkflowNotification(
            \generate_uuid(), $this->submissionId, null, null, 'a@example.test', 'Subject', '<p>Body</p>', 'same-key', '2026-12-21 12:00:00'
        ));
        self::assertSame(1, (int) $pdo->query("SELECT COUNT(*) FROM workflow_notifications WHERE idempotency_key = 'same-key'")->fetchColumn());
    }

    private function insertNotification(): string
    {
        $id = \generate_uuid();
        $this->ids[] = $id;
        $this->createSubmission();
        $this->db->getPdo()->prepare(
            "INSERT INTO workflow_notifications (id, submission_id, recipient_email, subject, body, idempotency_key, status, attempts, created_at) VALUES (?, ?, ?, ?, ?, ?, 'pending', 0, ?)"
        )->execute([$id, $this->submissionId, 'recipient@example.test', 'Subject', '<p>Body</p>', 'key-' . $id, '2026-12-21 09:00:00']);
        return $id;
    }

    private function createSubmission(): void
    {
        if ($this->submissionId !== null) return;
        $pdo = $this->db->getPdo();
        $this->formId = \generate_uuid();
        $this->submissionId = \generate_uuid();
        $pdo->prepare("INSERT INTO forms (id, slug, label, description, actif, created_at) VALUES (?, ?, 'Test', '', 1, datetime('now'))")
            ->execute([$this->formId, 'workflow-notification-' . $this->formId]);
        $pdo->prepare("INSERT INTO submissions (id, form_id, data, submitted_by, status, submitted_at) VALUES (?, ?, '{}', 'agent@example.test', 'en_cours', datetime('now'))")
            ->execute([$this->submissionId, $this->formId]);
    }
}
