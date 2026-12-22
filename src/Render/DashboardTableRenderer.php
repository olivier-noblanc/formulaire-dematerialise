<?php

declare(strict_types=1);

namespace App\Render;

use App\Core\App;
use App\Enum\SubmissionField;
use App\Enum\SubmissionStatus;
use App\Forms\SubmissionData;

/**
 * Rendu du tableau des soumissions dans le tableau de bord.
 *
 * Extrait de DashboardRenderer (H-01, 2026-08-05).
 * Gère l'affichage des lignes de soumission avec leurs tokens, statuts
 * et détails dépliables.
 */
final class DashboardTableRenderer
{
    /**
     * Tableau des soumissions.
     *
     * @param array<int, array{id: string, form_id: string, data: string, submitted_by: string, submitted_at: string|null, closed_at: string|null, status: string, admin_comment: string, form_label: string, form_slug: string, deadline_field: string}> $rows
     * @param array<string, list<array{submission_id: string, id: string, token: string, relance_count: int, expires_at: string|null, relance_at?: string|null, email: string, done_by: string|null, done_at: string|null, sent_at: string|null, step_id: string, label: string, step_label: string, ordre: int}>> $tokens_by_submission
     * @param array<string, array{total: int, filled: int, complet: bool}> $validator_status_by_submission
     */
    public function table(array $rows, array $tokens_by_submission, array $validator_status_by_submission = []): string
    {
        $html = "  <table>\n    <thead>\n      <tr>\n";
        $html .= "        <th>Formulaire</th>\n";
        $html .= "        <th>Agent</th>\n";
        $html .= "        <th>Date cible</th>\n";
        $html .= "        <th>Étapes</th>\n";
        $html .= "        <th>Soumis le</th>\n";
        $html .= "        <th>État</th>\n";
        $html .= "        <th></th>\n";
        $html .= "      </tr>\n    </thead>\n    <tbody>\n";

        if ($rows === []) {
            $html .= "      <tr><td colspan=\"7\" class=\"u-c-muted-ta-center-p-2\">Aucune soumission.</td></tr>\n";
        } else {
            foreach ($rows as $i => $row) {
                $tokens = $tokens_by_submission[$row['id']] ?? [];
                $vstatus = $validator_status_by_submission[$row['id']] ?? null;
                $html .= $this->submissionRow($i, $row, $tokens, $vstatus);
            }
        }
        return $html . "    </tbody>\n  </table>\n\n";
    }

