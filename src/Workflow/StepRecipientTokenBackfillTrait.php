<?php

declare(strict_types=1);

namespace App\Workflow;

use App\Enum\SubmissionStatus;

/**
 * Création des jetons manquants lors de l'ajout d'un destinataire à une étape.
 *
 * Extrait de StepRecipientSync (limite projet 350 lignes, même motif que
 * WorkflowTokenCreationTrait). Les dépendances ($formRepository,
 * $submissionRepository, $tokenRepository, $recipientResolver,
 * $conditionEvaluator, $fieldService, $mailService) sont fournies par la
 * classe qui utilise ce trait.
 */
trait StepRecipientTokenBackfillTrait
{
    /**
     * Émet les jetons manquants du destinataire sur les demandes en cours.
     *
     * @return array{created: int, skipped: int}
     */
    private function backfillTokens(string $stepId, string $recipient): array
    {
        $step = $this->formRepository->findStepContext($stepId);
        if ($step === null || (int) $step['actif'] !== 1) {
            // Étape absente ou inactive : le moteur n'y crée aucun jeton, on ne
            // crée donc pas non plus de lien que personne ne pourrait valider.
            return ['created' => 0, 'skipped' => 0];
        }
        $submissionIds = $this->submissionRepository->findActiveIdsByForm(
            $step['form_id'],
            SubmissionStatus::EnCours->value
        );
        if ($submissionIds === []) {
            return ['created' => 0, 'skipped' => 0];
        }

        $steps = $this->orderedSteps($step['form_id']);
        $now = gmdate('Y-m-d H:i:s');
        $expiresAt = $this->expiresAt();
        $created = 0;
        $skipped = 0;

        foreach ($submissionIds as $submissionId) {
            $submission = $this->submissionRepository->findWithFormLabelById($submissionId);
            if ($submission === null
                || $submission['closed_at'] !== null
                || $submission['status'] !== SubmissionStatus::EnCours->value
            ) {
                $skipped++;
                continue;
            }
            $formData = json_decode($submission['data'], true);
            if (!is_array($formData)) {
                $formData = [];
            }
            // Destinataire dynamique : résolu demande par demande, avec le même
            // résolveur que le moteur (résultat déterministe et rejouable).
            $resolved = $this->recipientResolver->resolve($recipient, $formData, $submissionId);
            if (filter_var($resolved, FILTER_VALIDATE_EMAIL) === false) {
                $skipped++;
                continue;
            }
            $state = $this->tokenRepository->findStepEmailTokenState($submissionId, $stepId, $resolved);
            if ($state['active'] > 0 || $state['done'] > 0) {
                // Jeton déjà en attente, ou validation déjà effectuée : ne rien dupliquer.
                $skipped++;
                continue;
            }
            if (!$this->stepAcceptsNewToken($submissionId, $step, $steps)) {
                $skipped++;
                continue;
            }

            $token = \generate_token();
            $tokenRowId = \generate_uuid();
            try {
                $this->tokenRepository->insertToken(
                    $tokenRowId,
                    $submissionId,
                    $stepId,
                    $resolved,
                    $token,
                    $now,
                    $expiresAt
                );
            } catch (\PDOException $e) {
                if ($e->getCode() === '23000') {
                    // Index unique partiel : un jeton actif vient d'être créé par
                    // une requête concurrente — rien à faire, pas de doublon.
                    $skipped++;
                    continue;
                }
                throw $e;
            }

            $subject = '[Action requise] ' . ($submission['form_label'] ?? '') . ' — ' . $step['label'];
            $body = $this->mailService->buildValidationEmail($submission, $step['label'], $token);
            $this->tokenRepository->enqueueWorkflowNotification(
                \generate_uuid(),
                $submissionId,
                $stepId,
                $tokenRowId,
                $resolved,
                $subject,
                $body,
                'workflow-step-sync:' . $tokenRowId,
                $now
            );
            $created++;
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * Un nouveau jeton peut-il être émis sur cette étape pour cette demande ?
     *
     * Aligné sur `WorkflowAdvancer`, sans le dupliquer :
     *  - étape clôturée globalement → jamais ;
     *  - étape déjà démarrée (jeton existant non invalidé) → oui, sans
     *    réévaluer la condition (le moteur ne le fait pas non plus) ;
     *  - étape non démarrée → seulement si elle appartient au groupe d'ordre
     *    courant ET que sa condition est vraie : sinon on enverrait un lien
     *    avant l'heure, ou un lien pour une étape qui ne s'exécutera pas.
     *
     * @param array{id: string, form_id: string, label: string, ordre: int, actif: int, condition: string} $step
     * @param list<array{step_id: string, step_label: string, ordre: int, actif: int, condition: string, collector_email: string, recipient_emails: string}> $steps
     */
    private function stepAcceptsNewToken(string $submissionId, array $step, array $steps): bool
    {
        $closedStepIds = [];
        foreach ($this->tokenRepository->findGloballyClosedSteps($submissionId) as $closure) {
            $closedStepIds[] = $closure['step_id'];
        }
        if (in_array($step['id'], $closedStepIds, true)) {
            return false;
        }
        $tokens = [];
        foreach ($this->tokenRepository->findStepIdsAndDonesBySubmission($submissionId) as $token) {
            $tokens[] = ['step_id' => $token['step_id'], 'done_at' => $token['done_at']];
        }
        if (in_array($step['id'], array_column($tokens, 'step_id'), true)) {
            return true;
        }
        $currentOrder = $this->currentGroupOrder($steps, $tokens, $closedStepIds);
        if ($currentOrder === null || $currentOrder !== (int) $step['ordre']) {
            return false;
        }
        return $this->conditionEvaluator->evaluate($step['condition'], $this->validatorData($submissionId));
    }

    /**
     * Ordre du groupe d'étapes actuellement en cours pour une demande, ou null
     * si toutes les étapes sont démarrées et validées (même règle que la boucle
     * d'avancement du moteur).
     *
     * @param list<array{step_id: string, step_label: string, ordre: int, actif: int, condition: string, collector_email: string, recipient_emails: string}> $steps
     * @param list<array{step_id: string, done_at: string|null}> $tokens
     * @param list<string> $closedStepIds
     */
    private function currentGroupOrder(array $steps, array $tokens, array $closedStepIds): ?int
    {
        $stepIdsByOrder = [];
        foreach ($steps as $step) {
            $stepIdsByOrder[(int) $step['ordre']][] = $step['step_id'];
        }
        $tokensByStep = [];
        foreach ($tokens as $token) {
            $tokensByStep[$token['step_id']][] = $token['done_at'];
        }
        foreach ($stepIdsByOrder as $ordre => $stepIds) {
            $started = 0;
            foreach ($stepIds as $stepId) {
                if (isset($tokensByStep[$stepId]) || in_array($stepId, $closedStepIds, true)) {
                    $started++;
                }
            }
            if ($started !== count($stepIds)) {
                return $ordre;
            }
            foreach ($stepIds as $stepId) {
                if (in_array($stepId, $closedStepIds, true)) {
                    continue;
                }
                $dones = $tokensByStep[$stepId] ?? [];
                if (!array_all($dones, fn(mixed $done): bool => $done !== null)) {
                    return $ordre;
                }
            }
        }
        return null;
    }

    /**
     * Étapes actives du formulaire, triées par ordre d'exécution (même source
     * que le moteur : `findWorkflowStepsForEngine`).
     *
     * @return list<array{step_id: string, step_label: string, ordre: int, actif: int, condition: string, collector_email: string, recipient_emails: string}>
     */
    private function orderedSteps(string $formId): array
    {
        // `findWorkflowStepsForEngine` trie déjà par `ordre` puis `id`.
        return $this->formRepository->findWorkflowStepsForEngine($formId);
    }

    /** @return array<string, string> */
    private function validatorData(string $submissionId): array
    {
        $result = [];
        foreach ($this->fieldService->getValidatorData($submissionId) as $row) {
            $result[$row['field_name'] ?? ''] = $row['value'] ?? '';
        }
        return $result;
    }
}