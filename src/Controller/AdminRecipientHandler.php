<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\App;
use App\Validation\RecipientAddress;

/**
 * Handlers pour les destinataires d'étape et propriétaires de formulaire.
 */
final class AdminRecipientHandler
{
    /**
     * @return array{error?: string, redirect?: string}
     */
    public static function handleAddRecipient(string $get_form_id): array
    {
        [$step_id, $err] = AdminFormsHandlers::postStepId();
        if ($err !== null) {
            return ['error' => $err];
        }
        $email = trim($_POST['email'] ?? '');
        if ($step_id === '' || $step_id === '0' || ($email === '' || $email === '0')) {
            return ['error' => 'L\'étape et le courriel sont requis.'];
        }
        $is_dynamic = RecipientAddress::isDynamic($email);
        if (!RecipientAddress::isValid($email)) {
            return ['error' => 'Le destinataire "' . \App\Core\App::html()->escape($email) . '" n\'est ni une adresse email valide ni une référence dynamique {{field_name}}. Format attendu : prenom.nom@' . App::settings()->get('email_domain', 'exemple.invalid') . ' ou {{nom_du_champ}}'];
        }
        try {
            // Choix explicite : propager (ou non) le nouveau destinataire aux
            // demandes déjà en cours sur ce formulaire. Case décochée = aucune
            // propagation, seul le circuit futur est modifié.
            $apply_active = (string) ($_POST['apply_active'] ?? '') === '1';
            $sync = App::workflow()->addStepRecipient($step_id, $email, $apply_active);
            $label = $is_dynamic ? "Destinataire dynamique $email ajouté" : "Destinataire $email ajouté";
            if ($apply_active) {
                $label .= ' ; demandes en cours : ' . $sync['created'] . ' jeton(s) créé(s), '
                    . $sync['skipped'] . ' ignorée(s)';
            }
            App::audit()->log('recipient_add', 'step:' . $step_id, $label);
            $query = $apply_active
                ? '&sync_created=' . $sync['created'] . '&sync_skipped=' . $sync['skipped']
                : '';
            return ['redirect' => 'index.php?p=admin_forms&form_id=' . urlencode($get_form_id) . $query . '#step-' . urlencode($step_id)];
        } catch (\PDOException $e) {
            // @silent-ok: fallback returns user-facing error
            error_log('handleAddRecipient error: ' . $e->getMessage());
            return ['error' => 'Une erreur technique est survenue.'];
        }
    }

    /**
     * @return array{error?: string, redirect?: string}
     */
    public static function handleDeleteRecipient(string $get_form_id): array
    {
        [$recipient_id, $err] = AdminFormsHandlers::postUuid('recipient_id', 'de destinataire');
        if ($err !== null) {
            return ['error' => $err];
        }
        try {
            // Choix explicite : invalider (ou non) les jetons encore en attente du
            // destinataire sur les demandes en cours. Case décochée = jetons
            // conservés, historique et validations déjà faites jamais modifiés.
            $invalidate_active = (string) ($_POST['invalidate_active'] ?? '') === '1';
            $result = App::workflow()->removeStepRecipient($recipient_id, $invalidate_active);
            $anchor = $result['step_id'] !== '' ? '#step-' . urlencode($result['step_id']) : '#workflow';
            if ($result['removed']) {
                $label = "Destinataire retiré de l'étape";
                if ($invalidate_active) {
                    $label .= $result['dynamic']
                        ? ' ; destinataire dynamique : jetons non invalidés automatiquement (adresse résolue par demande)'
                        : ' ; ' . $result['invalidated'] . ' jeton(s) en attente invalidé(s) sur les demandes en cours';
                } else {
                    $label .= ' ; jetons existants conservés';
                }
                App::audit()->log('recipient_remove', 'step:' . $result['step_id'], $label);
            }
            $query = $invalidate_active
                ? '&sync_invalidated=' . $result['invalidated'] . '&sync_dynamic=' . ($result['dynamic'] ? '1' : '0')
                : '';
            return ['redirect' => 'index.php?p=admin_forms&form_id=' . urlencode($get_form_id) . $query . $anchor];
        } catch (\PDOException $e) {
            // @silent-ok: fallback returns user-facing error
            error_log('handleDeleteRecipient error: ' . $e->getMessage());
            return ['error' => 'Une erreur technique est survenue.'];
        }
    }

