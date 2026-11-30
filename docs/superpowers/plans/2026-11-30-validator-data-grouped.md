# Fiche verticale regroupée des données validateurs — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Présenter les informations recueillies pendant l’instruction dans une fiche verticale regroupée par thème, avec une hiérarchie visuelle claire et sans double colonnage.

**Architecture:** Le renderer normalise les lignes avec leur groupe `card_group`, puis le template produit un bandeau par groupe et une carte par réponse. Le contrôleur historique doit réutiliser cette même sortie afin qu’il n’y ait pas deux rendus divergents.

**Tech Stack:** PHP strict, templates PHP, CSS existant, PHPUnit/tests PHP du projet.

**Spec:** `docs/superpowers/specs/2026-11-27-validator-data-readable-design.md`

## Global Constraints

- Aucune modification de schéma, de données enregistrées, de droits ou d’action POST.
- Les lignes restent dans l’ordre fourni par le formulaire ; les groupes suivent leur ordre d’apparition.
- Un groupe absent ou vide est affiché sous le nom « Général ».
- Toutes les valeurs dynamiques restent échappées.
- La traçabilité reste affichée lorsqu’elle est disponible, sans date ISO brute.
- La fiche utilise une seule colonne, y compris sur écran large.
- Après modification PHP, lancer les tests ciblés et `php -l` sur les fichiers modifiés.
- Mettre à jour `CHANGELOG.md` et `TODO.md` après validation.

## Review Focus

- Plusieurs groupes : les réponses ne doivent pas se mélanger et chaque groupe ne doit apparaître qu’une fois.
- Groupe absent/vide : rendu sous « Général », sans bandeau vide.
- Réponse longue ou HTML : une seule colonne, texte échappé et sans débordement.
- Métadonnées de traçabilité partielles : aucune mention vide ou artificielle.
- Mode édition et contrôleur historique : même vocabulaire et même hiérarchie que le renderer.

---

### Task 1: Tester le regroupement et la nouvelle hiérarchie

**Files:**
- Modify: `tests/PHPUnit/SubmissionViewRendererTest.php`

**Interfaces:**
- Consumes: `renderValidatorData()` et `SubmissionViewContext` existants.
- Produces: tests des groupes, du repli « Général », de l’ordre, de l’échappement, de la date et de la fiche mono-colonne.

- [ ] **Step 1: Ajouter un test rouge avec deux groupes** : vérifier deux bandeaux distincts, un seul rendu par groupe, l’ordre des groupes et l’ordre des réponses.
- [ ] **Step 2: Ajouter un test rouge pour `card_group` absent ou vide** : vérifier le bandeau « Général » et l’absence de bandeau vide.
- [ ] **Step 3: Ajouter les assertions de structure** : présence de classes de groupe/carte, absence de seconde colonne/tableau, et conservation du titre Question/Réponse.
- [ ] **Step 4: Conserver les assertions existantes** sur conversion UTC→Paris, échappement et édition.
- [ ] **Step 5: Lancer le test ciblé** et constater les échecs avant implémentation.

### Task 2: Propager et normaliser le groupe des champs

**Files:**
- Modify: `src/Render/SubmissionViewRenderer.php`
- Modify: `src/Render/SubmissionViewContext.php` si le shape doit documenter `card_group`

**Interfaces:**
- Consumes: `$ctx->field_info` (`label`, `card_group`) et `validator_data_rows`.
- Produces: chaque ligne transmise au template avec `card_group` normalisé à « Général » si nécessaire, sans modifier la persistance.

- [ ] **Step 1: Enrichir la normalisation de `renderValidatorData()`** : pour chaque ligne, résoudre le groupe depuis `fieldInfo[$field_name]['card_group']`, puis utiliser le groupe porté par la ligne si prévu par le shape, sinon « Général ».
- [ ] **Step 2: Préserver la conversion `filled_at`** dans le renderer via `formatDateTimeFr()`.
- [ ] **Step 3: Construire les groupes dans l’ordre d’apparition**, sans tri alphabétique ni perte de lignes.
- [ ] **Step 4: Exécuter le test ciblé** et vérifier que la structure de données produite répond aux assertions de Task 1.

### Task 3: Implémenter le template vertical regroupé

**Files:**
- Modify: `src/Render/templates/renderValidatorData.php`

**Interfaces:**
- Consumes: les lignes normalisées par le renderer, avec `card_group`, libellé, réponse et traçabilité formatée.
- Produces: un bloc « Informations recueillies pendant l’instruction », des sections `.validator-group` et des cartes `.validator-data-item` en une seule colonne.

- [ ] **Step 1: Remplacer la grille par une boucle de groupes** avec un bandeau portant le nom du thème.
- [ ] **Step 2: Rendre chaque réponse** dans une carte teintée : Question, libellé, Réponse, valeur et traçabilité optionnelle.
- [ ] **Step 3: Conserver le formulaire d’édition** avec les mêmes champs cachés, action POST et bouton Modifier.
- [ ] **Step 4: Vérifier l’échappement** du groupe, de la question, de la réponse et des métadonnées.
- [ ] **Step 5: Relancer le test de rendu ciblé** et vérifier le passage au vert.

### Task 4: Unifier le chemin historique et le style visuel

**Files:**
- Modify: `src/Controller/SubmissionViewController.php`
- Modify: `lib/submission_view_page.css`

**Interfaces:**
- Consumes: les classes et la hiérarchie du template de Task 3.
- Produces: le même rendu vertical pour le contrôleur historique, avec bandeaux de groupe colorés, cartes teintées et une colonne.

- [ ] **Step 1: Remplacer le bloc inline du contrôleur** par une invocation du renderer/template adapté, ou aligner strictement ses données et son HTML sur le template vivant sans dupliquer de logique métier.
- [ ] **Step 2: Ajouter les styles** des bandeaux de groupe, cartes teintées, bordure latérale et espaces entre groupes.
- [ ] **Step 3: Supprimer le double colonnage** de cette zone et ajouter le comportement mono-colonne par défaut, sans dépendre d’un breakpoint.
- [ ] **Step 4: Vérifier la couverture des classes CSS** et le rendu des deux chemins.
- [ ] **Step 5: Lancer `php -l`, le test ciblé et `git diff --check`.

### Task 5: Documentation et validation finale

**Files:**
- Modify: `CHANGELOG.md`
- Modify: `TODO.md`

- [ ] **Step 1: Documenter la fiche verticale regroupée**, le repli Général et la suppression du double colonnage.
- [ ] **Step 2: Mettre à jour TODO** avec la correction réalisée et les tests réellement exécutés.
- [ ] **Step 3: Rechercher les anciennes formulations/classes** de la zone et inspecter le diff final.
- [ ] **Step 4: Exécuter les tests de régression liés aux dates et au rendu**, puis consigner les résultats.
