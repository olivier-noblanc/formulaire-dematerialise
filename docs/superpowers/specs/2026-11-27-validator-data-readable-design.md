# Design — Fiche lisible des informations recueillies pendant l’instruction

## Intention

La zone actuelle « Données des validateurs » expose correctement les réponses,
mais sa présentation ressemble à une vue technique : les détails de traçabilité
sont trop visibles par rapport à la réponse métier. La rendre immédiatement
compréhensible par des agents non techniques, sans supprimer d’information ni
modifier le fonctionnement.

## Objectifs

- Renommer et reformuler la zone avec un vocabulaire métier.
- Présenter chaque élément comme une paire **Question / Réponse**.
- Conserver la traçabilité, mais en information secondaire : personne, étape et
  date si disponibles.
- Conserver la modification pour les personnes habilitées, avec un bouton
  clairement associé à la réponse.
- Ne modifier ni les données, ni les droits, ni le traitement du formulaire.

## Hors périmètre

- Aucun changement de schéma ou de données enregistrées.
- Aucun regroupement fonctionnel par étape du circuit.
- Aucune suppression des informations d’audit.

## Approches considérées

1. **Fiche métier compacte — retenue** : question/réponse au premier plan,
   traçabilité discrète en dessous. C’est le meilleur compromis entre lisibilité
   et transparence.
2. **Regroupement par étape** : plus fidèle au déroulé du circuit, mais plus lourd
   à lire et moins adapté quand les réponses sont nombreuses.
3. **Détails repliables** : très épuré, mais masque par défaut une information
   utile et ajoute une interaction inutile sur cet écran.

## Design retenu

- Titre : « Informations recueillies pendant l’instruction ».
- Introduction courte expliquant que les réponses ont été saisies pendant le
  circuit.
- Chaque carte affiche le libellé de la question, puis la réponse dans une zone
  visuellement prioritaire.
- La ligne secondaire utilise un libellé simple, par exemple :
  « Renseigné par Marie Dupont — le 27/11/2026 à 14:30 ».
  L’étape est ajoutée seulement lorsqu’elle apporte une information utile.
- En mode édition, le champ et le bouton « Modifier » restent dans la zone de
  réponse, sans changer l’action POST existante.
- Les valeurs sont toujours échappées comme aujourd’hui.

## À réaliser

Adapter le template `src/Render/templates/renderValidatorData.php` et les classes
CSS déjà utilisées par cette zone, puis vérifier le HTML en modes lecture et
édition, y compris avec des métadonnées de traçabilité absentes.
