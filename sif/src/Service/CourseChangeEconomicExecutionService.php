<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\PaymentActionEventWriter;
use Prisma\Sif\Repository\CourseChangeRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\OperationalEventRepository;

final class CourseChangeEconomicExecutionService
{
    public function __construct(
        private \PDO $db,
        private CourseChangeRepository $events,
        private EnrollmentFundMovementRepository $funds,
        private ManualRefundService $refunds,
        private CreditBalanceService $credits,
        private OperationalEventRepository $operations,
        private CourseChangeFundReconciliationService $reconciliation,
        private CourseChangeTargetInvoiceBindingService $targetInvoiceBinding,
        private ?PaymentActionEventWriter $auditEvents = null,
        private ?string $auditEnvironment = null
    ) {
        $this->auditEvents ??= new PaymentActionEventRepository(new UuidGenerator());
        $this->auditEnvironment ??= (string) (getenv('SIF_ENV') ?: 'local');
    }

    public function execute(string $uuidEvent, int $targetEnrollmentId, string $actorId,
        ?string $actorRole = null, array $input = [], ?string $auditRequestId = null): array
    {
        $uuidEvent = strtolower(trim($uuidEvent)); $actorId = trim($actorId);
        if ($uuidEvent === '' || $targetEnrollmentId <= 0 || $actorId === '') {
            throw SifException::validation('Invalid course-change economic execution context');
        }
        // Immutable correlation is read as an audit hint; business state is still
        // reloaded under FOR UPDATE inside the economic transaction.
        $hint = $this->events->findByUuid($this->db, $uuidEvent, false);
        $context = (new PaymentAuditContextFactory())->build(
            ['env' => $this->auditEnvironment],
            ['request_id' => $auditRequestId ?? (new UuidGenerator())->generate(), 'actor_id' => $actorId,
                'roles' => $actorRole === null ? [] : [$actorRole]],
            ['correlation_id' => $hint['CORRELATION_ID'] ?? $uuidEvent],
            'RECONCILE', 'INTRANET', 'UC086_COURSE_CHANGE_ECONOMIC'
        );
        $context['changeset'] = ['audit_scope' => 'COURSE_CHANGE_ECONOMIC',
            'uuid_change' => $uuidEvent, 'target_enrollment_id' => $targetEnrollmentId];
        $gateway = new PaymentActionGateway($this->db, new TransactionRunner($this->db), $this->auditEvents);
        return $gateway->runService($context, function (TransactionRunner $runner, array $linked) use (
            $uuidEvent, $targetEnrollmentId, $actorId, $actorRole, $input
        ): array {
            $auditItems = [];
            return $runner->withBeforeCommit(function (\PDO $db, array $result) use ($linked, &$auditItems): void {
                $actions = ['REALLOCATE_COLLECTED_FUNDS' => 'REALLOCATE', 'CREATE_CREDIT_EXCESS' => 'RECONCILE',
                    'REFUND_EXCESS' => 'LINK_REFUND', 'APPLY_CREDIT' => 'LINK_COMPENSATION'];
                foreach ($auditItems as $item) {
                    $type = $item['type'];
                    $execution = $item['execution'];
                    if (!isset($actions[$type]) || !is_array($execution)) {
                        throw new \RuntimeException('Unsupported economic audit result');
                    }
                    $payment = $execution['uuid_payment'] ?? null;
                    if (in_array($type, ['REFUND_EXCESS', 'APPLY_CREDIT'], true)
                        && (!is_string($payment) || trim($payment) === '')) {
                        throw new \RuntimeException('Economic audit requires payment identity');
                    }
                    $this->auditEvents->append($db, array_merge($linked, [
                        'uuid_payment' => $payment, 'action' => $actions[$type],
                        'result' => ($execution['idempotency_reused'] ?? false) === true ? 'REUSED' : 'SUCCEEDED',
                        'is_terminal' => true, 'changeset' => [
                            'audit_scope' => 'COURSE_CHANGE_ECONOMIC_ITEM',
                            'uuid_change' => $result['uuid_event'], 'movement_type' => $type,
                            'uuid_credit' => $execution['uuid_credit'] ?? null,
                            'uuid_movement' => $item['uuid_movement'],
                        ],
                    ]));
                }
            })->run(function () use ($uuidEvent, $targetEnrollmentId, $actorId, $actorRole, $input, &$auditItems): array {
                return $this->executeInTransaction($uuidEvent, $targetEnrollmentId, $actorId, $actorRole, $input, $auditItems);
            });
        });
    }

