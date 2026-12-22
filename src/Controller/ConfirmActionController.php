<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\App;

/**
 * Contrôleur de la page de confirmation pour les actions destructrices.
 */
final class ConfirmActionController extends BaseController
{
    public function handle(): void
    {
        $action = (string) ($_GET['action'] ?? '');
        $from   = $this->safeRelativeUrl($_GET['from'] ?? '');

        $actionsConfig = [
            'cancel_submission' => [
                'label'       => 'Annuler une soumission',
                'description' => 'Voulez-vous vraiment annuler la soumission',
                'params'      => ['submission_id'],
                'param_label' => 'soumission',
                'danger'      => true,
            ],
            'regenerate_token' => [
                'label'       => 'Régénérer un token',
                'description' => 'Voulez-vous vraiment régénérer le token pour',
                'params'      => ['token_id'],
                'param_label' => 'token',
                'danger'      => false,
            ],
            'delete_rule' => [
                'label'       => 'Supprimer une règle d\'alerte',
                'description' => 'Voulez-vous vraiment supprimer cette règle d\'alerte',
                'params'      => ['rule_id'],
                'param_label' => 'règle',
                'danger'      => true,
            ],
            'delete_alert_log' => [
                'label'       => 'Supprimer une entrée de journal',
                'description' => 'Voulez-vous vraiment supprimer cette entrée du journal d\'alertes',
                'params'      => ['log_id'],
                'param_label' => 'entrée',
                'danger'      => true,
            ],
            'remove_admin' => [
                'label'       => 'Retirer les droits administrateur',
                'description' => 'Voulez-vous vraiment retirer les droits administrateur de',
                'params'      => ['email'],
                'param_label' => 'admin',
                'danger'      => true,
            ],
            'remove_owner' => [
                'label'       => 'Retirer un propriétaire de formulaire',
                'description' => 'Voulez-vous vraiment retirer ce propriétaire',
                // Audit 2026-11-26 : le renderer envoyait name="id" alors que
                // AdminRecipientHandler::handleDeleteOwner() lit $_POST['owner_id']
                // → « Paramètres manquants » à chaque confirmation. Le nom du
                // champ POST doit être owner_id, comme le lit le handler.
                'params'      => ['owner_id', 'form_id'],
                'param_label' => 'propriétaire',
                'danger'      => true,
            ],
            'delete_submission' => [
                'label'       => 'Supprimer définitivement une demande',
                'description' => 'Voulez-vous vraiment supprimer DÉFINITIVEMENT cette demande ? Cette action est irréversible. Toutes les données (tokens, pièces jointes, historique) seront perdues.',
                'params'      => ['submission_id'],
                'param_label' => 'soumission',
                'danger'      => true,
            ],
            'delete_recipient' => [
                'label'       => 'Retirer un destinataire d\'une étape',
                'description' => 'Voulez-vous vraiment retirer ce destinataire de l\'étape ?',
                'params'      => ['recipient_id'],
                'param_label' => 'destinataire',
                'danger'      => true,
            ],
        ];

        if (!isset($actionsConfig[$action])) {
            $this->redirect(App::html()->buildUrl('index.php'));
        }

        $config = $actionsConfig[$action];

        foreach ($config['params'] as $param) {
            if (!((bool)($_GET[$param]))) {
                $this->redirect(App::html()->buildUrl('index.php'));
            }
        }

        // B-02-1 fix (audit 2026-07-26) : requireCsrf() était appelé sur GET, ce qui
        // cassait la page de confirmation en production (CSRF token absent des URLs
        // de redirection qui pointent vers cette page). Le CSRF est vérifié sur le
        // POST final (dans les controllers qui exécutent l'action), pas sur l'affichage
        // de la page de confirmation. En TEST_MODE, requireCsrf est no-op donc le bug
        // était invisible à la suite de tests.
        // $this->security->requireCsrf(); // ← retiré

        $confirmMessage = $config['description'];
        $detailText = '';
        $extraHtml = '';

        switch ($action) {
            case 'cancel_submission':
                $subId = trim($_GET['submission_id']);
                $detailText = '#' . \App\Core\App::html()->escape($subId) . ' ?';
                break;
            case 'regenerate_token':
                $tokenId = trim($_GET['token_id']);
                $tokInfo = App::getInstance()->get(\App\Repository\TokenRepository::class)->findEmailAndStepLabelById($tokenId);
                if ($tokInfo !== null && $tokInfo !== []) {
                    $detailText = App::html()->displayUser($tokInfo['email']) . ' (étape : ' . \App\Core\App::html()->escape($tokInfo['step_label']) . ') ?';
                } else {
                    $detailText = 'token #' . \App\Core\App::html()->escape($tokenId) . ' ?';
                }
                break;
            case 'delete_rule':
                $ruleId = trim($_GET['rule_id']);
                $ruleLabel = App::getInstance()->get(\App\Repository\AlertRepository::class)->findLabelById($ruleId);
                $detailText = $ruleLabel !== null ? '"' . \App\Core\App::html()->escape($ruleLabel) . '" ( #' . \App\Core\App::html()->escape($ruleId) . ') ?' : '#' . \App\Core\App::html()->escape($ruleId) . ' ?';
                break;
            case 'delete_alert_log':
                $logId = trim($_GET['log_id']);
                $detailText = '#' . \App\Core\App::html()->escape($logId) . ' ?';
                break;
            case 'remove_admin':
                $email = $_GET['email'];
                $detailText = \App\Core\App::html()->escape($email) . ' ?';
                break;
            case 'remove_owner':
                $ownerId = trim($_GET['owner_id']);
                $owEmail = App::getInstance()->get(\App\Repository\FormRepository::class)->findOwnerEmailById($ownerId);
                $detailText = ($owEmail !== null && $owEmail !== '') ? App::html()->displayUser($owEmail) . ' ?' : '#' . \App\Core\App::html()->escape($ownerId) . ' ?';
                break;
            case 'delete_submission':
                $subId = trim($_GET['submission_id']);
                $detailText = '#' . \App\Core\App::html()->escape(substr($subId, 0, 8)) . ' ?';
                break;
            case 'delete_recipient':
                $recipientId = trim((string) ($_GET['recipient_id'] ?? ''));
                $recipient = App::getInstance()->get(\App\Repository\FormRepository::class)->findRecipientById($recipientId);
                $recipientEmail = $recipient['email'] ?? '';
                $detailText = $recipientEmail !== ''
                    ? \App\Core\App::html()->escape($recipientEmail) . ' ?'
                    : '#' . \App\Core\App::html()->escape($recipientId) . ' ?';
                $extraHtml = '<p>Retirer ce destinataire supprime son accès pour les prochaines demandes. '
                    . 'Les validations déjà effectuées et l\'historique sont conservés dans tous les cas.</p>'
                    . '<label><input type="checkbox" name="invalidate_active" value="1">'
                    . '<span>Invalider aussi les liens actifs de ce destinataire sur les demandes en cours : '
                    . 'les jetons en attente deviendront inutilisables et les notifications non envoyées seront annulées.</span></label>'
                    . '<p>Décoché : les liens déjà envoyés restent valides ; seules les prochaines demandes sont concernées.</p>';
                if ($recipientEmail !== '' && \App\Validation\RecipientAddress::isDynamic($recipientEmail)) {
                    $extraHtml .= '<p>Destinataire dynamique : l\'invalidation des jetons existants n\'est pas automatique '
                        . '(adresse résolue demande par demande).</p>';
                }
                break;
        }

        $cancelUrl = $from;
        $postUrl = $from;
        if ($action === 'remove_owner' && isset($_GET['form_id'])) {
            $postUrl = 'index.php?p=admin_forms&form_id=' . urlencode((string) ($_GET['form_id'] ?? '')) . '#owners';
            $cancelUrl = $postUrl;
        } elseif ($action === 'delete_recipient') {
            $postUrl = 'index.php?p=admin_forms&form_id=' . urlencode((string) ($_GET['form_id'] ?? ''));
            $stepId = (string) ($_GET['step_id'] ?? '');
            $cancelUrl = $stepId !== '' ? $postUrl . '#step-' . urlencode($stepId) : $postUrl;
        } elseif ($action === 'delete_submission') {
            // Bug signalé 2026-07-29 : postUrl retombait sur $from (souvent
            // index.php?p=dashboard, qui ne gère pas delete_submission en POST) au
            // lieu de submission_view (seul endroit où deleteCascade() est appelé,
            // cf. SubmissionViewController). Suppression silencieuse sans effet.
            $postUrl = 'index.php?p=submission_view&id=' . urlencode(trim($_GET['submission_id'] ?? ''));
        } elseif ($action === 'remove_admin') {
            // Même bug : aucun from= n'est fourni par le lien (AdminAccessController),
            // postUrl retombait donc sur index.php (page d'accueil), qui ne gère
            // pas remove_admin en POST — seul admin_access le fait.
            $postUrl = 'index.php?p=admin_access';
        } elseif ($action === 'delete_rule') {
            // Non utilisée via ce lien dans l'UI actuelle (AdminAlertsRenderer
            // poste directement sur admin_alerts, sans passer par confirm_action),
            // mais restait routable via $from sans garantie si quelqu'un
            // construit l'URL confirm_action à la main — même bug que ci-dessus.
            $postUrl = 'index.php?p=admin_alerts';
        } elseif ($action === 'delete_alert_log') {
            $postUrl = 'index.php?p=admin_alerts';
        }

        $content = \App\Render\ConfirmActionRenderer::content($action, $config, $confirmMessage, $detailText, $cancelUrl, $postUrl, $_GET, $extraHtml);
        echo $this->renderPage('Confirmation — ' . \App\Core\App::html()->escape($config['label']), 'dashboard', '', $content);
    }

    private function safeRelativeUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return 'index.php';
        }
        if (preg_match('#^(https?:)?//#i', $url) === 1) {
            return 'index.php';
        }
        if (preg_match('#^(javascript|data|file):#i', $url) === 1) {
            return 'index.php';
        }
        if (preg_match('/^[a-zA-Z0-9_\-]+\.php/', $url) !== 1) {
            return 'index.php';
        }
        return $url;
    }
}
