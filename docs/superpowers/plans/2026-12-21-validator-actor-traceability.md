# Traçabilité dédiée de l’acteur validateur réel — Implementation Plan

> **STATUT (2026-12-22) : SUPERSEDED pour ses clauses permissives.**
> La référence de comportement est portée par les **artefacts stricts**
> `docs/superpowers/plans/2026-12-21-strict-v51/` (`v51_validator_actor_traceability.php.txt`,
> `MigrationV51ValidatorActorTest.php.txt`). Décisions figées :
> - la migration v51 échoue **fail-fast** avec un rapport `error_log` détaillé
>   (schema_version, table, identifiants, sources interrogées, blockers, corrélation) ;
> - **aucun backfill** ni repli d’affichage depuis `tokens.email` / `filled_by_email` ;
>   une boîte fonctionnelle n’est jamais une personne ;
> - le repli « email » de `MyValidationsRenderer::doneTab()` et tout repli
>   acteur→boîte sont **abandonnés** ;
> - les statistiques/RGPD complets (T7) et la réparation générale de la sémantique
>   `done_at` relèvent des lots B/C/D, hors de ce plan ;
> - ajout v52 : `forms.allow_global_step_validation` (option PER-FORM, `0` par défaut,
>   CHECK 0/1) ; le bouton global et l’action serveur sont refusés si l’option est
>   désactivée, même sur appel manuel.

> **For agentic workers:** REQUIRED SUB-SKILL: use `superpowers:subagent-driven-development` or `superpowers:executing-plans`. Exécuter les tâches dans l’ordre, garder les tests rouges avant implémentation puis verts après chaque tâche. **Ne lancer aucun test en local pendant la rédaction ou l’implémentation de ce plan** : la validation s’exécute uniquement par la CI sur pull request. L’orchestrateur est seul owner de la validation finale.

**Goal:** Enregistrer durablement, pour chaque validation individuelle, l’identité de la personne qui a réellement agi (`AUTH_USER`), distincte de l’adresse de la boîte fonctionnelle destinataire du token, et exposer cette trace dans l’historique, l’audit, les vues et les statistiques — avec des invariants SQLite stricts (aucun token traité sans acteur, aucune donnée validator sans personne, aucune closure sans acteur), une migration des données héritées depuis une source fiable uniquement, et un échec explicite documenté si l’acteur n’est pas récupérable.

**Architecture:** Le champ `tokens.email` reste l’adresse de notification (boîte fonctionnelle éventuelle). `tokens.done_by` porte l’identité authentifiée au moment de l’action, écrite dans le même `UPDATE` CAS que `done_at` et `action` ; tout token traité (`done_at NOT NULL`) exige un `done_by` non vide et une `action` ∈ {valider, refuser, annule}. La validation globale conserve son acteur dans `workflow_step_closures.actor`, désormais NOT NULL et non vide pour toute nouvelle closure. `submission_validator_data.filled_by_user` (NOT NULL, non vide) sépare la personne de la boîte. L’historique fusionne validations individuelles (source `tokens`) et globales (`data.validations` avec `scope='global'`). Une agrégation statistique par personne est ajoutée à côté de celle par boîte. L’audit reçoit un événement individuel distinct. La migration v51 reconstruit les tables (contraintes `CHECK` impossibles via `ALTER`), reprend l’acteur des seules sources fiables existantes (`validations[].done_by`, `audit_log`, `workflow_step_closures.actor`) et échoue avec un rapport si une ligne traitée reste sans acteur fiable.

**Tech Stack:** PHP 8.5 strict, PDO/SQLite (migrations versionnées `classes/migrations/`), repositories + services DI existants, enums `src/Enum/`, templates PHP et CSS existants, PHPUnit ciblé via CI.

**Entrées de conception :**
- Contraintes « boîtes fonctionnelles » et « utilisateur connecté mémorisé comme contexte, jamais comme autorisation » : `docs/superpowers/specs/2026-12-21-validation-globale-etape-design.md` (§ Comportement utilisateur, § Effets métier, § Sécurité et autorisation).
- Règles du dépôt : `AGENTS.md` § 1 (grep transversal), § 3 (pas de réutilisation d’un champ pour un autre sens), § 8 (contrainte SQL), § 9 (pas de catch muet), § 12 (liste fermée = enum).
- État réel du code dans le worktree `formulaire-dematerialise-clean` (branche `rebuild/global-validation`) : schéma courant **v50** (`DBM_LATEST_SCHEMA_VERSION = 50`), closures binaires sans FSM, outbox SMTP `workflow_notifications`.

## Contraintes globales

