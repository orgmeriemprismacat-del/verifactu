<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\PaymentActionTraceRepository;

final class PaymentActionReconciliationService
{
    public function __construct(
        private \PDO $db,
        private PaymentActionTraceRepository $traces,
        private IncidentRepository $incidents
    ) {}

    public function run(int $afterId = 0, int $limit = 100, int $minimumAgeSeconds = 900, bool $apply = false): array
    {
        if ($this->db->inTransaction()) {
            throw SifException::conflict('Payment audit reconciliation requires its own transaction');
        }
        $page = $this->traces->requestedPage($this->db, $afterId, $limit, $minimumAgeSeconds);
        $items = [];
        foreach ($page['requests'] as $request) {
            $classification = $this->traces->classify($this->db, $request);
            $item = ['request_event_uuid' => $request['UUID_EVENT'], 'classification' => $classification];
            if ($apply && !in_array($classification, ['COMPLETE', 'LEGACY_MATCHED'], true)) {
                // Re-read before writing; incident/journal are committed together.
                $item = (new TransactionRunner($this->db))->run(function (\PDO $db) use ($request, $item): array {
                    $classification = $this->traces->classify($db, $request);
                    $item['classification'] = $classification;
                    if (in_array($classification, ['COMPLETE', 'LEGACY_MATCHED'], true)) {
                        return $item;
                    }
                    $incident = $this->incidents->openDetailedWithJournal($db, [
                        'uuid_payment' => $request['UUID_PAYMENT'],
                        'resource_type' => 'PAYMENT_ACTION_EVENT',
                        'resource_id' => $request['UUID_EVENT'],
                        'source_type' => 'PAYMENT_AUDIT',
                        'source_id' => $request['UUID_EVENT'],
                        'type' => 'PAYMENT_AUDIT_INCOMPLETE',
                        'message' => 'Payment audit request requires terminal trace review: ' . $request['UUID_EVENT'],
                        'severity' => 'HIGH',
                        'correlation_id' => $request['CORRELATION_ID'],
                        'idempotency_key' => 'UC086|REQUEST:' . $request['UUID_EVENT'],
                        'reason_code' => 'PAYMENT_AUDIT_INCOMPLETE',
                    ], ['actor_id' => 'payment-audit-reconciler', 'actor_role' => 'SYSTEM']);
                    $item['incident_id'] = $incident['incident_id'];
                    $item['incident_reused'] = $incident['reused'];
                    return $item;
                });
            }
            $items[] = $item;
        }
        return ['ok' => true, 'read_only' => !$apply, 'creates_payments' => false,
            'creates_invoices' => false, 'count' => count($items), 'items' => $items,
            'has_more' => $page['has_more'], 'next_after_id' => $page['next_after_id']];
    }
}
