<?php
declare(strict_types=1);

namespace App\Workflow;

use App\Mail\MailService;
use App\Repository\WorkflowNotificationRepository;

final readonly class WorkflowNotificationWorker
{
    public function __construct(private WorkflowNotificationRepository $repository, private MailService $mail) {}

    /** @return array{processed:int,sent:int,failed:int,retry:int} */
    public function run(int $limit = 20): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $rows = $this->repository->claim($now, gmdate('Y-m-d H:i:s', time() + 900), $limit, 5);
        $stats = ['processed' => 0, 'sent' => 0, 'failed' => 0, 'retry' => 0];
        foreach ($rows as $row) {
            $stats['processed']++;
            $result = $this->mail->transmit(
                $row['recipient_email'],
                $row['subject'],
                $row['body'],
                (string) ($row['cc_email'] ?? ''),
                (string) ($row['from_email'] ?? ''),
                (string) ($row['reply_to_email'] ?? '')
            );
            if (($result['status'] ?? '') === 'sent') {
                if ($this->repository->finalize($row['id'], 'running', 'sent', $now, null, null)) $stats['sent']++;
                continue;
            }
            $terminal = $row['attempts'] >= 5;
            $status = $terminal ? 'failed' : 'pending';
            $next = $terminal ? null : gmdate('Y-m-d H:i:s', time() + 900);
            if ($this->repository->finalize($row['id'], 'running', $status, $now, (string) ($result['error'] ?? 'SMTP failure'), $next)) $stats[$terminal ? 'failed' : 'retry']++;
        }
        return $stats;
    }
}