- **Autorisation inchangée** : la validité du token secret, son état (`done_at`/`invalidated_at`/`expires_at`), l’étape active et la soumission `en_cours` restent les seules conditions. `tokens.done_by` et `AuthService::getActorContext()` ne servent **jamais** à autoriser ou refuser.
- **Ne jamais comparer** `tokens.email` (destinataire/boîte) à l’identité connectée. Un token valide reste utilisable depuis une boîte fonctionnelle partagée.
- **Durcissement SQLite, aucune compatibilité legacy permissive** : `tokens.done_by` est obligatoire pour tout token traité, `submission_validator_data.filled_by_user` pour toute donnée validator, `workflow_step_closures.actor` pour toute closure. Les contraintes sont portées par la base (CHECK/NOT NULL), pas seulement par le code appelant.
- **Migration des données héritées uniquement depuis une source fiable** : `submissions.data.validations[].done_by` (action individuelle, même destinataire et même horodatage), `audit_log` (`token_regenerate`, acteur authentifié) et `workflow_step_closures.actor`. Jamais depuis `tokens.email`, `filled_by_email` ou une boîte fonctionnelle : une boîte n’est pas une identité.
- **Échec explicite sans invention** : si une ligne traitée reste sans acteur, si plusieurs acteurs incompatibles existent, ou si l’action n’est pas déterminable, la migration échoue avec un rapport (identifiants concernés) et ne modifie aucune ligne.
- **Reconstruction de table obligatoire** : `PRAGMA foreign_keys=OFF` hors transaction, recopie explicite colonne par colonne, `PRAGMA foreign_key_check`, recréation des index et triggers, puis `PRAGMA foreign_keys=ON`. Les FK, données valides et cascades RGPD sont préservées.
- **Pas de secret dans les traces** : ne jamais journaliser ni afficher la valeur complète ou partielle de `tokens.token`. Seul l’UUID interne `tokens.id` est autorisé.
- **Dates UTC** : écriture `gmdate('Y-m-d H:i:s')`, affichage via `HtmlService::formatDateTimeFr()`. Toute lecture comparative utilise le motif UTC existant (`strtotime($x . ' UTC')`).
- **Listes fermées** : réutiliser `App\Enum\ValidationAction` (`valider`, `refuser`, `valider_etape`, `annule`) ; aucune chaîne littérale d’action dans le nouveau code de persistance, hors interpolation de l’enum dans le SQL.
- **PHPStan niveau 8** : chaque tableau retourné par un repository/service reçoit un array shape exact ; tout nouveau champ est ajouté aux shapes des consommateurs (renderers, controllers, tests).
- **KISS** : une seule colonne par problème de traçabilité, aucune table d’événements supplémentaire, aucun service d’identité séparé.
- **Validation CI uniquement** : aucune exécution locale de `phpunit`, `grumphp`, `scripts/check.ps1` ou `playwright` dans le cadre de ce plan.

## Review focus

- Sécurité : aucune modification de la matrice d’autorisation ; vérifier par test qu’un token reste validable quand `tokens.email !== acteur`.
- Vie privée : `done_by` et `filled_by_user` contiennent des adresses personnelles ; vérifier cascade RGPD, export et absence d’exposition dans les listes non autorisées.
- Atomicité : `done_at`, `action`, `done_by` écrits dans le même `UPDATE` conditionnel ; l’audit individuel est dans la transaction (rollback = aucune trace partielle).
- Rétrocompatibilité : les tokens déjà traités sont migrés vers un acteur fiable ; une base héritée ambiguë fait échouer la migration avec rapport (jamais d’identité inventée, jamais de boîte promue personne).
- Distinction visuelle et textuelle individu / global dans l’historique, y compris sans couleur.

## Cartographie exacte des fichiers

### Fichiers à créer

| Fichier | Rôle |
|---|---|
| `classes/migrations/v51_validator_actor_traceability.php` | Migration v51 : reconstruction de `tokens` (done_by + CHECK done_at/action/done_by), `submission_validator_data` (filled_by_user NOT NULL), `workflow_step_closures` (actor NOT NULL), backfill depuis sources fiables, échec explicite avec rapport, index partiels, version 51. |
| `tests/PHPUnit/MigrationV51ValidatorActorTest.php` | Contrat de migration : base fraîche stricte, succès avec backfill fiable, échecs legacy ambigu/incomplet, préservation FK/index, idempotence. |
| `tests/PHPUnit/ValidatorActorTraceabilityTest.php` | Persistance individu/global, boîte ≠ acteur, acteur vide → `NULL`, non-réécriture. |
| `tests/PHPUnit/ValidationHistoryActorRendererTest.php` | Historique : individu avec acteur, global, legacy sans acteur, boîte affichée séparément. |

### Fichiers à modifier

