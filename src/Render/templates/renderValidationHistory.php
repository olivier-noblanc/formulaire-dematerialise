<?php

declare(strict_types=1);

use App\Enum\SubmissionField;
use App\Enum\ValidationAction;
use App\Render\ValidationHistoryPresenter;

if (!isset($data[SubmissionField::VALIDATIONS->value]) || !is_array($data[SubmissionField::VALIDATIONS->value]) || !((bool) ($data[SubmissionField::VALIDATIONS->value]))) {
    return '';
}

$items_html = '';
foreach ($data[SubmissionField::VALIDATIONS->value] as $v) {
    if (!is_array($v)) {
        continue;
    }

    $action    = (string) ($v['action'] ?? '');
    $is_global = ValidationHistoryPresenter::isGlobal($v);
    $is_valid  = $is_global || ($action === ValidationAction::Valider->value);
    $is_annule = $action === ValidationAction::Annule->value;
    $icon      = $is_valid ? '✅' : ($is_annule ? '⚠️' : '❌');
    $color_cls = $is_valid ? 'text-valide' : ($is_annule ? 'text-annule' : 'text-refuse');
    $action_label = $is_global
        ? 'Étape validée globalement'
        : ($is_valid ? 'Validé' : ($is_annule ? 'Annulé' : 'Refusé'));

    $step_label = \App\Core\App::html()->escape(ValidationHistoryPresenter::stepLabel($v));
    if ($step_label === '' && $is_global) {
        $step_label = \App\Core\App::html()->escape(ValidationHistoryPresenter::GLOBAL_LABEL);
    }

    // Destinataire de la boîte : affiché uniquement s'il existe. Une
    // validation globale n'en a pas — aucun séparateur ni email vide.
    $email = (string) ($v['email'] ?? '');
    $email_display = $email !== '' ? \App\Core\App::html()->displayUser($email) : '';

    $header_parts = [];
    if ($step_label !== '') {
        $header_parts[] = $step_label;
    }
    if ($email_display !== '') {
        $header_parts[] = $email_display;
    }
    $header_html = implode(' — ', $header_parts);

    $date = \App\Core\App::html()->escape((string) ($v['date'] ?? ''));

    // Acteur réel (done_by), jamais le destinataire par défaut. Une entrée
    // globale affiche toujours l'acteur (ou un contexte neutre) ; une
    // validation individuelle ne l'affiche que s'il diffère de la boîte.
    $done_by_html = '';
    $done_by = ValidationHistoryPresenter::actor($v);
    // Annulation de soumission : acteur historisé dans `email` (pas un
    // destinataire de token puisqu'il n'y a pas de validation individuelle).
    if ($is_annule && $done_by === '') {
        $cancelled_by = trim((string) ($v['email'] ?? ''));
        $done_by = $cancelled_by !== 'system' ? $cancelled_by : '';
    }
    if ($is_global) {
        $done_by_display = $done_by !== ''
            ? \App\Core\App::html()->displayUser($done_by)
            : \App\Core\App::html()->escape(ValidationHistoryPresenter::UNKNOWN_ACTOR);
        $done_by_html = <<<HTML
                      <div class="val-done-by"><span aria-hidden="true">👤</span> Traité par : {$done_by_display}</div>
            HTML;
    } elseif ($done_by !== '' && ($is_annule || strcasecmp($done_by, $email) !== 0)) {
        $done_by_display = \App\Core\App::html()->displayUser($done_by);
        $done_by_html = <<<HTML
                      <div class="val-done-by"><span aria-hidden="true">👤</span> Action effectuée par : {$done_by_display}</div>
            HTML;
    }

    $comment_html = '';
    if ((bool) ($v['commentaire'] ?? '')) {
        $comment = \App\Core\App::html()->escape((string) ($v['commentaire'] ?? ''));
        $comment_html = <<<HTML
                      <div class="val-comment"><span aria-hidden="true">💬</span> {$comment}</div>
            HTML;
    }

    $items_html .= <<<HTML
            <div class="val-item">
              <div class="val-icon"><span aria-hidden="true">{$icon}</span></div>
              <div class="val-content">
                <div class="val-header">
                  {$header_html}
                  <span class="{$color_cls}">
                    {$action_label}
                  </span>
                </div>
                <div class="val-detail">{$date}</div>
                {$done_by_html}
                {$comment_html}
              </div>
            </div>
        HTML;
}

return <<<HTML
      <!-- Historique des validations -->
      <div class="card">
        <h2><span aria-hidden="true">📝</span> Historique des validations</h2>
        {$items_html}
      </div>
    HTML;
