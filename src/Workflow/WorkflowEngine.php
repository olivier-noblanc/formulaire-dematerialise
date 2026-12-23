<?php

declare(strict_types=1);

namespace App\Workflow;

use App\Enum\SubmissionStatus;
use App\Enum\ValidationAction;
use App\Forms\FieldService;
use App\Mail\MailService;
use App\Repository\FormRepository;
use App\Repository\SubmissionRepository;
use App\Repository\TokenRepository;
use App\Repository\WorkflowNotificationRepository;
use App\Settings\SettingsService;

/**
 * Moteur de workflow — tokens, steps, validation.
 *
 * Tout accès DB passe par les repositories injectés ($tokenRepository,
 * $formRepository, $submissionRepository) ou résolus via App.
 */
final readonly class WorkflowEngine
{
    public TokenRepository $tokenRepository;
    public FormRepository $formRepository;

    private TokenValidationHandler $validationHandler;
    private RecipientResolver $recipientResolver;

    public function __construct(
        private SettingsService $settingsService,
        private MailService $mailService,
        private FieldService $fieldService,
        private ConditionEvaluator $conditionEvaluator,
        private SubmissionRepository $submissionRepository,
        ?TokenRepository $tokenRepository = null,
        ?FormRepository $formRepository = null
    ) {
        $this->tokenRepository = $tokenRepository ?? \App\Core\App::getInstance()->get(TokenRepository::class);
        $this->formRepository = $formRepository ?? \App\Core\App::getInstance()->get(FormRepository::class);
        $this->recipientResolver = new RecipientResolver(
            $this->settingsService,
            $this->submissionRepository,
            $this->formRepository,
        );
        $advancer = new WorkflowAdvancer(
            $this->settingsService,
            $this->mailService,
            $this->fieldService,
            $this->conditionEvaluator,
            $this->recipientResolver,
            $this->submissionRepository,
            $this->tokenRepository,
            $this->formRepository,
        );
        $this->validationHandler = new TokenValidationHandler(
            $this->tokenRepository,
            $this->submissionRepository,
            $this->mailService,
            $advancer,
        );
    }

    /**
     * @return array{
     *   id: string,
     *   submission_id: string,
     *   step_id: string,
     *   email: string,
     *   token: string,
     *   sent_at: string,
     *   done_at: string|null,
     *   relance_at: string|null,
     *   expires_at: string|null,
     *   relance_count: int,
     *   invalidated_at: string|null,
     *   action: string|null,
     *   step_label: string,
     *   form_id: string,
     *   form_label: string,
     *   data: string,
     *   closed_at: string|null,
     *   status: string,
     *   submitted_by: string
     * }|null
     */
    public function getTokenWithContext(string $tokenValue): ?array
    {
        // CS-05 (audit 2026-07-26) : factorisé via fetchTokenByCondition()
        // pour éliminer la duplication SQL/PHPDoc avec getTokenByIdWithContext().
        return $this->fetchTokenByCondition('t.token = ?', [$tokenValue]);
    }

    /**
     * @return array{
     *   id: string,
     *   submission_id: string,
     *   step_id: string,
     *   email: string,
     *   token: string,
     *   sent_at: string,
     *   done_at: string|null,
     *   relance_at: string|null,
     *   expires_at: string|null,
     *   relance_count: int,
     *   invalidated_at: string|null,
     *   action: string|null,
     *   step_label: string,
     *   form_id: string,
     *   form_label: string,
     *   data: string,
     *   closed_at: string|null,
     *   status: string,
     *   submitted_by: string
     * }|null
     */
    public function getTokenByIdWithContext(string $tokenId): ?array
    {
        // CS-05 : factorisé via fetchTokenByCondition()
        return $this->fetchTokenByCondition('t.id = ?', [$tokenId]);
    }

    /**
     * Helper privé mutualisant la requête SQL + la PHPDoc shape pour
     * getTokenWithContext() et getTokenByIdWithContext(). Seul le WHERE
     * change entre les deux.
     *
     * @param list<string> $params
     * @return array{
     *   id: string,
     *   submission_id: string,
     *   step_id: string,
     *   email: string,
     *   token: string,
     *   sent_at: string,
     *   done_at: string|null,
     *   relance_at: string|null,
     *   expires_at: string|null,
     *   relance_count: int,
     *   invalidated_at: string|null,
     *   action: string|null,
     *   step_label: string,
     *   form_id: string,
     *   form_label: string,
     *   data: string,
     *   closed_at: string|null,
     *   status: string,
     *   submitted_by: string
     * }|null
     */
    private function fetchTokenByCondition(string $whereClause, mixed $params): ?array
    {
        return $this->tokenRepository->findTokenWithContextByCondition($whereClause, $params);
    }

    /**
     * @return list<array{
     *   step_id: string,
     *   step_label: string,
     *   ordre: int,
     *   actif: int,
     *   condition: string,
     *   collector_email: string,
     *   recipient_emails: string
     * }>
     */
    public function getWorkflowSteps(string $formId): array
    {
        return $this->formRepository->findWorkflowStepsForEngine($formId);
    }

    /**
     * @return array{
     *   id: string,
     *   form_id: string,
     *   data: string,
     *   submitted_by: string,
     *   submitted_at: string|null,
     *   closed_at: string|null,
     *   status: string,
     *   admin_comment: string,
     *   rgpd_consent: int|null,
     *   form_label: string
     * }|null
     */
    public function getSubmissionWithFormLabel(string $submissionId): ?array
    {
        return $this->submissionRepository->findWithFormLabelById($submissionId);
    }

    /**
     * Resolve a dynamic recipient string (e.g. {{owner}}, {{field_name}}).
     *
     * Délégué à RecipientResolver pour éliminer la duplication CPD.
     *
     * @param array<string, mixed> $formData
     * @phpstan-ignore shipmonk.deadMethod (used by tests only)
     */
    public function resolveDynamicRecipient(string $recipient, mixed $formData, ?string $submissionId = null): string
    {
        return $this->recipientResolver->resolve($recipient, $formData, $submissionId);
    }

    public function advanceWorkflow(string $submissionId): void
    {
        // Délégué à WorkflowAdvancer (extraction H-01, 2026-08-04)
        $advancer = new WorkflowAdvancer(
            $this->settingsService,
            $this->mailService,
            $this->fieldService,
            $this->conditionEvaluator,
            $this->recipientResolver,
            $this->submissionRepository,
            $this->tokenRepository,
            $this->formRepository,
        );
        $advancer->advance($submissionId);
    }

    /**
     * Valide ou refuse un token.
     * @param string $doneBy Email du user logged-on qui a cliqué (v10.0.2)
     * @return array{
     *   status: string,
     *   data?: array{
     *     id: string,
     *     submission_id: string,
     *     step_id: string,
     *     email: string,
     *     token: string,
     *     sent_at: string,
     *     done_at: string|null,
     *     relance_at: string|null,
     *     expires_at: string|null,
     *     relance_count: int,
     *     step_label: string,
     *     form_id: string,
     *     form_label: string,
     *     data: string,
     *     closed_at: string|null,
     *     status: string,
     *     submitted_by: string
     *   },
     *   message?: string
     * }
     */
    public function validateToken(string $token, string $action = ValidationAction::Valider->value, string $comment = '', string $doneBy = ''): array
    {
        return $this->validationHandler->validate(
            $token,
            $action,
            $comment,
            $doneBy,
            $this->advanceWorkflow(...),
            $this->getTokenWithContext(...),
        );
    }

    /** @return array{status: string, closure_id?: string} */
    public function validateStepGlobally(string $token, ?string $actor = null): array
    {
        return $this->validationHandler->validateStepGlobally($token, $actor);
    }

    public function hasActiveSubmissions(string $formId): int
    {
        return $this->submissionRepository->countActiveByFormAndStatus($formId, SubmissionStatus::EnCours->value);
    }

    public function hasActiveStepSubmissions(string $stepId): int
    {
        return $this->tokenRepository->countActiveByStepId($stepId, SubmissionStatus::EnCours->value);
    }

    /**
     * Ajoute un destinataire à une étape et, sur demande explicite, propage aux
     * demandes en cours (jetons manquants + outbox), en une seule transaction.
     *
     * @return array{created: int, skipped: int}
     */
    public function addStepRecipient(string $stepId, string $email, bool $applyToActiveSubmissions): array
    {
        return $this->stepRecipientSync()->addRecipient($stepId, $email, $applyToActiveSubmissions);
    }

    /**
     * Retire un destinataire d'une étape et, sur demande explicite, invalide ses
     * jetons encore en attente sur les demandes en cours.
     *
     * @return array{removed: bool, invalidated: int, dynamic: bool, step_id: string}
     */
    public function removeStepRecipient(string $recipientId, bool $invalidateActiveTokens): array
    {
        return $this->stepRecipientSync()->removeRecipient($recipientId, $invalidateActiveTokens);
    }

    /**
     * Collaborateur construit à la demande (même motif que WorkflowAdvancer /
     * RecipientResolver) : aucun enregistrement DI supplémentaire à maintenir
     * dans src/bootstrap.php et helpers.php.
     */
    private function stepRecipientSync(): StepRecipientSync
    {
        return new StepRecipientSync(
            $this->formRepository,
            $this->submissionRepository,
            $this->tokenRepository,
            \App\Core\App::getInstance()->get(WorkflowNotificationRepository::class),
            $this->recipientResolver,
            $this->conditionEvaluator,
            $this->fieldService,
            $this->settingsService,
            $this->mailService,
        );
    }
}