| Fichier | Modification attendue |
|---|---|
| `classes/DatabaseMigrations.php` | `DBM_LATEST_SCHEMA_VERSION = 51`, `require_once` v51, appel `_dbm_apply_required(..., 51)`, doc en tête. |
| `classes/migrations/schema_initial.php` | Colonnes intermédiaires `tokens.done_by` et `submission_validator_data.filled_by_user` (nullable) pour les bases créées en v42 ; les invariants stricts et `workflow_step_closures.actor NOT NULL` sont posés par la reconstruction v51 (source de vérité unique). |
| `src/Auth/AuthService.php` | Nouvelle méthode `getActorContext(): ?string` (identité connectée normalisée, `null` si absente/invalide ; persona inclus comme aujourd’hui). |
| `src/Controller/ValidateController.php` | Calculer `$actor = $this->auth->getActorContext()` une seule fois ; le passer à `validateToken()`/`validateStepGlobally()` ; le transmettre à `saveValidatorData()` comme `filled_by_user`. |
| `src/Workflow/WorkflowEngine.php` | `validateToken(..., ?string $doneBy = null)` ; propager sans transformation. |
| `src/Workflow/TokenValidationHandler.php` | `validate(..., ?string $doneBy, ...)` ; CAS enrichi (`action`, `done_by`) ; JSON `done_by` normalisé en chaîne ; audit individuel ; normalisation `'' → null` côté closure/acteur. |
| `src/Repository/TokenWriteQueriesTrait.php` | `markDoneByTokenValue(string $token, string $doneAt, ?string $action = null, ?string $doneBy = null): int` — mêmes gardes CAS, colonnes supplémentaires. |
| `src/Repository/TokenReadQueriesTrait.php` | `findDoneByEmail()` : `(t.email = ? OR t.done_by = ?)` + colonnes `done_by`, `action`; `findDoneValidationsByEmail()` idem pour l’export RGPD ; `getTokenWithContext()` : ajouter `t.done_by`; nouvelle `getValidatorActorStats()`. |
| `src/Repository/TokenReadSubmissionTrait.php` | `findDetailedWithStepsBySubmission()` : sélectionner `t.action`, `t.done_by`; shapes mises à jour. |
| `src/Repository/Traits/SubmissionValidatorDataTrait.php` | `upsertValidatorData()` + `filled_by_user`; sélections `filled_by_user`; `findValidatorDataByEmail()` : `(filled_by_email = ? OR filled_by_user = ?)`; méthodes d’export RGPD idem. |
| `src/Forms/FieldService.php` | `saveValidatorData(..., ?string $filledByUser = null)` et transmission à l’UPSERT. |
| `src/Forms/ValidatorDataService.php` | Même paramètre, délégation inchangée. |
| `src/Render/SubmissionViewRenderer.php` | `buildValidationHistory(array $allTokens, array $validations)` : individu depuis tokens, global depuis `scope='global'`, fallback legacy ; suppression de la référence fantôme `filled_by`; shapes. |
| `src/Render/templates/renderValidationHistory.php` | Ligne destinataire + ligne « Traité par » uniquement si acteur connu et différent ; libellé dédié global ; legacy neutre. |
| `src/Render/templates/renderValidatorData.php` | Afficher `filled_by_user` (personne) et `filled_by_email` (boîte) sans les confondre ; fallback legacy inchangé. |
| `src/Render/MyValidationsRenderer.php` | `doneTab()` : afficher l’acteur, détecter le refus via `done_by` uniquement — repli `email` SUPERSEDED. |
| `src/Stats/StatsService.php` | `getValidatorActorStats(): array` mappé depuis le repository, shapes strictes. |
| `src/Render/StatsRenderer.php` | Seconde table « Traçabilité par personne » (faites / refusées / dernière action), bucket « Non renseigné ». |
| `src/Rgpd/RgpdService.php` | Export : inclure les tokens où la personne est acteur et exposer `done_by` (champ additif). |
| `lib/submission_view_page.css` | Uniquement si un état neutre « Traitée » nécessite une classe ; réutiliser `text-muted` sinon. |
| `CHANGELOG.md`, `TODO.md` | Entrée version suivante (10.43.0) et mise à jour des métriques après implémentation. |

### Tests à créer ou modifier

| Test | Nature |
|---|---|
| `tests/PHPUnit/MigrationV51ValidatorActorTest.php` | **Créer** — contrat v51. |
| `tests/PHPUnit/ValidatorActorTraceabilityTest.php` | **Créer** — persistance individu/global/boîte. |
| `tests/PHPUnit/ValidationHistoryActorRendererTest.php` | **Créer** — rendu historique. |
| `tests/PHPUnit/WorkflowEngineTest/ValidateTokenBasicTest.php` | **Modifier** — assertions `action`/`done_by` persistés, acteur vide → `NULL`, boîte préservée. |
| `tests/PHPUnit/Repository/TokenRepositoryTest/SubStatusGuardTest.php` | **Modifier** — signature 4 arguments, CAS inchangé, colonnes écrites. |
| `tests/PHPUnit/Controller/ValidateControllerTest.php` | **Modifier** — acteur transmis aux deux chemins. |
| `tests/PHPUnit/AuthServiceTest.php` | **Modifier** — `getActorContext()` (email, vide, invalide, persona). |
| `tests/PHPUnit/SubmissionViewRendererTest.php` | **Modifier** — historique tokens + global, absence de duplication. |
| `tests/PHPUnit/MyValidationsRendererFormatDelayDstTest.php` | **Modifier/étendre** — libellé acteur dans l’onglet Traitées. |
| `tests/PHPUnit/Stats/StatsServiceTest.php` | **Modifier** — agrégation acteur + bucket `NULL`. |
| `tests/PHPUnit/RgpdServiceTest.php` | **Modifier** — export inclut les actions effectuées via une boîte. |
| `tests/PHPUnit/MigrationV50WorkflowNotificationsTest.php` | **Modifier** — remplacer l’assertion `50` en dur par `\DBM_LATEST_SCHEMA_VERSION` (ligne 80). |
| `tests/PHPUnit/EnumConstraintTest.php` | **Vérifier sans modification** — le whitelist `('valider','refuser','annule')` reste valide : `valider_etape` n’est jamais écrit dans `tokens.action`. |

## Interfaces et contrats

### Modèle de données v51

```sql
-- tokens (reconstruction complète : CHECK impossibles via ALTER)
done_by TEXT,  -- NULL autorisé UNIQUEMENT si done_at IS NULL
CHECK (done_at IS NULL OR (
    done_by IS NOT NULL AND trim(done_by) <> ''
    AND action IS NOT NULL AND action IN ('valider','refuser','annule')
)),
CHECK (done_at IS NOT NULL OR (action IS NULL AND done_by IS NULL))

-- submission_validator_data (reconstruction complète)
filled_by_user TEXT NOT NULL,
CHECK (trim(filled_by_user) <> '')

-- workflow_step_closures (reconstruction complète)
actor TEXT NOT NULL,
CHECK (trim(actor) <> '')

-- index partiels de lecture
CREATE INDEX idx_tokens_done_by ON tokens(done_by) WHERE done_by IS NOT NULL;
CREATE INDEX idx_svd_filled_by_user ON submission_validator_data(filled_by_user);
```