    /**
     * Définit l'adresse du collecteur email de l'étape.
     *
     * Le collecteur est stocké dans `steps.collector_email`, hors de
     * `step_recipients` : aucun jeton, aucune relance, aucune validation.
     * Adresse statique uniquement (aucune référence dynamique {{...}}).
     *
     * @return array{error?: string, redirect?: string}
     */
    public static function handleSaveStepCollectorEmail(): array
    {
        [$step_id, $err] = AdminFormsHandlers::postStepId();
        if ($err !== null) {
            return ['error' => $err];
        }
        [$form_id, $form_err] = AdminFormsHandlers::postFormId();
        if ($form_err !== null) {
            return ['error' => $form_err];
        }
        $email = trim((string) ($_POST['collector_email'] ?? ''));
        if ($email === '' || $email === '0') {
            return ['error' => 'L\'adresse du collecteur email est requise.'];
        }
        if (RecipientAddress::isDynamic($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return ['error' => 'L\'adresse du collecteur email "' . \App\Core\App::html()->escape($email) . '" n\'est pas valide. Une adresse email statique est requise (aucune référence dynamique). Format attendu : prenom.nom@' . App::settings()->get('email_domain', 'exemple.invalid')];
        }
        try {
            $repo = App::getInstance()->get(\App\Repository\FormRepository::class);
            $repo->setStepCollectorEmail($step_id, $email);
            App::audit()->log('step_collector_email_set', 'step:' . $step_id, "Collecteur email $email défini pour l'étape");
            return ['redirect' => 'index.php?p=admin_forms&form_id=' . urlencode($form_id) . '#step-' . urlencode($step_id)];
        } catch (\PDOException $e) {
            // @silent-ok: fallback returns user-facing error
            error_log('handleSaveStepCollectorEmail error: ' . $e->getMessage());
            return ['error' => 'Une erreur technique est survenue.'];
        }
    }

    /**
     * Retire le collecteur email de l'étape (efface la colonne).
     *
     * @return array{error?: string, redirect?: string}
     */
    public static function handleDeleteStepCollectorEmail(): array
    {
        [$step_id, $err] = AdminFormsHandlers::postStepId();
        if ($err !== null) {
            return ['error' => $err];
        }
        [$form_id, $form_err] = AdminFormsHandlers::postFormId();
        if ($form_err !== null) {
            return ['error' => $form_err];
        }
        try {
            $repo = App::getInstance()->get(\App\Repository\FormRepository::class);
            $repo->setStepCollectorEmail($step_id, '');
            App::audit()->log('step_collector_email_remove', 'step:' . $step_id, 'Collecteur email retiré de l\'étape');
            return ['redirect' => 'index.php?p=admin_forms&form_id=' . urlencode($form_id) . '#step-' . urlencode($step_id)];
        } catch (\PDOException $e) {
            // @silent-ok: fallback returns user-facing error
            error_log('handleDeleteStepCollectorEmail error: ' . $e->getMessage());
            return ['error' => 'Une erreur technique est survenue.'];
        }
    }

    /**
     * @return array{error?: string, redirect?: string}
     */
    public static function handleAddOwner(): array
    {
        [$form_id, $err] = AdminFormsHandlers::postFormId();
        if ($err !== null) {
            return ['error' => $err];
        }
        $owner_email = trim($_POST['owner_email'] ?? '');
        if ($owner_email === '' || $owner_email === '0') {
            return ['error' => 'Le courriel du propriétaire est requis.'];
        }
        if (filter_var($owner_email, FILTER_VALIDATE_EMAIL) === false) {
            return ['error' => 'L\'adresse courriel "' . \App\Core\App::html()->escape($owner_email) . '" n\'est pas valide. Format attendu : prenom.nom@' . App::settings()->get('email_domain', 'exemple.invalid') . ''];
        }
        try {
            $repo = App::getInstance()->get(\App\Repository\FormRepository::class);
            $repo->createOwnerById($form_id, $owner_email);
            App::audit()->log('owner_add', 'form:' . $form_id, "Propriétaire $owner_email ajouté");
            return ['redirect' => 'index.php?p=admin_forms&form_id=' . urlencode($form_id) . '#owners'];
        } catch (\PDOException $e) {
            // @silent-ok: fallback returns user-facing error
            error_log('handleAddOwner error: ' . $e->getMessage());
            return ['error' => 'Une erreur technique est survenue.'];
        }
    }

    /**
     * @return array{error?: string, redirect?: string}
     */
    public static function handleDeleteOwner(): array
    {
        // La page de confirmation (confirm_action) poste `owner_id`
        // (params ['owner_id','form_id'] dans ConfirmActionController) ; le
        // renderer envoyait auparavant `id` : le retrait échouait toujours
        // (« paramètres manquants »). `id` reste accepté en repli pour les
        // appels directs hérités, `owner_id` restant prioritaire.
        [$owner_id, $owner_err] = AdminFormsHandlers::postUuid('owner_id', 'de propriétaire', 'id');
        if ($owner_err !== null) {
            return ['error' => $owner_err];
        }
        [$form_id, $form_err] = AdminFormsHandlers::postFormId();
        if ($form_err !== null) {
            return ['error' => $form_err];
        }
        try {
            $repo = App::getInstance()->get(\App\Repository\FormRepository::class);
            $repo->deleteOwnerById($owner_id);
            App::audit()->log('owner_remove', 'form:' . $form_id, 'Propriétaire retiré');
            return ['redirect' => App::html()->buildUrl('index.php?p=admin_forms&form_id=' . urlencode($form_id) . '#owners')];
        } catch (\PDOException $e) {
            // @silent-ok: fallback returns user-facing error
            error_log('handleDeleteOwner error: ' . $e->getMessage());
            return ['error' => 'Une erreur technique est survenue.'];
        }
    }
}
