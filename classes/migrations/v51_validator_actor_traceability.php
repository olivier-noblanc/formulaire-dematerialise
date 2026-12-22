<?php

declare(strict_types=1);

/**
 * v51 — Traçabilité déterministe de l'acteur validateur réel (durcissement SQLite).
 *
 * Modèle :
 *  - `tokens.done_by`              identité authentifiée ayant traité le token ;
 *  - `submission_validator_data.filled_by_user` personne réelle de la saisie ;
 *  - `workflow_step_closures.actor` acteur de la décision globale.
 *
 * Invariants SQL (aucune compatibilité legacy permissive) :
 *  - tout token traité (`done_at NOT NULL`) porte `done_by` non vide ET
 *    `action` ∈ {valider, refuser, annule} ;
 *  - `done_at IS NULL` ⇒ `action` ET `done_by` sont NULL ;
 *  - `filled_by_user` et `actor` sont NOT NULL et non vides.
 *
 * Migration des données existantes :
 *  - l'acteur n'est repris QUE d'une source fiable déjà présente :
 *    `submissions.data.validations[].done_by` (action individuelle, même
 *    destinataire et horodatage à ±2 s de `tokens.done_at`), `audit_log`
 *    (`token_regenerate` et `token_delegate`, acteur authentifié) et
 *    `workflow_step_closures.actor` ;
 *  - JAMAIS depuis `tokens.email`, `filled_by_email` ni aucune boîte
 *    fonctionnelle : une boîte n'est pas une identité ;
 *  - si un acteur reste introuvable, ambigu ou incohérent, la migration
 *    ÉCHOUE avec un rapport détaillé, sans modifier une seule ligne.
 *
 * Reconstruction de table (obligatoire pour porter des contraintes CHECK) :
 * `PRAGMA foreign_keys = OFF` hors transaction, transaction, recopie explicite
 * colonne par colonne via des tables temporaires de correspondance,
 * `PRAGMA foreign_key_check`, recréation des index, puis restauration du
 * PRAGMA dans `finally`.
 */
