# Collecteur email — interface de données (v54, par étape)

## Stockage

- Colonne `steps.collector_email` (`TEXT NOT NULL DEFAULT ''`), ajoutée par la
  migration `classes/migrations/v54_step_collector_email.php`.
- Une seule adresse statique par étape. Chaîne vide = aucun collecteur configuré.
- **Hors `step_recipients`** : un collecteur n'est jamais un destinataire d'étape. Il ne
  produit aucun token, aucune relance et aucune validation attendue, et n'impacte pas
  l'avancement.
- `forms.collector_email` (v53, PR #46) est **déprécié** : la migration v54 reporte sa
  valeur sur les étapes du formulaire (quand elles n'ont pas déjà un collecteur) puis
  efface la colonne formulaire. Le code d'envoi ne lit jamais `forms.collector_email`.
- Le collecteur d'étape est copié lors d'une duplication de formulaire, et inclus dans
  l'export/import JSON (`steps[].collector_email`). Un export legacy avec
  `form.collector_email` est reporté sur les étapes à l'import.

## Envoi à l'activation de l'étape

Quand une étape devient active pour une soumission (`WorkflowAdvancer`, condition vraie,
premier démarrage du groupe) :

- **To** = collecteur de l'étape ;
- **Cc** = destinataires de l'étape (`step_recipients`) résolus pour la soumission
  (dynamiques `{{...}}` inclus), dédupliqués et excluant le To ;
- **From / Reply-To** = demandeur (`submissions.submitted_by`) si adresse valide
  (l'enveloppe SMTP reste l'adresse configurée du serveur) ;
- **Sujet / corps** = détail complet : formulaire, demande, demandeur, date/statut,
  étape, réponses/champs du formulaire, données de validation et contexte — jamais de
  token ni de lien bearer ;
- **Outbox transactionnelle** `workflow_notifications` (`cc_email`, `from_email`,
  `reply_to_email`), aucun SMTP dans la transaction ;
- **Clé d'idempotence** : `step-collector:<submission_id>:<step_id>`.

Un formulaire sans collecteur d'étape conserve le comportement inchangé (aucune
notification de collecte).

## Validation

- Adresse email statique uniquement : `filter_var($email, FILTER_VALIDATE_EMAIL)`.
- Les références dynamiques `{{...}}` sont refusées.
- Longueur maximale 254 (`FormJsonValidator::MAX_EMAIL_LENGTH`).
- CSRF vérifié par `AdminFormsController::requireCsrf()` avant tout dispatch POST.
- `step_id` et `form_id` validés en UUID.

## Actions POST (`AdminFormsHandlers::dispatch`)

| Action | Handler | Effet | Audit |
|--------|---------|-------|-------|
| `save_step_collector` | `AdminRecipientHandler::handleSaveStepCollectorEmail()` | Définit/remplace `steps.collector_email` | `step_collector_email_set` |
| `delete_step_collector` | `AdminRecipientHandler::handleDeleteStepCollectorEmail()` | Efface `steps.collector_email` | `step_collector_email_remove` |

## Accès données (FormRepository)

- `getSteps()`, `getStepsWithRecipientObjects()`, `getStepsWithRecipients()` et
  `findWorkflowStepsForEngine()` retournent `collector_email`.
- `setStepCollectorEmail(string $stepId, string $email): bool` (chaîne vide = effacement)
- `createStep()` / `duplicate()` conservent `collector_email`.

## UI

- `src/Render/templates/adminForms_workflowDiagramSection.php`, au niveau de chaque
  étape : chip « Collecteur » distinct des destinataires, et bouton
  `＋ Collecteur email` séparé du bouton `＋ Destinataire`.
