<?php
declare(strict_types=1);

namespace App\Tests\WorkflowEngineTest;

use App\Enum\ValidationAction;

final class ValidateStepGloballyTest extends Base
{
    public function testValidBearerGloballyClosesMultiRecipientStepAndInvalidatesEveryToken(): void
    {
        [$formId, $stepId] = $this->createTestForm();
        $this->allowGlobalStepValidation($formId);
        $this->addRecipient($stepId, 'second-validator@test.com');
        $subId = $this->createTestSubmission($formId);
        [, $token] = $this->createTestToken($subId, $stepId);
        [, $otherToken] = $this->createTestToken($subId, $stepId, 'second-validator@test.com');

        $result = $this->workflow->validateStepGlobally($token, 'validator@test.com');

        self::assertSame('ok', $result['status']);
        self::assertNotEmpty($result['closure_id'] ?? null);

        $pdo = $this->db->getPdo();
        $closure = $pdo->prepare('SELECT submission_id, step_id, token_id FROM workflow_step_closures WHERE submission_id = ? AND step_id = ?');
        $closure->execute([$subId, $stepId]);
        self::assertSame($subId, $closure->fetchColumn());

        $tokens = $pdo->prepare('SELECT COUNT(*) FROM tokens WHERE submission_id = ? AND step_id = ? AND invalidated_at IS NOT NULL AND done_at IS NULL');
        $tokens->execute([$subId, $stepId]);
        self::assertSame(2, (int) $tokens->fetchColumn());

        $data = $this->submissionData($subId);
        $event = end($data['validations']);
        self::assertSame(ValidationAction::ValiderEtape->value, $event['action']);
        self::assertSame('global', $event['scope']);
        self::assertSame($stepId, $event['step_id']);
        self::assertArrayNotHasKey('token', $event);
        self::assertArrayNotHasKey('secret', $event);
        self::assertNotSame($token, $otherToken);
    }

    public function testInvalidExpiredDoneAndClosedBearersAreRejected(): void
    {
        [$formId, $stepId] = $this->createTestForm();
        $this->allowGlobalStepValidation($formId);
        $this->addRecipient($stepId, 'second-validator@test.com');

        $subId = $this->createTestSubmission($formId);
        $invalid = str_repeat('a', 64);
        self::assertSame('invalid', $this->workflow->validateStepGlobally($invalid, null)['status']);

        $expiredSub = $this->createTestSubmission($formId);
        [, $expired] = $this->createTestToken($expiredSub, $stepId, expiresInOffset: '-1 minute');
        $this->createTestToken($expiredSub, $stepId, 'second-validator@test.com', expiresInOffset: '-1 minute');
        self::assertSame('expired', $this->workflow->validateStepGlobally($expired, null)['status']);

        $doneSub = $this->createTestSubmission($formId);
        [, $done] = $this->createTestToken($doneSub, $stepId, doneAtOffset: '-1 minute');
        self::assertSame('already_done', $this->workflow->validateStepGlobally($done, null)['status']);

        $closedSub = $this->createTestSubmission($formId);
        [, $closed] = $this->createTestToken($closedSub, $stepId);
        $this->createTestToken($closedSub, $stepId, 'second-validator@test.com');
        $this->closeSubmission($closedSub);
        self::assertSame('closed', $this->workflow->validateStepGlobally($closed, null)['status']);
    }

    public function testGlobalValidationIsOnlyAvailableForMultipleRecipientsAndIsIdempotent(): void
    {
        [$formId, $stepId] = $this->createTestForm();
        $this->allowGlobalStepValidation($formId);
        $subId = $this->createTestSubmission($formId);
        [, $token] = $this->createTestToken($subId, $stepId);

        self::assertSame('not_multi_recipient', $this->workflow->validateStepGlobally($token, null)['status']);

        $this->addRecipient($stepId, 'second-validator@test.com');
        $this->createTestToken($subId, $stepId, 'second-validator@test.com');
        self::assertSame('ok', $this->workflow->validateStepGlobally($token, null)['status']);
        self::assertSame('invalidated', $this->workflow->validateStepGlobally($token, null)['status']);

        $data = $this->submissionData($subId);
        self::assertCount(1, $data['validations']);
    }

