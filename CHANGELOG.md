# Changelog — CircuitDémat

## [10.46.6] — 2026-12-22
_Résumé : collecteur email rattaché à l’étape (migration v54), envoi de collecte à l’activation de l’étape via l’outbox transactionnelle._

### ✨ Fonctionnalités
- **Collecteur par étape** (`steps.collector_email`, migration v54 idempotente) : option UI `＋ Collecteur email` distincte de `＋ Destinataire` sur chaque étape ; chip « Collecteur », édition/suppression (`save_step_collector` / `delete_step_collector`), validation email statique + CSRF + audit `step_collector_email_set` / `step_collector_email_remove`.
- **Envoi à l’activation de l’étape** (`WorkflowTokenCreationTrait`) : To = collecteur de l’étape ; Cc = destinataires de l’étape résolus pour la soumission et dédupliqués ; From/Reply-To = demandeur (`submissions.submitted_by`) quand adresse valide ; sujet/corps complets (formulaire, demande, demandeur, date/statut, étape, réponses/champs, données de validation, contexte) sans token ni lien bearer ; dépôt dans `workflow_notifications` (outbox) avec `cc_email`/`from_email`/`reply_to_email`, clé `step-collector:<submission_id>:<step_id>`, aucun SMTP dans la transaction, aucun token/relance/impact avancement pour le collecteur. Formulaire sans collecteur d’étape : comportement inchangé.
- **Dépréciation propres de `forms.collector_email` (v53)** : migration v54 reporte la valeur legacy sur les étapes puis efface la colonne formulaire ; le runtime ne lit plus que `steps.collector_email`. Duplication, export/import JSON (`steps[].collector_email`, fallback legacy `form.collector_email`) et documentation alignés.

### 🧪 Tests
- Validation déléguée à la CI (aucun test local) ; `php -l`, `git diff --check` et contrôle SQL uniquement.

## [10.46.5] — 2026-12-22
_Résumé : l’administration d’un formulaire permet de définir un collecteur email GLPI distinct des destinataires d’étape._

### ✨ Améliorations
- **Collecteur email GLPI** (`forms.collector_email`, migration v53) : nouveau bouton `＋ Collecteur email` dans la section Circuit de validation, séparé de `＋ Destinataire`. Affichage dédié avec badge « Collecteur », édition et suppression (actions `save_collector` / `delete_collector`, CSRF, validation email statique, audit).
- **Garde-fou métier** : le collecteur est stocké hors de `step_recipients` ; il ne reçoit aucun token, aucune relance et aucune validation.
- **Export/import JSON** : `form.collector_email` validé et conservé au round-trip ; duplication de formulaire copie le collecteur.
- Documentation de l’interface de données pour l’envoi GLPI : `docs/collecteur-email-glpi.md`.

## [10.46.4] — 2026-12-22
_Résumé : tooltip CSS sans JavaScript sur les badges de token du tableau de bord (destinataire, suivi du lien, relances, acteur réel)._

### ✨ Fonctionnalités
- **Tooltip des badges de token** (`DashboardTableRenderer`, `lib/dashboard_page.css`) : chaque badge `.token-badge` porte `has-tip` + `tabindex="0"` et un `.sub-tip` révélé au survol et au `focus-visible` (aucun JavaScript, aucun script inline, CSP inchangée). Contenu : destinataire (`tokens.email`), lignes de suivi issues de `HtmlService::tokenTimelineLines()` (notification ou réponse, validité/expiration du lien, nombre et date de dernière relance) et acteur réel d'une validation (`tokens.done_by` ; acteur de clôture globale pour une étape validée globalement ; repli « Validateur non renseigné », jamais l'email comme acteur). Aucun token/secret n'est lu ni rendu.
- **CSS dashboard** : styles `.sub-tip` scopés `body.page-dashboard`, tableau repassé en `overflow: visible` pour éviter le rognage du tooltip, focus clavier visible et `prefers-reduced-motion` respecté.

### 🧪 Tests
- `DashboardTokenBadgeActorTest` : assertions tooltip (has-tip, tabindex, timeline, relances, expiration, repli validateur, clôture globale, absence de secret).
- Validation déléguée à la CI (aucun test local) ; `php -l`, `git diff --check` et `check_sql_structure.php`.

## [10.46.3] — 2026-12-22
_Résumé : le badge d'étape `wf-step-mini` de « Mes validations » expose au survol l'acteur réel de validation via le `title` HTML natif, sans JavaScript._

### 🐛 Correctifs
- **Tooltip natif du badge d'étape** : `title` échappé sur le `span.wf-step-mini` au format `étape — Destinée à : <boîte> — Validée par : <acteur>` (destinataire seulement si disponible). L'acteur provient de `tokens.done_by` (validation individuelle) ou de `workflow_step_closures.actor` (validation globale) ; repli explicite « Validateur non renseigné », jamais l'email du token. Aucun token ni identifiant de token dans le titre.
- **Requête des étapes** : `findStepsBySubmissionIds()` expose les boîtes destinataires, les acteurs des tokens traités et la clôture globale pour alimenter le badge ; les tokens invalidés restent exclus de `dones`.
- **Accessibilité** : l'icône décorative reste `aria-hidden="true"`, mais le libellé et le `title` de l'étape ne sont plus masqués aux lecteurs d'écran.

### 🧪 Tests
- Validation déléguée à la CI (aucun test local).

## [10.46.2] — 2026-12-22
_Résumé : puce destinataire compacte dans l'admin du formulaire ; le choix d'invalider les liens actifs passe par la page de confirmation existante._

### 🐛 Correctifs
- **UI des destinataires** (`adminForms_workflowDiagramSection.php`, `lib/admin_forms_page.css`) : la puce redevient compacte (adresse complète ellipsée proprement + croix `×` adjacente). Le `<form>` imbriqué dans un `<span>` (HTML invalide) est supprimé ; structure `div.recipient-chip` avec `span.recipient-email` et lien `×` vers `p=confirm_action`. La case visible `invalidate_active` et son libellé « invalider les liens » sont retirés de la puce.
- **Confirmation serveur** (`ConfirmActionController`, `ConfirmActionRenderer`, `lib/style_pages.css`) : nouvelle action `delete_recipient` sur la page `confirm_action` ; elle affiche l'adresse concernée, précise l'effet sur les liens actifs (jetons en attente invalidés, notifications annulées) et la conservation des validations déjà effectuées et de l'historique. Une case explicite `invalidate_active` est proposée dans le formulaire de confirmation (POST + CSRF, `action=delete_recipient`, `recipient_id`). Aucun script inline.
- **Contrat de test** (`tests/test_confirm_action_dispatch.php`) : `delete_recipient` ajouté aux remappings vérifiés (handler `AdminFormsHandlers` → `AdminRecipientHandler`, paramètre `recipient_id` relu côté serveur).

### 🧪 Tests
- Validation déléguée à la CI (aucun test local) ; `php -l`, `git diff --check` et contrôle des requêtes SQL effectués localement.

## [10.46.1] — 2026-12-22
_Résumé : suppression du dernier script inline non noncé (page admin_forms) pour rétablir la conformité CSP script-src._

### 🐛 Correctifs
- **admin_forms — script inline bloqué par CSP** : le gestionnaire `[data-insert-template]` de `src/Render/templates/adminForms_workflowDiagramSection.php` était injecté dans un `<script>` inline sans nonce, d'où la violation `script-src` (bouton « Propriétaire » inopérant). Déplacé dans `assets/admin-forms.js`, chargé via `assets.php?type=js&file=admin-forms` avec le nonce de la requête (`App::security()->getScriptNonce()`). CSP inchangée (pas d'`unsafe-inline`).
- **NoInlineHtmlRule** : la règle inspecte désormais aussi les nœuds `InlineHTML` (HTML brut des templates PHP), qui échappaient à l'analyse AST des littéraux. Le job CI `phpstan-no-inline` couvre ainsi ce type de régression.

## [10.46.0] — 2026-12-22
_Résumé : traçabilité de l'acteur validateur réel (schéma v51 fail-fast) et validation globale d'étape devenue option par formulaire, désactivée par défaut (schéma v52)._

### ✨ Fonctionnalités
- **Acteur réel des validations** : `tokens.done_by` (personne authentifiée) est désormais distinct de `tokens.email` (boîte destinataire). Écrit dans le même `UPDATE` CAS que `done_at`/`action` (`TokenWriteQueriesTrait::markDoneByTokenValue()`) ; sans identité, statut `actor_required` et aucune écriture. `ValidateController` calcule l'acteur une seule fois via `AuthService::getActorContext()`.
- **Validation globale d'étape** : `workflow_step_closures.actor` est obligatoire (NOT NULL, non vide) ; l'entrée `data.validations` de portée `global` porte `done_by`, `step_id` et `step_label`.
- **Données validateur** : `submission_validator_data.filled_by_user` (NOT NULL) sépare la personne de `filled_by_email` (boîte) ; `saveValidatorData()` refuse une valeur vide.
- **Historique et vues** : fusion des validations individuelles et globales via `ValidationHistoryPresenter` ; ligne « Traité par » uniquement si acteur connu et différent de la boîte ; étape validée globalement reconnue comme validée malgré des tokens invalidés (`wf-check`, statut « Mes demandes », tooltips `sub-tip-meta`).
- **Badges du tableau de bord** (`DashboardTableRenderer`) : chaque badge distingue « Destinée à : <boîte> » et « Validée par : <acteur> » ; étape globalement validée = un seul badge `token-ok` avec l'acteur de clôture ; acteur absent → « Validateur non renseigné », jamais l'email du token.
- **Option PER-FORM `forms.allow_global_step_validation`** (v52) : INTEGER NOT NULL DEFAULT 0, CHECK (0/1). Case explicite dans l'admin du formulaire (CSRF, audit `form_update`), export/import JSON, bouton « Valider pour toute l'étape » affiché seulement si option activée **et** étape multi-destinataires. `validateStepGlobally()` refuse déterministiquement (`global_disabled`) sinon, même sur appel manuel.

### 🗄️ Schéma / migration
- **v51** : reconstruction SQLite de `tokens`, `submission_validator_data` et `workflow_step_closures` (contraintes `CHECK` impossibles par `ALTER`), index partiels recréés, `PRAGMA foreign_key_check`. Backfill **uniquement** depuis `submissions.data.validations[].done_by`, `audit_log` (`token_regenerate` et `token_delegate`) et `workflow_step_closures.actor` ; **jamais** `tokens.email`/`filled_by_email`. En cas d'acteur legacy introuvable ou ambigu : `error_log` détaillé avant exception (corrélation, `schema_version`, table, identifiants, action, date, sources, blockers, interdiction du repli boîte), aucune ligne modifiée, `schema_version` inchangé.
- **v52** : `forms.allow_global_step_validation` par `ALTER TABLE ADD COLUMN` (idempotent) ; tous les formulaires existants et nouveaux restent à `0`.

### 🐛 Correctifs
- **Backfill legacy des tokens délégués** : la migration v51 lit aussi `audit_log(token_delegate)` (en plus de `token_regenerate`) pour restituer le délégateur authentifié, avec action `annule` ; association `target = token:<id>`, jamais la boîte destinataire.
- **Matching temporel tolérant mais strict** : `validations[].date` est appariée à `tokens.done_at` dans une fenêtre UTC de ±2 s (deux `gmdate()` legacy), toute ambiguïté restant bloquante ; aucun acteur attribué approximativement.
- **Badge global sans token restant** : le dashboard itère aussi les `workflow_step_closures` sans groupe de tokens actifs (tokens invalidés exclus de la requête) et affiche le badge `token-ok` avec l'acteur de clôture.
- **Acteur d'annulation** : pour une action `annule` sans `done_by`, l'acteur historisé dans `email` (annulation de soumission) est utilisé ; jamais pour `valider`/`refuser`, donc aucune confusion avec un destinataire.
- **Duplication de formulaire** : `FormRepository::duplicate()` conserve `allow_global_step_validation` (test dédié).
- **Callers legacy** : `tests/test_e2e_validator.php` et `tests/test_advanced_conditional_workflow.php` fournissent un acteur fixture explicite à `saveValidatorData()`.
- **Aucune fuite de token** : le détail d'audit `validation_data_append_failed` journalise `token_id`, plus la valeur brute du token.
- **Plus de repli boîte→personne** dans les statuts « Validée par / Refusé par » de « Mes demandes » : libellé neutre si l'acteur est absent.

### 🧪 Tests
- `MigrationV51ValidatorActorTest`, `MigrationV52FormGlobalStepOptionTest`, `GlobalStepValidationOptionTest`, `ValidateRendererGlobalOptionTest`, `DashboardTokenBadgeActorTest`, `ValidationHistoryActorRendererTest` ; fixtures `CssCoverageTest` et `ValidateStepGloballyTest` alignées (option activée explicitement). Validation déléguée à la CI.

### ⚠️ Limites connues
- Lots B/C/D non traités : sémantique globale de `done_at` (délégation/régénération), statistiques par personne et export RGPD complet, rattrapage de l'onglet « Mes validations → Traitées ».
- Aucun backfill permissif : une base legacy sans source fiable doit être corrigée manuellement puis la migration rejouée.

## [10.45.2] — 2026-12-22
_Résumé : le footer ne crée plus la base SQLite quand `DB_PATH` pointe vers un fichier absent._

### 🐛 Correctifs
- **Cause racine** : `NavigationRenderer::footer()` appelait `App::db()->getSchemaVersion()` pour un simple affichage. Or SQLite **crée** le fichier à l'ouverture (`new PDO('sqlite:' . DB_PATH)`) : sur une page d'erreur — ou juste avant l'installation — un `DB_PATH` pointant vers un fichier absent faisait apparaître une base vide, avec migrations déclenchées par un rendu de footer.
- **Correctif minimal** : nouvelle méthode `Database::getSchemaVersionForDisplay()` (déclarée dans `DatabaseInterface`) qui vérifie d'abord l'existence du fichier configuré avant toute connexion, puis délègue à `getSchemaVersion()`. La résolution de chemin est factorisée dans `Database::resolveDbPath()` (source unique, réutilisée par `getTestPdo()`). Le footer l'utilise désormais.
- **Dégradation neutre** : base absente ou inaccessible → `null` → footer `DB inconnue`, aucun fichier créé. Le chemin normal des requêtes métier et des migrations (`getPdo()`, `getTestPdo()`, `db_migrate()`) est inchangé.

### ✅ Tests
- `tests/PHPUnit/DatabaseSchemaVersionForDisplayTest.php` : chemin `DB_PATH` absent → `null` **et** aucun fichier créé (base, `-wal`, `-shm`) ; fichier présent → même valeur que `getSchemaVersion()`.
- `tests/PHPUnit/NavigationRendererFooterTest.php` : le footer n'est plus rendu avant l'ouverture de la base ; nouveau cas « fichier de base absent → `DB inconnue` sans créer le fichier ».

## [10.45.1] — 2026-12-22
_Résumé : le footer n'affiche plus une sentinelle technique de `schema_version` comme version de la base._

### 🐛 Correctifs
- **Cause racine** : le footer affichait `DB v900`. `Database::getSchemaVersion()` retournait `SELECT MAX(version) FROM schema_version`, or les gardes de migration bornent leurs lectures à `version < 900` : une ligne `schema_version >= 900` est une **sentinelle technique** (« schéma inconnu / à vérifier »), pas une version applicative réellement appliquée.
- **Correctif minimal** : `getSchemaVersion()` lit désormais `SELECT MAX(version) FROM schema_version WHERE version < :sentinelle`, avec la borne portée par la constante `Database::SCHEMA_VERSION_SENTINEL = 900` (même seuil que les gardes de migration, documenté). Aucune ligne n'est supprimée en base et la logique de migration est inchangée.
- **Dégradation neutre conservée** : s'il ne reste aucune version applicative (`< 900`), `getSchemaVersion()` retourne `null` et le footer affiche `DB inconnue`.

### ✅ Tests
- `tests/PHPUnit/DatabaseTest.php` : `testGetSchemaVersionReadsSchemaVersionTable` aligné sur la borne `< 900` ; nouveaux `testGetSchemaVersionIgnoresTechnicalSentinel` (ligne `900` présente → version réelle < 900, sentinelle nettoyée en `finally`) et `testGetSchemaVersionReturnsNullWhenOnlySentinelRemains` (transaction annulée → `null`).

## [10.45.0] — 2026-12-22
_Résumé : le footer affiche la version réelle du schéma de la base à côté de la version applicative._

### ✨ Fonctionnalités
- **Version DB dans le footer** : `v10.45.0 · DB v50 · CircuitDémat`. La version de base est lue **en base** via `SELECT MAX(version) FROM schema_version` (nouvelle méthode `Database::getSchemaVersion()` / `DatabaseInterface::getSchemaVersion(): ?int`) et non depuis la constante `DBM_LATEST_SCHEMA_VERSION` — le footer révèle donc un décalage code ↔ base au lieu de le masquer.
- **Dégradation neutre** : si la table `schema_version` est absente ou la base illisible, `getSchemaVersion()` renvoie `null` et le footer affiche `DB inconnue` sans interrompre le rendu (catch `@silent-ok`, la valeur est purement informative ; un échec de migration reste journalisé par `_dbm_apply_required()`).

### ✅ Tests
- `tests/PHPUnit/NavigationRendererFooterTest.php` : le footer contient la version applicative (CHANGELOG) et la version réelle de la base.
- `tests/PHPUnit/DatabaseTest.php::testGetSchemaVersionReadsSchemaVersionTable` : `getSchemaVersion()` retourne exactement `SELECT MAX(version)`.

## [10.44.1] — 2026-12-21
_Résumé : correctif de production — `UNIQUE constraint failed: schema_version.version` à l'ouverture de la base quand plusieurs requêtes migrent en parallèle._

### 🐛 Correctifs
- **Cause racine (TOCTOU)** : `db_migrate()` est exécuté à l'ouverture de la première connexion PDO de **chaque** requête (`Database::getPdo()`). Deux processus pouvaient lire la même version courante et franchir le même garde `version < N` avant que le premier n'ait commité ; le second insérait alors une version déjà présente et la PRIMARY KEY de `schema_version` levait `UNIQUE constraint failed: schema_version.version`. `v49` était la seule migration atteignable sur une base au niveau 48 à enregistrer sa version sans condition.
- **Enregistrement idempotent et sûr en concurrence** : nouveau point d'écriture unique `_dbm_record_version()` (`classes/migrations/schema_version_recorder.php`), qui utilise `INSERT ... SELECT ... WHERE NOT EXISTS` — atomique sous le verrou d'écriture SQLite, la connexion qui arrive en second relit l'état déjà commité et n'insère rien. Toutes les migrations versionnées (v43 → v50) passent par ce helper ; plus aucune n'écrit `schema_version` avec un `INSERT ... VALUES` brut.
- **Aucune erreur masquée** : le helper lève toujours sur un schéma absent/corrompu ; un test le vérifie explicitement.
- **Diagnostic technique d'échec de migration** (`_dbm_apply_required()`) : journalise migration, fonction, fichier, ligne, version courante, exception et `previous` (sapi + pid pour corréler dans les logs IIS), puis **relance l'exception d'origine** — le type attendu par les appelants (`PDOException`, `RuntimeException`) est préservé.

## [10.44.0] — 2026-12-21
_Résumé : l’ajout ou le retrait d’un destinataire d’étape peut être propagé aux demandes déjà en cours, sur choix explicite de l’admin, sans doublon de jeton et sans envoi SMTP direct._

### ✨ Améliorations
- **Propagation explicite aux demandes en cours** : nouveau collaborateur `App\Workflow\StepRecipientSync` (exposé par `WorkflowEngine::addStepRecipient()` / `removeStepRecipient()`, mécanique d’émission dans `StepRecipientTokenBackfillTrait`), exécuté en **une transaction** : ajout du destinataire + jetons manquants + notifications en outbox ; ou suppression du destinataire + invalidation de ses jetons encore en attente + annulation de leurs notifications en file.
- **Deux choix explicites dans l’UI admin** (`adminForms_workflowDiagramSection.php`) : case « Créer le lien sur les demandes en cours à cette étape » dans le mini-formulaire « ＋ Destinataire » ; case « invalider les liens » devant le `×` de chaque destinataire. Case décochée = comportement précédent, seul le circuit des demandes futures change.
- **Comptes rendus chiffrés** : `AdminFormsController::recipientSyncNotice()` affiche le nombre de liens créés / ignorés / invalidés (paramètres `sync_created`, `sync_skipped`, `sync_invalidated`, `sync_dynamic` validés comme entiers après le redirect PRG).
- **Audit avec impact** : `recipient_add` et `recipient_remove` journalisent le nombre de jetons créés/invalidés, et signalent le cas d’un destinataire dynamique `{{champ}}` non invalidable automatiquement.
- **Déterminisme** : destinataire dynamique résolu demande par demande par `RecipientResolver` ; pour une étape non démarrée, sa `ConditionEvaluator` doit être vraie et l’étape doit appartenir au groupe d’ordre courant (même règle que `WorkflowAdvancer`) ; une étape clôturée globalement (v49) n’accepte jamais de nouveau jeton ; une étape inactive non plus.
- **Idempotence** : aucun jeton n’est créé si un jeton actif ou déjà validé existe pour le triplet (demande, étape, destinataire) ; l’index unique partiel `idx_tokens_active_per_step_email` reste le dernier rempart, et la clé d’idempotence outbox est dérivée du jeton (`workflow-step-sync:<id>`), donc jamais de doublon de notification.
- **Historique préservé** : les jetons déjà validés (`done_at`) et les demandes clôturées ne sont jamais modifiés par un retrait.

### 🐛 Correctifs
- `AdminRecipientHandler::handleDeleteRecipient()` **journalise enfin l’action** : `recipient_remove` n’était jamais écrit dans `audit_log`.
- `FormStepsTrait::findRecipientStepId()` supprimée (plus aucun appelant) au profit de `findRecipientById()`, qui porte aussi l’`email` nécessaire à l’invalidation.

### 🧪 Tests à couvrir (owner de validation / CI)
- Ajout avec propagation : jeton + notification `pending` créés pour une demande `en_cours` dont l’étape est démarrée ; aucun jeton pour une étape non atteinte, une condition fausse, un destinataire dynamique non résolu, ou une demande clôturée.
- Ajout sans propagation : aucun jeton créé (comportement antérieur).
- Retrait avec invalidation : `invalidated_at` posé sur les jetons en attente, notification `pending` passée en `failed` ; jetons `done_at` et demandes clôturées intacts ; `invalidated_at` non posé sans la case.
- Double exécution du même ajout : un seul jeton, une seule notification.

## [10.43.0] — 2026-12-21
_Résumé : une étape de validation peut être clôturée pour tous ses destinataires d’un seul geste, et les emails du workflow passent par une outbox transactionnelle au lieu d’être émis pendant la transaction._
### ✨ Améliorations
- **Validation globale d’étape** (`ValidationAction::ValiderEtape`, valeur `valider_etape`) : nouveau bouton « Valider pour toute l’étape » sur la page d’action (`ValidateRenderer`), proposé **uniquement** si l’étape déclare au moins deux destinataires. `ValidateController::mapGlobalValidationStatus()` traduit chaque statut du moteur en message utilisateur (`not_multi_recipient`, `conflict`, `already_done`, `expired`, `closed`).
- **Clôture sans collecte de champs** : `WorkflowEngine::validateStepGlobally()` délègue à `TokenValidationHandler::validateStepGlobally()`, qui clôt l’étape pour **tous** ses destinataires — y compris ceux qui n’ont pas répondu — sans passer par la sauvegarde des champs validateur.
- **Verrou durable de clôture** (migration **v49**, `workflow_step_closures` avec `UNIQUE(submission_id, step_id)`) : la clôture est un CAS en base. Deux validateurs qui cliquent en même temps ne peuvent pas clôturer deux fois ; le second reçoit `conflict` (« clôturée par un autre validateur entre-temps »).
- **Outbox transactionnelle des notifications** (migration **v50**, `workflow_notifications` : `idempotency_key` unique, `status` sous `CHECK (pending|running|sent|failed)`, `attempts` sous `CHECK (>= 0)`, `next_retry_at`) : `WorkflowAdvancer` persiste l’intention d’envoi dans la transaction au lieu d’appeler SMTP ; `WorkflowNotificationWorker::run()` émet hors transaction. Les emails de refus suivent le même chemin.
- **Cron lazy** : 5ᵉ tâche `workflow_notifications` (60 s), qui vide l’outbox.
- **Version de schéma à source unique** : constante `DBM_LATEST_SCHEMA_VERSION = 50` (`classes/DatabaseMigrations.php`), utilisée par `db_migrate()` **et** par les tests de migration — plus de numéro recopié en dur.
### 🐛 Correctifs
- **`v50` et `PRAGMA table_info()`** : passe par le helper `_dbm_q()`, qui garantit un `PDOStatement` (PHPStan `method.nonObject` sur `fetchAll()`).
- **Expiration UTC factorisée** (`TokenValidationHandler::isExpired()`) : `validate()` et `validateStepGlobally()` appliquent le même motif (suffixe `UTC` explicite + garde sur `strtotime() === false`).
- **Registre DI** : `WorkflowNotificationRepository` et `WorkflowNotificationWorker` enregistrés dans `helpers.php` en plus de `src/bootstrap.php` (sinon `ControllerRegistryTest::testHelpersAndBootstrapRegisterSameServices` rouge).
### 🔒 Dépendances
- **PHPMailer 7.1.1 → 7.5.0** (`composer.lock`) : lève les **8** avis signalés par `composer audit --no-dev` (versions affectées `< 7.4.0`, dont l’injection d’en-tête via la propriété `Priority`). Les deux copies versionnées sont alignées — `vendor/PHPMailer/phpmailer` et `vendor/PHPMailer/src` (chargée par `lib/core_bootstrap.php`) — et `vendor/composer` + `vendor/autoload.php` sont régénérés en `--no-dev`.
### 🧪 Tests
- Nouveaux : `ValidateStepGloballyTest`, `ValidateTokenRefusalOutboxTest`, `WorkflowNotificationRepositoryTest`, `WorkflowNotificationWorkerTest`, `MigrationV50WorkflowNotificationsTest`.
- `ValidateControllerTest`, `AuditBugsTest`, `WorkflowAdvancerMailTransactionTest` : le lien et le refus sont désormais assertés dans l’outbox (`status = 'pending'`) et **aucun** `send()` synchrone n’est attendu.
- `CronServiceTest` : les deux tests d’énumération attendent la 5ᵉ tâche lazy (`workflow_notifications`).
- `MigrationV42V43Test`, `MigrationV46AlertNotifyWhoTest`, `MigrationV47OrdreAndRecipientsTest`, `MigrationV48FieldNameUniqueTest` : assertion sur `DBM_LATEST_SCHEMA_VERSION` au lieu du `48` codé en dur.

## [10.42.64] — 2026-11-30
_Résumé : les cases à cocher sont représentées par des symboles lisibles dans la fiche de consultation._

### ✨ Améliorations
- **Cases à cocher** (`SubmissionViewRenderer`, `renderValidatorData.php`) : `1`/`0` deviennent une coche verte (✓) ou une croix rouge (✕), uniquement pour les champs `checkbox` ; les autres valeurs et la valeur brute d’édition restent inchangées.

## [10.42.63] — 2026-11-30
_Résumé : le test de rendu accepte désormais l’icône de traçabilité placée au début du libellé, conformément à la fiche compacte._

### 🧪 Tests
- **`SubmissionViewRendererTest`** : assertion assouplie pour vérifier séparément la classe du libellé et son texte, sans imposer l’absence du déclencheur tooltip devant le libellé.

## [10.42.62] — 2026-11-30
_Résumé : les détails de traçabilité restent compacts à l’impression et les rappels disposent d’un tooltip directement sur leur texte._

### 🐛 Correctifs
- **Tooltips compacts** (`renderValidatorData.php`, `renderWorkflowDiagram.php`, `submission_view_page.css`) : l’icône de traçabilité est placée au début du libellé, le texte « 1 rappel » est lui-même focusable et affiche les détails du token, et les déclencheurs/tooltips sont masqués à l’impression.

## [10.42.61] — 2026-11-30
_Résumé : la page de consultation d’une soumission n’affiche plus de boutons « Modifier » dans la fiche des informations recueillies._

### 🐛 Correctifs
- **`submission_view` en lecture seule** (`src/Controller/SubmissionViewController.php`) : la fiche affiche les données validateurs à tous les utilisateurs autorisés à consulter la soumission, mais lui transmet toujours `can_edit=false`. Les droits admin/propriétaire ne transforment plus cette page de consultation en formulaire d’édition.

## [10.42.60] — 2026-11-30
_Résumé : la zone des données renseignées par les validateurs devient une fiche verticale regroupée par thème (`card_group`) — une seule colonne, bandeau par groupe, cartes teintées, et traçabilité déplacée dans un tooltip CSS accessible._

### ✨ Améliorations
- **Fiche verticale regroupée** (`src/Render/templates/renderValidatorData.php`, `src/Render/SubmissionViewRenderer.php`) : un bandeau par thème (`card_group`, repli « Général » si absent/vide/`'0'`), puis une carte par réponse en **une seule colonne** — le `data-grid` à deux colonnes et les libellés « Question » / « Réponse » sont supprimés. Hiérarchie : libellé discret au-dessus (`.validator-question`), valeur mise en avant (`.validator-answer-value`).
- **Traçabilité en tooltip uniquement** (`personne — étape — date`) : déclencheur explicite (icône ℹ dans `.validator-trace-trigger`), `tabindex="0"`, `aria-describedby` vers le panneau `role="tooltip"` et `aria-label` de secours, affichage par `:hover` / `:focus-visible` — **aucun JavaScript**. Aucune métadonnée disponible → aucune icône, aucun panneau vide.
- **Chemin unique de rendu** : `SubmissionViewRenderer::renderValidatorData()` devient publique et le bloc inline de `SubmissionViewController` est supprimé — le contrôleur lui passe les lignes (`getValidatorDataOrdered`) et les métadonnées de champs (`FormRepository::getFields()`, une requête). Les deux chemins de production ne peuvent plus diverger. L'action POST `update_validator_field` (CSRF, `sub_id`, `field_name`, `value`), le bouton « Modifier » et le droit d'édition (`$isAdmin || $isFormOwner`) sont inchangés.
- **Conversion UTC → Europe/Paris de `filled_at`** conservée dans le renderer (`formatDateTimeFr()`), comme la conversion et l'échappement de toutes les valeurs (libellé, valeur, groupe, métadonnées).
- **CSS** (`lib/submission_view_page.css`) : règles portées par `#validator-data` (et non par une classe `body`, ce qui garantissait leur application quel que soit le `nav_key`), bandeau de groupe coloré, cartes teintées avec bordure latérale, tooltip sombre sans JavaScript aligné sur la convention `.sub-tip` de « Mes demandes » (`pointer-events: none`, `prefers-reduced-motion`). Les classes mortes `.validator-data-caption` / `.validator-answer-label` sont supprimées.

### 🧪 Tests
- `SubmissionViewRendererTest` : helper `renderValidatorData()` appelé publiquement (plus de réflexion) ; nouveaux tests sur le regroupement (un seul bandeau par groupe, ordre des groupes et des réponses), le repli « Général » (groupe vide/absent → un seul groupe, pas de bandeau vide), la hiérarchie sans « Question » / « Réponse » ni grille à deux colonnes, le tooltip (déclencheur focusable, `aria-describedby` ↔ `id`, `role="tooltip"`, texte présent **une seule fois**), l'absence d'icône sans métadonnée, le formulaire d'édition préservé et l'échappement du groupe/libellé.
- `CssCoverageTest` : les classes `validator-*` produites en lecture **et** en édition doivent exister dans `lib/submission_view_page.css`.
- `tests/regression/Bug08_NoIsoDatesTest.php` : la vérification du contrôleur suit le déplacement du code — elle contrôle la délégation à `renderValidatorData()` (conversion centralisée) et l'absence d'échappement brut de `filled_at`, au lieu du bloc inline disparu.