    /**
     * Une ligne du tableau des soumissions + son bloc <details>.
     *
     * @param array{id: string, form_id: string, data: string, submitted_by: string, submitted_at: string|null, closed_at: string|null, status: string, admin_comment: string, form_label: string, form_slug: string, deadline_field: string} $row
     * @param list<array{submission_id: string, id: string, token: string, relance_count: int, expires_at: string|null, relance_at?: string|null, email: string, done_by: string|null, done_at: string|null, sent_at: string|null, step_id: string, label: string, step_label: string, ordre: int}> $tokens
     * @param array{total: int, filled: int, complet: bool}|null $vstatus
     */
    public function submissionRow(int $i, array $row, array $tokens, ?array $vstatus = null): string
    {
        $d      = json_decode((string) ($row['data'] ?? ''), true);
        $nom    = App::html()->escape(SubmissionData::get($d, SubmissionField::PRENOM) . ' ' . SubmissionData::get($d, SubmissionField::NOM));
        $status = (string) ($row['status'] ?? SubmissionStatus::EnCours->value);
        $deadline_field = (string) ($row['deadline_field'] ?? '');
        $deadline_val   = $deadline_field !== '' && $deadline_field !== '0'
            ? ((string) ($d[$deadline_field] ?? ''))
            : ((string) ($d['date_prise_poste'] ?? $d['date_depart'] ?? ''));
        $dl = calculate_deadline_urgency($deadline_val ?? '', $status);
        $deadline_urgency = (string) ($dl['style'] ?? '');

        $form_label = App::html()->escape(t_jargon((string) ($row['form_label'] ?? '')));
        // P2-E : submitted_at est stocké en UTC — affiché en jour civil de Paris.
        $submitted = '—';
        $submitted_raw = (string) ($row['submitted_at'] ?? '');
        if ($submitted_raw !== '') {
            try {
                $submitted = App::html()->escape(
                    new \DateTimeImmutable($submitted_raw, new \DateTimeZone('UTC'))
                        ->setTimezone(new \DateTimeZone('Europe/Paris'))
                        ->format('d/m/Y')
                );
            } catch (\Exception) {
                // @silent-ok: valeur non-date → placeholder « — ».
                $submitted = '—';
            }
        }
        $view_url     = 'index.php?p=submission_view&id=' . urlencode((string) ($row['id'] ?? ''));

        $tokens_html = '';
        $pending_ordres = array_column(array_filter($tokens, fn(array $x): bool => !(bool) ($x['done_at'])), 'ordre');
        $min_pending = $pending_ordres !== [] ? min($pending_ordres) : 0;

        // Acteur réel (v51/v52) : le badge doit distinguer le destinataire de
        // la boîte et la personne qui a validé. Aucune valeur n'est inventée
        // depuis `tokens.email`.
        $validations = [];
        $raw_validations = is_array($d) ? ($d[SubmissionField::VALIDATIONS->value] ?? null) : null;
        if (is_array($raw_validations)) {
            foreach ($raw_validations as $entry) {
                if (is_array($entry)) {
                    $validations[] = $entry;
                }
            }
        }
        $step_closures = ValidationHistoryPresenter::closuresFromValidations($validations);
        $global_labels = [];
        foreach ($validations as $entry) {
            if (!ValidationHistoryPresenter::isGlobal($entry)) {
                continue;
            }
            $global_step_id = $entry['step_id'] ?? null;
            if (is_string($global_step_id) && $global_step_id !== '' && !isset($global_labels[$global_step_id])) {
                $global_labels[$global_step_id] = ValidationHistoryPresenter::globalLabel($entry);
            }
        }

        $tokens_by_step = [];
        foreach ($tokens as $token) {
            $tokens_by_step[$token['step_id'] ?? ''][] = $token;
        }

        foreach ($tokens_by_step as $step_id => $step_tokens) {
            $first        = $step_tokens[0] ?? [];
            $step_ordre   = (int) ($first['ordre'] ?? 0);
            $step_label   = App::html()->escape((string) ($first['label'] ?? ''));
            $step_closure = $step_id !== '' && isset($step_closures[$step_id]) ? $step_closures[$step_id] : null;

            // Étape validée globalement : un seul badge, jamais les tokens
            // invalidés un par un (done_at NULL = état technique).
            if ($step_closure !== null) {
                $recipients = [];
                foreach ($step_tokens as $step_token) {
                    $recipient = (string) ($step_token['email'] ?? '');
                    if ($recipient !== '' && !in_array($recipient, $recipients, true)) {
                        $recipients[] = $recipient;
                    }
                }
                $recipient_html = implode(', ', array_map(
                    static fn (string $recipient): string => App::html()->displayUser($recipient),
                    $recipients
                ));
                $closure_actor = is_string($step_closure['actor'] ?? null) ? trim($step_closure['actor']) : '';
                $actor_html    = $closure_actor !== ''
                    ? App::html()->displayUser($closure_actor)
                    : App::html()->escape(ValidationHistoryPresenter::UNKNOWN_VALIDATOR);
                if ($step_label === '') {
                    $step_label = App::html()->escape($global_labels[$step_id] ?? ValidationHistoryPresenter::GLOBAL_LABEL);
                }

                $meta = '<span class="token-meta">';
                if ($recipient_html !== '') {
                    $meta .= '<span class="token-recipient">Destinée à : ' . $recipient_html . '</span>';
                }
                $meta .= '<span class="token-actor">Validée par : ' . $actor_html . '</span>';
                $meta .= '</span>';

                $closure_tip = $this->closureTip($step_closure['closed_at'], $closure_actor, $step_tokens);
                $tip_cls     = $closure_tip !== '' ? ' has-tip' : '';
                $tip_attr    = $closure_tip !== '' ? ' tabindex="0"' : '';
                $tip_html    = $closure_tip !== '' ? '<span class="sub-tip">' . $closure_tip . '</span>' : '';

                $tokens_html .= '<span class="token-badge token-ok' . $tip_cls . '"' . $tip_attr . '>'
                    . '<span class="ordre-label">' . $step_ordre . '</span>' . $step_label . ' ✓'
                    . $meta
                    . $tip_html
                    . '</span>';
                continue;
            }

            foreach ($step_tokens as $token) {
                if ((bool) ($token['done_at'])) {
                    $cls = 'token-ok';
                } elseif ((int) ($token['ordre'] ?? 0) === (int) $min_pending) {
                    $cls = 'token-wait';
                } else {
                    $cls = 'token-pend';
                }
                $ordre = (int) ($token['ordre'] ?? 0);
                $label = App::html()->escape((string) ($token['label'] ?? ''));
                $done  = (bool) ($token['done_at']);
                $check = $done ? ' ✓' : '';

                $recipient_html = App::html()->displayUser((string) ($token['email'] ?? ''));
                $actor          = is_string($token['done_by'] ?? null) ? trim($token['done_by']) : '';
                $actor_html     = $actor !== ''
                    ? App::html()->displayUser($actor)
                    : App::html()->escape(ValidationHistoryPresenter::UNKNOWN_VALIDATOR);

                $meta = '<span class="token-meta">';
                if ($recipient_html !== '') {
                    $meta .= '<span class="token-recipient">Destinée à : ' . $recipient_html . '</span>';
                }
                if ($done) {
                    $meta .= '<span class="token-actor">Validée par : ' . $actor_html . '</span>';
                }
                $meta .= '</span>';

                $tip      = $this->tokenTip($token);
                $tip_cls  = $tip !== '' ? ' has-tip' : '';
                $tip_attr = $tip !== '' ? ' tabindex="0"' : '';
                $tip_html = $tip !== '' ? '<span class="sub-tip">' . $tip . '</span>' : '';

                $tokens_html .= '<span class="token-badge ' . $cls . $tip_cls . '"' . $tip_attr . '>'
                    . '<span class="ordre-label">' . $ordre . '</span>' . $label . $check
                    . $meta
                    . $tip_html
                    . '</span>';
            }
        }

        // Clôtures globales sans aucun token restant : après une validation
        // globale, tous les tokens de l'étape sont invalidés puis exclus de
        // findBySubmissionIds(). Sans cette boucle, le badge global disparaît.
        foreach ($step_closures as $closure_step_id => $closure) {
            if ($closure_step_id === '' || isset($tokens_by_step[$closure_step_id])) {
                continue;
            }
            $closure_actor = is_string($closure['actor'] ?? null) ? trim($closure['actor']) : '';
            $actor_html    = $closure_actor !== ''
                ? App::html()->displayUser($closure_actor)
                : App::html()->escape(ValidationHistoryPresenter::UNKNOWN_VALIDATOR);
            $closure_label = App::html()->escape($global_labels[$closure_step_id] ?? ValidationHistoryPresenter::GLOBAL_LABEL);

            $closure_tip = $this->closureTip($closure['closed_at'], $closure_actor, []);
            $tip_cls     = $closure_tip !== '' ? ' has-tip' : '';
            $tip_attr    = $closure_tip !== '' ? ' tabindex="0"' : '';
            $tip_html    = $closure_tip !== '' ? '<span class="sub-tip">' . $closure_tip . '</span>' : '';

            $tokens_html .= '<span class="token-badge token-ok' . $tip_cls . '"' . $tip_attr . '>' . $closure_label . ' ✓'
                . '<span class="token-meta">'
                . '<span class="token-actor">Validée par : ' . $actor_html . '</span>'
                . '</span>'
                . $tip_html
                . '</span>';
        }

        if ($status === SubmissionStatus::Refuse->value) {
            $etat = '<span class="u-col-fon-10"><span aria-hidden="true">❌</span> Refusé</span>';
        } elseif ($status === SubmissionStatus::Annule->value) {
            $etat = '<span class="u-col-fon-11"><span aria-hidden="true">🗑</span> Annulé</span>';
        } elseif ($status === SubmissionStatus::Valide->value) {
            $etat = '<span class="u-col-fon-14"><span aria-hidden="true">✓</span> Validé</span>';
        } else {
            $etat = '<span class="text-warning"><span aria-hidden="true">⏳</span> En cours</span>';
        }

        $validator_badge = '';
        if ($vstatus !== null && ($status === SubmissionStatus::EnCours->value || $status === SubmissionStatus::Valide->value)) {
            if ($vstatus['complet']) {
                $total = (int) $vstatus['total'];
                $validator_badge = '<div title="Tous les champs validateur sont remplis (' . $total . ' / ' . $total . ')." class="hint-text">'
                    . '<span aria-hidden="true">✓</span> Complet</div>';
            } else {
                $filled = (int) $vstatus['filled'];
                $total  = (int) $vstatus['total'];
                $pending = $total - $filled;
                $validator_badge = '<div title="Champs validateur non remplis : ' . $pending . ' / ' . $total . '." class="hint-warning-2">'
                    . '<span aria-hidden="true">🔄</span> Reste à traiter (' . $filled . '/' . $total . ')</div>';
            }
        }

        $admin_comment_html = '';
        $admin_comment_raw = (string) ($row['admin_comment'] ?? '');
        if ($admin_comment_raw !== '') {
            $tooltip = $admin_comment_raw;
            if (mb_strlen($tooltip) > 200) {
                $tooltip = mb_substr($tooltip, 0, 200) . '…';
            }
            $tooltip_h = App::html()->escape($tooltip);
            $admin_comment_html = ' <span aria-hidden="true" title="' . $tooltip_h . '" class="u-cur-fon">💬</span>';
        }

        $detail = $this->submissionDetail($d, $status, $tokens, $row);

        $detail_summary = App::html()->escape($nom !== '' ? $nom : (string) ($row['submitted_by'] ?? '')) . ' — ' . $form_label;

        ob_start();
        $form_label_h = $form_label;
        $deadline_urgency_h = $deadline_urgency;
        $deadline_val_h = $deadline_val;
        $submitted_h = $submitted;
        $view_url_h = $view_url;
        $etat_h = $etat;
        $admin_comment_html_h = $admin_comment_html;
        $validator_badge_h = $validator_badge;
        $tokens_html_h = $tokens_html;
        $nom_h = $nom;
        $detail_h = $detail;
        $detail_summary_h = $detail_summary;
        require __DIR__ . '/templates/submission_row.php';
        return (string) ob_get_clean();
    }