    private function executeInTransaction(
        string $uuidEvent,
        int $targetEnrollmentId,
        string $actorId,
        ?string $actorRole = null,
        array $input,
        array &$auditItems
    ): array {
        $uuidEvent = strtolower(trim($uuidEvent));
        $actorId = trim($actorId);
        if ($uuidEvent === '' || $targetEnrollmentId <= 0 || $actorId === '') {
            throw SifException::validation(
                'Invalid course-change economic execution context'
            );
        }

        $event = $this->events->findByUuid($this->db, $uuidEvent, true);
        if ($event === null) {
            throw SifException::notFound('Course change event not found');
        }

        $status = strtoupper((string) $event['STATUS']);
        $storedTarget = (int) ($event['TARGET_ENROLLMENT_ID'] ?? 0);
        if ($storedTarget > 0 && $storedTarget !== $targetEnrollmentId) {
            throw SifException::conflict(
                'Course change economic execution target changed'
            );
        }

        if (in_array($status, [
            'ACADEMIC_PENDING',
            'COMMUNICATION_PENDING',
            'COMPLETED',
        ], true)) {
            return [
                'ok' => true,
                'uuid_event' => $uuidEvent,
                'status' => $status,
                'target_enrollment_id' => $storedTarget > 0
                    ? $storedTarget
                    : $targetEnrollmentId,
                'correlation_id' => (string) $event['CORRELATION_ID'],
                'idempotency_reused' => true,
                'movements' => $this->events->movements(
                    $this->db,
                    $uuidEvent
                ),
            ];
        }

        if ($status !== 'ECONOMIC_PENDING') {
            throw SifException::conflict(
                'Course change is not waiting for economic execution'
            );
        }

        $preview = $this->decode(
            (string) ($event['PREVIEW_JSON'] ?? ''),
            'Course change preview snapshot is malformed'
        );
        $movements = $this->events->movements($this->db, $uuidEvent);
        $executionResults = [];
        $correlationId = (string) $event['CORRELATION_ID'];
        $sourceEnrollmentId = (int) $event['SOURCE_ENROLLMENT_ID'];

        $fundProvenance = strtoupper((string) (
            $preview['source_funds']['provenance'] ?? ''
        ));
        $reconciliation = $this->reconciliation->reconcile(
            $sourceEnrollmentId,
            $fundProvenance === 'SIF_INVOICE_RECONCILABLE'
                ? (array) ($preview['invoices'] ?? [])
                : [],
            $correlationId
        );
        $reconciliation['provenance'] = $fundProvenance;
        $beforeSourceFunds = (string) $reconciliation['available_funds'];
        $expectedSourceFunds = $this->money((string) (
            $preview['impact']['paid_amount'] ?? '0.00'
        ));
        if ($this->cents($beforeSourceFunds)
            !== $this->cents($expectedSourceFunds)
        ) {
            throw SifException::conflict(
                'Course change source funds changed after confirmation'
            );
        }

        foreach ($movements as $movement) {
            if (strtoupper((string) ($movement['STATUS'] ?? ''))
                !== 'PLANNED'
            ) {
                continue;
            }

            $type = strtoupper((string) $movement['MOVEMENT_TYPE']);
            $amount = $this->money((string) $movement['AMOUNT']);
            $details = $this->decode(
                (string) ($movement['DETAILS_JSON'] ?? '{}'),
                'Course change economic movement details are malformed'
            );
            $result = match ($type) {
                'REALLOCATE_COLLECTED_FUNDS' =>
                    $this->executeTransfer(
                        $uuidEvent,
                        $sourceEnrollmentId,
                        $targetEnrollmentId,
                        $amount,
                        $correlationId
                    ),
                'CREATE_CREDIT_EXCESS' =>
                    $this->executeCredit(
                        $uuidEvent,
                        $sourceEnrollmentId,
                        $amount,
                        $correlationId,
                        $preview
                    ),
                'REFUND_EXCESS' =>
                    $this->executeRefund(
                        $uuidEvent,
                        $sourceEnrollmentId,
                        $amount,
                        $correlationId,
                        $preview,
                        (array) ($input['refund'] ?? [])
                    ),
                'APPLY_CREDIT' =>
                    $this->executeCreditCompensation(
                        $uuidEvent,
                        $targetEnrollmentId,
                        $amount,
                        $correlationId,
                        $details,
                        $input,
                        $preview,
                        $actorId,
                        $actorRole
                    ),
                default => throw SifException::conflict(
                    'Unsupported planned course-change economic movement: '
                    . $type
                ),
            };

            $this->events->markEconomicMovementCommitted(
                $this->db,
                (string) $movement['UUID_MOVEMENT'],
                $result
            );
            $auditItems[] = ['type' => $type, 'execution' => $result,
                'uuid_movement' => (string) $movement['UUID_MOVEMENT']];
            $executionResults[$type] = $result;
        }

        if ($this->events->hasPendingEconomicMovements(
            $this->db,
            $uuidEvent
        )) {
            throw SifException::conflict(
                'Course change still has pending economic movements'
            );
        }

        $remaining = $this->funds->availableAmountForInscription(
            $this->db,
            $sourceEnrollmentId,
            true
        );
        if ($this->cents($remaining) !== 0) {
            throw SifException::conflict(
                'Course change economic execution did not fully resolve source enrollment funds'
            );
        }

        $afterMovements = $this->events->movements(
            $this->db,
            $uuidEvent
        );
        $refundPaymentUuid = null;
        if (isset($executionResults['REFUND_EXCESS'])
            && is_array($executionResults['REFUND_EXCESS'])
        ) {
            $refundPaymentUuid = trim((string) (
                $executionResults['REFUND_EXCESS']['uuid_payment'] ?? ''
            ));
        }
        $invoice = is_array($preview['invoice'] ?? null)
            ? $preview['invoice']
            : [];
        $uuidFactura = trim((string) (
            $invoice['uuid_factura'] ?? ''
        ));

        $operationalEventUuid = $this->operations->append(
            $this->db,
            [
                'operation_type' =>
                    'COURSE_CHANGE_ECONOMIC_EXECUTION',
                'source_type' => 'INSCRIPCIO',
                'source_id' => (string) $sourceEnrollmentId,
                'uuid_factura' =>
                    $uuidFactura !== '' ? $uuidFactura : null,
                'uuid_payment' =>
                    $refundPaymentUuid !== ''
                        ? $refundPaymentUuid
                        : null,
                'fiscal_impact' =>
                    (string) ($event['FISCAL_ACTION'] ?? 'NONE'),
                'economic_impact' => 'COURSE_CHANGE_FUNDS',
                'status' => 'COMPLETED',
                'reason_code' => 'UC006_COURSE_CHANGE',
                'before_snapshot' => [
                    'event_status' => $status,
                    'economic_action' =>
                        (string) ($event['ECONOMIC_ACTION'] ?? 'NONE'),
                    'fiscal_action' =>
                        (string) ($event['FISCAL_ACTION'] ?? 'NONE'),
                    'source_enrollment_id' => $sourceEnrollmentId,
                    'target_enrollment_id' => $targetEnrollmentId,
                    'source_available_funds' => $beforeSourceFunds,
                    'reconciliation' => $reconciliation,
                    'movements' => $movements,
                ],
                'after_snapshot' => [
                    'event_status' => 'ACADEMIC_PENDING',
                    'source_enrollment_id' => $sourceEnrollmentId,
                    'target_enrollment_id' => $targetEnrollmentId,
                    'source_available_funds' => $remaining,
                    'movements' => $afterMovements,
                    'executions' => $executionResults,
                ],
                'actor_type' => 'INTERNAL_USER',
                'actor_id' => $actorId,
                'actor_role' => $actorRole,
                'source_channel' => 'INTRANET',
                'correlation_id' => $correlationId,
                'occurred_at' => $this->movementDate(),
            ]
        );

        $this->events->appendPhase(
            $this->db,
            $uuidEvent,
            'ECONOMIC',
            'COMPLETED',
            [
                'target_enrollment_id' => $targetEnrollmentId,
                'remaining_source_funds' => $remaining,
                'executions' => $executionResults,
                'uuid_operational_event' => $operationalEventUuid,
            ],
            $actorId
        );
        $this->events->transition(
            $this->db,
            $uuidEvent,
            ['ECONOMIC_PENDING'],
            'ACADEMIC_PENDING',
            $targetEnrollmentId
        );

        return [
            'ok' => true,
            'uuid_event' => $uuidEvent,
            'status' => 'ACADEMIC_PENDING',
            'target_enrollment_id' => $targetEnrollmentId,
            'correlation_id' => $correlationId,
            'remaining_source_funds' => $remaining,
            'reconciliation' => $reconciliation,
            'idempotency_reused' => false,
            'uuid_operational_event' => $operationalEventUuid,
            'executions' => $executionResults,
            'movements' => $this->events->movements(
                $this->db,
                $uuidEvent
            ),
        ];
    }

