<?php
declare(strict_types=1);

namespace App\Controller;

use App\Core\App;
use App\Enum\SubmissionField;
use App\Enum\SubmissionStatus;
use App\Render\ValidationHistoryPresenter;

/**
 * Contrôleur de la page Détail d'une soumission (submission_view).
 */
final class SubmissionViewController extends BaseController
{
    public function handle(): void
    {
        $subId = trim($_GET['id'] ?? '');

        if ($subId === '' || $subId === '0') {
            // B-EXIT : utiliser redirect() pour mode 'no-exit' (tests PHPUnit)
            $this->redirect(App::html()->buildUrl('index.php?p=dashboard'));
            return;
        }

        $sub = $this->submissionRepo->findByIdWithForm($subId);

        if ($sub === null) {
            new \App\Render\ErrorRenderer()->errorPage(
                404,
                'Soumission introuvable',
                'La soumission demandée n\'existe pas ou a été supprimée.',
                'Vérifiez que l\'identifiant dans l\'adresse est correct. Retournez à votre tableau de bord pour voir vos demandes.'
            );
            return;
        }

        $data = json_decode($sub['data'], true) ?? [];
        $status = $sub['status'] ?? SubmissionStatus::EnCours->value;
        $user = App::auth()->getUser();
        $isAdmin = App::auth()->isAdminEffective();
        $isFormOwner = App::auth()->isFormOwner($sub['form_id']);

        $isValidator = false;
        if (!$isAdmin && !$isFormOwner && $sub['submitted_by'] !== $user) {
            if ($this->tokenRepo->existsForSubmissionAndEmail($subId, $user)) {
                $isValidator = true;
            } else {
                new \App\Render\ErrorRenderer()->errorPage(403, 'Accès non autorisé',
                    'Vous n\'avez pas les droits pour voir cette soumission.',
                    'Seuls l\'auteur, les validateurs et les administrateurs peuvent consulter une soumission.');
                return;
            }
        } else {
            $isValidator = $this->tokenRepo->existsForSubmissionAndEmail($subId, $user);
        }

        // Message d'action one-shot (PRG) : posé par un POST puis affiché sur le GET suivant.
        $actionMsg = (string) ($_SESSION['_flash_action'] ?? '');
        if ($actionMsg !== '') {
            unset($_SESSION['_flash_action']);
        }

        // Handle POST actions
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->security->requireCsrf();
            $action = $_POST['action'] ?? '';

            if ($action === 'cancel_submission') {
                // P0-B (audit 2026-09-18) : déléguer à TokenService::cancel() au lieu de
                // SubmissionRepository::cancelById(), qui (a) laissait les tokens actifs
                // (pas d'invalidated_at), (b) n'ajoutait pas l'entrée JSON 'Annulation',
                // (c) écrivait un audit 'submission_cancel' mensonger même quand rien
                // n'était annulé (soumission déjà clôturée). Le service porte aussi
                // l'autorisation (auteur ou admin) et le CAS anti-double-clôture.
                $result = App::token()->cancel($subId, $user);
                $_SESSION['_flash_action'] = $result['message'];
                // B-EXIT : redirect() au lieu de header()+exit
                $this->redirect(App::html()->buildUrl('index.php?p=submission_view&id=' . urlencode($subId)));
                return;
            }

            if ($action === 'delete_submission' && $isAdmin) {
                $this->submissionRepo->deleteCascade($subId);
                App::audit()->log('submission_delete', 'submission:' . $subId, 'Soumission supprimée par ' . $user);
                // B-EXIT : redirect() au lieu de header()+exit
                $this->redirect(App::html()->buildUrl('index.php?p=dashboard'));
                return;
            }
        }

        $workflowSteps = App::workflow()->getWorkflowSteps($sub['form_id']);
        $tokens = $this->tokenRepo->findDetailedWithStepsBySubmission($subId);

        $validations = [];
        $rawValidations = $data[SubmissionField::VALIDATIONS->value] ?? null;
        if (is_array($rawValidations)) {
            foreach ($rawValidations as $entry) {
                if (is_array($entry)) {
                    $validations[] = $entry;
                }
            }
        }

