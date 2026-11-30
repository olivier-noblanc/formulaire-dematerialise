<?php

declare(strict_types=1);
/**
 * @var list<array{field_name?: string, field_label?: string, value?: string, filled_by_email?: string, step_label?: string, filled_at?: string}>  $validator_data_rows
 * @var array<string, array{label?: string}>                                                                                                     $field_info
 * @var bool                                                                                                                                     $can_edit
 * @var string                                                                                                                                   $sub_id
 */
if ($validator_data_rows === []) {
    return '';
}

$items_html = '';
foreach ($validator_data_rows as $validator_data_row) {
    $field_name = (string) ($validator_data_row['field_name'] ?? '');
    $label = isset($field_info[$field_name])
        ? t_jargon((string) ($field_info[$field_name]['label'] ?? $validator_data_row['field_label'] ?? $field_name))
        : t_jargon((string) ($validator_data_row['field_label'] ?? $field_name));
    $label_h = \App\Core\App::html()->escape($label);
    $value_raw = (string) ($validator_data_row['value'] ?? '');
    $display_val = \App\Core\App::html()->escape($value_raw);

    $by_email  = $validator_data_row['filled_by_email'] ?? '';
    $step_lab  = $validator_data_row['step_label'] ?? '';
    $filled_at = $validator_data_row['filled_at'] ?? '';

    $audit_parts   = [];
    if ($by_email !== '') {
        $audit_parts[] = 'Renseigné par ' . \App\Core\App::html()->displayUser($by_email);
    }
    if ($step_lab !== '') {
        $audit_parts[] = 'étape : ' . \App\Core\App::html()->escape(t_jargon($step_lab));
    }
    if ($filled_at !== '') {
        // filled_at est en UTC — formatDateTimeFr() convertit vers Europe/Paris.
        $formatted_filled_at = \App\Core\App::html()->formatDateTimeFr($filled_at);
        if ($formatted_filled_at !== '') {
            $audit_parts[] = 'le ' . \App\Core\App::html()->escape($formatted_filled_at);
        }
    }
    $audit_line = $audit_parts === []
        ? ''
        : '<div class="validator-trace">' . implode(' — ', $audit_parts) . '</div>';

    if ($can_edit) {
        $csrf         = \App\Core\App::security()->csrfField();
        $sub_id_h     = \App\Core\App::html()->escape($sub_id);
        $fname_h      = \App\Core\App::html()->escape($field_name);
        $value_input  = \App\Core\App::html()->escape($value_raw);
        $value_block = <<<HTML
                      <form method="POST" class="flex-gap5-mt-2">
                        {$csrf}
                        <input type="hidden" name="action" value="update_validator_field">
                        <input type="hidden" name="sub_id" value="{$sub_id_h}">
                        <input type="hidden" name="field_name" value="{$fname_h}">
                        <input type="text" name="value" value="{$value_input}" aria-label="Valeur du champ" class="flex">
                        <button type="submit" class="btn btn-secondary btn-xs-3"><span aria-hidden="true">✏️</span> Modifier</button>
                      </form>
            HTML;
    } else {
        $value_block = <<<HTML
                      <div class="data-value">{$display_val}</div>
            HTML;
    }

    $items_html .= <<<HTML
                <div class="data-item validator-data-item">
                  <div class="data-label"><span class="validator-data-caption">Question</span>{$label_h}</div>
                  <div class="validator-answer-label">Réponse</div>
                  {$value_block}
                  <div class="hint-muted">{$audit_line}</div>
                </div>
        HTML;
}

$edit_hint = $can_edit
    ? '<p class="hint mb-1-2">Informations saisies par les validateurs au cours du circuit. <strong>Vous pouvez modifier ces champs.</strong></p>'
    : '<p class="hint mb-1-2">Informations saisies par les validateurs au cours du circuit.</p>';

return <<<HTML
      <!-- Informations recueillies pendant l'instruction (filled_by='validator') -->
      <div class="card u-bor" id="validator-data">
        <h2><span aria-hidden="true">📝</span> Informations recueillies pendant l’instruction</h2>
        {$edit_hint}
        <div class="data-grid">
          {$items_html}
        </div>
      </div>
    HTML;