Migration `apply_migration_v51_validator_actor_traceability(PDO $pdo, int $currentVersion): int` :
- garde `if ($currentVersion >= 51 && $currentVersion < 900) return $currentVersion;` (idempotence) ;
- refus si une transaction est déjà ouverte (sinon `PRAGMA foreign_keys=OFF` est ignoré et les cascades détruisent les tables filles) ;
- **préflight en lecture seule** : résolution de l’acteur et de l’action pour chaque token traité, chaque donnée validator et chaque closure sans acteur ; collecte d’un rapport ;
- si le rapport est non vide → `RuntimeException` détaillée, **aucune écriture** ;
- sinon transaction + reconstruction `tokens`, `submission_validator_data`, `workflow_step_closures` avec tables temporaires de correspondance, recopie explicite, `PRAGMA foreign_key_check`, recréation des index et triggers d’action, `INSERT schema_version 51`, commit ;
- `PRAGMA foreign_keys` restauré à son état initial dans `finally` ;
- aucune lecture/écriture hors de ces étapes ; aucune identité déduite.

Sources fiables et règles de résolution :

| Ligne à migrer | Source autorisée | Échec si |
|---|---|---|
| `tokens` traité (`done_at NOT NULL`) | `validations[]` individuelle (`action` ∈ valider/refuser, même `email` destinataire **et** même `date` que `done_at`) ; `audit_log` `token_regenerate` (acteur authentifié ≠ `system`) ; `workflow_step_closures.actor` du token | 0 acteur, ≥ 2 acteurs distincts, action absente/contradictoire, `action` sans `done_at` |
| `submission_validator_data` | `token_id` → `tokens.done_by` migré ; sinon `validations[]` même `filled_by_email` **et** même `filled_at` | 0 ou ≥ 2 personnes distinctes |
| `workflow_step_closures` | `actor` déjà non vide (conservé) ; sinon `validations[]` `scope='global'` du même `token_id`, à défaut du même `step_id` | 0 ou ≥ 2 acteurs distincts |

Interdits absolus : lire `tokens.email`/`filled_by_email` comme acteur, écrire `''`, remplacer un acteur par `system`, ou réécrire une action déjà enregistrée vers une autre valeur.

### Identité acteur

```php
// src/Auth/AuthService.php
public function getActorContext(): ?string
{
    $user = strtolower(trim($this->getUser()));
    return $user !== '' && filter_var($user, FILTER_VALIDATE_EMAIL) !== false ? $user : null;
}
```

- Ne remplace pas `getUser()` ; aucun consommateur existant n’est modifié.
- `null` = contexte non identifié (exécution cron, tests sans `HTTP_X_TEST_USER`, persona absent). `''` n’est jamais persisté.

### Persistance individuelle

```php
// TokenWriteQueriesTrait
public function markDoneByTokenValue(
    string $token,
    string $doneAt,
    ?string $action = null,
    ?string $doneBy = null
): int
```

SQL : mêmes prédicats CAS (`done_at IS NULL`, `invalidated_at IS NULL`, soumission `en_cours`) ; `SET done_at = ?, action = ?, done_by = ?` (les deux valeurs sont obligatoires et refusées si vides, cohérentes avec la contrainte SQL).
`TokenValidationHandler::validate()` résout l’acteur (valeur fournie, sinon contexte authentifié) ; sans acteur fiable → statut `actor_required`, aucune écriture. Il passe `ValidationAction` résolu (`Valider` ou `Refuser`) et `$doneBy`.
`TokenService::regenerate()` et `delegate()` écrivent aussi `action = 'annule'` et `done_by = acteur authentifié` (jamais la boîte) et refusent l’opération sans contexte d’identité.
JSON `data.validations[]` conserve la clé `done_by` (acteur résolu, jamais vide).
Refus et validation écrivent tous deux `tokens.action` : l’historique ne déduit plus l’action du seul `done_at`.

### Persistance globale

- `workflow_step_closures.actor` existe déjà et reste l’unique source globale, désormais NOT NULL et non vide.
- `TokenValidationHandler::validateStepGlobally(?string $actor)` : résoudre l’acteur (fourni, sinon contexte authentifié) ; sans acteur fiable → statut `actor_required`, aucune closure insérée. Aucune normalisation permissive `''` en `NULL` : la valeur vide n’est jamais écrite et n’est jamais acceptée.
- L’historique global provient de `data.validations` (`scope='global'`, `step_id`, `token_id`, `done_by`, `date`) ; il n’est jamais fusionné avec une ligne `tokens`.
- Test d’invariant : une validation globale ne réécrit aucun `tokens.done_by` ni aucune entrée individuelle de `data.validations`.

### Historique et vues

`SubmissionViewRenderer::buildValidationHistory(array $allTokens, array $validations = [])` :
1. **Individuel** : une entrée par token `done_at NOT NULL` et `invalidated_at IS NULL` (filtre déjà appliqué par la requête), `action` lue sur le token, `email` = destinataire, `done_by` = acteur.
2. **Global** : entrées `scope === 'global'` de `$validations`, dans l’ordre chronologique.
3. **Legacy** : token `done_at NOT NULL` avec `action`/`done_by` `NULL` → libellé neutre « Traitée (action non historisée) », aucune ligne acteur.
4. **Fallback** : si aucun token n’existe mais que `$validations` contient des entrées individuelles (token purgé), les afficher telles quelles avec leur `done_by` d’origine.
5. Tri par date ascendante ; aucune duplication entre tokens et JSON ; aucun secret affiché.

