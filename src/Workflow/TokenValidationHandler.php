<?php

declare(strict_types=1);

namespace App\Workflow;

use App\Enum\SubmissionField;
use App\Enum\SubmissionStatus;
use App\Enum\ValidationAction;
use App\Mail\MailService;
use App\Repository\SubmissionRepository;
use App\Repository\TokenRepository;

/**
 * Gère la validation/refus d'un token (appelé par validateToken()).
 *
 * Extrait de WorkflowEngine (H-01, 2026-08-04).
 */
final readonly class TokenValidationHandler
{
    public function __construct(
        private TokenRepository $tokenRepository,
        private SubmissionRepository $submissionRepository,
        private MailService $mailService,
        private WorkflowAdvancer $workflowAdvancer,
    ) {}

    /**
     * Valide ou refuse un token.
     *
     * @param callable(string): void $advanceWorkflow Callback pour avancer le workflow après validation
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
    public function validate(
        string $token,
        string $action,
        string $comment,
        string $doneBy,
        callable $advanceWorkflow,
        callable $getTokenWithContext,
    ): array {
        if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            return ['status' => 'invalid'];
        }
        if (!in_array($action, [ValidationAction::Valider->value, ValidationAction::Refuser->value], true)) {
            return ['status' => 'invalid', 'message' => 'Action non autorisée.'];
        }

        // v51 — tout token traité porte un acteur réel : sans identité fiable,
        // aucune écriture n'a lieu (aucun repli sur tokens.email, qui est une
        // boîte fonctionnelle et jamais une personne).
        $doneBy = $this->resolveActor($doneBy);
        if ($doneBy === null) {
            return ['status' => 'actor_required', 'message' => 'Identité utilisateur introuvable : la validation ne peut pas être enregistrée.'];
        }

        $this->tokenRepository->beginImmediateTransaction();

        try {
            $t = $getTokenWithContext($token);
            if ($t === null) {
                $this->tokenRepository->rollBack();
                return ['status' => 'invalid'];
            }
            // B-V1 fix (audit fonctionnel 2026-07-26) : un token invalidé (par cancel,
            // regenerate ou delegate) ne doit pas pouvoir être validé même si done_at
            // est NULL. Avant, le check seul `(bool)($t['done_at'])` laissait passer
            // les tokens invalidés — l'utilisateur voyait une page de validation
            // fonctionnelle alors que le token était mort.
            if ((bool)($t['done_at']) || (bool)($t['invalidated_at'])) {
                $this->tokenRepository->rollBack();
                return ['status' => 'already_done', 'data' => $t];
            }
            if ((bool)($t['closed_at'])) {
                $this->tokenRepository->rollBack();
                return ['status' => 'closed', 'data' => $t];
            }

            // B1 fix (audit 2026-07-26) : les dates sont stockées en UTC (soit via
            // SQLite datetime('now'), soit via PHP gmdate()). strtotime() sans
            // fuseau explicite interprète la chaîne avec le fuseau serveur
            // (Europe/Paris en prod), causant un décalage de 1-2h : tokens
            // marqués expirés trop tôt. isExpired() force l'interprétation UTC
            // (suffixe ' UTC') et partage ce motif avec validateStepGlobally().
            // Même pattern que les fixes historiques #12 (alert_check.php) et
            // v10.22.0 (remind.php).
            if ($this->isExpired($t['expires_at'] ?? null)) {
                $this->tokenRepository->rollBack();
                return ['status' => 'expired', 'data' => $t];
            }

            $comment = mb_substr($comment, 0, 1000);

            if ($action === ValidationAction::Refuser->value) {
                $rowCount = $this->tokenRepository->markDoneByTokenValue($token, gmdate('Y-m-d H:i:s'), ValidationAction::Refuser->value, $doneBy);
                if ($rowCount === 0) {
                    $this->tokenRepository->rollBack();
                    return ['status' => 'already_done', 'data' => $t];
                }

                // R3 (audit 2026-09-14) : closeWithStatus est un CAS (en_cours +
                // closed_at NULL). Si elle échoue, une action concurrente a déjà
                // clôturé la soumission — on rollback et on remonte 'closed' plutôt
                // que de laisser un refus sur un dossier déjà terminé.
                $closed = $this->submissionRepository->closeWithStatus($t['submission_id'], gmdate('Y-m-d H:i:s'), SubmissionStatus::Refuse->value);
                if (!$closed) {
                    $this->tokenRepository->rollBack();
                    return ['status' => 'closed', 'data' => $t];
                }
            } else {
                $rowCount = $this->tokenRepository->markDoneByTokenValue($token, gmdate('Y-m-d H:i:s'), ValidationAction::Valider->value, $doneBy);
                if ($rowCount === 0) {
                    $this->tokenRepository->rollBack();
                    return ['status' => 'already_done', 'data' => $t];
                }
            }

            $validationEntry = [
                'step_label' => $t['step_label'],
                'email' => $t['email'],
                'done_by' => $doneBy,
                'action' => $action,
                'commentaire' => $comment,
                'date' => gmdate('Y-m-d H:i:s'),
            ];

            // B8 fix : appendToDataJson() fait de l'optimistic locking (WHERE data = old_json)
            // et peut retourner false si 3 conflits successifs. Avant, ce retour était
            // ignoré — l'audit_log disait 'validated' mais la data JSON n'avait pas la nouvelle
            // validation. Maintenant on rollback et on informe l'appelant.
            $appended = $this->submissionRepository->appendToDataJson($t['submission_id'], function (array $data) use ($validationEntry): array {
                $data[SubmissionField::VALIDATIONS->value][] = $validationEntry;
                return $data;
            });
            if (!$appended) {
                $this->tokenRepository->rollBack();
                // Audit l'échec pour diagnose (règle AGENTS.md #9 : ne pas avaler silencieusement)
                \App\Core\App::audit()->log(
                    'validation_data_append_failed',
                    'submission:' . $t['submission_id'],
                    'Échec appendToDataJson (conflit optimistic locking 3x) pour token_id ' . $t['id'],
                    $doneBy
                );
                return ['status' => 'data_conflict', 'data' => $t];
            }

            if ($action === ValidationAction::Refuser->value) {
                $agentEmail = $t['submitted_by'] ?? '';
                if (filter_var($agentEmail, FILTER_VALIDATE_EMAIL) !== false) {
                    $subject = 'Demande refusée — ' . ($t['form_label'] ?? '');
                    $body = '<h2 style="color:#c0392b;">Demande refusée</h2>'
                        . '<p>Votre demande <strong>' . \App\Core\App::html()->escape($t['form_label'] ?? '') . '</strong> a été refusée à l\'étape <strong>' . \App\Core\App::html()->escape($t['step_label']) . '</strong>.</p>'
                        . ($comment === '' || $comment === '0' ? '' : '<p><strong>Motif :</strong> ' . \App\Core\App::html()->escape($comment) . '</p>');
                    $enqueued = $this->tokenRepository->enqueueWorkflowNotification(
                        \generate_uuid(), $t['submission_id'], $t['step_id'], $t['id'], $agentEmail,
                        $subject, $this->mailService->renderEmailTemplate('Demande refusée', $body),
                        'workflow-refusal:' . $t['submission_id'] . ':' . $t['id'], gmdate('Y-m-d H:i:s')
                    );
                    if (!$enqueued) throw new \RuntimeException('Impossible d’enregistrer la notification de refus workflow.');
                }
            }
            $this->tokenRepository->commit();
        } catch (\Throwable $e) {
            // BUG3 fix (audit 2026-09) : une exception Throwable remontant entre
            // beginTransaction() et commit() (appendToDataJson, DDL, etc.) laissait
            // la transaction ouverte — la connexion PDO restait avec une transaction
            // active, inutilisable pour le cron différé et les opérations suivantes
            // ("cannot start a transaction within a transaction" / SQLITE_LOCKED).
            // On rollback sous inTransaction() (les rollbacks métier ont pu déjà
            // fermer la transaction) puis on rethrow pour ne pas avaler l'erreur.
            if ($this->tokenRepository->inTransaction()) {
                $this->tokenRepository->rollBack();
            }
            throw $e;
        }

        // Emails et advanceWorkflow APRES le commit (side effects hors transaction)
        if ($action !== ValidationAction::Refuser->value) {
            $advanceWorkflow($t['submission_id']);
        }

        $t['done_at'] = gmdate('Y-m-d H:i:s');
        return ['status' => 'ok', 'data' => $t];
    }

    /**
     * Valide l'étape courante pour TOUS ses destinataires (verrou durable).
     *
     * @return array{status: string, closure_id?: string}
     */
    public function validateStepGlobally(string $token, ?string $actor): array
    {
        if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) return ['status' => 'invalid'];
        // v51 — workflow_step_closures.actor est NOT NULL et non vide : aucune
        // clôture globale ne peut être enregistrée sans identité authentifiée.
        $actor = $this->resolveActor($actor ?? '');
        if ($actor === null) return ['status' => 'actor_required'];
        $context = $this->tokenRepository->findGlobalValidationContext($token);
        if ($context === null) return ['status' => 'invalid'];
        // Option PER-FORM (v52) : désactivée par défaut. Refus déterministe,
        // même sur un appel manuel — avant tout autre état du token.
        if ((int) ($context['allow_global_step_validation'] ?? 0) !== 1) return ['status' => 'global_disabled'];
        if ($context['invalidated_at'] !== null) return ['status' => 'invalidated'];
        if ($context['done_at'] !== null) return ['status' => 'already_done'];
        if ($this->isExpired($context['expires_at'])) return ['status' => 'expired'];
        if ($context['closed_at'] !== null || $context['submission_status'] !== \App\Enum\SubmissionStatus::EnCours->value || $context['step_active'] !== 1) return ['status' => 'closed'];
        if ($this->tokenRepository->countEffectiveRecipientsForStep($context['submission_id'], $context['step_id']) < 2) return ['status' => 'not_multi_recipient'];

        $closureId = \generate_uuid();
        $now = gmdate('Y-m-d H:i:s');
        $ownsTransaction = !$this->tokenRepository->inTransaction();
        if ($ownsTransaction) {
            $this->tokenRepository->beginImmediateTransaction();
        }
        try {
            $fresh = $this->tokenRepository->findGlobalValidationContext($token);
            if ($fresh === null) {
                if ($ownsTransaction) $this->tokenRepository->rollBack();
                return ['status' => 'invalid'];
            }
            if ((int) ($fresh['allow_global_step_validation'] ?? 0) !== 1) {
                if ($ownsTransaction) $this->tokenRepository->rollBack();
                return ['status' => 'global_disabled'];
            }
            if ($fresh['invalidated_at'] !== null || $fresh['done_at'] !== null) {
                if ($ownsTransaction) $this->tokenRepository->rollBack();
                return ['status' => 'invalidated'];
            }
            if ($this->isExpired($fresh['expires_at'])) {
                if ($ownsTransaction) $this->tokenRepository->rollBack();
                return ['status' => 'expired'];
            }
            if ($fresh['closed_at'] !== null || $fresh['submission_status'] !== \App\Enum\SubmissionStatus::EnCours->value || $fresh['step_active'] !== 1) {
                if ($ownsTransaction) $this->tokenRepository->rollBack();
                return ['status' => 'closed'];
            }
            if ((int) $fresh['step_recipient_count'] < 2 || (int) $fresh['closure_exists'] !== 0) {
                if ($ownsTransaction) $this->tokenRepository->rollBack();
                return ['status' => (int) $fresh['closure_exists'] !== 0 ? 'closed' : 'not_multi_recipient'];
            }
            if ($this->tokenRepository->insertGlobalClosure($closureId, $fresh['submission_id'], $fresh['step_id'], $fresh['token_id'], $actor, $now) !== 1) {
                if ($ownsTransaction) $this->tokenRepository->rollBack();
                return ['status' => 'closed'];
            }
            // Garde anti-course (TDD ValidateStepGloballyTest) : la relecture
            // pré-vol peut être périmée à la frontière d'écriture du verrou
            // d'étape. Une clôture concurrente survenue entre cette relecture
            // et l'insertion du verrou gagne toujours : on annule TOUT (aucune
            // donnée, aucune invalidation, aucun audit, aucune notification) et
            // on remonte un conflit à l'appelant.
            $stateAfterClosure = $this->submissionRepository->findStateById($fresh['submission_id']);
            if ($stateAfterClosure === null
                || $stateAfterClosure['closed_at'] !== null
                || $stateAfterClosure['status'] !== \App\Enum\SubmissionStatus::EnCours->value) {
                if (!$ownsTransaction) {
                    // Impossible d'annuler l'écriture du verrou dans une
                    // transaction qui ne nous appartient pas : l'appelant doit
                    // rollback, jamais continuer avec un état à moitié écrit.
                    throw new \RuntimeException('Clôture concurrente détectée pendant la validation globale : transaction appelante à annuler.');
                }
                $this->tokenRepository->rollBack();
                return ['status' => 'conflict'];
            }
            $appended = $this->submissionRepository->appendToDataJson($fresh['submission_id'], static function (array $data) use ($fresh, $actor, $now): array {
                $data['validations'][] = ['action' => ValidationAction::ValiderEtape->value, 'scope' => ValidationAction::GLOBAL_SCOPE, 'step_id' => $fresh['step_id'], 'step_label' => $fresh['step_label'], 'token_id' => $fresh['token_id'], 'done_by' => $actor, 'date' => $now];
                return $data;
            });
            if (!$appended) {
                throw new \RuntimeException('Impossible d’enregistrer l’historique de validation globale.');
            }
            $this->tokenRepository->invalidateActiveTokensForStep($fresh['submission_id'], $fresh['step_id'], $now);
            \App\Core\App::audit()->log('validation_step_global', 'submission:' . $fresh['submission_id'], 'step_id=' . $fresh['step_id'] . ';closure_id=' . $closureId . ';token_id=' . $fresh['token_id'], $actor);
            $this->workflowAdvancer->advanceInTransaction($fresh['submission_id']);
            if ($ownsTransaction) $this->tokenRepository->commit();
            return ['status' => 'ok', 'closure_id' => $closureId];
        } catch (\Throwable $e) {
            if ($ownsTransaction && $this->tokenRepository->inTransaction()) $this->tokenRepository->rollBack();
            throw $e;
        }
    }

    /**
     * Identité de traçabilité : valeur fournie par l'appelant, sinon contexte
     * authentifié courant. `null` quand aucune identité fiable n'existe.
     */
    private function resolveActor(string $actor): ?string
    {
        $candidate = strtolower(trim($actor));
        if ($candidate === '') {
            $candidate = (string) \App\Core\App::auth()->getActorContext();
        }

        return $candidate === '' ? null : $candidate;
    }

    /**
     * Vrai si l'échéance UTC fournie est passée.
     *
     * Factorise le motif B1 (suffixe ' UTC' explicite + garde sur false) utilisé
     * par validate() et validateStepGlobally(), pour que les deux chemins
     * comparent la même chose.
     */
    private function isExpired(?string $expiresAt): bool
    {
        if ($expiresAt === null || $expiresAt === '') return false;
        $expTs = strtotime($expiresAt . ' UTC');
        return $expTs !== false && $expTs < time();
    }
}
