# TODO — CircuitDémat

## ✅ v10.46.6 — collecteur email par étape (2026-12-22)
- Schéma v54 : `steps.collector_email` + en-têtes outbox `workflow_notifications.cc_email/from_email/reply_to_email` ; migration legacy `forms.collector_email` → étapes puis effacement (source unique).
- UI par étape : `＋ Collecteur email` distinct de `＋ Destinataire`, chip « Collecteur », actions `save_step_collector`/`delete_step_collector`, audit dédié.
- Envoi à l’activation de l’étape : To collecteur, Cc destinataires résolus/dédupliqués, From/Reply-To demandeur, corps complet sans token/lien, outbox transactionnelle, clé `step-collector:<submission_id>:<step_id>`, aucun token/relance/impact avancement.
- Duplication, export/import JSON, documentation `docs/collecteur-email-glpi.md` mis à jour.
- ⏳ À valider : CI « Gate qualité » de la PR (aucun test local, sauf `php -l`, `git diff --check` et contrôle SQL).

## ✅ v10.46.5 — collecteur email GLPI (2026-12-22)
- Bouton `＋ Collecteur email` séparé de `＋ Destinataire` (stockage `forms.collector_email`, migration v53).
- Collecteur hors `step_recipients` : jamais de token, de relance ni de validation.
- Édition/suppression, validation email statique + CSRF, export/import et duplication.
- Interface de données documentée dans `docs/collecteur-email-glpi.md` pour l'envoi GLPI (From/Reply-To) à venir.

## ✅ v10.46.4 — tooltip CSS des badges de token du tableau de bord (2026-12-22)
| Tâche | Détail |
|-------|--------|
| ✅ Fait | `DashboardTableRenderer` : badges `.token-badge` (token-ok/token-wait/token-pend et clôtures globales) avec `has-tip` + `tabindex="0"` + `.sub-tip` CSS ; contenu destinataire, `tokenTimelineLines()` (notification/réponse, expiration, relances) et acteur réel (`done_by` / acteur de clôture globale / « Validateur non renseigné ») ; aucun token/secret affiché. |
| ✅ Fait | `lib/dashboard_page.css` : `.sub-tip` scopé `body.page-dashboard`, `table { overflow: visible }` anti-rognage, `:hover` + `:focus-visible`, focus visible, `prefers-reduced-motion`. Aucun JavaScript ni script inline. |
| ✅ Fait | `DashboardTokenBadgeActorTest` : couverture tooltip (timeline, relances, expiration, repli validateur, clôture globale, absence de secret). |
| ⏳ À valider | CI « Gate qualité » sur la PR (aucun test local) ; seuls `php -l`, `git diff --check` et `check_sql_structure.php` exécutés. |

## ✅ v10.46.3 — tooltip natif du badge d'étape « Mes validations » (2026-12-22)
| Tâche | Détail |
|-------|--------|
| ✅ Fait | `wf-step-mini` : `title` HTML échappé au format étape — destinataire si disponible — « Validée par : acteur » ; couvre validation individuelle (`tokens.done_by`) et globale (`workflow_step_closures.actor`) ; repli « Validateur non renseigné », jamais l'email du token. |
| ✅ Fait | `findStepsBySubmissionIds()` enrichi (destinataires, acteurs, clôture globale) ; icône décorative seule en `aria-hidden`, libellé/title exposés. |
| ⏳ À valider | CI « Gate qualité » sur la PR ; aucun test local (consigne CI-only), seuls `php -l`, `git diff --check` et `check_sql_structure.php` exécutés. |

## ✅ v10.46.2 — puce destinataire compacte + confirmation d'invalidation (2026-12-22)
| Tâche | Détail |
|-------|--------|
| ✅ Fait | Puce destinataire compacte : `div.recipient-chip` + `span.recipient-email` ellipsé + lien `×` vers `p=confirm_action&action=delete_recipient` ; suppression du `<form>` dans `<span>` et de la case `invalidate_active` visible. |
| ✅ Fait | Page `confirm_action` action `delete_recipient` : adresse concernée, effet sur les liens actifs, conservation validations/historique, case `invalidate_active` dans le POST (CSRF + `recipient_id`), propagation métier inchangée. |
| ✅ Fait | Test de routage `test_confirm_action_dispatch.php` aligné (`delete_recipient` remappé vers `AdminFormsHandlers`/`AdminRecipientHandler`). Validation CI-only. |

## ✅ v10.46.1 — CSP admin_forms : plus de script inline (2026-12-22)
| Tâche | Détail |
|-------|--------|
| ✅ Fait | `adminForms_workflowDiagramSection.php` : script inline `[data-insert-template]` remplacé par `assets/admin-forms.js` chargé avec nonce CSP (aucun changement de CSP). |
| ✅ Fait | `NoInlineHtmlRule` : scan des nœuds `InlineHTML` pour couvrir les scripts/handlers inline des templates PHP dans le job CI `phpstan-no-inline`. |

## ✅ v10.46.0 — acteur réel et option de validation globale (2026-12-22)
| Tâche | Détail |
|-------|--------|
| ✅ Fait | Schéma v51 : `tokens.done_by` obligatoire pour tout token traité (action ∈ valider/refuser/annule), `submission_validator_data.filled_by_user` NOT NULL, `workflow_step_closures.actor` NOT NULL ; reconstruction SQLite + index + `foreign_key_check`. |
| ✅ Fait | Migration v51 fail-fast : rapport `error_log` détaillé avant exception (corrélation, `schema_version`, table, `submission_id`/`token_id`/`step_id`, action, date, sources, blockers) ; backfill uniquement depuis `validations[].done_by`, `audit_log(token_regenerate)` et `workflow_step_closures.actor` ; aucun repli boîte fonctionnelle. |
| ✅ Fait | Persistance de l'acteur : `getActorContext()`, `markDoneByTokenValue()` (action + acteur obligatoires, CAS), `markDoneAndInvalidatedById()`, `tryInvalidateForDelegation()`, clôture globale avec acteur obligatoire. |
| ✅ Fait | Affichage : historique fusionné individu/global, `sub-tip-meta` avec « Traité par », `wf-check` conservé malgré tokens invalidés, badges dashboard « Destinée à / Validée par », aucun token brut. |
| ✅ Fait | Schéma v52 : `forms.allow_global_step_validation` NOT NULL DEFAULT 0 CHECK 0/1 (ALTER idempotent, tous les formulaires existants à 0). |
| ✅ Fait | Configuration admin du formulaire : case explicite + marqueur, CSRF (formulaire existant), audit `form_update`, export/import JSON. |
| ✅ Fait | Rendu : bouton « Valider pour toute l'étape » seulement si option activée ET étape multi-destinataires. Serveur : `global_disabled` déterministe sinon, y compris appel manuel ; validation individuelle inchangée. |
| ✅ Fait | Tests CI : migration v51/v52, autorisation serveur (`GlobalStepValidationOptionTest`), visibilité UI (`ValidateRendererGlobalOptionTest`), badges dashboard, historique ; fixtures `CssCoverageTest`/`ValidateStepGloballyTest` alignées. Aucun PHPUnit local (validation CI). |
| ✅ Fait | Revue Codex PR #37 (P1/P2) : backfill `token_delegate`, tolérance ±2 s sur `validations[].date` (ambiguïté bloquante), badge global sans token restant, acteur d'annulation via `email` (jamais pour valider/refuser), duplication conservant `allow_global_step_validation`, callers legacy `saveValidatorData()` avec acteur fixture. Tests dédiés ajoutés. |
| ⏳ Reste | Lots B/C/D : sémantique globale de `done_at`, statistiques par personne, export RGPD complet, onglet « Mes validations → Traitées » basé sur `done_by`, événement d'audit `validation_step_individual`. |
| ⚠️ Pré-vol prod | Sauvegarde de la base avant migration ; vérifier qu'aucun token traité legacy n'est sans source fiable (sinon la migration v51 refuse et journalise le rapport). |

## 🚧 v10.44.0 — propagation des destinataires d’étape aux demandes en cours (2026-12-21)
| Tâche | Détail |
|-------|--------|
| ✅ Fait | `App\Workflow\StepRecipientSync` (+ `StepRecipientTokenBackfillTrait`, limite 350 lignes) : `addRecipient()` (destinataire + jetons manquants + outbox) et `removeRecipient()` (destinataire + invalidation des jetons en attente + annulation des notifications en file), chacun en **une transaction** (`beginImmediateTransaction`), avec rollback et relance en cas d’échec. |
| ✅ Fait | `WorkflowEngine::addStepRecipient()` / `removeStepRecipient()` : délégation mince (collaborateur construit à la demande, aucun enregistrement DI supplémentaire dans `src/bootstrap.php` / `helpers.php`). |
| ✅ Fait | UI `adminForms_workflowDiagramSection.php` : case `apply_active` (ajout) et case `invalidate_active` (retrait chip) — choix explicite, décoché = comportement antérieur ; libellés/hints et styles `lib/admin_forms_page.css`. |
| ✅ Fait | Retour chiffré après redirect PRG : `AdminFormsController::recipientSyncNotice()` (`sync_created`, `sync_skipped`, `sync_invalidated`, `sync_dynamic` validés en entiers). |
| ✅ Fait | Audit : `recipient_add` / `recipient_remove` avec nombre de jetons impactés ; `recipient_remove` était totalement absent de `audit_log` avant cette version. |
| ✅ Fait | Idempotence : garde `findStepEmailTokenState()` (actif ou validé) + `idx_tokens_active_per_step_email` + clé d’idempotence outbox dérivée du jeton ; aucun SMTP direct (`enqueueWorkflowNotification` uniquement). |
| ✅ Fait | Déterminisme : résolution `RecipientResolver` par demande ; condition et groupe d’ordre courant pour une étape non démarrée ; étape inactive ou clôturée globalement exclue ; jetons `done_at` et demandes clôturées jamais touchés. |
| ✅ Fait | Nettoyage : `FormStepsTrait::findRecipientStepId()` supprimée (sans appelant), remplacée par `findRecipientById()`. |
| ⏳ À valider | CI « Gate qualité » sur la PR (PHPUnit + PHPStan level 8 + Rector + CS Fixer + Deptrac + CPD + Garde SQL + audit Composer). Aucun test local lancé (consigne CI-only). |
| ⏳ À écrire (owner) | Tests ciblés : propagation ajout/retrait, absence de propagation sans case, non-duplication sur double exécution, préservation des validations effectuées et demandes clôturées, destinataire dynamique non résolu, étape non atteinte / condition fausse. |

## ✅ v10.43.0 — validation globale d’étape + outbox des notifications (2026-12-21)
| Tâche | Détail |
|-------|--------|
| ✅ Fait | `ValidationAction::ValiderEtape` (`valider_etape`) : bouton « Valider pour toute l’étape » dans `ValidateRenderer`, affiché seulement si l’étape déclare au moins deux destinataires ; `ValidateController::mapGlobalValidationStatus()` mappe chaque statut moteur vers un message utilisateur. |
| ✅ Fait | `WorkflowEngine::validateStepGlobally()` → `TokenValidationHandler::validateStepGlobally()` : clôture de l’étape pour tous ses destinataires, sans collecte de champs validateur, avec garde « au moins deux destinataires effectifs » (`not_multi_recipient`). |
| ✅ Fait | Migration **v49** `workflow_step_closures` (`UNIQUE(submission_id, step_id)`) : CAS durable, le perdant reçoit `conflict`. |
| ✅ Fait | Migration **v50** `workflow_notifications` (outbox) : `idempotency_key` unique, `status`/`attempts` sous contrainte `CHECK`, `next_retry_at` ; `WorkflowAdvancer` n’émet plus de SMTP dans la transaction, `WorkflowNotificationWorker::run()` émet après commit. |
| ✅ Fait | Cron lazy : 5ᵉ tâche `workflow_notifications` (60 s). |
| ✅ Fait | `DBM_LATEST_SCHEMA_VERSION = 50` : `db_migrate()` et les tests de migration partagent la même constante. |
| ✅ Fait | `PHPMailer` 7.1.1 → 7.5.0 (8 avis `composer audit`, dont l’injection d’en-tête via `Priority`) ; copies offline `vendor/PHPMailer/phpmailer` **et** `vendor/PHPMailer/src` alignées, autoload `--no-dev`. |
| ✅ Fait | Registre DI : `WorkflowNotificationRepository` et `WorkflowNotificationWorker` dans `helpers.php` **et** `src/bootstrap.php`. |
| ✅ Fait | Tests : `ValidateStepGloballyTest`, `ValidateTokenRefusalOutboxTest`, `WorkflowNotificationRepositoryTest`, `WorkflowNotificationWorkerTest`, `MigrationV50WorkflowNotificationsTest` ; `CronServiceTest` et les 4 tests de migration mis à jour (attentes obsolètes corrigées, pas contournées). |
| Validation | CI « Gate qualité » **verte sur 17/17 jobs** au run `50829965566` (SHA `0cdcdf1`) : PHPUnit 1926 tests / 6704 assertions, PHPStan level 8 + tests/ + no-silent-catch + SQL placeholders, Rector, PHP CS Fixer, Deptrac, Copy/Paste Detector, Garde SQL, Vendor offline, Composer audit, E2E Firefox, Infection, Tests fonctionnels. Aucune suite lourde locale (ni PHPUnit, ni PHPStan, ni Rector, ni Infection). |
| ⚠️ Constat hors périmètre | `vendor/PHPMailer/src` (chargée par `lib/core_bootstrap.php:175-177`) duplique `vendor/PHPMailer/phpmailer/src` : un upgrade doit toucher les deux copies, sinon la copie réellement exécutée en prod diverge de celle auditée par `composer audit`. Unifier le chemin de chargement reste à faire. |

## ✅ v10.42.64 — cases à cocher lisibles (2026-11-30)
- Affichage des checkbox en coche verte / croix rouge dans la fiche de consultation.

## ✅ v10.42.63 — assertion tooltip du rendu (2026-11-30)
- Le test de présentation accepte le déclencheur de traçabilité en début de ligne tout en vérifiant toujours la hiérarchie du libellé et de la valeur.

## ✅ v10.42.62 — tooltips compacts (2026-11-30)
- Tooltip de suivi directement sur le texte des rappels.
- Icône de traçabilité placée au début de la carte et masquée à l’impression avec son tooltip.

## ✅ v10.42.61 — submission_view strictement en lecture seule (2026-11-30)
- Suppression des boutons « Modifier » de la fiche des informations recueillies sur `submission_view`.
- Les droits d’accès à la soumission restent inchangés ; seule l’édition dans cette page est désactivée.

