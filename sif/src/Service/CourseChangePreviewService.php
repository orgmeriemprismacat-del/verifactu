<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;

final class CourseChangePreviewService
{
    public function __construct(
        private \PDO $db,
        private InvoiceReadRepository $invoices,
        private CourseChangeImpactClassifier $classifier,
        private ?EnrollmentFundMovementRepository $funds = null
    ) {
    }

    public function preview(array $input): array
    {
        $idInsc = $this->positiveInt($input['source_enrollment_id'] ?? null, 'source_enrollment_id');
        $sourceCourse = $this->text($input['source_course'] ?? null, 'source_course', 180);
        $targetCourse = $this->text($input['target_course'] ?? null, 'target_course', 180);
        $holderName = trim((string) ($input['holder_name'] ?? ''));
        $holderNif = trim((string) ($input['holder_nif_cif'] ?? ''));
        $ledgerAvailableSnapshot = $this->funds !== null
            ? $this->funds->availableAmountForInscription(
                $this->db,
                $idInsc
            )
            : '0.00';

        $invoiceRows = $this->invoices->search($this->db, [
            'source_type' => 'INSCRIPCIO',
            'source_ids' => [$idInsc],
        ], 100);
        $invoiceResolution = count($invoiceRows) === 0
            ? 'NONE'
            : (count($invoiceRows) === 1 ? 'ONE' : 'MULTIPLE');

        $beforePayment = $this->beforePaymentInvoices($idInsc);
        $beforeSet = [];
        foreach ($beforePayment as $row) {
            $beforeSet[(string) $row['UUID_FACTURA']] = true;
        }

        $originalAmount = trim((string) ($input['original_amount'] ?? ''));
        $paidAmount = trim((string) ($input['paid_amount'] ?? '0.00'));
        $originalAmountSource = 'LEGACY_PREVIEW';
        $paidAmountSource = 'LEGACY_PREVIEW';
        $invoiceContext = null;
        $invoiceContexts = [];
        $aggregatePaidCents = 0;
        $invoiceFundsDirectlyAttributable = false;

        foreach ($invoiceRows as $invoice) {
            $uuid = (string) $invoice['UUID_FACTURA'];
            $relations = $this->invoices->findRelations($this->db, $uuid);
            $lines = $this->invoices->findLines($this->db, $uuid);
            $payments = $this->invoices->findPayments($this->db, $uuid);
            $netPaid = $this->netPaid($payments);
            $aggregatePaidCents += $this->toCents($netPaid);

            $context = [
                'uuid_factura' => $uuid,
                'num_visible' => (string) $invoice['NUM_VISIBLE'],
                'estat_factura' => (string) $invoice['ESTAT_FACTURA'],
                'estat_cobrament' => (string) $invoice['ESTAT_COBRAMENT'],
                'estat_aeat' => (string) $invoice['ESTAT_AEAT'],
                'total' => (string) $invoice['TOTAL'],
                'billing_name' => (string) ($invoice['BILLING_NOM_RAO'] ?? ''),
                'billing_nif' => (string) ($invoice['BILLING_NIF_CIF'] ?? ''),
                'paid_amount' => $netPaid,
                'before_payment' => isset($beforeSet[$uuid]),
                'rectifications' => $this->invoices->findRectifications($this->db, $uuid),
            ];
            $invoiceContexts[] = $context;

            if ($invoiceResolution === 'ONE') {
                $lineAmount = $this->resolveEnrollmentAmount($idInsc, $relations, $lines);
                if ($lineAmount !== null) {
                    $originalAmount = $lineAmount;
                    $originalAmountSource = 'SIF_INVOICE_LINE';
                } elseif ($this->singleEnrollmentRelation($idInsc, $relations)) {
                    $originalAmount = (string) $invoice['TOTAL'];
                    $originalAmountSource = 'SIF_INVOICE_TOTAL';
                }
                $paidAmount = $netPaid;
                $paidAmountSource = 'SIF_PAYMENT_ALLOCATION';
                if ($this->hasCourseChangeTargetRelation(
                    $idInsc,
                    $relations
                )) {
                    $paidAmount = $ledgerAvailableSnapshot;
                    $paidAmountSource =
                        'ENROLLMENT_LEDGER_COURSE_CHANGE_TARGET';
                    $context['payment_allocation_amount'] = $netPaid;
                    $context['ledger_paid_amount'] =
                        $ledgerAvailableSnapshot;
                }
                $invoiceContext = $context;
                $invoiceFundsDirectlyAttributable =
                    $this->invoiceFundsDirectlyAttributable(
                        $idInsc,
                        $lines,
                        (string) $invoice['TOTAL']
                    );
            }
        }

        if ($invoiceResolution === 'MULTIPLE') {
            $paidAmount = $this->fromCents(max(0, $aggregatePaidCents));
            $paidAmountSource = 'SIF_PAYMENT_ALLOCATIONS_REVIEW_REQUIRED';
        }

        if ($originalAmount === '') {
            throw SifException::validation('Original course amount is required');
        }

        $result = $this->classifier->classify([
            'original_amount' => $originalAmount,
            'standard_target_amount' => $input['standard_target_amount'] ?? null,
            'proposed_target_amount' => $input['proposed_target_amount'] ?? null,
            'management_fee' => $input['management_fee'] ?? '0.00',
            'paid_amount' => $paidAmount,
            'invoice_issued' => $invoiceResolution !== 'NONE',
            'service_changed' => $this->normalized($sourceCourse) !== $this->normalized($targetCourse),
            'manual_price_reason' => $input['manual_price_reason'] ?? null,
        ]);

        if ($invoiceResolution === 'MULTIPLE') {
            $result['fiscal_decision'] = 'REVIEW_REQUIRED';
            $result['fiscal_action'] = 'REVIEW_REQUIRED';
            $result['fiscal_reason_code'] = 'MULTIPLE_SIF_INVOICES_FOR_ENROLLMENT';
        }

        $balanceInput = $input;
        if ($invoiceResolution === 'ONE' && is_array($invoiceContext)) {
            $billingNif = trim((string) (
                $invoiceContext['billing_nif'] ?? ''
            ));
            if ($billingNif !== '') {
                $balanceInput['holder_nif_cif'] = $billingNif;
                unset($balanceInput['holder_id']);
            }
        }

        $balance = $this->balance($balanceInput);
        $discounts = $this->discounts($input);
        $history = $this->courseChangeHistory($idInsc);

        $requiredReallocation = $this->toCents(
            (string) ($result['funds_to_reallocate'] ?? '0.00')
        );
        $expectedSourceFunds = $this->toCents(
            (string) ($result['paid_amount'] ?? '0.00')
        );
        $ledgerAvailable = $ledgerAvailableSnapshot;
        $ledgerAvailableCents = $this->toCents($ledgerAvailable);

        $fundProvenance = 'NO_FUNDS_REQUIRED';
        $sourceFundsConfirmed = true;

        if ($expectedSourceFunds === 0) {
            if ($ledgerAvailableCents !== 0) {
                $fundProvenance = 'LEDGER_PAYMENT_MISMATCH';
                $sourceFundsConfirmed = false;
            }
        } elseif ($ledgerAvailableCents === $expectedSourceFunds) {
            $fundProvenance = 'ENROLLMENT_LEDGER';
        } elseif ($ledgerAvailableCents === 0
            && $invoiceResolution === 'ONE'
            && $invoiceFundsDirectlyAttributable
        ) {
            $fundProvenance = 'SIF_INVOICE_RECONCILABLE';
        } else {
            if ($ledgerAvailableCents !== 0) {
                $fundProvenance = 'LEDGER_PAYMENT_MISMATCH';
            } elseif ($invoiceResolution === 'ONE') {
                $fundProvenance = 'SIF_INVOICE_ATTRIBUTION_REVIEW';
            } else {
                $fundProvenance = 'REVIEW_REQUIRED';
            }
            $sourceFundsConfirmed = false;
        }

        return [
            'ok' => true,
            'source_enrollment_id' => $idInsc,
            'source_course' => $sourceCourse,
            'target_course' => $targetCourse,
            'holder' => [
                'name' => $holderName,
                'nif_cif' => $holderNif,
            ],
            'invoice_resolution' => $invoiceResolution,
            'invoice' => $invoiceContext,
            'invoices' => $invoiceContexts,
            'invoice_before_payment' => $beforePayment,
            'has_invoice_before_payment' => $beforePayment !== [],
            'original_amount_source' => $originalAmountSource,
            'paid_amount_source' => $paidAmountSource,
            'source_funds' => [
                'required_reallocation' => $this->fromCents(
                    $requiredReallocation
                ),
                'expected_source_funds' => $this->fromCents(
                    $expectedSourceFunds
                ),
                'ledger_available' => $ledgerAvailable,
                'provenance' => $fundProvenance,
                'invoice_directly_attributable' =>
                    $invoiceFundsDirectlyAttributable,
                'confirmed' => $sourceFundsConfirmed,
            ],
            'balance' => array_merge(
                $balance,
                [
                    'holder_source' =>
                        ($invoiceResolution === 'ONE'
                            && is_array($invoiceContext)
                            && trim((string) (
                                $invoiceContext['billing_nif'] ?? ''
                            )) !== '')
                            ? 'SIF_BILLING_PARTY'
                            : 'LEGACY_HOLDER',
                ]
            ),
            'discounts' => $discounts,
            'successive_change' => [
                'is_successive' => $history !== [],
                'previous_events' => $history,
            ],
            'impact' => $result,
            'can_confirm' => $invoiceResolution !== 'MULTIPLE'
                && $result['fiscal_decision'] !== 'REVIEW_REQUIRED'
                && $sourceFundsConfirmed,
            'can_confirm_legacy_change' => false,
        ];
    }