        // Acteur réel du token : la requête détaillée ne le sélectionne pas
        // encore, on le retrouve dans data.validations (boîte + étape + date).
        // Le destinataire de la boîte reste inchangé.
        foreach ($tokens as $tokenIndex => $tokenRow) {
            $doneBy = $tokenRow['done_by'] ?? null;
            if (is_string($doneBy) && $doneBy !== '') {
                continue;
            }
            $actor = ValidationHistoryPresenter::doneByForToken($tokenRow, $validations);
            if ($actor !== '') {
                $tokens[$tokenIndex]['done_by'] = $actor;
            }
        }
        unset($tokenRow);

        $tokensByStep = [];
        foreach ($tokens as $tk) {
            $tokensByStep[$tk['step_id']][] = $tk;
        }

        // Clôtures globales : source durable (workflow_step_closures), avec
        // repli data.validations (scope=global) si la ligne manque.
        $renderedClosures = $this->tokenRepo->findStepClosuresBySubmissionIds([$subId])[$subId] ?? [];
        $renderedClosures += ValidationHistoryPresenter::closuresFromValidations($validations);

        // Build workflow_steps for SubmissionViewRenderer
        $renderedSteps = [];
        foreach ($workflowSteps as $step) {
            $stepTokens = $tokensByStep[$step['step_id']] ?? [];
            $allDone = true;
            $hasTokens = $stepTokens !== [];
            foreach ($stepTokens as $tk) {
                if (!((bool)($tk['done_at']))) { $allDone = false; break; }
            }
            // Une étape validée globalement garde l'état validé même quand
            // tous ses tokens ont été invalidés (done_at NULL).
            $stepStatus = isset($renderedClosures[$step['step_id']])
                ? 'validated'
                : ($allDone && $hasTokens ? 'validated' : ($hasTokens ? 'current' : 'upcoming'));
            $renderedSteps[] = [
                'step_id'     => $step['step_id'],
                'step_status' => $stepStatus,
                'step_label'  => $step['step_label'],
                'ordre'       => $step['ordre'],
                'tokens'      => $stepTokens,
            ];
        }

        // CS-09 (audit 2026-07-26) : findBySubmissionWithUploader() était un faux-ami
        // (faisait juste un délégué à findBySubmission, sans JOIN sur une table
        // uploader — il n'y a pas de table users). On appelle directement la
        // méthode source, plus honnête sur l'intention.
        $attachments = $this->attachmentRepo->findBySubmission($subId);

        $validatorData = $this->submissionRepo->getValidatorDataOrdered($subId);

        // Métadonnées de champs (libellé + carte/thème) : alimente la fiche
        // verticale regroupée par `card_group` du renderer. Une seule requête,
        // aucune donnée persistée n'est modifiée.
        $fieldInfo = [];
        foreach ($this->formRepo->getFields((string) $sub['form_id']) as $formField) {
            $fieldInfo[(string) $formField['field_name']] = [
                'card_group' => (string) $formField['card_group'],
                'label'      => (string) $formField['label'],
                'field_type' => (string) $formField['field_type'],
            ];
        }

        $renderer = new \App\Render\SubmissionViewRenderer();
        $workflowHtml = $renderer->renderWorkflowDiagram($renderedSteps, $status, $renderedClosures);

        $pageCss = $renderer->pageCss();
        ob_start();
        ?>
  <?php if ($actionMsg !== ''): ?>
  <div class="msg-info" role="status" aria-live="polite"><?= App::html()->escape($actionMsg) ?></div>
  <?php endif; ?>
  <h1><span aria-hidden="true">📄</span> Détail de la soumission</h1>

