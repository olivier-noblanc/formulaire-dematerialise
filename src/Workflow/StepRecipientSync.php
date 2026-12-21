<?php

declare(strict_types=1);

namespace App\Workflow;

use App\Contract\MailInterface;
use App\Enum\SubmissionStatus;
use App\Forms\FieldService;
use App\Repository\FormRepository;
use App\Repository\SubmissionRepository;
use App\Repository\TokenRepository;
use App\Repository\WorkflowNotificationRepository;
use App\Settings\SettingsService;
use App\Validation\RecipientAddress;

/**
 * Propagation d'une modification de destinataire d'étape aux demandes en cours.
 *
 * Deux opérations, toutes deux **explicites** côté interface admin :
 *  - `addRecipient()` : crée le destinataire, puis — sur demande — émet les
 *    jetons manquants sur les demandes `en_cours` du formulaire ;
 *  - `removeRecipient()` : supprime le destinataire, puis — sur demande —
 *    invalide ses jetons encore en attente sur ces mêmes demandes.
 *
 * Garanties :
 *  - aucune écriture hors transaction (destinataire + jetons + outbox ensemble) ;
 *  - aucun envoi SMTP : les notifications sont déposées dans
 *    `workflow_notifications` (outbox) et émises par `WorkflowNotificationWorker` ;
 *  - historicité préservée : les jetons déjà validés (`done_at`) et les demandes
 *    clôturées ne sont jamais modifiés ;
 *  - comportement déterministe pour les destinataires dynamiques et les
 *    conditions : la résolution (`RecipientResolver`) et l'évaluation
 *    (`ConditionEvaluator`) sont exactement celles de `WorkflowAdvancer` ;
 *  - idempotence : un jeton déjà en attente ou déjà validé pour le triplet
 *    (demande, étape, destinataire) n'est jamais dupliqué, et l'index unique
 *    partiel `idx_tokens_active_per_step_email` reste le dernier rempart.
 *
 * La mécanique d'émission des jetons manquants vit dans
 * StepRecipientTokenBackfillTrait (limite projet 350 lignes).
 */
final readonly class StepRecipientSync
{
    use StepRecipientTokenBackfillTrait;

    public function __construct(
        private FormRepository $formRepository,
        private SubmissionRepository $submissionRepository,
        private TokenRepository $tokenRepository,
        private WorkflowNotificationRepository $workflowNotifications,
        private RecipientResolver $recipientResolver,
        private ConditionEvaluator $conditionEvaluator,
        private FieldService $fieldService,
        private SettingsService $settingsService,
        private MailInterface $mailService,
    ) {}

    /**
     * Ajoute un destinataire à une étape, avec propagation optionnelle.
     *
     * @return array{created: int, skipped: int}
     */
    public function addRecipient(string $stepId, string $email, bool $applyToActiveSubmissions): array
    {
        $ownsTransaction = !$this->tokenRepository->inTransaction();
        if ($ownsTransaction) {
            $this->tokenRepository->beginImmediateTransaction();
        }
        try {
            $this->formRepository->createRecipient($stepId, $email);
            $result = $applyToActiveSubmissions
                ? $this->backfillTokens($stepId, $email)
                : ['created' => 0, 'skipped' => 0];
            if ($ownsTransaction) {
                $this->tokenRepository->commit();
            }
            return $result;
        } catch (\Throwable $e) {
            if ($ownsTransaction && $this->tokenRepository->inTransaction()) {
                $this->tokenRepository->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Retire un destinataire, avec invalidation optionnelle de ses jetons en
     * attente sur les demandes en cours.
     *
     * `dynamic` signale que le destinataire est une référence `{{champ}}` :
     * l'invalidation par adresse est alors impossible (le jeton porte l'adresse
     * résolue, pas le modèle) et aucune écriture de jeton n'est faite — l'admin
     * en est informé.
     *
     * @return array{removed: bool, invalidated: int, dynamic: bool, step_id: string}
     */
    public function removeRecipient(string $recipientId, bool $invalidateActiveTokens): array
    {
        $recipient = $this->formRepository->findRecipientById($recipientId);
        if ($recipient === null) {
            return ['removed' => false, 'invalidated' => 0, 'dynamic' => false, 'step_id' => ''];
        }
        $stepId = $recipient['step_id'];
        $dynamic = RecipientAddress::isDynamic($recipient['email']);

        $ownsTransaction = !$this->tokenRepository->inTransaction();
        if ($ownsTransaction) {
            $this->tokenRepository->beginImmediateTransaction();
        }
        try {
            $this->formRepository->deleteRecipient($recipientId);
            $invalidated = 0;
            if ($invalidateActiveTokens && !$dynamic) {
                $invalidated = $this->invalidatePendingTokens($stepId, $recipient['email']);
            }
            if ($ownsTransaction) {
                $this->tokenRepository->commit();
            }
            return [
                'removed' => true,
                'invalidated' => $invalidated,
                'dynamic' => $dynamic,
                'step_id' => $stepId,
            ];
        } catch (\Throwable $e) {
            if ($ownsTransaction && $this->tokenRepository->inTransaction()) {
                $this->tokenRepository->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Invalide les jetons en attente du destinataire sur les demandes en cours
     * du formulaire, et annule les notifications encore en file de ces jetons.
     */
    private function invalidatePendingTokens(string $stepId, string $email): int
    {
        $step = $this->formRepository->findStepContext($stepId);
        if ($step === null) {
            return 0;
        }
        $tokenIds = $this->tokenRepository->findInvalidatableTokenIds(
            $step['form_id'],
            $stepId,
            $email,
            SubmissionStatus::EnCours->value
        );
        if ($tokenIds === []) {
            return 0;
        }
        $invalidated = $this->tokenRepository->invalidateTokensByIds($tokenIds, gmdate('Y-m-d H:i:s'));
        $this->workflowNotifications->cancelPendingForTokenIds(
            $tokenIds,
            'Destinataire retiré de l\'étape : jeton invalidé, lien non envoyé.'
        );
        return $invalidated;
    }

    private function expiresAt(): string
    {
        $expireDays = (int) $this->settingsService->get('token_expire_days', '30');
        // Contrat stocké en UTC (comme WorkflowAdvancer) : indépendant du fuseau IIS.
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->modify("+{$expireDays} days")
            ->format('Y-m-d H:i:s');
    }
}