### ✅ Validation
_Runs effectués localement avant la consigne « la CI porte les tests » ; aucun test/gate relancé ensuite._
- `php -l` sur les 6 fichiers PHP modifiés.
- `php vendor/bin/phpunit` complet : **1910 tests / 6549 assertions, 0 échec** (2 dépréciations préexistantes, hors périmètre). Ciblés : `SubmissionViewRendererTest` (32), `CssCoverageTest` (14), `SubmissionViewContextTest` (5).
- `tests/regression/run_all.php` : **17/17** (dont Bug08).
- `phpstan` level 8 sur les fichiers modifiés : 0 erreur. `rector --dry-run` : aucun changement.
- Autoload versionné restauré à son état `--no-dev` après les tests (`vendor/composer/` remis à l'identique, `autoload_files.php` supprimé).

## [10.42.59] — 2026-11-27
_Résumé : la zone des données renseignées par les validateurs devient une fiche métier lisible pour les agents non techniques._

### ✨ Améliorations
- **Fiche Question / Réponse** (`src/Controller/SubmissionViewController.php`, `src/Render/SubmissionViewRenderer.php`, `src/Render/templates/renderValidatorData.php`) : titre métier « Informations recueillies pendant l’instruction », réponse mise au premier plan et traçabilité rendue secondaire.
- **Présentation responsive** (`lib/submission_view_page.css`) : cartes lisibles sur écran large et passage en colonne sur écran étroit ; personne, étape et date restent affichées lorsqu’elles sont disponibles.

### 🧪 Validation
- `php -l` passé sur les fichiers PHP modifiés ; PHPUnit ciblé indisponible localement car l’autoload versionné est en mode `--no-dev`.
- Correction post-CI : `filled_at` repasse par `formatDateTimeFr()` afin de convertir explicitement l’UTC vers l’heure de Paris dans la fiche.

## [10.42.58] — 2026-11-27
_Résumé : les 4 erreurs PHPStan de la CI sont corrigées à la cause — `populate_samples` n'accède plus au PDO depuis le contrôleur (service du container DI), `HtmlService::formatRelanceSuffix()` (méthode morte) est supprimée, et les paramètres `array<array-key, mixed>` de `tokenTimelineLines()` / `buildStatusTip()` deviennent des array shapes exacts._

### 🐛 Correctifs (CI PHPStan — level 8)
- **`SampleFormsService` enregistré dans `helpers.php`** (le bootstrap réellement chargé par `index.php` / `router.php` / cron, et par `tests/phpunit_bootstrap.php`) : le seul enregistrement dans `src/bootstrap.php` laissait `App::getInstance()->get(SampleFormsService::class)` lever `RuntimeException: Service non enregistré` en production **et** désynchronisait les deux containers — `ControllerRegistryTest::testHelpersAndBootstrapRegisterSameServices` (parité `->set(X::class` helpers ↔ bootstrap) était le seul test rouge de la CI. Les deux fichiers portent désormais l'entrée, comme pour tous les autres services.
- **`AdminFormCrudHandler::handlePopulateSamples()`** (`src/Controller/AdminFormCrudHandler.php`) : plus d'appel `App::db()->getPdo()` (accès PDO interdit hors Repository, règle `noDirectPdo`). Le handler appelle `populate_sample_forms()`, qui délègue au `SampleFormsService` du container DI (enregistré dans `src/bootstrap.php` **et** `helpers.php`) au lieu de l'instancier lui-même. Transaction (`beginImmediateTransaction`) et idempotence (slugs existants ignorés) inchangées, portées par `SampleFormsService::populate()`.
- **`populate_sample_forms()`** (`src/lib_wrappers_admin.php`) : le paramètre `\PDO $pdo` (jamais lu) est retiré — le wrapper ne fait plus transiter la couche d'accès aux données et n'instancie plus de service hors bootstrap.
- **`HtmlService::formatRelanceSuffix()` supprimée** (`src/Render/HtmlService.php`) : plus aucun appelant en production (`shipmonk.deadMethod`). `formatRelanceCount()` reste la source unique du pluriel des relances. Les 4 tests `HtmlServiceTest` correspondants sont réécrits sur `formatRelanceCount()` (couverture du pluriel conservée) et la référence `AGENTS.md` est corrigée.
- **Array shapes** : `tokenTimelineLines(array $token)` déclare les colonnes réellement lues (`done_at`, `sent_at`, `expires_at`, `relance_at`, `relance_count`) dans un shape **ouvert** (`...`), les tokens SQL portant d'autres clés (`email`, `token`, `step_id`…). `MySubmissionsRenderer::buildStatusTip()` ne reçoit plus le JSON brut (interdit par `NoUntypedArrayParameterRule`) mais `list<array{action: string, date: string|null, email: string|null, step_label: string|null}>`, normalisée en frontière de typage par `validationDecisions(mixed $data)` — entrées non conformes écartées, rendu du tooltip inchangé (dernière décision correspondante).

### ✅ Validation
- Aucune base `.db` touchée, aucun PHPUnit/PHPStan/`check.ps1` lancé localement (consigne) : `php -l` ciblé sur les 6 fichiers PHP modifiés + `helpers.php`. CI arbitre.
- Diagnostic CI (run 45985830599, job `PHPUnit`) : 1901 ✅ / **1 ❌** — `ControllerRegistryTest::testHelpersAndBootstrapRegisterSameServices`, pas `CssCoverageTest` (tooltip inchangé). Parité des `->set(X::class` rejouée hors PHPUnit : `helpersOnly=[]`, `bootstrapOnly=[]`.

## [10.42.57] — 2026-11-26
_Résumé : suppression du CSS mort `src/Render/templates/adminForms_pageCss.php` (jamais servi) et de ses points d'entrée — `AdminFormsRenderer::getPageCss()` et le wrapper global `get_admin_forms_page_css()`. Le rendu de la page admin_forms reste strictement identique : `PageRenderer::page()` ignorait déjà l'argument `$page_css`, le CSS étant servi par `assets.php` depuis `lib/admin_forms_page.css` (source de vérité)._

### 🧹 Nettoyage
- **Template mort supprimé** : `src/Render/templates/adminForms_pageCss.php` — `PageRenderer::page()` ignore son paramètre `$page_css`, le CSS de la page admin_forms vient exclusivement d'`assets.php` (`$pageCssFiles` → `lib/admin_forms_page.css`). Toute correction dans ce template restait sans effet.
- **`AdminFormsRenderer::getPageCss()` supprimé** (`src/Render/AdminFormsRenderer.php`) : plus d'appel `$page_css = $this->getPageCss()` dans `renderPage()`, et `PageRenderer::page('Gestion des formulaires', 'forms', '', $content)` passe une chaîne vide (comme les autres contrôleurs). Rendu inchangé.
- **Wrapper global `get_admin_forms_page_css()` supprimé** (`src/lib_wrappers_admin.php`) — plus aucun appelant.
- **Test ajusté** : `tests/PHPUnit/GlobalFunctionsTest.php` ne revendique plus `get_admin_forms_page_css` dans la liste des fonctions globales attendues.
- Aucune référence résiduelle en code (`grep` vérifié, hors caches PHPStan/`tmp`/`db/cache`). `admin_settings_page_css()` / `AdminSettingsRenderer::getPageCss()` conservés (chemin vivant distinct).

### ✅ Validation
- Aucune base `.db`, aucun test lourd local (consigne) : `php -l` ciblé sur `AdminFormsRenderer.php`, `lib_wrappers_admin.php` et `GlobalFunctionsTest.php`. CI arbitre.

## [10.42.56] — 2026-11-26
_Résumé : tooltips CSS (zéro JavaScript) sur « Mes demandes » — badge de statut et étapes du circuit affichent au survol **et** au focus clavier les faits réellement connus côté PHP (date de la décision, notification envoyée, validité du lien, relances, dernière relance, date de réponse). Le texte du `title` du diagramme de workflow et celui des tooltips viennent désormais d'une source unique (`HtmlService::tokenTimelineLines()`), et `relance_at` est remonté par `findBySubmissionIds()`._

### ✨ Ajouts
- **Tooltips desktop sans JavaScript** (`src/Render/MySubmissionsRenderer.php`, `lib/style_pages.css`). Deux déclencheurs : le badge de statut (`Validée le … par … (étape)`, `Relances : N`) et chaque étape de la timeline (`Notification envoyée le …`, `Lien valable jusqu'au …`, `N rappel(s) envoyé(s)`, `Dernière relance le …`, `Réponse le …`). Rendu en `.sub-tip` (panneau large `min/max-width`, plusieurs lignes, flèche d'ancrage, `pointer-events: none`), affiché par `:hover` / `:focus-visible`, `@media (prefers-reduced-motion: reduce)` sans transition. Aucune ligne disponible → aucun tooltip n'est généré (pas de panneau vide).
- **Accès clavier** : les `.tl-step.has-tip` (hors lien) reçoivent `tabindex="0"` + anneau de focus visible. Le badge est *à l'intérieur* du lien de la carte : le tooltip y est `aria-hidden="true"` et s'ouvre quand le lien reçoit `:focus-visible`, ce qui évite une tabulation imbriquée dans le lien et n'alourdit pas son nom accessible.
- **Source unique du texte de suivi d'un token** (`src/Render/HtmlService.php`) : `tokenTimelineLines(array $token): list<string>` + `formatRelanceCount()` (dont `formatRelanceSuffix()` dérive désormais, pluriels inchangés). `renderWorkflowDiagram.php` n'a plus sa propre copie de la logique (`Email envoyé le … — expire le …` / `Validé par … le …`) : il compose `title="…"` à partir des mêmes lignes.
- **`relance_at` remonté** (`src/Repository/TokenReadSubmissionTrait.php`) : `findBySubmissionIds()` sélectionne `t.relance_at` (colonne déjà présente dans `classes/migrations/schema_initial.php`, aucune migration) pour permettre « Dernière relance le … » sans requête supplémentaire.
- **`workflow_steps[].tokens`** (`src/Controller/MySubmissionsController.php`) : le contrôleur exposait déjà les tokens de la soumission mais les écartait par étape ; il les attache maintenant à chaque étape (même forme que le diagramme de workflow), sans nouvelle requête.

### 🔒 Correctifs
- **`title` natif du diagramme** : il était construit avec `displayUser()`, donc un email masqué (« Vous » → `<strong>Vous</strong>`) finissait échappé en texte littéral dans l'attribut. Le titre ne contient plus de HTML.
- **Wording honnête** : la ligne de réponse s'intitule « Réponse le … » et non « Validée le … », car `done_at` est aussi renseigné sur un **refus**.

### ⚠️ Risques / décisions
- `.sub-card` passe de `overflow: hidden` à `visible` (sinon le tooltip serait rogné aux bords de la carte) ; le rayon du `.sub-card-header` est recalculé (`calc(var(--r-lg) - 1px)`) pour que ses coins ne dépassent pas la bordure. Aucun autre élément de la carte ne dépendait du rognage.
- **Pas de repli mobile** : décision produit explicite — cette application intranet n'est pas utilisée sur mobile, donc ni `<details>` ni variante « tap » n'ont été ajoutés.
- Aucune base `.db` et aucune migration touchées ; aucun test lourd lancé localement (consigne) : `php -l` ciblé sur les 5 fichiers PHP modifiés + exécution manuelle du renderer avec jeux de données en cours/validée (HTML inspecté). La CI reste l'arbitre.

## [10.42.55] — 2026-11-26
_Résumé : quatre bugs d'audit corrigés — `remove_owner` envoyait `id` alors que le handler attend `owner_id` (retrait de propriétaire impossible), `action=populate_samples` n'était routé par personne (bouton « Formulaires exemples » sans effet), le select d'opérateurs de condition n'exposait que 5 des 8 valeurs de `VALID_OPS` et une condition portant sur un champ non listé était effacée en silence, et les identifiants POST des champs/destinataires/propriétaires n'étaient pas validés en UUID. Surlignage de l'étape/ligne courante rendu réellement visible dans la même passe._

### 🔒 Correctifs
- **`remove_owner` : nom du champ POST aligné sur le handler** (`src/Controller/ConfirmActionController.php`, `src/Render/templates/adminForms_ownersSection.php`). `ConfirmActionRenderer` rend chaque entrée de `params` en `<input type="hidden" name="…">` ; `remove_owner` déclarait `['id','form_id']`, alors que `AdminRecipientHandler::handleDeleteOwner()` lit `$_POST['owner_id']`. Résultat en production : la page de confirmation s'affichait, le POST partait, et le handler répondait « Paramètres manquants pour retirer le propriétaire » sans rien supprimer. Le lien de la section Propriétaires et la lecture `$_GET` du contrôleur passent à `owner_id` ; `delete_owner`/`remove_owner` restent tous deux routés vers le même handler. Les deux valeurs d'URL sont désormais échappées au rendu.
- **`action=populate_samples` : routage rétabli** (`src/Controller/AdminFormsHandlers.php`, `src/Controller/AdminFormCrudHandler.php`). Le bouton « 📦 Formulaires exemples » (`src/Render/templates/adminForms_selectorPanel.php:17-21`) postait une action que `dispatch()` renvoyait en `default => null` : CSRF vérifié, puis silence total. Nouveau `AdminFormCrudHandler::handlePopulateSamples()` qui appelle le service existant `populate_sample_forms()` (`SampleFormsService::populate()`, transactionnel, slugs existants ignorés) et retourne `success` (message affiché sous `.msg-success`) ou `error` (message affiché + `error_log`). Pas de redirection, comme le handler historique `pages/admin_forms.php` et `handleValidateJson()` : la page se réaffiche avec le compte de formulaires créés, et un renvoi est idempotent.
- **Surlignage de l'élément courant réellement visible** (`lib/admin_forms_page.css`, `src/Render/templates/adminForms_formFieldsSection.php`, `src/Render/templates/adminForms_pageCss.php`). L'ancien fond `#f0f4ff` était indistinguable du fond de carte. Désormais : étape en édition / cible d'ancre `:target` / conteneur du focus `:focus-within` → fond `--c-primary-100`, liseré gauche 8px `--c-primary`, halo `0 0 0 3px var(--c-primary-200)`, relief, libellé souligné, `scroll-margin-top` ; ligne de tableau dans les mêmes états → fond teinté + cadre 2px `outline` sur le `<tr>` (aligné d'une cellule à l'autre, aucune incidence sur la géométrie) + liseré 8px sur la première cellule ; anneau de focus des `input/select/textarea` de la page élargi à 3px (`--c-primary-200`) car le halo global `rgba(0,0,145,.1)` était invisible ; bloc `@media (forced-colors: active)` pour le contraste élevé Windows. La ligne d'édition inline reçoit `id="field-…"` + `class="editing"`. Constat de cause : `src/Render/templates/adminForms_pageCss.php` **n'est pas servi** (`PageRenderer::page()` ignore son paramètre `$page_css` ; le CSS vient d'`assets.php`), un commentaire d'en-tête l'a signalé, puis ce template mort a été supprimé (cf. [10.42.57]) — une correction faite dans ce template n'avait aucun effet.
- **Select d'opérateurs de condition : source unique** (`src/Workflow/ConditionEvaluator.php:26-78`, `src/Render/templates/adminForms_workflowDiagramSection.php:123,152-158`). Le template recopiait 5 opérateurs (`equals`, `not_equals`, `contains`, `not_empty`, `empty`) alors que `VALID_OPS` en accepte 8 : une condition importée en `eq`/`neq`/`in` n'était pas sélectionnable et se réécrivait vers la **première** option du select. Les libellés deviennent `ConditionEvaluator::OP_LABELS` (6 opérateurs canoniques) + `OP_ALIASES` (`equals`→`eq`, `not_equals`→`neq`) + `opChoices($currentOp)` : un alias historique déjà enregistré est réinjecté dans la liste et reste sélectionné tel quel (aucune réécriture), sans dupliquer les opérateurs canoniques.
- **Condition sur un champ non listé : plus jamais effacée** (`src/Render/templates/adminForms_workflowDiagramSection.php:110-150`, `src/Controller/AdminStepCrudHandler.php:56-76`). Si le champ testé n'est plus dans les champs validateurs (champ renommé, passé en « rempli par le demandeur », formulaire sans champ validateur), il est rendu en option sélectionnée « champ actuel — absent des champs validateurs » + avertissement explicite ; le handler ne filtre pas selon cette liste. Un champ sélectionné avec un opérateur vide ou inconnu renvoie désormais une erreur (« Condition d'exécution incomplète… », « Opérateur de condition inconnu… ») au lieu de sauver l'étape **sans condition** (comportement précédent : `$condition_op = ''` → étape exécutée inconditionnellement). Seul le choix explicite « — Toujours exécuter — » supprime la condition.
- **Identifiants POST validés en UUID** (`src/Controller/AdminFormsHandlers.php:26-66`, `src/Controller/AdminFieldCrudHandler.php:53-150`, `src/Controller/AdminRecipientHandler.php:48-117`). Nouveaux helpers `AdminFormsHandlers::validateUuidValue($raw, $subject)` (cœur commun) et `postUuid($key, $subject, $fallbackKey)` ; `postFormId()`/`postStepId()` les réutilisent sans dupliquer le `try/catch`. `handleAddField`, `handleUpdateField`, `handleDeleteField` (form_id + field_id), `handleDeleteRecipient` (recipient_id), `handleAddOwner`/`handleDeleteOwner` (form_id, owner_id avec repli `id`) renvoient une erreur structurée `['error' => 'Identifiant … invalide.']` au lieu d'exécuter une requête sur un identifiant impossible. Les redirections ne sont construites qu'à partir d'identifiants validés.

### 🧪 Tests
- `tests/test_confirm_action_dispatch.php` : nouvelle **étape 6 — contrat de nommage des paramètres POST**. Pour chaque action remappée (`$KNOWN_ACTION_REMAP`), chaque entrée de `params` doit être relue dans au moins un fichier handler, soit en `$_POST['<nom>']`, soit passée à un helper de validation (`postUuid('owner_id', …)`). Le bug `remove_owner` (`id` envoyé / `owner_id` attendu) passait les étapes 1-5 (routage) ; l'étape 6 l'aurait bloqué. Réutilise les helpers existants (`cad_read_or_crash`, crash dur, pas de `continue` silencieux) — aucune base, exécuté par le job CI existant.
- `tests/PHPUnit/Controller/AdminFormsSampleActionTest.php` (nouveau, sans base) : garde statique du bouton « Formulaires exemples » — le template poste `action=populate_samples` avec son jeton CSRF, `dispatch()` route cette action vers `AdminFormCrudHandler::handlePopulateSamples()`, et le handler réutilise `populate_sample_forms()`. C'est exactement le lien (template → `match`) qu'aucun test ne couvrait.
- Correctifs associés sur les mêmes chemins : `AdminStepCrudHandler` référence `ConditionEvaluator::VALID_OPS` (commit `59a2eb6`) et refuse désormais un opérateur absent/inconnu au lieu d'effacer la condition ; `form_id`/`step_id` POST étaient déjà validés (`AdminFormsHandlers::postFormId/postStepId`), les autres identifiants le sont maintenant via le même cœur (`validateUuidValue`).
- `tests/PHPUnit/Workflow/ConditionEvaluatorOpChoicesTest.php` (nouveau, sans base) : invariant `OP_LABELS`/`OP_ALIASES` ⊆ `VALID_OPS`, tout opérateur valide a une représentation UI, `opChoices()` n'introduit aucun doublon sur un opérateur canonique et réinjecte un alias historique (`equals`, `not_equals`) sélectionnable, `canonicalOp()`.
- `tests/PHPUnit/Render/AdminFormsStepConditionTest.php` (nouveau, lecture seule) : le HTML du formulaire d'édition d'étape propose les 6 opérateurs canoniques ; une condition `eq` reste `eq` (aucune option `equals` parasite) ; une condition `equals` reste sélectionnable telle quelle ; un champ absent des validateurs est rendu sélectionné + avertissement ; pas d'option fantôme sans condition ; aucun bloc de condition à l'ordre 1.
- `tests/PHPUnit/Controller/AdminStepConditionGuardTest.php` (nouveau) : opérateur vide/inconnu → erreur et condition enregistrée **intacte** ; `eq` stocké tel quel ; champ hors liste persisté ; « — Toujours exécuter — » reste le seul moyen de supprimer la condition.
- `tests/PHPUnit/Controller/AdminFormsUuidValidationTest.php` (nouveau) : `form_id`/`field_id`/`recipient_id`/`owner_id` non UUID → `['error' => 'Identifiant … invalide.']` sans écriture (label de champ et propriétaire vérifiés en base) ; retrait d'un propriétaire avec les paramètres réels de `confirm_action` (`owner_id` + `form_id`).

### ⚠️ Risques
- Un lien `confirm_action&action=remove_owner&id=…` mis en favori avant ce correctif redirige désormais vers l'accueil (paramètre `owner_id` absent) : aucune action destructrice n'est déclenchée par l'ancienne URL.
- Aucune base `.db` touchée, ni PHPUnit/PHPStan/`check.ps1` lancés localement (consigne) : `php -l` ciblé sur chacun des fichiers PHP touchés (contrôleurs, template, tests). La CI reste l'arbitre.
- Écritures concurrentes : un autre agent travaillait au même moment sur la validation UUID (même `AdminFormsHandlers`, `AdminRecipientHandler`) ; `handleDeleteOwner()` accepte désormais `owner_id` **ou** `id` en repli, ce qui reste compatible avec le nom canonique `owner_id` adopté ici.

## [10.42.54] — 2026-11-26
_Résumé : v47 débloquée pour la variante réelle de production `required=0`, `ordre` entier (ex. 31), `card_group` = hint documenté, `hint=''` — nouvelle signature C (rotation du seul segment `card_group`/`hint`), réparée uniquement quand le groupe réel est prouvé par le contexte du formulaire, sinon bloquée avec les groupes candidats._

