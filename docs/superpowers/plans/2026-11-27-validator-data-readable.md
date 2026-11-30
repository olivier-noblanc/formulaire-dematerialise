# Fiche lisible des informations recueillies — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Transformer la zone technique des données validateurs en fiche métier compacte, lisible par des agents non techniques, sans modifier les données ni le comportement métier.

**Architecture:** Adapter le template existant `renderValidatorData.php` pour donner la priorité au couple question/réponse et condenser la traçabilité sous la réponse. Ajouter uniquement les styles nécessaires dans `submission_view_page.css`, en conservant les classes et le POST d’édition existants autant que possible.

**Tech Stack:** PHP strict, templates PHP, CSS existant, PHPUnit/tests PHP du projet.

**Spec:** `docs/superpowers/specs/2026-11-27-validator-data-readable-design.md`

## Global Constraints

- Aucune modification de schéma, de données enregistrées, de droits ou d’action POST.
- Toutes les valeurs dynamiques restent échappées comme aujourd’hui.
- Les détails de traçabilité restent présents lorsqu’ils sont disponibles.
- Respecter les conventions CSS existantes du projet et le ciblage `body.page-mes_demandes`.
- Après modification PHP, lancer au minimum la vérification syntaxique ciblée et le test de rendu concerné disponible dans le dépôt.
- Mettre à jour `CHANGELOG.md` et `TODO.md` en fin de tâche conformément aux règles du dépôt.

## Review Focus

- Valeur vide : la fiche doit rester lisible et ne pas afficher de métadonnées artificielles.
- Métadonnées absentes : personne, étape et date doivent rester optionnelles sans ligne vide.
- Mode édition : le champ et « Modifier » doivent rester associés à la réponse et conserver l’action existante.
- Contenu utilisateur contenant HTML : question, réponse, personne et étape doivent rester échappés.
- Affichage étroit : la mise en page doit passer à une colonne sans débordement.

---

### Task 1: Ajouter les assertions de rendu de la fiche métier

**Files:**
- Modify: `tests/PHPUnit/Render/SubmissionViewRendererTest.php` (ou le test de renderer existant identifié par le dépôt)
- Test: même fichier

**Interfaces:**
- Consumes: les données de test déjà utilisées pour `renderValidatorData`.
- Produces: des assertions garantissant les libellés métier, la priorité Question/Réponse, la traçabilité secondaire et la conservation de l’édition.

- [ ] **Step 1: Identifier le test de renderer existant et ajouter un cas de lecture** vérifiant la présence de « Informations recueillies pendant l’instruction », des classes question/réponse, et d’une ligne « Renseigné par … » avec personne et date.
- [ ] **Step 2: Ajouter les cas limites** pour métadonnées absentes et valeur contenant des caractères HTML ; vérifier l’absence de ligne technique vide et l’échappement.
- [ ] **Step 3: Ajouter ou ajuster le cas d’édition** pour vérifier que `update_validator_field`, `sub_id`, `field_name` et le bouton « Modifier » restent présents.
- [ ] **Step 4: Exécuter le test ciblé** et constater les échecs attendus avant l’implémentation du nouveau rendu.

### Task 2: Implémenter le template lisible

**Files:**
- Modify: `src/Render/templates/renderValidatorData.php`

**Interfaces:**
- Consumes: la même liste `validator_data_rows`, `field_info`, `can_edit` et `sub_id`.
- Produces: le même HTML fonctionnel, avec une fiche intitulée « Informations recueillies pendant l’instruction », une question, une réponse prioritaire et une traçabilité secondaire optionnelle.

- [ ] **Step 1: Remplacer le titre et l’introduction** par le vocabulaire métier retenu, sans changer la condition d’absence de données.
- [ ] **Step 2: Rendre chaque item** avec un libellé de question identifiable, une zone de réponse prioritaire et une ligne secondaire construite uniquement à partir des informations disponibles : personne, étape et date.
- [ ] **Step 3: Conserver le formulaire d’édition** dans la zone de réponse, avec les mêmes champs cachés, le même endpoint POST et le bouton « Modifier » associé.
- [ ] **Step 4: Vérifier l’échappement** de toutes les données dynamiques et conserver le fuseau explicite déjà appliqué à `filled_at`.
- [ ] **Step 5: Exécuter le test de rendu ciblé** et vérifier que les assertions de Task 1 passent.

### Task 3: Ajuster la hiérarchie visuelle et le responsive

**Files:**
- Modify: `lib/submission_view_page.css`

**Interfaces:**
- Consumes: les classes du template de Task 2.
- Produces: une fiche Question/Réponse lisible sur écran large et en colonne sur écran étroit, avec traçabilité discrète.

- [ ] **Step 1: Ajouter les styles ciblés** pour la question, la réponse, la ligne de traçabilité et l’action d’édition, en réutilisant les variables/couleurs existantes quand elles sont disponibles.
- [ ] **Step 2: Ajuster la grille** pour donner davantage d’espace à la réponse et conserver une colonne sous `768px`.
- [ ] **Step 3: Vérifier visuellement ou par HTML/CSS** qu’aucune classe utilisée par le template n’est absente et qu’aucun texte ne déborde.
- [ ] **Step 4: Relancer le test de rendu ciblé et `php -l`** sur le template concerné.

### Task 4: Documentation et validation finale

**Files:**
- Modify: `CHANGELOG.md`
- Modify: `TODO.md`

- [ ] **Step 1: Ajouter l’entrée de changelog** décrivant la fiche métier lisible et les tests réalisés.
- [ ] **Step 2: Mettre à jour TODO** avec la tâche terminée et les métriques uniquement si elles sont réellement mesurées.
- [ ] **Step 3: Exécuter la vérification finale ciblée** : test de rendu, syntaxe PHP, recherche des anciennes formulations/classes orphelines, puis inspecter le diff.
- [ ] **Step 4: Récapituler les vérifications et les éventuels contrôles non exécutés** sans déclarer la suite complète passée si elle ne l’a pas été.