Rendu (`renderValidationHistory.php`) :
- Ligne 1 : `step_label — destinataire` (`displayUser`), statut.
- Ligne 2 (acteur) : affichée seulement si `done_by` non vide **et** différent du destinataire (`strcasecmp`), texte « Traité par : X ». Pas de repli sur le destinataire.
- Global : libellé « Étape validée globalement », acteur ou « contexte non identifié », jamais le destinataire du token.
- Accessibilité : le statut et l’action restent lisibles sans couleur (texte explicite) ; `text-muted` pour le legacy.

Champs validateur (`renderValidatorData.php`) :
- Règle : `filled_by_user` présent → « Traité par X (boîte : Y) » ; absent → rendu historique inchangé.
- Jamais d’étiquette « personne » sur `filled_by_email` quand `filled_by_user` est renseigné.

### Audit

- Nouvel événement individuel, écrit **dans la transaction** après le CAS réussi et l’append JSON :
  `App::audit()->log('validation_step_individual', 'submission:' . $t['submission_id'], 'step_id=' . $t['step_id'] . ';token_id=' . $t['id'] . ';action=' . $action, $doneBy ?? '');`
- Aucune valeur `tokens.token` (même tronquée) ; `audit_log.actor` reçoit `''` si acteur inconnu (colonne NOT NULL).
- L’événement global reste `validation_step_global` (inchangé) ; les deux actions sont distinctes dans `AuditRepository::getDistinctActionTypes()` et le filtre Monitoring.
- Pas de catch muet : une erreur d’audit remonte et annule la transaction, comme sur le chemin global.

### Statistiques

```php
// TokenReadQueriesTrait
/** @return list<array{actor: string|null, done: int|string, refused: int|string, last_done_at: string|null}> */
public function getValidatorActorStats(int $limit = 20): array
```

- `WHERE t.done_at IS NOT NULL AND t.invalidated_at IS NULL`, `GROUP BY t.done_by`, `ORDER BY COUNT(*) DESC LIMIT ?`.
- `refused` = `SUM(CASE WHEN t.action = '<ValidationAction::Refuser->value>' THEN 1 ELSE 0 END)` (interpolation de l’enum).
- `StatsService::getValidatorActorStats()` convertit en `int`/`?string`.
- `StatsRenderer` ajoute une table **après** la table par boîte existante (inchangée) : colonnes « Personne », « Traitées », « Refusées », « Dernière action » ; bucket `done_by IS NULL` affiché « Non renseigné » ; légende « personne authentifiée ≠ boîte destinataire » ; page déjà réservée aux admins (`StatsController::requireAdminEffective`).

### Règles de séparation boîte / personne

| Concept | Colonne / source | Sens |
|---|---|---|
| Destinataire | `tokens.email` | adresse notifiée, boîte fonctionnelle possible |
| Acteur individuel | `tokens.done_by` | identité connectée au moment de l’action, `NULL` si inconnue |
| Acteur global | `workflow_step_closures.actor` | identité connectée au moment de la décision globale |
| Personne (champs validateur) | `submission_validator_data.filled_by_user` | auteur réel de la saisie |
| Boîte (champs validateur) | `submission_validator_data.filled_by_email` | destinataire du token (sémantique actuelle conservée) |

Interdits explicites : copier `tokens.email` dans `done_by`/`filled_by_user`; utiliser l’un de ces champs dans une condition d’autorisation ; afficher « Traité par » quand `done_by` est `NULL`.

## Tâches atomiques TDD

### T1 — Verrouiller le modèle v51, ses invariants et la migration des données

**Files:** `classes/migrations/v51_validator_actor_traceability.php` (créer), `classes/DatabaseMigrations.php`, `classes/migrations/schema_initial.php` (colonnes intermédiaires nullable uniquement ; les invariants stricts sont portés par v51), `tests/PHPUnit/MigrationV51ValidatorActorTest.php` (créer), `tests/PHPUnit/MigrationV50WorkflowNotificationsTest.php`.

- [ ] Écrire les tests rouges (base fraîche) : `tokens.done_by` présent, `submission_validator_data.filled_by_user` NOT NULL, `workflow_step_closures.actor` NOT NULL, index `idx_tokens_done_by` / `idx_svd_filled_by_user`, et refus SQL de : token traité sans `done_by`, `done_by` vide, `action` sans `done_at`, donnée validator sans personne, closure sans acteur.
- [ ] Écrire le test de migration **succès** : base v50 contenant un token traité documenté par `validations[].done_by`, un token régénéré documenté par `audit_log`, une donnée validator et une closure — vérifier le backfill exact (jamais `tokens.email`), la préservation de `action`, des index, des triggers et des cascades FK, puis l’idempotence.
- [ ] Écrire les tests de migration **échec** : (a) token traité sans aucune source fiable → rapport `tokens traités sans acteur fiable` ; (b) deux acteurs distincts pour la même validation → `plusieurs acteurs incompatibles` ; (c) donnée validator et closure sans source → rapport dédié. Dans chaque cas : `schema_version` reste 50, aucune colonne v51 créée, aucune ligne modifiée.
- [ ] Implémenter la migration (préflight lecture seule, rapport d’échec, transaction, reconstruction des trois tables, recréation index/triggers, `foreign_key_check`, restauration de `PRAGMA foreign_keys`) puis la constante `DBM_LATEST_SCHEMA_VERSION = 51` et l’enchaînement dans `db_migrate()` (v50 cible 50, v51 cible `DBM_LATEST_SCHEMA_VERSION`).
- [ ] Corriger l’assertion en dur de `MigrationV50WorkflowNotificationsTest.php` en `\DBM_LATEST_SCHEMA_VERSION`.
- [ ] Critère CI : `MigrationV51ValidatorActorTest` et `MigrationV50WorkflowNotificationsTest` verts ; `Lint PHP`, `Garde SQL structurelle`, `PHPStan (level 8)` verts.

