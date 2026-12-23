<?php

declare(strict_types=1);

namespace App\Workflow;

use App\Validation\RecipientAddress;

/**
 * Création des tokens d'un workflow et notifications associées.
 *
 * Extrait de WorkflowAdvancer (limite projet 350 lignes — audit adversarial
 * B1/B3 2026-09-14). Les dépendances ($conditionEvaluator, $recipientResolver,
 * $tokenRepository, $mailService, helpers privés) sont fournies par la classe
 * qui utilise ce trait (WorkflowAdvancer).
 *
 */
trait WorkflowTokenCreationTrait
{
    /**
     * Crée les tokens manquants pour un groupe d'étapes parallèles.
     *
     * @param list<array{step_id: string, step_label: string, ordre: int, actif: int, condition: string, collector_email: string, recipient_emails: string}> $groupe
     * @param array<string, list<string|null>> $tokensByStep map step_id => [done_at values] (sera mutée in-place pour les nouveaux tokens)
     * @param array{id: string, form_id: string, data: string, submitted_by: string, submitted_at: string|null, closed_at: string|null, status: string, admin_comment: string, rgpd_consent: int|null, form_label: string} $submission
     */
    private function createTokensForGroup(
        mixed $groupe,
        mixed &$tokensByStep,
        mixed $submission,
        string $submissionId,
        string $now,
        string $expiresAt,
    ): bool {
        $formData = json_decode($submission['data'] ?? '{}', true) ?? [];
        if (!is_array($formData)) {
            $formData = [];
        }
        $validatorData = $this->getValidatorDataForEvaluation($submissionId);
        $tokenCreated = false;

        foreach ($groupe as $step) {
            $createdForStep = false;

            // Étape déjà démarrée (a au moins un token) → ne pas créer de doublon
            if (isset($tokensByStep[$step['step_id']])) {
                continue;
            }

            // Évaluer la condition
            if (!$this->conditionEvaluator->evaluate(
                $step['condition'] ?? '',
                $validatorData
            )) {
                continue;
            }

            // Collecteur email de l'étape : notification de collecte déposée
            // dans l'outbox transactionnelle (aucun token, aucune validation,
            // aucun impact sur l'avancement). Idempotence par
            // `step-collector:<submission_id>:<step_id>`.
            $this->enqueueStepCollectorNotification($step, $submission, $submissionId, $formData, $validatorData, $now);

            $rawEmails = explode('|', $step['recipient_emails'] ?? '');
            $hasRecipient = false;
            foreach ($rawEmails as $rawEmail) {
                $rawEmail = trim($rawEmail);
                if ($rawEmail === '') {
                    continue;
                }
                if ($rawEmail === '0') {
                    continue;
                }

                $rawEmail = $this->recipientResolver->resolve($rawEmail, $formData, $submissionId);
                if (filter_var($rawEmail, FILTER_VALIDATE_EMAIL) === false) {
                    error_log("WorkflowAdvancer: skipping invalid recipient '{$rawEmail}' for step {$step['step_id']}");
                    continue;
                }

                $hasRecipient = true;

                // Vérifier doublon
                if ($this->tokenRepository->hasPendingDuplicate($submissionId, $step['step_id'], $rawEmail)) {
                    continue;
                }

                $token = $this->generateToken();
                $tokenRowId = $this->generateUuid();
                try {
                    $this->tokenRepository->insertToken($tokenRowId, $submissionId, $step['step_id'], $rawEmail, $token, $now, $expiresAt);
                } catch (\PDOException $e) {
                    if ($e->getCode() === '23000') {
                        error_log("WorkflowAdvancer: duplicate token prevented for step {$step['step_id']}, email {$rawEmail}");
                        continue;
                    }
                    throw $e;
                }

                $subject = '[Action requise] ' . ($submission['form_label'] ?? '') . ' — ' . $step['step_label'];
                $body = $this->mailService->buildValidationEmail($submission, $step['step_label'], $token);
                $enqueued = $this->tokenRepository->enqueueWorkflowNotification(
                    $this->generateUuid(), $submissionId, $step['step_id'], $tokenRowId,
                    $rawEmail, $subject, $body,
                    'workflow-step:' . $submissionId . ':' . $step['step_id'] . ':' . strtolower($rawEmail), $now
                );
                if (!$enqueued) {
                    throw new \RuntimeException('Impossible d’enregistrer la notification workflow.');
                }
                $tokenCreated = true;
                $createdForStep = true;
                $tokensByStep[$step['step_id']][] = null; // done_at IS NULL pour le nouveau token
            }

            // Étape sans recipients valides — logger et ignorer (misconfiguration)
            if (!$hasRecipient && !in_array(trim($step['recipient_emails'] ?? ''), ['', '0'], true)) {
                error_log("WorkflowAdvancer: step {$step['step_id']} has condition true but no valid recipients — skipping");
            }

            // B1 (audit 2026-09-14) : l'étape n'est plus « démarrée » car ses
            // seuls tokens étaient invalidés (délégation/régénération/RGPD) ;
            // on vient d'en recréer un. On trace explicitement la recréation.
            if ($createdForStep && $this->tokenRepository->countInvalidatedBySubmissionAndStep($submissionId, $step['step_id']) > 0) {
                \App\Core\App::audit()->log(
                    'workflow_step_recreated_after_invalidation',
                    'submission:' . $submissionId,
                    'Token recréé pour l\'étape « ' . $step['step_label'] . ' » : les tokens précédents étaient invalidés (délégation/régénération/RGPD). Un nouveau lien a été envoyé.',
                    'WorkflowAdvancer'
                );
            }
        }

        return $tokenCreated;
    }

