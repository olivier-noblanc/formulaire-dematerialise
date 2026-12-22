<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\App;
use App\Enum\FieldType;
use App\Enum\FieldVisibility;
use App\Enum\FilledBy;
use App\Enum\ValidationAction;
use App\Enum\ValidationResultStatus;

/**
 * Contrôleur de la page Validation (accept/refuse de formulaires).
 *
 * Gère le workflow de validation : CSRF, tokens, email, DB, pièces jointes.
 * Routing : ?token=XXX → validate (auto-détecté dans index.php).
 */
final class ValidateController extends BaseController
{
    public function handle(): void
    {
        $result = ['status' => ValidationResultStatus::INVALID->value, 'data' => null];
        $token  = '';

        // ── POST — Exécute l'action ──
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->security->requireCsrf();

            $token = trim($_POST['token'] ?? '');
            $action = trim($_POST['action'] ?? '');
            $comment = trim($_POST['comment'] ?? '');
            $motif = trim($_POST['motif'] ?? '');
            if ($action === ValidationAction::Refuser->value) {
                if ($motif === '') {
                    $error = 'Veuillez sélectionner un motif de refus.';
                } else {
                    $comment = $comment !== '' ? ($motif . ' — ' . $comment) : $motif;
                }
            }

            try {
                if ($token !== '' && $token !== '0') {
                    $token = validate_input($token, 'token');
                }
                if ($action !== '' && $action !== '0') {
                    $action = validate_input($action, 'action');
                }
            } catch (\InvalidArgumentException) {
                // @silent-ok: fallback sets user-facing validation error
                $error = 'Données invalides.';
                /** @phpstan-ignore-next-line if.alwaysTrue */
                if (TEST_MODE) {
                    test_json_response(['error' => 'Données invalides', 'token' => substr((string) $token, 0, 8) . '...', 'action' => $action]);
                }
            }

            if (!isset($error)) {
                if ($action === ValidationAction::Refuser->value && in_array(trim($comment), ['', '0'], true)) {
                    // Ne pas traiter — on affiche la page avec un message d'erreur
                } elseif ($token !== '' && in_array($action, [ValidationAction::Valider->value, ValidationAction::Refuser->value, ValidationAction::ValiderEtape->value], true)) {
                    $pre_ctx = App::workflow()->getTokenWithContext((string) $token);
                    $pre_validator_fields = [];
                    if ($pre_ctx !== null && (bool)($pre_ctx['form_id'])) {
                        $pre_validator_fields = App::validatorData()->getFormValidatorFields(
                            $pre_ctx['form_id'],
                            $pre_ctx['step_id'] ?? null
                        );
                    }

                    if ($action === ValidationAction::Valider->value && $pre_validator_fields !== []) {
                        $missing = [];
                        foreach ($pre_validator_fields as $pre_validator_field) {
                            if ((bool)($pre_validator_field['required'])) {
                                $fname = (string) ($pre_validator_field['field_name'] ?? '');
                                if ($fname === '') {
                                    continue;
                                }
                                $val = trim((string) ($_POST[$fname] ?? ''));
                                if ($val === '') {
                                    $missing[] = App::html()->tJargon((string) ($pre_validator_field['label'] ?? $fname));
                                }
                            }
                        }
                        if ($missing !== []) {
                            $error = 'Champs obligatoires manquants : ' . implode(', ', $missing);
                            /** @phpstan-ignore-next-line if.alwaysTrue */
                            if (TEST_MODE) {
                                test_json_response([
                                    'error'   => $error,
                                    'action'  => $action,
                                    'token'   => substr((string) $token, 0, 8) . '...',
                                    'missing' => $missing,
                                ]);
                            }
                        }
                    }

                    $done_by = $this->auth->getActorContext();

                    if (!isset($error) && $done_by === null) {
                        // v51 — aucun token traité sans acteur réel : toute
                        // validation (individuelle ou globale) est refusée.
                        $error = 'Identité utilisateur introuvable : la validation ne peut pas être enregistrée.';
                        /** @phpstan-ignore-next-line if.alwaysTrue */
                        if (TEST_MODE) {
                            test_json_response(['error' => $error, 'action' => $action]);
                        }
                    }

                    if (!isset($error) && $done_by !== null) {
                        if ($action === ValidationAction::ValiderEtape->value) {
                            // Validation globale : clôt l'étape pour TOUS ses destinataires
                            // via le verrou durable (workflow_step_closures), sans collecte
                            // de champs validateur.
                            $globalResult = App::workflow()->validateStepGlobally((string) $token, $done_by);
                            [$globalStatus, $globalError] = $this->mapGlobalValidationStatus((string) ($globalResult['status'] ?? 'invalid'));
                            $result = ['status' => $globalStatus, 'data' => null];
                            if ($globalStatus === ValidationResultStatus::OK->value) {
                                $success = true;
                            }
                            if ($globalError !== null) {
                                $error = $globalError;
                            }

                            /** @phpstan-ignore-next-line if.alwaysTrue */
                            if (TEST_MODE) {
                                test_json_response([
                                    'action' => $action,
                                    'result' => $globalResult,
                                    'token'  => substr((string) $token, 0, 8) . '...',
                                ]);
                            }
                        } else {
                            $result = App::workflow()->validateToken((string) $token, $action, $comment, $done_by);

                            /** @phpstan-ignore-next-line if.alwaysTrue */
                            if (TEST_MODE) {
                                test_json_response([
                                    'action'  => $action,
                                    'result'  => $result,
                                    'token'   => substr((string) $token, 0, 8) . '...',
                                    'comment' => $comment,
                                ]);
                            }

                            if ($result['status'] === ValidationResultStatus::OK->value) {
                                $success = true;

                                $token_ctx = $result['data'] ?? [];
                                if ((bool)($token_ctx['form_id'] ?? false)) {
                                    $form_id = (string) $token_ctx['form_id'];
                                    $step_id = $token_ctx['step_id'] ?? null;
                                    $subm_id = $token_ctx['submission_id'] ?? '';
                                    $validator_fields = App::validatorData()->getFormValidatorFields($form_id, $step_id);
                                    if ($validator_fields !== [] && $subm_id !== '') {
                                        foreach ($validator_fields as $validator_field) {
                                            $fname = (string) ($validator_field['field_name'] ?? '');
                                            if ($fname === '') {
                                                continue;
                                            }
                                            $val = trim((string) ($_POST[$fname] ?? ''));
                                            if ($val !== '') {
                                                App::validatorData()->saveValidatorData(
                                                    $subm_id,
                                                    $fname,
                                                    $val,
                                                    FilledBy::Validator->value,
                                                    $step_id,
                                                    null,
                                                    $token_ctx['email'] ?? null,
                                                    $token_ctx['id'] ?? null,
                                                    $done_by
                                                );
                                            } else {
                                                App::validatorData()->deleteValidatorData($subm_id, $fname);
                                            }
                                        }
                                    }
                                }
                            } else {
                                $error = $result['status'] === ValidationResultStatus::INVALID->value ? 'Lien invalide ou expiré.'
                                         : ($result['status'] === ValidationResultStatus::ALREADY_DONE->value ? 'Cette tâche a déjà été traitée.'
                                         : ($result['status'] === ValidationResultStatus::CLOSED->value ? 'Le workflow est déjà terminé.'
                                         : ($result['status'] === ValidationResultStatus::EXPIRED->value ? 'Ce lien a expiré.'
                                         : ($result['status'] === 'actor_required' ? 'Identité utilisateur introuvable : la validation ne peut pas être enregistrée.' : 'Erreur inconnue.'))));
                            }
                        }
                    }
                } else {
                    /** @phpstan-ignore-next-line if.alwaysTrue */
                    if (TEST_MODE) {
                        test_json_response(['error' => 'Données invalides', 'token' => $token, 'action' => $action]);
                    }
                    $error = 'Données invalides.';
                }
            }
        }

