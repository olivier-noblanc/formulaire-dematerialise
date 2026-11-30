# Design — Fiche verticale des informations recueillies pendant l’instruction

## Intention

La première fiche compacte restait trop blanche, monotone et ambiguë à cause du
double colonnage. La zone doit devenir une fiche verticale regroupée par thème,
immédiatement compréhensible par des agents non techniques, sans supprimer
d’information ni modifier le fonctionnement.

## Objectifs

- Renommer et reformuler la zone avec un vocabulaire métier.
- Récupérer le `card_group` de chaque champ et afficher les groupes visiblement.
- Présenter chaque élément comme une paire **Question / Réponse**, dans une seule
  colonne et dans l’ordre reçu du formulaire.
- Utiliser « Général » comme groupe de repli si aucun groupe n’est disponible.
- Donner une identité visuelle aux groupes et aux cartes, pour éviter l’effet
  d’un tableau blanc monotone.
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

1. **Fiche verticale regroupée par thème — retenue** : un bandeau de groupe,
   puis des cartes de réponses en une colonne. Elle rend la structure du
   formulaire visible et évite les pièges du double colonnage.
2. **Sections colorées avec réponses en lignes** : plus compacte, mais moins
   confortable pour les réponses longues.
3. **Une carte par groupe** : très visuelle, mais les questions risquent de se
   mélanger dans les groupes volumineux.

## Design retenu

- Titre : « Informations recueillies pendant l’instruction ».
- Introduction courte expliquant que les réponses ont été saisies pendant le
  circuit et classées par thème.
- Les lignes sont regroupées par `card_group`, en conservant l’ordre des lignes
  dans chaque groupe et l’ordre d’apparition des groupes.
- Chaque groupe est introduit par un bandeau coloré portant son nom.
- Chaque carte affiche le libellé de la question, puis la réponse dans une zone
  visuellement prioritaire, en une seule colonne.
- Les cartes ont un fond légèrement teinté et une bordure latérale colorée ; la
  couleur reste décorative et ne porte aucune information exclusive.
- Un groupe vide ou absent est affiché sous le nom « Général ».
- La ligne secondaire utilise un libellé simple, par exemple :
  « Renseigné par Marie Dupont — le 27/11/2026 à 14:30 ».
  L’étape est ajoutée seulement lorsqu’elle apporte une information utile.
- En mode édition, le champ et le bouton « Modifier » restent dans la zone de
  réponse, sans changer l’action POST existante.
- Les valeurs sont toujours échappées comme aujourd’hui.

## À réaliser

Adapter le contexte de rendu pour transmettre les groupes de champs, puis le
template `src/Render/templates/renderValidatorData.php` et les classes CSS déjà
utilisées par cette zone. Vérifier le HTML en modes lecture et édition, avec des
groupes absents et des métadonnées de traçabilité absentes.