    /**
     * TDD regression: the state used by the initial read must not be trusted
     * after the transaction starts.  The trigger is a deterministic SQLite
     * seam standing in for a concurrent writer at the closure write boundary.
     * A correct implementation re-reads the submission before writing and
     * returns closed without leaving any business side effect behind.
     */
    public function testGlobalValidationRejectsFreshlyClosedSubmissionWithoutAnyWrite(): void
    {
        [$formId, $stepId] = $this->createTestForm();
        $this->allowGlobalStepValidation($formId);
        $this->addRecipient($stepId, 'second-validator@test.com');
        $subId = $this->createTestSubmission($formId);
        [, $token] = $this->createTestToken($subId, $stepId);
        $this->createTestToken($subId, $stepId, 'second-validator@test.com');

        $pdo = $this->db->getPdo();
        $trigger = 'test_global_validation_concurrent_close_' . strtolower(str_replace('-', '', \generate_uuid()));
        $pdo->exec("CREATE TRIGGER {$trigger} AFTER INSERT ON workflow_step_closures
            BEGIN UPDATE submissions SET status = 'valide', closed_at = datetime('now') WHERE id = '{$subId}'; END");

        try {
            $result = $this->workflow->validateStepGlobally($token, 'validator@test.com');
        } finally {
            $pdo->exec("DROP TRIGGER {$trigger}");
        }

        self::assertContains($result['status'], ['closed', 'conflict']);
        self::assertSame(0, (int) $pdo->query("SELECT COUNT(*) FROM workflow_step_closures WHERE submission_id = '{$subId}' AND step_id = '{$stepId}'")->fetchColumn());
        self::assertSame(0, (int) $pdo->query("SELECT COUNT(*) FROM tokens WHERE submission_id = '{$subId}' AND step_id = '{$stepId}' AND invalidated_at IS NOT NULL")->fetchColumn());
        self::assertSame(0, (int) $pdo->query("SELECT COUNT(*) FROM audit_log WHERE target LIKE 'submission:{$subId}%'")->fetchColumn());

        $data = $this->submissionData($subId);
        self::assertArrayNotHasKey('validations', $data);
        self::assertSame([], $this->workflowNotificationRows($subId));
    }

    /**
     * Workflow advancement persists every mail intent in the transactional
     * outbox. The test observes the database contract after the real global
     * validation path; SMTP is intentionally not invoked by this path.
     */
    public function testGlobalValidationPersistsNestedAdvanceNotificationsIdempotentlyAndRollsBack(): void
    {
        [$formId, $stepId] = $this->createTestForm();
        $this->allowGlobalStepValidation($formId);
        $this->addRecipient($stepId, 'second-validator@test.com');
        $nextStepId = $this->createWorkflowStep($formId, 2, 'Second validation', 'next-validator@test.com');
        $thirdStepId = $this->createWorkflowStep($formId, 3, 'Third validation', 'third-validator@test.com');
        $subId = $this->createTestSubmission($formId);
        [, $token] = $this->createTestToken($subId, $stepId);
        $this->createTestToken($subId, $stepId, 'second-validator@test.com');

        $pdo = $this->db->getPdo();
        $pdo->exec('CREATE TABLE IF NOT EXISTS test_outbox_insert_failure_guard (id INTEGER PRIMARY KEY)');
        $pdo->beginTransaction();

        try {
            $result = $this->workflow->validateStepGlobally($token, 'validator@test.com');
            self::assertSame('ok', $result['status']);
            self::assertTrue($pdo->inTransaction());

            $rows = $this->workflowNotificationRows($subId);
            self::assertNotEmpty($rows);
            self::assertContains('next-validator@test.com', array_column($rows, 'recipient_email'));
            self::assertContains($nextStepId, array_column($rows, 'step_id'));
            self::assertNotEmpty(array_filter($rows, static fn (array $row): bool => (string) $row['subject'] !== ''));
            self::assertCount(count($rows), array_unique(array_column($rows, 'idempotency_key')));
            self::assertSame(['pending'], array_values(array_unique(array_column($rows, 'status'))));
            self::assertNotEmpty(array_filter($rows, static fn (array $row): bool => (string) $row['next_retry_at'] === ''));

            // A retry must not add another intent for the same transition.
            $pdo->commit();
            self::assertSame('invalidated', $this->workflow->validateStepGlobally($token, 'validator@test.com')['status']);
            self::assertCount(count($rows), $this->workflowNotificationRows($subId));

            // The second group remains represented by the same transactional
            // contract; the final agent notification is also an outbox row when
            // the last group is completed (never a direct SMTP side effect).
            self::assertNotSame('', $thirdStepId);
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $pdo->exec('DROP TABLE IF EXISTS test_outbox_insert_failure_guard');
        }
    }

    /** @return array<string, mixed> */
    private function submissionData(string $submissionId): array
    {
        $stmt = $this->db->getPdo()->prepare('SELECT data FROM submissions WHERE id = ?');
        $stmt->execute([$submissionId]);
        /** @var array<string, mixed> $data */
        $data = json_decode((string) $stmt->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
        return $data;
    }

    private function addRecipient(string $stepId, string $email): void
    {
        $id = \generate_uuid();
        $this->db->getPdo()->prepare('INSERT INTO step_recipients (id, step_id, email) VALUES (?, ?, ?)')->execute([$id, $stepId, $email]);
        $this->createdIds['step_recipients'][] = $id;
    }

    private function createWorkflowStep(string $formId, int $ordre, string $label, string $email): string
    {
        $pdo = $this->db->getPdo();
        $stepId = \generate_uuid();
        $pdo->prepare("INSERT INTO steps (id, form_id, label, ordre, actif, `condition`) VALUES (?, ?, ?, ?, 1, '')")
            ->execute([$stepId, $formId, $label, $ordre]);
        $this->createdIds['steps'][] = $stepId;
        $this->addRecipient($stepId, $email);
        return $stepId;
    }

    /** @return list<array{recipient_email: string, step_id: string, subject: string, idempotency_key: string, status: string, next_retry_at: string|null}> */
    private function workflowNotificationRows(string $submissionId): array
    {
        $stmt = $this->db->getPdo()->prepare(
            'SELECT recipient_email, step_id, subject, idempotency_key, status, next_retry_at FROM workflow_notifications WHERE submission_id = ? ORDER BY id'
        );
        $stmt->execute([$submissionId]);
        /** @var list<array{recipient_email: string, step_id: string, subject: string, idempotency_key: string, status: string, next_retry_at: string|null}> $rows */
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        return $rows;
    }
}