    private function beforePaymentInvoices(int $idInsc): array
    {
        $stmt = $this->db->prepare(
            'SELECT c.UUID_FACTURA, c.IDEMPOTENCY_KEY,
                    f.NUM_VISIBLE, f.ESTAT_FACTURA, f.ESTAT_COBRAMENT,
                    f.ESTAT_AEAT, f.TOTAL
             FROM invoice_before_payment_coverage c
             JOIN factura f ON f.UUID_FACTURA = c.UUID_FACTURA
             WHERE c.SOURCE_TYPE = ? AND c.SOURCE_ID = ?
             ORDER BY f.CREATED_AT, f.ID'
        );
        $stmt->execute(['INSCRIPCIO', $idInsc]);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
    }

    private function balance(array $input): array
    {
        $nif = trim((string) ($input['holder_nif_cif'] ?? ''));
        $holderId = $input['holder_id'] ?? null;
        if ($nif === '' && (!is_numeric($holderId) || (int) $holderId <= 0)) {
            return ['available' => '0.00', 'credits' => [], 'source' => 'UNRESOLVED_HOLDER'];
        }

        $where = ["ESTAT = 'ACTIVE'", 'IMPORT_DISPONIBLE > 0'];
        $params = [];
        if ($nif !== '') {
            $where[] = 'HOLDER_NIF_CIF = ?';
            $params[] = $nif;
        } else {
            $where[] = 'HOLDER_ID = ?';
            $params[] = (int) $holderId;
        }

        $stmt = $this->db->prepare(
            'SELECT UUID_CREDIT, IMPORT_DISPONIBLE, SOURCE_TYPE, SOURCE_ID,
                    UUID_FACTURA_ORIGEN, UUID_FACTURA_RECTIFICATIVA, ESTAT
             FROM credit_balance WHERE ' . implode(' AND ', $where) . '
             ORDER BY CREATED_AT, ID'
        );
        $stmt->execute($params);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        $total = 0;
        foreach ($rows as $row) {
            $total += $this->toCents((string) $row['IMPORT_DISPONIBLE']);
        }
        return [
            'available' => $this->fromCents($total),
            'credits' => $rows,
            'source' => $nif !== '' ? 'HOLDER_NIF_CIF' : 'HOLDER_ID',
        ];
    }