function apply_migration_v51_validator_actor_traceability(PDO $pdo, int $currentVersion): int
{
    if ($currentVersion >= 51 && $currentVersion < 900) return $currentVersion;

    // `PRAGMA foreign_keys` est ignoré dans une transaction : sans cette garde,
    // le DROP TABLE parent déclencherait les ON DELETE CASCADE des tables
    // filles et détruirait des données valides.
    if ($pdo->inTransaction()) {
        throw new RuntimeException('v51: aucune transaction ne doit être ouverte avant la reconstruction des tables.');
    }

    $normalizeActor = static function (mixed $value): ?string {
        if (!is_string($value)) return null;
        $actor = strtolower(trim($value));
        return $actor === '' ? null : $actor;
    };

    // Tolérance d'une seconde : le chemin legacy écrit `tokens.done_at` et
    // `validations[].date` par deux appels gmdate() distincts ; une validation
    // peut donc chevaucher la frontière d'une seconde. Fenêtre bornée à 2 s,
    // interprétation UTC explicite. Toute autre différence est rejetée : un
    // acteur n'est jamais attribué à une validation approximativement datée,
    // et plusieurs candidats dans la fenêtre restent une ambiguïté bloquante.
    $sameInstant = static function (string $left, string $right): bool {
        $leftTs = strtotime($left . ' UTC');
        $rightTs = strtotime($right . ' UTC');
        return $leftTs !== false && $rightTs !== false && abs($leftTs - $rightTs) <= 2;
    };

    // ── Sources fiables existantes (lecture seule, avant toute écriture) ──
    $stmt = _dbm_q($pdo, 'SELECT id, data FROM submissions');
    /** @var list<array{id: string, data: string|null}> $submissionRows */
    $submissionRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt = null;
    /** @var array<string, list<mixed>> $validationsBySubmission */
    $validationsBySubmission = [];
    foreach ($submissionRows as $submissionRow) {
        $submissionId = (string) ($submissionRow['id'] ?? '');
        $decoded = json_decode((string) ($submissionRow['data'] ?? ''), true);
        $entries = is_array($decoded) ? ($decoded['validations'] ?? []) : [];
        $validationsBySubmission[$submissionId] = is_array($entries) ? array_values($entries) : [];
    }
    $submissionRows = [];

    $stmt = _dbm_q($pdo, 'SELECT id, submission_id, step_id, email, done_at, action FROM tokens WHERE done_at IS NOT NULL');
    /** @var list<array{id: string, submission_id: string, step_id: string, email: string, done_at: string, action: string|null}> $doneTokens */
    $doneTokens = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt = null;

    // Tokens incohérents : action sans done_at, ou action hors liste fermée.
    $stmt = _dbm_q($pdo, "SELECT id, submission_id, step_id, done_at, action FROM tokens WHERE (done_at IS NULL AND action IS NOT NULL) OR (action IS NOT NULL AND action NOT IN ('valider','refuser','annule'))");
    /** @var list<array{id: string, submission_id: string, step_id: string, done_at: string|null, action: string|null}> $incoherentRows */
    $incoherentRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt = null;

    $stmt = _dbm_q($pdo, "SELECT target, actor, created_at FROM audit_log WHERE action IN ('token_regenerate','token_delegate') ORDER BY created_at, id");
    /** @var list<array{target: string|null, actor: string|null}> $regenerateRows */
    $regenerateRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt = null;
    /** @var array<string, string> $regenerateActors */
    $regenerateActors = [];
    foreach ($regenerateRows as $auditRow) {
        $target = (string) ($auditRow['target'] ?? '');
        if (!str_starts_with($target, 'token:')) continue;
        $actor = $normalizeActor($auditRow['actor'] ?? null);
        if ($actor === null || $actor === 'system') continue;
        // Plusieurs invalidations (régénération OU délégation) : la dernière
        // identité authentifiée connue est la plus proche du done_at.
        $regenerateActors[substr($target, strlen('token:'))] = $actor;
    }

    $stmt = _dbm_q($pdo, 'SELECT id, submission_id, step_id, token_id, actor, closed_at FROM workflow_step_closures');
    /** @var list<array{id: string, submission_id: string, step_id: string, token_id: string, actor: string|null, closed_at: string|null}> $closureRows */
    $closureRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt = null;
    /** @var array<string, string> $closureActorByToken */
    $closureActorByToken = [];
    foreach ($closureRows as $closureRow) {
        $actor = $normalizeActor($closureRow['actor'] ?? null);
        if ($actor === null) continue;
        $closureActorByToken[(string) ($closureRow['token_id'] ?? '')] = $actor;
    }

    $stmt = _dbm_q($pdo, 'SELECT id, submission_id, step_id, filled_at, filled_by_email, token_id FROM submission_validator_data');
    /** @var list<array{id: string, submission_id: string, step_id: string|null, filled_at: string|null, filled_by_email: string|null, token_id: string|null}> $validatorRows */
    $validatorRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt = null;

    $allowedActions = ['valider', 'refuser', 'annule'];
    /**
     * Blocage du préflight : une ligne legacy dont l'acteur n'est pas
     * récupérable depuis une source fiable. `sources` liste les sources
     * réellement interrogées (jamais une boîte fonctionnelle).
     *
     * @var list<array{table: string, submission_id: string, token_id: string, step_id: string, action: string|null, date: string|null, reason: string, label: string, sources: list<string>, candidates: list<string>}> $tokenFailures
     */
    $tokenFailures = [];
    /** @var list<array{table: string, submission_id: string, token_id: string, step_id: string, action: string|null, date: string|null, reason: string, label: string, candidates: list<string>, sources: list<string>}> $tokenAmbiguous */
    $tokenAmbiguous = [];
    /** @var list<array{table: string, submission_id: string, token_id: string, step_id: string, action: string|null, date: string|null, reason: string, label: string, sources: list<string>, candidates: list<string>}> $tokenActionFailures */
    $tokenActionFailures = [];
    /** @var list<array{table: string, submission_id: string, token_id: string, step_id: string, action: string|null, date: string|null, reason: string, label: string, sources: list<string>, candidates: list<string>}> $incoherentTokens */
    $incoherentTokens = [];
    /** @var array<string, array{done_by: string, action: string}> $tokenMap */
    $tokenMap = [];

    $individualSources = ['submissions.data.validations[].done_by', 'audit_log(token_regenerate|token_delegate).actor', 'workflow_step_closures.actor'];
    foreach ($incoherentRows as $incoherentRow) {
        $incoherentTokens[] = [
            'table'         => 'tokens',
            'submission_id' => (string) ($incoherentRow['submission_id'] ?? ''),
            'token_id'      => (string) $incoherentRow['id'],
            'step_id'       => (string) ($incoherentRow['step_id'] ?? ''),
            'action'        => is_string($incoherentRow['action'] ?? null) ? $incoherentRow['action'] : null,
            'date'          => is_string($incoherentRow['done_at'] ?? null) ? $incoherentRow['done_at'] : null,
            'reason'        => 'action sans done_at ou hors liste fermée (valider|refuser|annule)',
            'label'         => (string) $incoherentRow['id'],
            'candidates'    => [],
            'sources'       => ['tokens.action', 'tokens.done_at'],
        ];
    }

    foreach ($doneTokens as $tokenRow) {
        $tokenId = (string) $tokenRow['id'];
        $submissionId = (string) $tokenRow['submission_id'];
        $email = strtolower(trim((string) $tokenRow['email']));
        $doneAt = (string) $tokenRow['done_at'];

        /** @var array<string, list<string|null>> $candidates */
        $candidates = [];
        foreach ($validationsBySubmission[$submissionId] ?? [] as $entry) {
            if (!is_array($entry)) continue;
            if ((string) ($entry['scope'] ?? '') === 'global') continue;
            $entryAction = (string) ($entry['action'] ?? '');
            if (!in_array($entryAction, ['valider', 'refuser'], true)) continue;
            if (strtolower(trim((string) ($entry['email'] ?? ''))) !== $email) continue;
            if (!$sameInstant((string) ($entry['date'] ?? ''), $doneAt)) continue;
            $actor = $normalizeActor($entry['done_by'] ?? null);
            if ($actor === null) continue;
            $candidates[$actor][] = $entryAction;
        }
        if (isset($regenerateActors[$tokenId])) {
            $candidates[$regenerateActors[$tokenId]][] = 'annule';
        }
        if (isset($closureActorByToken[$tokenId])) {
            $candidates[$closureActorByToken[$tokenId]][] = null;
        }

        $baseBlocker = [
            'table'         => 'tokens',
            'submission_id' => $submissionId,
            'token_id'      => $tokenId,
            'step_id'       => (string) ($tokenRow['step_id'] ?? ''),
            'action'        => is_string($tokenRow['action'] ?? null) ? $tokenRow['action'] : null,
            'date'          => $doneAt,
            'sources'       => $individualSources,
        ];

        if ($candidates === []) {
            $tokenFailures[] = $baseBlocker + [
                'reason' => 'acteur legacy introuvable dans les sources fiables',
                'label'  => $tokenId,
                'candidates' => [],
            ];
            continue;
        }
        if (count($candidates) > 1) {
            $candidateActors = array_keys($candidates);
            $tokenAmbiguous[] = $baseBlocker + [
                'reason'     => 'plusieurs acteurs incompatibles pour la même validation',
                'label'      => $tokenId . ' (' . implode('|', $candidateActors) . ')',
                'candidates' => $candidateActors,
            ];
            continue;
        }

        $actor = (string) array_key_first($candidates);
        /** @var list<string> $candidateActions */
        $candidateActions = array_values(array_unique(array_filter(
            $candidates[$actor],
            static fn (?string $action): bool => $action !== null
        )));
        $existingAction = $normalizeActor($tokenRow['action'] ?? null);
        if ($existingAction !== null) {
            if (!in_array($existingAction, $allowedActions, true)) {
                $tokenActionFailures[] = $baseBlocker + [
                    'reason' => 'action existante incohérente : ' . $existingAction,
                    'label'  => $tokenId . ' (action existante incohérente : ' . $existingAction . ')',
                    'candidates' => [],
                ];
                continue;
            }
            if ($candidateActions !== [] && !in_array($existingAction, $candidateActions, true)) {
                $tokenActionFailures[] = $baseBlocker + [
                    'reason' => 'action existante ' . $existingAction . ' ≠ source ' . implode('|', $candidateActions),
                    'label'  => $tokenId . ' (action existante ' . $existingAction
                        . ' ≠ source ' . implode('|', $candidateActions) . ')',
                    'candidates' => [],
                ];
                continue;
            }
            $action = $existingAction;
        } elseif (count($candidateActions) === 1) {
            $action = $candidateActions[0];
        } else {
            $tokenActionFailures[] = $baseBlocker + [
                'reason' => 'action non déterminable depuis les sources fiables',
                'label'  => $tokenId . ' (action non déterminable)',
                'candidates' => [],
            ];
            continue;
        }

        $tokenMap[$tokenId] = ['done_by' => $actor, 'action' => $action];
    }

    /** @var array<string, string> $validatorUserMap */
    $validatorUserMap = [];
    /** @var list<array{table: string, submission_id: string, token_id: string, step_id: string, action: string|null, date: string|null, reason: string, label: string, sources: list<string>, candidates: list<string>}> $validatorFailures */
    $validatorFailures = [];
    /** @var list<array{table: string, submission_id: string, token_id: string, step_id: string, action: string|null, date: string|null, reason: string, label: string, candidates: list<string>, sources: list<string>}> $validatorAmbiguous */
    $validatorAmbiguous = [];
    $validatorSources = ['submission_validator_data.token_id → tokens.done_by', 'submissions.data.validations[].done_by'];
    foreach ($validatorRows as $validatorRow) {
        $rowId = (string) $validatorRow['id'];
        $submissionId = (string) $validatorRow['submission_id'];

        $validatorBlocker = [
            'table'         => 'submission_validator_data',
            'submission_id' => $submissionId,
            'token_id'      => (string) ($validatorRow['token_id'] ?? ''),
            'step_id'       => (string) ($validatorRow['step_id'] ?? ''),
            'action'        => null,
            'date'          => is_string($validatorRow['filled_at'] ?? null) ? $validatorRow['filled_at'] : null,
            'sources'       => $validatorSources,
        ];
        /** @var array<string, true> $candidates */
        $candidates = [];

        $tokenId = (string) ($validatorRow['token_id'] ?? '');
        if ($tokenId !== '' && isset($tokenMap[$tokenId])) {
            $candidates[$tokenMap[$tokenId]['done_by']] = true;
        }

        $email = strtolower(trim((string) ($validatorRow['filled_by_email'] ?? '')));
        $filledAt = (string) ($validatorRow['filled_at'] ?? '');
        if ($email !== '' && $filledAt !== '') {
            foreach ($validationsBySubmission[$submissionId] ?? [] as $entry) {
                if (!is_array($entry)) continue;
                if ((string) ($entry['scope'] ?? '') === 'global') continue;
                if (strtolower(trim((string) ($entry['email'] ?? ''))) !== $email) continue;
                if (!$sameInstant((string) ($entry['date'] ?? ''), $filledAt)) continue;
                $actor = $normalizeActor($entry['done_by'] ?? null);
                if ($actor !== null) $candidates[$actor] = true;
            }
        }

        if ($candidates === []) {
            $validatorFailures[] = $validatorBlocker + [
                'reason' => 'personne réelle introuvable dans les sources fiables',
                'label'  => $rowId,
                'candidates' => [],
            ];
            continue;
        }
        if (count($candidates) > 1) {
            $candidateActors = array_keys($candidates);
            $validatorAmbiguous[] = $validatorBlocker + [
                'reason'     => 'plusieurs personnes incompatibles pour la même saisie',
                'label'      => $rowId . ' (' . implode('|', $candidateActors) . ')',
                'candidates' => $candidateActors,
            ];
            continue;
        }
        $validatorUserMap[$rowId] = (string) array_key_first($candidates);
    }

    /** @var array<string, string> $closureActorMap */
    $closureActorMap = [];
    /** @var list<array{table: string, submission_id: string, token_id: string, step_id: string, action: string|null, date: string|null, reason: string, label: string, sources: list<string>, candidates: list<string>}> $closureFailures */
    $closureFailures = [];
    /** @var list<array{table: string, submission_id: string, token_id: string, step_id: string, action: string|null, date: string|null, reason: string, label: string, candidates: list<string>, sources: list<string>}> $closureAmbiguous */
    $closureAmbiguous = [];
    $closureSources = ['workflow_step_closures.actor', 'submissions.data.validations[scope=global].done_by'];
    foreach ($closureRows as $closureRow) {
        $closureId = (string) $closureRow['id'];
        if ($normalizeActor($closureRow['actor'] ?? null) !== null) {
            continue;
        }
        $submissionId = (string) $closureRow['submission_id'];
        $stepId = (string) $closureRow['step_id'];
        $tokenId = (string) ($closureRow['token_id'] ?? '');

        $closureBlocker = [
            'table'         => 'workflow_step_closures',
            'submission_id' => $submissionId,
            'token_id'      => $tokenId,
            'step_id'       => $stepId,
            'action'        => 'valider_etape',
            'date'          => is_string($closureRow['closed_at'] ?? null) ? $closureRow['closed_at'] : null,
            'sources'       => $closureSources,
        ];

        /** @var array<string, true> $byToken */
        $byToken = [];
        /** @var array<string, true> $byStep */
        $byStep = [];
        foreach ($validationsBySubmission[$submissionId] ?? [] as $entry) {
            if (!is_array($entry)) continue;
            if ((string) ($entry['scope'] ?? '') !== 'global') continue;
            $entryActor = $normalizeActor($entry['done_by'] ?? null);
            if ($entryActor === null) continue;
            if ((string) ($entry['token_id'] ?? '') === $tokenId) {
                $byToken[$entryActor] = true;
            }
            if ((string) ($entry['step_id'] ?? '') === $stepId) {
                $byStep[$entryActor] = true;
            }
        }
        $candidates = $byToken !== [] ? $byToken : $byStep;
        if ($candidates === []) {
            $closureFailures[] = $closureBlocker + [
                'reason' => 'acteur global introuvable dans les sources fiables',
                'label'  => $closureId,
                'candidates' => [],
            ];
            continue;
        }
        if (count($candidates) > 1) {
            $candidateActors = array_keys($candidates);
            $closureAmbiguous[] = $closureBlocker + [
                'reason'     => 'plusieurs acteurs incompatibles pour la même clôture',
                'label'      => $closureId . ' (' . implode('|', $candidateActors) . ')',
                'candidates' => $candidateActors,
            ];
            continue;
        }
        $closureActorMap[$closureId] = (string) array_key_first($candidates);
    }

    /** @param list<array{label: string}> $blockers */
    $formatIds = static function (array $blockers): string {
        $labels = array_map(static fn (array $blocker): string => $blocker['label'], $blockers);
        $sample = array_slice($labels, 0, 10);
        $suffix = count($labels) > 10 ? '…' : '';
        return implode(', ', $sample) . $suffix;
    };
    $problems = [];
    if ($tokenFailures !== []) {
        $problems[] = 'tokens traités sans acteur fiable : ' . count($tokenFailures) . ' [' . $formatIds($tokenFailures) . ']';
    }
    if ($tokenAmbiguous !== []) {
        $problems[] = 'tokens traités avec plusieurs acteurs incompatibles : ' . count($tokenAmbiguous) . ' [' . $formatIds($tokenAmbiguous) . ']';
    }
    if ($tokenActionFailures !== []) {
        $problems[] = 'tokens traités sans action cohérente : ' . count($tokenActionFailures) . ' [' . $formatIds($tokenActionFailures) . ']';
    }
    if ($incoherentTokens !== []) {
        $problems[] = 'tokens incohérents (action sans done_at ou hors liste) : ' . count($incoherentTokens) . ' [' . $formatIds($incoherentTokens) . ']';
    }
    if ($validatorFailures !== []) {
        $problems[] = 'données validator sans personne fiable : ' . count($validatorFailures) . ' [' . $formatIds($validatorFailures) . ']';
    }
    if ($validatorAmbiguous !== []) {
        $problems[] = 'données validator avec plusieurs personnes incompatibles : ' . count($validatorAmbiguous) . ' [' . $formatIds($validatorAmbiguous) . ']';
    }
    if ($closureFailures !== []) {
        $problems[] = 'clôtures globales sans acteur fiable : ' . count($closureFailures) . ' [' . $formatIds($closureFailures) . ']';
    }
    if ($closureAmbiguous !== []) {
        $problems[] = 'clôtures globales avec plusieurs acteurs incompatibles : ' . count($closureAmbiguous) . ' [' . $formatIds($closureAmbiguous) . ']';
    }
    if ($problems !== []) {
        // Préflight en échec : AUCUNE écriture n'a eu lieu, `schema_version`
        // reste à sa valeur courante. Le rapport détaillé part dans error_log
        // AVANT l'exception, avec une corrélation pour retrouver le rejeu.
        // Aucune valeur de token ni de secret n'y figure : uniquement des
        // identifiants de lignes et les NOMS des sources interrogées.
        $correlationId = 'v51-' . gmdate('Ymd\THis\Z') . '-' . bin2hex(random_bytes(4));
        /** @var list<array{table: string, submission_id: string, token_id: string, step_id: string, action: string|null, date: string|null, reason: string, label: string, sources: list<string>, candidates: list<string>}> $allBlockers */
        $allBlockers = array_merge(
            $tokenFailures,
            $tokenAmbiguous,
            $tokenActionFailures,
            $incoherentTokens,
            $validatorFailures,
            $validatorAmbiguous,
            $closureFailures,
            $closureAmbiguous
        );
        $report = [
            '[migration v51] refusée avant écriture — acteur legacy non récupérable',
            'correlation=' . $correlationId,
            'schema_version=' . $currentVersion . ' (cible 51 ; aucune colonne v51 créée)',
            'blockers=' . count($allBlockers),
            'fallback_mailbox=INTERDIT (tokens.email / filled_by_email ne sont jamais des identités)',
            'correction=renseigner une source fiable (validations[].done_by, audit_log token_regenerate|token_delegate, workflow_step_closures.actor) puis rejouer la migration ; aucune réparation automatique',
        ];
        foreach ($allBlockers as $index => $blocker) {
            $line = 'blocker#' . ($index + 1)
                . ' table=' . $blocker['table']
                . ' submission_id=' . $blocker['submission_id']
                . ' token_id=' . $blocker['token_id']
                . ' step_id=' . $blocker['step_id']
                . ' action=' . ($blocker['action'] ?? 'null')
                . ' date=' . ($blocker['date'] ?? 'null')
                . ' reason=' . $blocker['reason']
                . ' sources=' . implode('|', $blocker['sources']);
            if ($blocker['candidates'] !== []) {
                $line .= ' candidates=' . implode('|', $blocker['candidates']);
            }
            $report[] = $line;
        }
        $previous = null;
        try {
            error_log(implode("\n", $report));
        } catch (\Throwable $reportError) {
            // @silent-ok: l'échec du rapport est conservé comme `previous` de
            // l'exception levée immédiatement après — aucune erreur n'est perdue.
            $previous = $reportError;
        }
        throw new RuntimeException(
            "Migration v51 refusée : l'acteur réel n'est pas récupérable depuis une source fiable "
            . "(validations[].done_by, audit_log, workflow_step_closures). "
            . "Aucune identité n'est inventée depuis une boîte fonctionnelle ; aucune ligne n'a été modifiée. "
            . 'Rapport détaillé dans error_log (correlation ' . $correlationId . ").\n- "
            . implode("\n- ", $problems),
            0,
            $previous
        );
    }

    // ── Reconstruction des tables (contraintes CHECK impossibles via ALTER) ──
    $foreignKeysStatement = _dbm_q($pdo, 'PRAGMA foreign_keys');
    $foreignKeysWereEnabled = (int) $foreignKeysStatement->fetchColumn() === 1;
    $foreignKeysStatement = null;
    $pdo->exec('PRAGMA foreign_keys = OFF');
    $pdo->beginTransaction();
    try {
        $pdo->exec('CREATE TEMP TABLE _v51_token_actor (token_id TEXT PRIMARY KEY NOT NULL, done_by TEXT NOT NULL, action TEXT NOT NULL)');
        $insertTokenActor = $pdo->prepare('INSERT INTO _v51_token_actor (token_id, done_by, action) VALUES (?, ?, ?)');
        foreach ($tokenMap as $tokenId => $mapping) {
            $insertTokenActor->execute([$tokenId, $mapping['done_by'], $mapping['action']]);
        }
        $insertTokenActor = null;

        $pdo->exec('CREATE TEMP TABLE _v51_validator_user (row_id TEXT PRIMARY KEY NOT NULL, filled_by_user TEXT NOT NULL)');
        $insertValidatorUser = $pdo->prepare('INSERT INTO _v51_validator_user (row_id, filled_by_user) VALUES (?, ?)');
        foreach ($validatorUserMap as $rowId => $actor) {
            $insertValidatorUser->execute([$rowId, $actor]);
        }
        $insertValidatorUser = null;

        $pdo->exec('CREATE TEMP TABLE _v51_closure_actor (closure_id TEXT PRIMARY KEY NOT NULL, actor TEXT NOT NULL)');
        $insertClosureActor = $pdo->prepare('INSERT INTO _v51_closure_actor (closure_id, actor) VALUES (?, ?)');
        foreach ($closureActorMap as $closureId => $actor) {
            $insertClosureActor->execute([$closureId, $actor]);
        }
        $insertClosureActor = null;

        // tokens
        $pdo->exec("CREATE TABLE tokens_v51 (
            id TEXT PRIMARY KEY NOT NULL,
            submission_id TEXT NOT NULL,
            step_id TEXT NOT NULL,
            email TEXT NOT NULL,
            token TEXT UNIQUE NOT NULL,
            sent_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            done_at DATETIME,
            relance_at DATETIME,
            expires_at DATETIME,
            relance_count INTEGER DEFAULT 0 CHECK (relance_count >= 0),
            action TEXT,
            invalidated_at DATETIME,
            done_by TEXT,
            FOREIGN KEY (submission_id) REFERENCES submissions(id) ON DELETE CASCADE,
            FOREIGN KEY (step_id) REFERENCES steps(id) ON DELETE CASCADE,
            CHECK (done_at IS NULL OR (
                done_by IS NOT NULL AND trim(done_by) <> ''
                AND action IS NOT NULL AND action IN ('valider','refuser','annule')
            )),
            CHECK (done_at IS NOT NULL OR (action IS NULL AND done_by IS NULL))
        )");
        $pdo->exec("INSERT INTO tokens_v51
            (id, submission_id, step_id, email, token, sent_at, done_at, relance_at, expires_at, relance_count, action, invalidated_at, done_by)
            SELECT t.id, t.submission_id, t.step_id, t.email, t.token, t.sent_at, t.done_at, t.relance_at,
                   t.expires_at, t.relance_count, COALESCE(m.action, t.action), t.invalidated_at, m.done_by
            FROM tokens t
            LEFT JOIN _v51_token_actor m ON m.token_id = t.id");
        $pdo->exec('DROP TABLE tokens');
        $pdo->exec('ALTER TABLE tokens_v51 RENAME TO tokens');

        // submission_validator_data
        $pdo->exec("CREATE TABLE submission_validator_data_v51 (
            id TEXT PRIMARY KEY NOT NULL,
            submission_id TEXT NOT NULL,
            field_name TEXT NOT NULL,
            field_label TEXT NOT NULL,
            field_type TEXT NOT NULL DEFAULT 'text' CHECK (field_type IN ('text','email','date','select','checkbox','textarea','file')),
            value TEXT,
            filled_by TEXT NOT NULL DEFAULT 'validator' CHECK (filled_by IN ('demandeur','validator')),
            filled_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            step_id TEXT,
            step_label TEXT,
            filled_by_email TEXT,
            token_id TEXT,
            filled_by_user TEXT NOT NULL,
            FOREIGN KEY (submission_id) REFERENCES submissions(id) ON DELETE CASCADE,
            CHECK (trim(filled_by_user) <> '')
        )");
        $pdo->exec("INSERT INTO submission_validator_data_v51
            (id, submission_id, field_name, field_label, field_type, value, filled_by, filled_at, step_id, step_label, filled_by_email, token_id, filled_by_user)
            SELECT s.id, s.submission_id, s.field_name, s.field_label, s.field_type, s.value, s.filled_by, s.filled_at,
                   s.step_id, s.step_label, s.filled_by_email, s.token_id, m.filled_by_user
            FROM submission_validator_data s
            LEFT JOIN _v51_validator_user m ON m.row_id = s.id");
        $pdo->exec('DROP TABLE submission_validator_data');
        $pdo->exec('ALTER TABLE submission_validator_data_v51 RENAME TO submission_validator_data');

        // workflow_step_closures
        $pdo->exec("CREATE TABLE workflow_step_closures_v51 (
            id TEXT PRIMARY KEY NOT NULL,
            submission_id TEXT NOT NULL,
            step_id TEXT NOT NULL,
            token_id TEXT NOT NULL,
            actor TEXT NOT NULL,
            closed_at DATETIME NOT NULL,
            UNIQUE(submission_id, step_id),
            FOREIGN KEY (submission_id) REFERENCES submissions(id) ON DELETE CASCADE,
            FOREIGN KEY (step_id) REFERENCES steps(id) ON DELETE CASCADE,
            FOREIGN KEY (token_id) REFERENCES tokens(id) ON DELETE CASCADE,
            CHECK (trim(actor) <> '')
        )");
        $pdo->exec("INSERT INTO workflow_step_closures_v51
            (id, submission_id, step_id, token_id, actor, closed_at)
            SELECT c.id, c.submission_id, c.step_id, c.token_id, COALESCE(m.actor, c.actor), c.closed_at
            FROM workflow_step_closures c
            LEFT JOIN _v51_closure_actor m ON m.closure_id = c.id");
        $pdo->exec('DROP TABLE workflow_step_closures');
        $pdo->exec('ALTER TABLE workflow_step_closures_v51 RENAME TO workflow_step_closures');

        // Index recréés à l'identique + index de traçabilité.
        // Aucun trigger d'action : la contrainte CHECK est l'unique source de
        // vérité pour la liste fermée done_at/action/done_by.
        $pdo->exec('CREATE UNIQUE INDEX idx_tokens_active_per_step_email ON tokens(submission_id,step_id,email) WHERE done_at IS NULL AND invalidated_at IS NULL');
        $pdo->exec('CREATE INDEX idx_tokens_done_by ON tokens(done_by) WHERE done_by IS NOT NULL');
        $pdo->exec('CREATE UNIQUE INDEX idx_svd_sub_field ON submission_validator_data(submission_id,field_name)');
        $pdo->exec('CREATE INDEX idx_svds_submission ON submission_validator_data(submission_id)');
        $pdo->exec('CREATE INDEX idx_svd_filled_by_user ON submission_validator_data(filled_by_user)');
        $pdo->exec('CREATE UNIQUE INDEX idx_workflow_step_closures_submission_step ON workflow_step_closures(submission_id, step_id)');

        $pdo->exec('DROP TABLE _v51_token_actor');
        $pdo->exec('DROP TABLE _v51_validator_user');
        $pdo->exec('DROP TABLE _v51_closure_actor');

        $foreignKeyCheck = _dbm_q($pdo, 'PRAGMA foreign_key_check');
        /** @var list<array<string, mixed>> $foreignKeyViolations */
        $foreignKeyViolations = $foreignKeyCheck->fetchAll(PDO::FETCH_ASSOC);
        $foreignKeyCheck = null;
        if ($foreignKeyViolations !== []) {
            throw new RuntimeException('v51: contrôle des clés étrangères en échec après reconstruction ('
                . count($foreignKeyViolations) . ' violation(s)).');
        }

        // Point d'écriture unique de `schema_version` (idempotent, sûr en
        // concurrence) : voir classes/migrations/schema_version_recorder.php.
        _dbm_record_version($pdo, 51);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    } finally {
        $pdo->exec('PRAGMA foreign_keys = ' . ($foreignKeysWereEnabled ? 'ON' : 'OFF'));
    }

    return 51;
}