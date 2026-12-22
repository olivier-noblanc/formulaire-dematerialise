<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\App;

/**
 * Handlers CRUD pour les formulaires (add, update, delete, duplicate).
 */
final class AdminFormCrudHandler
{
    /**
     * @return array{error: string}|array{redirect: string}
     */
    public static function handleAddForm(): array
    {
        $label = trim($_POST['label'] ?? '');
        $description = trim($_POST['description'] ?? '');
        if ($label === '' || $label === '0') {
            return ['error' => 'Le libellé est requis.'];
        }
        try {
            $repo = App::getInstance()->get(\App\Repository\FormRepository::class);
            $slug = \generate_slug($label);
            $newFormId = $repo->create(['label' => $label, 'slug' => $slug, 'description' => $description, 'relance_delai_h' => 48, 'relance_max' => 3]);
            $repo->createOwnerById($newFormId, App::auth()->getUser());
            App::audit()->log('form_create', 'form:' . $newFormId, "Formulaire '$label' créé (slug auto: $slug)");
            return ['redirect' => 'index.php?p=admin_forms&form_id=' . urlencode($newFormId)];
        } catch (\PDOException $e) {
            // @silent-ok: fallback returns user-facing error
            error_log('handleAddForm error: ' . $e->getMessage());
            return ['error' => 'Une erreur technique est survenue.'];
        }
    }