    /**
     * Contenu du bloc <details> d'une soumission.
     *
     * @param array{validations?: array<int, array{step_id?: string, step_label?: string, scope?: string, email?: string, action: string, done_by?: string, commentaire?: string, date?: string}>}|null  $d
     * @param list<array{submission_id: string, id: string, token: string, relance_count: int, expires_at: string|null, email: string, done_by: string|null, done_at: string|null, sent_at: string|null, step_id: string, label: string, step_label: string, ordre: int}> $tokens
     * @param array{id: string}      $row
     */
    public function submissionDetail($d, string $status, array $tokens, array $row): string
    {
        $data_array = is_array($d) ? $d : [];
        $form_data_html = new FormRenderer()->submissionData($data_array, [SubmissionField::VALIDATIONS->value, 'csrf_token'], 'inline');
        $cancel_url = 'index.php?p=confirm_action&action=cancel_submission&submission_id='
            . urlencode((string) ($row['id'] ?? '')) . '&from=' . urlencode('index.php?p=dashboard');

        ob_start();
        require __DIR__ . '/templates/submission_detail.php';
        return (string) ob_get_clean();
    }

    /**
     * Contenu du tooltip CSS d'un badge de token (aucun JavaScript).
     *
     * Le destinataire vient de `tokens.email` ; les étapes de suivi
     * (notification/réponse, expiration, relances, « Traité par ») viennent
     * de HtmlService::tokenTimelineLines() — même source de texte que le
     * diagramme de workflow et « Mes demandes ». L'acteur d'un token déjà
     * traité est `tokens.done_by`, jamais l'email destinataire ; sans acteur
     * connu, le repli est « Validateur non renseigné ». Le token/secret
     * n'est jamais lu ni rendu.
     *
     * @param array{email?: string, done_at?: string|null, done_by?: string|null, sent_at?: string|null, expires_at?: string|null, relance_at?: string|null, relance_count?: int|string|null, ...} $token
     */
    private function tokenTip(array $token): string
    {
        $html  = App::html();
        $email = (string) ($token['email'] ?? '');
        $meta  = '';

        foreach ($html->tokenTimelineLines($token) as $line) {
            $meta .= '<span class="sub-tip-meta">' . $html->escape($line) . '</span>';
        }

        if ((bool) ($token['done_at'] ?? false)) {
            $actor = is_string($token['done_by'] ?? null) ? trim($token['done_by']) : '';
            // tokenTimelineLines() ajoute « Traité par » seulement si l'acteur
            // est renseigné et diffère de la boîte destinataire ; sinon on
            // affiche ici l'acteur réel (ou le repli neutre).
            $shownInTimeline = $actor !== '' && strcasecmp($actor, $email) !== 0;
            if (!$shownInTimeline) {
                $actorHtml = $actor !== ''
                    ? $html->displayUser($actor)
                    : $html->escape(ValidationHistoryPresenter::UNKNOWN_VALIDATOR);
                $meta .= '<span class="sub-tip-meta">Validée par : ' . $actorHtml . '</span>';
            }
        }

        $who = $email !== ''
            ? '<span class="sub-tip-who">Destinée à : ' . $html->displayUser($email) . '</span>'
            : '';
        if ($who === '' && $meta === '') {
            return '';
        }

        return '<span class="sub-tip-item">' . $who . $meta . '</span>';
    }

