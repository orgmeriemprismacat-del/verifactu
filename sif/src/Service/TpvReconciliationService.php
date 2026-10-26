<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\TpvReconciliationRepository;

final class TpvReconciliationService
{
    public function __construct(
        private TransactionRunner $transactions,
        private TpvReconciliationRepository $reconciliations
    ) {
    }

    public function reconcile(
        string $inputHash,
        string $idempotencyKey,
        string $actorId,
        string $correlationId,
        array $rows
    ): array {
        // UC-086 runService supplies a single-use TransactionRunner. Never
        // open a second transaction in the same audited request after a
        // rolled-back deadlock, lock timeout or run-key collision. A fresh
        // signed request with the SAME review/idempotency key may recover it.
        // Commit/after-commit failures are not retryable here.
        $operationCompleted = false;
        try {
            return $this->reconcileAttempt($inputHash, $idempotencyKey, $actorId, $correlationId, $rows, $operationCompleted);
        } catch (\PDOException $error) {
            if ($operationCompleted) {
                throw $error;
            }
            $driverCode = (int) ($error->errorInfo[1] ?? 0);
            $runKeyRace = $driverCode === 1062
                && str_contains(strtoupper($error->getMessage()), 'IDEMPOTENCY_KEY');
            if ($runKeyRace || in_array($driverCode, [1213, 1205], true)) {
                throw SifException::unavailable(
                    'TPV reconciliation is busy; submit a new signed request with the same review key'
                );
            }
            throw $error;
        }
    }

    private function reconcileAttempt(
        string $inputHash,
        string $idempotencyKey,
        string $actorId,
        string $correlationId,
        array $rows,
        bool &$operationCompleted
    ): array {
        $inputHash = strtolower(trim($inputHash));
        $idempotencyKey = trim($idempotencyKey);
        $actorId = trim($actorId);
        $correlationId = trim($correlationId);

        if (preg_match('/^[a-f0-9]{64}$/D', $inputHash) !== 1) {
            throw SifException::validation('Invalid TPV reconciliation input hash');
        }
        if ($idempotencyKey === '' || mb_strlen($idempotencyKey, 'UTF-8') > 140) {
            throw SifException::validation('Invalid TPV reconciliation idempotency key');
        }
        if ($actorId === '' || mb_strlen($actorId, 'UTF-8') > 120) {
            throw SifException::validation('Invalid TPV reconciliation actor');
        }
        if ($correlationId === '' || mb_strlen($correlationId, 'UTF-8') > 120) {
            throw SifException::validation('Invalid TPV reconciliation correlation id');
        }
        if ($rows === [] || count($rows) > 5000) {
            throw SifException::validation('TPV reconciliation requires 1 to 5000 rows');
        }

        // Validate the full normalized batch before writes and before any
        // replay: a client-supplied file hash is not proof of row identity.
        if (!array_is_list($rows)) {
            throw SifException::validation('TPV reconciliation rows must be a list');
        }
        $normalizedRows = [];
        foreach ($rows as $index => $row) {
            if (!is_array($row)) {
                throw SifException::validation('Invalid TPV reconciliation row ' . ($index + 1));
            }
            $normalizedRows[] = $this->normalizeRow($row, $index);
        }
        $this->assertSourceLineSequence($normalizedRows);

        return $this->transactions->run(function (\PDO $db) use (
            $inputHash,
            $idempotencyKey,
            $actorId,
            $correlationId,
            $normalizedRows,
            &$operationCompleted
        ): array {
            $existing = $this->reconciliations->findRunByIdempotencyKey(
                $db,
                $idempotencyKey,
                true
            );
            if ($existing !== null) {
                if (($existing['RECONCILIATION_TYPE'] ?? '') !== 'TPV_FILE'
                    || ($existing['SOURCE_SYSTEM'] ?? '') !== 'REDSYS') {
                    throw SifException::conflict('Reconciliation key belongs to another source');
                }
                // A review key is scoped to the actor who originally started it.
                // Matching hashes and rows cannot authorize cross-actor disclosure.
                $this->assertReplayOwner($existing, $actorId);
                if (!hash_equals(
                    strtolower((string) $existing['INPUT_HASH']),
                    $inputHash
                )) {
                    throw SifException::conflict(
                        'TPV reconciliation idempotency key already exists for another file'
                    );
                }

                if ((string) ($existing['STATUS'] ?? '') !== 'COMPLETED') {
                    throw SifException::conflict('TPV reconciliation run is not complete');
                }

                $projection = $this->projection($db, $existing, true);
                $this->assertReplayMatches($normalizedRows, $projection['items']);

                $operationCompleted = true;
                return $projection;
            }

            $run = $this->reconciliations->createRun(
                $db,
                $inputHash,
                $idempotencyKey,
                $actorId,
                $correlationId
            );

            $summary = [
                'rows' => 0,
                'matched' => 0,
                'pending' => 0,
                'conflicts' => 0,
                'missing_source' => 0,
            ];

            $orderCounts = [];
            foreach ($normalizedRows as $row) {
                $identity = $row['ds_order'] . '|' . $row['movement_type'];
                $orderCounts[$identity] = ($orderCounts[$identity] ?? 0) + 1;
            }
            foreach ($normalizedRows as $row) {
                $identity = $row['ds_order'] . '|' . $row['movement_type'];
                $item = $orderCounts[$identity] > 1
                    ? $this->item($row, 'CONFLICT', 'MULTIPLE_FILE_MOVEMENTS_FOR_ORDER', 'REVIEW_SOURCE')
                    : $this->reconcileRow($db, $row);
                $this->reconciliations->appendItem(
                    $db,
                    (string) $run['uuid_run'],
                    $item
                );

                $summary['rows']++;
                if ($item['result'] === 'MATCHED') {
                    $summary['matched']++;
                } elseif ($item['result'] === 'PENDING') {
                    $summary['pending']++;
                } elseif ($item['result'] === 'MISSING_SOURCE') {
                    $summary['missing_source']++;
                } else {
                    $summary['conflicts']++;
                }
            }

            $this->reconciliations->finishRun(
                $db,
                (string) $run['uuid_run'],
                $summary
            );

            $result = [
                'ok' => true,
                'idempotency_reused' => false,
                'uuid_run' => $run['uuid_run'],
                'status' => 'COMPLETED',
                'summary' => $summary,
                'items' => $this->decodeItems(
                    $this->reconciliations->findItems($db, (string) $run['uuid_run'])
                ),
                'creates_payments' => false,
                'creates_invoices' => false,
            ];
            $operationCompleted = true;
            return $result;
        });
    }

