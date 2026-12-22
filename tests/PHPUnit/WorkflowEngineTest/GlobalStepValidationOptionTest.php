<?php

declare(strict_types=1);

namespace App\Tests\WorkflowEngineTest;

use App\Enum\ValidationAction;

/**
 * v52 — autorisation serveur de la validation globale d'étape.
 *
 * Désactivée par défaut : un appel direct (même manuel, hors UI) doit être
 * refusé déterministiquement, sans aucune écriture. L'activation explicite du
 * formulaire est la seule façon d'autoriser l'action.
 */
final class GlobalStepValidationOptionTest extends Base
{
    public function testGlobalValidationIsRefusedWhenFormOptionIsDisabled(): void
    {
        [$formId, $stepId] = $this->createTestForm();
        $this->addRecipient($stepId, 'second-validator@test.com');
        $subId = $this->createTestSubmission($formId);
        [, $token] = $this->createTestToken($subId, $stepId);
        $this->createTestToken($subId, $stepId, 'second-validator@test.com');

        $result = $this->workflow->validateStepGlobally($token, 'validator@test.com');

        self::assertSame('global_disabled', $result['status']);
        self::assertArrayNotHasKey('closure_id', $result);

        $pdo = $this->db->getPdo();
        $closure = $pdo->prepare('SELECT COUNT(*) FROM workflow_step_closures WHERE submission_id = ? AND step_id = ?');
        $closure->execute([$subId, $stepId]);
        self::assertSame(0, (int) $closure->fetchColumn());
        $closure = null;

        $invalidated = $pdo->prepare('SELECT COUNT(*) FROM tokens WHERE submission_id = ? AND step_id = ? AND invalidated_at IS NOT NULL');
        $invalidated->execute([$subId, $stepId]);
        self::assertSame(0, (int) $invalidated->fetchColumn());
        $invalidated = null;

        $data = $this->submissionData($subId);
        self::assertSame([], $data['validations'] ?? []);
    }

    public function testGlobalValidationSucceedsWhenFormOptionIsEnabled(): void
    {
        [$formId, $stepId] = $this->createTestForm();
        $this->allowGlobalStepValidation($formId);
        $this->addRecipient($stepId, 'second-validator@test.com');
        $subId = $this->createTestSubmission($formId);
        [, $token] = $this->createTestToken($subId, $stepId);
        $this->createTestToken($subId, $stepId, 'second-validator@test.com');

        $result = $this->workflow->validateStepGlobally($token, 'validator@test.com');

        self::assertSame('ok', $result['status']);
        $data = $this->submissionData($subId);
        $event = end($data['validations']);
        self::assertIsArray($event);
        self::assertSame(ValidationAction::ValiderEtape->value, $event['action']);
        self::assertSame('validator@test.com', $event['done_by'] ?? null);
    }

    public function testDisablingTheOptionAfterActivationRefusesAgain(): void
    {
        [$formId, $stepId] = $this->createTestForm();
        $this->allowGlobalStepValidation($formId);
        $this->addRecipient($stepId, 'second-validator@test.com');
        $subId = $this->createTestSubmission($formId);
        [, $token] = $this->createTestToken($subId, $stepId);
        $this->createTestToken($subId, $stepId, 'second-validator@test.com');

        $this->allowGlobalStepValidation($formId, 0);

        self::assertSame('global_disabled', $this->workflow->validateStepGlobally($token, 'validator@test.com')['status']);
    }
}