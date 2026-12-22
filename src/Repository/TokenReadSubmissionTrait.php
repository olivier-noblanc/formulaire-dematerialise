<?php

declare(strict_types=1);

namespace App\Repository;

/**
 * Trait contenant les méthodes READ groupées par submission pour TokenRepository.
 *
 * Regroupe les requêtes qui retournent des données par soumission
 * (find*, count* by submission_id).
 */
trait TokenReadSubmissionTrait
{
    /**
     * Tokens actifs d'une soumission avec leur étape (vue "tokens générés").
     *
     * FIX-B (2026-09-03) : les tokens invalidés (délégation, régénération,
     * RGPD) sont exclus — leur done_at éventuel est un marqueur technique,
     * pas une validation.
     *
     * @return array<int, array{id: string, step_id: string, email: string, token: string, sent_at: string|null, step_label: string, ordre: int}>
     */
    public function findWithStepsBySubmission(string $submissionId): array
    {
        /** @var array<int, array{id: string, step_id: string, email: string, token: string, sent_at: string|null, step_label: string, ordre: int}> $result */
        $result = $this->fetchAll(
            'SELECT t.id, t.step_id, t.email, t.token, t.sent_at,
                    st.label as step_label, st.ordre
             FROM tokens t
             JOIN steps st ON st.id = t.step_id
             WHERE t.submission_id = ? AND t.invalidated_at IS NULL
             ORDER BY st.ordre',
            [$submissionId]
        );
        return $result;
    }

    /**
     * Vue détaillée des tokens d'une soumission (page détail : diagramme de
     * workflow, historique des validations, formulaire de délégation, actions
     * admin).
     *
     * FIX-B (2026-09-03) : les tokens invalidés sont exclus — un token
     * délégué/régénéré porte done_at + invalidated_at (faux "done") et un
     * token RGPD porte invalidated_at seul (faux "pending") : aucun des deux
     * ne doit être affiché comme validé ou en attente.
     *
     * `done_by` (v51) est l'acteur authentifié ayant traité le token : les vues
     * l'affichent séparément du destinataire `email` (boîte fonctionnelle).
     *
     * @return array<int, array{id: string, submission_id: string, step_id: string, email: string, token: string, sent_at: string|null, done_at: string|null, done_by: string|null, relance_at: string|null, expires_at: string|null, relance_count: int, step_label: string, ordre: int}>
     */
    public function findDetailedWithStepsBySubmission(string $submissionId): array
    {
        /** @var array<int, array{id: string, submission_id: string, step_id: string, email: string, token: string, sent_at: string|null, done_at: string|null, done_by: string|null, relance_at: string|null, expires_at: string|null, relance_count: int, step_label: string, ordre: int}> $result */
        $result = $this->fetchAll(
            'SELECT t.id, t.submission_id, t.step_id, t.email, t.token, t.sent_at, t.done_at, t.done_by, t.relance_at, t.expires_at, t.relance_count, st.label as step_label, st.ordre
             FROM tokens t
             JOIN steps st ON st.id = t.step_id
             WHERE t.submission_id = ? AND t.invalidated_at IS NULL
             ORDER BY st.ordre ASC, t.sent_at ASC',
            [$submissionId]
        );
        return $result;
    }