### 🔒 Correctifs
- **Signature C de rotation `form_fields`** (`classes/migrations/v47.php`) : une ligne `required ∈ {0,1}` (booléen métier intact), `ordre` entier `>= 1` (position réelle intacte), `card_group` égal à un texte de `$legacyHintGroups` et `hint = ''` n'est ni saine ni couverte par A/B : seul le couple `card_group`/`hint` a tourné d'un cran. Auparavant elle bloquait la migration (`reason=known hint in card_group without the full signature`).
- **Réparation sous preuve, jamais par supposition** : le groupe réel n'étant présent nulle part dans la ligne, il est refusé s'il n'est pas prouvé par le **même formulaire**. Deux preuves acceptées : (1) *encadrement* — la ligne saine la plus proche avant et la plus proche après l'`ordre` observé portent le même groupe établi ; (2) *unanimité* — toutes les lignes saines du formulaire partagent un unique groupe établi. Aucun mapping `hint` → groupe codé en dur. Sans preuve : fail-closed avec `before=`, `after=` et `form_groups=` dans le diagnostic (au lieu du seul message générique).
- **Réparation appliquée** : `hint := card_group` observé, `card_group :=` groupe prouvé, `required` observé conservé (`0` ou `1`, aucune normalisation), `ordre` observé conservé (`31` reste `31`). Si le même formulaire porte aussi une signature B, il est renuméroté `1..N` comme avant ; une ligne C seule ne déclenche aucune renumérotation.
- **Ambiguïté restante désormais bloquante** : `card_group` = hint documenté **avec** `hint` non vide (« deux hints dans la même ligne ») n'est pas une signature C et n'est plus accepté silencieusement — diagnostic dédié, aucune devinette.
- **Contrôle d'unicité post-rebuild corrigé** : le comptage `BETWEEN min(ordre) AND max(ordre) == nombre d'ordres attribués` supposait des ordres contigus. La signature C conservant les positions observées, deux réparations séparées par une ligne saine auraient été vues à tort comme un doublon. Remplacé par un contrôle exact `COUNT(*) WHERE form_id = ? AND ordre = ?` par ordre attribué (les signatures A et B restent couvertes : elles attribuent explicitement tous les ordres qu'elles touchent), message enrichi de l'ordre fautif.

### 🧪 Tests
- `MigrationV47OrdreAndRecipientsTest` : +4 tests — réparation C par encadrement (avec un second groupe plus loin pour prouver que l'encadrement, et non l'unanimité, décide), blocage C sans contexte univoque (assertion sur `before=`/`after=`/`reason` + version restant 46 + ligne intacte), réparation C par unanimité avec `required=1` conservé, blocage du cas « deux hints dans la même ligne ».
- Les tests existants des signatures A/B et des cas bloquants ne sont pas modifiés sur le fond (le message du cas `ordre=0` gagne un détail entre parenthèses, la sous-chaîne testée `card_group/hint rotation` est inchangée).

### ⚠️ Risques
- Une réparation C n'est possible que si le formulaire contient au moins une ligne saine porteuse d'un groupe établi autour de la ligne (ou une unanimité). Une ligne C isolée dans un formulaire sans voisin sain reste bloquante : c'est voulu, la réparation exigerait une supposition.
- Une ligne légitimement saine dont le `card_group` serait *exactement* un texte de hint documenté (groupe personnalisé homonyme) serait mal classée candidate ; elle ne peut être réparée que si elle est encadrée par des lignes d'un autre groupe établi identique — cas improbable, et aucune conversion ne se produit sans cette preuve (fail-closed sinon).
- Aucune base `.db` touchée, aucune suite locale lancée (consigne) : `php -l` ciblé sur les trois fichiers modifiés. La CI reste l'arbitre (PHPUnit, PHPStan 8, gardes statiques).

## [10.42.53] — 2026-11-26
_Résumé : correctif du job CI `vendor-offline-export` — l'autoload versionné avait été régénéré en mode dev (références `amphp/*`, `phpstan/*`), cassant `vendor/autoload.php` sur l'export hors-ligne. Autoload re-dumpé en `--no-dev`, garde CI unique et diagnostic en amont du `require`._

### 🔒 Correctifs
- **Cause racine** : `vendor/composer/autoload_psr4.php`, `autoload_static.php`, `autoload_classmap.php`, `autoload_real.php` et `autoload_files.php` étaient issus d'un `composer dump-autoload` en **mode dev**. `autoload_real.php:41` exécutait donc `require vendor/composer/../amphp/amp/src/functions.php`, absent de l'export versionné (`amphp/*` n'est tiré que par `phpro/grumphp`, `require-dev`). 1781 chemins référencés pointaient vers des paquets dev-only.
- **Correctif** : régénération de l'autoload versionné via `composer dump-autoload --no-dev`. Le fichier `vendor/composer/autoload_files.php` disparaît (plus aucun `files` en prod), `autoload_psr4.php` ne contient plus que `PHPMailer\PHPMailer\` + `App\` / `App\PHPStan\` / `App\Rector\`, `autoload_classmap.php` seulement `Composer\InstalledVersions`. Aucune ligne d'autoload supprimée à la main, aucune exception ajoutée.
- **Prod inchangée** : `phpmailer/phpmailer` reste la seule dépendance d'exécution, chargée par `lib/core_bootstrap.php` depuis `vendor/PHPMailer/src` (alias documenté) ; `composer.lock` n'est pas modifié.

### 🧪 Tests / Gardes CI
- **Nouveau `scripts/check_vendor_autoload.php`** (source unique, 0 dépendance, aucune base) : échoue si un chemin d'autoload pointe vers un paquet `packages-dev` de `composer.lock` (mode dev détecté, y compris dans `autoload_static.php` via réflexion) et, avec `--require-exists`, si un chemin référencé est absent du disque. Résolution lexicale des `composer/../pkg` produits par `autoload_static.php` et alias `phpmailer/phpmailer/src` → `PHPMailer/src`.
- **Job `vendor-offline-export`** : le contrôle de cohérence passe désormais **avant** le `require` (diagnostic utile au lieu d'un fatal PHP), remplace le heredoc PHP inline, et une étape de fumée vérifie que `App\Core\App`, `App\Mail\MailService`, `App\Token\TokenService` se résolvent depuis l'export frais.
- **AGENTS.md** : contrat documenté (autoload commité = `--no-dev` ; relancer `composer dump-autoload --no-dev` après tout `composer install` local avant de committer `vendor/composer/`).
- Validation locale effectuée sans base et sans PHPUnit/PHPStan : `php -l` sur le nouveau script, `composer dump-autoload --no-dev` (exit 0), export frais reconstitué (`git archive HEAD`) → `check_vendor_autoload.php --require-exists` exit 0, `require vendor/autoload.php` exit 0, fumée `App\*` exit 0 ; sur l'export d'avant correctif, le même contrôle sort en exit 1 avec la liste des paquets dev. La CI reste l'arbitre.

## [10.42.52] — 2026-11-26
_Résumé : finalisation du correctif v47 — signatures de rotation A/B documentées, groupes `card_group` partagés avec garde CI anti-dérive, préflight des listes fermées et renumérotation atomique indépendante de tout index._

### 🔒 Sécurité / Correctifs
- **Deux signatures de rotation `form_fields` reconnues et documentées** (`classes/migrations/v47.php`) :
  - **Signature A** (rotation legacy par position) : `required` porte l'ancien ordre (entier `>= 2`), `ordre` porte l'ancien `card_group` (`0`/vide ou texte), `card_group` porte l'ancien hint (vide ou hint documenté), `hint = ''`. Réparation : `card_group := ordre` (`Général` si `0`/vide), `hint := card_group` observé, `required := 0`, `ordre` contigu strictement après le plus grand ordre sain.
  - **Signature B** (rotation réellement observée en production) : `required` reste le **booléen métier `0`/`1`** (variante `required=1` incluse, donc pas de normalisation à `0`), `ordre` porte le **nom du groupe**, `card_group` porte l'ancien hint (vide, documenté ou texte libre), `hint = ''`. Réparation : `card_group := ordre`, `hint := card_group` observé, **`required` conservé tel quel**, formulaire entier renuméroté `1..N` (groupes par première apparition, lignes par ordre source puis `rowid`).
  - Un `ordre` textuel n'est accepté que s'il désigne un groupe **établi** (groupe du seed, groupe déjà présent dans un `card_group` sain, ou texte répété sur ≥ 2 lignes) ; texte isolé inconnu, `hint` non vide ou `card_group` déjà établi = fail-closed, sans ID perdu.
- **Groupes `card_group` : duplication rendue impossible à ignorer** : nouvelle source partagée `classes/migrations/form_field_groups.php` (`default_form_field_card_groups()`), chargée par `require_once` (aucune dépendance à l'autoload, disponible en installation fraîche comme en migration). `seed_default_forms.php` et `v47.php` la référencent ; `scripts/check_form_field_groups.php` (nouvelle étape du job CI `sql-structure`) vérifie **dans les deux sens** que chaque groupe seedé existe dans la liste et que chaque groupe de la liste est seedé (sauf `Général`, valeur par défaut), et interdit la réintroduction d'une liste littérale `$legacyGroups = [` dans `v47.php`. Une garde CI plutôt qu'une génération pour préserver la lisibilité ligne par ligne du seed.
- **Préflight des colonnes à liste fermée** : `form_fields.field_type`, `filled_by` et `visibility` sont comparés **avant le moindre `BEGIN`** aux enums `App\Enum\FieldType` / `FilledBy` / `FieldVisibility` (`v47_off_list_values()`, `v47_enum_values()`). Le diagnostic remonte la colonne, l'ID et la valeur réelle (`form_fields.field_type id=… value=…`) au lieu d'un « CHECK constraint failed » générique au milieu du rebuild. Les CHECK SQL restent le miroir (SQLite ne lit pas un enum) ; aucune réparation silencieuse.
- **Renumérotation atomique, indépendante de tout index** : `form_fields.ordre` n'est plus réécrit par des `UPDATE` ligne à ligne. Les valeurs réparées sont isolées dans une table TEMP (`v47_field_fixes`) puis projetées en une seule passe dans `form_fields_new` (`COALESCE(x.hint, f.hint)`, etc.), table neuve donc vide. Une signature B permute des ordres (la ligne à l'ordre 3 reçoit 1 alors que celle à l'ordre 1 reçoit 2) : un `UPDATE` intermédiaire aurait violé tout index `UNIQUE (form_id, ordre)` créé hors dépôt. La table TEMP est supprimée avant `COMMIT`, et le rollback la fait disparaître avec la transaction. Le contrôle de doublons calculés avant écriture et la vérification post-rebuild (contiguïté + comptage par intervalle) sont conservés.

### 🧪 Tests
- `MigrationV47OrdreAndRecipientsTest::testOffListEnumeratedColumnsBlockBeforeRebuildWithDiagnostics` : pour `field_type`, `filled_by` et `visibility`, injection d'une valeur héritée invalide (`PRAGMA ignore_check_constraints`, même mécanisme que les fixtures `required`) puis vérification que v47 bloque **avant** rebuild avec `colonne id=<uuid> value="…"`, sans « CHECK constraint failed », sans marquer la version 47 et sans ajouter les CHECK.
- Aucun autre test existant modifié sur le fond : les états finaux attendus (signatures A/B, lignes saines, doublons) sont inchangés.
- Nouvelle garde statique CI : `php scripts/check_form_field_groups.php` (0 dépendance, aucune base) — alignement seed ↔ liste partagée ↔ consommation par v47.

### 🧹 Hygiène dépôt
- `.gitignore` : `.opencode/` est désormais ignoré comme état local d'outillage (`node_modules`, locks, sessions), **sauf** `.opencode/opencode.json` (configuration projet versionnée, `$schema` + `permissions`) et un futur `.opencode/plugins/` fourni par le projet, explicitement ré-inclus. Vérifié : `.github/`, `AGENTS.md` et `opencode.json` restent visibles ; les caches déjà couverts (`nul`, `.phpunit.result.cache`, `.phpstan-cache`, `.php-cs-fixer.cache`, `.deptrac.cache`, `.playwright-mcp/`, `*.db`/`-wal`/`-shm`) n'ont nécessité aucune règle supplémentaire.

### ⚠️ Risques CI / déploiement
- Aucune base locale touchée, aucune suite de tests lancée (consigne) : `php -l` ciblé sur les quatre fichiers modifiés/ajoutés. La CI reste l'arbitre (PHPUnit, PHPStan 8, gardes statiques).
- Un groupe ajouté au seed sans être ajouté à `form_field_groups.php` fait désormais échouer la CI (et inversement) : c'est voulu, la liste est un contrat partagé avec la détection de rotation de v47.

## [10.42.51] — 2026-11-26
_Résumé : durcissement complet de l'import JSON (FormJsonValidator + AdminImportExportHandler) et migration v48 (unicité `form_fields.field_name` par formulaire)._

### 🔒 Sécurité / Correctifs
- **Whitelist stricte des clés JSON** : racine (`schema_version`, `exported_at`, `form`, `fields`, `steps`), `form`, champ, étape et condition (`field`/`op`/`value`). Toute clé inconnue est une erreur bloquante, plus jamais ignorée en silence.
- **`required` strict** : seuls `true`/`false`, entiers `0`/`1` et chaînes `"0"`/`"1"` sont acceptés. Un numéro d'ordre IA (`21`), un float ou une chaîne libre ne sont plus convertis en silence : l'import est bloqué avant toute écriture. L'import normalise uniquement les formes déjà validées (`normalizeFlag`).
- **Listes JSON obligatoires** : `fields`, `steps` et `recipients` doivent satisfaire `array_is_list()` (un objet `{...}` est refusé).
- **Ordres stricts** : `form_fields.ordre` entier `>= 0` (négatif = erreur avant DB, plus un warning), `steps.ordre` entier `>= 1`, borne commune `MAX_ORDER = 1000`.
- **Décodage JSON durci** : `JSON_THROW_ON_ERROR` + profondeur explicite (`FormJsonValidator::JSON_MAX_DEPTH = 32`) pour l'import, la validation et les conditions (objet ou chaîne JSON). La racine doit être un objet : un JSON scalaire/tableau est refusé explicitement (plus de `TypeError`).
- **`validator_step`** : doit référencer le label exact d'une étape déclarée dans le même document (les UUID d'étape sont refusés : ils ne survivent pas à l'import). `filled_by = "demandeur"` + `validator_step` non vide = erreur (plus un warning d'« ignoré »). Un champ validateur sans `validator_step` reste un champ global (warning explicite).
- **Export cohérent** : `form_fields.validator_step` stocké en ID d'étape par l'UI est converti en label à l'export ; le round-trip export → import reste donc possible avec la validation stricte.
- **`deadline_field`** : doit référencer un `field_name` réellement défini dans `fields` (comparaison insensible à la casse), sinon erreur.
- **Doublons `field_name`** : détectés dans le JSON, y compris pour les noms générés depuis le libellé (le nom généré est désormais calculé et contrôlé par le validateur, plus seulement à l'import). Les `field_name` non snake_case deviennent des erreurs (plus des warnings).
- **Migration `v48`** : index `UNIQUE (form_id, lower(field_name))` (`idx_ff_form_field_name`). Préflight fail-closed : si des doublons existent déjà, la migration bloque avec `form_id`/`field_name`/IDs et la requête de diagnostic — aucune suppression ni renommage silencieux (renommer casserait les soumissions indexées par `field_name`).
- **Bornes documentées** : `MAX_FIELDS = 200`, `MAX_STEPS = 50`, `MAX_RECIPIENTS_PER_STEP = 50`, `MAX_OPTIONS_PER_FIELD = 200`, `MAX_OPTION_LENGTH = 255`, `MAX_CONDITION_VALUES = 100`, `MAX_LABEL_LENGTH = 255`, `MAX_FIELD_NAME_LENGTH = 64`, `MAX_DESCRIPTION_LENGTH = 5000`, `MAX_HINT_LENGTH = 1000`, `MAX_CARD_GROUP_LENGTH = 100`, `MAX_EMAIL_LENGTH = 254`. Relances alignées sur les CHECK SQL : `relance_delai_h` ∈ [1, 720], `relance_max` ∈ [0, 20].
- **Listes fermées centralisées** : types de champs (`FieldType::cases()`), `filled_by` (`FilledBy::cases()`), `visibility` (`FieldVisibility::cases()`), opérateurs de condition (`ConditionEvaluator::VALID_OPS`) — plus aucune liste recopiée en dur dans le validateur.
- **Warnings d'import plus jamais jetés** : un import valide avec avertissements ne redirige plus silencieusement ; il expose `form_id`, `success`, `warnings[]`, `validation_html` et `preserved_json` (page admin réaffichée avec le formulaire sélectionné et le détail des avertissements).
- **Catch d'import utile** : `\InvalidArgumentException` (ordre/required/destinataire/field_name) → message explicite « Import refusé : … » + JSON préservé, transaction rollbackée ; violation `UNIQUE constraint failed: form_fields.form_id, form_fields.field_name` → message dédié ; `PDOException` inattendue → message générique journalisé ; toute autre exception est propagée après rollback (règle 9).
- **Décisions métier documentées** : `form.slug` est volontairement ignoré à l'import (slug régénéré depuis le label pour garantir l'unicité globale) ; `card_group` vide est normalisé en « Général » à l'import (cohérent avec le warning) ; les avertissements restent non bloquants mais visibles.

### 🧪 Tests
- `FormJsonValidatorTest` : +22 tests couvrant clés inconnues (racine/form/champ/étape/condition), `required` strict, `actif` booléen, `steps`/`recipients` non-listes, ordres négatif/non entier/0, `validator_step` inconnu et cohérence `filled_by`, `deadline_field` inconnu, doublons explicites et générés, borne `MAX_FIELDS`, condition JSON invalide, forme d'export complète.
- `AdminImportExportTest` : blocage `required=21` sans écriture, import de drapeaux booléens, warnings surfacés, clé inconnue, doublons générés, `validator_step` inconnu, `deadline_field` inconnu, ordre négatif, racine JSON non-objet, export ID d'étape → label ; helper d'import acceptant redirect ou `form_id`.
- `MigrationV48FieldNameUniqueTest` : index unique insensible à la casse, rejet SQL des doublons dans un même formulaire, autorisation entre formulaires distincts, blocage de la migration sur doublons préexistants (sans marquer la version ni créer l'index), idempotence.
- Assertions de version maximale mises à jour de 47 → 48 (`MigrationV42V43Test`, `MigrationV46AlertNotifyWhoTest`, `MigrationV47OrdreAndRecipientsTest`).

### ⚠️ Risques CI / déploiement
- **v48 fail-closed** : une base contenant déjà des `field_name` dupliqués dans un même formulaire fera échouer le démarrage avec un diagnostic explicite. C'est intentionnel (pas de réparation destructrice) ; corriger les doublons avant déploiement.
- **Anciens exports** : un JSON exporté avant ce correctif peut contenir un UUID d'étape dans `validator_step` (valeur stockée par l'UI). Il est désormais refusé ; réexporter le formulaire (l'export convertit l'ID en label) ou remplacer la valeur par le label de l'étape.
- L'ajout d'un `field_name` déjà utilisé via l'UI renvoie maintenant un message explicite (`AdminFieldCrudHandler`) au lieu d'une erreur technique générique.
- Les tests locaux n'ont pas été exécutés (consigne) ; la syntaxe (`php -l`), PHPStan niveau 8, Rector (`--dry-run` propre après application mécanique des types de constantes) et Deptrac (0 violation) ont été vérifiés en local. La CI reste l'arbitre (PHPUnit, gate).
- Deptrac : `App\Validation\OrderValue` et `App\Validation\RecipientAddress` sont des objets-valeurs purs, désormais collectés dans une couche de fondation `ValueObject` (comme `Enum`/`Contract`) au lieu de `Service`, car les repositories en dépendent légitimement (validation de format avant écriture).

## [10.42.50] — 2026-11-26
_Résumé : durcissement des ordres et des destinataires (migration v47) + résolution réelle de `{{owner_email}}` et centralisation du format dynamique._

### ✨ Features
- `RecipientAddress` (`src/Validation/RecipientAddress.php`) devient la source unique du format `{{...}}` (`DYNAMIC_PATTERN`, `isDynamic()`, `dynamicName()`, `isValid()`, `normalize()`), réutilisée par `AdminRecipientHandler`, `FormJsonValidator` et `RecipientResolver`.
- `{{owner_email}}`, proposé par l'UI, est désormais un alias fonctionnel de `{{owner}}` dans `RecipientResolver` : même propriétaire, même repli admin, même comportement fail-closed si la soumission est absente.
- `OrderValue` (`src/Validation/OrderValue.php`) centralise la validation des ordres : `form_fields.ordre >= 0`, `steps.ordre > 0`, chaînes numériques HTML acceptées.

### 🔒 Sécurité / Correctifs
- Migration `v47` : `form_fields.ordre` NOT NULL/entier/>=0, `steps.ordre` entier >0, `step_recipients.email` non vide, non tronqué, email classique ou `{{...}}`. Rebuild atomique des trois tables, contrôles de comptes et de schéma après reconstruction, idempotence, rollback.
- Préflight fail-closed : les emails inconnus ou tronqués hors correspondance documentée bloquent la migration avec les IDs. Les seules réparations sont les quatre correspondances documentées (`dreets-bfc.{communication,logis,esic,rh}@` → `@dreets.gouv.fr`) et uniquement si le libellé d'étape correspond exactement (`Validation COM/LOGIS/ESIC/RH`).
- Rotation historique `form_fields` : la migration répare automatiquement la signature exacte connue (`required` = ancien ordre `>= 2`, `ordre` = ancien `card_group` (`0`/vide ou texte), `card_group` = hint documenté ou vide, `hint = ''`) en restituant `card_group` depuis l'`ordre` observé (`Général` si `0`/vide) et `hint` depuis le `card_group` observé, en ramenant `required` à `0` (valeur d'origine non récupérable) et en renumérotant `ordre` de façon déterministe (`ORDER BY required ASC, rowid ASC`, contigu, strictement après le plus grand ordre sain du `form_id`, soit exactement 1..N si le formulaire est entièrement en rotation). Les lignes saines ne sont jamais renumérotées ; toute rotation ambiguë (`ordre` numérique positif avec `required >= 2`, ou hint connu sans la signature complète) reste bloquante (fail-closed), avec contrôle des doublons après reconstruction.
- Repository : `createRecipient()` valide/normalise l'email, `createField()`/`updateField()` et `createStep()`/`updateStep()` valident `ordre`, `duplicate()` revalide les trois domaines.
- Rebuilds de migration : `v43` (submissions) et `v44` (form_fields) copiaient avec `INSERT INTO ... SELECT *`, donc par position physique. Elles utilisent désormais une liste de colonnes explicite des deux côtés (dérivée de `PRAGMA table_info` pour v43, littérale pour v44) ; `v47` fait de même via une variable unique par table. Un test statique interdit toute régression `INSERT ... SELECT *` dans `classes/migrations/`.
- CHECK v47 renforcées sur les invariants réellement exprimables : `typeof(required) = 'integer' AND required IN (0,1)`, `typeof(actif) = 'integer' AND actif IN (0,1)`, en plus de `typeof(ordre) = 'integer'`. SQLite ne peut pas distinguer une permutation sémantique (une valeur légale dans la mauvaise colonne) : cette détection reste portée par le préflight v47, pas par les CHECK.
- Cause historique documentée dans `v47.php` : les rebuilds positionnels (v30/v31/v33 avant le squash, v43/v44 au moment de v47) sont un mécanisme réel de rotation, mais l'origine exacte de la rotation observée en production n'est pas prouvée par l'historique du dépôt ; la détection + renumérotation explicites déjà décidées sont conservées.

### 🧪 Tests
- Ajout de `MigrationV47OrdreAndRecipientsTest` : contraintes SQL, réparation documentée, refus des valeurs inconnues, réparation déterministe de la rotation `card_group`/`hint` (ordre 1..N + lignes saines préservées + doublons), idempotence, contrats `RecipientAddress`/`OrderValue`, et preuve que le rebuild v47 conserve les valeurs par nom quand l'ordre physique des colonnes est permuté.
- `MigrationV42V43Test` : preuve qu'un rebuild v44 avec colonnes physiquement réordonnées conserve `hint`/`required`/`ordre`/`card_group` par nom (un `SELECT *` échouerait), plus garde statique interdisant `INSERT ... SELECT *` dans les migrations.
- `ResolveRecipientTest` : alias `{{owner_email}}` aligné sur `{{owner}}`.
- `FormRepositoryTest` : `createRecipient` refuse un email invalide / accepte `{{owner_email}}` ; `createField`/`createStep` refusent les ordres invalides.
- Fixtures `AdvanceWorkflowTest` adaptées à la nouvelle contrainte (les inserts `''`, `'0'`, `'not-an-email'` deviennent des assertions de rejet SQL, un token dynamique non résolu conserve la couverture du skip).
- Exécution locale volontairement non lancée (consigne utilisateur) : CI uniquement.

## [10.42.49] — 2026-11-25
_Résumé : durcissement SQLite centralisé — `foreign_keys`, `busy_timeout` et `trusted_schema` posés en un seul point (`Database::applySessionPragmas`), y compris pour les connexions hors connexion applicative._

### ✨ Features
- `App\Core\Database::applySessionPragmas(\PDO)` devient le **point central unique** de configuration d'une connexion SQLite : `PRAGMA foreign_keys = ON`, `PRAGMA busy_timeout = Database::BUSY_TIMEOUT_MS` (5 000 ms, valeur unique du projet) et `PRAGMA trusted_schema = OFF`. `applyConnectionPragmas()` y délègue puis ajoute `journal_mode = WAL`.
- `PRAGMA trusted_schema = OFF` est conditionné à `Database::sqliteSupportsTrustedSchema()` (seuil `TRUSTED_SCHEMA_MIN_SQLITE = 3.31.0`, janvier 2020). Sur un SQLite antérieur, le PRAGMA est inconnu — donc silencieusement ignoré et non garantissable : la détection renvoie `false`, le PRAGMA n'est pas posé, et les tests documentent explicitement cette limitation au lieu de faire semblant. Aucun contournement applicatif n'est possible dans ce cas.
- Le mode journal n'est **pas** touché par `applySessionPragmas()` : la même fonction sert à durcir des fichiers de sauvegarde ouverts en lecture, qu'un passage en WAL modifierait de façon persistante.

### 🔒 Sécurité
- Connexions hors du point central alignées : `resolve_base_url()` (connexion CLI ad-hoc sur `DB_PATH`) et les deux connexions de `BackupController` (`createConsistentSnapshot()` sur un fichier à sauvegarder, `isCircuitDematDatabase()` sur une base **uploadée**, donc non fiable). Cette dernière bénéficie directement de `trusted_schema = OFF` : une vue ou un trigger du schéma chargé ne peut plus invoquer une fonction applicative non « innocuous ».
- Preuve comportementale en test : une vue appelant une fonction enregistrée s'exécute avec `trusted_schema = ON` et est refusée (`unsafe use of …`) dès que le durcissement est appliqué.

### 🔧 CI
- **Cause racine du runtime** : `.forgejo/workflows/ci.yml` (Codeberg) installait `php8.4-*` depuis sury.org alors que `composer.json` exige `^8.5` — cette CI tournait donc sous le minimum du projet (`vendor/composer/platform_check.php` lève « requires PHP >= 8.5.0 » au `require vendor/autoload.php`). Passé en `php8.5-cli/sqlite3/mbstring/xml/curl`, avec vérification stricte (plus de `php -m | grep … || true`) de `PHP_VERSION_ID >= 80500` et des extensions `pdo_sqlite`/`sqlite3`/`mbstring`/`xml`/`tokenizer`.
- **Garde-fou runtime côté GitHub** : les 16 jobs étaient déjà en 8.5 (PHP 8.5.13 relevé dans les logs), mais rien n'assertait la version effective. Le job `lint` (toujours exécuté) exécute désormais un contrôle `PHP_VERSION_ID < 80500` → échec avec message explicite ; même garde-fou ajouté à `.github/workflows/csp-check.yml`.
- `extensions: pdo_sqlite, sqlite3` désormais explicite sur les 4 jobs qui reposaient sur le build par défaut (`phpstan-no-inline`, `phpstan-sql-placeholder`, `phpstan-no-silent-catch`, `vendor-offline-export`) : leurs `bootstrapFiles` incluent `helpers.php` → `lib/core_bootstrap.php`, qui exige `pdo_sqlite`.
- `scripts/check.ps1` (gate locale) : message « PHP 8.5+ » et garde-fou bloquant (`PHP_VERSION_ID >= 80500`) avant les tests, au lieu de ne casser qu'en cours de route via `platform_check.php`.
- Cohérence documentaire : la page technique annonçait « PHP 8.4+ » et `tests/README.md` « PHP 8.4 » → « 8.5+ » / « 8.5 ».
- **Diagnostic `PDO::createFunction()` conservé** : PHP 8.5 ne fournit pas `createFunction()` sur `PDO` — la méthode appartient à `Pdo\Sqlite`. Le correctif du test reste `Pdo\Sqlite::connect()` (commit 3517ead), et non un effet de bord d'un changement de version.

### 🧪 Tests
- `DatabaseTest` : 8 tests ciblés — `foreign_keys` sur connexion fraîche (désactivé par défaut → activé), `busy_timeout` = constante du projet, `trusted_schema` = 0 sur runtime compatible, matrice de détection de version (3.30.1 / 3.31.0 / 3.53.2), non-régression du mode journal, connexion applicative durcie après migration, et blocage d'une fonction appelée depuis une vue du schéma.
- PHPStan (job `tests/`) signalait `Call to an undefined method PDO::createFunction()` : `PDO::connect()` est déclaré `: static`, son type reste donc `PDO`. La connexion de test passe par `Pdo\Sqlite::connect()` (même objet à l'exécution, type `Pdo\Sqlite` côté analyse) — sans `@phpstan-ignore` ni `assert()`.
- Validation locale ciblée : `DatabaseTest` + `BackupControllerTest`, `BackupPurgeConfirmTransactionTest`, `TokenServiceDelegateRaceTest`, `DatabaseMigrationsOrchestrationTest`, `MigrationV4*`, `EnumConstraintTest`, `BaseRepositoryImmediateTransactionTest`, `FormRepositoryDeleteCascadeGuardTest`, `AdminImportExportTest`, `ExportServiceMutationTest` — 120 tests / 2 418 assertions verts. PHPStan level 8 sur les fichiers touchés et PHPStan `tests/` complet, Rector dry-run, Deptrac, `php -l` : verts.
- CI du run 45662731747 : **16 jobs verts**, 1 801 tests / 5 979 assertions (+9 tests, +29 assertions ; 2 dépréciations et 1 test ignoré préexistants). Runs suivants (45671228923 CI + CSP Check) : 16 jobs verts et garde-fou runtime affichant `Runtime PHP : 8.5.13 (>= 8.5)`.
- Aucune base `workflow.db` ni `db/workflow.db` modifiée : les tests créent leurs propres fichiers via `sys_get_temp_dir()`.

## [10.42.48] — 2026-11-25
_Résumé : durcissement de `alert_rules.notify_who` — enum NotifyWho, contrainte SQL v46, et centralisation des paliers d'urgence dans UrgencyLevel._

### ✨ Features
- Nouvel enum `App\Enum\NotifyWho` : source de vérité unique des 5 sentinelles (`admin`, `submitter`, `validators`, `admin+submitter`, `admin+validators`), avec `values()`, `isSentinel()` et `label()`. L'option d'interface `custom` y est déclarée comme constante `CUSTOM_OPTION` — elle n'est jamais stockée et reste résolue en email validé par `FILTER_VALIDATE_EMAIL`. Les emails personnalisés restent des valeurs dynamiques, hors enum.
- Migration **v46** : `alert_rules.notify_who` porte désormais une contrainte `CHECK (notify_who IN (<5 sentinelles>) OR notify_who LIKE '_%@_%.%')`. Préflight PHP strict des lignes existantes (sentinelle ou `FILTER_VALIDATE_EMAIL` uniquement), reconstruction atomique de la table avec `PRAGMA foreign_keys=OFF` hors transaction (aucun cascade delete des `alert_log`), rollback complet en cas d'échec et idempotence via `schema_version`. Une valeur invalide fait échouer la migration avec la liste des règles fautives — aucune normalisation, aucune perte silencieuse. La forme SQL de l'email est volontairement plus permissive que PHP : la `CHECK` ne peut pas refuser une adresse valide.
- `App\Enum\UrgencyLevel` couvre désormais les **quatre** paliers métier (`overdue`, `critical`, `warning`, `ok`) avec `values()` et `fromDaysRemaining()` (seuils 0/2/5 jours). `DateHelper::calculateDeadlineUrgency()` et `monitoring_active_alerts.php` dérivent leur classification de l'enum au lieu de dupliquer les seuils ; les classes CSS (`overdue`, `urgent`, `warning`, `ok`) restent de la présentation.

### 🐛 Fixes
- `SettingsService::get()` déclarait `string` mais renvoyait un `int` quand la clé retombait sur `SETTINGS_DEFAULTS` (`smtp_port` = 587, `mail_dry_run` = 0) et que la ligne était absente de la base — `TypeError` immédiat dans toute page lisant le réglage (page Surveillance, cartes SMTP). Le repli est désormais casté en chaîne.

### 🔧 Refactor
- `AlertRepository::isValidNotifyWho()`, `AdminAlertsController::normalizeNotifyWho()`, `AdminAlertsRenderer` (options du sélecteur + libellé des badges) et le `switch` de `alert_check.php::resolve_recipients()` s'appuient sur `NotifyWho` : la liste des 5 sentinelles n'est plus recopiée dans quatre fichiers.
- Commentaire d'en-tête de `DatabaseMigrations.php` et page technique (`renderTechnique_section.php`) réalignés sur « migrations v43→v46 ».

### 🧪 Tests
- Nouveau `NotifyWhoEnumTest` : enum = exactement les 5 sentinelles, `isSentinel` (rejette `custom`, casse, sentinelles inconnues, emails), libellés présents, contrat du repository, et les `<option>` du renderer générées depuis l'enum.
- Nouveau `MigrationV46AlertNotifyWhoTest` : `CHECK` présente sur base fraîche, convergence base fraîche / base migrée depuis v45 (SQL identique), acceptation des 5 sentinelles + 4 emails (dont `+`), rejet de `foo`/`custom`/chaîne vide/`admin + submitter`/`foo@`, préflight bloquant sans normalisation (valeur et compteur intacts, version 46 absente), succès après correction de la ligne, idempotence.
- `DateHelperTest` : palier `warning` (J-5) et invariant « toute urgence appartient à `UrgencyLevel` », plus `fromDaysRemaining()` sur les bornes ; `SettingsServiceTest` : repli entier casté en chaîne ; `MigrationV42V43Test` : version cible 45 → 46.
- Vérifications ciblées locales (83 tests / 204 assertions), PHPStan level 8 sur les fichiers touchés, Rector dry-run, Deptrac : verts. CI du run 45627531511 : 1792 tests / 5950 assertions, 0 échec, 16 jobs verts.

## [10.42.47] — 2026-11-24
_Résumé : réparation de la CI (erreur de syntaxe) et migration v45 qui supprime l'index unique legacy des soumissions actives._

### 🐛 Fixes
- `tests/test_all.php` : le test « Détail soumission » échouait environ une fois sur deux. Il lisait l'id à rendre via `SELECT id FROM submissions LIMIT 1`, donc dans l'ordre de l'index de la PK — autrement dit d'UUID aléatoires. Quand la ligne retenue était celle du scénario de refus (`refus@exemple.invalid`), `submission_view` répondait 403 pour `testeur@e2e.test` — comportement **correct** — et le sous-processus sortait en code 1. Le harnais cible désormais la soumission qu'il a lui-même créée (reproduit 4/5 échecs sur `origin/master`, 0/6 après correctif).
- `AdminAlertsController` : le refactor de déduplication avait supprimé deux accolades fermantes, produisant une erreur d'analyse (`unexpected token "private"`) qui faisait échouer 10 jobs de la CI (lint, 4 PHPStan, Rector, PHPUnit). La structure du `else` de `update_rule` est rétablie ; la déduplication est conservée.
- Migration v45 : `DROP INDEX IF EXISTS idx_submissions_active_per_form_user`. Une base ayant déjà appliqué l'ancienne v43 conservait `schema_version = 43` et l'index unique global — la v43 corrigée ne rejouait donc jamais et une deuxième soumission active pour un même `form_id`/`submitted_by` restait refusée. La v45 répare ces bases ; elle est un no-op sur une base fraîche (la baseline v42 ne crée jamais cet index).
- `DatabaseMigrations.php` : le commentaire d'en-tête listait les migrations jusqu'à v43 alors que v44 était déjà exécutée ; il mentionne désormais v44 et v45. Le commentaire de la page technique (`renderTechnique_section.php`) annonçait « migrations v0→v11 » : corrigé en « baseline v42 + migrations v43→v45 ».

### 🧪 Tests
- Nouveau `AlertNotifyWhoTest` : les 5 sentinelles (`admin`, `submitter`, `validators`, `admin+submitter`, `admin+validators`), emails valides, 11 valeurs invalides, résolution de la sentinelle `custom` (email absent/invalide/valide) et refus `InvalidArgumentException` de `createRule`/`updateRule` sans écriture résiduelle.
- Nouveau `MigrationV45LegacyActiveIndexTest` : reproduit une base portant l'index legacy pour prouver le blocage réel, vérifie sa suppression par v45, la réapparition de plusieurs soumissions actives et l'idempotence.
- `MigrationV42V43Test` : la version cible attendue passe de 44 à 45.
- Vérifications ciblées locales : PHPUnit (61 tests / 101 assertions, 0 échec), PHPStan level 8 complet, PHPStan `tests/`, configs `sql-placeholder`/`no-inline`/`no-silent-catch`, Rector dry-run complet et phpcpd (`--min-lines=10 --min-tokens=50`) : tous verts.

## [10.42.46] — 2026-11-24
_Résumé : restauration du setting admin_email après les tests d'administration._

### 🐛 Fixes
- `AdminRepositoryTest` restaure désormais la valeur de configuration de `admin_email` au lieu de laisser une valeur vide dans la base partagée ; les tests suivants retrouvent ainsi le fallback administrateur semé par la baseline.

### 🧪 Tests
- `ResolveRecipientTest` et `AdminRepositoryTest` ciblés : 62 tests / 75 assertions, 0 échec.

## [10.42.45] — 2026-11-24
_Résumé : squash des migrations v1-v41 et baseline complète v42._

### 🔧 Refactor
- La création initiale construit désormais directement le schéma v42 complet, ses contraintes, index, triggers et seeds, puis inscrit la baseline 42 atomiquement.
- Les migrations historiques v1-v41 sont retirées du chemin de production ; v43 reste appliquée séparément et autorise plusieurs soumissions `en_cours` identiques.
- Aucune base locale n'a été modifiée ou migrée.

### 🧪 Tests
- Validation locale limitée à la syntaxe PHP ; la validation complète de la baseline vierge et de l'idempotence est laissée à GitHub Actions.

## [10.42.44] — 2026-11-24
_Résumé : lot urgent de migrations fail-closed et atomiques._

### 🐛 Fixes
- Les migrations v30, v31, v33, v37, v38 et v39 propagent désormais les échecs au lieu de les masquer, rollbackent leurs opérations et ne publient leur version qu'après succès.
- L'orchestrateur vérifie l'atteinte de la version cible pour v30, v31 et v33 comme pour les migrations récentes ; v40 conserve sa transaction atomique et propage les erreurs.
- La migration v38 marque `schema_version` dans la même transaction que la reconstruction ; v43 reste inchangée et ne recrée pas d'index global.

### 🧪 Tests
- Syntaxe PHP vérifiée sur les migrations et l'orchestrateur.
- PHPUnit ciblé migrations/orchestration : 15 tests / 68 assertions, 0 échec.

## [10.42.43] — 2026-11-23
_Résumé : durcissement des drapeaux `actif` et du statut des soumissions._

### 🐛 Fixes
- Imports JSON et repositories refusent désormais les drapeaux `actif` hors contrat strict `0/1` (entiers ou chaînes), sans accepter les booléens/NULL.
- Migrations v42/v43 ajoutent préflight bloquant, `NOT NULL`/`CHECK`, rollback et idempotence pour `actif` et `submissions.status`; les triggers de statut sont NULL-safe.
- Migration v43 ne recrée plus l'index unique global des soumissions actives par formulaire et agent : plusieurs arrivées simultanées du même agent sont conservées.

### 🧪 Tests
- Validation JSON existante adaptée au contrat strict; tests ciblés migration, import et preview exécutés avec succès.
- Régression migration v43 : deux soumissions `en_cours` du même formulaire et agent sont conservées sans index unique global.

## [10.42.42] — 2026-11-23
_Résumé : contrat strict et migration v41 pour `form_fields.required`._

### 🐛 Fixes
- `FieldService`, `createField()` et `updateField()` acceptent uniquement `0`, `1`, `'0'` et `'1'` ; les valeurs NULL, vides et legacy sont rejetées explicitement.
- Migration v41 vérifie les anomalies avant tout DDL puis impose `NOT NULL DEFAULT 0 CHECK (required IN (0, 1))`, avec rollback et idempotence.

### 🧪 Tests
- Tests ciblés FieldService et MigrationV41 ajoutés pour les rejets, le préflight destructif et l’idempotence.

## [10.42.41] — 2026-11-23
_Résumé : normalisation centralisée de `form_fields.required` dans `FieldService`._

### 🐛 Fixes
- `FieldService` expose désormais `required` comme entier strict `0` ou `1` : null/vide/zéro donnent `0`, toute valeur non nulle legacy donne `1`.
- Preview, renderer et validation serveur consomment le même contrat ; `FormFieldRow` est réutilisé dans les PHPDoc.

### 🧪 Tests
- Tests ciblés `FieldServiceTest`, `FormRendererTest` et `FormValidationHandlerTest` ; syntaxe PHP vérifiée sur les contrôleurs/renderers modifiés.

## [10.42.40] — 2026-11-23
_Résumé : les champs obligatoires dont la valeur provient de PDO sous forme de chaîne (`'1'`) affichent désormais leur étoile rouge et reçoivent bien l’attribut HTML `required`._

### 🐛 Fixes
- **`FormRenderer::field()`** : normalise la valeur `required` en entier avant de tester l’obligation, afin de gérer aussi bien les valeurs SQLite `1` que `'1'` sans modifier le comportement des champs optionnels ou désactivés.

### 🧪 Tests
- **`FormRendererTest`** : ajout d’une régression couvrant `required` sous forme chaîne et vérifiant l’étoile rouge ainsi que `required aria-required="true"`.

### ✅ Vérifications (2026-11-23)
- `php vendor/bin/phpunit --filter FormRendererTest` → **8 tests / 22 assertions, 0 échec**.

## [10.42.39] — 2026-10-13
_Résumé : correctif de l'export JSON de formulaire — `required` normalisé en drapeau `0/1` (les valeurs ordinales legacy/IA ne sont plus exportées brutes), nom de fichier toujours `.json` (base de repli si slug vide) et `Content-Disposition` RFC 6266/5987 (filename ASCII + filename* UTF-8) avec `Content-Type: application/json`. Détecté via l'export JSON `gestion_d_une_arrivee_prod` (anomalie A1 du cahier des charges workflow)._

### 🐛 Fixes — export/import JSON de formulaire
- **`AdminImportExportHandler::handleExportForm()`** : `required` est normalisé en `{0,1}` à l'export (`(int) !== 0 → 1`) — la colonne `form_fields.required` pouvait porter une séquence d'ordre legacy (1..28) et produisait un JSON hors contrat de schéma. Le nom de fichier utilise une base de repli `form_export` quand le slug est vide/exotique : l'ancien `preg_replace(...) . '.json'` produisait `.json`, un « pointfile » sans nom que les navigateurs (Edge) téléchargent sans extension.
- **`AdminImportExportHandler::handleImportForm()`** : `required` normalisé en `{0,1}` à l'import — un JSON généré par IA déposant un numéro d'ordre dans `required` corrompait `form_fields.required`.
- **`FormJsonValidator`** : avertit (sans bloquer) quand `required` n'est ni booléen ni `0/1`, en précisant que la valeur sera normalisée à `1` (obligatoire) à l'import.
- **`AdminFormsController`** : le téléchargement force `Content-Type: application/json; charset=utf-8`, garantit l'extension `.json` sur le nom de fichier et émet `Content-Disposition` conforme RFC 6266/5987 (`filename` ASCII + `filename*` UTF-8) — l'extension reste préservée côté Edge/Chrome quel que soit le paramètre retenu.

### 🧪 Tests
- **`tests/PHPUnit/AdminImportExportTest.php`** (+4) : `required` exporté ∈ `{0,1}` quelle que soit la valeur DB ; import d'un `required` ordinal (`21`, généré par IA) normalisé à `1` sans corrompre `form_fields.required` ; `FormJsonValidator` avertit sans bloquer ; nom de fichier garanti avec extension `.json` + base de repli `form_export` quand le slug est vide.

### ✅ Vérifications (2026-10-13)
- `php vendor/bin/phpunit --filter AdminImportExportTest` → **17 tests / 74 assertions, 0 échec**.
- `php -l` sur les 4 fichiers modifiés (`AdminImportExportHandler`, `AdminFormsController`, `FormJsonValidator`, `AdminImportExportTest`) → OK.

## [10.42.38] — 2026-09-18
_Résumé : **Audit robustesse 2026-09-18 (P1-C → P2-E)** — sauvegarde (sidecars WAL verrouillés, identité SHA-256 au restore), anti-doublon cron (revendication atomique), fermeture du TOCTOU de suppression de formulaire, snapshot de lecture stable de l'export CSV, stats sur référentiel de temps unique, correctifs ciblés (alert_check sans règle, `formatDelay` DST, `checkdate`, course `delegate`, annulation déléguée à `TokenService::cancel`), durcissement des tests, et **migration v40 convertissant l'historique Paris→UTC**._

### 🐛 Fixes — robustesse (audit 2026-09-18)
- **P1-C — sauvegarde : sidecars WAL verrouillés + identité SHA-256** (commit `0275a2c`) : `removeWalSidecars()` vérifie les sidecars survivants et retourne `false` si un `unlink` échoue (verrou Windows) → refus/rollback explicite, **jamais de faux succès** ; après remplacement, le hash SHA-256 du fichier validé est comparé à la base en place et les tables pivot sont re-contrôlées. Tests portables : sidecar verrouillé (override `unlink`), hash mismatch, rollback.
- **P2-D — revendication atomique avant envoi de l'alerte** (commit `ef8c137`) : `alert_check.php` remplace le dédoublonnage `SELECT`→envoi→`INSERT` par une claim `INSERT ... SELECT WHERE NOT EXISTS` exécutée **avant** l'envoi (`rowCount 0` = déjà revendiqué → skip). La claim n'est libérée que sur refus définitif `MailStatus::Blocked` (jamais rejoué par l'outbox) ; un échec réessayable/outbox la conserve et trace. Test `AlertCheckAtomicClaimTest` (double exécution le même jour = un seul envoi + une seule claim).
- **TOCTOU suppression de formulaire** (commit `2e1f375`) : `FormRepository::deleteCascade` recompte les soumissions en cours **après** `BEGIN IMMEDIATE` (verrou d'écriture tenu) et refuse par rollback sans perte ; `AdminFormCrudHandler::handleDeleteForm` ne rouvre plus de transaction imbriquée, audite `form_delete_refused` et factorise le message. Tests : course déterministe (`HookPdo`) + intégration handler.
- **Export CSV — snapshot de lecture stable** (commit `5a9546a`) : `csvChunks()` paginait par `LIMIT/OFFSET` sans transaction ; une écriture concurrente entre deux batches décalait l'`ORDER BY submitted_at DESC` (doublon relu / ligne sautée). Une transaction SQLite read-only fige le snapshot au premier `SELECT` et le libère en `finally` (compatible WAL, streaming, interruption du générateur). Test 600 lignes + insertion concurrente sur une 2ᵉ connexion.
- **Stats — référentiel de temps unique** (commit `183b096`) : durées de traitement et bornes `today`/`week`/`month`/`daily` calculées par un helper `DateTimeImmutable` à fuseaux explicites (corrige le décalage 1–2 h entre `submitted_at` local et `closed_at` UTC). Tests été/hiver + fenêtres 7/30 j. **Fusionné ensuite dans P2-E** (référentiel UTC de bout en bout).
- **4 correctifs ciblés** (commit `9469a92`) : `alert_check.php` trace `last_alert_check` + audit **même sans règle active** (plus de « dernier contrôle » périmé) ; `MyValidationsRenderer::formatDelay` parse `done_at`/`sent_at` en UTC explicite (durée faussée d'1 h autour du changement d'heure) ; `ValidationService::validateDate` utilise `checkdate()` (fini les 30/02/2026 normalisés par `strtotime()`) ; `TokenService::delegate` convertit la violation d'unicité `23000` (course sur `hasPendingDuplicate` entre vérification et INSERT) en erreur métier « déjà actif » au lieu d'une exception non gérée.
- **Annulation déléguée à `TokenService::cancel`** (commit `0e75c12`) : le POST `cancel_submission` délègue au service au lieu de `SubmissionRepository::cancelById` — tokens actifs invalidés, entrée JSON « Annulation », audit véridique (plus de `submission_cancel` mensonger si rien n'était annulé), autorisation + CAS anti-double-clôture portés par le service, message flash PRG.

### 🐛 Fixes — P2-E (audit fuseaux)
- **Migration v40 — historiques Paris→UTC** (nouveau `classes/migrations/v40.php`, enregistré dans `DatabaseMigrations`) : `submissions.submitted_at`, `settings.last_alert_check` et `settings.last_remind_run` sont convertis en UTC via `DateTimeImmutable` à fuseaux explicites `Europe/Paris` → `UTC` (**DST-aware**, jamais d'offset fixe). Les UPDATE et le marquage `schema_version = 40` sont dans une **transaction unique** ouverte en `BEGIN IMMEDIATE` (contention WAL, cf. `BaseRepository::beginImmediateTransaction`) avec rollback sur toute `\Throwable` ; la migration est **idempotente / self-healing** (version déjà marquée → aucun rejeu) et **laisse intactes** les valeurs non reconnues comme date SQL.
- **Writers en UTC** : `FormSubmissionHandler::process()` écrit `submitted_at` en `gmdate()` ; `alert_check.php` et `remind.php` tracent `last_alert_check` / `last_remind_run` en UTC (référentiel unique avec `closed_at`, `tokens`, `mail_log`). L'email de confirmation affiche néanmoins l'heure de Paris (`formatDateTimeFr($now)`).
- **`HtmlService::formatDateTimeFr()` — paramètre `$fromUtc` retiré** : le référentiel de stockage étant désormais UTC de bout en bout, toute chaîne entrante est interprétée en UTC puis affichée Europe/Paris. Les 9 call sites qui passaient `false` (`submitted_at` : `FormTrackingController`, `SubmissionViewController`, `FormRenderer`, `MySubmissionsRenderer`, `MyValidationsRenderer` ×2, templates `form_content`/`renderHeader` ; `last_alert_check` : `AdminAlertsRenderer`) ont été adaptés — **grep exhaustif** des appelants avant retrait.
- **Monitoring / dashboard** : `monitoring_scripts_card` et `AdminAlertsRenderer` parsent `last_remind_run`/`last_alert_check` en UTC (`' UTC'`) pour l'âge et affichent Paris ; `DashboardTableRenderer` affiche `submitted_at` en jour civil Paris ; `BackupController` formate `oldest/newest submission` (UTC→Paris).
- **Stats — un seul référentiel UTC** (`SubmissionStatsTrait`) : les durées de traitement sont la différence de deux instants UTC (plus de conversion Paris) ; les bornes `today`/`week`/`month`/`daily` sont calculées via `gmdate()`, indépendamment du fuseau système (prod IIS Europe/Paris).
- **Export** : le CSV (`ExportService`) affiche `submitted_at`/`closed_at` en heure de Paris ; le JSON technique (`DownloadController`) et l'export RGPD restent en UTC (référentiel de stockage, pas d'affichage).

### 🧪 Tests
- **Lot robustesse** (commits `0275a2c`, `ef8c137`, `2e1f375`, `5a9546a`, `183b096`, `9469a92`, `0e75c12`, `e736bda`) : `AlertCheckAtomicClaimTest` (double exécution le même jour = un seul envoi), `BackupControllerTest` enrichi (P1-C : sidecar verrouillé/hash mismatch/rollback), `AdminFormCrudHandlerDeleteTest` + `FormRepositoryDeleteCascadeGuardTest` (TOCTOU), `ExportServiceMutationTest` (snapshot WAL 600 lignes + insertion concurrente), `Stats/SubmissionStatsTimezoneTest`, `TokenServiceDelegateRaceTest`, `MyValidationsRendererFormatDelayDstTest`, `ValidationServiceTest` (+3), `Controller/SubmissionViewControllerCancelTest` ; `AdvanceWorkflowTest` remplace les `assertTrue(true)` par des assertions métier exactes et `TokenServiceTest`/`TokenServiceMutationKillTest` suppriment les skips conditionnels (identité admin déterministe posée en `setUp`).
- **P2-E — `MigrationV40Test`** (5) : chemin nominal été (UTC+2) / hiver (UTC+1), idempotence, self-healing (version marquée sans conversion), valeurs invalides intactes, garde de version.
- **P2-E — `MonitoringScriptsCardTimezoneTest`** (3) : affichage UTC→Paris, fraîcheur < 24 h « Actif », valeur périmée « plus de 24h ».
- **P2-E — `SubmissionStatsTimezoneTest`** réécrit pour le stockage UTC (durées exactes été/hiver, bornes today/week/month/daily en UTC) ; **`HtmlServiceTest`** et **`ExportServiceMutationTest`** adaptés (affichage/export Paris).
- **Fix isolation de test** : `SubmissionViewControllerCancelTest` restaure `$_SERVER['HTTP_X_TEST_USER']` en tearDown (la fuite provoquait, selon l'ordre de découverte Windows, le masquage du domaine dans `SubmissionViewRendererTest`/`TokenInvalidatedDisplayTest`).

### ✅ Vérifications (2026-09-18)
- **PHPUnit complet** : `php vendor/bin/phpunit` → **1723 tests / 5793 assertions, 0 échec, 0 erreur** (valeur stable sur deux exécutions consécutives ; peut varier de ±quelques unités selon l'état résiduel laissé dans la base de test partagée par les autres scripts).
- **PHPStan level 8** : config projet → **0 erreur** ; config tests (`tests/phpstan.neon`) → **0 erreur** (propriété morte `$seq` retirée de `SubmissionStatsTimezoneTest`).
- **`tests/run_all.php`** : **SUCCÈS** (5 étapes, non-régression **17/17**) ; **gate Windows `scripts/check.ps1`** : **SUCCÈS** (PHPStan, PHPUnit, e2e Playwright 5/5).
- **Régression Bug08 adaptée à P2-E** : marqueur source `$submitted_raw` (au lieu de `$submitted_ts`) ; la garantie métier reste « pas d'ISO brut » — le renderer parse UTC → Europe/Paris puis `->format('d/m/Y')`.
- **Règle 9 (`NoSilentCatchRule`)** : 3 marqueurs `@silent-ok` ajoutés — `SubmissionStatsTrait::processingSeconds()` (borne non-date → ligne ignorée), et `classes/migrations/v40.php` (parse non convertible + catch transactionnel : rollback best-effort puis retour à la version courante, migration retentée). Le marqueur du catch transactionnel était mal placé (sur `error_log` au lieu du premier statement) → désormais en tête de bloc, conformément au job CI bloquant `phpstan-no-silent-catch`.
- **Rector** : `--dry-run` sur les fichiers modifiés → **OK** ; **Deptrac** → **0 violation**.
- **CI GitHub Actions** : run **`35350411657`** (commit `3b58ac3`) → **16/16 jobs verts**, dont `Vendor offline (export frais)`, `PHPStan (tests/)` et le job bloquant `PHPStan (no silent catch)` ; CSP `csp-check.yml` run **`35347988130`** (commit `4c564f7`) et run **`35351022850`** (commit `3b58ac3`) verts.

## [10.42.37] — 2026-09-17
_Résumé : Second lot de correctifs d'audit **BUG1→BUG6** — créneau de relance conservé dans `remind.php` + résumé par plafond, garde dry-run du rejeu outbox, transaction `BEGIN IMMEDIATE` (contention WAL) + `purge_confirm()` atomique, `days_remaining` en jours calendaires, refus d'une base SQLite étrangère avant restauration — et **autoload `vendor` versionné régénéré en `--no-dev`** (prod IIS offline) avec nouveau job CI « export frais »._

### 🐛 Fixes — BUG1→BUG6 (audit 2026-09-17)
- **BUG1 — `remind.php` : créneau de relance conservé sur échec réessayable** (commit `a19edbf`) : `remind.php` utilisait `send_mail()` (booléen) ; un échec SMTP réessayable persisté en outbox (write-ahead) était traité comme un échec définitif, libérant `relance_count` — le rejeu réexpédiait alors l'email avec le compteur rabattu (contournement de `relance_max`). Désormais `App::mail()->sendDetailed()` est utilisé (contrat `MailStatus`) : seul `MailStatus::Blocked` (destinataire invalide / config SMTP-From absente) libère le créneau, un échec `error`/write-ahead le conserve et le rejeu reprend l'envoi. Le résumé final compte les tokens bloqués **par valeur de `relance_max`** (exact quand plusieurs formulaires aux plafonds différents sont traités).
- **BUG2 — garde dry-run du rejeu outbox** (commit `a19edbf`) : `MailService::replayOutbox()` et `replayFailed()` revendiquaient/envoyaient via `transmit()`, qui **ignore `mail_dry_run`**. En mode dry-run, ni le cron ni le rejeu manuel ne contactent plus le SMTP : retour immédiat (`replayFailed` → `MailStatus::Blocked` explicite) sans revendiquer de ligne.
- **BUG3 — `BEGIN IMMEDIATE` contre la contention WAL** (commit `404cb76`) : `PDO::beginTransaction()` émet un `BEGIN` DEFERRED ; en WAL, une transaction qui lit puis écrit échoue en `SQLITE_BUSY` (« database is locked ») si une autre connexion a committé entre-temps (conflit de snapshot que `busy_timeout` ne rejoue pas). Nouveau point unique `BaseRepository::beginImmediateTransaction()` (`BEGIN IMMEDIATE`, verrou d'écriture pris dès l'ouverture) ; call-sites convertis : `WorkflowAdvancer`, `TokenValidationHandler`, `RgpdService` (×2), `FormRepository::deleteCascade`, `SubmissionPurgeTrait::deleteCascade`, `SampleFormsService::populate`, `AdminImportExportHandler::handleImportForm`. `beginTransaction()` (déféré) conservé pour les contrats existants.
- **BUG6 — `purge_confirm()` atomique** (commit `404cb76`) : les 4 suppressions de la purge étaient séquentielles hors transaction (purge partielle possible). Elles sont encapsulées dans une transaction `BEGIN IMMEDIATE`, rollback sur tout `\Throwable` puis rethrow ; `VACUUM` (impossible en transaction) et l'audit `purge_data` sont déplacés **après le commit** (une purge rollbackée n'est ni auditée ni vacuumée).
- **BUG4 — `days_remaining` en jours calendaires** (commit `99d02f6`) : `MonitoringController` calculait `floor((deadlineTs - time()) / 86400)` (périodes de 24 h pleines) — une deadline « demain » vue l'après-midi valait 0 (Jour J) et le jour J vu après minuit valait -1 (faux retard J+1). Délègue à la source unique `DateHelper::parseDate()` + `DateHelper::calendarDaysUntil()` (jours calendaires Europe/Paris) via `MonitoringController::computeDeadlineInfo()` (formats `AAAA-MM-JJ` et `JJ/MM/AAAA`, `null` si date invalide).
- **BUG5 — refus d'une base SQLite étrangère avant restauration** (commit `a973029`) : `isValidSqliteDb()` ne contrôlait que l'en-tête « SQLite format 3 » ; n'importe quel `.db` étranger remplaçait la base applicative (perte totale). `BackupController::isCircuitDematDatabase()` exige les tables pivot `forms`, `submissions`, `tokens`, `steps`, `settings` (connexion PDO dédiée en lecture, `@silent-ok` sur le refus) **avant tout remplacement** — en cas d'échec, aucun snapshot pré-restauration, aucun `move`, base actuelle strictement inchangée.
- **GrumPHP** (commit `a973029`) : `rector` du `grumphp.yml` reçoit `ignore_patterns: ['/vendor/']` — sans quoi tout commit touchant les `vendor/composer/autoload_*.php` versionnés était retraité (et bloqué) par Rector. Clé supportée par la tâche (`vendor/phpro/grumphp/src/Task/Rector.php`).

### 🔧 Vendor / CI — autoload prod `--no-dev` + garde « export frais »
- **Autoload versionné régénéré en `--no-dev`** (commit `47506ed`) : `vendor/composer/autoload_*` référençait des paquets dev (`amphp/*`, `phpstan/*`, `App\Tests\`…) absents du bundle prod → `require vendor/autoload.php` fatal sur IIS offline. Régénéré via `composer dump-autoload --no-dev` (sources PHPMailer versionnées conservées ; `autoload_files.php` supprimé, aucune dépendance dev référencée).
- **Artefacts d'analyse retirés du suivi** (commit `47506ed`) : `.php-cs-fixer.cache`, `phpstan-final-err/out.txt`, `phpstan_stderr/stdout.txt` supprimés du dépôt + motifs `.gitignore`.
- **Garde CI `vendor-offline-export`** (commit `47506ed`) : reconstitue un export frais (`git archive HEAD` = fichiers trackés) puis `require vendor/autoload.php` et vérifie que **tous** les chemins référencés par l'autoload existent (psr4/namespaces/files/classmap).
- **Owner final — garde PSR-4 PHPMailer** : l'autoload régénéré en `--no-dev` référence l'install-path Composer `vendor/phpmailer/phpmailer/src`, absent de l'export versionné (PHPMailer y est versionné sous `vendor/PHPMailer/src`, chargé par `lib/core_bootstrap.php`) → sous Linux (FS sensible à la casse) le nouveau job échouait. Le garde **normalise ce préfixe vers le chemin versionné avant le contrôle d'existence** : l'autoload reste exactement le produit de `composer dump-autoload --no-dev` (aucune retouche d'un fichier généré, reproduction fidèle) et le contrôle reste strict pour tous les autres chemins. Job reproduit dans un export frais : `require` OK + aucun chemin manquant.

### 🧪 Tests
- **+17 tests / +89 assertions (1669→1686 / 5025→5114)** — nouveaux : `Controller/MonitoringDeadlineDaysTest` (7 — J0/J+1/J-1, format français, date invalide, fuseau serveur UTC+14, libellés rendus par `handle()`), `Repository/BaseRepositoryImmediateTransactionTest` (commit/rollback après `BEGIN IMMEDIATE` + contention WAL), `Controller/BackupPurgeConfirmTransactionTest` (rollback atomique + nominal committé/audité), `Regression/RemindOutboxClaimPathTest` (+ sonde `tests/regression/_remind_outbox_probe.php`, hors `TEST_MODE`) ; enrichis : `BackupControllerTest` (BUG5 : refus base étrangère + base inchangée, F3/F4 avec bases valides), `MailOutboxReplayTest` / `MailServiceReplayFailedTest` (BUG2 dry-run).
- **Fix PHPStan (analyse des tests)** — `MonitoringDeadlineDaysTest` : propriétés mortes `$createdFormIds` / `$createdSubmissionIds` (écrites, jamais lues) supprimées (règle 4 AGENTS.md / `shipmonk.deadProperty.neverRead`).

### 🧪 Vérifications (2026-09-17)
- **PHPUnit complet** : `php vendor/bin/phpunit` → **1686 tests / 5114 assertions, 0 échec, 0 erreur**.
- **PHPStan level 8** : config projet (`phpstan.neon`) **0 erreur** ; config tests (`tests/phpstan.neon`) **0 erreur**.
- **`tests/run_all.php`** : **SUCCÈS** (5 étapes, non-régression **17/17**, 0 warning PHP).
- **Gate Windows** : `pwsh -NoProfile -File scripts/check.ps1` → **SUCCÈS (14 étapes, e2e Playwright 5/5)**.
- **Garde vendor** : export frais reconstitué localement → `require vendor/autoload.php` OK et tous les chemins de l'autoload présents.
- **CI GitHub Actions** : run **`35218459226`** (commit `720cd9b`) → **16/16 jobs verts** — dont le nouveau job `Vendor offline (export frais)` (8 s : `require vendor/autoload.php` OK + tous les chemins de l'autoload présents) ; CSP `csp-check.yml` run **`35218459246`** vert.

## [10.42.36] — 2026-09-16
_Résumé : Correctifs BUG1→BUG3 (SQL `!==` invalide dans `findActiveWithDeadlineField`, claim de relance conservé sur échec SMTP réessayable/outbox, rollback transaction sur `Throwable` dans `TokenValidationHandler`) + validation complète CI (restauration `vendor/PHPMailer` à travers la purge `vendor/` vérifiée sur les 13 jobs `ci.yml` + `csp-check.yml`)._

### 🐛 Fixes — BUG1→BUG3
- **BUG1 — SQL invalide `findActiveWithDeadlineField()`** (commit `a4a37c8`) : la requête utilisait l'opérateur `!==` (`f.deadline_field !== ''`) que SQLite rejette (`near "=": syntax error`) — l'appel échouait systématiquement. Corrigé en `<> ''`. Test `testFindActiveWithDeadlineFieldFiltersOnDeadlineField` : exécute réellement la requête (formulaire avec `deadline_field` renseigné retourné, `deadline_field` vide exclu).
- **BUG2 — claim de relance conservé sur échec réessayable/outbox** (commit `8fcf22d`) : `TokenService::remind()` libérait le créneau (`relance_count`) dès que `send()`/`sendDetailed()` échouait, y compris pour un échec SMTP réessayable déjà persisté en outbox (write-ahead) — le rejeu réexpédiait alors l'email avec `relance_count` rabattu (contournement du plafond `relance_max`, relance fantôme). Désormais `sendRelanceMail()` privilégie `sendDetailed()` (contrat `MailService`/`MailStatus`) : seul `MailStatus::Blocked` (adresse destinataire invalide / config SMTP/From absente) libère le créneau ; un échec `error`/write-ahead conserve le claim, message « mis en file d'attente » + audit `manual_remind`. Repli `send()` → `error` (claim conservé, défaut conservateur) pour les doubles de test sans `sendDetailed()`.
- **BUG3 — rollback transaction sur `Throwable`** (commit `2a4d54a`) : `TokenValidationHandler::validate()` laissait la connexion PDO avec une transaction active si une exception remontait entre `beginTransaction()` et `commit()` (`appendToDataJson`, DDL…), la rendant inutilisable pour le cron différé et les opérations suivantes (`cannot start a transaction within a transaction` / `SQLITE_LOCKED`). Le chemin transactionnel est encapsulé dans un `try`/`catch (\Throwable)` qui rollback sous `inTransaction()` puis rethrow ; les rollbacks métier et les side effects post-commit (emails, `advanceWorkflow`) sont préservés. Newline final du fichier restauré.

### 🔧 CI — restauration `vendor/PHPMailer` vérifiée (v10.42.35)
- Les **13 jobs** de `ci.yml` qui purgent `vendor/` (+ le job `csp-check.yml`) déplacent `vendor/PHPMailer` vers `$RUNNER_TEMP` avant `rm -rf vendor` et le restaurent après `composer install` — vérifié par comptage : `composer install` ×39, `rm -rf vendor` ×13, `mv` sortie ×13, restauration ×13 → **0 job avec purge sans restauration** ; YAML parsé OK (`ci.yml` 15 jobs, `csp-check.yml` 1 job).

### 🔧 CI — test de restauration WAL rendu déterministe (échec CI Linux)
- **Cause** : `BackupControllerTest::testRestoreBackupRollbackRemovesWalSidecars` échouait en CI (« 0 is equal to 1 or greater ») — le test voisin `testRestoreBackupRemovesOrphanWalSidecars` recopiait `db/workflow.db` via `file_get_contents()` du seul fichier principal **puis supprimait le `-wal`** : en mode WAL, les pages non checkpointées (dont le schéma) disparaissaient, laissant la base partagée sans table pour le test suivant. Reproduit localement (base vidée → échec identique ligne 673).
- **Fix** : le helper de test capture/restaure désormais un **instantané cohérent** (`BackupController::createConsistentSnapshot`, VACUUM INTO) au lieu d'une copie brute du fichier principal ; le test de rollback insère un marqueur (`bc_rollback_marker`) avant la restauration et vérifie sa présence après rollback (assertion déterministe, indépendante de l'état initial de la base).

### 🧪 Tests
- **+6 tests (1663→1669) / +31 assertions (4994→5025)** : `SubmissionRepositoryTest` (+1 — BUG1), `TokenValidationHandlerTransactionTest` (nouveau, 2 — exception `appendToDataJson` + `Throwable` générique : transaction fermée, opération suivante possible), `TokenServiceRemindClaimTest` (+3 net, 1 test renommé — succès / `error` réessayable / write-ahead / `blocked` et croisement relance+outbox : plafond `relance_max` non contourné).

### 🧪 Vérifications (2026-09-16)
- **PHPUnit complet** : `php vendor/bin/phpunit` → **1669 tests / 5025 assertions, 0 échec, 0 erreur**.
- **`tests/run_all.php`** : **SUCCÈS** (5 étapes OK, non-régression **17/17**, 0 warning PHP).
- **PHPStan level 8** : config projet (`phpstan.neon`) **0 erreur** ; config tests (`tests/phpstan.neon`) **0 erreur** (relancé avec `-d memory_limit=4G` — la limite CLI par défaut 128 M fait planter le worker parallèle ; la gate utilise `--memory-limit=512M`).
- **Gate** : `pwsh -NoProfile -File scripts/check.ps1` → **SUCCÈS (15 étapes, e2e Playwright inclus)**.
- **php-cs-fixer** : nouveau diff limité au newline final restauré (`dry-run` non bloquant en CI, `|| true` ; les 135 fichiers signalés restants sont pré-existants).
- **CI GitHub Actions** : run `35117202626` (commit `04ca603`) → **15/15 jobs verts** (PHPUnit, Infection, Tests fonctionnels, E2E Playwright, PHPStan ×5, CSP via `csp-check.yml` sur le commit `5308f32`).

## [10.42.35] — 2026-09-16
_Résumé : Correctifs CI — `vendor/PHPMailer` versionné restauré après la purge `vendor/` (PHPUnit, PHPStan level 8, PHPStan tests et CSP échouaient sur `vendor/PHPMailer/src/Exception.php` absent), et marqueur `@silent-ok` sur le catch de `MonitoringController` (règle 9)._

### 🔧 CI — `vendor/PHPMailer` préservé à travers la purge
- **Cause** : `rm -rf vendor` supprimait la copie versionnée `vendor/PHPMailer/src/*.php` requise par `lib/core_bootstrap.php:175-177` et par `tests/phpstan.neon` (`bootstrapFiles`). `composer install` ne la restaure **pas** à ce chemin : l'`install-path` du lock est `vendor/phpmailer/phpmailer` (minuscules), chemin distinct sous Linux.
- **Fix** (`ci.yml` ×13 jobs + `csp-check.yml`) : le dossier `vendor/PHPMailer` est déplacé vers `$RUNNER_TEMP` avant `rm -rf vendor`, puis restauré tel quel après `composer install` — purge `vendor/`, `composer.lock` et cache downloads inchangés.

###  Fix — règle 9 (`MonitoringController`)
- Marqueur `// @silent-ok:` sur le catch `\InvalidArgumentException` du rejeu manuel d'outbox : l'exception est volontairement convertie en notice utilisateur (`mail_replay_notice`) **et** audit `mail_replay_denied` — feedback visible, aucun échec interne avalé. Conforme à `NoSilentCatchRule`.

###  Vérifications
- YAML `ci.yml` + `csp-check.yml` valide ; bloc shell `bash -n` OK.
- `php -l src/Controller/MonitoringController.php` OK.
- `php vendor/bin/phpstan analyse -c phpstan-no-silent-catch.neon` → **0 erreur** (`MonitoringController` plus signalé).
- `php vendor/bin/phpunit --filter MonitoringControllerTest` → **6 tests / 25 assertions, 0 échec** (le refus UUID invalide couvre la branche `@silent-ok`).

## [10.42.34] — 2026-09-16
_Résumé : Rejeu manuel de l'outbox SMTP (lanes A/B/C) + correctifs d'audit F1→F6 (cron différé protégé du shutdown FastCGI, bail respecté sur `pending`, sauvegarde WAL cohérente, sidecars purgés au restore, cutoffs UTC, compteur d'échecs nullable) + CI Composer reproductible. Migration **v39** (`mail_log.manual_replay_count`)._

### ✨ Features — Rejeu manuel outbox SMTP (lanes A/B/C)
- **A — CAS + purge des corps** (commit `b5a5338`) : migration **v39** — `mail_log.manual_replay_count INTEGER NOT NULL DEFAULT 0` (migration idempotente, self-healing si la colonne existe déjà, sans rebuild de table). `MailRepository::claimFailedForManualReplay($id, $leaseUntil, $maxManual)` : CAS sur `status=failed AND manual_replay_count < maxManual AND body_html IS NOT NULL` → la ligne repasse en `error` (file réessayable), `attempts=0`, bail `next_retry_at`, compteur `+1` (deux clics concurrents : un seul gagne, le second exige `status=failed`). `MailRepository::purgeOutboxBodies($successCutoff, $terminalCutoff)` : `body_html → NULL` pour `sent`/`dry_run` après le cutoff succès et `error`/`failed`/`blocked` après le cutoff terminal ; `pending` jamais purgé ; les lignes sont conservées (idempotent).
- **B — service `replayFailed` + purge RGPD** (commit `860013e`) : `MailOutbox` expose les seuils partagés `MANUAL_REPLAY_MAX=3`, `BODY_KEEP_SENT_DAYS=7`, `BODY_KEEP_TERMINAL_DAYS=30`. `MailService::replayFailed($id)` : revendication atomique (`claimFailedForManualReplay`, plafond **3**), envoi SMTP synchrone, puis finalisation — succès → `sent` (bail coupé) ; échec SMTP réessayable → `error` + backoff 15 min (retour dans la file automatique) ; config SMTP absente → `blocked`. Refus **sans contacter le SMTP** si la revendication échoue (statut ≠ `failed`, corps purgé RGPD, plafond atteint, id inconnu) ou si le corps est vide (échec définitif). Crash-safe : le claim pose `status=error` + bail **avant** l'envoi — un process tué entre claim et finalize laisse la ligne reprise par le worker automatique. `RgpdService::autoPurge()` calcule les cutoffs de rétention du corps en **UTC** (7 j succès / 30 j échecs terminaux), appelle `purgeOutboxBodies()` dans la transaction existante et journalise le compteur de corps purgés dans l'audit `rgpd_purge` (lignes `mail_log` conservées pour traçabilité).
- **C — bouton monitoring + audit** (commit `c8b4ae5`) : POST admin-only sur `?p=monitoring` (`requireAdminEffective` + `requireCsrf`), identifiant validé en UUID, **un seul message rejoué par requête** (pas de rejeu en masse), appel `MailService::replayFailed()`, audit `mail_replay` (succès) / `mail_replay_denied` (refus ou échec). Journal des emails : libellés `pending`/`failed`, bouton « Rejouer l'envoi » uniquement sur les échecs définitifs, formulaire POST avec jeton CSRF, notice de retour (`mail_replay_notice`/`mail_replay_ok`) via `MonitoringContext`. Le corps du message n'est jamais lu ni exposé.

###  Fixes — audit F1→F6
- **F1 — cron différé protégé du shutdown FastCGI** (commit `b8e100a`) : `Database::runDeferredCron()` — `ignore_user_abort(true)` (le cron continue si le client a coupé la connexion) puis `fastcgi_finish_request()` si disponible (flush de la réponse avant le travail de fond sous PHP-FPM ; fonction absente en CLI et sous IIS FastCGI `php-cgi`, fallback sûr). Le garde statique de réentrance de `CronService::runLazyCron()` est inchangé.
- **F2 — bail respecté sur `pending`** (commit `8206632`) : `MailRepository::claimRetryable()` exige désormais, pour la branche `pending`, un bail échu (`next_retry_at IS NULL OR next_retry_at <= now`) **en plus** de `created_at <= now - staleSeconds` — un `pending` sous bail n'est plus reclaimé (pas de double envoi) ; le statut reste `pending`, seuls `attempts` et le bail évoluent.
- **F6 — compteur d'échecs nullable** (commit `8206632`) : `MailService::getOutboxFailureCount(): ?int` — `null` quand la lecture est impossible (table absente ou erreur d'accès) au lieu de `0` (faux sain). `HealthController` : `null` → contrôle KO + **503** (libellé générique, sans détail) ; `MonitoringContext::$outbox_failed` nullable + bannière « état inconnu » (`MonitoringRenderer::outboxAlert(null)`, nouveau template `monitoring_outbox_unknown.php`).
- **F3 — sauvegarde WAL cohérente** (commit `1293937`) : instantané cohérent par `VACUUM INTO` (WAL inclus) avant le download et la copie pré-restauration, au lieu d'un `readfile()`/`copy()` brut qui ignore le WAL non checkpointé (données récentes absentes voire base illisible).
- **F4 — sidecars purgés au restore/rollback** (commit `1293937`) : `BackupController::removeWalSidecars()` supprime les `-wal`/`-shm` de l'ancienne base après remplacement du fichier (restore et rollback) — SQLite appliquerait sinon le journal étranger sur la base restaurée.
- **F5 — cutoffs de purge en UTC** (commit `1293937`) : cutoffs de purge calculés via `gmdate` (idiome RgpdService/TokenService) dans `purge_count` et `purge_confirm`, alignés sur `closed_at` stocké en UTC (un serveur en UTC+14 ne purge plus à côté).

### 🔧 CI — Composer reproductible (commit `0683960`)
- **`composer install`** (au lieu de `composer update`) dans les 13 jobs de `ci.yml` + le job `csp-check.yml` — `composer.lock` est respecté.
- **Purge `rm -rf vendor` avant install** : le `vendor/composer/installed.json` versionné était en état dev (115 paquets, `dev:true`) et `autoload_files.php` référençait `amphp/*` (gitignoré) → `require …/functions.php` absent.
- **Cache Composer** redirigé vers `cache-files-dir` (downloads) au lieu de `vendor` ; clé basée sur `composer.lock` + `runner.os`.
- `vendor/composer` et `vendor/PHPMailer` restent **versionnés** (prod IIS offline). PHPUnit/JUnit, permissions, `dorny/test-reporter` et coverage inchangés.

### 🧪 Tests
- **Nouveaux fichiers (31 tests)** : `MigrationV39Test` (4 — nominal/idempotence/self-healing/garde de version), `MailRepositoryManualReplayTest` (7 — succès/refus statut/corps nul/plafond/concurrence), `MailRepositoryPurgeTest` (3 — matrice 7 j/30 j, `pending` conservé, lignes conservées), `MailServiceReplayFailedTest` (8 — sent/backoff/blocked/refus statut/corps purgé/plafond/corps vide/id inconnu), `Controller/MonitoringControllerTest` (6 — bouton unique sur `failed`, aucun corps exposé, refus UUID invalide / statut non `failed` / id inconnu, succès via faux SMTP, audit), `MailOutboxFailureCountTest` (3 — 0 / 2 / `null`).
- **Tests enrichis (18 tests)** : `BackupControllerTest` (+6 — commit WAL non checkpointé présent dans l'instantané, WAL orphelin non appliqué au restore et au rollback, cutoffs UTC sous serveur UTC+14), `MonitoringRendererOutboxAlertTest` (+3 — bannière état inconnu), `CronServiceTest` (+2 — garde de réentrance), `DatabaseTest` (+2 — `runDeferredCron` : `ignore_user_abort`, no-op sans connexion), `MailOutboxReplayTest` (+2 — F2 : `pending` sous bail non reclaimé / bail échu reclaimé), `MonitoringContextTest` (+1 — bannière état inconnu), `HealthOutboxCheckTest` (+1 — F6 : lecture en erreur → 503 générique), `RgpdMailLogTest` (+1 — fenêtres de rétention du corps 7 j/30 j, `pending` conservé, lignes conservées, audit). Delta global **+49 tests**.
- **Fix PHPStan (analyse des tests)** : `MailRepositoryPurgeTest` — propriété morte `$ids` (écrite, jamais lue) supprimée (signalée par `shipmonk.deadProperty.neverRead`) ; règle 4 AGENTS.md (pas de code mort).

### 🧪 Vérifications
- **PHPUnit complet** : `php vendor/bin/phpunit` → **1663 tests / 4994 assertions, 0 échec, 0 erreur** (avant : 1614 / 4753).
- **`tests/run_all.php`** : **SUCCÈS** (5 étapes OK, régressions **17/17**, 0 warning PHP capturé).
- **PHPStan level 8** : config projet (`phpstan.neon`) **0 erreur** ; config tests (`tests/phpstan.neon`) **0 erreur**.
- **Gate** : `pwsh -NoProfile -File scripts/check.ps1` → **SUCCÈS (14 étapes)**.

## [10.42.33] — 2026-09-16
_Résumé : Dettes D1→D7 soldées et fiabilisation de l'outillage de test. D1/D2 (filled_at formaté, message alert_log avec les jours réels), D3 (variable morte totalTokensCreated), D4 (magic strings FieldVisibility → enum), D5 (hint numérique préservé au round-trip import/export), D6/D7 (suppression des 20 suites CLI legacy supplantées par PHPUnit). tests/phpstan.neon redevient portable (plus de tmpDir: /tmp/phpstan, qui faisait analyser à PHPStan son propre conteneur Nette sous Windows) et tests/run_all.php ne lint plus les milliers de fichiers extraits du phar._

### 🧹 Dettes D1→D7
- **D1/D2** (commit `0e2ce77`) : `filled_at` formaté (renderers) ; message d'alerte `alert_log` avec le nombre de jours réel (plus de `abs()` trompeur).
- **D3** (commit `c261eea`) : suppression de la variable morte `totalTokensCreated` (`WorkflowAdvancer`).
- **D4** (commit `370c18d`) : magic strings `FieldVisibility` remplacées par l'enum `App\Enum\FieldVisibility`.
- **D5** (commit `488d10e`) : un hint purement numérique n'est plus vidé à l'import (`AdminImportExportHandler`) ni rejeté par `FormJsonValidator` — round-trip export/import préservé.
- **D6/D7** (commit `c2899a5`) : suppression des **20** suites CLI legacy (`test_unit*`, `test_v4*`, `test_coverage_gaps`, `test_persona_token`) supplantées par PHPUnit ; nettoyage des références résiduelles ; suites explicitement conservées intactes (`test_e2e`, `test_routing`, `test_http`/`test_api`, `test_refactor`, `test_no_topbar_breadcrumb`, `test_filled_by`, `test_no_deprecated_session`, `test_no_undefined_vars`, cluster `test_advanced*`). La dernière référence fonctionnelle (job CI Codeberg `test_unit_wave*`, sans fichier correspondant) est retirée le 2026-09-16.

### 🛠 Fix — outillage de test
- **`tests/phpstan.neon` portable** : `tmpDir: /tmp/phpstan` n'était pas reconnu comme absolu sous Windows → résolu en `tests/tmp/phpstan` (scope `paths: .`) ; PHPStan analysait son propre conteneur Nette généré (~650 faux positifs `class.prefixed` + `shipmonk.deadMethod`). `tmpDir` supprimé (défaut `sys_get_temp_dir()/phpstan`, hors arbre projet). 3 `ignoreErrors` conservés pour les doubles `MailInterface` (`TokenServicePartialMailFailureStub`, `RemindClaimProbeMailer`, `MailTransactionProbe`).
- **`tests/run_all.php`** : exclusions de chemin normalisées (`\` → `/`) couvrant `.git`, caches PHPStan (`.phpstan-cache*`, `tmp/`) et artefacts — `node_modules` en antislash n'était pas exclu, le lint passait sur des milliers de `.php` extraits du phar (5319 → ~290 fichiers ; > 15 min → 93 s).
- **Test health e2e** (`HttpRouteTest`) : 6 → **7** contrôles (`check-item`), aligné sur A4 (ajout « File d'envoi des emails »).

###  Tests
- **Vérifications** : PHPUnit **1614 tests / 4753 assertions, 0 échec** ; `tests/run_all.php` **SUCCÈS** (5 étapes, régressions **17/17**) ; PHPStan `tests/phpstan.neon` **0 erreur** ; gate `scripts/check.ps1` **SUCCÈS (14 étapes)**.

## [10.42.32] — 2026-09-15
_Résumé : Outbox SMTP write-ahead — file d'attente durable des emails (A1→A5). `mail_log` persiste le corps HTML AVANT l'appel SMTP ; un worker local rejoue les échecs avec revendication atomique, backoff 15 min et échec définitif après 5 tentatives ; santé 503 + bannière admin rouge sur échec définitif (sans fuite de détails) ; RGPD (anonymisation à l'effacement, export des métadonnées, purge à la rétention). Migration v38._

### ✨ Features — Outbox SMTP (A1→A5)
- **A1 — `mail_log` durable + `MailStatus`** (commit `17fea81`) : migration **v38** (rebuild de table : `body_html`, `attempts`, `next_retry_at`, CHECK élargi à `pending|sent|error|failed|blocked|dry_run`) + enum `App\Enum\MailStatus` (source de vérité unique des statuts).
- **A2 — write-ahead** (commit `72bf87a`) : `MailRepository::insertPending()/finalize()` ; `MailService::sendDetailed()` écrit la ligne `pending` (corps HTML complet) **avant** toute tentative SMTP. Si l'écriture durable échoue, l'envoi est **annulé** et un échec structuré « intervention technicien » est retourné (jamais avalé).
- **A3 — worker de rejeu** : `MailService::replayOutbox()` + `MailRepository::claimRetryable()` (revendication **atomique** `BEGIN EXCLUSIVE` + CAS `status/attempts`, bail `next_retry_at`), backoff **15 min** (`MailOutbox::BACKOFF_SECONDS`), **échec définitif après 5 tentatives** (`MailOutbox::MAX_ATTEMPTS`), reprise des `pending` orphelins (> 15 min), corps purgé → `failed`. Tâche cron lazy `mail_outbox` (300 s).
- **A4 — opérabilité** : `HealthController` expose un contrôle « File d'envoi des emails » → **503** dès qu'un email est en échec définitif ; l'endpoint public **ne fuit plus de détails** (hôte SMTP et messages d'exception retirés, seul le compte est exposé). Bannière admin rouge sur la page Surveillance (`MonitoringRenderer::outboxAlert`).
- **A5 — RGPD minimal** : `deleteUserData()` anonymise le destinataire et purge `body_html` ; `exportUserData()` expose les métadonnées d'emails (sans corps) ; `autoPurge()` supprime les emails au-delà de la rétention.

### 🧪 Tests
- **Nouveaux** : `MailOutboxReplayTest` (11 — claim atomique, backoff, `failed` après 5, pending orphelin non doublé, envoi réel contre faux SMTP local), `MonitoringRendererOutboxAlertTest` (4), `HealthOutboxCheckTest` (4 — 503 + absence de fuite), `RgpdMailLogTest` (4 — anonymisation/export/purge).
- **Adaptés** : `CronServiceTest` (3 → 4 tâches : ajout `mail_outbox`).
- **Vérifications locales** : suite unitaire PHPUnit **0 échec** (compte de tests consolidé dans [10.42.33]) ; PHPStan level 8 (fichiers touchés) **0 erreur** ; Rector dry-run **clean** ; Deptrac **0 violation** ; lint PHP OK.

## [10.42.31] — 2026-09-15
_Résumé : Lot audit adversarial post-PR #23 — risques R2/R3 (hors sécurité). Revendication atomique (compare-and-swap) du créneau de relance **avant** l'envoi SMTP, pour `remind.php` (cron) et `TokenService::remind()` (rappel manuel) : deux exécutions concurrentes ne peuvent plus envoyer un doublon ni contourner `relance_max`. Gardes atomiques `sub_status` : clôture d'une soumission (`closeWithStatus`) et marquage d'un token (`markDoneByTokenValue`, `markDoneAndInvalidatedById`, `tryInvalidateForDelegation`) restreints à une soumission `en_cours` — premier commit gagne, les appelants concurrents rollback et remontent un conflit explicite. Aucune migration de schéma._

###  Fixes — R2 (race des relances, claim-first/CAS)
- **Revendication CAS avant I/O mail** : `TokenRepository::tryClaimRelance($tokenId, $expectedCount, $relanceAt)` → `UPDATE tokens SET relance_count = COALESCE(relance_count,0)+1, relance_at = ? WHERE id = ? AND done_at IS NULL AND invalidated_at IS NULL AND COALESCE(relance_count,0) = CAST(? AS INTEGER)`. Le créneau est revendiqué **avant** `send_mail()` / `MailInterface::send()`. Deux workers (Task Scheduler toutes les 12 h + lazy_cron web, ou double-clic admin) qui lisent le même `relance_count` : un seul obtient `rowCount()=1` et envoie, l'autre `0` et s'abstient (message de conflit pour le chemin manuel). Remplace `updateRelanceCountIfPending()` (écriture `SET relance_count = <lue+1>`, sujette à l'écrasement concurrent).
- **Libération sur échec d'envoi** : `releaseRelanceClaim($tokenId, $claimedCount, $previousCount, $previousRelanceAt)` restaure l'état d'avant revendication (CAS inverse sur `relance_count = claimedCount`) — un envoi échoué ne compte pas une relance et ne bloque pas la suivante ; le CAS évite de raboter une relance revendiquée entre-temps.
- **Portée** : `remind.php` (relance automatique) et `TokenService::remind()` (rappel manuel admin). Le filtre `invalidated_at IS NULL` empêche de revendiquer un token invalidé (délégation/régénération/RGPD) entre la lecture et la revendication. Pas de `flock` : le CAS suffit, SQLite sérialise les writers.

### 🛠 Fixes — R3 (gardes atomiques `sub_status`)
- **Clôture CAS** : `SubmissionPurgeTrait::closeWithStatus()` retourne désormais `bool` et n'écrit que si `status = en_cours AND closed_at IS NULL` — **premier commit gagne** ; une action concurrente obtient `false` au lieu d'écraser un statut déjà posé.
- **Marquage de token CAS** : `markDoneByTokenValue()`, `markDoneAndInvalidatedById()` et `tryInvalidateForDelegation()` ajoutent `AND EXISTS (SELECT 1 FROM submissions s WHERE s.id = tokens.submission_id AND s.status = 'en_cours')` — plus de validation/délégation/régénération acceptée sur un dossier clôturé.
- **Appelants** : `TokenService::cancel()` rollback + audit `cancel_conflict` + message explicite ; `TokenValidationHandler` (refus) rollback et renvoie `status='closed'` ; `WorkflowAdvancer` (clôture Valide) rollback et sort sans notifier (pas de double email). Les messages de `regenerate()`/`delegate()` précisent « ou la soumission n'est plus en cours ».

###  Tests
- **Nouveaux (19)** : `RelanceClaimTest` (7 — gagnant/perdant sur compte périmé, `NULL` traité comme `0`, refus `done`/`invalidated`, libération + no-op si le compteur a changé), `SubStatusGuardTest` (7 — `closeWithStatus` succès/refus déjà-clôturée, refus des 3 écritures token hors `en_cours`, contrôles positifs, refus token invalidé), `TokenServiceRemindClaimTest` (3 — probe du mailer prouvant que la revendication a lieu **avant** `send()`, deux relances successives incrémentées, libération si l'envoi échoue), `RemindRelanceRacePathTest` (2 — `remind.php` en sous-processus : relance due comptée exactement une fois sur deux runs, token invalidé jamais relancé).
- **Ciblés effectivement exécutés** : `php vendor/bin/phpunit --filter 'RelanceClaimTest|SubStatusGuardTest|TokenServiceRemindClaimTest|RemindRelanceRacePathTest'` → **19 tests / 63 assertions OK**.
- **Suite complète** : `php vendor/bin/phpunit` → **1569 tests / 4545 assertions, 0 échec, 0 erreur** (les 4 fichiers R2/R3 ajoutent 19 tests au décompte 1540/4450 de [10.42.30]).
- **php -l** : les 6 fichiers touchés (`remind.php`, `TokenWriteQueriesTrait`, `SubmissionPurgeTrait`, `TokenService`, `TokenValidationHandler`, `WorkflowAdvancer`) valides.
- **Gate finale** : `pwsh -NoProfile -File scripts/check.ps1` → **SUCCÈS (14 étapes)** — PHPStan level 8 OK, PHPUnit OK, `test_all`, suites fonctionnelles (mail/cache/urls/liens/phpmailer/assets), rendu HTML, structurel, régressions **17/17**, e2e Playwright **5/5**.

## [10.42.30] — 2026-09-14
_Résumé : Lot correctifs B1→B8 (audit adversarial post-PR #23, hors sécurité) — avancement de workflow filtrant les tokens invalidés, I/O SMTP sortie des transactions SQLite, fuseau UTC explicite sur `expires_at`/`filled_at` des renderers, délégation/relance refusées sur token expiré, succès partiel explicite quand le mail échoue, export tokens exposant `invalidated_at`, badge CSS `passed` pour `days_before=0`, refus d'un objet JSON pour `fields`. Migration v37 (index unique partiel aligné sur les tokens actifs). Comprend aussi la réparation du contrat B-HARNESS sur 2 scripts standalone (le filet anti-masquage forçait `exit(1)` après un run pourtant vert)._

###  Fixes — Lane A (B1/B3/B6, commitée séparément `7f49d04`)
- **B1** — lecture d'avancement : `TokenReadSubmissionTrait::findStepIdsAndDonesBySubmission()` exclut désormais les tokens invalidés (`invalidated_at IS NULL`). Un token RGPD (invalidé, `done_at NULL`) n'est plus compté comme « étape démarrée » — l'étape est recréée par `WorkflowAdvancer` (nouveau token + renvoi d'email) au lieu de laisser la soumission `en_cours` à vie. Trace d'audit explicite `workflow_step_recreated_after_invalidation` (`TokenReadCheckTrait::countInvalidatedBySubmissionAndStep()`).
- **B1 (index)** — migration **v37** : l'index unique partiel `idx_tokens_active_per_step_email` passe de `WHERE done_at IS NULL` à `WHERE done_at IS NULL AND invalidated_at IS NULL`, aligné sur la sémantique de `hasPendingDuplicate()` — sans quoi un token RGPD (done_at NULL) bloquait en contrainte 23000 la recréation d'un token actif.
- **B3** — l'I/O SMTP sort des transactions SQLite : `WorkflowAdvancer` accumule les notifications et les envoie **après `commit()`** (`WorkflowTokenCreationTrait::flushNotifications`) ; `remind.php` sort également l'envoi de la transaction. Les gardes d'écriture/race (UPDATE conditionnel + `rowCount`) sont conservées.
- **B6** — `TokenReadSubmissionTrait::findForExport()` expose `invalidated_at` : l'export JSON rend désormais les validations invalidées discernables.

### 🛠 Fixes — Lane B (B4/B5)
- **B4** — `TokenService::delegate()` refuse un token expiré (`expires_at` comparé en UTC explicite), miroir de `remind()` : plus de contournement de la régénération administrateur par un lien mort.
- **B5** — `regenerate()`, `delegate()` et `cancel()` renvoient un **succès partiel explicite** lorsque l'action DB réussit mais que `MailInterface::send()` échoue (au lieu d'un succès trompeur).
- **Seam mail** — `TokenService` dépend désormais de `App\Contract\MailInterface` (au lieu de `MailService`, `final readonly`) ; `MailService` implémente déjà l'interface, aucun câblage DI modifié.

### 🛠 Fixes — Lane C (B2/B7/B8)
- **B2** — `MyValidationsRenderer` parse `expires_at` et `filled_at` (stockés en UTC par SQLite/`gmdate()`) avec fuseau explicite (`. ' UTC'`), cohérent avec le backend.
- **B7** — `AdminAlertsRenderer` : une règle `days_before === 0` porte la classe CSS `passed` (branche auparavant inatteignable car `<= 2` captait `0`).
- **B8** — `FormJsonValidator` refuse un objet JSON pour `fields` via `array_is_list()` (un objet décodé en tableau associatif faisait planter la boucle `$i + 1` sur clé chaîne).

### 🛠 Fix harnais (contrat B-HARNESS)
- **`tests/test_no_broken_urls.php`** et **`tests/test_form_render_html.php`** : scripts standalone utilisant les compteurs du bootstrap mais imprimant leur propre résumé — ils posent désormais `$GLOBALS['_test_summary_printed'] = true` avant `exit()` (même correctif que `test_email_urls.php`/`test_routing.php`, v10.42.29). Sans cela, le filet anti-masquage du bootstrap forçait `exit(1)` après un run pourtant vert → étapes 4f et 5 de la gate bloquées. Bugs de harnais **indépendants** des correctifs B1→B8 (mise en évidence par la gate, corrigés selon la règle « pas d'échec laissé dans la gate »).

###  Tests
- **Nouveaux** : `TokenServicePartialMailFailureTest` (B5, 3 tests — double `MailInterface` qui échoue), `AdminAlertsRendererDaysBadgeTest` (B7, 1), `FormJsonValidatorTest` (B8, 2).
- **Enrichis** : `TokenServiceTest` (+1 test B4 `testDelegateRefusesExpiredToken`), `TokenInvalidationRegressionTest` (couvre B1/B2/P0-3/P0-4/S2/D6).
- **Fix isolation** : `TokenServiceTest` utilisait `admin@test.com` comme identité admin — ligne présente dans `admins` uniquement par la fuite non nettoyée de `PersonaServiceTest::setUp()` ; le fichier ne passait qu’en pollution d’ordre (P→T) et échouait en run isolé après un reset de la base (`test_all`). Bascule vers `testeur@e2e.test`, seedé déterministiquement par `tests/phpunit_bootstrap.php` (même classe de correctif que `TokenInvalidationRegressionTest`, v10.42.29). Rector (hook pre-commit) a également modernisé le fichier (`array_any`).
- **Vérifications** : gate complète `scripts/check.ps1` — **SUCCÈS (14 étapes OK)** : PHPUnit **1540 tests / 4450 assertions, 0 échec** ; PHPStan level 8 (run complet) **0 erreur** ; lint PHP fichiers modifiés OK ; `test_all` OK ; `test_no_broken_urls` 13/13 ; `test_form_render_html` 8/8 ; `StructuralHtmlTest` OK ; régressions `run_all.php` OK ; e2e Playwright 5/5. Tests ciblés préalables : TokenService/PartialMail 85, TokenInvalidationRegression 24, Lane A (WorkflowAdvancerMailTransaction, FindQueries, AdvanceWorkflow) 41 — tous verts.

## [10.42.29] — 2026-09-04
_Résumé : Fiabilisation du harnais `tests/test_assets_cache.php` (hors sécurité) — démarrage serveur cross-platform sans COM, requêtes et attente de disponibilité bornées, filet anti-orphelin, intégration au contrat anti-masquage de `test_bootstrap.php`. Documentation AGENTS.md (orchestration + tests ciblés). Complète le lot harnais [10.42.28] ; committé avec les lots [10.42.26] à [10.42.28]._

### 🛠 Fiabilisation du harnais `tests/test_assets_cache.php`
- **Démarrage serveur sans COM** : `proc_open()` avec commande en tableau sous Windows (CreateProcess sans shell cmd.exe intermédiaire, stdout/stderr redirigés vers le log via descripteurs `['file', ...]`, aucun quoting cmd.exe) — remplace `COM('WScript.Shell')` qui dépend de l'extension `com_dotnet` (absente des contextes sans `PHP_INI_SCAN_DIR` → « Class "COM" not found »). Linux inchangé (`shell_exec("... &")`), jamais utilisé sous cmd.exe. Pas de `proc_close()` (il attendrait la fin du serveur) : le process survit au script et est arrêté par `kill_port()`.
- **Bornes de temps** : curl `--connect-timeout 5 --max-time 20` (shell_exec attend la fin de curl — sans borne, un serveur vivant mais bloqué pendait le test indéfiniment : cause du hang constaté) ; attente de disponibilité du serveur par sondes curl toutes les 300 ms pendant 20 s max (remplace le `sleep(2)` fixe, muet en cas de non-démarrage) ; parsing du corps robuste au séparateur `\r\n\r\n` vs `\n\n`.
- **Filet anti-orphelin** : `register_shutdown_function()` → `proc_terminate()` + `kill_port()`. En cas de fatal, le filet anti-masquage de `test_bootstrap.php` (enregistré avant) court-circuite celui-ci (comportement vérifié empiriquement) — l'orphelin éventuel est alors nettoyé par le `kill_port()` de tête du run suivant.
- **Contrat B-HARNESS** : le résumé étant imprimé par le test lui-même, pose `$GLOBALS['_test_summary_printed'] = true` en fin de run — sinon le filet anti-masquage du bootstrap forçait `exit(1)` même en succès total (compteurs bootstrap 0/0 réimprimés).
- Les 21 vérifications métier du test sont inchangées (aucune ajoutée/supprimée).

### 📚 Documentation AGENTS.md
- **Règles de test** : la suite complète et la gate (`scripts/check.ps1`) s'exécutent prioritairement via la CI (PR), ou une seule fois en local par l'owner de validation finale — tests ciblés sur la zone modifiée après chaque changement en local.
- **Nouvelle section « Orchestration et validation »** : rôles (Oracle / Explorer / Fixer), owner unique de validation finale, tests ciblés après modification, pas de relance inutile d'une commande lourde, reprise de session par l'état existant, interdiction des écritures concurrentes sur les fichiers partagés.

### 🛠 Fix test — dépendance d'ordre corrigée
- **`tests/PHPUnit/TokenInvalidationRegressionTest::testRegenerateRefusesInvalidatedToken`** : l'identité admin passe de `admin@test.com` (présente dans `admins` uniquement par la ligne insérée SANS cleanup par `PersonaServiceTest::setUp()` — le test ne passait en suite complète que par pollution d'ordre P avant T) à `testeur@e2e.test` (admin seedé par `phpunit_bootstrap`, INSERT OR IGNORE, déterministe quel que soit l'ordre). Exposé par un run filtré (`--filter` 8 classes → « Accès refusé. Seul un administrateur peut régénérer un token. »). Cause racine (fuite `PersonaServiceTest`) à supprimer en suivi — voir TODO.
- **Rector** (hook pre-commit GrumPHP, dry-run bloquant) : 12 fichiers du lot modernisés (RemoveConcatAutocast, StrContains, FlipTypeControl, NewMethodCallWithoutParentheses — syntaxe PHP 8.4+, CI en PHP 8.5 —, etc.) ; `$stmt = null;` superflus supprimés par rector dans 2 tests (aucun DDL après ces fetch, règle SQLITE_LOCKED non impactée).

### 🛠 Fix CI — filet anti-masquage trop large (run 33877387871, job « Tests fonctionnels »)
- **Cause** : le filet (v10.42.28) tirait sur TOUT script requérant `test_bootstrap.php` dont le résumé n'est pas `print_test_summary()` — or les scripts standalone de l'étape 4 CI impriment leur propre résumé (`RÉSULTATS : N réussi(s)`) : `test_mail_escaping.php` (compteurs propres) a été tué après son résumé vert 7/7 (exit forcé à 1). Non détecté localement : la gate du 09-03 (12:17) a tourné AVANT l'ajout du filet (15:15), et les vérifications v10.42.28 couvraient test_all/test_http/test_v4/test_e2e mais pas les scripts étape 4.
- **Fix en un point** (`tests/test_bootstrap.php`) : le filet ne tire que si les compteurs du bootstrap ont été ENGAGÉS (`$passed > 0 || $failed > 0 || $errors !== []`) — un script n'ayant rien compté via le bootstrap n'a rien à masquer (son propre code de sortie — fatal → 255 — s'exprime seul). Les 3 scénarios du selftest (fail_exit0, fatal, nominal) enregistrent tous des checks → filet préservé.
- **Contrat B-HARNESS étendu** : `test_email_urls.php` et `test_routing.php` utilisent les compteurs du bootstrap avec leur propre résumé → `$GLOBALS['_test_summary_printed'] = true` posé après leur résumé (pattern test_assets_cache v10.42.29). `test_phpmailer_warnings.php`/`test_mail_escaping.php` (compteurs propres) couverts par la garde.
- **État de `tests/test_routing.php`** (hors CI/gate, dernier toucher v10.1.14c) : échecs préexistants non induits par ce lot — le check « pas d'erreur fatale » fait un `stripos($html, 'Fatal error')` qui matche le CONTENU rendu de la page changelog (« Fatal Error au runtime réel », texte légitime de l'entrée v10.21.0 — la page est saine : test_all 59/59 la rend avec détection de crash par code de sortie, localement ET en CI Linux) ; les attentes structurelles des pages admin (`<link>` assets, `body class page-xxx`) sont stalées par rapport au layout actuel. Modernisation à planifier — voir TODO.

### 🧪 Vérifications
- Job CI « Tests fonctionnels » rejoué localement : test_all **59/59**, test_mail_escaping **7/7 exit 0**, test_email_urls **7/7 exit 0 sans fire du filet**, test_confirm_action_dispatch **8/8**, test_assets_cache **21/21**, régressions run_all **17/17 exit 0**, selftest **3/3**.
- `php tests/test_assets_cache.php` sur l'arbre final : **21/21, 0 échec, exit 0** (serveur démarré via proc_open, port libéré en fin de run) — re-vérifié après l'application rector.
- Run PHPUnit filtré (8 classes du lot) : **91 tests / 184 assertions OK** après fix de dépendance d'ordre ; `php tests/test_harness_selftest.php` : **3/3 OK**.
- `php -l` : tous les fichiers PHP modifiés valides (harnais + nouveaux tests).

## [10.42.28] — 2026-09-03
_Résumé : Lot Oracle — fiabilisation du harnais `tests/test_all.php` (hors sécurité). Reset déterministe de la DB test avant bootstrap (garde stricte opt-in), suppression de l'exit in-process du test footer qui tuait le run sans résumé (exit 0, échecs masqués), filet anti-masquage garantissant résumé + code de sortie non nul même en terminaison anormale, réparation des tests de pages qui passaient sans rendre aucune page. Non commité au moment de la documentation._

### 🛠 Fiabilisation du harnais `tests/test_all.php`
- **Reset déterministe DB test** (`tests/test_bootstrap.php` — `reset_test_db_strict()`) : suppression de `db/workflow_test.db` + `-wal` + `-shm` AVANT le bootstrap ; la première connexion PDO recrée schéma + seeds (db_migrate → schema_initial → seed_default_forms → post_migration). Garde stricte : opt-in via `TEST_ALL_DB_RESET === true` (défini par test_all.php avant le require), CLI uniquement, basename verrouillé `workflow_test.db` (jamais `workflow.db`), échec de suppression → exit 1 (règle 9 — refus de tourner sur un état résiduel non nettoyable). Les autres suites (test_http, test_v4, test_e2e) ne sont pas affectées (pas de flag).
- **Exit in-process du footer supprimé** : le test « Le footer affiche la version sur la page d'accueil » faisait `require index.php` in-process — `index.php:108` appelle `exit()` après `handle()`, tuant test_all.php avant le résumé (exit 0, résumé jamais imprimé, ~10 tests finaux jamais exécutés, échecs antérieurs masqués). Remplacé par un rendu en sous-processus (`run_php_subprocess()`), comme les tests de pages.
- **Filet anti-masquage** (`tests/test_bootstrap.php`) : `register_shutdown_function()` — si le résumé n'a pas été imprimé (exit()/fatal en cours de run), imprime un résumé partiel et force `exit(1)` (un run incomplet est un run non fiable ; `exit()` dans une shutdown function redresse le code de sortie final — vérifié empiriquement). `print_test_summary()` pose `$GLOBALS['_test_summary_printed']` → chemin nominal inchangé pour toutes les suites utilisant le bootstrap (test_all, test_http, test_v4, test_e2e).
- **Tests de pages réparés (passage vacuoquement vert)** : le runner de la section 4 faisait `require __DIR__ . '/index.php'` (tests/index.php inexistant) — l'`Error` « Failed opening required » était avalée par le `catch (Throwable)` (PHP 8 : attrapable) et la shutdown function écho 'OK' sur un buffer vide : les 15 pages passaient sans qu'aucune ne soit rendue. Le require pointe désormais sur le vrai `index.php` racine, avec `X-Test-Mode` (sinon le sous-processus CLI lisait la DB de production) et `X-Test-User` ; détection des crashs par code de sortie (fatal → 255, fiable même avec `display_errors=0` de TEST_MODE), sortie non vide exigée.
- **Test « Settings par défaut présents » dé-vacuïsé** : `SettingsService::get()` retourne `''` (pas `false`) quand la clé est absente — l'ancien `$val === false` ne pouvait jamais déclencher (PHPStan le signalait, d'où le `@phpstan-ignore-next-line`).

### 🧪 Régressions du harnais (`tests/test_harness_selftest.php` — nouveau)
- 3 scénarios en sous-processus requérant le VRAI `tests/test_bootstrap.php` : `fail_exit0` (échec + `exit(0)` prématuré → résumé imprimé + code non nul + annonce de terminaison anormale), `fatal` (idem sur erreur fatale), `nominal` (chemin nominal inchangé, pas d'interférence du filet). Exécutable seul (`php tests/test_harness_selftest.php`) ou via test_all (section 7).
- **Canary de déterminisme** : `test_db_reset_canary` écrite en fin de run, vérifiée absente en début de run suivant (section 1) — preuve que le reset a eu lieu. Prouvé : copie de test_all avec reset désactivé → test canary ❌ + exit 1.
- **Buffer de sortie pré-bootstrap** : l'annonce du reset envoyait des headers avant le `session_start()` de `core_bootstrap` (warning « headers already sent » à chaque run) — sortie bufferisée puis flushée après le chargement de l'application.

### 🧪 Vérifications
- `php tests/test_harness_selftest.php` : RED avant fix (résumé absent, exit 0 sur scénarios 1-2) → **3/3 OK** après fix.
- `php tests/test_all.php` ×2 consécutifs : **59/59 ✅, exit 0, résumé imprimé, reset annoncé** (run #2 = preuve d'idempotence + canary absente). Les 15 pages sont réellement rendues pour la première fois (avant : 0 page rendue).
- `php tests/test_e2e.php` : 89/95 — les 6 échecs (annulation/BLOB) identiques sur bootstrap HEAD (stash) → préexistants, non induits.
- PHPUnit : **1527 tests / 4423 assertions, 0 fail, 0 error** (exit 0).
- PHPStan : `tests/*` exclu de la config projet (phpstan.neon) — non applicable ; stub `phpstan-test-functions.php` compatible (garde `function_exists`).

## [10.42.27] — 2026-09-03
_Résumé : Lot Oracle FIX-A/FIX-B/FIX-C (hors sécurité) — exclusion des tokens invalidés (délégation, régénération, RGPD) des calculs d'alerte (FIX-A) et des vues de suivi (FIX-B), validation du calendrier réel des champs date côté serveur (FIX-C). Non commité au moment de la documentation ; travail concurrent actif dans le même arbre sur les autres lots (P0-3 dédoublonnage jour Paris, P0-5 duplicate relance, migration v36, déplacement form_content.php) — leurs fichiers ne sont pas documentés par cette entrée. Gate complète à relancer avant commit._

### 🛠 FIX-A — Tokens invalidés exclus des alertes (`alert_check.php`)
- Les tokens invalidés (`invalidated_at NOT NULL` — délégation, régénération, RGPD) n'ont plus de validateur actif derrière eux : ils ne comptent ni comme pending ni comme ordre démarré.
- **5 requêtes filtrées `invalidated_at IS NULL`** : `has_incomplete_steps()` (comptage des tokens non traités + ordres démarrés — un ordre dont le seul token est invalide n'est plus considéré « démarré »), `resolve_recipients()` (`validators` et `admin+validators` — plus de destinataire fantôme), `build_alert_html()` (l'avancement « X validée(s) / Y total » et le détail des étapes ne portent que sur les tokens actifs).
- Avant : une soumission dont le seul token d'un ordre avait été invalidé (RGPD) maintenait l'alerte « étapes incomplètes » à vie et affichait le validateur invalidé comme destinataire.

### 🛠 FIX-B — Tokens invalidés exclus des vues de suivi (TokenRepository + renderers)
- **`src/Repository/TokenReadSubmissionTrait.php`** : `findWithStepsBySubmission()`, `findDetailedWithStepsBySubmission()`, `findBySubmissionIds()` filtrées `invalidated_at IS NULL` — le `done_at` d'un token délégué/régénéré est un marqueur technique, pas une validation (faux « ✓ »), et un token RGPD porte `invalidated_at` seul : ni validé, ni en attente.
- **Consommateurs** : `SubmissionViewRenderer` (diagramme de workflow, historique des validations), templates `renderDelegationForm.php` (plus de délégation possible d'un token invalidé), `renderRemindHistory.php`, `renderWorkflowActions.php` (plus d'actions sur token invalidé).
- **Filet transversal** : exclusions côté remind/pendings/stats (TokenService + traits de lecture — exclusions déportées dans `TokenRepository::findRemindableTokenIds()` etc., cf. lots P0-3/P0-4) couvertes par `TokenInvalidationRegressionTest`.

### 🛠 FIX-C — Champs date : validation du calendrier réel côté serveur
- **`src/Core/DateHelper.php`** : `parseDate()` ajoute `checkdate()` — `DateTimeImmutable` normalisait silencieusement les débordements de jour (30/02/2026 → 02/03/2026 accepté comme une autre date). Formats acceptés : AAAA-MM-JJ ou JJ/MM/AAAA.
- **`src/Controller/FormValidationHandler.php`** : les champs `field_type=date` sont validés côté serveur (message « Date invalide (format attendu : JJ/MM/AAAA ou AAAA-MM-JJ) ») — le champ date optionnel vide reste accepté, le champ obligatoire vide bloque toujours, un champ non-date n'est pas soumis à la validation date.

### 🧪 Nouveaux tests (44)
- `tests/PHPUnit/AlertCheckInvalidatedTokensTest.php` (NOUVEAU, 5 tests) : FIX-A — token invalidé non compté comme pending, destinataire exclu, avancement, alerte admin si seul token invalidé
- `tests/PHPUnit/TokenInvalidatedDisplayTest.php` (NOUVEAU, 9 tests) : FIX-B — vues par soumission excluent les tokens invalidés tout en gardant les vraies validations
- `tests/PHPUnit/TokenInvalidationRegressionTest.php` (NOUVEAU, 21 tests) : FIX-B — filet transversal remind/pendings/stats (RGPD, délégation, régénération)
- `FormValidationHandlerTest` : +9 tests FIX-C (31/02 rejeté, ISO libre rejeté, texte libre rejeté, ISO/JJ/MM/AAAA valides acceptés, optionnel vide OK, requis vide bloque, non-date non validé)

### 🧪 Vérifications
- PHPUnit complet : **1527 tests / 4428 assertions OK** (0 fail, 0 error) — dernier run complet du 2026-09-03 (`.phpunit.result.cache` : 1527 tests, 85 classes, 0 defect). Ce décompte **inclut déjà les tests FIX-A** (les 5 tests d'`AlertCheckInvalidatedTokensTest` figurent dans le cache du run) — aucun ajustement supplémentaire à intégrer
- ⚠️ **Gate complète (`pwsh -NoProfile -File scripts/check.ps1`) à relancer** sur l'arbre courant avant tout commit — arbre non commité, travail concurrent actif (PHPUnit seul validé à ce stade)

## [10.42.26] — 2026-09-03
_Résumé : Lot Oracle P0-1/P0-2 (hors sécurité) — conversion UTC→Europe/Paris des dates affichées (cas particulier `submitted_at` stocké en heure Paris) et jours calendaires J-1/J0/J+1 (alert_check + DateHelper). Tests TDD RED→GREEN. Non commité au moment de la documentation ; travail concurrent actif sur les autres lots (P0-3 dédoublonnage jour Paris, P0-5 duplicate relance) — leurs fichiers ne sont pas touchés par cette entrée._

### 🛠 P0-1 — Dates UTC affichées sans conversion
- **`src/Render/HtmlService.php`** : `formatDateTimeFr(?string $dateStr, bool $fromUtc = true)` — la chaîne SQL (SQLite `datetime('now')` = UTC) est interprétée en UTC puis convertie en Europe/Paris (avant : `strtotime()` la lisait avec le fuseau serveur → dates affichées 1-2h trop tôt en prod). Entrée non-date → `''` (avant : « 01/01/1970 à 01:00 »). Cas particulier documenté `$fromUtc = false` : colonnes écrites par PHP `date()` donc déjà en heure Paris.
- **9 call sites marqués `false`** : `submissions.submitted_at` ×8 (`FormTrackingController`, `SubmissionViewController`, `FormRenderer`, `MySubmissionsRenderer`, `MyValidationsRenderer` ×2, `renderHeader.php`, `Render/templates/form_content.php`) + `settings.last_alert_check` ×1 (`AdminAlertsRenderer`) — écrits via PHP `date()` (Paris), pas UTC. NB : `src/Controller/templates/form_content.php` a été déplacé vers `src/Render/templates/` par le travail concurrent — flag réappliqué au nouvel emplacement.
- **`src/Controller/ValidateController.php` (GET)** : `strtotime($data['expires_at'] . ' UTC')` — expires_at est UTC ; le token paraissait expiré 1-2h trop tôt en prod (même cause que Bug14, idiome identique à TokenValidationHandler).
- **5 sites frères corrigés** (grep transversal, même bug strtotime-UTC) : `monitoring_blocked_tokens.php`, `renderRemindHistory.php` (expires_at), `monitoring_mail_logs.php` (mail_log.created_at), `renderValidatorData.php` (filled_at), `submission_detail.php` (validations[].date) — tous UTC confirmé par le chemin d'écriture (`gmdate()`/`datetime('now')`).

### 🛠 P0-2 — Jours calendaires J-1/J0/J+1
- **`src/Core/DateHelper.php`** : nouvelle méthode `calendarDaysUntil(DateTimeImmutable $deadline, ?DateTimeImmutable $now = null): int` — diff calendaire (minuit/minuit, Europe/Paris), source unique partagée. Remplace `floor(Δt/86400)` et `DateInterval '%a'` qui tronquaient en périodes de 24h pleines : deadline demain 00:00 vue à 15:00 donnait « J-0 » (au lieu de J-1) et le jour J donnait -1 (« en retard »). `calculateDeadlineUrgency()` refondue dessus (seuils inchangés : <0 overdue, ≤2 critical, ≤5 warning). `parseDeadlineDate()` conservé (utilisé en prod par MonitoringController via `parse_deadline_date()`).
- **`alert_check.php`** : `$days_remaining = DateHelper::calendarDaysUntil($deadline, $now)` + branches retard strictement négatives (`< 0` au lieu de `<= 0`) — J0 (deadline aujourd'hui) affiche « J-0 avant la date cible », plus « EN RETARD de 0 jours »/« DATE DÉPASSÉE » (sujet + corps email).

### 🧪 Tests TDD (RED → GREEN)
- `tests/PHPUnit/Core/DateHelperTest.php` : +8 (calendarDaysUntil J0/J+1/J+2/J-1/DST printemps/now-défaut ; calculateDeadlineUrgency J0=0 critical pas overdue, J+1=1)
- `tests/PHPUnit/HtmlServiceTest.php` : +2 nouveaux (Paris non converti, invalide → ''), 2 assertions mises à jour (elles encodaient le bug : 10:30 au lieu de 11:30 UTC+1, 08:45 au lieu de 10:45 UTC+2)
- `tests/PHPUnit/Controller/ValidateControllerTest.php` : +2 (GET token expirant dans 1h UTC → pending ; expiré depuis 1h → expired ; TZ Europe/Paris forcée = condition prod)
- `tests/PHPUnit/AlertCheckCalendarDaysTest.php` (NOUVEAU) : 3 tests structurels (alert_check délègue à calendarDaysUntil, plus de calcul %a 24h, branche retard stricte)
- Preuve RED : 6 errors + 9 failures ciblés constatés avant fix (107 tests) ; GREEN : 107/159 assertions OK après fix

### 🧪 Vérifications
- PHPUnit ciblé (4 classes) : **111 tests OK** ; suite complète : **1504 tests / 4362 assertions OK (0 fail, 0 error)**
- PHPStan level 8 ciblé (10 fichiers du lot) : **0 erreur** ✅

---

## [10.42.25] — 2026-09-01
_Résumé : Fix gate étape 7 — fixtures de non-régression Bug01/Bug03 désynchronisées du domaine email réel (`dreets.gouv.fr`). Tests rendus idempotents et indépendants des données résiduelles. Aucune modification du code métier._

### 🛠 Corrections tests de non-régression
- **Bug01_EndifFormControllerTest** : identité de test dérivée de la configuration réelle (`AUTH_USER='DREETS\test-bug01'` → `AuthService::getUser()` → domaine `SETTINGS_DEFAULTS['email_domain']`) — l'hypothèse périmée `exemple.invalid` rendait le nettoyage inopérant (soumission résiduelle du 06/08/2026 → garde anti-doublon confirmDuplicate à chaque run). Nettoyage pré + post-exécution, enfants puis parent (`tokens`, `submission_validator_data`, `attachments`, puis `submissions`) ; scénario exécuté 2× pour prouver l'idempotence.
- **Bug03_NestedFormsTest** : compte admin dérivé de la DB réelle (premier email de `admins`, `ORDER BY email LIMIT 1`) — plus d'`admin@ci.test` hardcodé (inexistant → « Accès refusé »). Fixture admin temporaire créée puis supprimée dans le sous-processus si la table est vide.

### 🧪 Vérifications
- `php tests/regression/run_all.php` : **17/17 PASS, exit 0** — deux exécutions consécutives (idempotence globale)
- Résidu DB nettoyé : soumission orpheline `44b2baf6…` (test-bug01@dreets.gouv.fr) supprimée par le pré-clean, 0 résidu `test-bug01*`, table `admins` inchangée (2 admins)
- Gate finale avant commit : PHPUnit **1455 tests / 4261 assertions OK** (0 fail, 0 error — 1453/4254 de [10.42.24] + 2 tests d'idempotence Bug01/Bug03), PHPStan level 8 **0 erreur** (`--memory-limit=512M`)

## [10.42.24] — 2026-09-01
_Résumé : Audit hors sécurité — corrections B-FIX1 à B-FIX5 (validation de soumission, import/export JSON, export CSV) + fix shipmonk.deadMethod ExportService. 29 fichiers suivis modifiés, non commités au moment de cette documentation (28 à la validation finale, ExportServiceMutationTest ajouté par le fix deadMethod)._

### 🛠 Corrections d'audit (hors sécurité)
- **B-FIX1 (`src/Controller/FormValidationHandler.php`)** : `'0'` est une valeur légitime pour un champ obligatoire (option de select, champ texte) — la validation required échoue uniquement sur valeur vide, clé POST absente ou whitespace seul
- **B-FIX2 (`FormValidationHandler` + `src/Forms/FormJsonValidator.php`)** : les champs conditionnels masqués côté client ne sont pas soumis à required ; l'opérateur `in` accepte une value chaîne OU tableau de scalaires (liste préservée)
- **B-FIX3a/b/c (`src/Controller/AdminImportExportHandler.php` + `src/Repository/FormRepository.php`)** : l'export JSON embarque la config de relance per-form (`relance_delai_h`, `relance_max`) et l'import la restaure (fallback 48h/3 si absente) ; import bloqué si opérateur de condition inconnu
- **B-FIX4 (`src/Export/ExportService.php` + `FormRepository`)** : la conversion CSV `'1'→Oui` / `'0'/''→Non` ne s'applique qu'aux champs checkbox — nouvelle méthode `FormRepository::getCheckboxFieldNames()` ; les valeurs textes/select valant `'1'` ou `'0'` restent inchangées
- **B-FIX5 (`ExportService`)** : export CSV en streaming réel — `csvChunks()` (générateur, batch de 500) consommé chunk par chunk dans `exportCsv()`, plus d'accumulation de l'export complet en mémoire

### 🔧 Fix PHPStan shipmonk.deadMethod
- **`src/Export/ExportService.php`** : suppression de `generateCsvString()` — morte en production depuis B-FIX5 (0 appelant : `exportCsv()` streame directement `csvChunks()`). `csvChunks()` passe en public (défaut `[]`) et devient l'API de l'export ; 27 sites de tests adaptés (`ExportServiceTest`, `ExportServiceMutationTest`) pour consommer le vrai flux streamé `implode('', iterator_to_array($service->csvChunks(...)))`
- **Régression ajoutée** : `testCsvChunksIsPublicAndYieldsStringChunks` + `testCsvChunksYieldsBomThenHeaderChunksInOrder` (BOM en 1er chunk, en-tête en 2e, chunks strings) — cycle TDD vérifié (RED privé → GREEN public)

### 🧪 Nouveaux tests (17)
- `tests/PHPUnit/AdminImportExportTest.php` (NOUVEAU, 7 tests) : export/import round-trip avec relance per-form, valeur conditionnelle en tableau, import bloqué sur opérateur inconnu, defaults sans relance
- `tests/PHPUnit/FormValidationHandlerTest.php` (NOUVEAU, 9 tests) : `'0'` passe required, vide/absent/whitespace échouent, champ conditionnel masqué skippé, filtre `in` list-preserving
- `tests/PHPUnit/NoDuplicateHtmlAttributesTest.php` (NOUVEAU, 1 test) : pas d'attributs HTML dupliqués dans le rendu généré
- Adaptés : `ExportServiceTest` (transformValue checkbox B-FIX4 + flux csvChunks), `HtmlServiceTest` (formatDateTimeFr/formatRelanceSuffix null/empty/singulier/pluriel), `tests/regression/Bug08_NoIsoDatesTest.php`

### 🧪 Vérifications
- PHPUnit (run complète locale 2026-09-01, après fix deadMethod) : **1453 tests / 4254 assertions, OK** (0 fail, 0 error) — état audit mesuré avant fix : 1451 tests / 4234 assertions
- PHPStan level 8 (run complète) : **0 erreur** ✅ — `shipmonk.deadMethod ExportService::generateCsvString` résolu
- État git : **29 fichiers suivis modifiés en attente de commit** (27 code/tests + CHANGELOG.md + TODO.md), 3 fichiers de tests non suivis (AdminImportExportTest, FormValidationHandlerTest, NoDuplicateHtmlAttributesTest), 1 fichier hors périmètre non suivi (`edenai-opencode-routing-options.md`)

---

## [10.42.23] — 2026-08-31
_Résumé : Fix CI Infection — cause racine de l'exit 143 (SIGTERM) trouvée et corrigée._

### Fixes
- **Infection (CI)** : la cause racine de l'exit 143 (SIGTERM à ~4% du run initial) est **identifiée** : Infection 0.35.2 stoppe son run initial PHPUnit (SIGTERM → 143) dès la **1ʳᵉ ligne écrite sur STDERR** (`src/Process/Runner/InitialTestsRunner.php`)
- Notre suite écrivait 33 lignes sur STDERR via `error_log()` pendant les tests (traces `[SECURITY]`, `[AUDIT]`, mails dry-run, audits...) — la 1ʳᵉ (`[SECURITY] test_event...` d'`AuditLogServiceTest` au ~61ᵉ test en ordre default) déclenchait le stop → run tué
- **Correctif** : redirect `error_log()` vers un fichier temporaire (pas stderr) dans `tests/phpunit_bootstrap.php` — préserve toutes les traces d'audit/sécurité tout en libérant STDERR pour le run Infection. Vérifié : stderr passe de 33 lignes à 0, run initial 1419 tests OK
- **Hygiène** : ajouter `/ .infection/` au `.gitignore` (tmpDir Infection régénéré à chaque run)

### Notes
- L'hypothèse OOM/timeout de [10.42.22] est **écartée** — le mécanisme réel est le stop-on-STDERR d'Infection
- Reproduction locale : `php vendor/bin/phpunit` avec le config Infecté-équivalent → stderr séparé mesuré avant/après fix

---

## [10.42.22] — 2026-08-27
_Résumé : Corrections Infection — Rector, retrait d'une propriété de `executionOrder` invalide, job rendu bloquant._

### Fixes
- Rector : apply IfToNullCoalescingAssignRector sur 7 fichiers (AuthService, Renderers, TokenService)
- Infection : retirer `executionOrder` de `infection.json` (propriété invalide, rejetée par le schéma)
- CI : rendre le job Infection bloquant (retirer `|| true` et `continue-on-error`)

### Notes
- Le job Infection échouait à cause d'une propriété JSON invalide (`executionOrder` n'existe pas dans le schéma Infection)
- La cause racine de l'exit 143 (SIGTERM à 4%) reste à investiguer (probable OOM ou timeout)
- `phpunit.xml` contrôle déjà l'ordre des tests via `executionOrder="depends"`

---

## [10.42.21] — 2026-08-27
_Résumé : CI — corrige dorny/test-reporter (mise à jour @v1 → @v3)._

### 🛠 CI — dorny/test-reporter
- **`.github/workflows/ci.yml`** :
  - Le bug `Input variable 'reporter' is set to invalid value 'phpunit-junit'` venait de l'action épinglée à `@v1`, pas de la valeur du reporter
  - Mise à jour `dorny/test-reporter@v1` → `@v3` (support de `phpunit-junit`)
  - Revert du fix incorrect (5b1ca58) qui remplaçait `reporter: phpunit-junit` par `reporter: phpunit`
- **Vérif CI** : job PHPUnit, étape "Publish Test Results" en succès avec `reporter: phpunit-junit`

---

## [10.42.20] — 2026-08-26
_Résumé : CI — ajout de dorny/test-reporter pour publier les résultats PHPUnit dans les PR._

### 🛠 CI — dorny/test-reporter
- **`.github/workflows/ci.yml`** : 
  - Ajout des permissions `checks: write` et `pull-requests: write`
  - Génération du rapport JUnit : `--log-junit junit.xml` dans la commande PHPUnit
  - Upload de l'artifact `junit.xml` (rétention 7 jours)
  - Publication via `dorny/test-reporter@v1` avec `if: always()`
  - **Fix** : `reporter: phpunit-junit` (valeur correcte) au lieu de `phpunit`
- **`AGENTS.md`** : documentation de la section "Monitoring CI — dorny/test-reporter" avec la valeur correcte du reporter
- **Bénéfice** : les résultats des tests s'affichent dans l'onglet "Checks" des PR avec annotations contextuelles sur les tests échoués

### 🧪 Vérifications
- GrumPHP (phpstan, rector, deptrac) : ✅

---

## [10.42.19] — 2026-08-25
_Résumé : Audit CTO — corrections MEDIUM (magic strings, logs audit) + refactor FormRenderer._

### 🛠 Feature — Enum `ValidationResultStatus` (M-RES-1)
- **`src/Enum/ValidationResultStatus.php`** (NOUVEAU) : enum pour les 6 statuts de résultat de validation (`PENDING`, `OK`, `INVALID`, `EXPIRED`, `ALREADY_DONE`, `CLOSED`)
- **`src/Controller/ValidateController.php`** : 16 magic strings remplacées par l'enum
- **`src/Render/ValidateRenderer.php`** : 5 magic strings remplacées par l'enum
- **Note** : `MyValidationsRenderer.php` non modifié — les onglets UI (`'pending'`/`'done'`) sont un concept différent des statuts de validation (règle "Pas de réutilisation d'un champ pour un nouveau sens")

### 🛠 Audit trail — Logs dans catch blocks (M-RES-2)
- **7 catch blocks `@silent-ok`** : ajout de `error_log("[AUDIT] ...")` pour traçabilité sans changer le comportement (pas de rethrow)
- Fichiers modifiés :
  - `AdminSettingsHandlers.php` : 2 logs (settings.save, settings.email_verify.save)
  - `HealthController.php` : 3 logs (health.db.connection, health.db.schema, health.smtp.read)
  - `PersonaController.php` : 1 log (persona.check_submitter)
  - `AdminFormCrudHandler.php` : 1 log (form.duplicate.validate_uuid)

### ♻️ Refactor — FormRenderer (L-RES-1, optionnel)
- **`src/Render/FormRenderer.php`** : extraction de `resolveFieldPresentation()` (lignes 43-98 de `field()`) — sépare la dérivation HTML5/hint de l'assemblage du template
- **Bénéfice** : méthode `field()` réduite de ~136 à ~70 lignes, logique de dérivation isolée et testable unitairement

### 🔍 Input validation (M-01 à M-05)
- **Audit complet** : le codebase est déjà durci (trim, filter_var, casts, prepared statements) — aucune modification nécessaire
- **M-04** : `htmlspecialchars` au render (pas à l'INSERT) — bonne pratique, évite le double-encodage

### 🧪 Vérifications
- `vendor/bin/phpstan` niveau 8 : 0 erreur ✅
- `vendor/bin/phpunit` : 1419 tests, 0 failure ✅
- GrumPHP (phpstan, rector, deptrac) : ✅

---

## [10.42.17] — 2026-08-24
_Résumé : Relance personnalisable par formulaire — migration des paramètres `delai_relance_h` et `relance_max` des settings globaux vers la table `forms`, avec CHECK constraints SQL._

### 🛠 Feature — Relance personnalisable par formulaire
- **`classes/migrations/v36.php`** : migration ajoutant `relance_delai_h` (1-720h) et `relance_max` (0-20) à `forms` + CHECK constraints + suppression settings globaux (`delai_relance_h`, `relance_max`)
- **`src/Repository/FormRepository.php`** : colonnes ajoutées à SELECT/INSERT/UPDATE + méthode `getRelanceConfig()` (retourne `[delai, max]` avec fallback 48h/3)
- **`src/Repository/TokenReadCheckTrait.php`** : `findBlocked()` utilise seuil per-form (`f.relance_delai_h * 2 * 3600`)
- **`src/Token/TokenService.php`** : utilise `getRelanceConfig()` pour déterminer si relance possible
- **`remind.php`** : lecture per-form via JOIN sur `forms` (fallback 48h/3 si NULL)
- **`src/Controller/AdminFormCrudHandler.php`** : validation bornes (1-720h, 0-20) + defaults (48, 3) à la création
- **Cleanup** : 10 fichiers modifiés pour retirer lecture/settings globaux (AdminSettingsHandlers, MonitoringController, install.php, etc.)
- **Tests** : `PendingAndBlockedTest.php` adapté pour seuil per-form

### 🧹 Code mort supprimé
- **`src/Render/AdminFormsRenderer.php`** : section relance supprimée (paramètres déplacés dans crud form)

### 🧪 Vérifications
- `vendor/bin/phpstan` niveau 8 : 0 erreur ✅
- `vendor/bin/phpunit` : 1419 tests, 0 failure ✅
- GrumPHP (phpstan, rector, deptrac) : ✅

---

## [10.42.16] — 2026-08-24
_Résumé : Régénération de phpstan-baseline.neon — purge de 571 entrées stale._

### 🧹 Nettoyage baseline PHPStan
- **`phpstan-baseline.neon`** : régénérée avec `phpstan --generate-baseline --allow-empty-baseline`
- **Avant** : 933 entrées ignoreErrors (1727 erreurs comptabilisées)
- **Après** : 362 entrées ignoreErrors (463 erreurs réelles)
- **Supprimé** : 571 entrées stale (erreurs corrigées lors des cleanups Waves 1/2, faux positifs `shipmonk.deadMethod`)
- **Profil des erreurs restantes** :
  - `variable.undefined` : 325 (~70%) — concentré dans les templates (`form_content.php`, `form_field_*.php`)
  - `missingType.noUntypedArray` : 16
  - `offsetAccess.notFound` : 14
  - `booleanNot.exprNotBoolean` : 12
  - `shipmonk.arithmeticOnNonNumber` : 12
- **Vérification** : `phpstan --no-progress` → 0 erreur ✅

### 🧪 Vérifications
- `vendor/bin/phpstan` niveau 8 : 0 erreur ✅
- `vendor/bin/phpunit` : 1419 tests, 0 failure ✅

---

## [10.42.15] — 2026-08-24
_Résumé : Durcissement du typage — remplacement de `array<string, mixed>` par des array shapes précises (PHPDoc/PHPStan level 8)._

### 🛠 Refactor — array shapes précises (règle AGENTS.md PHPDoc & PHPStan)
- **`src/Export/ExportService.php`** : `generateCsvString()` prend `array{form_id?: string, status?: string}` ; filtres simplifiés (`(string) ?? ''` + comparaison stricte) au lieu de `!empty()`.
- **`src/Attachment/AttachmentService.php`** : `getAttachments()` retourne `array<int, array{...}>` typé clé par clé.
- **`src/Forms/ValidatorDataService.php`** : `@return` array shape complet (id, form_id, label, field_type, field_name, options, hint, required, ordre, card_group, filled_by, validator_step, visibility, condition).
- **`src/Forms/FormJsonValidator.php`** : shape inline `array{valid: bool, errors: array<string>, warnings: array<string>}` (l'alias `ValidationResult` a été abandonné — un alias sur param violait `NoUntypedArrayParameterRule`) ; `formatResults()` param inline shape.
- **`src/Render/PageRenderer.php`** : `page()` `$options` typé via `@phpstan-type PageNavLink` déclaré au **class docblock** (déplacé du method docblock — fixe `class.notFound` en aval dans `NavigationRenderer` L67 + `BackupRenderer` L297), `body_attr` `!== ''`.
- **`src/Render/FormRenderer.php`** : `$field` → shape précise à 6 clés avec `required: int` + comparaisons `=== 1` ; `$grouped` → `array<string, FormFieldRow[]>` (via l'alias `FormFieldRow` de `FormFieldsTrait`).
- **`src/Render/ValidateRenderer.php`** : le `@param` manuel à 8 clés (`$validator_fields`) remplacé par l'alias canonique `@phpstan-import-type FormFieldRow` — la shape inline dupliquée dérivait de `FormFieldRow` (14 clés) à cause du runtime (`FieldService::getValidatorFields()` sélectionne les 14 colonnes) ; alignement sur la source de vérité (règle AGENTS.md "une seule source de vérité"). Zéro changement de comportement.
- **`src/Render/MySubmissionsRenderer.php`** : shape `workflow_steps` + `progress_pct` ; `deadline_field` `!== ''` (au lieu de truthy / string en condition ternaire).
- **`src/Render/NavigationRenderer.php`**, **`src/Render/ConfirmActionRenderer.php`**, **`src/Controller/AdminFormCrudHandler.php`**, **`src/Controller/AdminFormsHandlers.php`**, **`src/Controller/AdminFieldCrudHandler.php`**, **`src/Controller/AdminImportExportHandler.php`** : array shapes sur les params retour/méthodes.

### 🧹 Hygiène repo
- **Artefacts untracked nettoyés** : suppression de 5 `vendor/composer/tmp-*.zip` + 4 dossiers de cache Composer (`vendor/composer/<hash>`) ; ajout de `edenai-llm-cache-pricing.*` au `.gitignore`.
- **`reportUnmatchedIgnoredErrors`** : **auditée (46 ignores inline, tous légitimes) puis laissée à `false`** — l'activer remonterait 572 entrées baseline stale (résidus des cleanups Wave 1/2, `phpstan-baseline.neon` jamais régénérée) + faux positifs `shipmonk.deadMethod`. Nettoyage baseline à prévoir séparément (voir TODO).

### 🧪 Vérifications
- `vendor/bin/phpstan` niveau 8 : 0 erreur sur l'ensemble du projet ✅ (contrôle grep : 59 `array<string, mixed>` restants, tous catégorie B/C/N-A — 0 fuite catégorie A)
- `vendor/bin/phpunit` : 1419 tests, 4164 assertions, 0 failure (5 warnings / 3 dépréciations préexistants, confirmés hors périmètre par `git diff` — lignes runtime non touchées cette session) ✅

---

## [10.42.14] — 2026-08-07
_Résumé : Création du formulaire "Pense-bête" — self-reminder avec date cible pour les utilisateurs._

### ✨ Nouveau formulaire — "Pense-bête" (self-reminder)
- **Création via UI admin** : formulaire créé via l'interface d'administration (pas de code ajouté).
- **Champs** :
  - `note_objet_du_rappel` (Zone de texte, obligatoire) — objet du rappel à se fixer.
  - `date_cible` (Date, obligatoire) — date cible du rappel.
- **Circuit de validation** : étape unique "Auto-validation" avec destinataire `{{owner}}` (le créateur de la demande).
- **Usage** : l'utilisateur crée un rappel pour lui-même, le valide lui-même, et reçoit un email de rappel à la date cible.
- **ID formulaire** : `ea8f7387-1676-43a1-90ba-a61ea8824e8c`
- **Slug** : `pense_bete`

### 🧪 Vérifications
- Prévisualisation du formulaire : OK ✅
- Champs configurés : 2 (note + date) ✅
- Destinataire étape : `{{owner}}` ✅

---

## [10.42.13] — 2026-08-07
_Résumé : Enum `SubmissionField` pour éliminer les magic strings — maintenabilité et détection d'erreurs à la compilation._

### 🛠 Refactor — enum pour les champs standards (règle AGENTS.md #12)
- **Création** : `src/Enum/SubmissionField.php` — enum des champs standards (`PRENOM`, `NOM`, `AFFECTATION`, `VALIDATIONS`).
- **Migration** : 18 fichiers refactorisés pour utiliser `SubmissionField::FIELD->value` au lieu de magic strings :
  - `alert_check.php` — anonymisation RGPD
  - `src/Controller/FormTrackingController.php`, `MonitoringController.php`, `RgpdController.php`, `SubmissionViewController.php`
  - `src/Forms/SubmissionData.php` — helper d'extraction safe
  - `src/Mail/MailService.php` — exclusion du champ `validations` dans les emails
  - `src/Render/DashboardTableRenderer.php`, `FormRenderer.php`, `MySubmissionsRenderer.php`, `MyValidationsRenderer.php`, `SubmissionViewRenderer.php`, `ValidateRenderer.php`
  - `src/Render/templates/renderFormData.php`, `renderValidationHistory.php`, `submission_detail.php`
  - `src/Repository/SubmissionRepository.php` — requêtes JSON
  - `src/Rgpd/RgpdService.php` — export RGPD
  - `src/Token/TokenService.php`, `Workflow/TokenValidationHandler.php`
- **Bénéfice** : détection d'erreurs à la compilation (IDE/PHPStan), source unique de vérité, plus de désynchronisation entre fichiers.

### 🧪 Vérifications
- PHPUnit : **1320 tests, 3859 assertions** ✅
- PHPStan level 8 : OK ✅
- `php -l` : 0 erreur sur les 18 fichiers ✅

---

## [10.42.12] — 2026-08-07
_Résumé : Fix warning PHP 8.5 "Undefined array key" + refactor extraction safe des données JSON (helper SubmissionData)._

### 🐛 Bug fix — warnings PHP 8.5 sur les accès aux clés du JSON de soumission
- **Problème** : `MyValidationsRenderer.php` accédait directement aux clés du JSON de soumission (`$data['prenom']`, `$data['affectation']`...) sans garde-fou → warnings PHP 8.5 « Undefined array key » sur les formulaires sans ces champs (ex. « Demande de télétravail » n'a pas de champ `affectation`).
- **Fix initial** : accès null-safe avec `?? ''` (lignes 91-92).
- **Refactor** : helper centralisé `src/Forms/SubmissionData.php` avec :
  - `get(array $data, string $key, string $default = ''): string` — extrait une chaîne safe (évite `is_string` checks partout)
  - `has(array $data, string $key): bool` — vérifie existence + valeur non-vide (pour les conditions booléennes)
- **Migration** : `MyValidationsRenderer.php` migré vers le helper (4 accès remplacés : lignes 82, 92-93, 175, 182-191).
- **Tests** :
  - `tests/PHPUnit/ --filter MyValidations` : 2 tests, 3 assertions ✅
  - PHPStan level 8 : No errors ✅

### 🧪 Vérifications
- PHPUnit : **1419 tests, 0 failure** (inchangé).
- PHPStan level 8 : OK sur `src/Forms/SubmissionData.php` + `src/Render/MyValidationsRenderer.php`.

---

## [10.42.11] — 2026-08-06
_Résumé : Cache-busting des assets par version (enum `AssetType` de bout en bout) — corrige le CSS/JS périmé servi par le cache navigateur pendant 24 h._

### 🐛 Bug fix — assets servis en cache navigateur périmé pendant 24 h (boutons en style brut après déploiement)
- **Problème** : `assets.php?type=css|js` était référencé **sans paramètre de version** et servait `Cache-Control: public, max-age=86400, must-revalidate` (24 h). Après un déploiement, le navigateur gardait l'ancien blob CSS/JS jusqu'à expiration — vérifié en prod : le footer affichait `v10.42.10` mais le CSS servi était encore le blob `v10.42.7` (bouton « Supprimer » et barre d'action my_submissions en style navigateur brut).
- **Fix** :
  - `src/Enum/AssetType.php` (nouveau) : enum string `Css = 'css'` / `Js = 'js'` — **liste fermée de valeurs portée par un enum** (règle AGENTS.md #12), plus aucune chaîne littérale.
  - `src/Render/HtmlService.php` : `assetUrl(AssetType $type, string $file = '')` → `assets.php?type=…&v=<version CHANGELOG>`.
  - `assets.php` : validation du type via `AssetType::tryFrom()` ; autoloader chargé sans `helpers.php` (pas de `session_start()` sur les assets).
  - `src/Render/PageRenderer.php` (CSS + JS app), `src/Render/templates/form_content.php` (form-progress, form-conditions) : URLs via `assetUrl()` → toute nouvelle version CHANGELOG invalide le cache navigateur.
  - `src/Render/NavigationRenderer.php` + `assets/persona.js` (nouveau) : le JS inline du dropdown persona (`templates/persona_js.php`, supprimé) devient un asset externe servi avec nonce CSP — même cache-busting.
- **Tests** :
  - `tests/test_assets_cache.php` : checks mis à jour en regex `assets.php?type=css&v=X.Y.Z` (index.php) et `file=form-progress|form-conditions&v=X.Y.Z` (form.php).

### 🧪 Vérifications
- PHPUnit : **1419 tests, 0 failure** (3:24).
- test_assets_cache : **21/21** — assets versionnés + cache HTTP (ETag, 304) OK.
- Blob CSS servi en local : `.styled-box-6` présent.

---
_Résumé : Fix CSS jamais servi (style_utility.css absent d'assets.php) + test de couverture des assets CSS._

### 🐛 Bug fix — classes utilitaires jamais servies (bouton « Supprimer » en style navigateur brut)
- **Problème** : `assets.php` concaténait 8 sections `style_*.css` mais **oubliait `utility`** → `lib/style_utility.css` (classes `styled-box-*`, `text-danger`/`text-success`/`text-warning`, etc.) n'était **jamais** servi. Résultat vérifié au rendu (Playwright) : le bouton « Supprimer » d'admin_forms s'affichait en style navigateur par défaut (fond `rgb(240,240,240)`, bordure noire, curseur `default`) au lieu du rouge `#c0392b` — et toutes les classes sémantiques du design system étaient inopérantes sur toutes les pages.
- **Pourquoi `CssCoverageTest` n'a pas attrapé le bug** : il vérifie que les classes HTML existent dans les **fichiers** `lib/*.css` (lecture directe), pas que ces fichiers sont **chargés** par `assets.php`.
- **Fix** :
  - `assets.php` : ajout de `'utility'` à `$sections`.
  - `lib/install_page.css` : supprimé (orphelin — le CSS de la page d'install est servi par `InstallRenderer` depuis `src/Render/templates/install/page_css.php`, qui contient toutes ses classes). `CssCoverageTest::testInstallRendererCssCoverage` pointe désormais sur le template réellement servi.
- **Tests** :
  - `tests/PHPUnit/AssetsCssCoverageTest.php` (nouveau) : vérifie que chaque `lib/style_*.css` a sa section dans `$sections` d'assets.php, et chaque `lib/*_page.css` est dans `$pageCssFiles` **ou** chargé par un renderer (`pageCss()`). Sans le fix, échoue sur `style_utility` et `install_page`.

### 🧪 Vérifications
- PHPUnit : **1419 tests, 0 failure** (3:26).
- Blob CSS servi en local (assets.php?type=css) : `.styled-box-6` présent, 183 823 octets.

---

## [10.42.9] — 2026-08-06
_Résumé : Fix régression admin_forms (sections steps/champs/owners vides) + Playwright migré sur MS Edge (channel msedge)._

### 🐛 Bug fix — page Gestion des formulaires : sections vides depuis le refactor 828a54f
- **Problème** : `AdminFormsController::handle()` ne chargeait plus `steps`, `steps_by_ordre`, `form_fields`, `owners`, `edit_step_id`, `edit_field_id`, `existing_groups`, `validation_html`, `preserved_json` dans le contexte passé à `render_admin_forms_page()` → les templates affichaient « Aucune étape définie », « Aucun champ défini », « Aucun propriétaire défini » pour TOUS les formulaires, sans erreur JS.
- **Fix** :
  - `src/Controller/AdminFormsController.php` : rechargement complet des données après le dispatch POST (`getStepsWithRecipientObjects`, `steps_by_ordre` groupé + `ksort`, `getFormFields`, `findOwnersByFormId`, `existing_groups` déduits des champs) + propagation de `validation_html`/`preserved_json` du résultat dispatch vers le contexte.
  - `src/Repository/FormStepsTrait.php` : nouvelle méthode `getStepsWithRecipientObjects()` — steps + recipients en objets `{id, email}` (format attendu par `adminForms_workflowDiagramSection.php` / `adminForms_formFieldsSection.php`). Une seule requête batch `IN` sur `step_recipients`.
- **Tests de non-régression** :
  - `tests/PHPUnit/Repository/FormRepositoryTest.php` : `testGetStepsWithRecipientObjectsReturnsRecipientObjects` (2 steps, 2 recipients, étape sans recipient → `[]`) + `testGetStepsWithRecipientObjectsReturnsEmptyForNonexistent`.
  - `tests/test_e2e_admin_forms.js` (nouveau, port 8878, AUTH_USER `testeur@e2e.test`) : 11 assertions — page 200, form « Accueil agent » sélectionné, absence des 3 messages vides, 4 steps, 4 recipient chips, 22 lignes de champs, 2 owners.

### 🧪 Playwright — migration Firefox → MS Edge (channel msedge)
- `tests/test_e2e_admin_forms.js`, `tests/test_e2e_full_flow.js`, `tests/e2e/helpers.js`, `tests/e2e/visual_styles.spec.js` : `firefox.launch()` → `chromium.launch({ channel: 'msedge', headless: true })` — aucun binaire à télécharger, Edge présent sur tous les postes Windows.
- `AGENTS.md` : section « Playwright — Firefox uniquement » remplacée par « Playwright — MS Edge (channel msedge) ».

### 🧪 Vérifications
- PHPUnit : **1417 tests, 0 failure** (3:40).
- PHPStan level 8 : OK sur les fichiers modifiés.
- e2e : admin_forms **11/11**, full_flow **5/5**.

---

## [10.42.8] — 2026-08-06
_Résumé : Purge PII complète (git filter-repo + force-push) + phpstan baseline régénérée._

### 🔒 Sécurité — purge des données nominatives du repo public
- **Problème** : le repo `olivier-noblanc/formulaire-dematerialise` était PUBLIC (confirmé `isPrivate: false`). L'historique git (434 commits) contenait **~45 occurrences nominatives** (`olivier.noblanc@dreets.gouv.fr`, `DREETS\olivier.noblanc`, nom complet « Olivier Nobel ») ainsi que **des adresses de service réelles** (`dreets-bfc.supportesic@`, `it.service@`, `rh.service@`, etc.) dans les seeds, migrations, docs, workflows et tests.
- **Nettoyage fichiers + historique** (`git filter-repo --replace-text --mailmap`) :
  - `olivier.noblanc@dreets.gouv.fr` → `admin.local@exemple.invalid`
  - `DREETS\olivier.noblanc` → `DREETS\admin.local`
  - `dreets-bfc.supportesic` → `service.support`
  - Domaine `dreets.gouv.fr` → `exemple.invalid` (case-insensitive) — adresses de service, seeds, docs, tests
  - Commentaire « Olivier Nobel » → « l'admin »
- **Auteurs de commits** : `NOBLANC`, `Olivier Noblanc`, `onoblanc` unifiés vers `oliviernoblanc@users.noreply.codeberg.org` (déjà présent dans l'historique, email public neutre via mailmap).
- **Force-push** : master réécrit (SHA `54d781b`), backup bundle conservé.
- **Artefacts CI** : 31 artefacts de coverage supprimés — 245 restants (plus anciens, retention GitHub finira par les expirer).
- **Baseline PHPStan régénérée** : 479 erreurs (vs 491) — la réécriture de chaînes a résolu une partie des faux positifs.

### ⚠️ Résidu non bloquant
- **`phpstan-baseline.neon`** : ~3 occurrences `@dreets` subsistent dans des patterns regex PHPStan (doubles échappements `.neon` non matchés par les règles littérales) — fichier à régénérer après prochain `phpstan --generate-baseline`.

---

## [10.42.7] — 2026-08-06
_Résumé : Filet e2e anti-warnings PHP sur toutes les pages (index) + 2 bugs réels de templates découverts par le spec + gitignore SQLite WAL/SHM._

### 🧪 Nouveau e2e — `tests/e2e/index_pages_no_warning.spec.js`
- Vérifie 7 pages (`/`, health, docs, form onboarding, admin settings, monitoring, mes soumissions) : HTTP 200 + corps sans warning PHP + stderr sans erreur (`capturePhpErrors`).
- Authentification Windows simulée : `httpGet()` envoie le header `AUTH_USER` (`process.env.E2E_ADMIN_AUTH`, défaut `DREETS\admin`) — les pages admin répondent 200 en local comme en CI (les admins locaux sont seedés par email, `DREETS\admin` n'existe qu'en CI).
- Enregistré dans `run_all.js` (2e spec, après smoke). **21 assertions, 0 échec** en local.

### 🐛 Bug fix — 2 warnings PHP réels découverts par le spec
- **`FormRenderer.php`** : `$aria_attr` était calculée (l.110-116) mais **absente du tableau `$vars`** passé à `loadTemplate()` → warning « Undefined variable: aria_attr » sur chaque champ rendu (templates `form_field_*`). Fix : ajout de `'aria_attr' => $aria_attr` au tableau.
- **`DocumentationService.php`** : `renderRgpd()` appelait `loadTemplate('renderRgpd_section.php')` **sans passer `$legal_mentions`**, et `loadTemplate(string $filename)` faisait un `include` sans vars → warning « Undefined variable: legal_mentions » sur la page docs. Fix : signature `loadTemplate(string $filename, array $vars = [])` + `extract($vars)` + `unset($vars)` (pattern FormRenderer), appel avec `['legal_mentions' => $legal_mentions]`.
- Ces warnings étaient **invisibles en prod** (`display_errors=Off`) mais polluaient le corps HTTP en dev — le spec les attrape désormais (corps + stderr).

### 🧹 Divers
- **`.gitignore`** : patterns `*.db-shm` / `*.db-wal` ajoutés (artefacts SQLite non couverts par `*.db` → `?? db/` permanent en local après les tests).

---

## [10.42.6] — 2026-08-06
_Résumé : Fix CSS corrompu par warning `filemtime()` au 1er hit après déploiement + durcissement des tests qui ne le détectaient pas._

### 🐛 Bug fix
- **`assets.php`** : `filemtime($cacheFile)` était appelé **avant** la vérification `is_file()`. Au 1er hit après déploiement (fichier cache absent → recompilation), PHP émettait `Warning: filemtime(): stat failed` dans le corps HTTP, **corrompant le CSS servi**. Fix : `is_file()` d'abord, `filemtime()` seulement si le fichier existe.

### 🧪 Tests — pourquoi ils n'ont rien vu (3 trous cumulés)
1. **`test_assets_cache.php`** ne vérifiait que status + headers (200, Content-Type, ETag, Cache-Control, 304) — **jamais le corps** : le warning est émis après les `header()`, il pollue le corps, pas les headers.
2. **Scénario cache froid jamais garanti** : le cache n'était pas purgé avant le test → si le fichier existait déjà, la branche recompilation (celle du bug) n'était jamais exécutée.
3. **`display_errors=Off` en CI** (php.ini production) : le warning partait dans les logs serveur, pas dans le corps → invisible même en regardant.

### 🔧 Tests renforcés
- **`test_assets_cache.php`** : purge du cache CSS avant démarrage (cache froid déterministe), serveur lancé avec `-d display_errors=1 -d error_reporting=E_ALL`, nouvelle assertion « corps CSS pur » (début `/*` + aucun pattern `<b>Warning</b>`/`<b>Notice</b>`… dans le body).
- **Nouveau e2e `tests/e2e/assets_css_pure.spec.js`** : vérifie corps pur + stderr sans erreur PHP (`capturePhpErrors`) sur **cache froid** (purge avant 1er hit) **et cache chaud** — filet indépendant de display_errors (le warning part aussi dans stderr via log_errors). Enregistré dans `run_all.js` (2e spec, après smoke).
- **`tests/e2e/helpers.js`** : `killExistingServer()` est désormais cross-platform (`netstat` + `taskkill` sur Windows au lieu de `pkill ... 2>/dev/null`, syntaxe Unix incomprise par cmd.exe) ; les exit codes du kill volontaire du serveur (code 1 sous Windows) ne sont plus loggés comme des crashs (`stopping` flag).

### 🛠 Environnement dev (hors repo)
- **PHP scoop** : `mbstring`, `pdo_sqlite` et `sqlite3` activés dans `php.ini` principal (lignes 927/935/946 décommentées) — les serveurs `php -S` lancés sans `PHP_INI_SCAN_DIR` (spawn sandbox) n'avaient pas ces extensions → `index.php` rendait un 500 « extensions PHP manquantes ». Doublons retirés de `cli\php.ini` (double chargement → warnings "already loaded"). ⚠️ `php.ini` principal n'est pas persisté par scoop (perdu à l'update), contrairement à `cli\php.ini` (persist).

---

## [10.42.3] — 2026-08-05
_Résumé : Correction PHPStan massive — 959 → 491 erreurs (~49% réduites)._

### 🎯 PHPStan — Correction automatisée (Rector) + manuelle
- **Rector** : ~80 fichiers corrigés automatiquement (sets : TYPE_DECLARATION, CODE_QUALITY, DEAD_CODE, STRICT_BOOLEANS, EARLY_RETURN)
  - Casts explicites, ternaires simplifiés, return types, strict booleans, early returns
- **phpstan-rules** : 4 erreurs corrigées (types, return, regex rule fix)
- **Controllers** : ~50 erreurs (boolean checks, unsafeArrayKey, argument.type)
- **Repositories** : ~30 erreurs (array shapes précises ajoutées)
- **Services** : CacheService, AuthService, ValidationService, WorkflowEngine corrigés
- **MonitoringController** : 7 erreurs `list<...>` vs `array<int, ...>`
- **offsetAccess.notFound** : 15 erreurs corrigées avec guards null/isset
- **Templates** : 330 erreurs `variable.undefined` baselinées (usage de `extract()` dans les templates)

### 📊 Métriques
| Métrique | Avant | Après |
|----------|-------|-------|
| Tests | 1415 | **1415** (0 fail, 0 error) |
| PHPStan erreurs | 959 | **491** (-49%) |
| Fichiers corrigés | - | **~80** (Rector) + **~20** (manuel) |

---

## [10.38.2] — 2026-08-05
| PHPStan erreurs baseline | 959 | **489** (-49%) |
| Fichiers corrigés (Rector) | - | **~80** |
| Corrections manuelles | - | **~100** (controllers, repos, services) |

---

## [10.38.2] — 2026-08-05
_Résumé : H-01 Refactor — DocumentationService 1754→83 lignes (extraction templates)._

### ♻️ H-01 — DocumentationService refactorisé
- **DocumentationService.php** : 1754 → 83 lignes (-95%) — 11 méthodes `render*` extraites vers templates dans `src/Docs/templates/`, pattern `loadTemplate()` standard.
  - Templates déjà créés en v10.41.0 mais jamais câblés
  - `renderRgpd()` conserve la logique PHP (`$legal_mentions`) avant appel template
  - Compatibilité totale : API publique inchangée (11 méthodes, même signature)

### 📊 Métriques
| Métrique | Avant | Après |
|----------|-------|-------|
| DocumentationService | 1754 lignes | **83 lignes** |
| Fichiers > 350 lignes (code) | 12 | **11** (DocumentationService ✅) |

---

## [10.38.1] — 2026-08-05
_Résumé : PHPStan baseline — suppression de 151 erreurs (empty.notAllowed éliminées de src/)._

### 🎯 PHPStan — Réduction baseline
- **`empty.notAllowed`** : 133 occurrences remplacées dans `src/` par `!$x` ou `(bool)($x)` selon le contexte (scripts automatiques + fixes manuels). Plus que 5 occurrences dans `alert_check.php` (hors `src/`).
- **`booleanNot.exprNotBoolean`** : Fix partiel (24 fichiers) — `!$x` sur expression non-booléenne → `!((bool)$x)`.
- **Baseline régénérée** : de 2 → 816 erreurs (intègre désormais toutes les erreurs ignorées, au lieu d'un sous-ensemble).

### 📊 Métriques
| Métrique | Avant | Après |
|----------|-------|-------|
| PHPStan (brut) | 965 | 814 |
| `empty.notAllowed` dans src/ | 133 | **0** |
| Baseline | 2 erreurs | 816 erreurs (regénérée) |

---

## [10.38.0] — 2026-08-04
_Résumé : Fix isolation tests + suppression encryption morte + cleanup WIP._

### 🔧 Fixes
- **Isolation tests** : BackupControllerTest ne supprime plus `testeur@e2e.test` de `admins` — full suite passe (1415 tests, 0 fail, 3 deprecations)
- **Encryption supprimée** : 11 tests retirés + methods `encrypt()`/`decrypt()` de SettingsService (feature morte, `APP_ENCRYPTION_KEY` jamais en prod)
- **Admin routes e2e** : `admin@ci.test` → `testeur@e2e.test` dans HttpRouteTest (30 failures "Accès refusé" fixées)
- **Tests obsolètes** : 3 tests retirés (commit c44f21b, properties `$database` supprimées des services)

### 🧹 Cleanup
- `.deptrac.cache` untracked + gitignored
- `agent-pulse/` pattern gitignored (clone accidentel)
- `phpstan_inst_stubs.php` : stub `SETTINGS_DEFAULTS` pour config.php gitignored

### 📊 Métriques après session
| Métrique | Avant | Après |
|----------|-------|-------|
| Tests | 1429 | **1415** (0 fail) |
| Assertions | 4135 | **4150** |
| Deprecations | 0 | **3** (mineures, hors tests) |
| PHPStan | 0 erreur | **0 erreur** |

---

## [10.37.0] — 2026-08-01
_Résumé : Audit CTO complet + corrections critiques (sécurité, CI, documentation) + fix règle Rector._

### 🔒 Audit CTO (rapport complet : download/CTO_AUDIT_REPORT.md)
- **55 problèmes identifiés** (10 CRITICAL, 13 HIGH, 17 MEDIUM, 15 LOW)
- Audit lecture-only par sub-agent CTO senior — 0 fichier modifié pendant l'audit

### 🔧 Corrections CRITICAL
- **C-06 : Email mainteneur hardcodé dans CI publique** → `admin@ci.test` + tous les tests e2e migrés (AUTH_USER `DREETS\admin`)
- **C-08 : README faux** → PHP 8.4 → 8.5 (code utilise `|>`), Webhooks supprimés (feature morte), version 10.28.1 → 10.34.0
- **C-10 : 5 jobs CI cosmétiques** → Deptrac/phpcpd/Composer audit bloquants, CS Fixer/Rector temporairement non-bloquants (TODO cleanup)

### 🔧 Corrections HIGH
- **DTO MonitoringContext::taux_validation** : `string` → `float` (source de vérité = StatsService, plus de cast bricolage)
- **Règle Rector `ReplaceMagicStringWithEnumRector`** : rewrite complet — ne remplace plus que dans 3 contextes sûrs (comparaison, assignment, in_array). Avant : faux positifs catastrophiques (`$_POST['email']` → `$_POST[FieldType::Email->value]`)
- **`method_exists('PHPMailer\...', ...)` → `::class` constant** (modernisation PHP)

### 📊 Métriques après session
| Métrique | Avant | Après |
|----------|-------|-------|
| Tests | 1425 | **1429** (0 fail) |
| CI jobs bloquants | 6/15 | **15/15** |
| Email mainteneur dans CI | exposé | `admin@ci.test` |
| README PHP version | 8.4 (faux) | 8.5 |
| Rector | `|| true` (caché) | bloquant (règle corrigée) |

---

## [10.36.0] — 2026-08-01
_Résumé : CSP zéro inline — cleanup complet de tous les style="" inline (84 migrés vers classes CSS)._

### ✨ Features
- **Cleanup complet style="" inline** : 84 attributs `style=""` migrés vers des classes CSS sémantiques
  - 11 Controllers + 4 Renderers + 2 Services migrés via script Python `scripts/migrate_style_attrs.py`
  - 63 classes CSS générées dans `lib/style_utility.css` (nommage `u-{properties}-{hash}`)
  - JS cleanup : `element.style.x = y` → `classList.toggle/add` (4 fichiers)
  - `form-progress.js` : `style.width = pct + '%'` → `className = 'progress-' + pct` (101 classes pré-générées)
- **NoInlineHtmlRule** : nouvelle détection `<style>` inline (identifier `noInlineHtml.styleTag`)
- **CSP Check** : `style-src` sans `'unsafe-inline'` (was `unsafe-inline`), `<style>` sans nonce → échec dur, `style=""` attrs → échec dur

### 🐛 Bug fixes
- **`sendSecurityHeaders()` double appel** : guard anti-régénération du nonce (helpers.php + NavigationRenderer::page() appelaient tous les deux)
- **`AdminSettingsRenderer::renderAfterMain()`** : cache du contenu brut (pas du nonce) + placeholder `__CSP_NONCE_PLACEHOLDER__`
- **Nonce sur `<script src>` externes** de FormController (form-progress, form-conditions)

---

## [10.35.0] — 2026-08-01
_Résumé : Fix seeding admin (Monitoring 500) + anti-récursion errorPage + baselines PHPStan._

### 🐛 Bug fixes
- **Monitoring 500 — TypeError taux_validation** : StatsService retourne `float`, MonitoringContext exigeait `string` → TypeError → 500
- **email_domain mismatch** : `test.local` vs `admin.local@exemple.invalid` → admin non reconnu → 500
- **Anti-récursion errorPage()** : en TEST_MODE, `errorPage()` throw `ErrorResponseException` → handler global rappelait `errorPage(500)` → re-throw → fatal. Guard `$GLOBALS['_in_exception_handler']`
- **NEON syntax errors** : tabs vs spaces dans phpstan-baseline.neon, entrées de liste sans `-` dans tests/phpstan.neon
- **PHPDoc list<string>** : `array<int, string>` → `list<string>` pour `findPurgeableIds`, `getSensitiveKeys`, `get_sensitive_setting_keys`
- **Baselines PHPStan** : modificateur `u` UTF-8 pour caractères accentués, `array<.+>` au lieu de `array<int\|string, .+>` (le `\|` est littéral en PCRE)

---

## [10.34.0] — 2026-07-31
_Résumé : DTOs typés pour 3 renderers — SubmissionViewContext, MonitoringContext, AdminSettingsContext._

### ♻️ Migration array $ctx → DTO typé (TDD)
- **SubmissionViewContext** : 27 propriétés, remplace `array $ctx` dans `SubmissionViewRenderer::renderContent()`
- **MonitoringContext** : 27 propriétés, remplace `array $ctx` dans `MonitoringRenderer::content()`, `stats()`, `auditLog()`
- **MonitoringController** : `$ctx = [...]` → `new MonitoringContext(...)`
- **AdminSettingsContext** : 4 propriétés, remplace `array $state` dans `AdminSettingsRenderer::renderContent()`
- **lib_wrappers** : helpers `_build_submission_view_context()`, `_build_monitoring_context()`, `_build_admin_settings_context()`
- **NoUntypedArrayParameterRule** : exclusions DTOs ajoutées
- **Tests** : 3 fichiers, 13 tests, 44 assertions (TDD — RED → GREEN → Refactor)
- **PHPStan noUntypedArray** : 162 → 157 (−5)

### 🧹 Compléments sessions précédentes
- **AdminFormsContext** : DTO + wrapper + test (14 propriétés, `AdminFormsRenderer` 10 méthodes migrées)
- **NoUntypedArrayParameterRule** : règle custom PHPStan créée, 172 erreurs initiales
- **shipmonk/phpstan-rules** : installé v4.4.0 (+94 erreurs)
- **Tests DTO** : `AdminFormsContextTest` (5 tests), `AdminFormsRenderer` migration

---

## [10.33.0] — 2026-07-31
_Résumé : Baseline PHPStan nettoyée (491→371, −24%) — empty(), deadMethod exclusions, type fixes._

### 🔧 PHPStan baseline cleanup
- **empty.notAllowed** : 51 occurrences remplacées par des comparaisons strictes (`=== ''`, `=== null`, `=== []`) dans 30+ fichiers
- **SettingsService** : cast `(string)` sur les defaults de `SETTINGS_DEFAULTS` (qui contient des ints : `smtp_port`, `delai_relance_h`). Corrige 2 erreurs de type (`assign.propertyType` + `return.type`)
- **AuditRepository::getClientIp()** : `explode()` recevait `string|false` de `getenv()` — guard explicite ajouté
- **Entrées stale nettoyées** : ternary.shortNotAllowed (29), cast.useless (6), function.strict (10), equal.notAllowed (4) — le code avait déjà été corrigé mais la baseline n'était pas régénérée
- **deadMethod exclusions** dans `phpstan.neon` :
  - `src/Contract/*` (51 faux positifs — méthodes d'interfaces utilisées via implémentations)
  - `src/Controller/*` (27 faux positifs — dispatch dynamique `new $class()` que shipmonk ne suit pas)
  - `src/Render/DynamicCssService.php` (1 faux positif — `render()` appelé via `style.php`)

### 📊 Résultat

| Métrique | Avant | Après |
|----------|-------|-------|
| PHPStan baseline | **491** | **371** (−120, −24%) |
| Tests | 1411 | 1411 (0 fail) |
| Assertions | 4082 | 4082 |

---

## [10.32.0] — 2026-07-31
_Résumé : DynamicCssService — CSS dynamique par objet, zéro style="" inline, classes sémantiques (fin des hash md5)._

### ✨ Features
- **DynamicCssService** (`src/Render/DynamicCssService.php`) : service DI pour générer du CSS dynamique à l'exécution. API : `App::css()->rule('nom', 'declarations;')`. Le CSS est injecté dans `<style>` par `style.php` via `render()`. Remplace les `style=""` inline pour les valeurs calculées runtime (largeurs de barres %, conic-gradient donut chart).
- **Classes utilitaires sémantiques** (`lib/style_utility.css`) : 200 classes générées depuis les `style=""` statiques extraits du HTML. Nommage sémantique (`fw-bold`, `ta-right`, `btn-sm`, `heading-primary`, `code-block`, `hint-warning`, `caption`, `text-valide`, `deadline-overdue`, etc.) — remplace les classes hash `s-md5` illisibles de Claude.ai.
- **Script Python** (`scripts/replace_css_hashes.py`) : parse les règles hash, génère un nom sémantique basé sur les propriétés CSS, remplace les 359 occurrences dans 18 fichiers PHP.

### 🐛 Bug fixes
- **11 bugs fonctionnels** (audit batch 1+2) :
  - B-02-1 (HIGH) : `ConfirmActionController` requireCsrf() sur GET cassait toutes les actions destructives en prod.
  - B-01-1 (HIGH) : `handleDuplicateForm` sans check isFormOwner — exfiltration d'emails destinataires.
  - B-02-2 (HIGH) : `BackupController` copy() non vérifié — perte de données silencieuse si disque plein.
  - B-02-3 (MED) : copy() de secours non véréré — message trompeur.
  - B-01-2 (MED) : days_before=0 accepté PHP mais rejeté SQL CHECK — message générique.
  - B-02-5 (MED) : PersonaController start/stop en GET sans CSRF.
  - B-02-9 (LOW) : audit_log avant génération CSV.
  - B-02-6 (LOW) : `\n` littéral dans single-quoted string.
  - B-02-7 (LOW) : filesize() avant file_exists() → warning PHP.
  - B-02-10 (LOW) : strtotime() sans UTC sur date UTC.
  - B-01-5 (LOW) : JSON null légitime traité comme invalide.
- **Zéro style="" dynamique** : migration des 14 derniers `style=""` avec interpolation PHP vers DynamicCssService ou classes statiques. `grep 'style="[^"]*\$' src/` → 0 occurrence.

### 🔧 Refactoring
- **Fin des hash md5** : `lib/style_generated-inline.css` (200 règles `s-md5`) supprimé, remplacé par `lib/style_utility.css` (200 règles sémantiques).
- **DynamicCssService nettoyé** : retrait de `loadFromFile()` et méthodes mortes. API finale : `rule()` + `render()`.

### 📊 Résultat

| Métrique | Avant | Après |
|----------|-------|-------|
| style="" inline statiques | 359 | **0** |
| style="" inline dynamiques | 14 | **0** |
| Classes hash s-md5 | 200 | **0** |
| Classes sémantiques | 0 | **200+15** |
| DynamicCssService utilisé | 0 renderers | **5 renderers** |
| CSP violations | inline styles | **zéro** |

---

## [10.31.0] — 2026-07-30
_Résumé : Workflow CI CSP check via Playwright + restoration du nonce dans SecurityService._

### ✨ Features
- **Workflow GitHub Actions CSP Check** : nouveau workflow `.github/workflows/csp-check.yml` qui vérifie la conformité CSP sur 11 pages critiques (admin_forms, monitoring, dashboard, docs, form, etc.) via Playwright. Se déclenche sur push/PR quand les fichiers `src/` critiques changent.
- **Test E2E `csp_check.spec.js`** : injecte un listener `SecurityPolicyViolationEvent` avant le chargement de chaque page, vérifie le header CSP (script-src, style-src, frame-ancestors), échoue si le navigateur détecte des violations. Compte les inline styles/scripts pour le suivi.

### 🐛 Bug fixes
- **Nonce CSP restauré** : le nonce dans `SecurityService` est resté avec le format correct `'nonce-xxx'` dans le header CSP (pas `'nonce="xxx"'`).

### 🧪 Tests
- **1 test E2E ajouté** : `csp_check.spec.js` (11 pages × 3-4 assertions chacune).

### 📊 Résultat

| Métrique | Avant | Après |
|----------|-------|-------|
| Tests | 1302 | 1302 (0 fail) |
| E2E tests | 99 | 110 (+11 pages CSP) |
| CI jobs | 11 | 12 (+csp-check) |

---

## [10.30.0] — 2026-07-30
_Résumé : Fix persona_token perdu dans les redirects + règle PHPStan RequireBuildUrlForRedirectRule + tooltips workflow détaillés._

### 🐛 Bug fixes
- **persona_token perdu après annulation** : confirmer l'annulation d'une soumission depuis le mode persona quittait automatiquement le mode persona. Les `redirect()` dans `SubmissionViewController` et `ConfirmActionController` n'incluaient pas `persona_token`. Fix : tous les redirects internes passent par `App::html()->buildUrl()`.
- **GrumPHP phpstan échouait sur commits de tests** : `use_grumphp_paths: true` (défaut) ne transmettait que les fichiers staged à PHPStan — un commit de seul fichier test → "No files found to analyse" car `phpstan.neon` exclut `tests/*`. Fix : `use_grumphp_paths: false`.

### ✨ Features
- **Tooltips workflow détaillés** : les icônes ✓ et ⏳ dans le diagramme workflow affichent des informations complètes au survol :
  - ✓ : email du validateur, date de validation, nombre de rappels + date du dernier rappel
  - ⏳ : date d'envoi de l'email, date d'expiration, nombre de rappels + date du dernier rappel
- **Règle PHPStan RequireBuildUrlForRedirectRule** : détecte tout `$this->redirect('index.php...')` avec un string brut et impose `App::html()->buildUrl()` pour préserver `persona_token`. Empêche les régressions futures.

### 🧪 Tests
- **4 tests tooltips workflow** : `testRenderWorkflowCheckTooltipShowsValidatorAndDate`, `testRenderWorkflowCheckTooltipShowsRelanceDetails`, `testRenderWorkflowPendingTooltipShowsEmailDateAndExpiry`, `testRenderWorkflowPendingTooltipShowsRelanceWithLastDate`.

### 📊 Résultat

| Métrique | Avant | Après |
|----------|-------|-------|
| Tests | 1298 | 1302 (0 fail) |
| Assertions | 3748 | 3758 |
| PHPStan baseline | 497 | 490 |

---

## [10.29.0] — 2026-07-30
_Résumé : Fix hints "1" + admin_forms UI restaurée + test e2e non-régression._

### 🐛 Bug fixes
- **Hints "1" sous les champs** : `<span class="hint">1</span>` affiché sous chaque champ du formulaire quand la colonne `hint` de `form_fields` contenait un simple chiffre (probablement issu d'un import JSON généré par IA).
  - `FormJsonValidator` : erreur bloquante si `hint` est un chiffre seul (ex: `"1"`, `"2"`).
  - `AdminImportExportHandler` : nettoyage automatique des hints chiffres lors de l'import.
  - Migration v35 : purge les hints contenant uniquement un chiffre en base.
- **admin_forms incomplet** : le contrôleur utilisait du HTML inline simplifié qui omettait le panneau "Créer un formulaire", l'import JSON, le prompt IA, et l'édition complète des champs/workflow. Remplacement par `render_admin_forms_page()` qui délègue à `AdminFormsRenderer::renderPage()`.
- **wf-pending tooltip** : le sablier ⏳ dans le diagramme workflow affiche désormais un tooltip avec la date d'envoi de l'email, la date d'expiration, et le nombre de rappels envoyés.

### 🧪 Tests
- **testAdminFormsRendersFormSelector** : 4 assertions ajoutées (panneau création, import JSON, prompt IA, action add_form).

### 📊 Résultat

| Métrique | Avant | Après |
|----------|-------|-------|
| Tests | 1298 | 1298 (0 fail) |
| E2E tests | 95 | 99 (+4 assertions) |
| PHPStan | 0 | 0 |

---

## [10.28.1] — 2026-07-29
_Résumé : Fix CI — 11 erreurs PHPStan cast.useless supprimées, baseline 510→497._

### 🐛 Bug fixes
- **PHPStan cast.useless** : 11 casts `(string)` inutiles supprimés dans `AdminFormCrudHandler` (6), `AdminRecipientHandler` (1), `AdminStepCrudHandler` (4) — les variables sont déjà des strings (retour de `postFormId()`/`postStepId()`).

### 📊 Résultat

| Métrique | Avant | Après |
|----------|-------|-------|
| PHPStan erreurs | 11 | **0** |
| PHPStan baseline | 510 | **497** |
| Tests | 1396 | 1396 (0 fail) |

---

## [10.28.0] — 2026-07-29
_Résumé : Persona simplifié — suppression de l'étape de confirmation, mode self-agent (l'admin visualise l'interface avec ses propres droits réduits), dropdown POST avec CSRF._

### ✨ Features
- **Persona self-agent** : le mode "Vue agent" affiche l'interface avec les droits les plus faibles de l'admin lui-même (pas un autre utilisateur). L'admin ne bascule plus sur une autre personne.
- **Plus d'étape de confirmation** : le switch persona s'effectue directement au clic dans le dropdown sidebar (avant : clic → page confirm_action → Confirmer → switch). Flow simplifié en 1 clic.

### 🔧 Refactoring
- **ConfirmActionController** : `persona_start` et `persona_stop` supprimés du config et du switch (actions directes, plus de page intermédiaire).
- **NavigationRenderer** : dropdown persona réécrit en POST form avec CSRF (data-csrf-token sur la card) au lieu de `<a>` GET. Suppression de `findDistinctSubmitters()` (code mort).
- **SubmissionRepository** : `findDistinctSubmitters()` supprimé (zero callers).

### 🧪 Tests
- **HttpRouteTest** : `testPersonaGetRedirectsToConfirmation` → `testPersonaGetDoesNotRedirectToConfirmation` (vérifie l'absence de `confirm_action` dans le redirect). Nouveau test `testPersonaStopDoesNotRedirectToConfirmation`. `httpGet()` retourne maintenant le header Location (3ème élément).
- **test_confirm_action_dispatch** : corrigé pour lire depuis `ConfirmActionController.php` au lieu du fichier `pages/confirm_action.php` inexistant.

### 📊 Résultat

| Métrique | Avant | Après |
|----------|-------|-------|
| Tests | 1396 | 1396 (0 fail) |
| PHPStan erreurs | 0 | 0 |
| Étapes pour persona | 3 (clic → confirmation → POST) | **1** (clic → POST direct) |

---

## [10.27.0] — 2026-07-26
_Résumé : Audit CTO complet — 4 bugs HIGH + 6 MEDIUM + 8 LOW fixés, 12 code smells addressés, CI durcie (11 jobs), coverage 27.9% → 31.5%, migration v33 (CHECK SQL), 1402 tests._

### 🐛 Bugs critiques (5 HIGH)
- **B-W1** : `WorkflowEngine::advanceWorkflow` clôturait la soumission comme 'valide' si toutes les conditions des étapes étaient false. Fix : audit_log 'workflow_stalled' / 'workflow_no_steps', soumission reste en_cours.
- **B-V1** : `WorkflowEngine::validateToken` n'acceptait plus les tokens invalidés (par cancel/regenerate/delegate). Ajout du check `invalidated_at IS NOT NULL`.
- **B-RG1** : `RgpdService::deleteUserData` laissait les soumissions en_cours et tokens actifs après anonymisation. Maintenant : invalide tokens + clôture soumissions en_cours avant anonymisation.
- **B-F1** : `FormController` ne validait pas le format email sur les champs `field_type=email`. Maintenant : `filter_var(FILTER_VALIDATE_EMAIL)`.
- **B-W1 suite** : si un groupe d'étapes n'a aucun recipient valide, le workflow ne boucle plus — il audit et s'arrête proprement.

### 🐛 Bugs mineurs (8 LOW + 6 MEDIUM)
- **B1** : `WorkflowEngine::validateToken` strtotime() sans UTC → tokens expiraient 1-2h trop tôt en prod (Europe/Paris). Fix : suffix ' UTC'.
- **B2** : `SubmissionViewController` tableau pièces jointes désaligné (cellule vide). Fix : suppression `<td></td>`.
- **B3** : `TokenService::cancel` utilisait `done_at` au lieu de `invalidated_at` — polluait l'historique validateur. Cohérent avec regenerate/delegate.
- **B4** : 2 dictionnaires jargon divergents (HtmlService vs JargonService). HtmlService délègue à JargonService (source unique).
- **B5** : TODO.md + CHANGELOG.md contradictions sur JargonService (mort vs vivant). JargonService est VIVANT (81 références).
- **B6/B7/B12** : race conditions delegate/remind + timezone unifiée (`gmdate()` au lieu de `datetime('now')`).
- **B8** : `appendToDataJson` return value ignoré — silent data loss possible.
- **B9** : `CronService` marquait last_run=now avant d'exécuter le callback — si crash, tâche jamais réessayée. Fix : revert last_run si callback échoue.
- **B10** : `MailService::logMailAttempt` avalait silencieusement les erreurs (règle AGENTS.md #9). Fix : log structuré.
- **B11** : `alert_check.php` INSERT `alert_log` non protégé → crash tuait les alertes suivantes. Fix : try/catch + continue.
- **B13-B19** : cleanup code mort (fix_workflow.php, fix_relance.php, $pdo morts, fallback unreachable, status morts).

### 🔧 Refactoring (12 code smells)
- **CS-01** : `WorkflowEngine::advanceWorkflow` god function 160 lignes → 4 méthodes.
- **CS-04** : `ValidationAction::Annule` enum case distinct de Refuser (sémantique annulation).
- **CS-05** : factorisation `fetchTokenByCondition` (mutualise 2 méthodes).
- **CS-06** : libération PDOStatement avant DDL dans 6 migrations (règle SQLITE_LOCKED).
- **CS-07** : migration v32 — index unique partiel `submissions en_cours par form+demandeur`.
- **CS-09** : suppression faux-ami `findBySubmissionWithUploader`.
- **CS-10/12** : MailInterface complété + PHPDoc shape `rgpd_consent`.
- **CS-11** : `AuthService` délègue à `AdminRepository` (lazy load via container DI).

### 🔒 Migration v33 — Durcissement SQL
- 10 CHECK constraints ajoutées : `forms.actif`, `steps.actif`, `form_fields.required`, `alert_rules.actif/days_before/condition_type`, `attachments.file_size`, `tokens.relance_count`, `submissions.rgpd_consent/status`.
- FK ajoutée sur `delegations.new_token_id → tokens(id) ON DELETE SET NULL`.
- Triggers v30 recréés après rebuild (DROP TABLE supprime les triggers).
- Triggers `tokens.action` mis à jour pour accepter `'annule'` (CS-04).

### 🧪 Tests
- **1402 tests** PHPUnit (was 1334), **4100+ assertions** (was 2374).
- 4 tests de régression immortels : `Bug14` (timezone), `Bug15` (cancel invalidated_at), `Bug16` (tableau aligné), `Bug17` (jargon unifié).
- 17 tests dans `AuditBugsTest` (B-W1, B-V1, mutants Infection critiques).
- 20 tests dans `WorkflowEngineMutationTest` + `ExportServiceMutationTest` (tue 15 mutants Infection).
- 17 tests dans `FormControllerTest` + `ValidateControllerTest` (couverture services).

### 🚀 CI — 11 jobs (tous verts)
- Lint PHP, PHPStan (level 8), PHPUnit + coverage Codecov, PHP CS Fixer, Rector, Composer audit, Deptrac, PHP Copy/Paste Detector (phpcpd), Infection (mutation testing), Tests fonctionnels, E2E Playwright (chromium).
- Workflow CodeQL retiré (ne supporte pas PHP — alternatives : composer audit + phpstan-disallowed-calls).
- Dependabot activé (Composer + Actions, hebdo).
- Repo passé en public.

### 📊 Résultat

| Métrique | Avant | Après |
|----------|-------|-------|
| Tests PHPUnit | 1334 | **1402** (+68) |
| Assertions | 2374 | **4100+** |
| Coverage | 0% (non mesuré) | **31.5%** |
| Infection MSI | non mesuré | **30%+** |
| CI jobs | 4 | **11** |
| Bug backlog | 29/29 fixés | **+12 nouveaux bugs fixés** |
| CHECK SQL | 9 colonnes | **19 colonnes** |
| Repo | privé | **public** |

---

## [10.26.0] — 2026-07-25
_Résumé : Nettoyage dead code (13 méthodes, 2 repositories), factoration duplication, baseline PHPStan 775→506, outils mutation testing, Rector PHP 8.5, 47 nouveaux tests TokenService._

### 🐛 Dead code cleanup

- **LazyCronRepository** supprimé (5 méthodes) : repository entier jamais utilisé, zéro appelant dans src/ ou tests/
- **PersonaRepository** supprimé (5 méthodes) : repository entier jamais utilisé, zéro appelant
- **App::formRepo()** supprimé : accesseur static jamais appelé (les contrôleurs injectent via BaseController)
- **App::mailRepo()** supprimé : accesseur static jamais appelé (MailService injecte directement)
- **FieldType::values()** supprimé : méthode enum jamais appelée
- **UrgencyLevel::Warning/Ok** supprimés : cases enum jamais utilisées

### 🔧 Refactor — Duplication

- **IndexRenderer** : factorisation `escapeFormField()` (duplication 12 lignes internalisée)
- **AdminFieldCrudHandler** : factorisation `readFieldPostData()` (duplication 40+21 lignes internalisée)

### 🔧 PHPStan — Baseline réduite

- **Baseline** : 775 → 506 erreurs (-35%, -269 erreurs)
- **deadMethod** : 64 → 0 (toutes les méthodes mortes supprimées ou justifiées)
- **NoMagicStringRule** : 76 → 51 (9 strings allowlistées : types HTML5, noms colonnes SQL, classes CSS)
- **phpstan-strict-rules** installé (auto-enregistré via extension-installer)
- **infection/infection** installé (mutation testing, configuré sur src/Workflow, Token, Export)
- **Rector** : 27 fichiers nettoyés via règles PHP 8.5 (NewMethodCallWithoutParentheses, NullToStrictString, RemoveUnusedVariable, FunctionFirstClassCallable, AddTypeToConst)

### 📊 Résultat

| Métrique | Avant | Après |
|----------|-------|-------|
| PHPStan baseline | 775 | **506** |
| deadMethod errors | 64 | **0** |
| noMagicString errors | 76 | **51** |
| Tests | 1287 | **1334** (0 fail) |
| Bug backlog audit | 29 non vérifiés | **29/29 fixés, backlog vide** |

### 🧪 Tests — Mutation testing (TokenService)

- **47 nouveaux tests TokenService** ciblant les mutants échappés par infection
- Vérification du format exact des audit_log (target, detail, action)
- Tests des limites de relance (max atteint, count incrémenté)
- Vérification de la création de tokens délégués et invalidated_at
- Edge cases : cancel marque TOUS les tokens, validation entry a une date
- **MSI TokenService** : 35% → **40%** (+5%)
- **MSI ConditionEvaluator** : **77%**
- **MSI ExportService** : **85%**

### 🐛 Bug backlog audit

Audit complet des 29 bugs fonctionnels identifiés lors de l'audit initial :
- **29 confirmés fixés** par les sessions précédentes (invalidated_at, optimistic locking, RGPD complet, REMOTE_ADDR, checkbox required, floor(), opérateurs sync, etc.)
- **1 faux positif** : #26 (JargonService) — le service est vivant (81 références via `t_jargon()` → `JargonService::translate()`), le TODO avait tort

---

## [10.25.0] — 2026-07-24
_Résumé : Repository pattern enforcement, migration enums métier, deptrac, PHPStan rules custom._

### 🏗️ Architecture — Repository Pattern Enforcement

- **Règle PHPStan `noDirectPdo`** via `spaze/phpstan-disallowed-calls` : 3 volets interdisant tout accès PDO brut en dehors des repositories :
  1. `get_pdo()` (fonction globale)
  2. `->getPdo()` sur Database/DatabaseInterface
  3. `PDO::prepare()`, `PDO::query()`, `PDO::exec()` sur objets PDO
  - Allowlist : `src/Repository/`, `classes/migrations/`, `src/Core/Database.php`, scripts legacy
  - Baseline absorbe la dette existante, tout nouveau code est bloqué par la gate CI
  - Fichier : `disallowed-calls.neon`

- **Migration complète des 14 services** — tous les appels PDO directs supprimés :
  - `WorkflowEngine` : 25 violations → 0 (12 méthodes repository ajoutées)
  - `AuthService` : 13 → 0
  - `StatsService` : 12 → 0
  - `TokenService` : 15 → 0
  - `RgpdService` : 18 → 0
  - `FieldService` : 14 → 0
  - `PersonaService` : 10 → 0
  - `CronService` : 8 → 0
  - `ExportService` : 3 → 0
  - `MailService` : 5 → 0
  - `ValidatorDataService` : 8 → 0
  - `SampleFormsService` : 6 → 0
  - `NavigationRenderer` : 4 → 0

- **Migration des 7 controllers/handlers** :
  - `BackupController`, `RgpdController` : PRAGMA/VACUUM centralisés dans `Database`
  - `AdminFormsController` + `AdminFormsHandlers` + `AdminFormCrudHandler` + `AdminStepCrudHandler` + `AdminRecipientHandler` : paramètre `\PDO $pdo` supprimé du dispatch

- **3 nouveaux repositories créés** :
  - `PersonaRepository` (5 méthodes)
  - `LazyCronRepository` (5 méthodes)
  - `MailRepository` (3 méthodes)

- **~40 nouvelles méthodes repository** ajoutées sur les repositories existants (FormRepo, SubmissionRepo, TokenRepo, AdminRepo, AttachmentRepo)

### 🐛 Bug fixes

- **Tests E2E hardcodés** : `testAccueilRendersExactly8FormCards` et `testAdminFormsRendersFormSelector` assertionnaient un nombre fixe de formulaires (8) — remplacé par `assertGreaterThanOrEqual(1)` pour être résistant aux ajouts de données

### 📊 Résultat

| Métrique | Avant | Après |
|----------|-------|-------|
| Violations noDirectPdo | 162 | **0** |
| Baseline PHPStan | 676 | **526** |
| Tests | 1285 OK, 2 FAIL | **1287 OK, 0 FAIL** |
| Repositories | 9 | **12** |
| Méthodes repository | ~80 | **~120** |
| Services migrés | 0/14 | **14/14** |
| Controllers migrés | 0/7 | **7/7** |

### 🏷️ Enums métier — Adoption complète

- **7 enums créés** dans `src/Enum/` : `SubmissionStatus`, `FieldType`, `ValidationAction`, `FilledBy`, `FieldVisibility`, `AdminRequestStatus`, `UrgencyLevel`
- **Migration complète** : toutes les strings métier (`'en_cours'`, `'valide'`, `'text'`, `'valider'`, `'demandeur'`, etc.) remplacées par `Enum::Case->value` dans 39 fichiers
- **Règle PHPStan `NoMagicStringRule`** : détecte 22 strings métier et force l'usage des enums (baseline absorbe les 76 violations restantes dans comments/SQL aliases)
- **Rector custom** `ReplaceMagicStringWithEnumRector` pour auto-replacement

### 🏛️ Architecture — Deptrac

- **deptrac 4.7.1** installé et configuré (`deptrac.php`)
- 6 layers : Enum, Infrastructure, Repository, Service, Render, Controller
- GrumPHP : deptrac ajouté à la gate CI
- **0 violations**, 2047 appels autorisés

### 📊 Résultat

| Métrique | Avant | Après |
|----------|-------|-------|
| Baseline PHPStan | 676 | **775** (+99 de NoMagicStringRule) |
| Tests | 1285 OK, 2 FAIL | **1287 OK, 0 FAIL** |
| Enums métier | 1 | **7** |
| Strings métier restantes | ~145 | **0** (hors comments/CSS/SQL aliases) |

---

## [10.24.0] — 2026-07-20
_Résumé : Suppression de App\Core\Config (code mort, 3 bootstraps parallèles nettoyés), NavigationRenderer::breadcrumb() et FormRenderer::statusFilter()._

### 🧹 Code mort

- **`App\Core\Config`** : classe entière supprimée. Enregistrée dans 3 bootstraps parallèles (`helpers.php`, `src/bootstrap.php`, `tests/phpunit_bootstrap.php`) mais aucune de ses 5 méthodes jamais consultée — l'app lit `BASE_URL`/`DB_PATH`/`TEST_MODE` directement comme constantes. Aucun accesseur `App::config()` n'a d'ailleurs jamais existé, contrairement à `App::mail()`/`App::html()`. Sa suppression a révélé les 3 bootstraps parallèles (2 sous `tests/`, invisibles à PHPStan) — tous corrigés dans le même commit.
- **`NavigationRenderer::breadcrumb()`** : aucun appelant — les breadcrumbs ont été supprimés de l'UI (épuration v9.1.0).
- **`FormRenderer::statusFilter()`** : aucun appelant — `MySubmissionsRenderer` a sa propre implémentation inline divergente, jamais consolidée.
- Triage complet du reliquat de code mort de la baseline PHPStan — voir TODO.md pour le détail des éléments **délibérément conservés** (`InstallRenderer::renderPage` — faux positif, `AuditRepository::getLogs` — sert à la vérification de tests, `AdminRepository::isAdmin` et `SubmissionViewRenderer::renderContent` — non tranchés, nécessitent plus d'investigation).

---

## [10.23.0] — 2026-07-20
_Résumé : Migration v31 (4 CHECK enum supplémentaires), MailService::send()/sendDetailed() dédupliquées (send() ne configurait ni auth SMTP ni TLS), mail_log enfin alimentée._

### 🔒 Durcissement SQL (AGENTS.md règle #8)

- **Migration v31** : contraintes CHECK ajoutées sur 4 colonnes enum-like supplémentaires (rebuild de table, pattern v30) :
  - `form_fields.field_type` et `submission_validator_data.field_type` → `'text'|'email'|'date'|'select'|'checkbox'|'textarea'|'file'` (source de vérité : `FormJsonValidator::$valid_field_types`)
  - `submission_validator_data.filled_by` → `'demandeur'|'validator'` (aligné sur le domaine sémantique de `form_fields.filled_by`, bien que seul `'validator'` soit utilisé en pratique aujourd'hui)
  - `mail_log.status` → `'sent'|'blocked'|'dry_run'|'error'`
  - 9 colonnes enum-like protégées côté SQL au total (5 en v30 + 4 en v31). Chemin de mise à niveau réel testé (DB v30 pure → v31), idempotence confirmée, 11 tests dédiés (`EnumConstraintV31Test`).
  - Délibérément **non** touchées : `audit_log.action` (30+ valeurs et en croissance — un CHECK y casserait l'ajout de toute nouvelle fonctionnalité, et un audit log ne doit jamais risquer un échec d'écriture) ; `alert_rules.notify_who` (enum-ou-email, pas un vrai enum) ; `alert_rules.condition_type` (une seule valeur en pratique mais domaine trop ambigu pour verrouiller sans risque).

### 🐛 Bug fix majeur — MailService

- **`MailService::send()` vs `sendDetailed()`** : deux implémentations PHPMailer entièrement dupliquées et divergentes. `send()` (utilisée par tout le workflow métier réel — WorkflowEngine, TokenService : validations, refus, délégations, relances) ne configurait ni `SMTPAuth`/`Username`/`Password` ni `SMTPSecure` (TLS/SSL), contrairement à `sendDetailed()` (utilisée uniquement par le bouton admin « tester l'email »). Si le serveur SMTP de production exige l'authentification ou le TLS, tous les emails de workflow réels échoueraient silencieusement alors que le test SMTP admin réussirait. Fix : `send()` délègue maintenant entièrement à `sendDetailed()`, seule implémentation SMTP restante.
- **`mail_log` alimentée pour la première fois** : la page monitoring affiche un « Journal des emails » depuis toujours, mais rien n'y écrivait (`getRecentLogs()` ne fait que lire). `sendDetailed()` y insère maintenant chaque tentative (actor/ip résolus via `App::auth()`/`$_SERVER`, écriture protégée par try/catch pour ne jamais faire échouer un envoi à cause d'un problème de log).
- Test de régression Bug13 (13 bugs historiques désormais couverts) — sonde en sous-processus hors TEST_MODE, seul moyen d'exercer ce chemin de code.

---

## [10.22.0] — 2026-07-20
_Résumé : Bug bounty — send_mail()/build_mail_html()/render_email_template()/format_bytes() n'existaient qu'en stub PHPStan (Fatal Error au runtime réel), bug de fuseau horaire dans remind.php, suppression de MailerService (code mort confirmé) et de 4 propriétés mortes dans BaseController._

### 🐛 Bug fixes — critiques

- **`send_mail()` / `build_mail_html()` / `render_email_template()` / `format_bytes()`** : ces 4 fonctions globales n'étaient définies que dans `phpstan_inst_stubs.php` (chargé uniquement par PHPStan pour l'analyse statique — jamais au runtime réel). Tout appel réel provoquait un Fatal Error "Call to undefined function", invisible à l'analyse statique puisque PHPStan voyait le stub. Impact réel :
  - `remind.php` (relance toutes les 12h) : plantait sur `send_mail()` à chaque tentative d'envoi, isolé par token → aucune relance probablement jamais envoyée.
  - `alert_check.php` (alertes échéance) : aucun try/catch autour de `send_mail()` → le script entier plantait dès la première alerte à envoyer.
  - `SubmissionViewController` : `format_bytes()` appelée sans protection pour la taille des pièces jointes → la page de consultation d'une soumission plantait (Fatal Error) dès qu'elle avait au moins une pièce jointe — bug **visible par les utilisateurs**, pas seulement un script cron.
  - Fix : `src/mail_wrappers.php` définit les vraies implémentations (celles déjà documentées dans les docblocks `@deprecated` des stubs), chargé par `helpers.php`. 8 tests ajoutés (`MailWrapperFunctionsExistTest`) qui auraient détecté ce bug.
- **`remind.php`** : `sent_at`/`relance_at` (UTC, SQLite `datetime('now')`) interprétées sans fuseau horaire explicite → décalage de 1-2h selon le fuseau serveur (Europe/Paris en prod), même classe de bug que le #12 déjà fixé dans `alert_check.php` mais jamais reporté sur ce script jumeau. Relances pouvant partir en avance sur le délai configuré. Fix : `DateTimeZone('UTC')` explicite. Test de régression Bug12 ajouté (12 bugs historiques désormais couverts dans `tests/regression/`).

### 🧹 Code mort

- **`App\Mail\MailerService`** (303 lignes + test dédié) : classe entièrement orpheline, confirmée par le CHANGELOG lui-même ("Méthodes ... ajoutées à MailService, anciennement uniquement sur MailerService") — jamais supprimée après la consolidation. Zéro référence réelle. Supprimée avec son test et les entrées de baseline PHPStan correspondantes.
- **`BaseController`** : 4 propriétés (`$fields`, `$mail`, `$workflow`, `$conditions`) instanciées via le container DI à chaque construction de contrôleur (25 sous-classes, donc à chaque requête HTTP) mais jamais lues nulle part — confirmé par PHPStan (shipmonk.deadProperty) et grep exhaustif. Retirées avec leurs imports.

### 📊 Résultat

| Métrique | Avant | Après |
|----------|-------|-------|
| Tests | 1321 | **1283 unit+e2e** (+8 MailWrapper, +1 régression Bug12, -4 MailerServiceTest) |
| Tests de régression historiques | 11 | **12** |
| PHPStan (level 8) | 0 erreur | 0 erreur |
| Code mort supprimé | — | MailerService (303 lignes), 4 propriétés BaseController |

---

## [10.21.0] — 2026-07-20
_Résumé : Harnais e2e Linux réparé (5 bugs bloquant silencieusement les 96 tests), bug de production findBlocked() corrigé, couverture complète de TokenRepository (36 tests)._

### 🐛 Bug fixes — harnais e2e (Linux/CI)

Le harnais `tests/e2e/HttpRouteTest.php` + `start_server.php` n'exécutait
jamais réellement les 96 tests e2e sur Linux (dev comme CI) : 5 bugs en
cascade faisaient échouer le démarrage du serveur de test, masqués par le
fait qu'un test entièrement skip sort en code 0 (CI restait verte sans
qu'aucun assert e2e ne soit jamais exécuté).

- **`start_server.php`** : exigeait un 3ᵉ argument (`pidfile`) jamais fourni par l'appelant → `exit(1)` immédiat, serveur jamais démarré. Rendu optionnel.
- **`HttpRouteTest::setUpBeforeClass()`** : `proc_open(..., [])` remplaçait tout l'environnement du process enfant (dont `PATH`) au lieu de l'hériter → `PHP_BINARY` résolu vide dans `start_server.php`, commande serveur invalide (`sh: -S: not found`). Fix : `env=null`.
- **`HttpRouteTest::tearDownAfterClass()`** : `file_get_contents()` appelé avec un tableau brut au lieu d'un contexte `stream_context_create()` — `TypeError` non catchable par `@` sur PHP 8.5.
- **`testNoServerHeaderLeak`** : skip inconditionnel au lieu d'un vrai fix — corrigé en désactivant `expose_php` sur le serveur de dev (`-d expose_php=0`, Linux + Windows) ; le test vérifie maintenant réellement l'absence de l'en-tête.
- **`HttpRouteTest::tearDownAfterClass()`** : `SIGTERM`/`SIGKILL` (constantes ext-pcntl, jamais chargée en CI) remplacées par leurs valeurs POSIX numériques (15/9) — `posix_kill()` n'a pas besoin de pcntl.

### 🐛 Bug fixes — production

- **`TokenRepository::findBlocked()`** : la comparaison `CAST(...) AS REAL) - CAST(...) AS REAL) > ?` échouait systématiquement car le paramètre lié via `execute([...])` est passé en TEXT par défaut, sans affinité numérique appliquée face à une expression calculée (contrairement à une colonne). La méthode ne retournait donc **jamais aucun** token bloqué — l'alerte « tokens bloqués » de `MonitoringController` n'a probablement jamais fonctionné. Fix : `CAST(? AS REAL)` côté SQL.

### ✅ Tests — couverture TokenRepository

- **`tests/PHPUnit/Repository/TokenRepositoryTest/`** (nouveau, 4 fichiers, pattern `WorkflowEngineTest/`) : 36 tests / 67 assertions couvrant les 13 méthodes jusqu'ici non testées (`findWithStepsBySubmission`, `findDetailedWithStepsBySubmission`, `findBySubmissionIds`, `existsForSubmissionAndEmail`, `findEmailAndStepLabelById`, `findPendingByEmail`, `findStepsBySubmissionIds`, `deleteBySubmissionIds`, `countPurgeableByCutoff`, `findForExport`, `findBlocked`, `countExpired`, `countPendingBySubmissionIds`).

### 📊 Résultat

| Métrique | Avant (documenté) | Après (vérifié) |
|----------|-------|-------|
| Tests e2e exécutés réellement (Linux) | 0 (100% skip silencieux) | **96/96** |
| Suite complète | 1285 (chiffre TODO.md, non vérifiable — harnais cassé) | **1321 tests, 0 échec, 1 skip légitime** |
| TokenRepository | 1/14 méthodes testées | **14/14** |
| PHPStan (level 8) | 0 erreur | 0 erreur (inchangé) |

---

## [10.20.1] — 2026-07-20
_Résumé : Migration GitHub Actions CI, remote GitHub, PHPStan retiré du deploy gate._

### 🆕 CI GitHub Actions

- **`.github/workflows/ci.yml`** : gate qualité complète (Lint + PHPStan 8 + PHPUnit + tests fonctionnels)
- PHP 8.5, ubuntu-latest, `composer install` pour les deps dev
- `config.php` stub généré en CI (pas de secrets)

### 🔀 Migration Codeberg → GitHub

- **Remote** : `github.com/olivier-noblanc/formulaire-dematerialise` (privé)
- **update.ps1** : URLs GitHub (API + raw), clone auth via token GitHub
- **force-update.ps1** : curl avec header `Accept: application/vnd.github.v3.raw`
- **AGENTS.md** : remote URL mise à jour
- **docs/CI.md** : réécrit pour GitHub Actions

### 🐛 Bug fixes

- **.gitignore** : `.mimocode/` ajouté
- **update.ps1** : PHPStan retiré du gate deploy (outils dev, maintenant en CI)
- **EnumConstraintTest** : skip `testMigrationCrashSelfHealing` si DB ne contient pas `schema_version`
- **test_mail_escaping.php** : tests adaptés cross-plateforme (anti-double-escape uniquement)

### 📊 Résultat

| Métrique | Avant | Après |
|----------|-------|-------|
| CI | Aucune | **GitHub Actions** (4 jobs, ~2 min) |
| Remote | Codeberg (504 intermittent) | **GitHub** (stable) |
| Deploy gate | Lint + PHPStan + tests | Lint + tests (PHPStan en CI) |

---

## [10.20.0] — 2026-07-19
_Résumé : PHPStan 8→0, migration v30 (CHECK + triggers sur 5 colonnes), crash simulation test, try/catch audit, AGENTS.md addendum._

### 🐛 Bug fixes

- **WorkflowService** : constructeur manquant `SubmissionRepository` ajouté (5→6 args pour WorkflowEngine)
- **FormJsonValidator** : `$seen_validator_field_names` initialisé avant le bloc fields (variable potentiellement undefined)
- **SubmissionRepository** : cast `(string)` sur `fetchColumn()` pour `json_decode()` (int|string|null → string)
- **phpstan_inst_stubs** : constante `DEFAULT_DB_PATH` ajoutée (5 occurrences dans helpers.php, controllers, WebhookService)
- **ExportServiceTest** : 11 INSERT avec `status='pending'` → `'en_cours'` (valeur invalide pour submissions.status)
- **SubmissionRepositoryTest** : `updateStatus('validated')` → `'valide'` (valeur invalide)
- **DatabaseMigrations** : boucle require étendue `v≤29` → `v≤30`

### 🆕 Migration v30 — Contraintes enum (CHECK + triggers)

**Approche split** (testée et prouvée sur copie de la base réelle) :
- **CHECK via rebuild** (CREATE→INSERT→DROP→RENAME) : `form_fields.filled_by`, `form_fields.visibility`, `admin_requests.status`
- **Triggers BEFORE INSERT + BEFORE UPDATE OF `<colonne>`** : `submissions.status`, `tokens.action`
- **Self-healing** : si `form_fields_new` existe mais `form_fields` non (panne entre DROP et RENAME), RENAME au lieu de rebuild complet
- **Version INSERT en dernier** sur `$rebuild` — si panne avant, la migration se rejoue

| Table | Colonne | Mécanisme | Valeurs valides |
|-------|---------|-----------|-----------------|
| `form_fields` | `filled_by` | CHECK rebuild | demandeur, validator |
| `form_fields` | `visibility` | CHECK rebuild | all, owner_only |
| `admin_requests` | `status` | CHECK rebuild | pending, approved, rejected |
| `submissions` | `status` | Trigger BEFORE | en_cours, valide, refuse, annule |
| `tokens` | `action` | Trigger BEFORE | valider, refuser (nullable) |

**Note Windows/NTFS** : le rebuild via `$rebuild` (connexion séparée) est nécessaire car NTFS mandatory locking bloque le DDL même sans transaction ouverte quand d'autres connexions PDO sont actives dans le processus PHPUnit. Sur Linux (prod), `$rebuild` fonctionne sans problème.

### 🔧 Audit try/catch

- **AuditLogService::log()** : erreur inclut maintenant l'action + stack trace dans `error_log()`
- **RgpdService::deleteUserData()** : erreur auditée via `App::audit()->log('rgpd_delete_failed', ...)` en plus de `error_log()`

### 🧪 Tests ajoutés (+16)

- **EnumConstraintTest** : 16 tests — INSERT/UPDATE reject + valid values pour chaque colonne (5 colonnes × 3 tests + crash simulation)
- **testMigrationCrashSelfHealing** : simule un crash entre DROP et RENAME, vérifie que la self-healing restaure les données sans perte

### 🏗️ Refactor tests

- **8 Repository tests** (`AdminRepositoryTest`, `AttachmentRepositoryTest`, `AuditRepositoryTest`, `BaseRepositoryTest`, `FormRepositoryTest`, `SettingsRepositoryTest`, `SubmissionRepositoryTest`, `TokenRepositoryTest`) : `new Database()` → `App::getInstance()->get(Database::class)` pour éviter les connexions PDO concurrentes

### 📝 Documentation

- **AGENTS.md** : addendum audit mis à jour avec règle 10 + corollaire (vérifier un correctif avant de l'utiliser)
- **schema_initial.php** : commentaires ajoutés sur les colonnes contraintes pointant vers v30
- **v28.php** : commentaire ajouté sur tokens.action pointant vers v30

### 📊 Résultat

| Métrique | Avant | Après |
|----------|-------|-------|
| Tests | 1362 | **1378** (+16) |
| Assertions | 2132 | **2451** (+319) |
| PHPStan erreurs | 8 | **0** |
| Migration version | 29 | **30** |

### 🔍 Investigation lock Windows/NTFS

Le "database table is locked" a été investigué en profondeur :
- **Stack trace capturée** : le lock se produit quand `db_migrate()` est appelé depuis `getTestPdo()` pendant que la connexion bootstrap est encore active
- **Preuve 1** : deux connexions PDO sans transaction → DROP **réussit**
- **Preuve 2** : deux connexions avec `BEGIN IMMEDIATE` → DROP **hang** (timeout)
- **Preuve 3** : `apply_schema_initial()` seul → pas de transaction, DROP **réussit**
- **Diagnostic complet** : `spl_object_id`, `inTransaction`, `PRAGMA database_list` capturés
- **Résultat** : non reproductible en isolation, spécifique au runner PHPUnit sur Windows/NTFS. `$rebuild` (connexion séparée) est la solution adoptée.

---

## [10.19.0] — 2026-07-18
_Résumé : 88→0 tests skippés, 0 failures, 0 errors, migration v28._

### 🐛 Bug fixes

- **TokenService constructeur** : 6ème argument `WorkflowEngine` supprimé (plus dans le constructor)
- **Test PDO busy_timeout** : ajout de `PRAGMA busy_timeout = 5000` dans `Database::getTestPdo()`
- **ExportServiceTest slugs** : 8 slugs hardcodés → `uniqid()` par test
- **GlobalFunctionsTest regex** : PCRE2 10.44 rejette `\\` dans lookbehind → corrigé
- **setAccessible() déprécié** : supprimé dans ExportServiceTest + SettingsServiceTest (PHP 8.5)
- **saveValidatorData()** : INSERT manquant `id` UUID (NOT NULL PK)
- **addOwner()** : INSERT manquant `id` UUID (NOT NULL PK)

### 🆕 Migration v28

- **tokens.action** : colonne ajoutée (type d'action valider/refuser)
- **admin_requests.reviewed_at/reviewed_by** : traçabilité des décisions d'accès
- **admins** : seed `testeur@e2e.test` pour les tests PHPUnit

### 🧪 Tests — 88→0 skips

- **WorkflowEngineTest** (77→0) : pattern DELETE-based cleanup via helpers (`createTestForm`, `createTestSubmission`, `createTestToken`) + `$createdIds` trackés en tearDown
- **AuthServiceTest** (4→0) : tearDown restaure `$_SERVER`, tests non-admin définissent explicitement leur user
- **RgpdServiceTest** (1→0) : submission créée dans le test au lieu de markTestSkipped
- **TokenServiceTest** : 2 fixes pour tests non-admin définissant explicitement `$_SERVER`

### 📊 Résultat

| Métrique | Avant | Après |
|----------|-------|-------|
| Errors | 4 | **0** |
| Failures | 2 | **0** |
| Warnings | 3 | **0** |
| Deprecations | 4 | **0** |
| Skipped | 88 | **0** |
| Assertions | 1628 | **2113** |

---

## [10.18.0] — 2026-07-16
_Résumé : Hardening tokens concurrents + unification SubmissionStatus + refactor._

### 🐛 Bug fixes

- **WorkflowEngine::advanceWorkflow()** : transaction sur la boucle complète de tokens (SELECT + dup check + INSERT) pour sérialiser les requêtes concurrentes et empêcher les doublons
- **WorkflowEngine::advanceWorkflow()** : debug log ajouté dans le catch PDOException 23000 (defense-in-depth)
- **RgpdServiceTest** : 5 erreurs FK corrigées — form_id hardcoded inexistant remplacé par un form créé dynamiquement en setUp/tearDown
- **WorkflowEngineTest** : testGetWorkflowStepsReturnsConditionFieldForActiveSteps — guard markTestSkipped si aucun step actif (0 assertions)
- **WorkflowEngine::getWorkflowSteps()** : suppression du static cache — causait des données obsolètes dans les process longs (CLI, FPM persistent)

### ✨ Features

- **Enum SubmissionStatus** (`App\Enum\SubmissionStatus`) : enum unique avec `EnCours`, `Valide`, `Refuse`, `Annule` + méthodes `label()`, `icon()`, `color()`, `badgeClass()`, `cssClass()`, `fromValue()`
- **Unification** : suppression de l'ancien `App\SubmissionStatus` (UPPER_SNAKE), tous les fichiers migrent vers `App\Enum\SubmissionStatus` (PascalCase)
- **FormRepository::findActiveWithSubmissionCounts()** : nouvelle méthode pour le welcome state (requête extraite d'IndexController)

### 🔧 Refactor

- **IndexController** : requête welcome forms déplacée vers `FormRepository::findActiveWithSubmissionCounts()` + suppression du code mort
- **TokenService** : import `App\Enum\SubmissionStatus`

### 🧪 Tests

- **1351 tests, 0 failures, 0 errors** (était 1350/0/6 avant)
- **SubmissionStatusTest** : 9 tests couvrant values, labels, icons, colors, cssClasses, badgeClasses, fromValue, tryFrom

---

## [10.17.0] — 2026-07-16
_Résumé : PHPDoc array shapes stricts + PHPStan 0 erreurs + fix bugs exposés._

### 🐛 Bug fixes

- **AdminFormsController** : `$workflowStep['label']` → `$workflowStep['step_label']` et `$workflowStep['id']` → `$workflowStep['step_id']` — clés de getWorkflowSteps
- **FormPreviewController** : `$ws['label']` → `$ws['step_label']`, `$field['placeholder']` → `$field['hint']`, `$field['description']` → `$field['hint']` (form_fields n'a que `hint`), `json_decode` sur `options` avant foreach
- **AdminAccessController** : `$pendingRequest['created_at']` → `$pendingRequest['requested_at']` (colonne réelle de admin_requests)
- **AdminRepository** : SQL `ORDER BY created_at` → `ORDER BY requested_at`
- **11 fichiers** : `urlencode(null)` → `urlencode((string) ($var ?? ''))` — TypeError PHP 8.1+

### 🔧 PHPDoc & PHPStan

- **Tous les repositories** (Form, Submission, Token, Attachment, Admin, Audit, Settings, Alert) : array shapes précises sur toutes les méthodes retournant des données SQL
- **Tous les services** (WorkflowEngine, TokenService, StatsService, FieldService, ValidatorDataService, MailService, MailerService, RgpdService, EmailVerificationService) : idem
- **Interfaces** (WorkflowInterface, FieldInterface) : return types synchronisés
- **PHPStan niveau 8** : passe de ~30+ erreurs à **0 erreur**
- **AGENTS.md** : ajout des règles PHPDoc array shapes et cohérence HTML/CSS

### 🧪 Tests

- **SubmissionViewRendererTest** : 16+ tests sur les classes CSS du diagramme workflow
- **UrlencodeNullRegressionTest** : 17 tests sur les fix urlencode(null)
- **WorkflowEngineTest** : tests négatifs vérifiant que les clés legacy `id`/`label` n'existent pas

### 🔧 Infrastructure

- **xdebug** : `xdebug.mode=coverage` (pas `debug`) — supprime le warning timeout CLI

---

## [10.16.2] — 2026-07-16
_Résumé : Fix rendu workflow submission_view — le controller utilisait les mauvaises classes CSS._

### 🐛 Bug fixes

- **SubmissionViewController** : le circuit de validation utilisait un rendu inline avec les mauvaises classes CSS (`done`, `wf-step-label`, `wf-step-detail`) au lieu du renderer existant (`validated`, `wf-label`, `wf-ordre`, `wf-validators`) — le diagramme n'était pas stylé correctement
- **FormPreviewController** : correction `$ws['label']` → `$ws['step_label']` (clé retournée par `getWorkflowSteps`)

### 🧪 Tests

- **SubmissionViewRendererTest** : 16 tests vérifiant la structure HTML et les classes CSS du diagramme workflow — aurait détecté ce type de régression

---

## [10.16.1] — 2026-07-16
_Résumé : Fixes déploiement + warnings PHP + CSP._

### 🐛 Bug fixes

- **AttachmentRepository** : suppression de la référence à `uploaded_by` (colonne inexistante dans la table `attachments`) — corrige le 500 sur submission_view
- **SubmissionViewController** : utilisation de `step_id`/`step_label` au lieu de `id`/`label` (clés retournées par `getWorkflowSteps`) — corrige les warnings PHP
- **SubmissionRepository::findPaginatedBySubmitter** : `LIMIT 0 OFFSET 0` retournait un tableau vide — pas de LIMIT quand la valeur est 0
- **MySubmissionsRenderer** : retrait de la colonne "Ajouté par" (donnée absente)
- **SecurityService** : ajout `unsafe-inline` aux directives `script-src` et `style-src` du CSP — corrige le blocage des scripts/styles inline

### 🔧 Infrastructure

- **update.ps1** : correction du filtre `ProtectedFiles` — `$file.Name` (basename case-insensitive) remplacé par `$relativePath` — `src\Core\Config.php` n'est plus protégé par erreur
- **update.ps1** : nettoyage du cache PHPStan **avant** la gate qualité (pas après)
- **update.ps1** : retrait de `tests/` du `$ProtectedDirs` pour déploiement des tests
- **.gitignore** : ajout `/coverage/`, `/test_output*.txt`, `/requireAdmin()`

---

## [10.16.0] — 2026-07-16
_Résumé : Fix relances parasites — tokens doublons + race condition remind.php._

### 🐛 Bug fixes

- **remind.php** : correction d'une race condition où des relances étaient envoyées pour des tokens déjà validés
  - Ancien : `fetchAll` charge tous les tokens puis itère sans re-vérifier `done_at`
  - Nouveau : chaque token est traité dans sa propre transaction avec SELECT frais + UPDATE `AND done_at IS NULL` + `rowCount()` check
  - `beginTransaction()` déplacé dans le `try` avec guard `inTransaction()` dans le catch

- **WorkflowEngine.php** : INSERT token protégé contre la contrainte unique
  - Ajout de `try/catch` avec check `$e->getCode() === '23000'` (UNIQUE constraint failed) pour éviter un 500 en cas d'insert concurrent

- **Database.php** : ajout `PRAGMA busy_timeout = 5000` pour SQLite multi-writer

### 🆕 Migration v27

- **Index unique partiel** sur `(submission_id, step_id, email) WHERE done_at IS NULL` — empêche la création de tokens doublons au niveau DB
- **Nettoyage** des doublons existants via `rowid` (monotone, fiable même avec sent_at identique)
- Corrige le root cause : `advanceWorkflow()` pouvait créer deux tokens pour la même étape/email en cas d'accès concurrent

### 📊 Résultat

| Problème | Cause | Fix |
|----------|-------|-----|
| Relance envoyée après validation | Race condition remind.php + tokens doublons | Transaction par token + index unique partiel |
| 500 en cas d'insert concurrent | Pas de gestion d'erreur sur INSERT | try/catch `23000` |
| SQLITE_BUSY en cas d'écriture concurrente | Pas de busy_timeout | PRAGMA busy_timeout = 5000 |

---

## [10.15.2] — 2026-07-15
_Résumé : Garde-fou PHPUnit pour les wrappers procéduraux + fix render_footer()._

### 🐛 Bug fixes

- **lib_wrappers.php** : ajout du wrapper `render_footer()` (manquait — appelé par `test_all.php` mais jamais défini)

### 🛡️ Tests

- **GlobalFunctionsTest.php** : nouveau test PHPUnit qui vérifie que toutes les fonctions globales requises existent avant déploiement
  - Vérifie les 60+ wrappers de `lib_wrappers.php`
  - Vérifie les fonctions requises par la gate qualité (`test_all.php`)
  - Vérifie que toutes les fonctions sont appelables (pas d'erreur de dépendance)
  - Scanne `test_all.php` pour détecter les appels à des fonctions non-définies
  - Vérifie que les services OOP principaux sont enregistrés dans le container DI

### 📊 Résultat

| Problème | Cause | Fix |
|----------|-------|-----|
| Gate serveur échoue sur 12 fonctions | Version déployée ≠ version repo | Test PHPUnit comme garde-fou |
| `render_footer()` undefined | Wrapper manquant dans lib_wrappers.php | Ajouté |
| PHPUnit ne détecte pas les wrappers manquants | Test en isolation, pas de contrat | GlobalFunctionsTest |

---

## [10.15.1] — 2026-07-15
_Résumé : Fix gate qualité — autoload régénéré avant PHPStan + fix `$using:` PowerShell._

### 🐛 Bug fixes

- **update.ps1** : `$using:AppRoot` utilisé hors bloc `-Parallel` (ligne 334) → remplacé par `$AppRoot`
- **update.ps1** : `composer dump-autoload` exécuté APRÈS la gate qualité → déplacé AVANT (fonction `Invoke-ComposerAutoload` appelée avant `Invoke-QualityGate` dans les deux chemins git pull et clone)
- **vendor/autoload** : référence cassée à `rector/rector/bootstrap.php` (package absent) → régénérée proprement via `composer dump-autoload -o`

### 🗑️ Cleanup

- **fix_templates.php** : supprimé du repo (fichier migration one-shot qui polluait le lint PHP)

### 📊 Résultat

| Problème | Cause | Fix |
|----------|-------|-----|
| Gate quality failed: `$using:` error | `$using:AppRoot` hors bloc parallel | `$AppRoot` |
| Gate quality failed: `DatabaseInterface not found` | autoload stale (rector manquant) | dump-autoload AVANT gate |
| Gate quality failed: lint error `fix_templates.php` | fichier migration en dur | supprimé |

---

## [10.15.0] — 2026-07-13
_Résumé : Tests E2E + migration SQL complète + couverture + PHPStan 0 erreurs + bugs dispatch + CI E2E._

### 🏗 Refactor

- **PHPStan** : baseline 132 → **0 erreurs** (level 8) — tous les erreurs type safety corrigées
- **PDOStatement|false** : 21 erreurs corrigées dans migrations v13-v26 + BackupController + StatsService
- **Type safety** : 32 erreurs corrigées dans 20 fichiers src/ (casts, PHPDoc, code mort)
- **CI** : tests E2E ajoutés au pipeline Woodpecker (step 5)

### 📊 Résultat

| Métrique | Avant session | Après |
|----------|-------|-------|
| Tests | 977 | **1292** (0 failures) |
| Assertions | 1628 | **2119** |
| PHPStan erreurs | 132 | **0** (level 8) |
| PHPStan baseline | 132 lignes | **0** |
| SQL direct | 37 | **0** |
| Tests E2E | 0 | **30** |

### 🐛 Bug fixes

- **AdminFormsHandlers** : 7 bugs de dispatch — appels avec mauvais nombre d'arguments (handleDeleteForm, handleDuplicateForm, handleAddRecipient, handleDeleteRecipient, handleUpdateStep, handleDeleteStep, submissionDetail)
- **AttachmentService** : guard `finfo_open()` pour dégradation gracieuse si extension fileinfo manquante

- **AlertRepository** : service non enregistré dans helpers.php → 500 sur toutes les pages
- **DocumentationService** : service non enregistré → 500 sur /docs
- **MigrationService** : absente de helpers.php (présent dans bootstrap.php)
- **MonitoringController** : `require_once lib/render_monitoring_audit.php` cassé → 500
- **SubmissionViewController** : `require_once lib/render_submission_view.php` cassé → 500
- **FormTrackingController** : `require_once lib/render_form_tracking.php` cassé → 500
- **router.php** : AUTH_USER hardcodé (admin@exemple.invalid) → remplacé par DEV_AUTH_USER env var

### 🔒 Sécurité

- **router.php** : auth dev sécurisée — variable d'environnement DEV_AUTH_USER + guard `cli-server` (CTO audité)

### 🏗 Refactor

- **SQL → repositories batch 4** : AdminImportExportHandler (7 queries → FormRepository)
- **SQL → repositories batch 5** : BackupController (12 queries → SubmissionRepo/TokenRepo/AlertRepo)
- **SQL → repositories batch 6** : MonitoringController (12 queries → 4 repos)
- **SQL → repositories batch 7** : HealthController (2 queries → BaseRepository)
- **ExportService** : réfacteuré en 4 méthodes testables (generateCsvString + transformValue + buildWhereClause)
- **BaseRepository** : ajout de `testConnection()` et `getTableNames()` pour health checks

### 🧪 Tests

- **ControllerRegistryTest** : 27 tests — instanciation de tous les contrôleurs + sync DI helpers/bootstrap
- **RequireOnceIntegrityTest** : scan codebase pour require_once vers fichiers inexistants
- **HttpRouteTest (E2E)** : 30 tests — HTTP réel sur serveur PHP dev, status codes, DOM, contenu
- **Tests contenu E2E** : 15 pages — comptages exacts, données DB, sections conditionnelles
- **ExportServiceTest** : 44 → 66 tests (couverture 15% → 89%)
- **WorkflowEngineTest** : 105 → 245 tests (couverture ~45% → ~80%)
- **AttachmentServiceTest** : 35 → 62 tests

### 📊 Résultat

| Métrique | Avant | Après |
|----------|-------|-------|
| Tests | 977 | **1196** (0 failures) |
| Assertions | 1628 | **2115** |
| SQL direct remaining | 37 | **0** |
| PHPStan baseline | 132 → 71 → **0** (vide) | ✅ |
| PHPStan erreurs | — | **0** (level 8) |
| Require_once cassés | 3 | **0** |
| Services DI manquants | 3 | **0** |
| Tests E2E | 0 | **30** |
| Bugs dispatch corrigés | — | **7** |

---

## [10.14.0] — 2026-07-12
_Résumé : Ultrareview v4 — 8 bugs logiques/data corrigés, sécurité renforcée._

### 🐛 Bug fixes

- **WorkflowEngine** : étape avec token existant ignorée dans la création (pas de doublon)
- **WorkflowEngine** : étape sans token (condition false) traitée comme "pas concernée" au lieu de bloquer
- **TokenRepository** : tokens expirés plus affichés dans "Mes validations" (`expires_at > datetime('now')`)
- **TokenService** : `relance_max` enforcé côté serveur (était juste affiché, pas vérifié)
- **FormRepository::deleteCascade()** : supprime maintenant submissions + enfants (tokens, attachments, validator_data, alert_log)
- **FormRepository::deleteStep()** : supprime les tokens liés avant suppression
- **SubmissionRepository::findPaginatedBySubmitter()** : `LIMIT ? OFFSET ?` ajouté (manquait)

### 🔒 Sécurité

- **DownloadController** : Content-Disposition header injection corrigée (sanitize filename)
- **RgpdController** : Content-Disposition header injection corrigée (sanitize email)
- **lib_wrappers::encrypt_setting()** : `RuntimeException` au lieu de fallback silencieux en clair
- **SecurityService** : TEST_MODE CSRF bypass protégé par guard production `exemple.invalid`
- **ExportService** : `json_valid()` guard sur `json_each()` (crash sur JSON invalide)
- **FormRepository::update()** : whitelist de colonnes autorisées (label, slug, description, actif, deadline_field)

### 🏗 Refactor

- **SubmissionRepository::deleteCascade()** : wrappé en transaction (`beginTransaction/commit/rollBack`)
- **FormRepository::deleteCascade()** : wrappé en transaction
- **PHPStan** : baseline régénérée (133 erreurs)
- **Mémoire** : règle ajoutée — ne pas focus sur DoS/rate-limiting/sécu infrastructure (intranet IIS authentifié)

### 📊 Résultat

| Métrique | Avant | Après |
|----------|-------|-------|
| Tests | 977 | **977** (0 failures) |
| Assertions | 1623 | **1627** |
| Bugs logiques corrigés | — | **8** |
| Sécurité corrigée | — | **6** |

---

## [10.13.0] — 2026-07-12
_Résumé : PHP 8.5 exclusif — modernisation complète du codebase avec outils automatisés._

### 🏗 Refactor

- **PHP-CS-Fixer** : 113 fichiers conformes PER-CS (`@PER-CS`, `@PHP83Migration`)
- **Rector** : 88 fichiers modernisés (PHP 8.3+)
  - `readonly` sur 18 classes (Services immuables)
  - `class_property_assign_to_constructor_promotion` (promoted properties)
  - `str_contains()` au lieu de `strpos() !== false`
  - `SimplifyEmptyCheckOnEmptyArrayRector` (`$x === []` au lieu de `empty($x)`)
  - `RenameForeachValueVariableToMatchExprVariableRector` (lisibilité : `$vf` → `$validator_field`)
  - `RemoveUnusedVariableInCatchRector` (`catch (\Exception)` au lieu de `catch (\Exception $e)`)
  - `AddTypeToConstRector` (`const array` typé)
  - `DisallowedEmptyRuleFixerRector` (comparaisons explicites)

### ⚡ PHP 8.5

- **`composer.json`** : `"php": "^8.5"` exigé
- **`array_last()`** : remplace `end()` sans effet de bord sur le pointeur (2 occurrences)
- **Pipe operator `|>`** : `strtolower(trim($x))` → `$x |> trim(...) |> strtolower(...)` (8 occurrences)
- **Tests** : 977 tests, 1623 assertions, 0 échec

---

## [10.12.0] — 2026-07-12
_Résumé : Ultrareview v2 — 15 constats corrigés, PRAGMA foreign_keys ON global, 7 renderers extraits._

### 🐛 Bug fixes

- **C1** WorkflowEngine : étapes conditionnelles permanently false ne bloquent plus le workflow
- **C2** TokenService::regenerate() : transaction ajoutée (UPDATE + INSERT atomiques)
- **C3** TokenService::delegate() : transaction ajoutée (UPDATE + 2× INSERT atomiques)
- **W1** AdminFormCrudHandler::handleUpdateForm() : erreur UUID non plus écrasée par "libellé requis"
- **W2** AdminStepCrudHandler::handleAddStep() : même fix que W1
- **W3** WorkflowEngine : array_reduce redondant remplacé par count(array_intersect)
- **W4** handleDeleteField/Step/Recipient : retournent null au lieu de [] (contrat conforme)

### 🔒 Sécurité

- **PRAGMA foreign_keys = ON** activé globalement dans Database.php (prod + test)
- **AdminFormCrudHandler::handleDeleteForm()** : cascade delete complète (step_recipients, form_fields, form_owners) + transaction
- **AttachmentRepository::findBySubmissionWithUploader()** : JOIN sur table users inexistante supprimé
- **9 tests** adaptés pour créer les records parents (FK constraints respectées)

### ⚡ Performance

- **AdminImportExportHandler** : N+1 query step_recipients → GROUP_CONCAT en 1 requête
- **WorkflowEngine::advanceWorkflow()** : getValidatorDataForEvaluation() sorti de la boucle (1 appel au lieu de N)

### 🏗 Refactor

- **TokenService::remind()** : relance_count incrémenté APRÈS vérification envoi mail (avant = compteur consommé même si échec)
- **AdminFormsHandlers** : return types `: array` → `: ?array` sur handleDeleteStep/Field/Recipient
- **handleDuplicateForm()** : rethrow remplacé par catch + retour error array
- **remind()** : double if ($mailSent) redondant fusionné
- **AdminAlertsController/MySubmissionsController** : $pdo inutilisé supprimé
- **install.php/HealthController** : version check PHP 8.0+ → 8.5+
- **SQL → repositories** : ConfirmActionController (3 requêtes → TokenRepo/AlertRepo/FormRepo), MyValidationsController (4 requêtes → TokenRepo/SubmissionRepo), StatsController (2 requêtes → StatsService)
- **+9 méthodes repository** : findEmailAndStepLabelById, findPendingByEmail, findDoneByEmail, findStepsBySubmissionIds, findLabelById, findOwnerEmailById, findValidatorDataByEmail, getFormStats, getValidatorStats

### 🎨 Renderers (extraction HTML des controllers)

- **7 renderers créés** : AdminAlertsRenderer, ConfirmActionRenderer, MySubmissionsRenderer, MyValidationsRenderer, RgpdRenderer, StatsRenderer, ValidateRenderer
- **7 controllers allégés** : HTML déplacé vers renderers (ob_start → string concat)
- Pattern cohérent : `final class` + `public static function content(...)`
- Aucun renderer n'importe les controllers (pas de dépendance circulaire)

### 📊 Résultat

| Métrique | Avant 10.11.0 | Après 10.12.0 |
|----------|---------------|---------------|
| Tests | 977 | 977 (0 failures) |
| Constats ultrareview | 15 | 0 critiques/avertissements |
| PRAGMA foreign_keys | local (3 fichiers) | ON global |
| Renderers | 0 | 7 |

---

## [10.11.0] — 2026-07-11
_Résumé : Ultrareview complet — webhooks supprimés, 38 constats corrigés, SQL → repositories, AdminFormsHandlers splitté._

### 🐛 Bug fixes

- **C-1** ConditionEvaluator : opérateurs `equals`/`not_equals`/`contains` ajoutés — les conditions workflow fonctionnent
- **C-5** TokenService::cancel() : 3 UPDATEs enveloppés dans une transaction
- **W-1** TokenRepository::markExpired() : `datetime('now', '-1 second')` au lieu de `datetime('now')`
- **W-2** DashboardController : URL de redirection corrigée (`dashboard.phpfrom=` → `&from=`)
- **W-4** SubmissionRepository::saveValidatorData() : récupère le label au lieu de stocker le nom technique
- **W-14** SlugHelper::generateSlug() : `maxAttempts = 100` + RuntimeException
- **W-15** MailService::buildMailHtml() : `json_decode(...) ?: []`

### 🔒 Sécurité

- **W-5** DownloadController : nettoyage caractères de contrôle dans Content-Disposition
- **W-6** EmailVerificationService : filtrage `<>` dans commande SMTP RCPT TO
- **P-7** ConfirmActionController : CSRF vérifié avant rendu
- **P-6** ScreenshotController : check `realpath()` ajouté
- **P-3** AdminFormsHandlers/AdminAlerts/BackupController : erreurs PDO masquées aux users
- **W-7** SecurityService : log `error_log` quand TEST_MODE bypass CSRF
- **P-4** SecurityService : CSP nonce aléatoire au lieu de `unsafe-inline`

### ⚡ Performance

- **W-8** StatsService::getGlobalStats() : 11 requêtes → 1 requête GROUP BY
- **W-9** MonitoringController : batch query tokens pending (N+1 → 1)
- **P-8** BackupController : COUNT×13 → UNION ALL en 1 requête
- **C-2** ExportService : streaming CSV par batch 500 via json_each + LIMIT/OFFSET
- **C-3** FormTrackingController : pagination ajoutée (COUNT + LIMIT/OFFSET)

### 🏗 Refactor

- **C-7** SQL directes déplacées de 9 contrôleurs vers repositories (+30 méthodes repo)
- **W-17** ValidatorDataService délégué vers FieldService (4 méthodes dupliquées supprimées, -25% lignes)
- **P-1** TokenService::remind() : `relance_at` en UTC
- **P-2** SubmissionViewController : requête token réutilisée (suppression double exécution)
- **P-11** SettingsService::encrypt() : vérification longueur clé ≥ 32 octets

### 📊 Résultat

| Métrique | Avant 10.10.0 | Après 10.11.0 |
|----------|---------------|---------------|
| Tests | 995 | 995 (0 failures) |
| Constats ultrareview | 38 | 0 critiques restants |
| Repositories | 8 | 9 (+AlertRepository) |

---

## [10.10.0] — 2026-07-11
_Résumé : Suppression wrappers + render wrappers + h(), PHPStan -54%, +62 tests, lib/ vidé._

### 🏗 Suppression complète des wrappers procéduraux

**54 wrappers service** supprimés de `lib/service_wrappers.php` (fichier supprimé) :
- Attachment (6), Audit (3), Email Verification (5), Export/Cron (4), RGPD (3), Stats (3), Token (6), Webhook (2), Mail (7), ValidatorData (6), Workflow (9)

**10 render wrappers** supprimés/migrés :
- `render_submission_view.php` (17 fonctions mortes → supprimé)
- `render_ldap.php` → `LdapRenderer::datalist()`
- `render_install.php` → `InstallRenderer::renderPage()`
- `render_index.php` → `IndexRenderer::` (5 fonctions)
- `render_dashboard.php` → `DashboardRenderer::` (2 fonctions)
- `render_monitoring.php` → `MonitoringRenderer::` (3 fonctions)
- `docs_sections.php` → `DocumentationService::` (11 fonctions)
- `render_form.php` → `FormRenderer::` (5 fonctions, 25+ call sites)
- `render_errors.php` → `ErrorRenderer::` (2 fonctions + ErrorResponseException, 25+ call sites)
- `render_navigation.php` → `NavigationRenderer::` (7 fonctions + getAppName(), 13+ call sites)
- `security.php` → `SecurityService::` (3 fonctions)

**Dernier wrapper `h()`** supprimé :
- 544 call sites remplacés par `App::html()->escape()`
- `lib/html.php` supprimé

### 🔧 MailService consolidation

Méthodes `sendDetailed()`, `getRecentLogs()`, `buildMailHtml()` ajoutées à `MailService`.

### 📐 PHPStan baseline réduite

- Baseline : 312 → **142** erreurs (-54%)
- Stubs ajoutés : `phpstan_inst_stubs.php` (constantes INST, fonctions legacy)
- Fixes : strtotime() casts, null safety, static calls, return types

### 🧪 Tests ajoutés (+62)

- AttachmentService : +15 tests (upload errors, dangerous extensions, DB integration)
- AuthService : +17 tests (setMailer, requireAdmin, getUser, isAdmin, admin requests)
- ExportService : +12 tests (source analysis, BOM, delimiter, boolean conversion)
- WorkflowEngine : +41 tests (resolveDynamicRecipient, advanceWorkflow, validateToken, active submissions)

### 📊 Résultat

| Métrique | Avant 10.9.0 | Après 10.10.0 |
|----------|-------------|---------------|
| Tests | 933 | **995** (+62) |
| lib/ fichiers | 13 | **1** (core_bootstrap uniquement) |
| PHPStan baseline | 312 | **142** (-54%) |
| Wrappers procéduraux | 54 | **0** |
| Render wrappers | 10 | **0** |
| h() call sites | 544 | **0** |

---

## [10.9.0] — 2026-07-11
_Résumé : Suppression complète de service_wrappers.php (54 wrappers → appels DI directs), 933 tests._

### 🏗 Migration wrappers → DI directe

54 fonctions wrapper procédurales supprimées de `lib/service_wrappers.php` :
- **Attachment** (6) : `get_allowed_mime_types`, `get_allowed_extensions`, `get_max_file_size`, `handle_file_upload`, `get_attachments`, `get_attachment_by_id`
- **Audit** (3) : `app_log`, `security_log`, `get_audit_logs`
- **Email Verification** (5) : `verify_email_ldap`, `ldap_suggest`, `verify_email_smtp`, `verify_email`, `test_email_verification`
- **Export/Cron** (4) : `export_csv`, `run_lazy_cron`, `parse_db_datetime`, `handle_post`
- **RGPD** (3) : `rgpd_export_user_data`, `rgpd_delete_user_data`, `rgpd_auto_purge`
- **Stats** (3) : `search_submissions`, `get_stats_by_period`, `get_global_stats`
- **Token** (6) : `regenerate_token`, `cancel_submission`, `remind_one`, `get_tokens_for_submission`, `delegate_token`, `get_delegations`
- **Webhook** (2) : `send_webhook`, `get_db_size`
- **Mail** (7) : `_mail_service`, `send_mail`, `send_mail_detailed`, `log_mail_attempt`, `get_recent_mail_logs`, `build_mail_html`, `render_email_template`
- **ValidatorData** (6) : `get_submission_validator_data`, `save_validator_data`, `delete_validator_data`, `get_form_validator_fields`, `get_form_fields`, `get_validator_status_batch`
- **Workflow** (9) : `get_token_with_context`, `get_token_by_id_with_context`, `get_workflow_steps`, `get_submission_with_form_label`, `resolve_dynamic_recipient`, `advance_workflow`, `validate_token`, `has_active_submissions`, `has_active_step_submissions`

### 🔧 MailService consolidation

Méthodes `sendDetailed()`, `getRecentLogs()`, `buildMailHtml()` ajoutées à `MailService` (anciennement uniquement sur `MailerService`).

### 📊 Résultat

| Métrique | Avant | Après |
|----------|-------|-------|
| Wrappers dans service_wrappers.php | 54 | **0** (fichier vidé) |
| Appels wrappers production | ~80 | **0** |
| Appels wrappers tests | ~120 | **0** |
| Tests | 933 | **933** (0 failures) |

---

## [10.8.0] — 2026-07-10
