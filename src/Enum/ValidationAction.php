<?php

declare(strict_types=1);

namespace App\Enum;

enum ValidationAction: string
{
    case Valider = 'valider';
    case Refuser = 'refuser';
    case ValiderEtape = 'valider_etape';

    /**
     * Portée d'une décision globale d'étape dans `data.validations`.
     *
     * Une validation globale n'est pas rattachée à un token unique : elle
     * clôt l'étape entière (workflow_step_closures) et doit être distinguée
     * des validations individuelles dans l'historique et les vues.
     */
    public const string GLOBAL_SCOPE = 'global';

    /**
     * Action d'audit de la validation globale d'étape
     * (`audit_log.action = 'validation_step_global'`).
     *
     * Les écrans d'historique reçoivent parfois cette action (audit, export)
     * au lieu de `ValiderEtape` : elle doit être classée comme un succès
     * global, jamais comme un refus.
     */
    public const string AUDIT_GLOBAL = 'validation_step_global';

    /**
     * Vrai si l'action désigne une validation globale d'étape réussie.
     */
    public static function isGlobalSuccess(string $action): bool
    {
        return $action === self::ValiderEtape->value || $action === self::AUDIT_GLOBAL;
    }
    /**
     * Annulation par l'agent ou un admin (TokenService::cancel()).
     *
     * CS-04 (audit 2026-07-26) : avant, cancel() enregistrait 'refuser'
     * dans validations[] pour signaler l'annulation. Cela mélangeait la
     * sémantique admin (l'agent a annulé sa propre demande) avec la
     * sémantique validateur (un validateur a refusé la demande).
     * L'enum distinct permet aux UI et aux stats de distinguer les deux
     * cas sans avoir à inspecter le step_label ('Annulation').
     */
    case Annule = 'annule';
}
