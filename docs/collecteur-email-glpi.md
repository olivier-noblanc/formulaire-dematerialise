# Collecteur email GLPI — interface de données

## Stockage

- Colonne `forms.collector_email` (`TEXT NOT NULL DEFAULT ''`), ajoutée par la migration
  `classes/migrations/v53_collector_email.php`.
- Une seule adresse statique par formulaire. Chaîne vide = aucun collecteur configuré.
- **Hors `step_recipients`** : un collecteur n'est jamais un destinataire d'étape. Il ne
  produit aucun token, aucune relance et aucune validation attendue.
- Le collecteur est copié lors d'une duplication de formulaire, et inclus dans
  l'export/import JSON (`form.collector_email`).

## Validation

- Adresse email statique uniquement : `filter_var($email, FILTER_VALIDATE_EMAIL)`.
- Les références dynamiques `{{...}}` sont refusées.
- Longueur maximale 254 (`FormJsonValidator::MAX_EMAIL_LENGTH`).
- CSRF vérifié par `AdminFormsController::requireCsrf()` avant tout dispatch POST.
- `form_id` validé en UUID (`AdminFormsHandlers::postFormId()`).

## Actions POST (`AdminFormsHandlers::dispatch`)

| Action | Handler | Effet | Audit |
|--------|---------|-------|-------|
| `save_collector` | `AdminRecipientHandler::handleSaveCollectorEmail()` | Définit/remplace `forms.collector_email` | `collector_email_set` |
| `delete_collector` | `AdminRecipientHandler::handleDeleteCollectorEmail()` | Efface `forms.collector_email` | `collector_email_remove` |

## Accès données (FormRepository)

- `findById(string $id)` et `findActiveBySlug(string $slug)` retournent `collector_email`.
- `setCollectorEmail(string $formId, string $email): bool` (chaîne vide = effacement)
- `create()` / `update()` / `duplicate()` acceptent `collector_email`.

## UI

- `src/Render/templates/adminForms_workflowDiagramSection.php`, bloc formulaire
  `#collector-email`, séparé de la liste des étapes et du bouton `＋ Destinataire` :
  - bouton `＋ Collecteur email` quand aucun collecteur n'est défini ;
  - chip « Collecteur » distinct + actions « Modifier » / « Supprimer » sinon.

## Prochaine étape (envoi GLPI)

L'envoi vers GLPI (From/Reply-To) doit lire l'adresse via
`App::db()`/`FormRepository::findById($formId)['collector_email']` (ou
`findActiveBySlug()` au moment de la soumission), ignorer la valeur vide, et ne jamais
créer de token ni inscrire l'adresse dans `step_recipients`.