    /**
     * The canonical 13-column parser reads at most 5000 CSV records after
     * the header. Ignored CSV records may leave gaps, but no source position
     * can be repeated, reordered or fabricated beyond record 5001.
     * Validate before any diagnostic write, including on replay requests.
     */
    private function assertSourceLineSequence(array $rows): void
    {
        $previous = 0;
        foreach ($rows as $row) {
            $line = $row['source_line'] ?? null;
            if (!is_int($line) || $line <= $previous || $line > 5001) {
                throw SifException::validation('Invalid TPV source record sequence');
            }
            $previous = $line;
        }
    }

    private function reconcileRow(\PDO $db, array $row): array
    {
        $notification = $this->reconciliations->findRedsysNotificationByOrder(
            $db,
            $row['ds_order']
        );

        if ($notification === null) {
            $signed = $this->reconciliations->findSignedEvidenceByOrder(
                $db, $row['ds_order']
            );
            if ($signed !== []) {
                // This is only proof that a signed callback was received, NOT
                // independent proof that the acquirer settled the payment.
                // In particular, historical V1 secrets existed in legacy code.
                $amounts = [];
                $outcomes = [];
                $deniedReceipts = 0;
                foreach ($signed as $evidence) {
                    $amounts[(string) $evidence['IMPORT']] = true;
                    $response = (string) $evidence['RESPONSE_CODE'];
                    $outcomes[$response] = true;
                    if (!ctype_digit($response) || (int) $response > 99) {
                        $deniedReceipts++;
                    }
                }
                $mismatch = count($signed) > 50
                    || count($amounts) !== 1
                    || count($outcomes) !== 1
                    || !isset($amounts[$row['amount']])
                    || $deniedReceipts > 0
                    || $row['movement_type'] !== 'CHARGE';
                $alreadyRecorded = $this->reconciliations->findPaymentsByOrder(
                    $db, $row['ds_order']
                );
                $differenceCode = $mismatch
                    ? 'SIGNED_CALLBACK_CONTRADICTORY_EVIDENCE'
                    : ($alreadyRecorded !== []
                        ? 'SIGNED_CALLBACK_WITH_EXISTING_PAYMENT_NO_NOTIFICATION'
                        : 'SIGNED_CALLBACK_AWAITING_BANK_CONFIRMATION');
                return $this->item(
                    $row,
                    $mismatch || $alreadyRecorded !== [] ? 'CONFLICT' : 'PENDING',
                    $differenceCode,
                    'REVIEW_BANK_AND_LEGACY_SCOPE',
                    [
                        'signed_receipts' => count($signed),
                        'distinct_signed_amounts' => count($amounts),
                        'distinct_response_codes' => count($outcomes),
                        'denied_signed_receipts' => $deniedReceipts,
                        'sif_payments_for_order' => count($alreadyRecorded),
                        'requires_independent_bank_confirmation' => true,
                        'automatic_settlement_allowed' => false,
                    ]
                );
            }

            return $this->item(
                $row,
                'MISSING_SOURCE',
                'NO_REDSYS_NOTIFICATION',
                'REVIEW_SOURCE',
                [
                    'expected_amount' => $row['amount'],
                    'movement_type' => $row['movement_type'],
                ]
            );
        }

        if ((int) ($notification['SIGNATURE_VALID'] ?? 0) !== 1) {
            return $this->item(
                $row,
                'CONFLICT',
                'REDSYS_SIGNATURE_NOT_VALID',
                'REVIEW_REDSYS_NOTIFICATION',
                ['notification_status' => $notification['STATUS'] ?? null]
            );
        }

        // A previously reconciled SIF payment cannot hide a later signed
        // denial or an incompatible callback for the same DS_ORDER.
        // Compare the entire immutable evidence set before returning MATCHED.
        $signedEvidence = $this->reconciliations->findSignedEvidenceByOrder(
            $db, $row['ds_order']
        );
        if ($signedEvidence !== []) {
            $evidenceConflict = count($signedEvidence) !== 1;
            foreach ($signedEvidence as $signedRow) {
                $responseCode = (string) ($signedRow['RESPONSE_CODE'] ?? '');
                $signedHash = (string) ($signedRow['PAYLOAD_HASH'] ?? '');
                $canonicalHash = (string) ($notification['PAYLOAD_HASH'] ?? '');
                if ((string) ($signedRow['STATUS'] ?? '') !== 'CAPTURED'
                    || !ctype_digit($responseCode) || (int) $responseCode > 99
                    || $responseCode !== (string) $notification['RESPONSE_CODE']
                    || !$this->sameMoney((string) $signedRow['IMPORT'],
                                         (string) $notification['IMPORT'])
                    || $signedHash === '' || $canonicalHash === ''
                    || !hash_equals($signedHash, $canonicalHash)
                ) {
                    $evidenceConflict = true;
                }
            }
            if ($evidenceConflict) {
                return $this->item(
                    $row,
                    'CONFLICT',
                    'SIGNED_EVIDENCE_DISAGREES_WITH_CANONICAL_NOTIFICATION',
                    'REVIEW_BANK_AND_LEGACY_SCOPE',
                    [
                        'signed_receipts' => count($signedEvidence),
                        'notification_status' => $notification['STATUS'],
                        'automatic_settlement_allowed' => false,
                        'requires_independent_bank_confirmation' => true,
                    ]
                );
            }
        }
        if ($row['movement_type'] === 'CHARGE'
            && strtoupper((string) ($notification['STATUS'] ?? '')) !== 'VALIDATED'
        ) {
            return $this->item(
                $row,
                'CONFLICT',
                'REDSYS_NOTIFICATION_NOT_VALIDATED',
                'REVIEW_REDSYS_NOTIFICATION',
                ['notification_status' => $notification['STATUS'] ?? null]
            );
        }

        if (!$this->sameMoney((string) $notification['IMPORT'], $row['amount'])) {
            return $this->item(
                $row,
                'CONFLICT',
                'REDSYS_AMOUNT_MISMATCH',
                'REVIEW_AMOUNT',
                [
                    'file_amount' => $row['amount'],
                    'notification_amount' => (string) $notification['IMPORT'],
                ]
            );
        }

        $allPayments = $this->reconciliations->findPaymentsByOrder(
            $db,
            $row['ds_order']
        );
        $payments = array_values(array_filter(
            $allPayments,
            static fn (array $payment): bool =>
                strtoupper((string) ($payment['TIPUS_MOVIMENT'] ?? ''))
                    === $row['movement_type']
        ));

        if ($payments === []) {
            return $this->item(
                $row,
                'PENDING',
                'REDSYS_PAYMENT_NOT_REGISTERED',
                'REDSYS_WORKER_REQUIRED',
                [
                    'notification_status' => $notification['STATUS'] ?? null,
                    'idpag' => $notification['IDPAG'] ?? null,
                ]
            );
        }

        if (count($payments) !== 1) {
            return $this->item(
                $row,
                'CONFLICT',
                'MULTIPLE_SIF_PAYMENTS_FOR_ORDER',
                'REVIEW_DUPLICATE',
                ['payment_count' => count($payments)]
            );
        }

        $payment = $payments[0];
        // A confirmed payment with the same DS_ORDER and amount is not
        // necessarily the payment represented by this Redsys notification.
        // Never mark it MATCHED when the authoritative IDPAG differs or is absent.
        if (!$this->sameIdpag($notification['IDPAG'] ?? null, $payment['IDPAG'] ?? null)) {
            return $this->item(
                $row,
                'CONFLICT',
                'SIF_PAYMENT_IDPAG_MISMATCH',
                'REVIEW_PAYMENT_IDENTITY',
                ['automatic_settlement_allowed' => false],
                (string) $payment['UUID_PAYMENT']
            );
        }
        // A DS_ORDER, IDPAG and amount match must not disguise a manual
        // transfer or an unrelated SIF channel as a Redsys capture.
        // Confirmed Redsys writers use both METODE and SOURCE_CHANNEL REDSYS.
        if (strtoupper(trim((string) ($payment['METODE'] ?? ''))) !== 'REDSYS'
            || strtoupper(trim((string) ($payment['SOURCE_CHANNEL'] ?? ''))) !== 'REDSYS') {
            return $this->item(
                $row,
                'CONFLICT',
                'SIF_PAYMENT_ORIGIN_NOT_REDSYS',
                'REVIEW_PAYMENT_ORIGIN',
                ['automatic_settlement_allowed' => false],
                (string) $payment['UUID_PAYMENT']
            );
        }
        if (!$this->sameMoney((string) $payment['IMPORT'], $row['amount'])) {
            return $this->item(
                $row,
                'CONFLICT',
                'SIF_PAYMENT_AMOUNT_MISMATCH',
                'REVIEW_AMOUNT',
                [
                    'file_amount' => $row['amount'],
                    'payment_amount' => (string) $payment['IMPORT'],
                ],
                (string) $payment['UUID_PAYMENT']
            );
        }

        if (strtoupper((string) ($payment['ESTAT'] ?? '')) !== 'CONFIRMED') {
            return $this->item(
                $row,
                'PENDING',
                'SIF_PAYMENT_NOT_CONFIRMED',
                'REVIEW_PAYMENT_STATUS',
                ['payment_status' => $payment['ESTAT'] ?? null],
                (string) $payment['UUID_PAYMENT']
            );
        }

        $allocations = $this->reconciliations->findAllocationsForPayment(
            $db,
            (string) $payment['UUID_PAYMENT']
        );
        if ($allocations === []) {
            return $this->item(
                $row,
                'CONFLICT',
                'SIF_PAYMENT_WITHOUT_ALLOCATION',
                'REVIEW_ALLOCATION',
                null,
                (string) $payment['UUID_PAYMENT']
            );
        }

        // An allocation row alone does not prove that the payment is fully
        // attributed. Fail closed on malformed, non-positive or unequal sums.
        $remaining = DecimalAmount::cents($row['amount']);
        $coverageValid = true;
        foreach ($allocations as $allocation) {
            try {
                $assigned = DecimalAmount::cents((string) ($allocation['IMPORT_ASSIGNAT'] ?? ''));
            } catch (\InvalidArgumentException $exception) {
                $coverageValid = false;
                break;
            }
            if ($assigned <= 0 || $assigned > $remaining) {
                $coverageValid = false;
                break;
            }
            $remaining -= $assigned;
        }
        if (!$coverageValid || $remaining !== 0) {
            return $this->item(
                $row,
                'CONFLICT',
                'SIF_ALLOCATION_AMOUNT_MISMATCH',
                'REVIEW_ALLOCATION',
                ['allocation_count' => count($allocations)],
                (string) $payment['UUID_PAYMENT']
            );
        }

        $invoiceUuids = array_values(array_unique(array_map(
            static fn (array $allocation): string =>
                (string) ($allocation['UUID_FACTURA'] ?? ''),
            $allocations
        )));
        $invoiceUuids = array_values(array_filter($invoiceUuids));

        return $this->item(
            $row,
            'MATCHED',
            null,
            'NONE',
            [
                'allocations' => array_map(
                    static fn (array $allocation): array => [
                        'uuid_factura' => $allocation['UUID_FACTURA'],
                        'num_visible' => $allocation['NUM_VISIBLE'],
                        'amount' => $allocation['IMPORT_ASSIGNAT'],
                        'allocation_type' => $allocation['TIPUS_ASSIGNACIO'],
                        'invoice_before_payment' =>
                            (int) $allocation['EMESA_ABANS_COBRAMENT'] === 1,
                        'payment_status' => $allocation['ESTAT_COBRAMENT'],
                    ],
                    $allocations
                ),
            ],
            (string) $payment['UUID_PAYMENT'],
            count($invoiceUuids) === 1 ? $invoiceUuids[0] : null,
            'RESOLVED'
        );
    }