    private function discounts(array $input): array
    {
        $discounts = $input['discounts'] ?? [];
        if (!is_array($discounts)) {
            throw SifException::validation('Course-change discounts must be an array');
        }
        $safe = [];
        foreach ($discounts as $discount) {
            if (!is_array($discount)) {
                continue;
            }
            $safe[] = [
                'scope' => strtoupper(trim((string) ($discount['scope'] ?? 'TARGET'))),
                'type' => trim((string) ($discount['type'] ?? '')),
                'status' => trim((string) ($discount['status'] ?? '')),
                'label' => mb_substr(trim((string) ($discount['label'] ?? '')), 0, 180, 'UTF-8'),
                'amount' => isset($discount['amount'])
                    ? $this->fromCents($this->toCents((string) $discount['amount']))
                    : null,
            ];
        }
        return $safe;
    }

    private function courseChangeHistory(int $idInsc): array
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT UUID_EVENT, SOURCE_ENROLLMENT_ID, TARGET_ENROLLMENT_ID,
                        SOURCE_COURSE, TARGET_COURSE, ECONOMIC_ACTION,
                        FISCAL_ACTION, STATUS, CREATED_AT
                 FROM course_change_event
                 WHERE SOURCE_ENROLLMENT_ID = ? OR TARGET_ENROLLMENT_ID = ?
                 ORDER BY CREATED_AT, UUID_EVENT'
            );
            $stmt->execute([$idInsc, $idInsc]);
            return $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        } catch (\PDOException) {
            return [];
        }
    }

    private function hasCourseChangeTargetRelation(
        int $idInsc,
        array $relations
    ): bool {
        foreach ($relations as $relation) {
            if (strtoupper((string) ($relation['SOURCE_TYPE'] ?? ''))
                    === 'INSCRIPCIO'
                && (int) ($relation['SOURCE_ID'] ?? 0) === $idInsc
                && strtoupper((string) (
                    $relation['RELATION_TYPE'] ?? ''
                )) === 'COURSE_CHANGE_TARGET'
                && (int) ($relation['ID_FACTURA_LINIA'] ?? 0) > 0
            ) {
                return true;
            }
        }

        return false;
    }

    private function invoiceFundsDirectlyAttributable(
        int $idInsc,
        array $lines,
        string $invoiceTotal
    ): bool {
        $enrollmentLines = [];
        foreach ($lines as $line) {
            if (strtoupper((string) ($line['SOURCE_TYPE'] ?? ''))
                !== 'INSCRIPCIO'
            ) {
                continue;
            }
            $sourceId = (int) ($line['SOURCE_ID'] ?? 0);
            if ($sourceId <= 0) {
                continue;
            }
            $enrollmentLines[] = $line;
        }

        if (count($enrollmentLines) !== 1
            || (int) ($enrollmentLines[0]['SOURCE_ID'] ?? 0) !== $idInsc
        ) {
            return false;
        }

        return $this->toCents(
            (string) ($enrollmentLines[0]['TOTAL'] ?? '0.00')
        ) === $this->toCents($invoiceTotal);
    }

    private function resolveEnrollmentAmount(int $idInsc, array $relations, array $lines): ?string
    {
        $lineIds = [];
        foreach ($relations as $relation) {
            if (strtoupper((string) ($relation['SOURCE_TYPE'] ?? '')) === 'INSCRIPCIO'
                && (int) ($relation['SOURCE_ID'] ?? 0) === $idInsc
                && (int) ($relation['ID_FACTURA_LINIA'] ?? 0) > 0
            ) {
                $lineIds[(int) $relation['ID_FACTURA_LINIA']] = true;
            }
        }

        $cents = 0;
        $matches = 0;
        foreach ($lines as $line) {
            $lineMatches = isset($lineIds[(int) ($line['ID'] ?? 0)])
                || (strtoupper((string) ($line['SOURCE_TYPE'] ?? '')) === 'INSCRIPCIO'
                    && (int) ($line['SOURCE_ID'] ?? 0) === $idInsc);
            if ($lineMatches) {
                $cents += $this->toCents((string) $line['TOTAL']);
                $matches++;
            }
        }
        return $matches > 0 ? $this->fromCents($cents) : null;
    }

    private function singleEnrollmentRelation(int $idInsc, array $relations): bool
    {
        $ids = [];
        foreach ($relations as $relation) {
            if (strtoupper((string) ($relation['SOURCE_TYPE'] ?? '')) === 'INSCRIPCIO') {
                $sourceId = (int) ($relation['SOURCE_ID'] ?? 0);
                if ($sourceId > 0) {
                    $ids[$sourceId] = true;
                }
            }
        }
        return count($ids) === 1 && isset($ids[$idInsc]);
    }

    private function netPaid(array $payments): string
    {
        $cents = 0;
        foreach ($payments as $payment) {
            if (strtoupper((string) ($payment['ESTAT'] ?? '')) !== 'CONFIRMED') {
                continue;
            }
            $amount = $this->toCents((string) ($payment['IMPORT_ASSIGNAT'] ?? '0.00'));
            $type = strtoupper((string) ($payment['TIPUS_MOVIMENT'] ?? ''));
            if (in_array($type, ['CHARGE', 'COMPENSATION'], true)) {
                $cents += $amount;
            } elseif ($type === 'REFUND') {
                $cents -= $amount;
            }
        }
        return $this->fromCents(max(0, $cents));
    }

    private function positiveInt(mixed $value, string $field): int
    {
        $text = trim((string) $value);
        if (!ctype_digit($text) || (int) $text <= 0) {
            throw SifException::validation('Invalid ' . $field);
        }
        return (int) $text;
    }

    private function text(mixed $value, string $field, int $maxLength): string
    {
        $text = trim((string) $value);
        if ($text === '' || mb_strlen($text, 'UTF-8') > $maxLength) {
            throw SifException::validation('Invalid ' . $field);
        }
        return $text;
    }

    private function normalized(string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value)), 'UTF-8');
    }

    private function toCents(string $value): int
    {
        $value = str_replace(',', '.', trim($value));
        if (preg_match('/^\d+(?:\.\d{1,2})?$/D', $value) !== 1) {
            throw SifException::validation('Invalid stored monetary value');
        }
        [$whole, $decimals] = array_pad(explode('.', $value, 2), 2, '');
        $decimals = str_pad($decimals, 2, '0');
        return ((int) $whole * 100) + (int) substr($decimals, 0, 2);
    }

    private function fromCents(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
