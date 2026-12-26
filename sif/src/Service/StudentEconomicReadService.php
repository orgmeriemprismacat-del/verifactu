<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentActionEventWriter;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Repository\StudentEconomicReadRepository;

final class StudentEconomicReadService
{
    public function __construct(
        private \PDO $legacyDb,
        private \PDO $sifDb,
        private StudentEconomicReadRepository $reads,
        private InvoiceQueryService $invoiceQuery,
        private SifAuditEventRepository $auditEvents,
        private PaymentActionEventWriter $paymentEvents
    ) {
    }

    public function view(
        array $actor,
        int $anchorEnrollmentId,
        array $auditContext
    ): array {
        $context = array_merge($auditContext, [
            'action' => 'SEARCH',
            'actor_id' => $actor['actor_id'] ?? null,
            'actor_role' => $actor['student_economic_scope_role'] ?? null,
            'reason_code' => 'UC42_ECONOMIC_SEARCH',
        ]);
        $result = (new PaymentActionGateway(
            $this->sifDb, new \Prisma\Sif\Database\TransactionRunner($this->sifDb), $this->paymentEvents
        ))->run($context, function () use ($actor, $anchorEnrollmentId, $auditContext): array {
            $result = $this->viewWithAudit($actor, $anchorEnrollmentId, $auditContext);
            $result['payment_audit_changeset'] = [
                'read_model' => 'STUDENT_ECONOMIC',
                'payment_count' => count($result['payments']),
            ];
            return $result;
        });
        unset($result['payment_audit_changeset']);
        return $result;
    }

    /** A document-only UC042 view, under the same FULL role and audit.
     * It never scans the person's payments, balances or other enrollments. */
    public function viewDocuments(array $actor,int $anchorEnrollmentId,array $auditContext):array
    {
        if ($this->projection($actor)!=='FULL')
            throw SifException::forbidden('Full student economic read scope required');
        $anchor=$this->reads->findDocumentAnchor($this->legacyDb,$anchorEnrollmentId);
        $authorized=$this->authorizedEnrollments($actor,[$anchor],$anchorEnrollmentId);
        if (count($authorized)!==1) throw SifException::forbidden('Student economic access denied');
        $uuids=$this->reads->expandInvoiceRectificationClosure($this->sifDb,
            $this->reads->findInvoiceUuidsForEnrollments($this->sifDb,[$anchorEnrollmentId]));
        $views=[];
        foreach ($uuids as $uuid) {
            try {
                $view=$this->invoiceQuery->viewEnrollmentDocuments($actor,$uuid,$anchorEnrollmentId);
                if ($view!==null) $views[]=$view;
            } catch (SifException $exception) {
                if ((int)$exception->getCode()!==403) throw $exception;
            }
        }
        if ($this->reads->findDocumentAnchor($this->legacyDb,$anchorEnrollmentId)!==$anchor)
            throw SifException::conflict('Student enrollment changed during the identity read');
        $result=['ok'=>true,'read_only'=>true,'projection'=>'FULL','coverage'=>'SELECTED_DOCUMENTS',
            'person'=>['anchor_enrollment_id'=>$anchorEnrollmentId,'identity_basis'=>'ENROLLMENT_ONLY','enrollment_ids'=>[$anchorEnrollmentId]],
            'enrollments'=>[$anchor],'invoices'=>$views];
        $this->auditRead($actor,$anchorEnrollmentId,$auditContext,'FULL',$result,[]);
        return $result;
    }