    private function normalizeRow(array $row, int $index): array
    {
        // The signed SIF endpoint is a second trust boundary. Validate each
        // normalized field independently of the INTRANET CSV parser, so a
        // privileged or malfunctioning caller cannot persist malformed
        // immutable diagnostic rows.
        $rawOrder = $row['ds_order'] ?? null;
        if (!is_string($rawOrder)) {
            throw SifException::validation('Invalid DS_ORDER in TPV row ' . ($index + 1));
        }
        $order = trim($rawOrder);
        if (preg_match('/^[A-Za-z0-9]{1,40}$/D', $order) !== 1) {
            throw SifException::validation('Invalid DS_ORDER in TPV row ' . ($index + 1));
        }

        $rawMovementType = $row['movement_type'] ?? null;
        if (!is_string($rawMovementType)) {
            throw SifException::validation('Invalid movement type in TPV row ' . ($index + 1));
        }
        $movementType = strtoupper(trim($rawMovementType));
        if (!in_array($movementType, ['CHARGE', 'REFUND'], true)) {
            throw SifException::validation('Invalid movement type in TPV row ' . ($index + 1));
        }

        $amount = $this->money($row['amount'] ?? null);
        $sourceLineValue = $row['source_line'] ?? ($index + 1);
        if ((!is_int($sourceLineValue) && !is_string($sourceLineValue))
            || filter_var($sourceLineValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
        ) {
            throw SifException::validation('Invalid source line in TPV reconciliation');
        }
        $sourceLine = (int) $sourceLineValue;

        $movementDate = $row['movement_date'] ?? null;
        if (!is_string($movementDate)
            || preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $movementDate) !== 1) {
            throw SifException::validation('Invalid movement date in TPV row ' . ($index + 1));
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $movementDate);
        if ($date === false || $date->format('Y-m-d') !== $movementDate) {
            throw SifException::validation('Invalid movement date in TPV row ' . ($index + 1));
        }

        return [
            'source_line' => $sourceLine,
            'ds_order' => $order,
            'movement_type' => $movementType,
            'amount' => $amount,
            'movement_date' => $movementDate,
        ];
    }