    private function executeTransfer(
        string $uuidEvent,
        int $sourceEnrollmentId,
        int $targetEnrollmentId,
        string $amount,
        string $correlationId
    ): array {
        return $this->funds->insertOrReuseInternalTransfer(
            $this->db,
            [
                'idempotency_key' =>
                    'UC071|' . $uuidEvent . '|REALLOCATE',
                'order' => 1,
                'id_insc_origin' => $sourceEnrollmentId,
                'id_insc_destination' => $targetEnrollmentId,
                'amount' => $amount,
                'currency' => 'EUR',
                'correlation_id' => $correlationId,
                'notes' =>
                    'UC-006/071 canonical course-change fund reallocation',
            ]
        );
    }

    private function executeCredit(
        string $uuidEvent,
        int $sourceEnrollmentId,
        string $amount,
        string $correlationId,
        array $preview
    ): array {
        $invoice = is_array($preview['invoice'] ?? null)
            ? $preview['invoice']
            : [];
        $holder = is_array($preview['holder'] ?? null)
            ? $preview['holder']
            : [];
        $holderName = trim((string) (
            $invoice['billing_name']
            ?? $holder['name']
            ?? ''
        ));
        $holderNif = trim((string) (
            $invoice['billing_nif']
            ?? $holder['nif_cif']
            ?? ''
        ));
        $invoiceUuid = trim((string) ($invoice['uuid_factura'] ?? ''));

        if ($holderName === '' || $holderNif === '') {
            throw SifException::conflict(
                'Course-change credit requires an authoritative holder name and fiscal identifier'
            );
        }

        $creditInput = [
                'holder_type' => 'BILLING_PARTY',
                'holder_name' => $holderName,
                'holder_nif_cif' => $holderNif,
                'amount' => $amount,
                'source_type' => 'COURSE_CHANGE',
                'source_id' => $sourceEnrollmentId,
                'source_enrollment_id' => $sourceEnrollmentId,
                'idempotency_key' =>
                    'UC071|' . $uuidEvent . '|CREDIT_EXCESS',
                'correlation_id' => $correlationId,
            ];
        if ($invoiceUuid !== '') {
            $creditInput['uuid_factura_origen'] = $invoiceUuid;
        }

        return $this->credits->createCreditInTransaction(
            $this->db,
            $creditInput
        );
    }