    private function viewWithAudit(
        array $actor,
        int $anchorEnrollmentId,
        array $auditContext
    ): array {
        $projection = $this->projection($actor);
        $person = $this->reads->findPersonEnrollmentSet(
            $this->legacyDb,
            $anchorEnrollmentId
        );

        $enrollments = $person['enrollments'] ?? [];
        if (!is_array($enrollments) || $enrollments === []) {
            throw SifException::notFound('No student enrollments found');
        }

        $enrollments = $this->authorizedEnrollments(
            $actor,
            $enrollments,
            $anchorEnrollmentId
        );
        $enrollmentIds = array_map(
            static fn (array $row): int => (int) $row['ID'],
            $enrollments
        );

        $candidateInvoices = $this->reads->findInvoiceUuidsForEnrollments(
            $this->sifDb,
            $enrollmentIds
        );
        $candidateInvoices = $this->reads->expandInvoiceRectificationClosure(
            $this->sifDb,
            $candidateInvoices
        );

        $invoiceViews = [];
        $visibleInvoiceUuids = [];
        foreach ($candidateInvoices as $uuidFactura) {
            try {
                $view = $this->invoiceQuery->view($actor, $uuidFactura);
            } catch (SifException $exception) {
                if ((int) $exception->getCode() === 403) {
                    continue;
                }
                throw $exception;
            }

            $invoiceViews[] = $view;
            $visible = trim((string) ($view['invoice']['uuid_factura'] ?? ''));
            if ($visible !== '') {
                $visibleInvoiceUuids[] = $visible;
            }
        }

        $factRelations = $this->reads->findFactRelations(
            $this->sifDb,
            $visibleInvoiceUuids
        );
        $rectifications = $this->reads->findRectifications(
            $this->sifDb,
            $visibleInvoiceUuids
        );
        $fundMovements = $this->reads->findFundMovements(
            $this->sifDb,
            $enrollmentIds
        );
        $payments = $this->reads->findPayments(
            $this->sifDb,
            $visibleInvoiceUuids,
            $fundMovements,
            $factRelations
        );
        $paymentUuids = array_values(array_filter(array_map(
            static fn (array $row): string => trim((string) ($row['UUID_PAYMENT'] ?? '')),
            $payments
        )));

        $allocations = $this->reads->findAllocations(
            $this->sifDb,
            $paymentUuids,
            $visibleInvoiceUuids
        );

        $holderDocument = null;
        foreach ($enrollments as $enrollment) {
            $document = trim((string) ($enrollment['DNI'] ?? ''));
            if ($document !== '') {
                $holderDocument = $document;
                break;
            }
        }

        $credits = $this->reads->findCredits(
            $this->sifDb,
            $enrollmentIds,
            $visibleInvoiceUuids,
            $fundMovements,
            $holderDocument
        );

        $pendingActions = $this->reads->findPendingPaymentActions(
            $this->sifDb,
            $paymentUuids
        );
        $pendingReconciliation = $this->reads->findPendingReconciliation(
            $this->sifDb,
            $visibleInvoiceUuids,
            $paymentUuids
        );

        $fundBalances = $this->fundBalances($enrollmentIds, $fundMovements);
        $invoiceOutstanding = $this->invoiceOutstanding(
            $invoiceViews,
            $allocations,
            $payments
        );
        $summary = $this->summary(
            $projection,
            $credits,
            $payments,
            $fundBalances,
            $invoiceOutstanding
        );

        $beforePayment = array_values(array_filter(
            array_map(
                static fn (array $view): array => $view['invoice'],
                $invoiceViews
            ),
            static fn (array $invoice): bool =>
                (int) ($invoice['emesa_abans_cobrament'] ?? 0) === 1
        ));
        $compensations = array_values(array_filter(
            $payments,
            static fn (array $row): bool =>
                strtoupper((string) ($row['TIPUS_MOVIMENT'] ?? '')) === 'COMPENSATION'
        ));
        $refunds = array_values(array_filter(
            $payments,
            static fn (array $row): bool =>
                strtoupper((string) ($row['TIPUS_MOVIMENT'] ?? '')) === 'REFUND'
        ));
        $transfers = array_values(array_filter(
            $fundMovements,
            static fn (array $row): bool =>
                strtoupper((string) ($row['MOVEMENT_TYPE'] ?? '')) === 'INTERNAL_TRANSFER'
        ));
        $pendingTransactions = array_values(array_filter(
            $payments,
            static fn (array $row): bool =>
                strtoupper((string) ($row['ESTAT'] ?? '')) !== 'CONFIRMED'
        ));
        $creditReview = array_values(array_filter(
            $credits,
            static fn (array $row): bool =>
                ($row['REVIEW_AFTER'] ?? null) !== null
                || !in_array(
                    strtoupper((string) ($row['ESTAT'] ?? '')),
                    ['ACTIVE', 'USED'],
                    true
                )
        ));

        $result = [
            'ok' => true,
            'read_only' => true,
            'projection' => $projection,
            'person' => [
                'anchor_enrollment_id' => $anchorEnrollmentId,
                'identity_basis' => (string) ($person['identity_basis'] ?? 'ENROLLMENT_ONLY'),
                'enrollment_ids' => $enrollmentIds,
            ],
            'enrollments' => $this->projectEnrollments($enrollments, $projection),
            'invoices' => $invoiceViews,
            'fact_rels' => $this->projectFactRelations($factRelations, $projection),
            'invoice_rectifications' => $this->projectRectifications($rectifications, $projection),
            'before_payment_invoices' => $beforePayment,
            'payments' => $this->projectPayments($payments, $projection),
            'payment_allocations' => $this->projectAllocations($allocations, $projection),
            'fund_movements' => $this->projectFundMovements($fundMovements, $projection),
            'credit_balances' => $this->projectCredits($credits, $projection),
            'fund_balances' => $fundBalances,
            'invoice_outstanding' => $projection === 'FULL' ? $invoiceOutstanding : [],
            'compensations' => $this->projectPayments($compensations, $projection),
            'refunds' => $this->projectPayments($refunds, $projection),
            'enrollment_transfers' => $this->projectFundMovements($transfers, $projection),
            'pending_review' => [
                'payment_transactions' => $this->projectPayments($pendingTransactions, $projection),
                'payment_actions' => $pendingActions,
                'reconciliation_items' => $pendingReconciliation,
                'credit_balances' => $this->projectCredits($creditReview, $projection),
                'ledger_integrity' => array_values(array_filter(
                    $fundBalances,
                    static fn (array $row): bool =>
                        ($row['integrity_status'] ?? '') !== 'OK'
                )),
            ],
            'summary' => $summary,
        ];

        $this->auditRead(
            $actor,
            $anchorEnrollmentId,
            $auditContext,
            $projection,
            $result,
            $paymentUuids
        );

        return $result;
    }

