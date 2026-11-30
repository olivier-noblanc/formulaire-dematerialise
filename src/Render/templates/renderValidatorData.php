<?php

declare(strict_types=1);
/**
 * Fiche verticale des informations recueillies pendant l’instruction.
 *
 * Une seule colonne : un bandeau par thème (`card_group`), une carte teintée
 * par réponse. La hiérarchie est portée par le CSS, pas par des libellés
 * « Question » / « Réponse » : le libellé du champ passe au-dessus, en
 * discret, la valeur est mise en avant.
 *
 * La traçabilité (personne, étape, date) n'apparaît que dans un tooltip CSS
 * (survol + focus clavier), déclenché par une icône ℹ explicite reliée au
 * panneau par `aria-describedby`. Aucune métadonnée → aucune icône.
 *
 * Les libellés et valeurs sont échappés ici ; `items[].trace` est déjà du
 * HTML échappé partie par partie par SubmissionViewRenderer.
 *
 * @var list<array{name: string, items: list<array{field_name: string, label: string, value: string, value_display: string, field_type: string, trace: string, trace_id: string}>}> $validator_groups
 * @var bool   $can_edit
 * @var string $sub_id
 */
if ($validator_groups === []) {
    return '';
}

$h = \App\Core\App::html();
$can_edit = (bool) $can_edit;
$sub_id_h = $h->escape($sub_id);

$groups_html = '';
foreach ($validator_groups as $validator_group) {
    $group_h = $h->escape((string) $validator_group['name']);

    /** @var list<string> $item_blocks */
    $item_blocks = [];
    foreach ($validator_group['items'] as $item) {
        $label_h      = $h->escape((string) $item['label']);
        $field_name_h = $h->escape((string) $item['field_name']);
        $value_raw    = (string) $item['value'];
        $value_display = (string) $item['value_display'];
        $field_type = (string) $item['field_type'];
        $trace_html   = (string) $item['trace'];
        $trace_id_h   = $h->escape((string) $item['trace_id']);

        if ($can_edit) {
            $csrf        = \App\Core\App::security()->csrfField();
            $value_input = $h->escape($value_raw);
            $answer_html = <<<HTML
            <form method="POST" class="validator-answer-form">
              {$csrf}
              <input type="hidden" name="action" value="update_validator_field">
              <input type="hidden" name="sub_id" value="{$sub_id_h}">
              <input type="hidden" name="field_name" value="{$field_name_h}">
              <input type="text" name="value" value="{$value_input}" aria-label="Valeur du champ" class="validator-answer-input">
              <button type="submit" class="btn btn-secondary btn-xs-3"><span aria-hidden="true">✏️</span> Modifier</button>
            </form>
            HTML;
        } else {
            $value_h = $h->escape($value_display);
            $value_class = $field_type === 'checkbox'
                ? ($value_display === '✓' ? ' validator-checkbox-yes' : ' validator-checkbox-no')
                : '';
            $answer_html = <<<HTML
            <div class="validator-answer-value{$value_class}">{$value_h}</div>
            HTML;
        }

         $trace_block = $trace_html === ''
             ? ''
             : <<<HTML
             <span class="validator-trace">
               <span class="validator-trace-trigger" tabindex="0" role="img" aria-label="Traçabilité de la réponse" aria-describedby="{$trace_id_h}"><span aria-hidden="true">ℹ</span></span>
               <span class="validator-trace-tip" id="{$trace_id_h}" role="tooltip">{$trace_html}</span>
             </span>
             HTML;

        $item_blocks[] = <<<HTML
           <div class="validator-data-item">
             <div class="validator-question">{$trace_block}{$label_h}</div>
             {$answer_html}
           </div>
        HTML;
    }
    $items_html = $item_blocks === [] ? '' : implode("\n", $item_blocks) . "\n";

    // Conteneurs assemblés par concaténation : les heredocs imbriqués
    // imposent une indentation de fermeture qui décale le bloc interpolé.
    $groups_html .= "      <section class=\"validator-group\">\n"
        . "        <h3 class=\"validator-group-title\">{$group_h}</h3>\n"
        . "        <div class=\"validator-group-body\">\n"
        . $items_html
        . "        </div>\n"
        . "      </section>\n";
}

$edit_hint = $can_edit
    ? '<p class="hint mb-1-2">Réponses saisies par les validateurs au cours du circuit, classées par thème. <strong>Vous pouvez modifier ces champs.</strong></p>'
    : '<p class="hint mb-1-2">Réponses saisies par les validateurs au cours du circuit, classées par thème.</p>';

return "      <!-- Informations recueillies pendant l'instruction (filled_by='validator') -->\n"
        . "      <div class=\"card u-bor\" id=\"validator-data\">\n"
        . "        <h2><span aria-hidden=\"true\">📝</span> Informations recueillies pendant l’instruction</h2>\n"
        . "        {$edit_hint}\n"
        . "        <div class=\"validator-groups\">\n"
        . $groups_html
        . "        </div>\n"
        . "      </div>\n";
