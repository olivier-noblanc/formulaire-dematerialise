<?php

declare(strict_types=1);

namespace App\Contract;

use PDO;

interface DatabaseInterface
{
    public function getPdo(): PDO;

    /**
     * Dernière version *applicative* du schéma, lue en base
     * (`SELECT MAX(version) FROM schema_version WHERE version < 900`).
     *
     * Les lignes `schema_version >= 900` sont des sentinelles techniques et
     * sont ignorées. `null` si la table est absente, la connexion illisible ou
     * s'il ne reste aucune version applicative : l'appelant affiche un libellé
     * neutre (« DB inconnue ») plutôt que de casser la page.
     */
    public function getSchemaVersion(): ?int;

    /**
     * Version applicative du schéma pour un affichage informatif (footer).
     *
     * Contrairement à `getSchemaVersion()`, l'implémentation ne doit **jamais**
     * créer le fichier de base : si le chemin configuré (`DB_PATH`) pointe vers
     * un fichier absent ou inaccessible, la méthode retourne `null` sans effet
     * de bord. La connexion applicative et les migrations ne sont pas modifiées.
     */
    public function getSchemaVersionForDisplay(): ?int;

    public function release(): void;
}