    private function projection(array $actor): string
    {
        $scope = $actor['student_economic_scope'] ?? null;
        if (!is_array($scope)) {
            throw SifException::forbidden('Student economic scope is required');
        }

        $projection = strtoupper(trim((string) ($scope['projection'] ?? '')));
        if (!in_array($projection, ['FULL', 'MINIMAL'], true)) {
            throw SifException::forbidden('Student economic projection is not authorized');
        }

        return $projection;
    }

    private function authorizedEnrollments(
        array $actor,
        array $enrollments,
        int $anchorEnrollmentId
    ): array {
        $scope = $actor['student_economic_scope'] ?? [];
        if (($scope['all'] ?? false) === true) {
            return $enrollments;
        }

        $allowed = $scope['enrollments'] ?? null;
        if (!is_array($allowed)) {
            throw SifException::forbidden('Student economic enrollment scope is required');
        }

        $result = [];
        foreach ($enrollments as $enrollment) {
            $id = (string) ((int) ($enrollment['ID'] ?? 0));
            $level = strtoupper((string) ($allowed[$id] ?? ''));
            if (in_array($level, ['FULL', 'MINIMAL'], true)) {
                $result[] = $enrollment;
            }
        }

        if (!in_array(
            $anchorEnrollmentId,
            array_map(static fn (array $row): int => (int) $row['ID'], $result),
            true
        )) {
            throw SifException::forbidden('Student economic access denied');
        }

        return $result;
    }

    private function fundBalances(array $enrollmentIds, array $movements): array
    {
        $balances = [];
        foreach ($enrollmentIds as $id) {
            $balances[(int) $id] = 0;
        }

        $reversed = [];
        foreach ($movements as $movement) {
            if (strtoupper((string) ($movement['MOVEMENT_TYPE'] ?? '')) === 'REVERSAL') {
                $target = trim((string) ($movement['REVERSES_UUID_MOVEMENT'] ?? ''));
                if ($target !== '') {
                    $reversed[$target] = true;
                }
            }
        }

        foreach ($movements as $movement) {
            $type = strtoupper((string) ($movement['MOVEMENT_TYPE'] ?? ''));
            $uuid = trim((string) ($movement['UUID_MOVEMENT'] ?? ''));
            if ($type === 'REVERSAL' || ($uuid !== '' && isset($reversed[$uuid]))) {
                continue;
            }

            $amount = $this->cents($movement['IMPORT'] ?? 0);
            $origin = isset($movement['ID_INSC_ORIGEN']) && $movement['ID_INSC_ORIGEN'] !== null
                ? (int) $movement['ID_INSC_ORIGEN']
                : null;
            $destination = isset($movement['ID_INSC_DESTI']) && $movement['ID_INSC_DESTI'] !== null
                ? (int) $movement['ID_INSC_DESTI']
                : null;

            if (in_array($type, ['EXTERNAL_ALLOCATION', 'COMPENSATION_ALLOCATION'], true)) {
                if ($destination !== null && array_key_exists($destination, $balances)) {
                    $balances[$destination] += $amount;
                }
                continue;
            }

            if ($type === 'INTERNAL_TRANSFER') {
                if ($origin !== null && array_key_exists($origin, $balances)) {
                    $balances[$origin] -= $amount;
                }
                if ($destination !== null && array_key_exists($destination, $balances)) {
                    $balances[$destination] += $amount;
                }
                continue;
            }

            if (in_array($type, ['REFUND_EXIT', 'CREDIT_CREATE'], true)
                && $origin !== null
                && array_key_exists($origin, $balances)
            ) {
                $balances[$origin] -= $amount;
            }
        }

        $result = [];
        foreach ($balances as $id => $cents) {
            $result[] = [
                'id_insc' => $id,
                'available_amount' => $this->amount($cents),
                'integrity_status' => $cents < 0 ? 'NEGATIVE_REVIEW_REQUIRED' : 'OK',
            ];
        }

        return $result;
    }

