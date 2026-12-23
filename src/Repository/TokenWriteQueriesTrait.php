<?php

declare(strict_types=1);

namespace App\Repository;

/**
 * Trait contenant les méthodes WRITE (insert, update, delete) de TokenRepository.
 */
trait TokenWriteQueriesTrait
{
    public function enqueueWorkflowNotification(
        string $id,
        string $submissionId,
        ?string $stepId,
        ?string $tokenId,
        string $recipientEmail,
        string $subject,
        string $body,
        string $idempotencyKey,
        string $createdAt,
        string $ccEmail = '',
        string $fromEmail = '',
        string $replyToEmail = ''
    ): bool {
        return $this->execute(
            'INSERT OR IGNORE INTO workflow_notifications
             (id, submission_id, step_id, token_id, recipient_email, subject, body, idempotency_key, status, created_at, cc_email, from_email, reply_to_email)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, \'pending\', ?, ?, ?, ?)',
            [$id, $submissionId, $stepId, $tokenId, $recipientEmail, $subject, $body, $idempotencyKey, $createdAt, $ccEmail, $fromEmail, $replyToEmail]
        );
    }
    /**
     * Identifiants des jetons encore en attente (ni traités, ni invalidés) d'un
     * destinataire sur une étape, limités aux demandes en cours du formulaire.
     *
     * Les jetons déjà validés (`done_at`) ne sont jamais retournés : retirer un
     * destinataire ne doit pas effacer une validation effectuée. Les demandes
     * clôturées sont exclues : leur historique reste intact.
     *
     * @return list<string>
     */
    public function findInvalidatableTokenIds(
        string $formId,
        string $stepId,
        string $email,
        string $submissionStatus
    ): array {
        /** @var list<array{id: string}> $rows */
        $rows = $this->fetchAll(
            'SELECT t.id FROM tokens t JOIN submissions s ON s.id = t.submission_id
             WHERE t.step_id = ? AND lower(t.email) = ? AND t.done_at IS NULL AND t.invalidated_at IS NULL
               AND s.form_id = ? AND s.status = ? AND s.closed_at IS NULL
             ORDER BY t.id',
            [$stepId, strtolower($email), $formId, $submissionStatus]
        );
        return array_column($rows, 'id');
    }

    /**
     * Invalide des jetons déjà ciblés (CAS : seuls les jetons encore en attente
     * sont modifiés). Retourne le nombre de jetons effectivement invalidés.
     *
     * @param list<string> $tokenIds
     */
    public function invalidateTokensByIds(array $tokenIds, string $at): int
    {
        if ($tokenIds === []) {
            return 0;
        }
        $placeholders = implode(',', array_fill(0, count($tokenIds), '?'));
        $stmt = $this->pdo()->prepare(
            "UPDATE tokens SET invalidated_at = ?
             WHERE id IN ($placeholders) AND done_at IS NULL AND invalidated_at IS NULL"
        );
        $stmt->execute(array_merge([$at], $tokenIds));
        return $stmt->rowCount();
    }

    /**
     * @param array<int, string> $submissionIds
     */
    public function deleteBySubmissionIds(array $submissionIds): int
    {
        if ($submissionIds === []) {
            return 0;
        }
        $placeholders = implode(',', array_fill(0, count($submissionIds), '?'));
        $stmt = $this->pdo()->prepare("DELETE FROM tokens WHERE submission_id IN ($placeholders)");
        $stmt->execute($submissionIds);
        return $stmt->rowCount();
    }

    /**
     * Insère un nouveau token.
     */
    public function insertToken(
        string $id,
        string $submissionId,
        string $stepId,
        string $email,
        string $token,
        string $sentAt,
        string $expiresAt
    ): bool {
        return $this->execute(
            'INSERT INTO tokens (id, submission_id, step_id, email, token, sent_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$id, $submissionId, $stepId, $email, $token, $sentAt, $expiresAt]
        );
    }