### T2 — Normaliser l’identité acteur sans toucher à l’autorisation

**Files:** `src/Auth/AuthService.php`, `tests/PHPUnit/AuthServiceTest.php`.

- [ ] Tests rouges : `getActorContext()` retourne l’email minuscule pour `AUTH_USER`/`REMOTE_USER`, le persona ciblé pour un admin, `null` pour vide, blanc ou chaîne non email.
- [ ] Implémenter `getActorContext()` au-dessus de `getUser()`; documenter `null` = contexte non identifié.
- [ ] Vérifier qu’aucun appel existant de `getUser()` n’est modifié et qu’aucune condition d’autorisation n’utilise la nouvelle méthode (grep `getActorContext`).
- [ ] Critère CI : `AuthServiceTest` + `PHPStan (level 8)` + `PHPStan (no inline HTML)` verts.

### T3 — Persister l’acteur individuel et l’action dans le CAS

**Files:** `src/Repository/TokenWriteQueriesTrait.php`, `src/Workflow/TokenValidationHandler.php`, `src/Workflow/WorkflowEngine.php`, `src/Controller/ValidateController.php`, `tests/PHPUnit/WorkflowEngineTest/ValidateTokenBasicTest.php`, `tests/PHPUnit/Repository/TokenRepositoryTest/SubStatusGuardTest.php`, `tests/PHPUnit/Controller/ValidateControllerTest.php`, `tests/PHPUnit/ValidatorActorTraceabilityTest.php` (créer).

- [ ] Tests rouges : `valider` et `refuser` écrivent `done_by` et `action`; acteur absent → statut `actor_required`, aucune écriture (ni done_at, ni action, ni audit) ; acteur fourni vide → résolu depuis le contexte authentifié ; `tokens.email` (boîte) reste intact ; CAS : second appel = 0 ligne et aucune écriture ; rollback (`appendToDataJson` en échec) n’écrit ni `done_at`, ni `action`, ni `done_by`, ni audit.
- [ ] Étendre `markDoneByTokenValue()` (action + done_by obligatoires, refus si vides) ; passer `ValidationAction::Valider/Refuser` depuis le handler.
- [ ] Ajouter l’audit `validation_step_individual` dans la transaction ; détail sans secret ; acteur `$doneBy ?? ''`.
- [ ] Dans `ValidateController`, calculer `$actor` une fois et le passer aux deux chemins (individuel et global) sans le comparer à `tokens.email`.
- [ ] Critère CI : `ValidateTokenBasicTest`, `TokenValidationHandlerTransactionTest`, `SubStatusGuardTest`, `ValidateControllerTest`, `ValidatorActorTraceabilityTest`, `PHPStan (level 8)` verts.

### T4 — Acteur global et garantie de non-réécriture

**Files:** `src/Workflow/TokenValidationHandler.php`, `tests/PHPUnit/WorkflowEngineTest/GlobalStepValidationAuthorizationTest.php` (étendre), `tests/PHPUnit/ValidatorActorTraceabilityTest.php`.

- [ ] Tests rouges : closure globale → `workflow_step_closures.actor` = acteur authentifié non vide (jamais `''`, jamais `NULL`) ; sans acteur fiable → statut `actor_required` et aucune écriture ; entrée JSON globale `done_by` = acteur ; aucune écriture sur `tokens.done_by` des autres tokens ; les validations individuelles antérieures de `data.validations` restent identiques (comparaison avant/après).
- [ ] Résoudre l’acteur et refuser l’opération s’il est absent ; conserver `validation_step_global` et son détail (`step_id`, `closure_id`, `token_id`) sans secret.
- [ ] Test d’invariant : après une globale, l’historique individuel ne porte pas l’acteur global et le refus d’une course perdante ne crée ni audit ni écriture.
- [ ] Critère CI : `GlobalStepValidationAuthorizationTest`, `WorkflowTransactionContractTest`, `ValidateTokenBasicTest`, `PHPStan (sql placeholder mismatch)` verts.

### T5 — Séparer la personne de la boîte dans les champs validateur

**Files:** `src/Forms/FieldService.php`, `src/Forms/ValidatorDataService.php`, `src/Repository/Traits/SubmissionValidatorDataTrait.php`, `src/Controller/ValidateController.php`, `tests/PHPUnit/FieldServiceTest.php`, `tests/PHPUnit/ValidatorActorTraceabilityTest.php`.