    private function invoiceOutstanding(
        array $invoiceViews,
        array $allocations,
        array $payments
    ): array {
        $paymentTypes = [];
        foreach ($payments as $payment) {
            $uuid = trim((string) ($payment['UUID_PAYMENT'] ?? ''));
            if ($uuid !== '') {
                $paymentTypes[$uuid] = strtoupper((string) ($payment['TIPUS_MOVIMENT'] ?? ''));
            }
        }

        $effective = [];
        foreach ($allocations as $allocation) {
            $invoice = trim((string) ($allocation['UUID_FACTURA'] ?? ''));
            $payment = trim((string) ($allocation['UUID_PAYMENT'] ?? ''));
            if ($invoice === '' || $payment === '') {
                continue;
            }

            $amount = $this->cents($allocation['IMPORT_ASSIGNAT'] ?? 0);
            $type = $paymentTypes[$payment] ?? '';
            if (in_array($type, ['CHARGE', 'COMPENSATION'], true)) {
                $effective[$invoice] = ($effective[$invoice] ?? 0) + $amount;
            } elseif ($type === 'REFUND') {
                $effective[$invoice] = ($effective[$invoice] ?? 0) - $amount;
            }
        }

        $result = [];
        foreach ($invoiceViews as $view) {
            $invoice = $view['invoice'] ?? [];
            if (!isset($invoice['totals']['total'])) {
                continue;
            }

            $uuid = trim((string) ($invoice['uuid_factura'] ?? ''));
            if ($uuid === '') {
                continue;
            }

            $total = $this->cents($invoice['totals']['total']);
            $outstanding = max(0, $total - ($effective[$uuid] ?? 0));
            $result[] = [
                'uuid_factura' => $uuid,
                'num_visible' => $invoice['num_visible'] ?? null,
                'total' => $this->amount($total),
                'net_allocated' => $this->amount($effective[$uuid] ?? 0),
                'outstanding' => $this->amount($outstanding),
                'estat_cobrament' => $invoice['estat_cobrament'] ?? null,
                'emesa_abans_cobrament' => (int) ($invoice['emesa_abans_cobrament'] ?? 0),
            ];
        }

        return $result;
    }

    private function summary(
        string $projection,
        array $credits,
        array $payments,
        array $fundBalances,
        array $invoiceOutstanding
    ): array {
        $activeCredit = 0;
        $usedCredit = 0;
        foreach ($credits as $credit) {
            $original = $this->cents($credit['IMPORT_ORIGINAL'] ?? 0);
            $available = $this->cents($credit['IMPORT_DISPONIBLE'] ?? 0);
            if (strtoupper((string) ($credit['ESTAT'] ?? '')) === 'ACTIVE') {
                $activeCredit += $available;
            }
            $usedCredit += max(0, $original - $available);
        }

        $refunds = 0;
        $compensations = 0;
        $charges = 0;
        foreach ($payments as $payment) {
            $amount = $this->cents($payment['IMPORT'] ?? 0);
            $type = strtoupper((string) ($payment['TIPUS_MOVIMENT'] ?? ''));
            if ($type === 'REFUND') {
                $refunds += $amount;
            } elseif ($type === 'COMPENSATION') {
                $compensations += $amount;
            } elseif ($type === 'CHARGE') {
                $charges += $amount;
            }
        }

        $fundAvailable = 0;
        foreach ($fundBalances as $balance) {
            $fundAvailable += $this->cents($balance['available_amount'] ?? 0);
        }

        $outstanding = 0;
        foreach ($invoiceOutstanding as $invoice) {
            $outstanding += $this->cents($invoice['outstanding'] ?? 0);
        }

        return [
            'active_credit' => $this->amount($activeCredit),
            'used_credit' => $this->amount($usedCredit),
            'enrollment_fund_available' => $this->amount($fundAvailable),
            'confirmed_charge_total' => $this->amount($charges),
            'compensation_total' => $this->amount($compensations),
            'refund_total' => $this->amount($refunds),
            'invoice_outstanding_total' => $projection === 'FULL'
                ? $this->amount($outstanding)
                : null,
        ];
    }

