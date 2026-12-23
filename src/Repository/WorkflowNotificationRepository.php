<?php
declare(strict_types=1);

namespace App\Repository;

final class WorkflowNotificationRepository extends BaseRepository
{
    /** @return list<array{id:string,recipient_email:string,subject:string,body:string,attempts:int,status:string,cc_email:string,from_email:string,reply_to_email:string}> */
    public function claim(string $now, string $leaseUntil, int $limit, int $maxAttempts): array
    {
        $pdo = $this->pdo();
        $own = !$pdo->inTransaction();
        if ($own) $pdo->exec('BEGIN IMMEDIATE');
        try {
            $stmt = $pdo->prepare("SELECT id, recipient_email, subject, body, attempts, status, cc_email, from_email, reply_to_email FROM workflow_notifications WHERE attempts < ? AND ((status = 'pending' AND (next_retry_at IS NULL OR next_retry_at <= ?)) OR (status = 'running' AND next_retry_at <= ?)) ORDER BY created_at, id LIMIT ?");
            $stmt->execute([$maxAttempts, $now, $now, $limit]);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            $stmt = null;
            $update = $pdo->prepare("UPDATE workflow_notifications SET status = 'running', attempts = attempts + 1, next_retry_at = ? WHERE id = ? AND status = ? AND attempts = ?");
            $claimed = [];
            foreach ($rows as $row) {
                $update->execute([$leaseUntil, $row['id'], $row['status'], (int) $row['attempts']]);
                if ($update->rowCount() === 1) {
                    $row['attempts'] = (int) $row['attempts'] + 1;
                    $claimed[] = $row;
                }
            }
            if ($own) $pdo->commit();
            return $claimed;
        } catch (\Throwable $e) {
            if ($own && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public function finalize(string $id, string $expectedStatus, string $status, string $now, ?string $error, ?string $nextRetryAt): bool
    {
        $stmt = $this->pdo()->prepare("UPDATE workflow_notifications SET status = ?, sent_at = CASE WHEN ? = 'sent' THEN ? ELSE sent_at END, last_error = ?, next_retry_at = ? WHERE id = ? AND status = ?");
        $stmt->execute([$status, $status, $now, $error, $nextRetryAt, $id, $expectedStatus]);
        return $stmt->rowCount() === 1;
    }

    /**
     * Annule les notifications encore en file d'un jeton invalidé (destinataire
     * retiré de l'étape) : un lien mort ne doit jamais partir.
     *
     * Seul l'état `pending` est concerné — une notification déjà `running`
     * (worker en cours) est laissée au worker, qui échouera ou aboutira selon
     * le résultat SMTP déjà engagé.
     *
     * @param list<string> $tokenIds
     */
    public function cancelPendingForTokenIds(array $tokenIds, string $reason): int
    {
        if ($tokenIds === []) {
            return 0;
        }
        $placeholders = implode(',', array_fill(0, count($tokenIds), '?'));
        $stmt = $this->pdo()->prepare(
            "UPDATE workflow_notifications SET status = 'failed', last_error = ?
             WHERE status = 'pending' AND token_id IN ($placeholders)"
        );
        $stmt->execute(array_merge([$reason], $tokenIds));
        return $stmt->rowCount();
    }
}