    private function executeRefund(
        string $uuidEvent,
        int $sourceEnrollmentId,
        string $amount,
        string $correlationId,
        array $preview,
        array $refund
    ): array {
        if (filter_var(
            $refund['confirmed'] ?? false,
            FILTER_VALIDATE_BOOL
        ) !== true) {
            throw SifException::conflict(
                'Course-change refund requires confirmed external evidence'
            );
        }

        $invoice = is_array($preview['invoice'] ?? null)
            ? $preview['invoice']
            : [];
        $invoiceUuid = trim((string) ($invoice['uuid_factura'] ?? ''));
        if ($invoiceUuid === '') {
            throw SifException::conflict(
                'Course-change refund requires one SIF invoice'
            );
        }

        $reference = trim((string) ($refund['reference'] ?? ''));
        $movementDate = trim((string) ($refund['movement_date'] ?? ''));
        $method = strtoupper(trim((string) ($refund['method'] ?? '')));
        $bank = trim((string) ($refund['bank'] ?? ''));

        if ($method === 'REDSYS') {
            throw SifException::conflict(
                'Course-change Redsys refund requires authoritative provider evidence; this flow cannot create it from operator confirmation'
            );
        }
        if (!in_array($method, ['TRANSFERENCIA', 'MANUAL'], true)) {
            throw SifException::validation(
                'Unsupported course-change refund method'
            );
        }
        if ($reference === '' || $movementDate === '') {
            throw SifException::validation(
                'Course-change refund evidence is incomplete'
            );
        }
        if ($method === 'TRANSFERENCIA' && $bank === '') {
            throw SifException::validation(
                'Course-change bank transfer refund requires bank identity'
            );
        }

        $result = $this->refunds->registerByUuid(
            $this->db,
            $invoiceUuid,
            [
                'amount' => $amount,
                'movement_date' => $movementDate,
                'method' => $method,
                'reference' => $reference,
                'bank' => $bank !== '' ? $bank : null,
                'notes' =>
                    'UC-006/071 course-change excess refund with operator evidence',
                'source_enrollment_id' => $sourceEnrollmentId,
                'idempotency_key' =>
                    'UC071|' . $uuidEvent . '|REFUND_EXCESS',
                'correlation_id' => $correlationId,
            ]
        );
        $result['refund_evidence'] = [
            'verification_mode' => $method === 'TRANSFERENCIA'
                ? 'BANK_REFERENCE_OPERATOR_CONFIRMED'
                : 'MANUAL_OPERATOR_CONFIRMED',
            'method' => $method,
            'reference' => $reference,
            'movement_date' => $movementDate,
            'bank' => $bank !== '' ? $bank : null,
            'provider_verified' => false,
        ];

        return $result;
    }