    private function projectEnrollments(array $rows, string $projection): array
    {
        if ($projection === 'FULL') {
            return $rows;
        }

        return array_map(static fn (array $row): array => [
            'ID' => (int) $row['ID'],
            'NOM' => $row['NOM'] ?? null,
            'COGNOMS' => $row['COGNOMS'] ?? null,
            'PERFIL' => $row['PERFIL'] ?? null,
        ], $rows);
    }

    private function projectFactRelations(array $rows, string $projection): array
    {
        if ($projection === 'FULL') {
            return $rows;
        }

        return array_map(static fn (array $row): array => [
            'UUID_FACTURA' => $row['UUID_FACTURA'] ?? null,
            'SOURCE_TYPE' => $row['SOURCE_TYPE'] ?? null,
            'SOURCE_ID' => $row['SOURCE_ID'] ?? null,
            'RELATION_TYPE' => $row['RELATION_TYPE'] ?? null,
            'VISIBLE_ALUMNE' => isset($row['VISIBLE_ALUMNE'])
                ? (int) $row['VISIBLE_ALUMNE']
                : null,
        ], $rows);
    }

    private function projectRectifications(array $rows, string $projection): array
    {
        if ($projection === 'FULL') {
            return $rows;
        }

        return array_map(static fn (array $row): array => [
            'UUID_FACTURA_RECTIFICATIVA' => $row['UUID_FACTURA_RECTIFICATIVA'] ?? null,
            'UUID_FACTURA_RECTIFICADA' => $row['UUID_FACTURA_RECTIFICADA'] ?? null,
            'RECTIFICATIVA_NUM_VISIBLE' => $row['RECTIFICATIVA_NUM_VISIBLE'] ?? null,
            'RECTIFICADA_NUM_VISIBLE' => $row['RECTIFICADA_NUM_VISIBLE'] ?? null,
            'CREATED_AT' => $row['CREATED_AT'] ?? null,
        ], $rows);
    }

    private function projectPayments(array $rows, string $projection): array
    {
        if ($projection === 'FULL') {
            return $rows;
        }

        return array_map(static fn (array $row): array => [
            'UUID_PAYMENT' => $row['UUID_PAYMENT'] ?? null,
            'TIPUS_MOVIMENT' => $row['TIPUS_MOVIMENT'] ?? null,
            'IMPORT' => $row['IMPORT'] ?? null,
            'DATA_MOVIMENT' => $row['DATA_MOVIMENT'] ?? null,
            'ESTAT' => $row['ESTAT'] ?? null,
        ], $rows);
    }

    private function projectAllocations(array $rows, string $projection): array
    {
        if ($projection === 'FULL') {
            return $rows;
        }

        return array_map(static fn (array $row): array => [
            'UUID_PAYMENT' => $row['UUID_PAYMENT'] ?? null,
            'UUID_FACTURA' => $row['UUID_FACTURA'] ?? null,
            'IMPORT_ASSIGNAT' => $row['IMPORT_ASSIGNAT'] ?? null,
            'TIPUS_ASSIGNACIO' => $row['TIPUS_ASSIGNACIO'] ?? null,
        ], $rows);
    }

    private function projectFundMovements(array $rows, string $projection): array
    {
        if ($projection === 'FULL') {
            return $rows;
        }

        return array_map(static fn (array $row): array => [
            'UUID_MOVEMENT' => $row['UUID_MOVEMENT'] ?? null,
            'MOVEMENT_TYPE' => $row['MOVEMENT_TYPE'] ?? null,
            'UUID_PAYMENT' => $row['UUID_PAYMENT'] ?? null,
            'UUID_CREDIT' => $row['UUID_CREDIT'] ?? null,
            'UUID_FACTURA' => $row['UUID_FACTURA'] ?? null,
            'ID_INSC_ORIGEN' => $row['ID_INSC_ORIGEN'] ?? null,
            'ID_INSC_DESTI' => $row['ID_INSC_DESTI'] ?? null,
            'IMPORT' => $row['IMPORT'] ?? null,
            'CURRENCY' => $row['CURRENCY'] ?? null,
            'REVERSES_UUID_MOVEMENT' => $row['REVERSES_UUID_MOVEMENT'] ?? null,
            'CREATED_AT' => $row['CREATED_AT'] ?? null,
        ], $rows);
    }

