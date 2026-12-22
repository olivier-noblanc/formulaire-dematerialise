Artefacts STRICTS v51 (décision utilisateur du 2026-12-21 : durcissement SQLite, backfill fiable,
échec explicite). Conservés ici car un second agent réécrit en boucle les chemins officiels avec
la variante permissive (colonnes nullables, aucun backfill, triggers vides).

Restauration (après sérialisation des écritures) :
  cp docs/superpowers/plans/2026-12-21-strict-v51/v51_validator_actor_traceability.php.txt classes/migrations/v51_validator_actor_traceability.php
  cp docs/superpowers/plans/2026-12-21-strict-v51/MigrationV51ValidatorActorTest.php.txt tests/PHPUnit/MigrationV51ValidatorActorTest.php

Adapter ensuite schema_initial.php : les invariants stricts vivent dans v51 (source unique), et
DatabaseMigrations.php cible v51 via DBM_LATEST_SCHEMA_VERSION.