    /**
     * @return array{error: string, form_id?: string}|array{redirect: string}
     */
    public static function handleUpdateForm(): array
    {
        [$form_id, $err] = AdminFormsHandlers::postFormId();
        if ($err !== null) {
            return ['error' => $err, 'form_id' => ''];
        }
        $label = trim($_POST['label'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $actif = isset($_POST['actif']) ? 1 : 0;
        if ($label === '' || $label === '0') {
            return ['error' => 'Le libellé est requis.'];
        }
        // Paramètres de relance (section dédiée, séparée du formulaire d'infos) :
        // ne sont validés que si présents dans le POST, pour ne pas casser la
        // mise à jour des informations générales du formulaire.
        $relance_delai_h = null;
        $relance_max = null;
        if (isset($_POST['relance_delai_h']) || isset($_POST['relance_max'])) {
            $relance_delai_h = filter_var($_POST['relance_delai_h'] ?? null, FILTER_VALIDATE_INT);
            if ($relance_delai_h === false || $relance_delai_h < 1 || $relance_delai_h > 720) {
                return ['error' => 'Le délai de relance doit être entre 1 et 720 heures.', 'form_id' => $form_id];
            }
            $relance_max = filter_var($_POST['relance_max'] ?? null, FILTER_VALIDATE_INT);
            if ($relance_max === false || $relance_max < 0 || $relance_max > 20) {
                return ['error' => 'Le nombre de relances doit être entre 0 et 20.', 'form_id' => $form_id];
            }
        }
        try {
            $repo = App::getInstance()->get(\App\Repository\FormRepository::class);
            $slug = \generate_slug($label, $form_id);
            $data = ['slug' => $slug, 'label' => $label, 'description' => $description, 'actif' => $actif];
            if ($relance_delai_h !== null && $relance_max !== null) {
                $data['relance_delai_h'] = $relance_delai_h;
                $data['relance_max'] = $relance_max;
            }
            // Option de formulaire : validation globale d'étape. Le marqueur
            // caché évite d'écraser la valeur quand un autre formulaire POST
            // (relances, import…) ne porte pas la case. Case absente = 0.
            $globalFlagPosted = isset($_POST['allow_global_step_validation_present']);
            $globalFlag = isset($_POST['allow_global_step_validation']) ? 1 : 0;
            if ($globalFlagPosted) {
                $data['allow_global_step_validation'] = $globalFlag;
            }
            $repo->update($form_id, $data);
            $auditDetail = "Formulaire '$label' mis à jour";
            if ($globalFlagPosted) {
                $auditDetail .= ';allow_global_step_validation=' . $globalFlag;
            }
            App::audit()->log('form_update', 'form:' . $form_id, $auditDetail);
            return ['redirect' => 'index.php?p=admin_forms&form_id=' . urlencode($form_id)];
        } catch (\PDOException $e) {
            // @silent-ok: fallback returns user-facing error
            error_log('handleUpdateForm error: ' . $e->getMessage());
            return ['error' => 'Une erreur technique est survenue.'];
        }
    }

    /**
     * @return array{error: string, form_id?: string}|array{form_id: string}|array{redirect: string}
     */
    public static function handleDeleteForm(): array
    {
        [$form_id, $err] = AdminFormsHandlers::postFormId();
        if ($err !== null) {
            return ['error' => $err, 'form_id' => ''];
        }
        if ($form_id === '' || $form_id === '0') {
            return ['form_id' => ''];
        }
        if (!App::auth()->isFormOwner($form_id) && !App::auth()->isSuperAdmin()) {
            return ['error' => 'Seuls les propriétaires du formulaire peuvent le supprimer.', 'form_id' => $form_id];
        }
        // Pré-check hors transaction : échec rapide et message immédiat dans le
        // cas courant. Le contrôle FAISANT FOI est refait atomiquement dans
        // FormRepository::deleteCascade() (sous BEGIN IMMEDIATE) : une
        // soumission créée entre ce pré-check et la transaction y est détectée
        // et la suppression est refusée sans perte (TOCTOU, audit 2026-09-17).
        $active_count = App::workflow()->hasActiveSubmissions($form_id);
        if ($active_count > 0) {
            self::logDeleteRefused($form_id, $active_count);
            return ['error' => self::activeSubmissionsError($active_count), 'form_id' => $form_id];
        }
        $formRepository = App::getInstance()->get(\App\Repository\FormRepository::class);
        try {
            $active_count = $formRepository->deleteCascade($form_id);
        } catch (\Throwable $e) {
            // @silent-ok: fallback returns user-facing error, rollback géré par deleteCascade
            error_log('handleDeleteForm error: ' . $e->getMessage());
            return ['error' => 'Une erreur technique est survenue.'];
        }
        if ($active_count > 0) {
            // Refus atomique : une soumission en cours a été créée pendant la
            // fenêtre entre le pré-check et la transaction. Rien n'a été
            // supprimé (rollback dans deleteCascade) — on trace le refus.
            self::logDeleteRefused($form_id, $active_count, ' détectée(s) sous verrou');
            return ['error' => self::activeSubmissionsError($active_count), 'form_id' => $form_id];
        }

        App::audit()->log('form_delete', 'form:' . $form_id, 'Formulaire supprimé');
        return ['redirect' => 'index.php?p=admin_forms'];
    }

    private static function activeSubmissionsError(int $count): string
    {
        return 'Impossible de supprimer ce formulaire : ' . $count . ' soumission(s) en cours y sont rattachée(s). Veuillez attendre que ces demandes soient clôturées ou les annuler avant de supprimer le formulaire.';
    }

    private static function logDeleteRefused(string $formId, int $count, string $suffix = ''): void
    {
        App::audit()->log('form_delete_refused', 'form:' . $formId, 'Suppression refusée : ' . $count . ' soumission(s) en cours' . $suffix);
    }

    /**
     * @return array{error: string}|array{redirect: string, success: string}
     */
    public static function handleDuplicateForm(): array
    {
        $source_id = trim($_POST['source_form_id'] ?? '');
        try {
            $source_id = \validate_input($source_id, 'uuid');
        } catch (\InvalidArgumentException $e) {
            // @silent-ok: fallback returns user-facing validation error
            error_log('[AUDIT] form.duplicate.validate_uuid: ' . $e->getMessage());
            return ['error' => 'Identifiant de formulaire source invalide.'];
        }
        if (in_array($source_id, ['', '0', 0], true)) {
            return ['error' => 'Identifiant de formulaire source invalide.'];
        }
        // B-01-1 fix (audit 2026-07-26) : handleDeleteForm vérifiait isFormOwner
        // mais handleDuplicateForm ne le faisait pas. Tout admin pouvait dupliquer
        // n'importe quel formulaire (et donc exfiltrer les emails destinataires
        // des étapes de validation).
        if (!App::auth()->isFormOwner((string) $source_id) && !App::auth()->isSuperAdmin()) {
            return ['error' => 'Seuls les propriétaires du formulaire peuvent le dupliquer.'];
        }
        $formRepository = App::getInstance()->get(\App\Repository\FormRepository::class);
        $src_form = $formRepository->findById((string) $source_id);
        if (!((bool)$src_form)) {
            return ['error' => 'Formulaire source introuvable.'];
        }
        $new_label = $src_form['label'] . ' (copie)';
        $new_slug = \generate_slug($new_label);
        $new_id = \generate_uuid();

        $db = App::db();
        $db->beginTransaction();
        try {
            $formRepository->duplicate((string) $source_id, $new_id, $new_label, $new_slug, $src_form);
            $db->commit();
        } catch (\Throwable $e) {
            // @silent-ok: fallback with rollback cleanup
            $db->rollBack();
            error_log('handleDuplicateForm error: ' . $e->getMessage());
            return ['error' => 'Une erreur technique est survenue.'];
        }

        App::audit()->log('form_duplicate', 'form:' . $new_id, 'Formulaire dupliqué');
        return [
            'redirect' => 'index.php?p=admin_forms&form_id=' . urlencode($new_id),
            'success' => 'Formulaire dupliqué avec succès.',
        ];
    }

    /**
     * Peuple la base avec les formulaires d'exemple (onboarding, outboarding,
     * accès SI) via SampleFormsService.
     *
     * action=populate_samples est postée par le bouton « Formulaires exemples »
     * de adminForms_selectorPanel.php. Le formulaire porte déjà son jeton CSRF
     * (requireCsrf() est appelé par AdminFormsController avant dispatch()).
     * Pas de redirection : la page se réaffiche avec le message de succès,
     * comme le handler historique (pages/admin_forms.php, supprimé en v10.7.0)
     * et comme handleValidateJson(). SampleFormsService::populate() ignore les
     * formulaires dont le slug existe déjà : un renvoi n'a donc pas d'effet
     * destructif.
     *
     * @return array{success: string}|array{error: string}
     */
    public static function handlePopulateSamples(): array
    {
        try {
            return ['success' => \populate_sample_forms()];
        } catch (\Throwable $e) {
            // @silent-ok: fallback returns user-facing error (aucune écriture
            // partielle : SampleFormsService::populate() est transactionnel et
            // rollback en interne avant de relancer en RuntimeException)
            error_log('handlePopulateSamples error: ' . $e->getMessage());
            return ['error' => 'Le peuplement des formulaires exemples a échoué. Consultez les journaux du serveur pour le détail.'];
        }
    }
}
