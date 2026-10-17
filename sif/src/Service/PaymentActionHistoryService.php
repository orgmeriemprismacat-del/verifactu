<?php
namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentActionEventWriter;
use Prisma\Sif\Repository\PaymentActionHistoryRepository;

final class PaymentActionHistoryService
{
    public function __construct(private \PDO $db, private PaymentActionEventWriter $events,
        private PaymentActionHistoryRepository $history) {}

    /** Server-supplied readRoles is an explicit global audit permission, default-deny. */
    public function read(array $actor, array $readRoles, array $criteria, array $context, bool $export = false): array
    {
        $roles = array_map(static fn ($role) => strtoupper(trim((string) $role)), (array) ($actor['roles'] ?? []));
        $allowed = array_values(array_filter(array_map(static fn ($role) => strtoupper(trim((string) $role)), $readRoles)));
        if (trim((string) ($actor['actor_id'] ?? '')) === '' || $allowed === []
            || array_intersect($allowed, $roles) === []) {
            $this->reject($context, 'ACCESS_DENIED', 'UC086_AUDIT_READ_FORBIDDEN');
            throw SifException::forbidden('Payment audit read role is not authorized');
        }
        $context['actor_id'] = (string) $actor['actor_id'];
        $context['actor_role'] = array_values(array_intersect($allowed, $roles))[0];
        try {
            return (new TransactionRunner($this->db))->run(function (\PDO $db) use ($criteria, $context, $export): array {
                $page = $this->history->page($db, $criteria);
                $action = $export ? 'EXPORT' : 'SEARCH';
                $this->events->append($db, array_merge($context, [
                    'uuid_payment' => null, 'action' => $action, 'result' => 'SUCCEEDED', 'is_terminal' => true,
                    'changeset' => ['read_model' => 'PAYMENT_ACTION_HISTORY', 'event_count' => count($page['events']),
                        'has_more' => $page['has_more']],
                ]));
                $seen = [];
                foreach ($page['events'] as $row) {
                    $payment = $row['UUID_PAYMENT'] ?? null;
                    if (!is_string($payment) || $payment === '' || isset($seen[$payment])) { continue; }
                    $seen[$payment] = true;
                    $this->events->append($db, array_merge($context, [
                        'uuid_payment' => $payment, 'action' => $export ? 'EXPORT' : 'VIEW',
                        'result' => 'SUCCEEDED', 'is_terminal' => true,
                        'changeset' => ['read_model' => 'PAYMENT_ACTION_HISTORY'],
                    ]));
                }
                return ['ok' => true, 'format' => 'JSON_PAGE', 'export' => $export] + $page;
            });
        } catch (\Throwable $exception) {
            $rejected = $exception instanceof SifException && $exception->getCode() >= 400 && $exception->getCode() < 500;
            try {
                $this->events->append($this->db, array_merge($context, [
                    'uuid_payment' => null,
                    'action' => $rejected ? 'VALIDATION_REJECTED' : 'MARK_ERROR',
                    'result' => $rejected ? 'REJECTED' : 'FAILED',
                    'is_terminal' => true, 'reason_code' => 'UC086_AUDIT_QUERY_FAILED',
                    'changeset' => null,
                ]));
            } catch (\Throwable) { /* Preserve the original failure; never return data. */ }
            throw $exception;
        }
    }

    private function reject(array $context, string $action, string $reason): void
    {
        $this->events->append($this->db, array_merge($context, [
            'uuid_payment' => null, 'action' => $action, 'result' => 'REJECTED', 'is_terminal' => true,
            'reason_code' => $reason, 'changeset' => null,
        ]));
    }
}