        // ── GET — Affichage uniquement ──
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $token = trim($_GET['token'] ?? '');

            if ($token !== '' && $token !== '0') {
                if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
                    $result = ['status' => ValidationResultStatus::INVALID->value];
                } else {
                    $this->audit->log('token_view', 'token:' . substr($token, 0, 8) . '...', 'Consultation page de validation', '');

                    $data = App::workflow()->getTokenWithContext($token);

                    if (!((bool)$data)) {
                        $result = ['status' => ValidationResultStatus::INVALID->value];
                    } elseif (($data['done_at'] ?? '') !== '') {
                        $result = ['status' => ValidationResultStatus::ALREADY_DONE->value, 'data' => $data];
                    } elseif (($data['closed_at'] ?? '') !== '') {
                        $result = ['status' => ValidationResultStatus::CLOSED->value, 'data' => $data];
                    } elseif ((bool)($data['expires_at'])) {
                        // P0-1 (2026-09-03) : expires_at est stocké en UTC
                        // (SQLite datetime('now')) — forcer l'interprétation UTC,
                        // sinon strtotime() la lit avec le fuseau serveur
                        // (Europe/Paris en prod) et le token paraît expiré
                        // 1-2h trop tôt. Même idiome que Bug14
                        // (TokenValidationHandler::validateToken).
                        $exp_ts = strtotime($data['expires_at'] . ' UTC');
                        if ($exp_ts !== false && $exp_ts < time()) {
                            $result = ['status' => ValidationResultStatus::EXPIRED->value, 'data' => $data];
                        } else {
                            $result = ['status' => ValidationResultStatus::PENDING->value, 'data' => $data];
                        }
                    } else {
                        $result = ['status' => ValidationResultStatus::OK->value, 'data' => $data];
                    }
                }
            } else {
                $result = ['status' => ValidationResultStatus::INVALID->value];
            }

            /** @phpstan-ignore-next-line booleanAnd.leftAlwaysTrue */
            if (TEST_MODE && !isset($_GET['screenshot'])) {
                $response = [
                    '_test_mode' => true,
                    'token_hash' => substr($token, 0, 8) . '...',
                    'result'     => $result['status'],
                ];
                if (isset($data)) {
                    $response['step_label']  = $data['step_label'] ?? '';
                    $response['form_label']  = $data['form_label'] ?? '';
                    $response['submission_id'] = $data['submission_id'] ?? null;
                    $response['csrf_token']  = $this->security->generateCsrfToken();
                }
                header('Content-Type: application/json; charset=utf-8');
                // B-EXIT (audit 2026-07-26) : utiliser test_json_response() pour
                // permettre le mode 'no-exit' (tests PHPUnit) au lieu de echo+exit.
                test_json_response($response);
            }
        }

        // ── Rendu HTML ──
        $pageCss = '';
        $all_wf_steps = [];
        $validator_fields = [];
        $validator_data_index = [];
        $previous_vd_rows = [];
        $visible_attachments = [];
        $current_step_field_names = [];
        $existing_comment = $_POST['comment'] ?? '';
        $existing_motif = $_POST['motif'] ?? '';

        if ($result['status'] === ValidationResultStatus::PENDING->value || $result['status'] === ValidationResultStatus::OK->value) {
            $rdata = $result['data'] ?? [];
            $form_id = (string) ($rdata['form_id'] ?? '');
            $step_id = $rdata['step_id'] ?? null;
            $subm_id = (string) ($rdata['submission_id'] ?? '');
            // Option PER-FORM : la validation globale n'est proposée que si
            // l'admin l'a explicitement activée (défaut 0 pour tous).
            $form_row = $this->formRepo->findById($form_id);
            $rdata['allow_global_step_validation'] = (int) ($form_row['allow_global_step_validation'] ?? 0);
            $result['data'] = $rdata;

            $all_wf_steps = $this->formRepo->getWorkflowStepsWithTokens($form_id, $subm_id);

            $vf_list = App::validatorData()->getFormValidatorFields($form_id, $step_id);
            foreach ($vf_list as $vf) {
                $current_step_field_names[] = $vf['field_name'] ?? '';
            }

            $all_validator_data = App::validatorData()->getSubmissionValidatorData($subm_id);
            $all_vd_by_field = [];
            foreach ($all_validator_data as $avd) {
                $all_vd_by_field[$avd['field_name']] = $avd;
            }
            $all_validator_fields = App::validatorData()->getFormValidatorFields($form_id);
            $field_labels = [];
            foreach ($all_validator_fields as $all_validator_field) {
                $field_labels[$all_validator_field['field_name']] = $all_validator_field['label'];
            }
            $previous_vd_rows = [];
            foreach ($all_vd_by_field as $fname => $vd_row) {
                if (in_array($fname, $current_step_field_names, true)) {
                    continue;
                }
                if (!((bool)($vd_row['value']))) {
                    continue;
                }
                $previous_vd_rows[] = $vd_row;
            }

            $attachments = App::attachment()->getAttachments($subm_id);
            $visible_attachments = [];
            if ($attachments !== []) {
                $owner_only_fields = [];
                $form_fields = App::validatorData()->getFormFields($form_id);
                foreach ($form_fields as $form_field) {
                    if (($form_field['field_type'] ?? '') === FieldType::File->value && ($form_field['visibility'] ?? FieldVisibility::All->value) === FieldVisibility::OwnerOnly->value) {
                        $owner_only_fields[] = $form_field['field_name'];
                    }
                }
                foreach ($attachments as $attachment) {
                    if (!in_array($attachment['field_name'] ?? '', $owner_only_fields, true)) {
                        $visible_attachments[] = $attachment;
                    }
                }
            }

            $validator_fields = App::validatorData()->getFormValidatorFields($form_id, $step_id);
            $validator_data = App::validatorData()->getSubmissionValidatorData($subm_id, $step_id);
            $validator_data_index = [];
            foreach ($validator_data as $vd) {
                $validator_data_index[$vd['field_name']] = $vd['value'] ?? '';
            }
        }

        $content = \App\Render\ValidateRenderer::content(
            (string) $token,
            $pageCss,
            $success ?? null,
            $error ?? null,
            $result,
            $all_wf_steps,
            $validator_fields,
            $validator_data_index,
            $previous_vd_rows,
            $visible_attachments,
            $current_step_field_names,
            $existing_comment,
            $existing_motif,
        );
        echo $this->renderPage('Validation', 'mes_validations', $pageCss, $content);
    }

    /**
     * Traduit le statut renvoyé par WorkflowEngine::validateStepGlobally().
     *
     * Les statuts de la validation globale ('not_multi_recipient', 'conflict')
     * n'existent pas dans ValidationResultStatus (qui décrit l'affichage) : ils
     * sont ramenés sur le statut de rendu le plus proche, avec un message dédié
     * pour ne pas afficher « Erreur inconnue » à l'utilisateur.
     *
     * @return array{0: string, 1: string|null} [statut de rendu, message d'erreur éventuel]
     */
    private function mapGlobalValidationStatus(string $status): array
    {
        return match ($status) {
            'ok' => [ValidationResultStatus::OK->value, null],
            'not_multi_recipient' => [
                ValidationResultStatus::INVALID->value,
                'Cette étape ne comporte qu\'un seul destinataire : la validation globale ne s\'applique pas.',
            ],
            'conflict' => [
                ValidationResultStatus::CLOSED->value,
                'Cette étape a été clôturée par un autre validateur entre-temps : rien n\'a été enregistré.',
            ],
            'already_done', 'invalidated' => [ValidationResultStatus::ALREADY_DONE->value, 'Cette tâche a déjà été traitée.'],
            'expired' => [ValidationResultStatus::EXPIRED->value, 'Ce lien a expiré.'],
            'closed' => [ValidationResultStatus::CLOSED->value, 'Le workflow est déjà terminé.'],
            'actor_required' => [
                ValidationResultStatus::INVALID->value,
                'Identité utilisateur introuvable : la validation globale ne peut pas être enregistrée.',
            ],
            'global_disabled' => [
                ValidationResultStatus::INVALID->value,
                'La validation globale d\'étape n\'est pas activée pour ce formulaire.',
            ],
            default => [ValidationResultStatus::INVALID->value, 'Lien invalide ou expiré.'],
        };
    }
}