- [ ] Tests rouges : `saveValidatorData()` persiste `filled_by_email` = email du token et `filled_by_user` = acteur ; sans acteur → refus explicite (exception) et aucune ligne ; UPSERT met à jour les deux ; `findValidatorDataByEmail(user)` retrouve les lignes où l’utilisateur est acteur même si la boîte diffère.
- [ ] Ajouter `?string $filledByUser = null` en fin de `saveValidatorData()` et de `upsertValidatorData()` (ordre des paramètres existants préservé) ; refuser une valeur vide (le SQL est NOT NULL + CHECK).
- [ ] Mettre à jour les SELECT et shapes (`filled_by_user`), y compris `getValidatorDataFilledByEmail()` et `getValidatorDataOnSubmissionsByEmail()` si utilisés par l’export RGPD.
- [ ] Grep obligatoire `filled_by_email` dans `src/` et `tests/` : chaque usage documente boîte vs personne ; aucun filtre d’autorisation basé sur `filled_by_user`.
- [ ] Critère CI : `FieldServiceTest`, `ValidatorActorTraceabilityTest`, `RgpdServiceTest`, `PHPStan (level 8)`, `PHPStan (tests/)` verts.

### T6 — Historique et vues : individu, global, legacy

**Files:** `src/Repository/TokenReadSubmissionTrait.php`, `src/Render/SubmissionViewRenderer.php`, `src/Render/templates/renderValidationHistory.php`, `src/Render/templates/renderValidatorData.php`, `src/Render/MyValidationsRenderer.php`, `src/Repository/TokenReadQueriesTrait.php`, `lib/submission_view_page.css` (si nécessaire), `tests/PHPUnit/SubmissionViewRendererTest.php`, `tests/PHPUnit/ValidationHistoryActorRendererTest.php` (créer), `tests/PHPUnit/MyValidationsRendererFormatDelayDstTest.php`.

- [ ] Tests rouges : historique individuel affiche destinataire + « Traité par » quand acteur ≠ boîte ; n’affiche rien quand acteur `NULL`; global affiché une seule fois avec acteur ; legacy `action=NULL` → libellé neutre ; fallback JSON si token absent ; aucun secret, aucune ligne dupliquée.
- [ ] `findDetailedWithStepsBySubmission()` sélectionne `t.action`, `t.done_by` (shapes).
- [ ] Réécrire `buildValidationHistory()` (fusion tokens + `scope='global'`, fallback legacy/JSON), supprimer la référence à `filled_by` inexistant.
- [ ] Adapter `renderValidationHistory.php` (lignes destinataire/acteur, libellé global, état neutre) et `renderValidatorData.php` (personne + boîte).
- [ ] `MyValidationsRenderer::doneTab()` : détection du refus via `done_by` uniquement — repli `email` SUPERSEDED (abandonné).
- [ ] Grep `done_by` / `found_by` fantôme : aucun consommateur ne lit `filled_by` sur `tokens`.
- [ ] Critère CI : `SubmissionViewRendererTest`, `ValidationHistoryActorRendererTest`, `CssCoverageTest`, `AssetsCssCoverageTest`, `PHPStan (no inline HTML)` verts.

### T7 — Statistiques, audit transversal et RGPD

**Files:** `src/Repository/TokenReadQueriesTrait.php`, `src/Stats/StatsService.php`, `src/Render/StatsRenderer.php`, `src/Rgpd/RgpdService.php`, `src/Repository/Traits/SubmissionValidatorDataTrait.php`, `tests/PHPUnit/Stats/StatsServiceTest.php`, `tests/PHPUnit/RgpdServiceTest.php`, `tests/PHPUnit/AuditBugsTest.php` (si pertinent).

- [ ] Tests rouges : `getValidatorActorStats()` agrège par `done_by` (faites/refusées/dernière action), ignore `invalidated_at`, isole `NULL` dans « Non renseigné » ; `StatsService` retourne des types stricts ; le rendu contient les deux tables et la légende boîte/personne.
- [ ] Tests RGPD : `findDoneValidationsByEmail()` et l’export retournent les tokens où la personne est `done_by`, avec `done_by` dans la charge exportée ; les champs validateur remplis via une boîte partagée sont retrouvés par `filled_by_user`.
- [ ] Implémenter la requête avec interpolation `ValidationAction::Refuser->value`, les shapes, le mapping et le rendu ; conserver la table par boîte inchangée.
- [ ] Grep transversal final `done_by`, `filled_by_user`, `filled_by_email`, `validation_step_individual` : cohérence entre repository, services, renderers, RGPD, audit et tests.
- [ ] Critère CI : `StatsServiceTest`, `RgpdServiceTest`, `MonitoringContextTest`, `PHPStan (level 8)`, `PHPStan (no silent catch)` verts.

### T8 — Documentation et clôture

**Files:** `CHANGELOG.md`, `TODO.md`, le présent plan.

- [ ] Ajouter une entrée `CHANGELOG.md` (version suivante, ex. `10.43.0`) : feature, schéma v51, absence de backfill, limites connues.
- [ ] Mettre à jour `TODO.md` (métriques, tâche réalisée, dettes éventuelles : historique legacy non identifié).
- [ ] Consigner dans le plan les fichiers réellement touchés et tout écart ; aucune question bloquante ne doit rester sans décision.
- [ ] Critère CI : `Lint PHP`, `PHPStan` (tous jobs), `PHPUnit`, `Infection`, `cs-fixer`, `rector`, `security`, `architecture`, `phpcpd`, `functional`, `playwright`, `Vendor offline (export frais)` verts sur la PR.

## Vérification finale

Exécution **exclusivement en CI** (aucun test local) :