    /**
     * Tokens groupés par soumission (dashboard, mes soumissions).
     *
     * FIX-B (2026-09-03) : les tokens invalidés sont exclus — leur done_at
     * éventuel (délégation/régénération) ne doit pas afficher de "✓" ni
     * marquer la soumission comme terminée, et leur invalidated_at seul
     * (RGPD) ne doit pas les compter comme en attente.
     *
     * @param array<int, string> $submissionIds
     * @return array<string, list<array{submission_id: string, id: string, token: string, relance_count: int, expires_at: string|null, relance_at: string|null, email: string, done_at: string|null, done_by: string|null, sent_at: string|null, step_id: string, label: string, step_label: string, ordre: int}>>
     */
    public function findBySubmissionIds(array $submissionIds): array
    {
        if ($submissionIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($submissionIds), '?'));
        /** @var list<array{submission_id: string, id: string, token: string, relance_count: int, expires_at: string|null, relance_at: string|null, email: string, done_at: string|null, done_by: string|null, sent_at: string|null, step_id: string, label: string, step_label: string, ordre: int}> $rows */
        $rows = $this->fetchAll(
            "SELECT t.submission_id, t.id, t.token, t.relance_count, t.expires_at,
                    t.relance_at, t.email, t.done_at, t.done_by, t.sent_at, t.step_id,
                    st.label, st.label as step_label, st.ordre
             FROM tokens t
             JOIN steps st ON st.id = t.step_id
             WHERE t.submission_id IN ($placeholders) AND t.invalidated_at IS NULL
             ORDER BY t.submission_id, st.ordre ASC, st.label ASC",
            $submissionIds
        );
        $result = [];
        foreach ($rows as $row) {
            $result[$row['submission_id']][] = $row;
        }
        return $result;
    }

    /**
     * Étapes actives d'une soumission avec l'état de leurs tokens agrégé.
     *
     * Les tokens invalidés (délégation, régénération, RGPD) sont exclus de la
     * jointure — ils ne doivent ni marquer l'étape comme "done" (leur done_at
     * d'invalidation ne compte pas), ni fausser les comptes.
     *
     * `dones` agrège COALESCE(done_at, '') : chaque token actif contribue une
     * entrée — vide pour un token en attente — afin que le consommateur
     * (MyValidationsRenderer) puisse distinguer "tous validés" de "partiel".
     * NULLIF restaure NULL quand aucune validation n'existe (0 token ou
     * uniquement des tokens en attente).
     *
     * `done_bys` porte les acteurs réels des tokens actifs traités (jamais
     * l'email destinataire) ; `emails` porte les boîtes destinataires de
     * l'étape (tokens actifs, ou tous les tokens d'une étape clôturée
     * globalement dont les tokens ont été invalidés). `closure_actor` /
     * `closure_exists` exposent le verrou durable de validation globale.
     *
     * @param array<int, string> $submissionIds
     * @return array<string, list<array{submission_id: string, id: string, label: string, ordre: int, dones: string|null, done_bys: string|null, emails: string|null, closure_actor: string|null, closure_exists: int}>>
     */
    public function findStepsBySubmissionIds(array $submissionIds): array
    {
        if ($submissionIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($submissionIds), '?'));
        /** @var list<array{submission_id: string, id: string, label: string, ordre: int, dones: string|null, done_bys: string|null, emails: string|null, closure_actor: string|null, closure_exists: int}> $rows */
        $rows = $this->fetchAll(
             "SELECT s.id as submission_id, st.id, st.label, st.ordre,
                    NULLIF(GROUP_CONCAT(CASE WHEN t2.invalidated_at IS NULL THEN COALESCE(t2.done_at, '') END, '|'), '') as dones,
                    NULLIF(GROUP_CONCAT(CASE WHEN t2.invalidated_at IS NULL AND t2.done_at IS NOT NULL THEN COALESCE(t2.done_by, '') END, '|'), '') as done_bys,
                    NULLIF(GROUP_CONCAT(CASE WHEN t2.invalidated_at IS NULL OR c.id IS NOT NULL THEN t2.email END, '|'), '') as emails,
                    c.actor as closure_actor,
                    CASE WHEN c.id IS NULL THEN 0 ELSE 1 END as closure_exists
             FROM submissions s
             JOIN steps st ON st.form_id = s.form_id AND st.actif = 1
             LEFT JOIN tokens t2 ON t2.step_id = st.id AND t2.submission_id = s.id
             LEFT JOIN workflow_step_closures c ON c.submission_id = s.id AND c.step_id = st.id
             WHERE s.id IN ($placeholders)
             GROUP BY s.id, st.id
             ORDER BY s.id, st.ordre",
            $submissionIds
        );
        $result = [];
        foreach ($rows as $row) {
            $result[$row['submission_id']][] = $row;
        }
        return $result;
    }

    /**
     * @param array<int, string> $submissionIds
     * @return array<string, int>
     */
    public function countPendingBySubmissionIds(array $submissionIds): array
    {
        if ($submissionIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($submissionIds), '?'));
        /** @var list<array{submission_id: string, cnt: int|string}> $rows */
        $rows = $this->fetchAll(
            "SELECT submission_id, COUNT(*) as cnt FROM tokens WHERE submission_id IN ($placeholders) AND done_at IS NULL AND invalidated_at IS NULL GROUP BY submission_id",
            $submissionIds
        );
        $result = [];
        foreach ($rows as $row) {
            $result[$row['submission_id']] = (int) $row['cnt'];
        }
        return $result;
    }

    /**
     * Tokens d'une soumission pour l'export JSON (tous statuts, y compris
     * invalidés — l'export doit rendre l'état discernable).
     *
     * @return array<int, array{step_id: string, email: string, sent_at: string|null, done_at: string|null, expires_at: string|null, invalidated_at: string|null}>
     */
    public function findForExport(string $submissionId): array
    {
        /** @var array<int, array{step_id: string, email: string, sent_at: string|null, done_at: string|null, expires_at: string|null, invalidated_at: string|null}> $result */
        $result = $this->fetchAll(
            'SELECT step_id, email, sent_at, done_at, expires_at, invalidated_at
             FROM tokens WHERE submission_id = ? ORDER BY sent_at',
            [$submissionId]
        );
        return $result;
    }

    /**
     * Tokens d'une soumission (step_id + done_at) pour l'avancement du workflow.
     *
     * B1 (audit 2026-09-14) : les tokens invalidés sont exclus. Un token RGPD
     * (invalidated_at NOT NULL, done_at NULL) restait compté comme « étape
     * démarrée » mais l'étape n'était jamais complétée → soumission en_cours à
     * vie et invisible. Exclus ici, l'étape est recréée par WorkflowAdvancer
     * (nouveau token + renvoi d'email).
     *
     * @return list<array{step_id: string, done_at: string|null}>
     */
    public function findStepIdsAndDonesBySubmission(string $submissionId): array
    {
        /** @var list<array{step_id: string, done_at: string|null}> $result */
        $result = $this->fetchAll(
            'SELECT step_id, done_at FROM tokens WHERE submission_id = ? AND invalidated_at IS NULL',
            [$submissionId]
        );
        return $result;
    }

    public function countEffectiveRecipientsForStep(string $submissionId, string $stepId): int
    {
        $row = $this->fetchOne(
            'SELECT COUNT(DISTINCT email) AS count FROM tokens WHERE submission_id = ? AND step_id = ? AND invalidated_at IS NULL',
            [$submissionId, $stepId]
        );
        return (int) ($row['count'] ?? 0);
    }

    /** @return array{token_id: string, submission_id: string, step_id: string, step_label: string, email: string, done_at: string|null, invalidated_at: string|null, expires_at: string|null, closed_at: string|null, submission_status: string, step_active: int, step_recipient_count: int, closure_exists: int, allow_global_step_validation: int}|null */
    public function findGlobalValidationContext(string $token): ?array
    {
        /** @var array{token_id: string, submission_id: string, step_id: string, step_label: string, email: string, done_at: string|null, invalidated_at: string|null, expires_at: string|null, closed_at: string|null, submission_status: string, step_active: int, step_recipient_count: int, closure_exists: int, allow_global_step_validation: int}|null $result */
        $result = $this->fetchOne(
            'SELECT t.id AS token_id, t.submission_id, t.step_id, st.label AS step_label, t.email, t.done_at, t.invalidated_at, t.expires_at, s.closed_at, s.status AS submission_status, st.actif AS step_active,
                    f.allow_global_step_validation,
                    (SELECT COUNT(DISTINCT sr.email) FROM step_recipients sr WHERE sr.step_id = t.step_id) AS step_recipient_count,
                    EXISTS (SELECT 1 FROM workflow_step_closures c WHERE c.submission_id = t.submission_id AND c.step_id = t.step_id) AS closure_exists
             FROM tokens t
             JOIN submissions s ON s.id = t.submission_id
             JOIN forms f ON f.id = s.form_id
             JOIN steps st ON st.id = t.step_id
             WHERE t.token = ?',
            [$token]
        );
        return $result;
    }

    public function insertGlobalClosure(string $id, string $submissionId, string $stepId, string $tokenId, string $actor, string $closedAt): int
    {
        if (trim($actor) === '') {
            throw new \InvalidArgumentException('workflow_step_closures.actor est obligatoire.');
        }
        $stmt = $this->pdo()->prepare('INSERT INTO workflow_step_closures (id, submission_id, step_id, token_id, actor, closed_at) SELECT ?,?,?,?,?,? WHERE NOT EXISTS (SELECT 1 FROM workflow_step_closures WHERE submission_id = ? AND step_id = ?)');
        $stmt->execute([$id, $submissionId, $stepId, $tokenId, $actor, $closedAt, $submissionId, $stepId]);
        return $stmt->rowCount();
    }

    public function invalidateActiveTokensForStep(string $submissionId, string $stepId, string $at): int
    {
        $stmt = $this->pdo()->prepare('UPDATE tokens SET invalidated_at = ? WHERE submission_id = ? AND step_id = ? AND done_at IS NULL AND invalidated_at IS NULL');
        $stmt->execute([$at, $submissionId, $stepId]);
        return $stmt->rowCount();
    }

    /** @return list<array{step_id: string}> */
    public function findGloballyClosedSteps(string $submissionId): array
    {
        /** @var list<array{step_id: string}> $result */
        $result = $this->fetchAll('SELECT step_id FROM workflow_step_closures WHERE submission_id = ?', [$submissionId]);
        return $result;
    }

    /**
     * Clôtures globales d'étape groupées par soumission, indexées par step_id.
     *
     * Une étape validée globalement n'a plus de token actif (invalidés avec
     * done_at NULL) : ce verrou est la seule source qui permet aux vues de
     * conserver l'état « validée » et l'acteur réel.
     *
     * @param array<int, string> $submissionIds
     * @return array<string, array<string, array{actor: string|null, closed_at: string}>>
     */
    public function findStepClosuresBySubmissionIds(array $submissionIds): array
    {
        if ($submissionIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($submissionIds), '?'));
        /** @var list<array{submission_id: string, step_id: string, actor: string|null, closed_at: string}> $rows */
        $rows = $this->fetchAll(
            "SELECT submission_id, step_id, actor, closed_at
             FROM workflow_step_closures
             WHERE submission_id IN ($placeholders)",
            $submissionIds
        );
        $result = [];
        foreach ($rows as $row) {
            $result[$row['submission_id']][$row['step_id']] = [
                'actor'     => $row['actor'],
                'closed_at' => $row['closed_at'],
            ];
        }
        return $result;
    }
}
