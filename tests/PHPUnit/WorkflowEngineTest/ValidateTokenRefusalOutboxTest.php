<?php
declare(strict_types=1);

namespace App\Tests\WorkflowEngineTest;

final class ValidateTokenRefusalOutboxTest extends Base
{
    public function testRefusalPersistsNotificationInOutboxWithoutDirectMail(): void
    {
        [$formId, $stepId] = $this->createTestForm();
        $subId = $this->createTestSubmission($formId);
        [, $token] = $this->createTestToken($subId, $stepId);

        $GLOBALS['_test_mails'] = [];
        $result = $this->workflow->validateToken($token, 'refuser', 'Motif test', 'validator@test.com');

        self::assertSame('ok', $result['status']);
        $stmt = $this->db->getPdo()->prepare('SELECT recipient_email, step_id, subject, body, idempotency_key, status FROM workflow_notifications WHERE submission_id = ?');
        $stmt->execute([$subId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        self::assertIsArray($row);
        self::assertSame('agent@test.com', $row['recipient_email']);
        self::assertSame($stepId, $row['step_id']);
        self::assertSame('Demande refusée — Test Form', $row['subject']);
        self::assertStringContainsString('Motif test', $row['body']);
        self::assertSame('pending', $row['status']);
        self::assertStringStartsWith('workflow-refusal:' . $subId . ':', $row['idempotency_key']);
        self::assertSame([], $GLOBALS['_test_mails']);
    }

    /**
     * Le refus est atomique : la notification est enfilée DANS la transaction
     * de validation. Si cette écriture échoue, tout le refus doit être annulé
     * (ni statut refusé, ni token consommé, ni notification partielle) et
     * l'erreur doit remonter — jamais être avalée (AGENTS.md #9).
     */
    public function testRefusalRollsBackWhenOutboxPersistFails(): void
    {
        [$formId, $stepId] = $this->createTestForm();
        $subId = $this->createTestSubmission($formId);
        [$tokenId, $token] = $this->createTestToken($subId, $stepId);

        $pdo = $this->db->getPdo();
        $pdo->exec('DROP TRIGGER IF EXISTS workflow_notifications_reject_insert');
        $pdo->exec("CREATE TRIGGER workflow_notifications_reject_insert BEFORE INSERT ON workflow_notifications BEGIN SELECT RAISE(ABORT, 'controlled outbox failure'); END");

        $failure = null;
        try {
            $this->workflow->validateToken($token, 'refuser', 'Motif test', 'validator@test.com');
        } catch (\Throwable $exception) {
            $failure = $exception;
        } finally {
            $pdo->exec('DROP TRIGGER IF EXISTS workflow_notifications_reject_insert');
        }

        self::assertInstanceOf(
            \PDOException::class,
            $failure,
            'Un échec de persistance de la notification doit remonter à l\'appelant, pas être avalé.'
        );
        self::assertStringContainsString('controlled outbox failure', $failure->getMessage());

        $submission = $pdo->prepare('SELECT status, closed_at, data FROM submissions WHERE id = ?');
        $submission->execute([$subId]);
        $submissionRow = $submission->fetch(\PDO::FETCH_ASSOC);
        $submission = null;
        self::assertIsArray($submissionRow);
        self::assertSame('en_cours', $submissionRow['status'], 'Le refus ne doit pas être acté si sa notification n\'a pas pu être persistée.');
        self::assertNull($submissionRow['closed_at']);
        $data = json_decode((string) $submissionRow['data'], true);
        self::assertIsArray($data);
        self::assertArrayNotHasKey('validations', $data, 'L\'entrée de validation ajoutée à data doit être annulée avec la transaction.');

        $tokenStmt = $pdo->prepare('SELECT done_at, invalidated_at FROM tokens WHERE id = ?');
        $tokenStmt->execute([$tokenId]);
        $tokenRow = $tokenStmt->fetch(\PDO::FETCH_ASSOC);
        $tokenStmt = null;
        self::assertIsArray($tokenRow);
        self::assertNull($tokenRow['done_at'], 'Le token ne doit pas rester consommé après le rollback.');
        self::assertNull($tokenRow['invalidated_at']);

        $count = $pdo->prepare('SELECT COUNT(*) FROM workflow_notifications WHERE submission_id = ?');
        $count->execute([$subId]);
        self::assertSame(0, (int) $count->fetchColumn(), 'Aucune notification ne doit subsister après le rollback.');
        $count = null;
    }
}
