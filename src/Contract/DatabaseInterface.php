<?php

declare(strict_types=1);

namespace App\Contract;

use PDO;

interface DatabaseInterface
{
    public function getPdo(): PDO;

    /**
     * Version réelle du schéma, lue en base (`SELECT MAX(version) FROM schema_version`).
     *
     * `null` si la table est absente ou la connexion illisible : l'appelant
     * affiche un libellé neutre plutôt que de casser la page.
     */
    public function getSchemaVersion(): ?int;

    public function release(): void;
}