    /**
     * Dépose la notification de collecte de l'étape dans l'outbox.
     *
     * To = collecteur de l'étape ; Cc = destinataires de l'étape résolus pour
     * la soumission, dédupliqués ; From/Reply-To = demandeur s'il est une
     * adresse valide. Le collecteur n'obtient ni token ni relance.
     *
     * @param array<string, mixed> $formData
     * @param array<string, string> $validatorData
     */
    private function enqueueStepCollectorNotification(
        mixed $step,
        mixed $submission,
        string $submissionId,
        array $formData,
        array $validatorData,
        string $now
    ): void {
        $collector = trim((string) ($step['collector_email'] ?? ''));
        if ($collector === '' || RecipientAddress::isDynamic($collector) || filter_var($collector, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }
        $stepId = (string) ($step['step_id'] ?? '');
        if ($stepId === '') {
            return;
        }

        $cc = $this->resolveStepCollectorCc($step, $formData, $submissionId, $collector);
        $sender = trim((string) ($submission['submitted_by'] ?? ''));
        if (filter_var($sender, FILTER_VALIDATE_EMAIL) === false) {
            $sender = '';
        }

        [$subject, $body] = $this->buildStepCollectorMessage($step, $submission, $formData, $validatorData, $collector, $cc, $sender);

        $enqueued = $this->tokenRepository->enqueueWorkflowNotification(
            $this->generateUuid(),
            $submissionId,
            $stepId,
            null,
            $collector,
            $subject,
            $body,
            'step-collector:' . $submissionId . ':' . $stepId,
            $now,
            implode(',', $cc),
            $sender,
            $sender
        );
        if (!$enqueued) {
            throw new \RuntimeException('Impossible d’enregistrer la notification de collecte de l’étape.');
        }
    }

    /**
     * Destinataires de l'étape résolus pour la soumission (Cc du collecteur).
     * Dédupliqués par adresse (insensible à la casse) et excluant le To.
     *
     * @param array<string, mixed> $formData
     * @return list<string>
     */
    private function resolveStepCollectorCc(mixed $step, array $formData, string $submissionId, string $collector): array
    {
        $seen = [strtolower($collector) => true];
        $cc = [];
        foreach (explode('|', (string) ($step['recipient_emails'] ?? '')) as $rawEmail) {
            $rawEmail = trim($rawEmail);
            if ($rawEmail === '' || $rawEmail === '0') {
                continue;
            }
            $resolved = trim($this->recipientResolver->resolve($rawEmail, $formData, $submissionId));
            if (filter_var($resolved, FILTER_VALIDATE_EMAIL) === false) {
                continue;
            }
            $key = strtolower($resolved);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $cc[] = $resolved;
        }
        return $cc;
    }

    /**
     * Sujet et corps complets de la collecte : formulaire, demande, demandeur,
     * étape, réponse/champs et contexte. Jamais de token ni de lien bearer.
     *
     * @param array<string, mixed> $formData
     * @param array<string, string> $validatorData
     * @param list<string> $cc
     * @return array{0: string, 1: string}
     */
    private function buildStepCollectorMessage(
        mixed $step,
        mixed $submission,
        array $formData,
        array $validatorData,
        string $collector,
        array $cc,
        string $sender
    ): array {
        $formLabel = (string) ($submission['form_label'] ?? '');
        $stepLabel = (string) ($step['step_label'] ?? '');
        $submitter = (string) ($submission['submitted_by'] ?? '');
        $subject = '[Collecte] ' . $formLabel . ' — ' . $stepLabel;
        if ($submitter !== '') {
            $subject .= ' — ' . $submitter;
        }

        $esc = static fn(mixed $value): string => \App\Core\App::html()->escape(self::formatCollectorValue($value));
        $rows = [
            'Formulaire' => $formLabel,
            'Demande' => (string) ($submission['id'] ?? ''),
            'Demandeur' => $submitter,
            'Date de soumission' => (string) ($submission['submitted_at'] ?? ''),
            'Statut' => (string) ($submission['status'] ?? ''),
            'Étape' => $stepLabel . ' (ordre ' . ($step['ordre'] ?? '') . ')',
            'Collecteur' => $collector,
            'Copie (Cc)' => $cc !== [] ? implode(', ', $cc) : 'aucun',
            'Contexte' => 'Étape activée pour cette demande — collecte seule, aucun jeton, aucune validation ni relance associés.',
        ];
        $html = '<h2>Collecte de la demande</h2><table>';
        foreach ($rows as $label => $value) {
            if ($value === '') {
                continue;
            }
            $html .= '<tr><th>' . $esc($label) . '</th>'
                . '<td>' . $esc($value) . '</td></tr>';
        }
        $html .= '</table>';

        $fields = $this->formRepository->getFields((string) ($submission['form_id'] ?? ''));
        $labelsByFieldName = [];
        $html .= '<h3>Réponses du demandeur</h3><table>';
        foreach ($fields as $field) {
            $name = (string) $field['field_name'];
            $labelsByFieldName[$name] = (string) $field['label'];
            $value = $formData[$name] ?? null;
            $html .= '<tr><th>' . $esc($field['label']) . ' (' . $esc($name) . ')</th>'
                . '<td>' . $esc($value ?? '') . '</td></tr>';
        }
        foreach ($formData as $key => $value) {
            $key = (string) $key;
            if (array_key_exists($key, $labelsByFieldName)) {
                continue;
            }
            $html .= '<tr><th>' . $esc($key) . '</th>'
                . '<td>' . $esc($value) . '</td></tr>';
        }
        $html .= '</table>';

        if ($validatorData !== []) {
            $html .= '<h3>Données de validation</h3><table>';
            foreach ($validatorData as $fieldName => $value) {
                $label = $labelsByFieldName[$fieldName] ?? $fieldName;
                $html .= '<tr><th>' . $esc($label) . ' (' . $esc($fieldName) . ')</th>'
                    . '<td>' . $esc($value) . '</td></tr>';
            }
            $html .= '</table>';
        }

        $body = $this->mailService->renderEmailTemplate('Collecte — ' . $formLabel . ' — ' . $stepLabel, $html);
        return [$subject, $body];
    }

    private static function formatCollectorValue(mixed $value): string
    {
        if ($value === null || $value === false) {
            return '';
        }
        if ($value === true) {
            return 'Oui';
        }
        if (is_array($value)) {
            $parts = [];
            foreach ($value as $k => $v) {
                $formatted = self::formatCollectorValue($v);
                if ($formatted !== '') {
                    $parts[] = is_string($k) ? $k . ' : ' . $formatted : $formatted;
                }
            }
            return implode(', ', $parts);
        }
        return trim((string) $value);
    }

}