    private function item(
        array $row,
        string $result,
        ?string $differenceCode,
        string $resolutionAction,
        ?array $difference = null,
        ?string $uuidPayment = null,
        ?string $uuidFactura = null,
        string $resolutionStatus = 'PENDING'
    ): array {
        $detail = array_merge([
            'source_line' => $row['source_line'],
            'movement_type' => $row['movement_type'],
            'amount' => $row['amount'],
            'movement_date' => $row['movement_date'],
        ], $difference ?? []);

        return [
            'item_type' => 'TPV_MOVEMENT',
            'source_reference' => $row['ds_order'],
            'uuid_factura' => $uuidFactura,
            'uuid_payment' => $uuidPayment,
            'result' => $result,
            'difference_code' => $differenceCode,
            'difference' => $detail,
            'resolution_status' => $resolutionStatus,
            'resolution_action' => $resolutionAction,
        ];
    }

    private function projection(
        \PDO $db,
        array $run,
        bool $reused
    ): array {
        $summary = [];
        $raw = $run['SUMMARY_JSON'] ?? null;
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $summary = $decoded;
            }
        }

        return [
            'ok' => true,
            'idempotency_reused' => $reused,
            'uuid_run' => (string) $run['UUID_RUN'],
            'status' => (string) $run['STATUS'],
            'summary' => $summary,
            'items' => $this->decodeItems(
                $this->reconciliations->findItems($db, (string) $run['UUID_RUN'])
            ),
            'creates_payments' => false,
            'creates_invoices' => false,
        ];
    }

    private function decodeItems(array $rows): array
    {
        foreach ($rows as &$row) {
            $raw = $row['DIFFERENCE_JSON'] ?? null;
            if (is_string($raw) && trim($raw) !== '') {
                $decoded = json_decode($raw, true);
                $row['difference'] = is_array($decoded) ? $decoded : null;
            } else {
                $row['difference'] = null;
            }
            unset($row['DIFFERENCE_JSON']);
        }
        unset($row);

        return $rows;
    }

    /**
     * Replay is recovery by the same authenticated actor, not a general
     * lookup by an externally submitted idempotency key. Fail closed for
     * historical runs without a trustworthy STARTED_BY.
     */
    private function assertReplayOwner(array $run, string $actorId): void
    {
        $startedBy = $run['STARTED_BY'] ?? null;
        if (!is_string($startedBy) || $startedBy === ''
            || !hash_equals($startedBy, $actorId)) {
            throw SifException::conflict('TPV reconciliation review belongs to another actor');
        }
    }

    /**
     * Verify the actual normalized source rows against their immutable
     * stored item snapshots, including on runs created before this guard.
     * A matching external INPUT_HASH alone is not enough for replay.
     */
    private function assertReplayMatches(array $normalizedRows, array $storedItems): void
    {
        if (count($normalizedRows) !== count($storedItems)) {
            throw SifException::conflict('TPV reconciliation rows differ from stored run');
        }

        foreach ($normalizedRows as $index => $row) {
            $stored = $storedItems[$index];
            $detail = $stored['difference'] ?? null;
            if (!is_array($detail)
                || (string) ($stored['SOURCE_REFERENCE'] ?? '') !== $row['ds_order']
                || (string) ($detail['source_line'] ?? '') !== (string) $row['source_line']
                || (string) ($detail['movement_type'] ?? '') !== $row['movement_type']
                || (string) ($detail['amount'] ?? '') !== $row['amount']
                || (string) ($detail['movement_date'] ?? '') !== $row['movement_date']
            ) {
                throw SifException::conflict('TPV reconciliation rows differ from stored run');
            }
        }
    }

    /**
     * Canonical numeric IDPAG equality: no implicit casts, float rounding,
     * missing identifiers or cross-enrollment DS_ORDER false positives.
     */
    private function sameIdpag(mixed $notificationIdpag, mixed $paymentIdpag): bool
    {
        $max = '18446744073709551615';
        foreach ([$notificationIdpag, $paymentIdpag] as $value) {
            if (!is_string($value) && !is_int($value)) {
                return false;
            }
            $text = (string) $value;
            if (preg_match('/^[1-9][0-9]{0,19}$/D', $text) !== 1
                || (strlen($text) === strlen($max) && strcmp($text, $max) > 0)) {
                return false;
            }
        }
        return hash_equals((string) $notificationIdpag, (string) $paymentIdpag);
    }

    private function money(mixed $value): string
    {
        // Accept the same JSON numeric/string types, without floating-point
        // arithmetic or rounding away fractional cents in the ledger.
        if (!is_int($value) && !is_float($value) && !is_string($value)) {
            throw SifException::validation('Invalid TPV amount');
        }
        try {
            $cents = DecimalAmount::cents($value);
        } catch (\InvalidArgumentException $exception) {
            throw SifException::validation('Invalid TPV amount');
        }
        if ($cents <= 0) {
            throw SifException::validation('Invalid TPV amount');
        }

        return DecimalAmount::format($cents);
    }

    private function sameMoney(string $left, string $right): bool
    {
        try {
            return DecimalAmount::cents($left) === DecimalAmount::cents($right);
        } catch (\InvalidArgumentException $exception) {
            // Invalid stored amounts must never be treated as MATCHED.
            throw SifException::conflict('Invalid stored amount in TPV reconciliation');
        }
    }
}

