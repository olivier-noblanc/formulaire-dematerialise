<?php if (is_array($d) && isset($d[\App\Enum\SubmissionField::VALIDATIONS->value]) && is_array($d[\App\Enum\SubmissionField::VALIDATIONS->value])): ?>
      <h3 class="u-mt-0-mb-1">Historique des validations</h3>
  <?php foreach ($d[\App\Enum\SubmissionField::VALIDATIONS->value] as $validation):
      if (!is_array($validation)) {
          continue;
      }
      $is_global  = \App\Render\ValidationHistoryPresenter::isGlobal($validation);
      $action     = (string) ($validation['action'] ?? '');
      $is_valide  = $is_global || ($action === \App\Enum\ValidationAction::Valider->value);
      $is_annule  = $action === \App\Enum\ValidationAction::Annule->value;
      $color_class = $is_valide ? 'text-success' : ($is_annule ? 'text-annule' : 'text-danger');
      $icon       = $is_valide ? '✅' : ($is_annule ? '⚠️' : '❌');
      $label      = $is_global
          ? 'Étape validée globalement'
          : ($is_valide ? 'Validé' : ($is_annule ? 'Annulé' : 'Refusé'));

      $step_label_raw = \App\Render\ValidationHistoryPresenter::stepLabel($validation);
      if ($step_label_raw === '' && $is_global) {
          $step_label_raw = \App\Render\ValidationHistoryPresenter::GLOBAL_LABEL;
      }
      $step_label = \App\Core\App::html()->escape($step_label_raw);

      // Destinataire de la boîte uniquement s'il existe : une validation
      // globale n'a pas d'email, aucun tiret ni email vide n'est affiché.
      $email_raw = (string) ($validation['email'] ?? '');
      $email     = $email_raw !== '' ? \App\Core\App::html()->displayUser($email_raw) : '';

      // Acteur réel (done_by), jamais le destinataire par défaut. Pour une
      // annulation de soumission, l'acteur est historisé dans `email`.
      $actor = \App\Render\ValidationHistoryPresenter::actor($validation);
      if ($is_annule && $actor === '') {
          $cancelled_by = trim((string) ($validation['email'] ?? ''));
          $actor = $cancelled_by !== 'system' ? $cancelled_by : '';
      }
      $actor_html = '';
      if ($is_global) {
          $actor_html = $actor !== ''
              ? \App\Core\App::html()->displayUser($actor)
              : \App\Core\App::html()->escape(\App\Render\ValidationHistoryPresenter::UNKNOWN_ACTOR);
      } elseif ($actor !== '' && ($is_annule || strcasecmp($actor, $email_raw) !== 0)) {
          $actor_html = \App\Core\App::html()->displayUser($actor);
      }

      $comment    = '';
      if ((bool) ($validation['commentaire'] ?? '')) {
          $c = \App\Core\App::html()->escape((string) $validation['commentaire']);
          $comment = "<br><em>Commentaire :</em> {$c}";
      }
      // validations[].date est en UTC (gmdate) — interprétation UTC explicite.
      $raw_date    = is_string($validation['date'] ?? null) ? $validation['date'] : '';
      $val_date_ts = $raw_date !== '' ? strtotime($raw_date . ' UTC') : false;
      $date        = $val_date_ts !== false ? \App\Core\App::html()->escape(date('d/m/Y à H:i', $val_date_ts)) : '—';
      ?>
      <div class="validation-item">
        <strong><?= $step_label ?></strong><?php if ($email !== ''): ?> - <?= $email ?><?php endif ?> -
        <span class="<?= $color_class ?>">
          <span aria-hidden="true"><?= $icon ?></span> <?= $label ?>
        </span>
        <?php if ($actor_html !== ''): ?>
        <br><span class="val-done-by"><span aria-hidden="true">👤</span> Traité par : <?= $actor_html ?></span>
        <?php endif ?>
        <?= $comment ?>
        <br><small><?= $date ?></small>
      </div>
  <?php endforeach ?>
      <hr class="u-m-1rem-0">
<?php endif ?>

      <?= $form_data_html ?>

<?php if ($status === \App\Enum\SubmissionStatus::EnCours->value): ?>
      <hr class="u-m-1rem-0">
      <div class="u-d-flex-gap-05-fw-wrap">
<?php if (\App\Core\App::auth()->isAdminEffective()): ?>
  <?php foreach ($tokens as $token):
      if ((bool) ($token['done_at'])) {
          continue;
      }
      $tid   = \App\Core\App::html()->escape((string) ($token['id'] ?? ''));
      $temail = \App\Core\App::html()->escape((string) ($token['email'] ?? ''));
      ?>
        <form method="POST" class="u-d-inline">
          <?= \App\Core\App::security()->csrfField() ?>
          <input type="hidden" name="action" value="remind_one">
          <input type="hidden" name="token_id" value="<?= $tid ?>">
          <button type="submit" class="btn btn-secondary u-fs-xxs-p-xs2"><span aria-hidden="true">📧</span> Rappeler <?= $temail ?></button>
        </form>
        <form method="POST" class="u-d-inline">
          <?= \App\Core\App::security()->csrfField() ?>
          <input type="hidden" name="action" value="regenerate_token">
          <input type="hidden" name="token_id" value="<?= $tid ?>">
          <button type="submit" class="btn btn-secondary u-fs-xxs-p-xs2"><span aria-hidden="true">🔄</span> Régénérer <?= $temail ?></button>
        </form>
  <?php endforeach ?>
<?php endif ?>
        <a href="<?= $cancel_url ?>" class="btn btn-danger u-fs-xxs-p-xs-td-none"><span aria-hidden="true">🗑</span> Annuler</a>
      </div>
<?php endif ?>