    /**
     * Marque un token comme traité (done_at) par sa valeur de token.
     * Retourne le nombre de lignes affectées (0 si déjà traité/introuvable,
     * si le token a été invalidé, ou si la soumission n'est plus en_cours).
     *
     * R3 (audit 2026-09-14) — CAS : n'accepter la validation que si le token
     * est encore actif (done_at/invalidated_at NULL) ET que la soumission est
     * toujours en_cours. Un premier commit gagne ; une action concurrente
     * (cancel/déjà validée) fait échouer ce CAS (0 ligne) au lieu d'écrire sur
     * un dossier clôturé.
     */
    public function markDoneByTokenValue(string $token, string $doneAt, string $action, string $doneBy): int
    {
        $action = trim($action);
        $doneBy = trim($doneBy);
        if (!in_array($action, [
            \App\Enum\ValidationAction::Valider->value,
            \App\Enum\ValidationAction::Refuser->value,
            \App\Enum\ValidationAction::Annule->value,
        ], true)) {
            throw new \InvalidArgumentException('tokens.action doit être une action valide pour un token traité.');
        }
        if ($doneBy === '') {
            throw new \InvalidArgumentException('tokens.done_by est obligatoire pour un token traité.');
        }

        $stmt = $this->pdo()->prepare(
            "UPDATE tokens SET done_at = ?, action = ?, done_by = ?
             WHERE token = ? AND done_at IS NULL AND invalidated_at IS NULL
               AND EXISTS (SELECT 1 FROM submissions s WHERE s.id = tokens.submission_id AND s.status = ?)"
        );
        $stmt->execute([$doneAt, $action, $doneBy, $token, \App\Enum\SubmissionStatus::EnCours->value]);
        return $stmt->rowCount();
    }