    private function projectCredits(array $rows, string $projection): array
    {
        if ($projection === 'FULL') {
            return $rows;
        }

        return array_map(static fn (array $row): array => [
            'UUID_CREDIT' => $row['UUID_CREDIT'] ?? null,
            'IMPORT_ORIGINAL' => $row['IMPORT_ORIGINAL'] ?? null,
            'IMPORT_DISPONIBLE' => $row['IMPORT_DISPONIBLE'] ?? null,
            'REVIEW_AFTER' => $row['REVIEW_AFTER'] ?? null,
            'ESTAT' => $row['ESTAT'] ?? null,
        ], $rows);
    }

    private function auditRead(
        array $actor,
        int $anchorEnrollmentId,
        array $auditContext,
        string $projection,
        array $result,
        array $paymentUuids
    ): void {
        foreach ([
            'request_id',
            'correlation_id',
            'source_environment',
            'source_channel',
            'actor_type',
        ] as $field) {
            if (trim((string) ($auditContext[$field] ?? '')) === '') {
                throw SifException::validation('Missing student economic audit field: ' . $field);
            }
        }

        $ownsTransaction = !$this->sifDb->inTransaction();
        if ($ownsTransaction) {
            $this->sifDb->beginTransaction();
        }

        try {
            $occurredAt = (new \DateTimeImmutable(
                'now',
                new \DateTimeZone('Europe/Madrid')
            ))->format('Y-m-d H:i:s.u');

            $this->auditEvents->append($this->sifDb, [
                'request_id' => $auditContext['request_id'],
                'correlation_id' => $auditContext['correlation_id'],
                'action' => 'STUDENT_ECONOMIC_VIEW',
                'result' => 'SUCCEEDED',
                'resource_type' => 'STUDENT_ECONOMIC_READ_MODEL',
                'resource_id' => 'INSC:' . $anchorEnrollmentId,
                'source_environment' => $auditContext['source_environment'],
                'source_channel' => $auditContext['source_channel'],
                'actor_type' => $auditContext['actor_type'],
                'actor_id' => $actor['actor_id'] ?? null,
                'actor_role' => $actor['student_economic_scope_role'] ?? null,
                'reason_code' => 'UC42_ECONOMIC_READ',
                'changeset' => [
                    'projection' => $projection,
                    'coverage' => $result['coverage'] ?? 'STUDENT_ECONOMIC',
                    'enrollment_count' => count($result['enrollments'] ?? []),
                    'invoice_count' => count($result['invoices'] ?? []),
                    'payment_count' => count($result['payments'] ?? []),
                    'fund_movement_count' => count($result['fund_movements'] ?? []),
                    'credit_count' => count($result['credit_balances'] ?? []),
                ],
                'occurred_at' => $occurredAt,
            ]);

            foreach (array_values(array_unique($paymentUuids)) as $uuidPayment) {
                $this->paymentEvents->append($this->sifDb, [
                    'uuid_payment' => $uuidPayment,
                    'request_id' => $auditContext['request_id'],
                    'correlation_id' => $auditContext['correlation_id'],
                    'action' => 'VIEW',
                    'result' => 'SUCCEEDED',
                    'is_terminal' => true,
                    'source_environment' => $auditContext['source_environment'],
                    'source_channel' => $auditContext['source_channel'],
                    'actor_type' => $auditContext['actor_type'],
                    'actor_id' => $actor['actor_id'] ?? null,
                    'actor_role' => $actor['student_economic_scope_role'] ?? null,
                    'reason_code' => 'UC42_ECONOMIC_READ',
                    'changeset' => [
                        'read_model' => 'STUDENT_ECONOMIC',
                        'anchor_enrollment_id' => $anchorEnrollmentId,
                    ],
                    'occurred_at' => $occurredAt,
                ]);
            }

            if ($ownsTransaction) {
                $this->sifDb->commit();
            }
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $this->sifDb->inTransaction()) {
                $this->sifDb->rollBack();
            }
            throw $exception;
        }
    }

    private function cents(mixed $value): int
    {
        if (!is_numeric($value)) {
            return 0;
        }

        return (int) round(((float) $value) * 100);
    }

    private function amount(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $absolute = abs($cents);

        return $sign
            . intdiv($absolute, 100)
            . '.'
            . str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }
}
