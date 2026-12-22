<?php

declare(strict_types=1);

namespace App\Render;

use App\Enum\ValidationAction;

/**
 * Normalisation d'affichage des décisions de validation (traçabilité acteur).
 *
 * Une entrée `data.validations` peut désigner deux choses distinctes :
 *  - une validation individuelle : `action` = valider/refuser/annule,
 *    `email` = boîte notifiée, `done_by` = personne authentifiée ;
 *  - une validation globale d'étape : `action` = valider_etape (ou l'action
 *    d'audit `validation_step_global`), `scope` = global, `step_id`, aucun
 *    email — l'étape entière est validée par une personne, pas une boîte.
 *
 * Source unique de cette classification pour les renderers (historique du
 * détail, dashboard, « Mes demandes ») : aucun écran ne doit réimplémenter la
 * liste d'actions ni confondre le destinataire de la boîte avec l'acteur.
 */
final class ValidationHistoryPresenter
{
    /** Libellé de repli quand une entrée globale n'a pas de `step_label`. */
    public const string GLOBAL_LABEL = 'Étape validée globalement';

    /** Libellé de repli quand l'acteur n'est pas connu (validation historique). */
    public const string UNKNOWN_ACTOR = 'contexte non identifié';

    /**
     * Libellé affiché quand un token traité n'a pas d'acteur connu.
     *
     * Jamais remplacé par l'adresse de la boîte destinataire : une boîte n'est
     * pas une personne. Utilisé par les badges et les tooltips.
     */
    public const string UNKNOWN_VALIDATOR = 'Validateur non renseigné';

    /**
     * Vrai si l'entrée est une validation globale d'étape réussie.
     *
     * Reconnaît la portée persistée (`scope = global`) et les deux actions
     * possibles : `valider_etape` (JSON métier) et `validation_step_global`
     * (action d'audit reprise par les exports/écrans).
     *
     * @param array<mixed> $entry
     */
    public static function isGlobal(array $entry): bool
    {
        $scope = $entry['scope'] ?? null;
        $action = $entry['action'] ?? null;

        return (is_string($scope) && $scope === ValidationAction::GLOBAL_SCOPE)
            || (is_string($action) && ValidationAction::isGlobalSuccess($action));
    }

    /**
     * Vrai si l'entrée est un succès (validation individuelle ou globale).
     *
     * @param array<mixed> $entry
     */
    public static function isSuccessful(array $entry): bool
    {
        $action = $entry['action'] ?? null;

        return (is_string($action) && $action === ValidationAction::Valider->value)
            || self::isGlobal($entry);
    }

    /**
     * Vrai si l'entrée est un refus individuel.
     *
     * @param array<mixed> $entry
     */
    public static function isRefusal(array $entry): bool
    {
        $action = $entry['action'] ?? null;

        return is_string($action) && $action === ValidationAction::Refuser->value;
    }

    /**
     * Personne authentifiée ayant pris la décision (`done_by`), ou ''.
     *
     * N'est jamais le destinataire de la boîte (`email`) : cette valeur est
     * portée séparément par l'entrée.
     *
     * @param array<mixed> $entry
     */
    public static function actor(array $entry): string
    {
        $actor = $entry['done_by'] ?? null;

        return is_string($actor) ? trim($actor) : '';
    }

    /**
     * Libellé d'étape porté par l'entrée, ou ''.
     *
     * @param array<mixed> $entry
     */
    public static function stepLabel(array $entry): string
    {
        $label = $entry['step_label'] ?? null;

        return is_string($label) ? trim($label) : '';
    }

    /**
     * Libellé affichable d'une entrée globale (étape réelle ou repli neutre).
     *
     * @param array<mixed> $entry
     */
    public static function globalLabel(array $entry): string
    {
        $label = self::stepLabel($entry);

        return $label !== '' ? $label : self::GLOBAL_LABEL;
    }

    /**
     * Personne authentifiée ayant validé un token, retrouvée dans
     * `data.validations` (repli tant que la colonne `tokens.done_by` n'est pas
     * la source disponible côté requête).
     *
     * L'appariement utilise la boîte notifiée (`email`), le libellé d'étape et
     * la date de réponse : ces trois valeurs sont écrites au même moment par
     * le chemin de validation individuelle. Une entrée globale n'a pas
     * d'email et ne peut donc jamais correspondre.
     *
     * @param array<mixed> $token
     * @param list<array<mixed>> $validations
     */
    public static function doneByForToken(array $token, array $validations): string
    {
        $email = $token['email'] ?? null;
        $stepLabel = $token['step_label'] ?? ($token['label'] ?? null);
        $doneAt = $token['done_at'] ?? null;

        if (!is_string($email) || $email === '' || !is_string($doneAt) || $doneAt === '') {
            return '';
        }

        foreach ($validations as $entry) {
            if (self::isGlobal($entry)) {
                continue;
            }
            $action = $entry['action'] ?? null;
            if (!is_string($action) || ($action !== ValidationAction::Valider->value && $action !== ValidationAction::Refuser->value)) {
                continue;
            }
            if (self::actor($entry) === '') {
                continue;
            }
            $entryEmail = $entry['email'] ?? null;
            if (!is_string($entryEmail) || strcasecmp($entryEmail, $email) !== 0) {
                continue;
            }
            if (is_string($stepLabel) && $stepLabel !== '') {
                $entryStepLabel = self::stepLabel($entry);
                if ($entryStepLabel !== '' && strcasecmp($entryStepLabel, $stepLabel) !== 0) {
                    continue;
                }
            }
            $entryDate = $entry['date'] ?? null;
            if (!is_string($entryDate) || $entryDate !== $doneAt) {
                continue;
            }

            return self::actor($entry);
        }

        return '';
    }

    /**
     * Clôtures globales déduites de `data.validations`, indexées par step_id.
     *
     * Repli quand la table workflow_step_closures n'est pas disponible ou que
     * la ligne de verrou manque : une étape validée globalement doit rester
     * affichée comme validée (jamais « en attente ») même si ses tokens ont
     * été invalidés avec done_at NULL.
     *
     * @param mixed $validations
     * @return array<string, array{actor: string|null, closed_at: string}>
     */
    public static function closuresFromValidations(mixed $validations): array
    {
        if (!is_array($validations)) {
            return [];
        }

        $closures = [];
        foreach ($validations as $entry) {
            if (!is_array($entry) || !self::isGlobal($entry)) {
                continue;
            }
            $stepId = $entry['step_id'] ?? null;
            if (!is_string($stepId) || $stepId === '' || isset($closures[$stepId])) {
                continue;
            }
            $actor = self::actor($entry);
            $date = $entry['date'] ?? null;
            $closures[$stepId] = [
                'actor'     => $actor !== '' ? $actor : null,
                'closed_at' => is_string($date) ? $date : '',
            ];
        }

        return $closures;
    }
}