    private function executeCreditCompensation(
        string $uuidEvent,
        int $targetEnrollmentId,
        string $amount,
        string $correlationId,
        array $details,
        array $input,
        array $preview,
        string $actorId,
        ?string $actorRole
    ): array {
        $uuidCredit = strtolower(trim((string) (
            $details['uuid_credit'] ?? ''
        )));
        if ($uuidCredit === '') {
            throw SifException::conflict(
                'Course-change credit compensation has no selected credit'
            );
        }

        $requestedTargetInvoiceUuid = strtolower(trim((string) (
            $input['target_invoice_uuid'] ?? ''
        )));
        $fiscal = $this->events->fiscalEffect(
            $this->db,
            $uuidEvent
        );
        $verifiedReplacementUuid = strtolower(trim((string) (
            $fiscal['UUID_FACTURA_REEMESA'] ?? ''
        )));

        if ($verifiedReplacementUuid !== '') {
            if ($requestedTargetInvoiceUuid !== ''
                && !hash_equals(
                    $verifiedReplacementUuid,
                    $requestedTargetInvoiceUuid
                )
            ) {
                throw SifException::conflict(
                    'Course-change compensation target invoice differs from verified fiscal replacement'
                );
            }
            $targetInvoiceUuid = $verifiedReplacementUuid;
        } else {
            $targetInvoiceUuid = $requestedTargetInvoiceUuid;
        }

        if ($targetInvoiceUuid === '') {
            throw SifException::conflict(
                'Course-change credit compensation requires a target SIF invoice'
            );
        }

        $invoice = is_array($preview['invoice'] ?? null)
            ? $preview['invoice']
            : [];
        $holder = is_array($preview['holder'] ?? null)
            ? $preview['holder']
            : [];
        $binding = $this->targetInvoiceBinding->bind(
            $uuidEvent,
            $targetEnrollmentId,
            $targetInvoiceUuid,
            (string) ($preview['impact']['target_total'] ?? ''),
            (string) (
                $invoice['billing_nif']
                ?? $holder['nif_cif']
                ?? ''
            ),
            $actorId,
            $actorRole,
            $correlationId
        );

        $result = $this->credits->applyCreditByUuidInTransaction(
            $this->db,
            $uuidCredit,
            $targetInvoiceUuid,
            [
                'amount' => $amount,
                'movement_date' => $this->movementDate(),
                'target_enrollment_id' => $targetEnrollmentId,
                'idempotency_key' =>
                    'UC071|' . $uuidEvent . '|APPLY_CREDIT|' . $uuidCredit,
                'correlation_id' => $correlationId,
                'notes' =>
                    'UC-006/071 course-change credit compensation',
            ]
        );
        $result['target_invoice_binding'] = $binding;

        return $result;
    }

    private function movementDate(): string
    {
        $timezone = new \DateTimeZone(
            trim((string) (
                getenv('SIF_BUSINESS_TIMEZONE') ?: 'Europe/Madrid'
            ))
        );

        return (new \DateTimeImmutable('now', $timezone))
            ->format('Y-m-d H:i:s');
    }

    private function decode(string $json, string $message): array
    {
        try {
            $decoded = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict($message);
        }

        if (!is_array($decoded)) {
            throw SifException::conflict($message);
        }

        return $decoded;
    }

    private function money(string $value): string
    {
        $value = str_replace(',', '.', trim($value));
        if (preg_match('/^\d+(?:\.\d{1,2})?$/D', $value) !== 1) {
            throw SifException::conflict(
                'Invalid stored course-change monetary value'
            );
        }

        return number_format((float) $value, 2, '.', '');
    }

    private function cents(string $value): int
    {
        [$whole, $decimals] = array_pad(
            explode('.', $this->money($value), 2),
            2,
            '00'
        );

        return ((int) $whole * 100)
            + (int) substr(str_pad($decimals, 2, '0'), 0, 2);
    }
}