- [ ] Ouvrir une pull request depuis le worktree propre ; l’orchestrateur est owner de la validation.
- [ ] Attendre le workflow `CI — Gate qualité` avec `gh run watch <id> --compact --exit-status` (timeout 30 min), sans boucle de polling.
- [ ] Vérifier les jobs : `Lint PHP`, `Garde SQL structurelle`, `PHPStan (level 8)`, `PHPStan (tests/)`, `PHPStan (no inline HTML)`, `PHPStan (SQL placeholder mismatch)`, `PHPStan (no silent catch)`, `PHPUnit (unit + e2e + coverage)` (rapport `junit.xml` via `dorny/test-reporter`), `Infection (mutation testing)`, `cs-fixer`, `rector`, `security`, `architecture`, `phpcpd`, `functional`, `playwright`, `Vendor offline (export frais)`.
- [ ] En cas d’échec : lire les annotations du check-run (`gh api repos/{owner}/{repo}/check-runs/{jobId}/annotations`) et corriger à la source, sans requalifier un échec en « pré-existant ».
- [ ] Vérifier `git diff --check`, absence de `.db`, secret, fichier généré ou vendor modifié hors rituel.
- [ ] Vérifier que `CHANGELOG.md` et `TODO.md` décrivent uniquement ce qui a réellement été livré.
- [ ] Ne déclarer la tâche validée qu’après confirmation explicite de l’orchestrateur.

## Questions ouvertes (produit)

1. **Périmètre « Mes validations → Traitées »** : inclure les validations effectuées par la personne via une boîte fonctionnelle (`t.done_by = user`) est la valeur attendue de la traçabilité, mais élargit ce que l’utilisateur voit par rapport au comportement actuel (`t.email = user`). Le plan retient **oui**.
2. **Sémantique de `submission_validator_data.filled_by_email`** : le code y écrit aujourd’hui l’email du token (boîte), malgré le nom. Le plan conserve la colonne (compatibilité) et ajoute `filled_by_user`. Faut-il à terme renommer la colonne (rebuild de table) ? Le plan retient **non** pour cette itération.
3. **Visibilité de l’acteur dans la fiche de consultation** : afficher `done_by`/`filled_by_user` à tout utilisateur autorisé à consulter la soumission (comportement actuel de la ligne « Action effectuée par ») ou réserver aux admins/propriétaires ? Le plan retient **tout lecteur autorisé**, avec `displayUser`.
4. **Legacy non identifié** : le libellé neutre « Traitée (action non historisée) » reste pour les tokens invalidés (jamais traités), mais une base héritée contenant un token **traité** sans acteur fiable n’est plus acceptée : la migration v51 échoue avec rapport. Aucun backfill depuis `tokens.email` ni depuis une boîte.
5. **Rétention RGPD des identités d’acteur** : `tokens.done_by` et `filled_by_user` suivent la cascade/purge existante des soumissions, sans durée dédiée. Confirmer qu’aucune règle de rétention supplémentaire n’est demandée.

## Décisions obligatoires intégrées

- `tokens.done_by` est une **identité de contexte**, jamais une autorisation ; `tokens.email` reste la boîte destinataire.
- `tokens.action` devient la source persistée de l’issue individuelle (`valider`/`refuser`) et est écrite dans le même CAS que `done_at`/`done_by` ; `valider_etape` n’y est jamais écrit.
- `workflow_step_closures.actor` reste l’unique persistance de l’acteur global ; `''` est normalisé en `NULL`; aucune nouvelle table d’événements.
- `submission_validator_data.filled_by_user` sépare la personne de la boîte ; `filled_by_email` conserve sa sémantique actuelle et est documentée.
- Migration des anciennes lignes uniquement depuis une source fiable (`validations[].done_by`, `audit_log`, `workflow_step_closures.actor`) ; échec explicite avec rapport si l’acteur est introuvable, ambigu ou incohérent — aucune identité inventée, aucune boîte promue personne, aucune compatibilité legacy permissive.
- `tokens.done_by` obligatoire pour tout token traité, `filled_by_user` obligatoire pour toute donnée validator, `actor` obligatoire pour toute closure : contraintes portées par SQLite (CHECK/NOT NULL) après reconstruction de table.
- L’historique fusionne individuel (tokens) et global (JSON `scope='global'`) sans duplication, avec fallback JSON si le token a été purgé.
- L’audit individuel est un événement distinct (`validation_step_individual`), transactionnel, sans valeur secrète.
- Les statistiques ajoutent une agrégation par personne à côté de l’agrégation par boîte, sans modifier cette dernière.
- L’export RGPD inclut les actions effectuées par la personne (`done_by`) et expose le champ de manière additive.

## Ordre d’exécution par passes

1. **Passe schéma** : T1 (v51, invariants, constantes, test v50 mis à jour).
2. **Passe identité** : T2 (normalisation `getActorContext()`).
3. **Passe persistance** : T3 (individuel) puis T4 (global et non-réécriture).
4. **Passe champs validateur** : T5 (personne vs boîte, UPSERT, lecture).
5. **Passe vues/historique** : T6 (fusion, templates, Mes validations).
6. **Passe statistiques/audit/RGPD** : T7 (agrégation acteur, export, grep transversal).
7. **Passe documentation et CI** : T8 (CHANGELOG/TODO) puis PR et vérification CI par l’orchestrateur.

Chaque passe n’est livrable que lorsque ses jobs CI ciblés sont verts. Aucun test n’est exécuté localement dans le cadre de ce plan ; aucune commit ni push n’est effectué par le rédacteur du plan.