  <div class="card">
    <h2><?= \App\Core\App::html()->escape($sub['form_label']) ?></h2>
    <p class="u-c-muted-fs-sm">
      Soumis par <strong><?= \App\Core\App::html()->escape($sub['submitted_by']) ?></strong> le <?= \App\Core\App::html()->escape(\App\Core\App::html()->formatDateTimeFr((string) ($sub['submitted_at'] ?? 'now'))) ?>
      <?php if ($sub['closed_at'] !== null && $sub['closed_at'] !== ''): ?>
        — Clôturé le <?= \App\Core\App::html()->escape(\App\Core\App::html()->formatDateTimeFr((string) $sub['closed_at'])) ?>
      <?php endif; ?>
    </p>
    <p><strong>Statut :</strong> <span class="badge <?= $status === SubmissionStatus::Valide->value ? 'badge-ok' : ($status === SubmissionStatus::Refuse->value ? 'badge-err' : ($status === SubmissionStatus::Annule->value ? 'badge-annule' : 'badge-warn')) ?>"><?= \App\Core\App::html()->escape($status) ?></span></p>
  </div>

  <!-- Données de la soumission -->
  <div class="card">
    <h2>Données soumises</h2>
    <table>
      <thead><tr><th>Champ</th><th>Valeur</th></tr></thead>
      <tbody>
      <?php foreach ($data as $key => $value):
        if (in_array($key, ['validations', 'submitted_at', 'closed_at'], true)) continue;
        $valStr = is_array($value) ? implode(', ', $value) : (string) $value;
      ?>
        <tr>
          <td><strong><?= \App\Core\App::html()->escape(App::html()->tJargon($key)) ?></strong></td>
          <td><?= \App\Core\App::html()->escape($valStr) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <!-- Circuit de validation -->
  <?= $workflowHtml ?>

  <!-- Pièces jointes -->
  <?php if ($attachments !== []): ?>
  <div class="card">
    <h2>Pièces jointes (<?= count($attachments) ?>)</h2>
    <table>
      <thead><tr><th>Fichier</th><th>Taille</th><th>Date</th><th>Action</th></tr></thead>
      <tbody>
      <?php foreach ($attachments as $att): ?>
        <tr>
          <td><?= \App\Core\App::html()->escape($att['original_name']) ?></td>
          <td><?= \App\Core\App::html()->escape(format_bytes((int) $att['file_size'])) ?></td>
          <td><?= \App\Core\App::html()->escape(\App\Core\App::html()->formatDateTimeFr((string) $att['uploaded_at'])) ?></td>
          <td>
            <a href="index.php?p=download&id=<?= urlencode((string) ($att['id'] ?? '')) ?>" class="btn btn-secondary u-fs-xxs-p-xxs">Télécharger</a>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

  <!-- Informations recueillies pendant l'instruction -->
  <?php if ($validatorData !== []): ?>
  <?= $renderer->renderValidatorData($validatorData, $fieldInfo, false, $subId) ?>
  <?php endif; ?>

  <!-- Actions -->
  <div class="card-actions u-mt-15">
    <a href="index.php?p=my_submissions" class="btn btn-secondary"><span aria-hidden="true">←</span> Retour</a>
    <?php if ($status === SubmissionStatus::EnCours->value && ($isAdmin || $sub['submitted_by'] === $user)): ?>
      <a href="index.php?p=confirm_action&action=cancel_submission&submission_id=<?= urlencode($subId) ?>&from=<?= urlencode('index.php?p=submission_view&id=' . $subId) ?>" class="btn btn-danger"><span aria-hidden="true">🗑</span> Annuler</a>
    <?php endif; ?>
    <?php if ($isAdmin): ?>
      <a href="index.php?p=confirm_action&action=delete_submission&submission_id=<?= urlencode($subId) ?>&from=<?= urlencode('index.php?p=dashboard') ?>" class="btn btn-danger"><span aria-hidden="true">🗑</span> Supprimer</a>
    <?php endif; ?>
      <a href="index.php?p=download&mode=export_submission&submission_id=<?= urlencode($subId) ?>" class="btn btn-secondary"><span aria-hidden="true">📥</span> Exporter JSON</a>
  </div>
<?php
        $content = (string) ob_get_clean();
        echo $this->renderPage('Détail soumission', 'submission_view', $pageCss, $content);
    }
}