    /**
     * Contenu du tooltip CSS d'un badge de validation globale d'étape.
     *
     * Destinataires et suivi des tokens restants (s'il y en a) + date et
     * acteur réel de la clôture (`workflow_step_closures.actor` via
     * data.validations, sinon « Validateur non renseigné »). Jamais l'email
     * d'un token comme acteur, jamais de token/secret.
     *
     * @param list<array{submission_id: string, id: string, token: string, relance_count: int, expires_at: string|null, relance_at?: string|null, email: string, done_by: string|null, done_at: string|null, sent_at: string|null, step_id: string, label: string, step_label: string, ordre: int}> $stepTokens
     */
    private function closureTip(?string $closedAt, string $closureActor, array $stepTokens): string
    {
        $html  = App::html();
        $items = '';
        $seen  = [];

        foreach ($stepTokens as $token) {
            $email = (string) ($token['email'] ?? '');
            if ($email === '' || isset($seen[strtolower($email)])) {
                continue;
            }
            $seen[strtolower($email)] = true;

            $meta = '';
            foreach ($html->tokenTimelineLines($token) as $line) {
                $meta .= '<span class="sub-tip-meta">' . $html->escape($line) . '</span>';
            }
            $items .= '<span class="sub-tip-item"><span class="sub-tip-who">Destinée à : '
                . $html->displayUser($email) . '</span>' . $meta . '</span>';
        }

        $closureMeta = '';
        $closedFr    = $html->formatDateTimeFr($closedAt);
        if ($closedFr !== '') {
            $closureMeta .= '<span class="sub-tip-meta">Validation globale le ' . $html->escape($closedFr) . '</span>';
        }
        $actorHtml = $closureActor !== ''
            ? $html->displayUser($closureActor)
            : $html->escape(ValidationHistoryPresenter::UNKNOWN_VALIDATOR);
        $closureMeta .= '<span class="sub-tip-meta">Validée par : ' . $actorHtml . '</span>';

        return $items . ('<span class="sub-tip-item">' . $closureMeta . '</span>');
    }
}
