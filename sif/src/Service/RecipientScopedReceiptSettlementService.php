<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Repository\SharedReceiptFundCoverageRepository;
use Prisma\Sif\Repository\SharedRecipientScopeRepository;

/** One transaction owns scoped fiscal issue, money, ownership, request and outbox. */
final class RecipientScopedReceiptSettlementService
{
    private \Closure $onIssued;
    private \Closure $onDocuments;

    public function __construct(
        private TransactionRunner $transactions,
        private InvoicePayloadValidator $validator,
        private FiscalSequenceRepository $sequences,
        private InvoiceRepository $invoices,
        private PaymentPayloadValidator $paymentValidator,
        private PaymentRepository $payments,
        private CommercialOperationRepository $operations,
        private FiscalYearResolver $fiscalYears,
        callable $onIssued,
        callable $onDocuments
    ) {
        $this->onIssued = \Closure::fromCallable($onIssued);
        $this->onDocuments = \Closure::fromCallable($onDocuments);
    }

    public function settle(string $uuidOperation, string $dsOrder, ?callable $beforeCommit = null): array
    {
        (new RecipientScopedPaymentRuntimePolicy())->assertEnabled();
        if (preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuidOperation) !== 1
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder) !== 1) {
            throw SifException::validation('Recipient settlement requires canonical operation and bank order');
        }
        $criticalDb = null; $criticalLock = null;
        try {
        return $this->transactions->run(function (\PDO $db) use ($uuidOperation, $dsOrder, $beforeCommit, &$criticalDb, &$criticalLock): array {
            // No row lock precedes the advisory lock shared with signed
            // callback capture. Keep it through COMMIT/ROLLBACK, including
            // direct service calls outside RedsysCallbackWorker.
            $criticalDb = $db;
            $criticalLock = RedsysOrderCriticalSection::acquire($db, $dsOrder);
            (new RecipientScopedPaymentRuntimePolicy())->assertDatabase($db);
            // Intent creation, binding and settlement serialize on the SAME
            // operation before locking their request/intent rows.
            $lock = $db->prepare('SELECT UUID_OPERATION FROM commercial_operation WHERE UUID_OPERATION = ? FOR UPDATE');
            $lock->execute([$uuidOperation]);
            if ($lock->fetchColumn() !== $uuidOperation) throw SifException::conflict('Recipient operation does not exist');
            $intent = (new RedsysPaymentIntentRepository())->findByDsOrder($db, $dsOrder, true);
            if (!is_array($intent)) throw SifException::conflict('Recipient settlement has no reserved bank intent');
            $receipt = RecipientScopedReceiptContract::fromIntent($intent);
            if ($receipt['uuid_operation'] !== $uuidOperation || $receipt['ds_order'] !== $dsOrder) {
                throw SifException::conflict('Recipient settlement operation differs from its original bank intent');
            }
            $requestStmt = $db->prepare('SELECT * FROM shared_recipient_payment_request WHERE REQUEST_KEY = ? FOR UPDATE');
            $requestStmt->execute([$receipt['request_key']]);
            $request = $requestStmt->fetch(\PDO::FETCH_ASSOC);
            $this->assertRequest($request, $receipt);
            $notification = (new RedsysNotificationRepository())->findByDsOrder($db, $dsOrder, true);
            $this->assertApprovedBankReceipt($db, $notification, $intent, $receipt);
            if ($receipt['source_type'] === 'GRUP') {
                (new GroupSchoolPayerTakeoverGuard())->assertOriginalGroupReceiptReplayOnly($db, $receipt['idpag'], $dsOrder);
            }
            $existing = $db->prepare('SELECT * FROM payment_transaction WHERE DS_ORDER = ? ORDER BY UUID_PAYMENT FOR UPDATE');
            $existing->execute([$dsOrder]);
            $payments = $existing->fetchAll(\PDO::FETCH_ASSOC);
            if (count($payments) > 1) throw SifException::conflict('Recipient bank order has multiple economic movements');
            if (($request['STATUS'] ?? null) === 'SETTLED') {
                if (count($payments) !== 1) throw SifException::conflict('Settled recipient request lost its original CHARGE');
                $result = $this->replay($db, $receipt, $request, $payments[0]);
                return $this->complete($db, $receipt, $result, $beforeCommit);
            }
            if (($request['STATUS'] ?? null) !== 'PENDING' || $payments !== []
                || !empty($request['UUID_PAYMENT']) || !empty($request['RESULT_JSON'])) {
                throw SifException::conflict('Recipient request needs reconciliation before a new CHARGE');
            }
            (new SharedReceiptFirstSettlementIntentGate())->assertPending($intent);
            // A completed receipt revalidates only its immutable graph above.
            // A newer pending payment in the same family must not prevent a
            // safe replay or postcommit recovery of this older receipt.
            $scope = (new SharedRecipientScopeRepository())->lockForSettlement(
                $db, $uuidOperation, $receipt['idpag'], $receipt['source_type'],
                $receipt['recipient_key'], $receipt['selected_inscription_ids'], $dsOrder
            );
            if (!is_string($scope['scope_sha256'] ?? null)
                || !hash_equals($receipt['scope_sha256'], $scope['scope_sha256'])) {
                throw SifException::conflict('Recipient commercial or fiscal scope changed after bank reservation');
            }
            $prepared = (new RecipientScopedReceiptRoutePlanner())->preflight($receipt, $scope);
            $route = $prepared['route'];
            $newInvoice = null; $newUuid = null; $payload = null;
            if ($route['new_invoice_amount'] !== null) {
                $payload = $this->validator->validate($prepared['invoice_payload']);
                if ($this->invoices->findByIdempotencyKey($db, $payload['idempotency_key'], true) !== null) {
                    throw SifException::conflict('Recipient invoice already exists without its atomic CHARGE');
                }
                $payload['year'] = $this->fiscalYears->resolveNewInvoiceYear(null);
                $sequence = $this->sequences->next($db, 'A', $payload['year']);
                $chain = $this->invoices->lockChainState($db);
                $newInvoice = $this->invoices->createInvoiceGraph($db, $payload, $sequence, $chain, true);
                $newUuid = $newInvoice['uuid_factura'];
                $this->operations->linkOrVerifyFiscalInvoice($db, $uuidOperation, $newUuid);
            }
            $invoiceAllocations = $route['invoice_allocations'];
            if ($newUuid !== null) $invoiceAllocations[] = ['uuid_factura' => $newUuid, 'amount' => $route['new_invoice_amount']];
            $paidBefore = [];
            foreach ($scope['invoice_coverage'] as $invoice) $paidBefore[$invoice['uuid_factura']] = $invoice['allocated_before'];
            if ($newUuid !== null) $paidBefore[$newUuid] = '0.00';
            $funds = (new SharedReceiptFundCoverageRepository())->lockForSettlement($db, $uuidOperation, $invoiceAllocations, $paidBefore);
            $owners = (new RecipientScopedCheckoutPayerResolver())->resolve($receipt);
            $attributions = $route['existing_attributions'];
            if ($newUuid !== null) {
                foreach ($funds['products_by_invoice'][$newUuid] as $product) {
                    $amount = $route['new_net_by_line'][$product['uuid_line']] ?? '0.00';
                    if (RecipientScopedReceiptContract::cents($amount) === 0) continue;
                    $attributions[] = [
                        'uuid_factura' => $newUuid, 'invoice_line_id' => $product['invoice_line_id'],
                        'id_insc' => $product['id_insc'], 'amount' => $amount,
                    ];
                }
            }
            foreach ($attributions as &$attribution) {
                $owner = $owners['owners'][$attribution['id_insc']] ?? null;
                if (!is_array($owner)) throw SifException::conflict('Recipient receipt attributed money outside selected enrollments');
                unset($attribution['uuid_line']);
                $attribution += [
                    'owner_type' => $owner['type'], 'owner_ref' => $owner['ref'],
                    'ownership_basis' => $owner['ownership_basis'], 'evidence_ref' => $owner['evidence_ref'],
                ];
            }
            unset($attribution);
            $plan = (new SharedReceiptDistributionCoordinator())->verifyDistribution(
                $route, $funds['rows'], $attributions, $owners['payer'], $newUuid
            );
            $paymentPayload = [
                'idempotency_key' => 'PAYMENT|REDSYS|ORDER:' . $dsOrder,
                'movement_type' => 'CHARGE', 'method' => 'REDSYS', 'source_channel' => 'REDSYS',
                'amount' => $receipt['receipt_amount'],
                'movement_date' => (new ConfirmedRedsysReceiptDate())->fromNotification($notification) ?? (string) $notification['CREATED_AT'],
                'provider_ref' => $dsOrder, 'ds_order' => $dsOrder, 'idpag' => $receipt['idpag'],
                'allocations' => array_map(static fn(array $row): array => [
                    'uuid_factura' => $row['uuid_factura'], 'amount' => $row['amount'], 'allocation_type' => 'INVOICE_PAYMENT',
                ], $plan['invoice_allocations']),
            ];
            $payment = (new PaymentService(new TransactionRunner($db), $this->paymentValidator, $this->payments))
                ->registerPaymentInTransaction($db, $paymentPayload, function (\PDO $tx, array $command, array $saved) use (
                    $receipt, $route, $funds, $attributions, $owners, $newUuid, $uuidOperation, $dsOrder
                ): void {
                    (new SharedReceiptFundPersistenceService())->persist(
                        $tx, $saved['uuid_payment'], $dsOrder, $route, $funds['rows'], $attributions,
                        $owners['payer'], $newUuid, $uuidOperation
                    );
                });
            $result = [
                'ok' => true, 'idempotency_reused' => false, 'uuid_payment' => $payment['uuid_payment'],
                'new_invoice_uuid' => $newUuid, 'invoice_allocations' => $plan['invoice_allocations'],
                'recipient_key' => $receipt['recipient_key'], 'selected_inscription_ids' => $receipt['selected_inscription_ids'],
            ];
            if ($newInvoice !== null) {
                $result['uuid_factura'] = $newUuid; $result['num_visible'] = $newInvoice['num_visible'];
                ($this->onIssued)($db, $payload, $result);
            }
            $savedResult = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $update = $db->prepare("UPDATE shared_recipient_payment_request SET STATUS='SETTLED', UUID_PAYMENT=?, RESULT_JSON=?, SETTLED_AT=CURRENT_TIMESTAMP WHERE REQUEST_KEY=? AND STATUS='PENDING'");
            $update->execute([$payment['uuid_payment'], $savedResult, $receipt['request_key']]);
            if ($update->rowCount() !== 1) throw SifException::conflict('Recipient request lost its settlement reservation');
            return $this->complete($db, $receipt, $result, $beforeCommit);
        });
        } finally {
            if ($criticalDb instanceof \PDO && is_string($criticalLock)) {
                RedsysOrderCriticalSection::release($criticalDb, $criticalLock);
            }
        }
    }

    private function complete(\PDO $db, array $receipt, array $result, ?callable $beforeCommit): array
    {
        $result['document_jobs'] = ($this->onDocuments)($db, $result);
        $display = (new SharedReceiptFiscalDocumentReader())->projectLocked($db, $result, $receipt['receipt_amount']);
        $result['notification_outbox'] = (new RecipientScopedReceiptNotificationService())->enqueue(
            $db, $receipt['ds_order'], $receipt['snapshot'], $result
        );
        if ($beforeCommit !== null) $beforeCommit($db, $result);
        return array_replace($result, $display);
    }

    private function assertRequest(mixed $request, array $receipt): void
    {
        if (!is_array($request) || $request['REQUEST_KEY'] !== $receipt['request_key']
            || $request['UUID_OPERATION'] !== $receipt['uuid_operation'] || $request['UUID_INTENT'] !== $receipt['uuid_intent']
            || $request['DS_ORDER'] !== $receipt['ds_order'] || (int) $request['IDPAG'] !== $receipt['idpag']
            || $request['SOURCE_TYPE'] !== $receipt['source_type'] || $request['RECIPIENT_KEY'] !== $receipt['recipient_key']
            || RecipientScopedReceiptContract::cents($request['AMOUNT']) !== RecipientScopedReceiptContract::cents($receipt['receipt_amount'])
            || !is_string($request['SNAPSHOT_SHA256'] ?? null)
            || !hash_equals($request['SNAPSHOT_SHA256'], $receipt['snapshot_sha256'])
            || !is_string($request['REQUEST_SHA256'] ?? null)
            || !hash_equals($request['REQUEST_SHA256'], $receipt['request_sha256'])) {
            throw SifException::conflict('Recipient receipt has no matching immutable payment request');
        }
    }

    private function assertApprovedBankReceipt(\PDO $db, mixed $notification, array $intent, array $receipt): void
    {
        $response = is_array($notification) ? trim((string) ($notification['RESPONSE_CODE'] ?? '')) : '';
        if (!is_array($notification) || ($notification['STATUS'] ?? null) !== 'VALIDATED'
            || (int) ($notification['SIGNATURE_VALID'] ?? 0) !== 1
            || preg_match('/^[0-9]{1,4}$/D', $response) !== 1 || (int) $response >= 100
            || (int) ($notification['IDPAG'] ?? 0) !== $receipt['idpag']
            || RecipientScopedReceiptContract::cents($notification['IMPORT'] ?? null) !== RecipientScopedReceiptContract::cents($receipt['receipt_amount'])
            || (!empty($notification['CURRENCY_CODE']) && $notification['CURRENCY_CODE'] !== '978')
            || (!empty($notification['TERMINAL']) && $notification['TERMINAL'] !== (string) ($intent['TERMINAL'] ?? ''))) {
            throw SifException::conflict('Recipient settlement requires its approved matching signed bank receipt');
        }
        // Unlike historical pre-journal workers, this new protocol always
        // requires independently captured signed custody, even on replays.
        $signed = $db->prepare(
            'SELECT PAYLOAD_HASH, IMPORT, RESPONSE_CODE, STATUS FROM redsys_signed_callback_evidence
             WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ? ORDER BY ID LIMIT 3 FOR UPDATE'
        );
        $signed->execute([$receipt['ds_order'], $receipt['ds_order']]);
        $rows = $signed->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) !== 1 || ($rows[0]['STATUS'] ?? null) !== 'CAPTURED'
            || ($rows[0]['RESPONSE_CODE'] ?? null) !== $notification['RESPONSE_CODE']
            || RecipientScopedReceiptContract::cents($rows[0]['IMPORT']) !== RecipientScopedReceiptContract::cents($receipt['receipt_amount'])
            || !is_string($notification['PAYLOAD_HASH'] ?? null)
            || !hash_equals((string) $rows[0]['PAYLOAD_HASH'], $notification['PAYLOAD_HASH'])) {
            throw SifException::conflict('Recipient receipt signed custody is missing or contradictory');
        }
        (new \Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository())->assertWorkerMaySettle($db, $receipt['ds_order']);
    }

    private function replay(\PDO $db, array $receipt, array $request, array $payment): array
    {
        if ($payment['UUID_PAYMENT'] !== $request['UUID_PAYMENT'] || $payment['TIPUS_MOVIMENT'] !== 'CHARGE'
            || $payment['METODE'] !== 'REDSYS' || $payment['SOURCE_CHANNEL'] !== 'REDSYS' || $payment['ESTAT'] !== 'CONFIRMED'
            || $payment['DS_ORDER'] !== $receipt['ds_order'] || $payment['PROVIDER_REF'] !== $receipt['ds_order']
            || (int) $payment['IDPAG'] !== $receipt['idpag']
            || RecipientScopedReceiptContract::cents($payment['IMPORT']) !== RecipientScopedReceiptContract::cents($receipt['receipt_amount'])) {
            throw SifException::conflict('Recipient receipt replay differs from its immutable CHARGE');
        }
        try { $result = json_decode((string) $request['RESULT_JSON'], true, 128, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw SifException::conflict('Recipient request lost its original fiscal result'); }
        if (!is_array($result) || ($result['uuid_payment'] ?? null) !== $payment['UUID_PAYMENT']
            || ($result['recipient_key'] ?? null) !== $receipt['recipient_key']
            || ($result['selected_inscription_ids'] ?? null) !== $receipt['selected_inscription_ids']
            || !is_array($result['invoice_allocations'] ?? null)) {
            throw SifException::conflict('Recipient request result no longer matches its selected receipt');
        }
        $actual = []; $allocations = $this->payments->findAllocations($db, $payment['UUID_PAYMENT']);
        foreach ($allocations as $row) {
            if ($row['TIPUS_ASSIGNACIO'] !== 'INVOICE_PAYMENT' || isset($actual[$row['UUID_FACTURA']])) {
                throw SifException::conflict('Recipient receipt allocation semantics changed');
            }
            $actual[$row['UUID_FACTURA']] = RecipientScopedReceiptContract::cents($row['IMPORT_ASSIGNAT']);
        }
        $expected = [];
        foreach ($result['invoice_allocations'] as $row) {
            if (!is_array($row) || !is_string($row['uuid_factura'] ?? null) || isset($expected[$row['uuid_factura']])) {
                throw SifException::conflict('Recipient request has duplicate fiscal result allocations');
            }
            $expected[$row['uuid_factura']] = RecipientScopedReceiptContract::cents($row['amount'] ?? null);
        }
        ksort($actual, SORT_STRING); ksort($expected, SORT_STRING);
        if ($actual !== $expected || array_sum($actual) !== RecipientScopedReceiptContract::cents($receipt['receipt_amount'])) {
            throw SifException::conflict('Recipient replay allocations differ from its original fiscal result');
        }
        $issued = $this->invoices->findByIdempotencyKey(
            $db, 'SIF|UC088|RECEIPT:' . hash('sha256', $receipt['ds_order']), true
        );
        if (($issued['UUID_FACTURA'] ?? null) !== ($result['new_invoice_uuid'] ?? null)
            || (is_array($issued) && !isset($actual[$issued['UUID_FACTURA']]))) {
            throw SifException::conflict('Recipient replay new invoice differs from its original fiscal result');
        }
        (new PaymentSingleRecipientGuard())->assertLocked($db, [
            'movement_type' => 'CHARGE', 'allocations' => array_map(static fn(string $uuid): array => ['uuid_factura' => $uuid], array_keys($actual)),
        ]);
        (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($db, $payment['UUID_PAYMENT']);
        (new RecipientScopedCheckoutPayerResolver())->assertReplay($db, $receipt, $payment['UUID_PAYMENT']);
        $result['idempotency_reused'] = true;
        return $result;
    }

}