## ✅ v10.42.60 — fiche verticale regroupée des données validateurs (2026-11-30)
| Tâche | Détail |
|-------|--------|
| ✅ Fait | `SubmissionViewRenderer::renderValidatorData()` : normalise les lignes (libellé, valeur, groupe) et les regroupe par `card_group` en conservant l'ordre reçu ; repli « Général » si groupe absent, vide ou `'0'`. Conversion UTC → Europe/Paris de `filled_at` (`formatDateTimeFr()`) conservée dans le renderer. |
| ✅ Fait | `src/Render/templates/renderValidatorData.php` : bandeau par thème + une carte teintée par réponse, **une seule colonne** ; plus de `data-grid` à deux colonnes, plus de libellés « Question » / « Réponse ». Libellé discret au-dessus (`.validator-question`), valeur mise en avant (`.validator-answer-value`). |
| ✅ Fait | Traçabilité (`Renseigné par … — étape … — le …`) déplacée dans un tooltip CSS **sans JavaScript** : icône ℹ focusable (`tabindex="0"`, `role="img"`, `aria-label`), `aria-describedby` → panneau `role="tooltip"`, ouverture `:hover` / `:focus-visible`. Aucune métadonnée → aucune icône, aucun panneau. |
| ✅ Fait | Chemin de rendu unique : `renderValidatorData()` devient publique, le bloc inline dupliqué de `SubmissionViewController` est supprimé (libellés/métadonnées fournis par une requête `FormRepository::getFields()`). Action POST `update_validator_field`, bouton « Modifier », CSRF et droit d'édition inchangés. |
| ✅ Fait | `lib/submission_view_page.css` : règles portées par `#validator-data` (elles dépendaient d'une classe `body.page-mes_demandes` absente sur `submission_view`), bandeaux colorés, cartes teintées à bordure latérale, tooltip sombre aligné sur `.sub-tip` (`pointer-events: none`, `prefers-reduced-motion`). Classes mortes `.validator-data-caption` / `.validator-answer-label` supprimées. |
| ✅ Fait | Tests : `SubmissionViewRendererTest` (regroupement, repli Général, hiérarchie sans Question/Réponse, tooltip + `aria-describedby`/id, absence d'icône sans métadonnée, édition préservée, échappement) ; `CssCoverageTest` couvre les classes `validator-*` en lecture et en édition ; `Bug08_NoIsoDatesTest` suit la délégation au renderer. |
| Validation (avant consigne CI) | `php -l` sur les 6 fichiers PHP ; PHPUnit complet 1910 tests / 6549 assertions OK ; `tests/regression/run_all.php` 17/17 ; `phpstan` level 8 et `rector --dry-run` sans erreur. Autoload versionné remis en `--no-dev`. Les runs suivants sont laissés à la CI. |
| ⚠️ Constat hors périmètre | `lib/submission_view_page.css` utilise majoritairement le préfixe `body.page-mes_demandes` alors que la page a `page-submission_view` : ces règles (diagramme de workflow, `data-item`, barre de progression…) sont donc **inertes** en production. Non corrigé ici (changement visuel global hors demande) ; la nouvelle fiche est scopée `#validator-data` pour ne pas en dépendre. |
| ⚠️ Constat hors périmètre | `src/Render/templates/renderFormData.php` (zone « Données du formulaire ») a une condition de bandeau de groupe erronée (`!$group === ''` toujours faux) : les titres de `card_group` n'y sont jamais rendus. Non modifié (autre zone). |

## ✅ v10.42.59 — fiche lisible des données validateurs (2026-11-27)
- La zone « Données validateur » est présentée comme une fiche **Question / Réponse** intitulée « Informations recueillies pendant l’instruction ».
- La traçabilité (personne, étape, date) est conservée en texte secondaire ; aucune donnée ni droit n’est modifié.
- Vérification syntaxique PHP effectuée ; PHPUnit ciblé à exécuter en CI avec les dépendances `require-dev`.

## 📊 Métriques actuelles

| Métrique | Valeur |
|----------|--------|
| Tests | **1926** (mesurés par la CI du run 50829965566, v10.43.0) |
| Assertions | **6704** (CI run 50829965566, v10.43.0) |
| `noUntypedArray` PHPStan | **0** ✅ (157 → 0 — Wave 2 shapes/aliases, v10.42.15) |
| Coverage | **33.5%** (codecov.io) — cible 60% |
| Infection MSI | **30%** min — cible 50% |
| PHPStan erreurs baseline | **463** (level 8, 362 entrées — régénéré 2026-08-24, v10.42.16, -571 entrées stale) |
| Style "" inline | **0** (zéro — cleanup complet 2026-08-01, 84 style="" migrés) |
| Classes CSS sémantiques | **384** (style_utility.css — cleanup complet + progress-0 à 100) |
| Enums métier | **12** (SubmissionStatus, FieldType, ValidationAction, FilledBy, FieldVisibility, AdminRequestStatus, UrgencyLevel, AssetType, ValidationResultStatus, SubmissionField, MailStatus, NotifyWho) |
| Repositories | **11** |
| Fichiers > 350 lignes | **0** (FormRenderer ✅ 460→344 — 8 templates extraits) |
| CI | **GitHub Actions** (17 jobs bloquants + CSP Check) — CI + CSP Check + Dependabot |
| Remote | **github.com/olivier-noblanc/formulaire-dematerialise** (**public**) |

### v10.42.58 — CI PHPStan : 4 erreurs corrigées à la cause (2026-11-27)
| Tâche | Détail |
|-------|--------|
| ✅ Fait | `AdminFormCrudHandler::handlePopulateSamples()` n'appelle plus `App::db()->getPdo()` (`noDirectPdo`) : `populate_sample_forms()` délègue à `SampleFormsService` via le container (`src/bootstrap.php` + `helpers.php`) — transaction/idempotence inchangées, portées par le service. |
| ✅ Fait | `SampleFormsService` enregistré **aussi** dans `helpers.php` (bootstrap réellement chargé par `index.php`/`router.php`/cron et par PHPUnit) : sinon `Service non enregistré` en prod + `ControllerRegistryTest::testHelpersAndBootstrapRegisterSameServices` rouge (seul test rouge du run 45985830599). |
| ✅ Fait | `populate_sample_forms()` : paramètre `\PDO` mort retiré ; plus d'instanciation de service hors bootstrap. |
| ✅ Fait | `HtmlService::formatRelanceSuffix()` supprimée (`shipmonk.deadMethod`) ; `formatRelanceCount()` reste la source unique du pluriel ; 4 tests `HtmlServiceTest` réécrits sur `formatRelanceCount()` ; `AGENTS.md` corrigé. |
| ✅ Fait | Array shapes : `tokenTimelineLines()` (shape ouvert des colonnes lues) et `buildStatusTip()` (`list<array{action, date, email, step_label}>` produite par `validationDecisions(mixed)`, ancien `array<array-key, mixed>`). |
| Validation | Aucune base `.db`, aucun test lourd local : `php -l` ciblé sur les fichiers PHP modifiés (+ `helpers.php`). CI arbitre. Parité helpers ↔ bootstrap rejouée hors PHPUnit : `helpersOnly=[]`, `bootstrapOnly=[]`. |

### v10.42.57 — suppression du CSS mort admin_forms (2026-11-26)
| Tâche | Détail |
|-------|--------|
| ✅ Fait | `src/Render/templates/adminForms_pageCss.php` supprimé (jamais servi : `PageRenderer::page()` ignore `$page_css` ; CSS servi par `assets.php` → `lib/admin_forms_page.css`). |
| ✅ Fait | `AdminFormsRenderer::getPageCss()` supprimé + appel `$page_css` retiré de `renderPage()` ; `PageRenderer::page(..., '', $content)`. Rendu inchangé. |
| ✅ Fait | Wrapper global `get_admin_forms_page_css()` supprimé (`src/lib_wrappers_admin.php`) — plus d'appelant. |
| ✅ Fait | `tests/PHPUnit/GlobalFunctionsTest.php` : entrée `get_admin_forms_page_css` retirée de la liste attendue. |
| Validation | Aucune base `.db`, aucun test lourd local : `php -l` ciblé sur `AdminFormsRenderer.php`, `lib_wrappers_admin.php`, `GlobalFunctionsTest.php`. CI arbitre. `admin_settings_page_css()` conservé (chemin vivant distinct). |

### v10.42.56 — my_submissions : tooltips CSS (survol + focus clavier) (2026-11-26)
| Tâche | Détail |
|-------|--------|
| ✅ Fait | `MySubmissionsRenderer` : `.sub-tip` sur le badge de statut (date de décision + relances) et sur chaque `.tl-step` (envoi, validité du lien, relances, dernière relance, réponse). `tabindex="0"` + `:focus-visible` sur les étapes ; badge `aria-hidden` (dans le lien) révélé par `.sub-card a:focus-visible`. Aucune donnée inventée : pas de ligne → pas de tooltip. |
| ✅ Fait | `HtmlService::tokenTimelineLines()` + `formatRelanceCount()` : source unique du texte, reprise par `renderWorkflowDiagram.php` (le `title` natif ne contient plus de HTML via `displayUser()`). |
| ✅ Fait | `TokenReadSubmissionTrait::findBySubmissionIds()` sélectionne `relance_at` (colonne existante, aucune migration) ; `MySubmissionsController` attache `workflow_steps[].tokens`. |
| ✅ Fait | `lib/style_pages.css` : panneau large maîtrisée, multi-lignes, flèche, `pointer-events: none`, `prefers-reduced-motion` ; `.sub-card` en `overflow: visible` + rayon du header compensé (sinon tooltip rogné). |
| ⏳ Reste (CI) | Tests PHPUnit non écrits localement (consigne) : à ajouter — (1) `MySubmissionsRenderer::content()` avec `tokens` → présence de `has-tip`/`sub-tip`, `tabindex="0"`, absence de `<li>` hors liste ; (2) absence de tooltip quand `tokens` est vide ; (3) `HtmlServiceTest` : `tokenTimelineLines()` (en attente / validé / relance seule / vide) ; (4) `CssCoverageTest` couvre déjà les préfixes `sub-`/`tl-` — vérifier que `sub-tip*` n'est pas signalé. |
| ⏳ Reste (CI) | `phpstan` (level 8) + `scripts/check.ps1` : non lancés localement, la CI tranche. |
| Décision | Pas de repli mobile (ni `<details>` ni « tap ») : l'application n'est jamais utilisée sur mobile. |

### v10.42.55 — post-audit : `remove_owner` (nom de champ POST) + `populate_samples` (routage) (2026-11-26)
| Tâche | Détail |
|-------|--------|
| Bug 1 — symptôme | Retirer un propriétaire depuis `admin_forms#owners` : la page de confirmation s'affiche, « Confirmer » renvoie « Paramètres manquants pour retirer le propriétaire (owner_id=, form_id=…) », le propriétaire reste en base. Aucun test ne le voyait (le test de routage vérifiait l'existence du handler, pas le nom du champ). |
| Bug 1 — cause | `ConfirmActionController` déclarait `params=['id','form_id']` → `ConfirmActionRenderer` rendait `<input name="id">` ; `AdminRecipientHandler::handleDeleteOwner()` lit `$_POST['owner_id']`. |
| Bug 1 — correctif | `owner_id` devient le nom canonique : `params=['owner_id','form_id']`, lecture `$_GET['owner_id']`, lien `adminForms_ownersSection.php` en `&owner_id=` (valeurs échappées). `delete_owner` et `remove_owner` restent routés vers `handleDeleteOwner()`. |
| Bug 2 — symptôme | Bouton « 📦 Formulaires exemples » (`adminForms_selectorPanel.php`) : POST + CSRF OK, puis rien (aucun formulaire créé, aucun message). |
| Bug 2 — cause | `action=populate_samples` absent du `match` de `AdminFormsHandlers::dispatch()` → `default => null`. Le service `SampleFormsService::populate()` et le wrapper `populate_sample_forms()` existaient déjà. |
| Bug 2 — correctif | Nouvelle branche `'populate_samples' => AdminFormCrudHandler::handlePopulateSamples()` : appelle `populate_sample_forms(App::db()->getPdo())`, retourne `success` (compte créés/ignorés) ou `error` (message + `error_log`, service transactionnel donc aucun état partiel). Pas de redirection (même comportement que l'ex-handler `pages/admin_forms.php` et `handleValidateJson()`), renvoi idempotent (slugs existants ignorés). |
| Garde ajoutée | `tests/test_confirm_action_dispatch.php` étape 6 : pour chaque action remappée, chaque paramètre déclaré doit être relu en `$_POST['<nom>']` par un fichier handler. Aurait bloqué le bug 1. |
| Garde ajoutée (bug 2) | `tests/PHPUnit/Controller/AdminFormsSampleActionTest.php` : template → `dispatch()` → handler → `populate_sample_forms()`, + CSRF dans le panneau. 0 base. |
| Surlignage | `lib/admin_forms_page.css` : `.step-card.editing/:target/:focus-within` → fond `--c-primary-100`, liseré 8px, halo 3px, relief, libellé souligné, `scroll-margin-top` ; `tr.editing/:target/:focus-within` → fond teinté + cadre 2px `outline` sur le `<tr>` + liseré 8px ; anneau `input/select/textarea:focus` 3px ; `@media (forced-colors: active)`. `adminForms_formFieldsSection.php` : `<tr id="field-…" class="editing">`. Cause du « on ne voit rien » : les règles fortes étaient dans `adminForms_pageCss.php`, template **jamais servi** (`PageRenderer::page()` ignore `$page_css`) — commentaire d'en-tête ajouté, puis le template mort a été supprimé (cf. v10.42.57), le CSS étant servi uniquement par `lib/admin_forms_page.css`. |
| Opérateurs de condition | `ConditionEvaluator::OP_LABELS` (6 canoniques) + `OP_ALIASES` (`equals`→`eq`, `not_equals`→`neq`) + `opChoices($currentOp)` : le select du template itère cette source au lieu de recopier 5 valeurs sur 8. Un alias déjà enregistré est réinjecté et reste sélectionné (plus de réécriture vers `equals`). |
| Condition hors liste | Champ non listé parmi les validateurs → option sélectionnée « champ actuel — absent des champs validateurs » + avertissement visible ; le handler ne filtre pas. Opérateur vide/inconnu → erreur explicite (« Condition d'exécution incomplète », « Opérateur de condition inconnu ») au lieu de sauver l'étape sans condition. |
| Identifiants UUID | `AdminFormsHandlers::validateUuidValue()` (cœur) + `postUuid($key,$subject,$fallback)` ; `handleAddField/handleUpdateField/handleDeleteField`, `handleDeleteRecipient`, `handleAddOwner/handleDeleteOwner` valident `form_id`/`field_id`/`recipient_id`/`owner_id` et renvoient `['error' => 'Identifiant … invalide.']` avant toute requête. |
| Tests ajoutés | `ConditionEvaluatorOpChoicesTest` (invariants source unique), `AdminFormsStepConditionTest` (HTML du select : 6 opérateurs, alias préservé, champ orphelin conservé), `AdminStepConditionGuardTest` (condition non effacée, `eq` non réécrit), `AdminFormsUuidValidationTest` (erreurs UUID + aucune écriture). |
| Validation | Aucune base `.db`, ni PHPUnit/PHPStan/`check.ps1` : `php -l` ciblé sur les fichiers PHP modifiés. CI arbitre (dont `test_confirm_action_dispatch.php`). |

### v10.42.54 — v47 : signature C (rotation partielle `card_group`/`hint`) (2026-11-26)
| Tâche | Détail |
|-------|--------|
| Cas prod débloqué | `id=637f8649-…`, `required=0`, `ordre=31` (entier), `card_group="Site et numéro de bureau"` (hint documenté), `hint=''` : ni signature A (required < 2), ni B (`ordre` n'est pas un groupe), mais seul le segment `card_group`/`hint` a tourné. |
| Signature C | `required ∈ {0,1}` et `ordre` entier `>= 1` conservés, `card_group :=` groupe **prouvé**, `hint := card_group` observé. Aucun mapping hint→groupe, aucune réparation aveugle de tous les `card_group` qui ressemblent à un hint. |
| Preuve du groupe | (1) encadrement : lignes saines les plus proches avant/après l'`ordre` observé, même groupe établi ; (2) unanimité : toutes les lignes saines du formulaire partagent un unique groupe établi. Sinon fail-closed avec `before=`, `after=`, `form_groups=`. |
| Ambiguïtés restantes | `card_group` = hint documenté + `hint` non vide → diagnostic « two hints in one row » (avant : accepté en silence) ; `ordre` non entier positif, `required` hors 0/1 → diagnostic enrichi. |
| Unicité post-rebuild | Contrôle par intervalle remplacé par `COUNT(*) WHERE form_id=? AND ordre=?` par ordre attribué (la signature C laisse des trous légitimes entre deux réparations). |
| Tests | +4 dans `MigrationV47OrdreAndRecipientsTest` : réparation par encadrement, blocage sans contexte, réparation par unanimité (`required=1` conservé), blocage « deux hints ». |
| Validation | `php -l` ciblé (v47, form_field_groups, test) uniquement ; aucune base `.db` touchée, aucune suite locale (consigne). CI arbitre. |

### v10.42.53 — autoload versionné en `--no-dev` (correctif job CI `vendor-offline-export`) (2026-11-26)
| Tâche | Détail |
|-------|--------|
| Cause racine | `vendor/composer/autoload_*.php` régénérés en mode dev → `autoload_real.php:41` exigeait `vendor/composer/../amphp/amp/src/functions.php` (require-dev via `phpro/grumphp`), absent de l'export versionné. 1781 chemins dev-only. |
| Correctif | `composer dump-autoload --no-dev` : `autoload_psr4.php` = `PHPMailer\PHPMailer\` + `App\` / `App\PHPStan\` / `App\Rector\` ; `autoload_classmap.php` = `Composer\InstalledVersions` ; `autoload_files.php` supprimé (aucun `files` en prod). Aucune ligne retirée à la main, `composer.lock` inchangé. |
| Garde CI unique | `scripts/check_vendor_autoload.php` : détecte tout chemin vers un paquet `packages-dev` (y compris via `autoload_static.php`, réflexion) ; `--require-exists` vérifie la présence réelle des chemins. |
| Job `vendor-offline-export` | Contrôle de cohérence déplacé **avant** le `require` (diagnostic explicite au lieu d'un fatal), heredoc PHP inline remplacé par le script, nouvelle étape de fumée `App\Core\App` / `App\Mail\MailService` / `App\Token\TokenService`. |
| Contrat documenté | `AGENTS.md` § « Autoload versionné : toujours `--no-dev` » : relancer `composer dump-autoload --no-dev` après tout `composer install` local avant de committer `vendor/composer/`. |
| Validation | Aucune base touchée, ni PHPUnit ni PHPStan en local : `php -l` du script, `composer dump-autoload --no-dev` (0), export frais → `check_vendor_autoload.php --require-exists` (0), `require vendor/autoload.php` (0), fumée `App\*` (0) ; export pré-correctif → exit 1. CI arbitre. |

### v10.42.52 — finalisation correctif v47 : signatures A/B, groupes partagés, renumérotation atomique (2026-11-26)
| Tâche | Détail |
|-------|--------|
| Signature A | `required` = ancien ordre (`>= 2`), `ordre` = ancien `card_group` (`0`/vide ou texte), `card_group` = ancien hint (vide/documenté), `hint=''`. Réparation : `card_group := ordre` (`Général` si `0`/vide), `hint := card_group`, `required := 0`, ordres contigus après le max sain. |
| Signature B | `required` = **booléen métier `0`/`1` conservé** (variante `required=1` incluse), `ordre` = nom du groupe, `card_group` = ancien hint, `hint=''`. Réparation : `card_group := ordre`, `hint := card_group`, formulaire renuméroté `1..N` (groupes par première apparition, lignes par ordre source puis `rowid`). |
| Ambiguïté | Groupe `ordre` accepté seulement s'il est établi (seed, `card_group` sain existant, ou texte répété ≥ 2 fois) ; `hint` non vide / `card_group` déjà groupe / texte isolé inconnu = fail-closed. |
| Source partagée groupes | `classes/migrations/form_field_groups.php` (`default_form_field_card_groups()`) consommée par `require_once` depuis `seed_default_forms.php` et `v47.php` (pas de dépendance autoload). Libellés du seed gardés en clair pour la lisibilité. |
| Garde anti-dérive CI | `scripts/check_form_field_groups.php` (étape du job `sql-structure`) : contrôle bidirectionnel seed ↔ liste (sauf `Général`) + interdiction de réintroduire une liste littérale `$legacyGroups = [` dans v47. 0 dépendance, aucune base. |
| Préflight listes fermées | `field_type`/`filled_by`/`visibility` comparés aux enums `FieldType`/`FilledBy`/`FieldVisibility` avant `BEGIN` ; diagnostic `colonne id=… value=…` au lieu d'un « CHECK constraint failed » générique. |
| Renumérotation atomique | Plus aucun `UPDATE ... SET ordre` sur `form_fields` : table TEMP `v47_field_fixes` + projection `COALESCE` par jointure dans `form_fields_new` (table vide). Indépendant de tout index `UNIQUE (form_id, ordre)` ; TEMP supprimée avant `COMMIT`, rollback avec la transaction. |
| Tests | +1 test ciblé (`testOffListEnumeratedColumnsBlockBeforeRebuildWithDiagnostics`) pour le préflight des trois colonnes ; états finaux des tests existants inchangés. Nouvelle garde statique CI. |
| Validation | Aucune base locale touchée, aucune suite lancée (consigne) : `php -l` ciblé uniquement (v47, form_field_groups, seed_default_forms, check_form_field_groups). CI arbitre. |

### v10.42.51 — import JSON durci + unicité `field_name` (2026-11-26)
| Tâche | Détail |
|-------|--------|
| Whitelist clés JSON | Racine/form/champ/étape/condition : toute clé inconnue = erreur bloquante. |
| `required` strict | Booléen ou `0`/`1` (entier ou chaîne) uniquement ; `21`, float et chaînes libres bloqués, aucune coercion. Import aligné (`normalizeFlag`). |
| Listes | `fields`, `steps`, `recipients` exigent `array_is_list()`. |
| Ordres | `form_fields.ordre` entier `>= 0` (négatif = erreur avant DB) ; `steps.ordre >= 1` ; borne `MAX_ORDER = 1000`. |
| JSON | `JSON_THROW_ON_ERROR` + `JSON_MAX_DEPTH = 32` (import, validation, conditions) ; racine non-objet refusée explicitement. |
| `validator_step` | Label d'une étape existante obligatoire ; UUID refusés ; `filled_by=demandeur` + `validator_step` = erreur ; champ validateur global (step vide) = warning. Export convertit l'ID stocké en label pour préserver le round-trip. |
| `deadline_field` | Doit référencer un `field_name` défini (insensible à la casse). |
| Doublons `field_name` | Détection dans le validateur, noms générés inclus ; `field_name` non snake_case = erreur. Migration **v48** : index `UNIQUE (form_id, lower(field_name))`, fail-closed sur doublons préexistants (diagnostic + IDs, aucune réparation destructive). |
| Bornes | `MAX_FIELDS=200`, `MAX_STEPS=50`, `MAX_RECIPIENTS_PER_STEP=50`, `MAX_OPTIONS_PER_FIELD=200`, `MAX_OPTION_LENGTH=255`, `MAX_CONDITION_VALUES=100`, `MAX_LABEL_LENGTH=255`, `MAX_FIELD_NAME_LENGTH=64`, `MAX_DESCRIPTION_LENGTH=5000`, `MAX_HINT_LENGTH=1000`, `MAX_CARD_GROUP_LENGTH=100`, `MAX_EMAIL_LENGTH=254`, `relance_delai_h ∈ [1,720]`, `relance_max ∈ [0,20]` (CHECK SQL alignés). |
| Enums | `FieldType::cases()`, `FilledBy::cases()`, `FieldVisibility::cases()`, `ConditionEvaluator::VALID_OPS` — plus de listes dupliquées. |
| Warnings import | Import valide + warnings → `form_id`/`success`/`warnings[]`/`validation_html`/`preserved_json` (pas de redirect muet). |
| Catch import | `InvalidArgumentException` → « Import refusé : … » ; violation UNIQUE → message dédié ; `PDOException` inconnue → message générique + log ; autres exceptions propagées après rollback. |
| Décisions KISS | `form.slug` ignoré (slug régénéré) ; `card_group` vide → « Général » ; warnings non bloquants mais visibles. |
| Tests | `FormJsonValidatorTest` (+22), `AdminImportExportTest` (nouvelles failles + helper), `MigrationV48FieldNameUniqueTest` ; versions max 47→48 mises à jour. |
| Risque CI/prod | v48 bloque le démarrage si doublons existants (voulu, corriger avant déploiement). Aucun test local exécuté (consigne) ; `php -l` ciblé OK ; CI à lancer. |

### v10.42.50 — ordres + destinataires durcis, `{{owner_email}}` résolu (2026-11-26)
| Tâche | Détail |
|-------|--------|
| `form_fields.ordre` | NOT NULL, entier, `>= 0` (migration v47 + `OrderValue`) ; `createField`/`updateField`/`duplicate` valident avant écriture. |
| `steps.ordre` | Entier strictement positif (`> 0`) ; parallèles légitimes conservés (plusieurs étapes au même ordre autorisées). |
| `step_recipients.email` | CHECK SQLite : non vide, sans espace/contrôle, un seul `@`, domaine présent, ou `{{...}}` ; repository `createRecipient` + `duplicate` valident. |
| Emails tronqués | Réparation limitée aux 4 correspondances documentées et au libellé d'étape exact ; tout autre cas bloque avec IDs. |
| `card_group`/`hint` | Rotation historique réparée pour sa signature exacte (`required` = ancien ordre `>= 2`, `ordre` = ancien `card_group` (`0`/vide ou texte), `card_group` = hint documenté ou vide, `hint=''`) : `card_group := ordre` (défaut `Général` si `0`/vide), `hint := card_group`, `required := 0`, `ordre` renuméroté (`ORDER BY required ASC, rowid ASC`, contigu après le max sain, 1..N si formulaire entièrement en rotation). Lignes saines intactes, doublons contrôlés ; rotation ambiguë fail-closed. |
| `required` legacy | Valeur hors {0,1} : réparée à `0` uniquement dans la signature exacte de rotation ; toute autre valeur bloque la migration (pas de normalisation silencieuse). |
| `{{owner_email}}` | Alias fonctionnel de `{{owner}}` dans `RecipientResolver` (propriétaire puis repli admin). |
| Regex dynamique | `RecipientAddress::DYNAMIC_PATTERN` unique, réutilisée par `AdminRecipientHandler`, `FormJsonValidator`, `RecipientResolver`. |
| Tests | `MigrationV47OrdreAndRecipientsTest`, `ResolveRecipientTest` (alias), fixtures `AdvanceWorkflowTest` adaptées. |
| Rebuilds SQL | `v43`, `v44` et `v47` copient par liste de colonnes explicite des deux côtés (fini `INSERT ... SELECT *`) ; garde statique CI interdisant toute régression. |
| CHECK v47 | `typeof(required) = 'integer'` et `typeof(actif) = 'integer'` ajoutés à `typeof(ordre) = 'integer'`. Portée limitée aux domaines : SQLite ne distingue pas une permutation sémantique, détectée par le préflight. |
| Cause historique | Rebuilds positionnels = mécanisme réel de rotation ; origine exacte de la rotation prod non prouvée par l'historique → détection + renumérotation explicites conservées. |
| Tests rebuild | V44 et V47 avec colonnes physiquement réordonnées : valeurs conservées par nom ; test statique `INSERT ... SELECT *` interdit. |
| Validation | Aucune exécution locale (consigne) ; CI à lancer. Aucune base `.db` touchée. |

### v10.42.49 — durcissement SQLite centralisé (2026-11-25)
| Tâche | Détail |
|-------|--------|
| Point central | `Database::applySessionPragmas(\PDO)` : `foreign_keys=ON`, `busy_timeout=BUSY_TIMEOUT_MS` (5 000), `trusted_schema=OFF`. `applyConnectionPragmas()` y délègue + WAL. |
| `trusted_schema` | Supporté à partir de SQLite 3.31.0 (`TRUSTED_SCHEMA_MIN_SQLITE`) ; détection explicite (`sqliteSupportsTrustedSchema`), et limitation testée/documentée en dessous du seuil. Runtime local et CI : 3.53.2. |
| Mode journal | Jamais modifié par `applySessionPragmas()` (fichiers de sauvegarde ouverts en lecture). |
| Hors point central | `resolve_base_url()` (CLI) et les 2 connexions de `BackupController` (snapshot `VACUUM INTO`, base uploadée non fiable) passent par le point central. |
| PHPStan tests/ | `Call to an undefined method PDO::createFunction()` : `PDO::connect()` est `: static` → type `PDO`. Connexion du test via `Pdo\Sqlite::connect()` (même objet runtime, type explicite), sans ignore ni `assert()`. |
| Tests | +9 tests / +29 assertions : `DatabaseTest` (FK/busy_timeout/trusted_schema sur connexion fraîche, matrice de versions, non-régression journal_mode, connexion applicative post-migration, blocage d'une fonction appelée depuis une vue). |
| Validation | Ciblée : 120 tests / 2 418 assertions verts ; PHPStan level 8 (fichiers touchés) + `tests/` complet, Rector dry-run, Deptrac, `php -l` : verts. CI run 45662731747 : **16 jobs verts, 1801 tests / 5979 assertions**. |
| Bases locales | Aucune modification de `workflow.db` ni `db/workflow.db` (bases de test créées via `sys_get_temp_dir()`). |
| Runtime CI | `.forgejo/workflows/ci.yml` installait `php8.4-*` (sous le minimum `composer.json ^8.5`) → passé en `php8.5-*` + vérification stricte `PHP_VERSION_ID >= 80500` et extensions `pdo_sqlite`/`sqlite3`/`mbstring`/`xml`/`tokenizer`. |
| Garde-fou GH | Step bloquant « Vérifier le runtime PHP (>= 8.5) » dans `lint` (+ `csp-check.yml`) : `Runtime PHP : 8.5.13 (>= 8.5)` dans les logs ; `scripts/check.ps1` refuse désormais un PHP < 8.5 en local. |

### v10.42.48 — notify_who typé + contrainte SQL v46 (2026-11-25)
| Tâche | Détail |
|-------|--------|
| Enum `NotifyWho` | Source de vérité unique des 5 sentinelles (`values`/`isSentinel`/`label`) ; `CUSTOM_OPTION` = option d'interface jamais stockée. Les emails personnalisés restent dynamiques (`FILTER_VALIDATE_EMAIL`). |
| Consommateurs | `AlertRepository`, `AdminAlertsController`, `AdminAlertsRenderer` (options + badges), `alert_check.php::resolve_recipients()` — la liste n'est plus recopiée dans 4 fichiers. |
| `UrgencyLevel` | 4 paliers (`overdue`/`critical`/`warning`/`ok`) + `fromDaysRemaining()` (seuils 0/2/5 j) ; `DateHelper` et `monitoring_active_alerts.php` en dérivent. Classes CSS inchangées (présentation). |
| Migration v46 | `CHECK (notify_who IN (<5 sentinelles>) OR notify_who LIKE '_%@_%.%')` ; préflight strict, rebuild atomique (`PRAGMA foreign_keys` hors transaction), rollback, idempotence, vérification post-rebuild. Une ligne invalide bloque la migration sans normalisation. |
| Convergence | Base fraîche et base migrée depuis v45 produisent le même `sqlite_master.sql` pour `alert_rules` (test dédié). |
| Fix settings | `SettingsService::get()` caste `SETTINGS_DEFAULTS` en chaîne (les défauts `smtp_port`/`mail_dry_run` sont des entiers → `TypeError` si la ligne manquait). |
| Tests | +16 tests / +91 assertions : `NotifyWhoEnumTest`, `MigrationV46AlertNotifyWhoTest`, `DateHelperTest` (warning + invariant enum + `fromDaysRemaining`), `SettingsServiceTest` (repli entier), `MigrationV42V43Test` cible 46. |
| Validation | Ciblée : 83 tests / 204 assertions verts ; PHPStan level 8 sur les fichiers touchés, Rector dry-run, Deptrac : verts. CI du run 45627531511 : **1792 tests / 5950 assertions, 16 jobs verts**. |
| Bases locales | Aucune modification de `workflow.db` ni `db/workflow.db` (seule `db/workflow_test.db`, base de test, est migrée par la suite). |

### v10.42.47 — CI réparée + migration v45 index legacy (2026-11-24)
| Tâche | Détail |
|-------|--------|
| CI (run 45411264634) | Erreur de syntaxe `AdminAlertsController` (2 accolades manquantes) : 10 jobs en échec ; structure rétablie, déduplication conservée |
| Migration v45 | `DROP INDEX IF EXISTS idx_submissions_active_per_form_user` pour les bases ayant déjà appliqué l'ancienne v43 (index unique global conservé, non rejouée) |
| Cohérence schéma | Base fraîche vérifiée : `schema_version` = 42,43,44,45 ; 20 tables, 11 index (dont `idx_tokens_active_per_step_email` partiel), 4 triggers, 0 violation FK, aucun index `idx_submissions_active_per_form_user` |
| Tests notify_who | 5 sentinelles + emails valides/invalides + résolution `custom` + refus `createRule`/`updateRule` |
| Docs | Commentaires `DatabaseMigrations.php` et `renderTechnique_section.php` réalignés sur v43→v45 |
| Validation | Ciblée : PHPUnit 61/101, PHPStan level 8 + `tests/` + 3 configs, Rector dry-run, phpcpd — verts ; suite complète et gate laissées à la CI |
| Reste à faire | `alert_rules.notify_who` n'a **pas** de contrainte `CHECK` SQL (seule la validation PHP la protège) — candidat v46 → **traité en v10.42.48 (migration v46)** |

### v10.42.46 — Fallback admin des destinataires (2026-11-24)
| Tâche | Détail |
|-------|--------|
| Isolation tests | `AdminRepositoryTest` restaure `SETTINGS_DEFAULTS['admin_email']` dans ses `finally` ; le setting partagé n'est plus laissé vide avant `ResolveRecipientTest` |
| Validation | `ResolveRecipientTest` + `AdminRepositoryTest` ciblés : 62/62 verts ; aucune suite complète ni gate locale |

### v10.42.45 — Baseline migrations v42 (2026-11-24)
| Tâche | Détail |
|-------|--------|
| Squash | Migrations v1-v41 supprimées ; `schema_initial.php` crée le schéma complet et marque v42 après seeds/contrôles |
| Suite | v43 est conservée ; v44 sera la prochaine migration versionnée |
| Soumissions | Aucun index unique global `(form_id, submitted_by)` ; plusieurs `en_cours` restent possibles |
| Bases locales | Aucune base `workflow.db` ou `db/workflow.db` modifiée |
| Validation | CI GitHub Actions à valider ; pas de gate ni suite complète locale |

### v10.42.44 — Lot urgent migrations fail-closed (2026-11-24)
| Tâche | Détail |
|-------|--------|
| Atomicité | v30/v31/v33/v37/v38/v39 rollbackent sur échec ; v40 propage l'échec après rollback ; `schema_version` est publié après validation |
| Orchestration | v30/v31/v33 utilisent `_dbm_apply_required()` comme les migrations v36+ |
| Préservation | v43 et son absence d'index unique global restent inchangées |
| Tests | 15 tests / 68 assertions ciblés, 0 échec ; aucun gate ni suite complète locale |

### v10.42.43 — Durcissement flags/status (2026-11-23)
| Tâche | Détail |
|-------|--------|
| Contrat import | `forms.actif` et `steps[].actif` acceptent uniquement int/string `0/1`; booléen, NULL et autres valeurs bloqués |
| Schéma | Migrations v42/v43 ajoutées pour `actif` et `submissions.status`, avec préflight, contraintes et rollback ; v43 conserve plusieurs arrivées simultanées par agent |
| Validation | Tests ciblés migration, import et preview OK; PHPStan, Rector, GrumPHP et gate OK |

---

## 📏 Règles de taille

| Règle | Limite | Détail |
|-------|--------|--------|
| **Fichiers PHP** | **350 lignes max** | Toute classe/fichier ne doit pas dépasser 350 lignes. Si plus long, splitter en plusieurs fichiers. |

---

## ✅ Terminé (historique)

### v10.42.42 — Contrat strict `required` et migration v41 (2026-11-23)
| Tâche | Détail |
|-------|--------|
| Contrat applicatif | Seuls int/chaînes `0` et `1` sont acceptés ; NULL, vide et valeurs legacy lèvent une exception |
| Schéma v41 | Préflight sans DDL, reconstruction explicite, `NOT NULL DEFAULT 0 CHECK`, rollback et idempotence |
| Tests | FieldService et MigrationV41 ciblés ; aucune suite complète exécutée |

### v10.42.41 — Normalisation centralisée des champs obligatoires (2026-11-23)
| Tâche | Détail |
|-------|--------|
| Frontière FieldService | `getFields()` et `getValidatorFields()` normalisent `required` en `0/1`, y compris les valeurs legacy non nulles |
| Consommateurs | Preview, renderer, validation serveur et contrôleur public utilisent le contrat `FormFieldRow` partagé |
| Tests ciblés | `FieldServiceTest`, `FormRendererTest`, `FormValidationHandlerTest` ; pas de suite complète exécutée |

### v10.42.40 — Étoile des champs obligatoires issue de PDO (2026-11-23)
| Tâche | Détail |
|-------|--------|
| Normalisation renderer | `FormRenderer::field()` compare désormais `(int) $field['required']` à `1` : les valeurs SQLite `1` et `'1'` sont rendues comme obligatoires, sans changement pour les champs optionnels ou désactivés |
| Test de régression | `FormRendererTest` vérifie avec `required='1'` l’étoile rouge (`class="req"`) et `required aria-required="true"` |
| Vérifications | `php vendor/bin/phpunit --filter FormRendererTest` → **8 tests / 22 assertions, 0 échec** |

### v10.42.39 — Export/Import JSON de formulaire (required 0/1 + filename .json) (2026-10-13)
| Tâche | Détail |
|-------|--------|
| Export `required` normalisé | `AdminImportExportHandler::handleExportForm()` : `required` ∈ `{0,1}` (`(int) !== 0 → 1`) — une colonne legacy portant une séquence d'ordre (1..28, anomalie A1) n'est plus exportée brute |
| Filename + Content-Type | Base de repli `form_export` si slug vide (l'ancien code produisait `.json`, pointfile sans extension) ; `Content-Type: application/json; charset=utf-8` + `Content-Disposition` RFC 6266/5987 (`filename` ASCII + `filename*` UTF-8) dans `AdminFormsController` |
| Import `required` normalisé | `handleImportForm()` : `(int) !== 0 → 1` — un `required` ordinal (JSON IA) ne corrompt plus `form_fields.required` ; `FormJsonValidator` avertit sans bloquer |
| Tests | `AdminImportExportTest` (+4) : export ∈ {0,1}, import `required`=21 → 1, warning validateur, filename garanti/repli — `--filter AdminImportExportTest` → **17 tests / 74 assertions, 0 échec** |

### v10.42.38 — Audit robustesse 2026-09-18 (P1-C → P2-E) + référentiel UTC (migration v40)
| Tâche | Détail |
|-------|--------|
| P1-C — sidecars WAL + SHA-256 | `BackupController` : `removeWalSidecars()` retourne `false` si un `unlink` échoue (refus/rollback, jamais de faux succès) ; identité SHA-256 du fichier validé comparée à la base en place + contrôle tables pivot après le move — commit `0275a2c` |
| P2-D — claim atomique alerte | `alert_check.php` : `INSERT ... SELECT WHERE NOT EXISTS` **avant** l'envoi (`rowCount 0` = déjà revendiqué) ; claim libérée seulement sur `MailStatus::Blocked` — commit `ef8c137` |
| TOCTOU suppression | `FormRepository::deleteCascade` recompte les soumissions en cours **après** `BEGIN IMMEDIATE`, refuse par rollback ; `handleDeleteForm` sans transaction imbriquée + audit `form_delete_refused` — commit `2e1f375` |
| Export snapshot | `ExportService::csvChunks()` : transaction read-only fige le snapshot (LIMIT/OFFSET ne dérive plus sous écriture concurrente) — commit `5a9546a` |
| Stats temps unique | `SubmissionStatsTrait` : durées + bornes today/week/month/daily via `DateTimeImmutable` à fuseaux explicites — commit `183b096` (fusionné dans P2-E) |
| 4 correctifs ciblés | `alert_check` trace même sans règle active ; `formatDelay` UTC explicite (DST) ; `validateDate` → `checkdate()` ; `delegate` → violation `23000` convertie en erreur métier — commit `9469a92` |
| Annulation déléguée | POST `cancel_submission` → `TokenService::cancel()` (tokens invalidés, audit véridique, autorisation + CAS, flash PRG) — commit `0e75c12` |
| Tests durcis | Assertions exactes `AdvanceWorkflowTest` + suppression des skips conditionnels `TokenServiceTest`/`TokenServiceMutationKillTest` — commit `e736bda` |
| P2-E — migration v40 | Historique Paris→UTC (`submissions.submitted_at`, `settings.last_alert_check`/`last_remind_run`), `BEGIN IMMEDIATE`, idempotente/self-healing — commits `57e3fc7`, `7dab1bd` |
| Owner final — réconciliation + validations | WIP autoload vendor (dev) écarté (état versionné `--no-dev` conservé, `autoload_files.php` dev non suivi) ; PHPStan tests **0 erreur** (propriété morte `$seq` retirée) ; régression **Bug08** adaptée à P2-E (`$submitted_raw` + `->format('d/m/Y')`) → `run_all.php` **17/17** et gate **SUCCÈS** |
| Règle 9 — `@silent-ok` | 3 catches de la vague marqués (job CI bloquant `phpstan-no-silent-catch`) : `SubmissionStatsTrait::processingSeconds` (borne non-date), `classes/migrations/v40.php` (parse non convertible + catch transactionnel, marqueur repositionné en tête de bloc) |
| Vérifs | PHPUnit **1723/5793, 0 échec** ; PHPStan projet + tests + no-silent-catch **0 erreur** ; `tests/run_all.php` **SUCCÈS** (5 étapes, 17/17) ; gate `scripts/check.ps1` **SUCCÈS** (e2e Playwright 5/5) |

### v10.42.37 — Audit BUG1→BUG6 (2e lot) + autoload vendor `--no-dev` + garde export frais (2026-09-17)
| Tâche | Détail |
|-------|--------|
| BUG1 — `remind.php` claim | `App::mail()->sendDetailed()` au lieu de `send_mail()` : seul `MailStatus::Blocked` libère `relance_count` (échec `error`/write-ahead conservé → plus de relance fantôme via l'outbox) ; résumé des bloqués par valeur de `relance_max` — commit `a19edbf` |
| BUG2 — dry-run rejeu | `MailService::replayOutbox()`/`replayFailed()` : garde `mail_dry_run` AVANT revendication (`transmit()` ignore le dry-run → de vrais emails partaient en dry-run) — commit `a19edbf` |
| BUG3 — contention WAL | `BaseRepository::beginImmediateTransaction()` (`BEGIN IMMEDIATE`) ; call-sites convertis (`WorkflowAdvancer`, `TokenValidationHandler`, `RgpdService` ×2, `FormRepository::deleteCascade`, `SubmissionPurgeTrait::deleteCascade`, `SampleFormsService::populate`, `AdminImportExportHandler::handleImportForm`) — commit `404cb76` |
| BUG6 — purge atomique | `BackupController::purge_confirm()` : 4 suppressions dans une transaction `BEGIN IMMEDIATE`, rollback sur `\Throwable` + rethrow ; `VACUUM` + audit `purge_data` après commit — commit `404cb76` |
| BUG4 — jours calendaires | `MonitoringController::computeDeadlineInfo()` → `DateHelper::parseDate()` + `calendarDaysUntil()` (J0/J+1/retard, Europe/Paris) — commit `99d02f6` |
| BUG5 — base étrangère | `BackupController::isCircuitDematDatabase()` : tables pivot `forms/submissions/tokens/steps/settings` exigées avant tout remplacement (base inchangée en cas de refus) — commit `a973029` |
| GrumPHP | `rector` : `ignore_patterns: ['/vendor/']` (les `vendor/composer/autoload_*.php` versionnés ne sont plus retraités/bloquants au commit) — commit `a973029` |
| Vendor `--no-dev` | `vendor/composer/autoload_*` régénéré en `--no-dev` (plus de paquets dev `amphp/*`, `phpstan/*`, `App\Tests\`) ; artefacts d'analyse (`.php-cs-fixer.cache`, `phpstan*.txt`) retirés du suivi + `.gitignore` — commit `47506ed` |
| Garde CI export frais | Job `vendor-offline-export` : `git archive HEAD` + `require vendor/autoload.php` + vérifie que tous les chemins de l'autoload existent — commit `47506ed` |
| Owner final — garde PSR-4 PHPMailer | Job `vendor-offline-export` : normalise le préfixe `PHPMailer\PHPMailer\` (`vendor/phpmailer/phpmailer/src`, install-path absent de l'export) vers `vendor/PHPMailer/src` avant le contrôle d'existence → garde vert sous Linux, autoload inchangé (produit fidèle de `composer dump-autoload --no-dev`) |
| Fix PHPStan tests | `MonitoringDeadlineDaysTest` : propriétés mortes `$createdFormIds`/`$createdSubmissionIds` supprimées (`shipmonk.deadProperty.neverRead`) |
| Tests | +17 (1669→1686) / +89 assertions (5025→5114) : `MonitoringDeadlineDaysTest` (7), `BaseRepositoryImmediateTransactionTest`, `BackupPurgeConfirmTransactionTest`, `RemindOutboxClaimPathTest` (+ sonde), `BackupControllerTest`/`MailOutboxReplayTest`/`MailServiceReplayFailedTest` enrichis |
| Vérifs | PHPUnit **1686/5114, 0 échec** ; PHPStan projet + tests **0 erreur** ; `tests/run_all.php` **SUCCÈS** (5 étapes, 17/17) ; gate `scripts/check.ps1` **SUCCÈS (14 étapes, e2e 5/5)** ; garde vendor reproduite en export frais ; CI run **`35218459226`** **16/16 verts** + CSP **`35218459246`** vert (commit `720cd9b`) |

### v10.42.36 — Correctifs BUG1→BUG3 + validation CI complète (2026-09-16)
| Tâche | Détail |
|-------|--------|
| BUG1 — SQL `!==` | `SubmissionRepository::findActiveWithDeadlineField()` : `!== ''` → `<> ''` (SQLite rejetait `near "=": syntax error`, l'appel échouait) — commit `a4a37c8` |
| BUG2 — claim relance | `TokenService::remind()` : claim conservé sur échec réessayable/outbox (seul `MailStatus::Blocked` libère le créneau) via `sendRelanceMail()`/`sendDetailed()` — plus de contournement du plafond `relance_max` — commit `8fcf22d` |
| BUG3 — rollback | `TokenValidationHandler::validate()` : `try`/`catch (\Throwable)` → rollback sous `inTransaction()` + rethrow → plus de transaction PDO laissée ouverte — commit `2a4d54a` |
| CI — `vendor/PHPMailer` | Restauration vérifiée sur les 13 jobs `ci.yml` + `csp-check.yml` (13 purge / 13 restore, 0 purge sans restauration) ; YAML OK (`ci.yml` 15 jobs) — v10.42.35 |
| CI — test restauration WAL | `BackupControllerTest::testRestoreBackupRollbackRemovesWalSidecars` échouait en CI Linux (base partagée vidée par `file_get_contents` seul fichier principal + suppression `-wal`) ; helper capture/restaure un instantané cohérent (VACUUM INTO) + marqueur `bc_rollback_marker` (assertion déterministe) — reproduit puis corrigé |
| Tests | +6 (1663→1669) / +31 assertions (4994→5025) : BUG1 `SubmissionRepositoryTest` (+1), BUG3 `TokenValidationHandlerTransactionTest` (2), BUG2 `TokenServiceRemindClaimTest` (+3 net) |
| Vérifs | PHPUnit **1669/5025, 0 échec** ; `tests/run_all.php` **SUCCÈS** (5 étapes, 17/17) ; PHPStan projet + tests **0 erreur** ; gate `scripts/check.ps1` **SUCCÈS (15 étapes)** ; newline final `TokenValidationHandler.php` restauré |

### v10.42.35 — Correctifs CI : `vendor/PHPMailer` restauré après purge + `@silent-ok` MonitoringController (2026-09-16)
| Tâche | Détail |
|-------|--------|
| CI — purge `vendor` | `mv vendor/PHPMailer "$RUNNER_TEMP/..."` avant `rm -rf vendor`, restauré après `composer install` (13 jobs `ci.yml` + `csp-check.yml`). `vendor/PHPMailer/src/*.php` (requis par `lib/core_bootstrap.php:175-177` et `tests/phpstan.neon`) n'est pas restauré par Composer (install-path lowercase `vendor/phpmailer/phpmailer`). Purge `vendor/`, `composer.lock` et cache downloads préservés. |
| Fix règle 9 | `MonitoringController` : `// @silent-ok:` sur le catch `\InvalidArgumentException` (notice utilisateur + audit `mail_replay_denied`, pas d'échec interne avalé) |
| Vérifs | YAML + `bash -n` OK ; `php -l` OK ; `phpstan -c phpstan-no-silent-catch.neon` **0 erreur** ; `phpunit --filter MonitoringControllerTest` **6/6, 25 assertions** |

### v10.42.34 — Rejeu manuel outbox SMTP (A/B/C) + correctifs audit F1→F6 + CI Composer (2026-09-16)
| Tâche | Détail |
|-------|--------|
| A — CAS + purge corps | Migration **v39** (`mail_log.manual_replay_count`, idempotente/self-healing) ; `MailRepository::claimFailedForManualReplay` (CAS `status=failed` + plafond + `body_html IS NOT NULL`) ; `purgeOutboxBodies` (succès 7 j / terminaux 30 j, `pending` jamais purgé, lignes conservées) — commit `b5a5338` |
| B — service replay + RGPD | `MailOutbox` seuils `MANUAL_REPLAY_MAX=3`/`BODY_KEEP_SENT_DAYS=7`/`BODY_KEEP_TERMINAL_DAYS=30` ; `MailService::replayFailed(id)` (claim atomique plafond 3, envoi synchrone, crash-safe) ; `RgpdService::autoPurge` cutoffs UTC + audit `rgpd_purge` — commit `860013e` |
| C — bouton monitoring | POST admin-only `?p=monitoring` (CSRF + UUID, 1 message/requête) → `replayFailed()` + audit `mail_replay`/`mail_replay_denied` ; journal emails : libellés `pending`/`failed`, bouton replay sur échec définitif, notice via `MonitoringContext`, corps jamais exposé — commit `c8b4ae5` |
| F1 — cron différé | `Database::runDeferredCron()` : `ignore_user_abort(true)` + `fastcgi_finish_request()` si dispo (fallback sûr CLI/IIS) — commit `b8e100a` |
| F2 — bail `pending` | `claimRetryable()` exige un bail échu (`next_retry_at NULL or <= now`) pour `pending` — plus de re-claim/double envoi sous bail — commit `8206632` |
| F6 — compteur nullable | `MailService::getOutboxFailureCount(): ?int` (`null` si lecture impossible) ; health `null` → 503 générique ; `MonitoringContext::$outbox_failed` nullable + bannière « état inconnu » — commit `8206632` |
| F3 — sauvegarde WAL | Instantané cohérent `VACUUM INTO` (WAL inclus) avant download / copie pré-restore — commit `1293937` |
| F4 — sidecars | `removeWalSidecars()` : `-wal`/`-shm` purgés après restore et rollback — commit `1293937` |
| F5 — cutoffs UTC | `gmdate` dans `purge_count`/`purge_confirm` (aligné sur `closed_at` UTC) — commit `1293937` |
| CI — Composer | `composer install` (au lieu d'`update`) dans 13 jobs + purge `vendor` + cache-files-dir, clé `composer.lock`+os ; `vendor/composer` & `vendor/PHPMailer` versionnés — commit `0683960` |
| Tests | +49 (31 nouveaux fichiers + 18 ajoutés) ; fix PHPStan tests : propriété morte `$ids` (`MailRepositoryPurgeTest`) supprimée |
| Vérifs | PHPUnit **1663 tests / 4994 assertions, 0 échec** ; `tests/run_all.php` **SUCCÈS** (5 étapes, 17/17) ; PHPStan projet + tests **0 erreur** ; gate `scripts/check.ps1` **SUCCÈS (14 étapes)** |

### v10.42.33 — Dettes D1→D7 soldées + outillage de test portable (2026-09-16)
| Tâche | Détail |
|-------|--------|
| D1/D2 | `filled_at` formaté (renderers) ; message `alert_log` avec les jours réels — commit `0e2ce77` |
| D3 | Variable morte `totalTokensCreated` supprimée — commit `c261eea` |
| D4 | Magic strings `FieldVisibility` → enum `App\Enum\FieldVisibility` — commit `370c18d` |
| D5 | Hint numérique préservé au round-trip import/export — commit `488d10e` |
| D6/D7 | 20 suites CLI legacy supprimées (supplantées par PHPUnit) + références nettoyées ; suites conservées intactes (`test_e2e`, `test_routing`, `test_http`/`test_api`, `test_refactor`, `test_no_topbar_breadcrumb`, `test_filled_by`, `test_no_deprecated_session`, `test_no_undefined_vars`, cluster `test_advanced*`) — commit `c2899a5` |
| PHPStan tests portable | `tests/phpstan.neon` : `tmpDir: /tmp/phpstan` résolu en `tests/tmp/phpstan` sous Windows → PHPStan analysait son propre conteneur (~650 faux positifs). `tmpDir` supprimé (défaut hors arbre) + 3 `ignoreErrors` justifiés (doubles `MailInterface`) |
| run_all lint | `tests/run_all.php` : exclusions normalisées (`\`→`/`) — `.git`, caches PHPStan, `tmp/`, artefacts ; lint 5319 → ~290 fichiers (> 15 min → 93 s) |
| Test health e2e | `HttpRouteTest` : 6 → 7 contrôles (`check-item`), aligné sur A4 |
| Vérifs | PHPUnit **1614 tests / 4753 assertions, 0 échec** ; PHPStan `tests/phpstan.neon` **0 erreur** ; `tests/run_all.php` **SUCCÈS** (5 étapes, 17/17 régressions) ; gate `scripts/check.ps1` **SUCCÈS (14 étapes)** |

### v10.42.30 — Lot correctifs B1→B8 (audit adversarial post-PR #23)
| Tâche | Détail |
|-------|--------|
| B1 — tokens invalidés | `findStepIdsAndDonesBySubmission` exclut `invalidated_at` ; étape recréée + audit `workflow_step_recreated_after_invalidation` ; migration **v37** (index unique partiel `WHERE done_at IS NULL AND invalidated_at IS NULL`) |
| B3 — SMTP hors transaction | `WorkflowAdvancer` accumule puis flush les notifications après `commit()` (`WorkflowTokenCreationTrait`) ; `remind.php` idem — plus de verrou d'écriture SQLite pendant l'I/O réseau |
| B6 — export tokens | `findForExport` expose `invalidated_at` |
| B4 — délégation expirée | `TokenService::delegate` refuse un token expiré (comparaison UTC explicite), miroir de `remind` |
| B5 — succès partiel mail | `regenerate`/`delegate`/`cancel` signalent explicitement l'échec d'envoi quand l'action DB a réussi |
| B2 — fuseau UTC renderer | `MyValidationsRenderer` : `expires_at`/`filled_at` parsés avec `. ' UTC'` |
| B7 — badge CSS | `AdminAlertsRenderer` : `days_before=0` → classe `passed` |
| B8 — JSON strict | `FormJsonValidator` refuse un objet pour `fields` (`array_is_list`) |
| Seam mail | `TokenService` dépend de `App\Contract\MailInterface` (MailService implémente déjà l'interface — DI inchangée) |
| Fix harnais | `test_no_broken_urls.php` + `test_form_render_html.php` posent `_test_summary_printed` (filet anti-masquage forçait exit 1 sur runs verts) |
| Nouveaux tests | TokenServicePartialMailFailureTest (3), AdminAlertsRendererDaysBadgeTest (1), FormJsonValidatorTest (2) ; TokenServiceTest +1 |
| Fix isolation test | `TokenServiceTest` : identité admin `admin@test.com` (fuite `PersonaServiceTest`, non nettoyée) → `testeur@e2e.test` seedé par `phpunit_bootstrap` ; passait par pollution d'ordre P→T, échouait en run isolé après reset — aligné sur v10.42.29 |
| Vérifs | Gate complète `scripts/check.ps1` **SUCCÈS (14 étapes)** : PHPUnit **1540 tests / 4450 assertions, 0 échec**, PHPStan level 8 (full) **0 erreur**, lint OK, suites fonctionnelles + `run_all` + e2e Playwright OK |

### v10.42.38 — P2-E : référentiel de temps unique UTC (migration v40)
| Tâche | Détail |
|-------|--------|
| Migration v40 | Conversion **atomique + idempotente** des horodatages historiques Paris→UTC : `submissions.submitted_at`, `settings.last_alert_check`, `settings.last_remind_run` — `DateTimeImmutable` Europe/Paris→UTC (DST-aware, pas d'offset fixe), transaction + rollback sur `Throwable`, valeurs invalides laissées intactes, marquage `schema_version` 40 |
| Writers UTC | `FormSubmissionHandler` (`gmdate`), `alert_check.php` / `remind.php` : `last_alert_check` / `last_remind_run` écrits en UTC |
| Readers / affichage | `HtmlService::formatDateTimeFr()` n'interprète plus que l'UTC (paramètre transitoire `$fromUtc` retiré) → 9 call sites `submitted_at` ; `AdminAlertsRenderer` + `monitoring_scripts_card` (parsing UTC pour l'âge, affichage Paris) ; `DashboardTableRenderer` (jour civil Paris) ; `BackupController` (oldest/newest) |
| Stats | `SubmissionStatsTrait` : durées = différence de deux instants UTC ; bornes today/week/month/daily via `gmdate` (indépendant du fuseau système) |
| Export | CSV `ExportService` : `submitted_at`/`closed_at` affichés en Paris ; JSON `DownloadController` + export RGPD laissés en UTC (référentiel technique) |
| Tests | `MigrationV40Test` (5 : été/hiver, idempotence, self-healing, invalides) ; `MonitoringScriptsCardTimezoneTest` (3) ; `SubmissionStatsTimezoneTest` réécrit (UTC) ; `HtmlServiceTest` + `ExportServiceMutationTest` adaptés (affichage/export) |
| Fix isolation test | `SubmissionViewControllerCancelTest` restaure `HTTP_X_TEST_USER` en tearDown (fuite d'ordre de découverte Windows → masquage d'emails dans les tests suivants) |
| Vérifs | PHPUnit **1723 tests / 5795 assertions, 0 échec** ; PHPStan level 8 **0 erreur** ; Rector dry-run **OK** ; Deptrac **0 violation** |

### v10.42.29 — Fiabilisation du harnais test_assets_cache + documentation AGENTS.md
| Tâche | Détail |
|-------|--------|
| Serveur sans COM | `proc_open()` commande en tableau (Windows) — remplace `COM('WScript.Shell')` (com_dotnet absent hors `PHP_INI_SCAN_DIR`) ; Linux `shell_exec("... &")` inchangé ; jamais `proc_close()` sur un process vivant |
| Bornes de temps | curl `--connect-timeout 5 --max-time 20` (hang constaté sans borne) + sondes de disponibilité 300 ms × 20 s (remplace `sleep(2)` muet) |
| Filet anti-orphelin | Shutdown function : `proc_terminate()` + `kill_port()` ; contrat `_test_summary_printed` pour ne pas subir le filet anti-masquage du bootstrap en succès |
| Fix dépendance d'ordre | `testRegenerateRefusesInvalidatedToken` : `admin@test.com` (ligne qui fuit de `PersonaServiceTest::setUp`, sans cleanup) → `testeur@e2e.test` (seedé `phpunit_bootstrap`) ; rector pre-commit appliqué sur 12 fichiers du lot |
| Fix CI filet | Filet anti-masquage : tire uniquement si compteurs bootstrap engagés (`test_mail_escaping` tué après résumé vert 7/7 en CI) ; contrat B-HARNESS étendu à `test_email_urls`/`test_routing` (flag après résumé propre) |
| Documentation | AGENTS.md : règles de test ciblées + section « Orchestration et validation » (rôles, owner unique, écritures séquencées) |
| Vérifs | Job CI « Tests fonctionnels » rejoué localement : test_all 59/59, mail_escaping 7/7, email_urls 7/7, confirm_action_dispatch 8/8, assets_cache **21/21**, régressions **17/17**, selftest **3/3** ; run filtré 8 classes **91 tests / 184 assertions OK** ; `php -l` OK |

### v10.42.28 — Lot Oracle : fiabilisation du harnais test_all (hors sécurité)
| Tâche | Détail |
|-------|--------|
| Reset déterministe DB test | `reset_test_db_strict()` (test_bootstrap) : `workflow_test.db` + `-wal`/`-shm` supprimés avant bootstrap, recréés (schéma+seeds) à la 1ʳᵉ connexion PDO ; garde stricte (opt-in `TEST_ALL_DB_RESET`, CLI, basename verrouillé, échec unlink → exit 1) |
| Exit footer supprimé | Test « footer version accueil » → sous-processus (`run_php_subprocess`) : `index.php:108` appelait `exit()` in-process, tuant test_all sans résumé (exit 0) et masquant les échecs |
| Filet anti-masquage | Shutdown function test_bootstrap : résumé partiel + `exit(1)` forcés si terminaison anormale (résumé non imprimé) ; chemin nominal des 4 suites inchangé |
| Pages réparées | Section 4 : le runner requérait `tests/index.php` (inexistant), `Error` avalée par le catch → 15 tests verts sans rendre aucune page ; désormais vrai `index.php` racine + X-Test-Mode (DB test, pas prod) + détection par exit code |
| Régressions | `tests/test_harness_selftest.php` (3 scénarios sous-processus : fail_exit0 / fatal / nominal) + canary `test_db_reset_canary` (absente au run suivant = reset prouvé) |
| Dé-vacuïsation | « Settings par défaut présents » : `get()` retourne `''` (pas `false`) — l'ancien test ne pouvait jamais échouer |
| Vérifs | test_all ×2 consécutifs 59/59 exit 0 ; selftest 3/3 ; preuve canary (reset désactivé → ❌ exit 1) ; PHPUnit 1527/4423 OK ; test_e2e 89/95 (6 échecs identiques sur HEAD → préexistants) |

### v10.42.27 — Lot Oracle FIX-A/B/C : tokens invalidés exclus + dates calendaires réelles
| Tâche | Détail |
|-------|--------|
| FIX-A alert_check | 5 requêtes `invalidated_at IS NULL` : pending + ordres démarrés (`has_incomplete_steps`), destinataires `validators`/`admin+validators` (`resolve_recipients`), avancement HTML (`build_alert_html`) — un ordre dont le seul token est invalidé (RGPD) n'alerte plus à vie |
| FIX-B lectures/vues | `TokenReadSubmissionTrait` (findWithStepsBySubmission, findDetailedWithStepsBySubmission, findBySubmissionIds) + `SubmissionViewRenderer` + templates `renderDelegationForm`/`renderRemindHistory`/`renderWorkflowActions` — `done_at` d'un token délégué/régénéré = marqueur technique, pas une validation ; token RGPD = ni validé ni pending |
| FIX-B filet | Exclusions transverses remind/pendings/stats (TokenService + traits de lecture, déport exclusions P0-3/P0-4) couvertes par `TokenInvalidationRegressionTest` (21 tests) |
| FIX-C dates | `DateHelper::parseDate()` + `checkdate()` (30/02 rejeté — DateTimeImmutable normalisait en silence) ; `FormValidationHandler` valide `field_type=date` côté serveur (JJ/MM/AAAA ou AAAA-MM-JJ) |
| Nouveaux tests | 44 (AlertCheckInvalidatedTokensTest 5, TokenInvalidatedDisplayTest 9, TokenInvalidationRegressionTest 21, FormValidationHandlerTest +9) |
| Métriques | **1527 tests / 4428 assertions OK** (0 fail, 0 error) — run complet 2026-09-03, **inclut déjà les tests FIX-A** (vérifié : 1527 tests / 0 defect dans le cache PHPUnit) |
| ⚠️ Reste | **Gate complète (`scripts/check.ps1`) à relancer** avant commit — arbre non commité, travail concurrent actif (P0-3/P0-5, v36, templates) |

### v10.42.26 — Lot Oracle P0-1/P0-2 : fuseau horaire affichage + jours calendaires
| Tâche | Détail |
|-------|--------|
| P0-1 HtmlService | `formatDateTimeFr(?, bool $fromUtc = true)` : chaîne SQL UTC interprétée en UTC puis convertie Europe/Paris ; invalide → '' ; 9 call sites Paris (submitted_at ×8, last_alert_check) marqués `false` |
| P0-1 ValidateController GET | `strtotime(expires_at . ' UTC')` (idiome Bug14) — token plus « expiré 1-2h trop tôt » en prod |
| P0-1 sites frères | 5 strtotime-UTC corrigés (monitoring_blocked_tokens, renderRemindHistory, monitoring_mail_logs, renderValidatorData, submission_detail) — grep transversal |
| P0-2 DateHelper | `calendarDaysUntil()` (minuit/minuit Paris, DST-safe, source unique) + `calculateDeadlineUrgency()` refondue (plus de floor/86400 ni %a) |
| P0-2 alert_check.php | `calendarDaysUntil($deadline, $now)` + branches retard strictes `< 0` — J0 n'est plus « EN RETARD de 0 jours »/« DATE DÉPASSÉE » |
| Tests TDD | +15 (DateHelperTest 8, HtmlServiceTest 2+2 màj, ValidateControllerTest 2, AlertCheckCalendarDaysTest 3 structurels) — RED 6E+9F constatés → GREEN |
| Vérifications | PHPUnit complet 1504/4362 OK ; PHPStan level 8 ciblé 0 erreur |
| Hors lot signalé | `SubmissionViewRenderer:266` affiche `filled_at` ISO brut (pas formatDateTimeFr) — à traiter séparément |

### v10.42.25 — Fix gate : fixtures régression Bug01/Bug03 (domaine email réel + idempotence)
| Tâche | Détail |
|-------|--------|
| Bug01 fixture | Identité dérivée de la config réelle (`AuthService::getUser()`, domaine `SETTINGS_DEFAULTS['email_domain']`), cleanup pré+post enfants→parent (tokens, submission_validator_data, attachments, submissions), scénario ×2 (idempotence prouvée) |
| Bug03 fixture | Admin dérivé de la DB (`SELECT email FROM admins ORDER BY email LIMIT 1`), fixture temporaire créée/supprimée si table vide, plus de compte hardcodé |
| Résidu DB | Soumission orpheline `test-bug01@dreets.gouv.fr` (06/08/2026, causait la garde anti-doublon) supprimée par le pré-clean du test |
| Vérifications | `run_all.php` : 17/17 PASS, exit 0, ×2 exécutions ; StructuralHtmlTest 15/15 (correctif `form_content.php` de v10.42.24 validé) ; PHPUnit 1453/4254 OK ; PHPStan level 8 : 0 erreur |

### v10.42.24 — Audit hors sécurité : corrections B-FIX1..5 + fix shipmonk.deadMethod
| Tâche | Détail |
|-------|--------|
| B-FIX1 | `FormValidationHandler` : `'0'` est une valeur légitime pour required (select/texte) — échec uniquement sur vide/absent/whitespace |
| B-FIX2 | Champs conditionnels masqués non requis + op `in` acceptant value tableau (FormValidationHandler, FormJsonValidator) |
| B-FIX3 | Relance per-form embarquée dans export/import JSON + import bloqué sur opérateur de condition inconnu (AdminImportExportHandler, FormRepository) |
| B-FIX4 | Conversion CSV Oui/Non limitée aux champs checkbox (`FormRepository::getCheckboxFieldNames()`) — valeurs texte/select `'1'`/`'0'` inchangées |
| B-FIX5 | Export CSV streaming réel : `csvChunks()` générateur (batch 500), plus d'accumulation mémoire |
| Fix deadMethod | Suppression `ExportService::generateCsvString()` (morte en prod depuis B-FIX5), `csvChunks()` public, 27 sites de tests adaptés + 2 régressions (TDD RED→GREEN) |
| Nouveaux tests | 17 (AdminImportExportTest 7, FormValidationHandlerTest 9, NoDuplicateHtmlAttributesTest 1) |
| Fichiers | 29 suivis modifiés + 3 fichiers de tests non suivis |
| Métriques | **1453 tests / 4254 assertions OK** (avant fix : 1451/4234), PHPStan level 8 : 0 erreur ✅ |

### v10.42.20 — LOW issues + warnings/déprécations PHPUnit
| Tâche | Détail |
|-------|--------|
| LOW issues (L-01 à L-15) | Imports inutilisés (2), trailing whitespace (12 fichiers), lignes vides (2 fichiers), style inline → CSS (1 template) |
| Warnings PHPUnit (5) | `Undefined array key` fixés avec `?? ''` (`ConditionEvaluator`, `BackupRenderer`, `renderValidationHistory`, `renderHeader`, `MySubmissionsRenderer`) |
| Déprécations PHPUnit (3) | `$http_response_header` → `http_get_last_response_headers()` (`HttpRouteTest.php`, 4 occurrences) |
| Rector | `self::` → `$this->` (méthodes non-statiques), `!empty()` → `!== []`, `foreach` → `array_any`, `proc_open` param `null` supprimé |
| Métriques | **Warnings: 0**, **Déprécations: 0** (1419 tests, 4168 assertions) |
| Vérifications | PHPStan level 8 : 0 erreur ✅, PHPUnit : 0 warning/0 dépréciation ✅, GrumPHP ✅ |

### v10.42.19 — Audit CTO : corrections MEDIUM + refactor FormRenderer
| Tâche | Détail |
|-------|--------|
| Enum `ValidationResultStatus` | Créé (6 cas) + 21 magic strings remplacées (`ValidateController`, `ValidateRenderer`) |
| Logs audit dans catch blocks | 7 catch blocks `@silent-ok` modifiés avec `error_log("[AUDIT] ...")` pour traçabilité |
| Refactor FormRenderer | Extraction de `resolveFieldPresentation()` (dérivation HTML5/hint isolée de `field()`) |
| Input validation | Audit complet — codebase déjà durci (trim, filter_var, casts, prepared statements), 0 modif nécessaire |
| Métriques | Enums métier : 8 → **9** (ajout `ValidationResultStatus`) |
| Vérifications | PHPStan level 8 : 0 erreur ✅, PHPUnit : 1419 tests ✅ |

### v10.42.18 — CS Fixer sur src/Render/ + régénération baseline PHPStan
| Tâche | Détail |
|-------|--------|
| CS Fixer | 2 fichiers heredoc à réindenter résolus (AdminFormsRenderer, NavigationRenderer) + réindentation/fix style sur l'ensemble de `src/Render/` (49 fichiers, +378/-382) |
| Baseline PHPStan | Régénérée — 18 entrées supprimées (faux positifs éliminés par la réindentation) |
| Fichiers | `src/Render/` + templates + `install.php`, `DatabaseMigrations.php`, `seed_default_forms.php`, `phpstan_inst_stubs.php` |
| Nettoyage | TODO.md reflète l'état réel (CS Fixer, relance personnalisable, baseline PHPStan marqués ✅) |
| Vérifications | Baseline 463 erreurs (362 entrées), PHPUnit 1419 tests ✅ |

### v10.42.16 — Régénération baseline PHPStan (nettoyage entrées stale)
| Tâche | Détail |
|-------|--------|
| Contexte | Baseline `phpstan-baseline.neon` jamais régénérée après cleanups Waves 1/2 (v10.42.15) → 572 entrées ignoreErrors obsolètes (erreurs corrigées + faux positifs `shipmonk.deadMethod`) |
| Action | `phpstan --generate-baseline --allow-empty-baseline` exécuté |
| Avant | 933 entrées ignoreErrors (1727 erreurs comptabilisées) |
| Après | 362 entrées ignoreErrors (463 erreurs réelles) |
| Supprimé | 571 entrées stale (-78% du fichier) |
| Erreurs restantes | `variable.undefined` (325, ~70% — templates), `missingType.noUntypedArray` (16), `offsetAccess.notFound` (14), `booleanNot.exprNotBoolean` (12), `shipmonk.arithmeticOnNonNumber` (12) |
| Résidu traité | L'entrée v10.42.15 "Résidu / à faire" est maintenant **obsolète** — baseline propre |
| Vérifications | PHPStan level 8 : 0 erreur ✅, PHPUnit : 1419 tests ✅, GrumPHP (phpstan/rector/deptrac) ✅ |
| Rector fix | Suppression règle dépréciée `DisallowedEmptyRuleFixerRector` (erreur CI) |

### v10.42.17 — Relance personnalisable par formulaire
| Tâche | Détail |
|-------|--------|
| Contexte | Paramètres de relance (`delai_relance_h`, `relance_max`) globaux dans `settings` — pas de personnalisation par formulaire |
| Migration v36 | Colonnes `relance_delai_h` (1-720h) + `relance_max` (0-20) ajoutées à `forms` avec CHECK constraints + DELETE settings globaux + fallback 48h/3 pour formulaires existants |
| FormRepository | SELECT/INSERT/UPDATE mis à jour + méthode `getRelanceConfig()` (retourne `[delai, max]` avec fallback) |
| TokenReadCheckTrait | `findBlocked()` utilise seuil per-form (`f.relance_delai_h * 2 * 3600`) |
| TokenService + remind.php | Lecture per-form via `getRelanceConfig()` / JOIN forms (fallback 48h/3) |
| AdminFormCrudHandler | Validation bornes (1-720h, 0-20) + defaults (48, 3) à la création |
| Cleanup | 10 fichiers modifiés pour retirer lecture/settings globaux (AdminSettingsHandlers, MonitoringController, install.php, etc.) |
| Code mort | `src/Render/AdminFormsRenderer.php` : section relance supprimée |
| Tests | `PendingAndBlockedTest.php` adapté pour seuil per-form |
| Vérifications | PHPStan level 8 : 0 erreur ✅, PHPUnit : 1419 tests ✅, GrumPHP (phpstan/rector/deptrac) ✅ |

### v10.42.15 — Durcissement typage : `array<string, mixed>` → array shapes précises
| Tâche | Détail |
|-------|--------|
| Contexte | PHPStan level 8 : règle `NoUntypedArrayParameterRule` flagge les `array<string, mixed>` trop vagues (clés indétectables) — voir AGENTS.md "array shapes" |
| Triage | exp-3 : 101 occ / 43 fichiers, catégorie A=43 à corriger, B=JSON/tolérance légitime, C=frontière (à ne pas toucher) |
| Verdict | ora-1 : shapes majoritaires + `@phpstan-type` aliases dans les fichiers sources (pas de src/Type/), DTO ponctuel uniquement si agrégat ≥2 sources ; pas de DTO pour rows SQL |
| Correction | Export/Attachment/ValidatorData/FormJsonValidator + PageRenderer/FormRenderer/MySubmissionsRenderer/IndexRenderer/NavigationRenderer/ErrorRenderer/ConfirmActionRenderer/ValidateRenderer + 4 Admin handlers CRUD |
| Leçon règle | `NoUntypedArrayParameterRule` utilise une regex qui ne matche PAS les shapes imbriqués inline ni les aliases sur param → utiliser un shape inline simple ou un alias au **class docblock** (ex. `FormFieldRow`) |
| Résultat | phpstan niveau 8 projet complet : **0 erreur** ✅ — grep de contrôle : 59 `array<string, mixed>` restants, tous catégorie B/C/N-A, 0 fuite catégorie A |
| Wave 3 (ValidateRenderer) | Le `@param` manuel à 8 clés (shape dupliquée, dérivante de l'alias canonique) remplacé par `@phpstan-import-type FormFieldRow` — **pas un bug de rendu** (appel L206 ordre correct, toutes les clés lues par `field()` présentes/typées) ; simple imprécision PHPDoc, alignement sur la source de vérité (règle AGENTS.md 1) |
| `reportUnmatchedIgnoredErrors` | exp-2 : 46 ignores inline audités, tous légitimes → flag activé puis **laissé à `false`** sur `phpstan.neon` (l'activer remonterait 572 entrées baseline stale + 14 faux positifs `shipmonk.deadMethod`). `tests/phpstan.neon` : flag inchangé — bloc ignoreErrors massif non audité. Décision : nettoyer la baseline d'abord (voir Résidu) |
| Hygiène | sta-1 : artefacts untracked nettoyés (5 `tmp-*.zip` + 4 dossiers cache Composer dans `vendor/composer/`) + `edenai-llm-cache-pricing.*` ajouté à `.gitignore` |
| Résidu / à faire | `phpstan-baseline.neon` : 572 entrées stale (`@phpstan-ignore`/ignoreErrors ne matchant plus après cleanups Waves 1/2, dont 14 faux positifs `shipmonk.deadMethod`) → régénérer `phpstan --generate-baseline` puis seulement réévaluer `reportUnmatchedIgnoredErrors: true` |
| Tests | PHPUnit 1419 tests / 4164 assertions / 0 failure (5W/3D préexistants) ✅ |

### v10.42.14 — Formulaire "Pense-bête" (self-reminder)
| Tâche | Détail |
|-------|--------|
| Nouveau formulaire | "Pense-bête" — self-reminder avec date cible |
| Champs | `note_objet_du_rappel` (Zone de texte, obligatoire), `date_cible` (Date, obligatoire) |
| Circuit | Étape unique "Auto-validation" avec destinataire `{{owner}}` |
| ID formulaire | `ea8f7387-1676-43a1-90ba-a61ea8824e8c` |
| Création | Via UI admin (pas de code) — prévisualisation OK ✅ |

### v10.42.13 — Enum `SubmissionField` pour éliminer les magic strings
| Tâche | Détail |
|-------|--------|
| Bug PHP 8.5 | `MyValidationsRenderer.php` : accès directs `$data['prenom']`, `$data['affectation']`... sans garde-fou → warnings « Undefined array key » sur formulaires sans ces champs |
| Fix initial | Accès null-safe `?? ''` (lignes 91-92) — appliqué manuellement |
| Refactor | Helper `src/Forms/SubmissionData.php` (NOUVEAU) : `get()` (extraction chaîne safe) + `has()` (vérification existence + non-vide) |
| Migration | `MyValidationsRenderer.php` : 4 accès remplacés (lignes 82, 92-93, 175, 182-191) vers le helper |
| Tests | `--filter MyValidations` : 2 tests, 3 assertions ✅ ; PHPStan level 8 : No errors ✅ |
| Leçon | Le fix initial était un travail @stagiaire (1 ligne, pattern mécanique) — à déléguer systématiquement |

### v10.42.11 — Cache-busting assets par version (enum AssetType) + persona JS externalisé
| Tâche | Détail |
|-------|--------|
| Bug prod | Assets servis avec `max-age=86400` sans version d'URL → cache navigateur périmé 24 h après déploiement (CSS `v10.42.7` encore servi alors que le site était en `v10.42.10`, vérifié en prod : bouton « Supprimer » + barre d'action my_submissions en style brut) |
| Enum | `src/Enum/AssetType.php` : `Css`/`Js` — liste fermée portée par enum (règle AGENTS.md #12) ; `assets.php` valide via `AssetType::tryFrom()` sans `helpers.php` (pas de `session_start()`) |
| Cache-busting | `HtmlService::assetUrl(AssetType, $file)` → `assets.php?type=…&v=<version CHANGELOG>` ; appliqué dans `PageRenderer` (css + app.js) et `form_content.php` (form-progress, form-conditions) |
| Persona JS | JS inline du dropdown persona extrait de `templates/persona_js.php` (supprimé) vers `assets/persona.js`, servi avec nonce CSP + cache-busting via `NavigationRenderer::footer()` |
| Tests | `test_assets_cache.php` : checks index/form.php passés en regex avec `&v=X.Y.Z` |
| Docs | AGENTS.md : règle ### 12 « Pas de string magiques pour une liste fermée — enum obligatoire » + item 10 de checklist (rédigée et appliquée par le stagiaire) |
| Vérifs | PHPUnit 0 fail, test_assets_cache OK |

### v10.42.9 — Fix régression admin_forms (sections vides) + Playwright sur MS Edge
| Tâche | Détail |
|-------|--------|
| Fix sections vides | `AdminFormsController` recharge steps/steps_by_ordre/form_fields/owners/existing_groups + `validation_html`/`preserved_json` du dispatch (régression 828a54f) |
| Nouvelle méthode repo | `FormStepsTrait::getStepsWithRecipientObjects()` — steps + recipients en objets `{id, email}` (batch `IN`) |
| Test unitaire | `FormRepositoryTest` : 2 tests recipients objects (2 steps/2 recipients + étape vide + form inexistant) |
| Test e2e | `tests/test_e2e_admin_forms.js` : 11 assertions — pas de « Aucune étape/champ/propriétaire », 4 steps, 4 chips, 22 champs, 2 owners |
| Playwright Edge | 4 fichiers JS migrés `firefox` → `chromium.launch({channel:'msedge'})` + AGENTS.md mis à jour |
| Vérifs | PHPUnit 1417/0 fail, PHPStan level 8 OK fichiers modifiés, e2e admin_forms 11/11 + full_flow 5/5 |

### v10.42.8 — Purge PII complète (git filter-repo + force-push) + baseline PHPStan régénérée
| Tâche | Détail |
|-------|--------|
| Audit PII | Repo public (isPrivate: false) — ~45 occurrences nominatives + adresses service réelles dans 87 fichiers trackés |
| Nettoyage HEAD+historique | git-filter-repo --replace-text : `olivier.noblanc@dreets.gouv.fr` → `admin.local@exemple.invalid`, `DREETS\olivier.noblanc` → `DREETS\admin.local`, domaine `dreets.gouv.fr` → `exemple.invalid` (case-insensitive), `dreets-bfc.supportesic` → `service.support` |
| Mailmap auteurs | NOBLANC/Olivier Noblanc/onoblanc unifiés vers `oliviernoblanc@users.noreply.codeberg.org` |
| Force-push | master réécrit (SHA 54d781b), backup bundle conservé |
| Artefacts CI | 31 artefacts coverage supprimés via API — 245 plus anciens restants (expiration GitHub progressive) |
| Baseline PHPStan | Régénérée : 479 erreurs (vs 491, -12 grâce aux strings réécrites) |
| Résidu | phpstan-baseline.neon : 3 `@dreets` dans patterns regex non matchés par règles littérales (généré, se régénère au prochain phpstan --generate-baseline) |

### v10.42.7 — Filet e2e anti-warnings PHP (index) + 2 bugs templates + gitignore SQLite
| Tâche | Détail |
|-------|--------|
| Nouveau e2e | `tests/e2e/index_pages_no_warning.spec.js` : 7 pages (/, health, docs, form onboarding, admin settings, monitoring, mes soumissions) — 200 + corps sans warning + stderr sans erreur. Header `AUTH_USER` + env `E2E_ADMIN_AUTH` (les admins locaux sont seedés par email ; `DREETS\admin` n'existe qu'en CI). 21 assertions, 0 échec local. Enregistré dans run_all.js |
| Bug FormRenderer | `$aria_attr` calculée mais absente du tableau `$vars` → warning « Undefined variable: aria_attr » sur chaque champ. Fix : `'aria_attr' => $aria_attr` ajouté |
| Bug DocumentationService | `renderRgpd()` sans `$legal_mentions` + `loadTemplate()` sans param vars → warning sur la page docs. Fix : signature `loadTemplate($filename, array $vars = [])` + `extract($vars)` |
| gitignore | Patterns `*.db-shm`/`*.db-wal` ajoutés (artefacts SQLite WAL/SHM non couverts par `*.db`) |

### v10.42.6 — Fix CSS corrompu (filemtime warning) + tests durcis
| Tâche | Détail |
|-------|--------|
| Bug | `assets.php` : `filemtime()` avant `is_file()` → warning PHP dans le corps CSS au 1er hit après déploiement (cache froid). Fix : `is_file()` d'abord |
| Trous tests | test_assets_cache.php ne vérifiait que status+headers (jamais le corps) ; cache froid jamais garanti (pas de purge) ; display_errors=Off en CI masquait le warning |
| test_assets_cache.php | Purge cache avant démarrage + `-d display_errors=1 -d error_reporting=E_ALL` + assertion « corps CSS pur » (début `/*`, aucun pattern erreur PHP) |
| Nouveau e2e | `tests/e2e/assets_css_pure.spec.js` : corps pur + stderr sans erreur sur cache froid ET cache chaud — enregistré dans run_all.js |
| helpers.js | `killExistingServer()` cross-platform (netstat+taskkill Windows) ; exit codes du kill volontaire non loggés comme crashs (flag `stopping`) |
| Env dev | PHP scoop : mbstring/pdo_sqlite/sqlite3 activés dans php.ini principal (le `php -S` sans PHP_INI_SCAN_DIR n'avait pas les extensions → 500 health) ; doublons retirés de cli\php.ini. ⚠️ php.ini principal non persisté (perdu à l'update scoop) |

### v10.42.2 — Correction PHPStan massive (959 → 489 erreurs)
| Tâche | Détail |
|-------|--------|
| Rector | ~80 fichiers corrigés automatiquement (TYPE_DECLARATION, CODE_QUALITY, DEAD_CODE, STRICT_BOOLEANS, EARLY_RETURN) |
| phpstan-rules | 4 erreurs corrigées (types, return, regex rule fix) |
| Controllers | ~50 erreurs (boolean checks, unsafeArrayKey, argument.type) |
| Repositories | ~30 erreurs (array shapes ajoutées) |
| Services | CacheService, AuthService, ValidationService, WorkflowEngine corrigés |
| MonitoringController | 7 erreurs `list<...>` vs `array<int, ...>` |
| offsetAccess.notFound | 15 erreurs corrigées avec guards null |
| Templates variable.undefined | ~250 erreurs restantes — nécessite lecture Context/Renderer |
| Tests | 1415 tests, 0 failures, 0 errors |

### v10.42.1 — Nettoyage duplications CI (988 lignes)
| Tâche | Détail |
|-------|--------|
| FormRepository | -376 lignes → délègue à FormStepsTrait, FormFieldsTrait, FormOwnersTrait |
| WorkflowEngine | -274 lignes → délègue à WorkflowAdvancer |
| AuthService | -154 lignes → délègue à AdminRequestManagementTrait |
| SubmissionRepository | -137 lignes → délègue à SubmissionPurgeTrait |
| DashboardRenderer | -70 lignes → template submission_detail.php |
| Bugs fixés | `updateField()` et `updateStep()` (check falsy incorrect) |
| Tests | PHPUnit + E2E OK |

### v10.42.0 — H-01 Refactor 14 fichiers > 350 lignes
| Tâche | Détail |
|-------|--------|
| AdminFormsRenderer | 1331 → 281 lignes (-79%) — 10 templates extraits + AdminFormsContext DTO |
| MonitoringRenderer | 698 → 233 lignes (-67%) — 7 sections en templates |
| InstallRenderer | 402 → 165 lignes (-59%) — wizard en templates |
| TokenRepository | 578 → 17 lignes (-97%) — délègue à TokenReadQueriesTrait + TokenWriteQueriesTrait |
| lib_wrappers.php | 573 → 67 lignes (-88%) — splitté en 12 fichiers spécialisés |
| SubmissionRepository | 799 → 733 lignes (en cours) — traits en cours |
| FormRepository | 549 → 604 lignes (refactoré avec traits) |
| AuthService | 401 → 451 lignes (refactoré avec trait) |
| FormController | 465 → 504 lignes (templates) |
| AdminSettingsRenderer | 517 → 280 lignes (en cours) |
| DashboardRenderer | 437 → 475 lignes (templates) |
| NavigationRenderer | 396 → 426 lignes (templates) |

### v10.38.2 — H-01 DocumentationService refactorisé (1754→83)
| Tâche | Détail |
|-------|--------|
| DocumentationService | 1754 → 83 lignes (-95%) — 11 méthodes render* câblées sur templates existants via `loadTemplate()` |
| Templates vérifiés | 11 templates `src/Docs/templates/*.php` mis à jour avec contenu extrait des méthodes |
| `admin_section.php` | 388 lignes — template HTML, pas du code (hors scope règle 350) |

### v10.41.0 — Refactor DocumentationService (templates créés) + SampleFormsService
| Tâche | Détail |
|-------|--------|
| DocumentationService | Templates créés dans `src/Docs/templates/` (11 fichiers) mais classe inchangée |
| SampleFormsService | Emails `@exemple.invalid` rendus configurables via setting `sample_form_domain` |
| H-08 | AuthServiceTest : 11 markTestSkipped supprimés (seed phpunit_bootstrap) |

### v10.38.0 — Fix isolation tests + suppression encryption morte
| Tâche | Détail |
|-------|--------|
| Isolation tests | BackupControllerTest ne supprime plus `testeur@e2e.test` de admins — full suite passe (1415 tests, 0 fail) |
| Encryption supprimée | 11 tests retirés (feature morte, APP_ENCRYPTION_KEY jamais en prod) |
| Tests obsolètes | 3 tests retirés (c44f21b, properties `$database` supprimées des services) |
| Admin routes e2e | `admin@ci.test` → `testeur@e2e.test` (30 failures fixées) |
| PHPStan | 0 erreur, level 8 |

### v10.28.0 — Persona self-agent, suppression confirmation
| Tâche | Détail |
|-------|--------|
| Persona self-agent | L'admin voit l'interface avec ses propres droits réduits (pas un autre utilisateur) |
| Suppression confirmation | Flow persona en 1 clic (avant : 3 étapes). ConfirmActionController allégé. |
| Code mort supprimé | `findDistinctSubmitters()` (SubmissionRepository), `persona_start`/`persona_stop` (ConfirmActionController) |
| Tests TDD | `testPersonaGetDoesNotRedirectToConfirmation`, `testPersonaStopDoesNotRedirectToConfirmation` |

### v10.25.0 — Enforcement du repository pattern via PHPStan
| Tâche | Détail |
|-------|--------|
| Règle PHPStan noDirectPdo | `spaze/phpstan-disallowed-calls` configuré : 3 volets (get_pdo, getPdo, prepare/query/exec) avec allowlist repositories/migrations/legacy |
| Migration 14 services | WorkflowEngine, AuthService, StatsService, TokenService, RgpdService, FieldService, PersonaService, CronService, ExportService, MailService, ValidatorDataService, SampleFormsService, NavigationRenderer — 0 accès PDO direct |
| Migration 7 controllers | BackupController, RgpdController, AdminFormsController + 4 handlers — paramètre PDO supprimé du dispatch |
| 3 nouveaux repos | PersonaRepository, LazyCronRepository, MailRepository |
| ~40 méthodes repo | Ajoutées sur FormRepo, SubmissionRepo, TokenRepo, AdminRepo, AttachmentRepo |
| Baseline PHPStan | 676 → 526 erreurs |
| Tests E2E fixés | 2 tests hardcodés (count 8) → dynamiques |

### v10.25.0 — Enums métier + Deptrac + NoMagicStringRule
| Tâche | Détail |
|-------|--------|
| 7 enums créés | SubmissionStatus, FieldType, ValidationAction, FilledBy, FieldVisibility, AdminRequestStatus, UrgencyLevel |
| Migration strings métier | 39 fichiers migrés, 0 raw string restante hors comments/CSS/SQL aliases |
| NoMagicStringRule | 22 strings bloquées par PHPStan, 76 violations dans baseline |
| Deptrac 4.7.1 | 6 layers, 0 violations, branché à GrumPHP |
| rector.php | UP_TO_PHP_85, règle custom ReplaceMagicStringWithEnumRector |
| Baseline PHPStan | 526 → 775 (+ NoMagicStringRule) |

### v10.23.0 — Migration v31 (durcissement SQL) + fix MailService send()/sendDetailed()
| Tâche | Détail |
|-------|--------|
| Migration v31 | 4 colonnes enum-like supplémentaires protégées par CHECK (field_type ×2, filled_by svd, status mail_log). 9 au total avec v30. |
| MailService::send() vs sendDetailed() | Deux implémentations SMTP dupliquées et divergentes — send() (tout le workflow réel) ne configurait ni auth SMTP ni TLS, contrairement à sendDetailed() (bouton test admin uniquement). send() délègue maintenant à sendDetailed(). |
| mail_log | Jamais alimentée malgré l'affichage monitoring déjà construit — corrigé dans le même commit. |

### v10.22.0 — Bug bounty : send_mail() fantôme, fuseau remind.php, code mort
| Tâche | Détail |
|-------|--------|
| send_mail()/build_mail_html()/render_email_template()/format_bytes() | N'existaient qu'en stub PHPStan — Fatal Error au runtime réel. Impact : remind.php (relances jamais envoyées), alert_check.php (script entier plantait), SubmissionViewController (page utilisateur plantait avec pièce jointe). Voir CHANGELOG v10.22.0. |
| remind.php fuseau horaire | Même bug que #12 (alert_check.php), jamais reporté sur ce script jumeau. Fix DateTimeZone('UTC') explicite. |
| MailerService | Code mort confirmé (consolidée dans MailService, jamais supprimée) — supprimée avec son test. |
| BaseController | 4 propriétés jamais lues (fields/mail/workflow/conditions) — supprimées. |

### v10.21.0 — Harnais e2e Linux + bug findBlocked() + couverture TokenRepository
| Tâche | Détail |
|-------|--------|
| E2E "8 vs 18 forms" | Non reproductible sur environnement propre — 3 runs complets consécutifs (1285-1321 tests) donnent 8 forms stable et les 2 tests passent. La vraie cause du blocage : le harnais e2e ne s'exécutait jamais réellement sur Linux (5 bugs en cascade, voir CHANGELOG v10.21.0), masquant l'état réel derrière un skip silencieux. |
| Couverture TokenRepository | 13 méthodes non testées → 36 tests ajoutés (`tests/PHPUnit/Repository/TokenRepositoryTest/`). A révélé un bug de production réel dans `findBlocked()` (comparaison REAL/TEXT, jamais aucun résultat retourné) — voir CHANGELOG. |
| start_server.php + HttpRouteTest.php | 5 bugs harnais e2e corrigés (argument pidfile, environnement proc_open vide, contexte file_get_contents, expose_php, constantes pcntl) — détail complet dans CHANGELOG v10.21.0. |

### Fixes de tests
| Tâche | Détail |
|-------|--------|
| TokenService constructeur | 6 args → 5 (WorkflowEngine supprimé) |
| Test PDO busy_timeout | PRAGMA busy_timeout = 5000 |
| ExportServiceTest slugs | 8 slugs hardcodés → uniqid() |
| GlobalFunctionsTest regex | PCRE2 lookbehind corrigé |
| setAccessible() déprécié | 4 appels supprimés (PHP 8.5) |
| saveValidatorData() INSERT | UUID ajouté (id NOT NULL manquant) |
| addOwner() INSERT | UUID ajouté (id NOT NULL manquant) |
| Migration v28 | tokens.action, admin_requests.reviewed_at/reviewed_by, seed testeur@e2e.test |
| RgpdServiceTest skip | Submission créée dans le test |
| 77 WorkflowEngineTest skips | Pattern DELETE-based cleanup (helpers + tearDown) |
| 4 AuthServiceTest skips | tearDown restaure $_SERVER |
| TokenServiceTest failures | Tests non-admin définissent $_SERVER |
| persona test skip | 3 scénarios testés |

### Fixes de bugs métier (16 bugs audit)
| # | Bug | Fix |
|---|-----|-----|
| 1 | `done_at` double sens (regenerate) | `tokens.invalidated_at` + filtres |
| 2 | Lost update `submissions.data` | `appendToDataJson()` optimistic locking |
| 3 | `rgpd_consent` manquant SELECT | Ajouté au SELECT |
| 4 | Échéances en retard mal classées | `(int)` → `(int) floor()` |
| 5 | Code mort `FieldService::getValidatorStatusBatch` | Supprimé |
| 6 | StatsService `invalidated_at` | Filtre ajouté |
| 7 | Checkbox required jamais vérifiée | Suppression exclusion |
| 8 | `delegate()` reproduit bug #1 | `invalidated_at = NOW` |
| 9 | Checkbox required (FormController) | Suppression exclusion |
| 10 | Dead code `SubmissionRepository::create()` | Tests migrés vers `createWithRgpd()` |
| 11 | Sujet email alerte trompeur | `abs()` remplacé par condition |
| 12 | Double alerte UTC/Paris | `gmdate()` pour comparaison |
| 13 | `delai_relance_h` sans défaut | Ajout `'48'` par défaut |
| 14 | `audit_log.ip` toujours NULL | Capture `REMOTE_ADDR` |
| 15 | Condition étape réfère champ demandeur | Vérification dans `FormJsonValidator` |
| 16 | Email "Refuser" affiche "Approuver" | Titre dynamique |

### Infrastructure
| Tâche | Détail |
|-------|--------|
| E2E tests Windows | Wrapper PHP + PowerShell Start-Process |
| Health check | sqlite3 → pdo_sqlite |
| testConnection() | Loose comparison pour SQLite |
| xdebug off permanent | xdebug.mode=off |
| CI PHPUnit + E2E | Ajoutés au pipeline Woodpecker |
| gate.sh sync check.ps1 | 12 étapes synchronisées |
| AGENTS.md | 9 règles d'audit ajoutées |
| gitignore shipmonk rules.neon | `vendor/shipmonk/dead-code-detector/rules.neon` ajouté au gitignore allow-list — manquait côté prod, PHPStan échouait au deploy |

---

## 🎯 Ce qui reste

**À faire en premier :**
- ✅ **Validation via CI** : run GitHub Actions **`35117202626`** (commit `04ca603`) → **15/15 jobs verts** (PHPUnit, Infection, Tests fonctionnels, E2E Playwright, PHPStan ×5). CSP Check vert sur `5308f32` (`csp-check.yml` filtré par `paths:` — non re-déclenché sur le commit docs/test). État : PHPUnit **1669/5025** (v10.42.36), PHPStan level 8 0 erreur, régressions **17/17** ; gate locale **SUCCÈS (15 étapes, e2e Playwright inclus)**.
- **Nettoyer la fuite `PersonaServiceTest::setUp`** : la ligne `admins` `admin@test.com` est insérée sans jamais être supprimée (pollution d'ordre pour tout test vérifiant `isAdmin()` derrière) — `testRegenerateRefusesInvalidatedToken` a été rendu insensible (v10.42.29), la cause racine reste à supprimer (cleanup tearDown) avec vérification qu'aucun autre test n'en dépend
- **Moderniser `tests/test_routing.php`** (hors CI/gate, stalé depuis v10.1.14c) : le check « pas d'erreur fatale » matche le contenu légitime de la page changelog (`stripos 'Fatal error'` — texte d'entrée v10.21.0, page saine prouvée par test_all) ; attentes structurelles des pages admin stalées (`<link>` assets, `body class page-xxx`) — redéfinir les checks sur le layout actuel

### Audit CTO (rapport : download/CTO_AUDIT_REPORT.md)

55 problèmes identifiés (10 CRITICAL, 13 HIGH, 17 MEDIUM, 15 LOW).
Corrigés : C-06 (email CI), C-08 (README), C-10 (jobs CI), DTO taux_validation, Rector.
Décision projet non négociable : C-04 (display_errors=1) et C-05 (SMTPDebug=3) — voulu.

**Reste à traiter (0 CRITICAL) :**

✅ **Tous les problèmes CRITICAL sont corrigés !**

| # | Problème | Statut |
|---|----------|--------|
| C-03 | `AuditLogService::log()` avale exceptions | ✅ **Corrigé** — suppression du `try/catch`, exceptions se propagent naturellement + fix `!== false` → `!== ''` |
| C-07 | `disallowed-calls.neon` non chargé | ✅ **Déjà inclus** — vérifié, présent dans `phpstan.neon` ligne 4 |

**Corrigés :**
| # | Problème | Statut |
|---|----------|--------|
| C-09 | `schema_initial.php` avale erreurs seeding | ✅ **Corrigé** — exceptions rethrow après `error_log()` |
| H-08 | 45 markTestSkipped | ✅ **Corrigé** — 42 skips légitimes conservés, `SubmissionViewRenderer` créée |
| Encryption (C-01/C-02) | Code encryption | ✅ **Supprimé** — décision projet : zéro encryption (175 lignes de code retirées) |
| H-01 | 13 fichiers > 350 lignes | ✅ **Corrigé** — 0 fichier restant (tous refactorisés) |

**Non-applicable (décision projet) :**
| # | Problème | Décision |
|---|----------|----------|
| C-01 | `SettingsService::encrypt()` silent plaintext | **Zéro encryption** — feature inutile, jamais activée en prod |
| C-02 | AES-256-CBC sans HMAC/GCM | **Zéro encryption** — idem |

**Reste à traiter (HIGH/MEDIUM/LOW) :**
- ~~H-01 : 13 fichiers > 350 lignes~~ ✅ **TERMINÉ** — 0 fichier > 350 lignes !
- ~~H-08 : 45 markTestSkipped~~ ✅ **TERMINÉ** — 42 skips légitimes conservés, `SubmissionViewRenderer` créée
- ~~CS Fixer : 2 fichiers avec heredoc à réindenter (AdminFormsRenderer, NavigationRenderer)~~ ✅ **TERMINÉ** — v10.42.18
- ~~17 MEDIUM~~ ✅ **TERMINÉ** — v10.42.19 (enum `ValidationResultStatus`, 7 logs audit)
- ~~15 LOW~~ ✅ **TERMINÉ** — v10.42.20 (imports, whitespace, styles inline, warnings, déprécations)

### Audit hors sécurité (2026-09-01) — corrections B-FIX1 à B-FIX5

Lane d'audit hors sécurité : corrections de bugs appliquées (B-FIX1 à B-FIX5, détail dans CHANGELOG [10.42.24]), fix `shipmonk.deadMethod` inclus. Findings détaillés restants (risques latents, zones non couvertes) **non retrouvés** dans le dépôt ni la mémoire de session après redémarrage du lane — à réinjecter ici lorsque disponibles. Rien n'a été supposé ni inventé.

| Élément | État |
|---|---|
| PHPUnit | ✅ **1453 tests / 4254 assertions OK** (run complète locale 2026-09-01, après fix deadMethod) — état audit mesuré avant fix : 1451 / 4234 |
| PHPStan | ✅ level 8, **0 erreur** (run complète) — `shipmonk.deadMethod ExportService::generateCsvString` résolu (suppression de la méthode morte en prod, `csvChunks()` public) |
| Dépôt | **29 fichiers suivis modifiés en attente de commit** (27 code/tests + CHANGELOG.md + TODO.md) + 3 fichiers de tests non suivis (AdminImportExportTest, FormValidationHandlerTest, NoDuplicateHtmlAttributesTest) + `edenai-opencode-routing-options.md` (hors périmètre) |
| Corrections d'audit | B-FIX1 (`'0'` = valeur légitime required), B-FIX2 (champs conditionnels + op `in` tableau), B-FIX3 (relance per-form dans export/import JSON), B-FIX4 (conversion Oui/Non checkbox seulement), B-FIX5 (export CSV streaming) — détail CHANGELOG [10.42.24] |
| Bugs confirmés restants | ⚠️ À réinjecter (findings non retrouvés) |
| Risques latents | ⚠️ À réinjecter |
| Zones non couvertes | ⚠️ À réinjecter |

### Audit adversarial post-PR #23 — lot B1→B8 ✅ **TERMINÉ** (2026-09-14)

Les **8 bugs confirmés** B1→B8 identifiés par l’audit adversarial sont **corrigés et committés** (v10.42.30 ; Lane A = `7f49d04`, Lanes B/C incluses dans le commit final). Les **risques R1–R7 sont tous traités** (R1 `820e13e`, R7 `183bac7`, R6 `c24808b`, R5 `c2582ae`, R4 `b666f2c`, R2/R3 `2a2ae2f`) ; les dettes D1–D7 ci-dessous sont **soldées** (2026-09-16 — voir table et CHANGELOG [10.42.33]).

**Validation finale :** gate complète `scripts/check.ps1` **SUCCÈS (14 étapes)** — PHPUnit **1540 tests / 4450 assertions, 0 échec**, PHPStan level 8 (full) 0 erreur, lint + suites fonctionnelles + `run_all` + e2e Playwright OK.

#### Statut B1→B8 (livré)

| Bug | Priorité | Correction livrée |
|-----|----------|-------------------|
| **B1** | haute | ✅ `invalidated_at` exclu de la lecture d’avancement + index unique partiel **v37** (`WHERE done_at IS NULL AND invalidated_at IS NULL`) + audit de recréation. |
| **B3** | moyenne-haute | ✅ SMTP sorti des transactions SQLite (`WorkflowAdvancer` : notifications flushées après `commit()` ; `remind.php` idem). |
| **B2** | moyenne | ✅ `MyValidationsRenderer` : `expires_at`/`filled_at` UTC parsés avec fuseau explicite. |
| **B4** | moyenne | ✅ `TokenService::delegate` refuse un token expiré (miroir de `remind`). |
| **B5** | moyenne-haute | ✅ `regenerate`/`delegate`/`cancel` : succès partiel explicite si le mail échoue. |
| **B6** | moyenne | ✅ `findForExport` expose `invalidated_at`. |
| **B7** | basse | ✅ `AdminAlertsRenderer` : `days_before=0` → classe CSS `passed`. |
| **B8** | basse | ✅ `FormJsonValidator` refuse un objet JSON pour `fields` (`array_is_list`). |

#### Ordre recommandé (historique — B1→B8 et R1–R7 traités)

1. ~~B1 — filtrage des tokens invalidés dans `WorkflowAdvancer`~~ ✅ traité.
2. ~~B3 — SMTP dans les transactions SQLite (`WorkflowAdvancer`, `remind.php`)~~ ✅ traité.
3. ~~B2/B4/B5/B6~~ ✅ traités.
4. ~~B7/B8~~ ✅ traités.
5. ~~R1, R2, R3, R4, R5, R6, R7~~ ✅ tous traités : R4 `b666f2c` (six échecs E2E annulation/BLOB, harnais **95/95, 0 échec**) ; R1 `820e13e` (rollback import sur exception non-PDO) ; R5 `c2582ae` (WAL garanti à la connexion) ; R6 `c24808b` (validation symétrique des conditions JSON, import fail-closed) ; R7 `183bac7` (résidus racine `nul`/`requireAdmin`) ; R2/R3 `2a2ae2f` (revendication CAS des relances + gardes atomiques `sub_status`).

#### Risques (R1–R7 tous traités)

| Élément | État | Détail |
|---|---|---|
| R1 | ✅ Traitée | `AdminImportExportHandler::handleImportForm` ne catchait que `PDOException` — passage à `catch (Throwable)` : `rollBack()` si `inTransaction()` puis relance de l'exception non-PDO (jamais avalée, AGENTS.md règle 9 cat. 1) ; contrat d'erreur `PDOException` conservé. Test `testNonPdoExceptionDuringImportRollsBackAndPropagates` (double PDO dont `commit()` lève une `RuntimeException`) — rouge sans le correctif. Commit `820e13e`. |
| R2 | ✅ Traitée | Revendication atomique (**CAS**) du créneau de relance **avant** l'envoi SMTP : `TokenRepository::tryClaimRelance()` (`relance_count = COALESCE(relance_count,0)+1` sous `AND COALESCE(relance_count,0) = <valeur lue> AND done_at IS NULL AND invalidated_at IS NULL`), `releaseRelanceClaim()` libère le créneau si l'envoi échoue (CAS inverse, ne rabote pas une relance ultérieure). Appliqué à `remind.php` (cron) et `TokenService::remind()` (rappel manuel) : deux workers lisant le même `relance_count` → un seul gagne (plus de doublon ni de plafond `relance_max` contourné). Commit `2a2ae2f`. |
| R3 | ✅ Traitée | Gardes atomiques (**CAS**) sur le statut de la soumission : `SubmissionRepository::closeWithStatus()` ne clôt que si `status = en_cours AND closed_at IS NULL` (retourne `bool`, **premier commit gagne**) ; `markDoneByTokenValue()` / `markDoneAndInvalidatedById()` / `tryInvalidateForDelegation()` exigent une soumission `en_cours`. Les appelants (annulation `TokenService::cancel`, refus `TokenValidationHandler`, clôture `WorkflowAdvancer`) rollback et remontent un conflit explicite / statut `closed` au lieu d'écraser un dossier déjà clôturé. Commit `2a2ae2f`. |
| R4 | ✅ Traitée | Six échecs E2E annulation/BLOB triés et corrigés : `cancel()` appelé avec le demandeur (`submitted_by`) et `$result['success']` au lieu de la truthiness, statut attendu `SubmissionStatus::Annule`, chemin BLOB `__DIR__ . '/test_e2e.php'`, défaut latent `delegate()` truthiness durci. Harnais E2E **95/95, 0 échec** → le verdict « harnais obsolète » est levé. |
| R5 | ✅ Traitée | `Database.php` applique `PRAGMA journal_mode=WAL` à **chaque** connexion (prod et test) via `applyConnectionPragmas()`, au lieu de dépendre uniquement de `apply_schema_initial()` — couvre les connexions ouvertes sans `db_migrate()` et limite les `SQLITE_BUSY` sous accès concurrent. Tests `DatabaseTest` (base SQLite fraîche → WAL ; base de test en WAL). Commit `c2582ae`. |
| R6 | ✅ Traitée | Validation **symétrique** des conditions JSON : `FormJsonValidator` décode puis valide une condition fournie en chaîne JSON exactement comme un objet (`field`/`op`/`value`) au lieu de se contenter du décodage. Un opérateur inconnu passait la validation, était stocké verbatim puis évalué silencieusement à `false` au runtime → import **fail-closed**. Tests `AdminImportExportTest` / `FormJsonValidatorTest`. Commit `c24808b`. |
| R7 | ✅ Traitée | Résidus `nul`/`requireAdmin` supprimés. |

#### Dettes non urgentes

| Élément | État | Détail |
|---|---|---|
| D1 | ✅ Soldée | `filled_at` formaté via `HtmlService::formatDateTimeFr` (renderers) — commit `0e2ce77`. |
| D2 | ✅ Soldée | Message `alert_log` avec le nombre de jours réel — commit `0e2ce77`. |
| D3 | ✅ Soldée | Variable morte `totalTokensCreated` supprimée — commit `c261eea`. |
| D4 | ✅ Soldée | Magic strings remplacées par l'enum `FieldVisibility` — commit `370c18d`. |
| D5 | ✅ Soldée | Hint numérique préservé au round-trip import/export — commit `488d10e`. |
| D6/D7 | ✅ Soldée | 20 suites CLI legacy supprimées (supplantées par PHPUnit) — commit `c2899a5`. |

### Outbox SMTP write-ahead — A1→A5 ✅ **TERMINÉ** (2026-09-15)

`mail_log` devient une véritable file d'attente durable (write-ahead) : le corps HTML est persisté AVANT l'appel SMTP, ce qui rend l'envoi traçable et rejouable.

| Lot | Livrable |
|---|---|
| A1 | Migration **v38** (rebuild `mail_log` : `body_html`, `attempts`, `next_retry_at`, CHECK élargi) + enum `MailStatus` (`pending/sent/error/failed/blocked/dry_run`). Commit `17fea81`. |
| A2 | Ligne `pending` (corps complet) persistée AVANT l'appel SMTP (`MailRepository::insertPending/finalize`) ; envoi **annulé** + échec structuré si l'écriture durable échoue. Commit `72bf87a`. |
| A3 | Worker `MailService::replayOutbox()` : revendication **atomique** (`claimRetryable()` — `BEGIN EXCLUSIVE` + CAS `status/attempts`, bail `next_retry_at`), backoff **15 min**, **échec définitif après 5 tentatives**, reprise des `pending` orphelins (> 15 min). Cron lazy `mail_outbox` (300 s). |
| A4 | `HealthController` : contrôle « File d'envoi des emails » → **503** si échec définitif, **sans fuite de détails** (compte seul ; hôte SMTP et messages d'exception retirés de l'endpoint public). Bannière admin **rouge** sur la page Surveillance. |
| A5 | RGPD minimal : `deleteUserData()` anonymise le destinataire + purge `body_html` ; `exportUserData()` expose les métadonnées d'emails (sans corps) ; `autoPurge()` supprime les emails au-delà de la rétention. |

**Validation :** gate complète `scripts/check.ps1` **SUCCÈS (14 étapes)** — PHPUnit **1614 tests / 4753 assertions, 0 échec** ; PHPStan level 8 **0 erreur** ; lint + suites fonctionnelles + `run_all` + e2e Playwright OK (2026-09-16).

### ~~Baseline PHPStan (816 erreurs — toutes LOW, baseline regenerée)~~ ✅ **TERMINÉ/À JOUR**

~~Toutes les erreurs restantes sont des règles strictes de `phpstan-strict-rules` (style, pas des bugs) ou des faux positifs shipmonk.~~

~~Progrès : toutes les `empty()` dans `src/` remplacées (plus que 5 dans alert_check.php, hors scope).~~
~~Baseline régénérée de 2 → 816 erreurs (intègre maintenant toutes les erreurs ignorées).~~

**État actuel (v10.42.16/v10.42.18)** : baseline régénérée → **463 erreurs** (362 entrées ignoreErrors, -571 stale). `noUntypedArray` : **0** ✅ (Wave 2, v10.42.15). Progrès partiel sur les catégories restantes réalisé tout au long des Waves 1/2 et du cleanup CS Fixer.

| Catégorie | Count |
|-----------|-------|
| `variable.undefined` | 325 (~70% — templates) |
| `missingType.noUntypedArray` | 16 |
| `offsetAccess.notFound` | 14 |
| `booleanNot.exprNotBoolean` | 12 |
| `shipmonk.arithmeticOnNonNumber` | 12 |
| Autres | ~84 |

### DTOs Renderer — migration array $ctx → DTOs typés

Migration terminée pour les catch-all `array<string, mixed> $ctx`/`$state`.
Reste : paramètres individuels déjà documentés en array shapes PHPDoc — bénéfice marginal (DTO seulement si on touche au fichier par ailleurs).

| DTO | Renderer | Propriétés | Statut |
|-----|----------|-----------|--------|
| `AdminFormsContext` | `AdminFormsRenderer` | 14 | **Fait** |
| `SubmissionViewContext` | `SubmissionViewRenderer` | 27 | **Fait** |
| `MonitoringContext` | `MonitoringRenderer` | 27 | **Fait** |
| `AdminSettingsContext` | `AdminSettingsRenderer` | 4 | **Fait** |

### Bug backlog audit — 29/29 vérifiés, 29 fixés

Audit complet des 29 bugs fonctionnels identifiés lors de l'audit initial :
- **29 confirmés fixés** par les sessions précédentes
- **0 reste à corriger**
- **1 faux positif** : #26 (JargonService) — le service est vivant (81 références via `t_jargon()` → `JargonService::translate()`), le TODO avait tort


### ~~Relance personnalisable (feature demandée 2026-08-07)~~ ✅ **TERMINÉ** — v10.42.17

~~Permettre de personnaliser **l'intervalle de rappel** et **le nombre de rappels** par formulaire/workflow (aujourd'hui globaux : `delai_relance_h` = 48h, `relance_max` = 3, settings admin).~~

~~- Objectif : configurable par formulaire (ou par workflow), pas seulement global~~
~~- **Contrainte : garder un cap** (large mais borné) — pas de relances illimitées~~
~~- Contexte : self-reminder via formulaire « Demande de télétravail » (PoC admin_forms)~~

**Livré en v10.42.17** : colonnes `relance_delai_h` (1-720h) + `relance_max` (0-20) sur `forms` (migration v36, CHECK constraints) + `FormRepository::getRelanceConfig()` (fallback 48h/3) + seuil per-form dans `findBlocked()`/TokenService/remind.php. Voir entrée ✅ Terminé.

### CSP — zéro inline (décision 2026-07-30)

**Fait** — cleanup complet le 2026-08-01.

| Directive | État | Détail |
|---|---|---|
| `script-src` | **Fait** | `unsafe-inline` retiré. Scripts noncés via `SecurityService::getScriptNonce()`. |
| `style-src` | **Fait** | `unsafe-inline` retiré (2026-08-01). 84 style="" migrés vers classes CSS. `<style>` noncés. |
| `style-src-attr` | **Fait** | Zéro style="" dans les pages web (cleanup complet). |

Exclusions légitimes : templates email (MailService, TokenService, etc.) — les emails ne passent pas par le header CSP.



| Élément | Décision | Raison |
|---|---|---|
| `App\Core\Config` (classe entière) | **Supprimé** | Enregistrée dans 3 bootstraps parallèles, jamais consultée nulle part |
| `NavigationRenderer::breadcrumb()` | **Supprimé** | Aucun appelant — breadcrumbs supprimés de l'UI |
| `FormRenderer::statusFilter()` | **Supprimé** | Aucun appelant |
| `InstallRenderer::renderPage()` | **Conservé** | Faux positif — utilisée par `install.php` |
| `AuditRepository::getLogs()` | **Conservé** | Sert à vérifier `log()` dans les tests |
| `AdminRepository::isAdmin()` | **Conservé** | Utilisée par 6 tests |
| `SubmissionViewRenderer::renderContent()` | **Conservé** | Testée par CssCoverageTest |


---

## ⚠️ Leçons apprises

1. **TOUJOURS commit avant d'écraser un fichier existant.**
2. **Quand un test modifie `$_SERVER`, le restaurer en tearDown.**
3. **Quand un test dépend d'un état non-admin, le définir explicitement.**
4. **16 bugs trouvés manuellement — PHPStan n'en détecte qu'un seul.** Lire le code, pas juste l'analyser statiquement.
5. **never reuse field for new semantics** — créer une colonne dédiée, pas réutiliser `done_at`.
6. **grep transversal avant de clore une tâche** — un bug correct en isolation peut être incohérent avec le reste du système.
7. **paramètre lié PDO comparé à une expression calculée (pas une colonne) → caster explicitement.** `execute([$val])` lie en TEXT par défaut ; SQLite n'applique l'affinité numérique qu'au contact d'une colonne à affinité définie, pas d'une expression arithmétique. `WHERE CAST(...) - CAST(...) > ?` échoue silencieusement (0 résultat, jamais d'erreur) — `> CAST(? AS REAL)` corrige. Trouvé dans `TokenRepository::findBlocked()`, jamais détecté car aucun test n'existait avant v10.21.0.

---

## 📏 Règles AGENTS.md (addendum audit)

1. Grep le champ/colonne/clé dans tout le dépôt
2. Pas de liste de valeurs dupliquée
3. Pas de réutilisation de champ existant pour un nouveau sens
4. Pas de méthode ancienne inutilisée laissée à côté
5. Dates avec fuseau explicite
6. Texte utilisateur dérivé du même calcul que la logique
7. Test du cas négatif/limite ajouté
8. Colonne enum → contrainte SQL
9. Catch sur chemin critique → relance ou surfacer

---

_Dernière mise à jour : 2026-12-22 (v10.46.0 — acteur validateur réel v51 + option PER-FORM de validation globale v52 ; validation déléguée à la CI, aucun test local). — Historique : 2026-09-18 (Audit robustesse P1-C → P2-E — sauvegarde sidecars WAL/SHA-256, claim atomique alerte, TOCTOU suppression, snapshot export, stats/UTC, migration v40 Paris→UTC ; PHPUnit 1723 tests / 5793 assertions 0 échec, PHPStan projet + tests + no-silent-catch 0 erreur, Rector dry-run OK, Deptrac 0 violation ; CI run 35350411657 16/16 verts + CSP 35347988130/35351022850 verts). — Historique : 2026-09-16 (correctifs BUG1→BUG3 + validation CI — SQL `<> ''` `findActiveWithDeadlineField`, claim relance conservé sur échec réessayable/outbox, rollback `Throwable` `TokenValidationHandler` ; restauration `vendor/PHPMailer` vérifiée sur 13 jobs `ci.yml` + `csp-check.yml` ; test restauration WAL rendu déterministe (instantané VACUUM INTO + marqueur) après échec CI Linux ; suite unitaire 1669 tests/5025 assertions 0 échec ; PHPStan projet + tests 0 erreur ; tests/run_all.php SUCCÈS 5 étapes/17-17 ; gate scripts/check.ps1 SUCCÈS 15 étapes ; CI GitHub Actions run 35117202626 15/15 jobs verts)_