    /**
     * Marque un token comme traité + invalidé (done_at + invalidated_at),
     * uniquement s'il est encore actif (WHERE done_at IS NULL AND
     * invalidated_at IS NULL) et que la soumission est en_cours — même
     * protection race-condition que tryInvalidateForDelegation().
     * Utilisé par TokenService::regenerate().
     * Retourne true si le token a bien été marqué, false s'il était déjà
     * traité/invalidé, si la soumission n'est plus en_cours, ou introuvable.
     */
    public function markDoneAndInvalidatedById(string $tokenId, string $doneAt, string $invalidatedAt, string $doneBy): bool
    {
        $doneBy = trim($doneBy);
        if ($doneBy === '') {
            throw new \InvalidArgumentException('tokens.done_by est obligatoire pour un token traité.');
        }
        $stmt = $this->pdo()->prepare(
            "UPDATE tokens SET done_at = ?, invalidated_at = ?, action = ?, done_by = ?
             WHERE id = ? AND done_at IS NULL AND invalidated_at IS NULL
               AND EXISTS (SELECT 1 FROM submissions s WHERE s.id = tokens.submission_id AND s.status = ?)"
        );
        $stmt->execute([
            $doneAt,
            $invalidatedAt,
            \App\Enum\ValidationAction::Annule->value,
            $doneBy,
            $tokenId,
            \App\Enum\SubmissionStatus::EnCours->value,
        ]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Invalide+done atomique avec WHERE done_at IS NULL AND invalidated_at
     * IS NULL sur un token d'une soumission encore en_cours.
     * Utilisé par TokenService::delegate() pour gérer la race condition.
     * Retourne le nombre de lignes affectées.
     */
    public function tryInvalidateForDelegation(string $tokenId, string $doneBy): int
    {
        $doneBy = trim($doneBy);
        if ($doneBy === '') {
            throw new \InvalidArgumentException('tokens.done_by est obligatoire pour un token traité.');
        }
        $stmt = $this->pdo()->prepare(
            "UPDATE tokens SET done_at = datetime('now'), invalidated_at = datetime('now'), action = ?, done_by = ?
             WHERE id = ? AND done_at IS NULL AND invalidated_at IS NULL
               AND EXISTS (SELECT 1 FROM submissions s WHERE s.id = tokens.submission_id AND s.status = ?)"
        );
        $stmt->execute([\App\Enum\ValidationAction::Annule->value, $doneBy, $tokenId, \App\Enum\SubmissionStatus::EnCours->value]);
        return $stmt->rowCount();
    }

    /**
     * Revendique atomiquement (compare-and-swap) le créneau de relance suivant
     * d'un token, AVANT l'envoi SMTP.
     *
     * R2 (audit 2026-09-14) — remind.php : deux exécutions concurrentes
     * (Task Scheduler toutes les 12h + lazy_cron web) peuvent lire le même
     * relance_count et envoyer chacune un mail (relance_count écrasé, plafond
     * relance_max contourné). Le CAS sur relance_count garantit qu'une seule
     * remporte le créneau ; le filtre invalidated_at empêche de revendiquer un
     * token invalidé (délégation/régénération/RGPD) entre la lecture et la
     * revendication.
     *
     * Ceci évite un flock : avec le CAS, le perdant(s) s'abstiennent car
     * relance_count a changé (0 lignes affectées). SQLite sérialise de toute
     * façon les writers entre eux.
     *
     * @param int $expectedCount relance_count lu par l'appelant (valeur attendue)
     * @return int nombre de lignes affectées (1 = créneau revendiqué, 0 = course perdue)
     */
    public function tryClaimRelance(string $tokenId, int $expectedCount, string $relanceAt): int
    {
        $stmt = $this->pdo()->prepare(
            'UPDATE tokens SET relance_count = COALESCE(relance_count, 0) + 1, relance_at = ?
             WHERE id = ? AND done_at IS NULL AND invalidated_at IS NULL
               AND COALESCE(relance_count, 0) = CAST(? AS INTEGER)'
        );
        $stmt->execute([$relanceAt, $tokenId, $expectedCount]);
        return $stmt->rowCount();
    }

    /**
     * Libère une revendication de relance dont l'envoi a échoué (CAS inverse).
     * Restaure relance_count et relance_at à leur valeur d'avant la
     * revendication pour ne pas compter une relance non envoyée ni bloquer la
     * suivante. Le CAS sur relance_count = $claimedCount évite de raboter une
     * relance ultérieure revendiquée manuellement entre-temps.
     *
     * @return int nombre de lignes affectées (1 = libéré, 0 = état déjà modifié)
     */
    public function releaseRelanceClaim(string $tokenId, int $claimedCount, int $previousCount, ?string $previousRelanceAt): int
    {
        $stmt = $this->pdo()->prepare(
            'UPDATE tokens SET relance_count = ?, relance_at = ?
             WHERE id = ? AND COALESCE(relance_count, 0) = CAST(? AS INTEGER)'
        );
        $stmt->execute([$previousCount, $previousRelanceAt, $tokenId, $claimedCount]);
        return $stmt->rowCount();
    }

    /**
     * Invalide tous les tokens actifs (done_at IS NULL, invalidated_at IS NULL)
     * d'un email donné. Utilisé par RgpdService::deleteUserData() avant
     * l'anonymisation de l'agent.
     * Retourne le nombre de lignes affectées.
     */
    public function invalidateActiveByEmail(string $email, string $now): int
    {
        $stmt = $this->pdo()->prepare('UPDATE tokens SET invalidated_at = ? WHERE email = ? AND done_at IS NULL AND invalidated_at IS NULL');
        $stmt->execute([$now, $email]);
        return $stmt->rowCount();
    }

    /**
     * Invalide tous les tokens actifs d'une soumission donnée.
     * Utilisé par TokenService::cancel().
     */
    public function invalidateActiveBySubmission(string $submissionId, string $now): int
    {
        $stmt = $this->pdo()->prepare('UPDATE tokens SET invalidated_at = ? WHERE submission_id = ? AND done_at IS NULL AND invalidated_at IS NULL');
        $stmt->execute([$now, $submissionId]);
        return $stmt->rowCount();
    }

    /**
     * Met à jour l'email d'un token (anonymisation RGPD).
     * Utilisé par RgpdService::deleteUserData().
     */
    public function updateEmailByOldEmail(string $oldEmail, string $newEmail): int
    {
        $stmt = $this->pdo()->prepare('UPDATE tokens SET email = ? WHERE email = ?');
        $stmt->execute([$newEmail, $oldEmail]);
        return $stmt->rowCount();
    }

    /**
     * Supprime tous les tokens d'une soumission (mono-id).
     * Utilisé par RgpdService::autoPurge() (parcours soumission par soumission).
     */
    public function deleteBySubmissionId(string $submissionId): int
    {
        $stmt = $this->pdo()->prepare('DELETE FROM tokens WHERE submission_id = ?');
        $stmt->execute([$submissionId]);
        return $stmt->rowCount();
    }
}
