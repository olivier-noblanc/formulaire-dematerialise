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

        $groups = $this->groupsByOrder($step['form_id']);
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
            if (!$this->stepAcceptsNewToken($submissionId, $step, $groups)) {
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
     * @param array<int, list<array{step_id: string, step_label: string, ordre: int, actif: int, condition: string, recipient_emails: string}>> $groups
     */
    private function stepAcceptsNewToken(string $submissionId, array $step, array $groups): bool
    {
        $closedStepIds = [];
        foreach ($this->tokenRepository->findGloballyClosedSteps($submissionId) as $closure) {
            $closedStepIds[] = $closure['step_id'];
        }
        if (in_array($step['id'], $closedStepIds, true)) {
            return false;
        }
        $tokensByStep = [];
        foreach ($this->tokenRepository->findStepIdsAndDonesBySubmission($submissionId) as $token) {
            $tokensByStep[$token['step_id']][] = $token['done_at'];
        }
        if (isset($tokensByStep[$step['id']])) {
            return true;
        }
        $currentOrder = $this->currentGroupOrder($groups, $tokensByStep, $closedStepIds);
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
     * @param array<int, list<array{step_id: string, step_label: string, ordre: int, actif: int, condition: string, recipient_emails: string}>> $groups
     * @param array<string, list<string|null>> $tokensByStep
     * @param list<string> $closedStepIds
     */
    private function currentGroupOrder(array $groups, array $tokensByStep, array $closedStepIds): ?int
    {
        foreach ($groups as $ordre => $groupe) {
            $stepIds = array_column($groupe, 'step_id');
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
     * @return array<int, list<array{step_id: string, step_label: string, ordre: int, actif: int, condition: string, recipient_emails: string}>>
     */
    private function groupsByOrder(string $formId): array
    {
        $byOrder = [];
        foreach ($this->formRepository->findWorkflowStepsForEngine($formId) as $step) {
            $byOrder[(int) $step['ordre']][] = $step;
        }
        ksort($byOrder);
        return $byOrder;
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