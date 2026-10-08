<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;

final class EnrollmentCancellationSnapshotService
{
    public function __construct(
        private \PDO $db,
        private InvoiceReadRepository $invoices,
        private EnrollmentFundMovementRepository $funds
    ) {
    }

    public function resolve(int $idInsc): array
    {
        $rows = $this->invoices->search($this->db, [
            'source_type' => 'INSCRIPCIO',
            'source_ids' => [$idInsc],
        ], 100);

        $invoiceSummaries = [];
        $fiscalRoots = [];
        $netAllocated = 0;
        $allFiscalRootsRectified = true;
        $attributionReviewRequired = false;

        foreach ($rows as $invoice) {
            $uuid = (string) $invoice['UUID_FACTURA'];
            $payments = $this->invoices->findPayments($this->db, $uuid);
            $invoiceNet = $this->netPayments($payments);
            $netAllocated += $invoiceNet;

            $rectifications = $this->invoices->findRectifications(
                $this->db,
                $uuid
            );
            $outgoingRectifications = array_values(array_filter(
                $rectifications,
                static fn (array $row): bool =>
                    (string) ($row['UUID_FACTURA_RECTIFICADA'] ?? '') === $uuid
            ));
            $incomingRectifications = array_values(array_filter(
                $rectifications,
                static fn (array $row): bool =>
                    (string) ($row['UUID_FACTURA_RECTIFICATIVA'] ?? '') === $uuid
            ));
            $isRectificative = $incomingRectifications !== [];

            $exclusiveAttribution =
                $this->isExclusiveEnrollmentInvoice($uuid, $idInsc);
            if (!$exclusiveAttribution && $invoiceNet > 0) {
                $attributionReviewRequired = true;
            }

            $groupRelation = $this->groupRelation($uuid);

            $summary = [
                'uuid_factura' => $uuid,
                'is_group_invoice' => $groupRelation !== null,
                'group_idpag' => $groupRelation['idpag'] ?? null,
                'num_visible' => (string) ($invoice['NUM_VISIBLE'] ?? ''),
                'total' => $this->money(
                    $this->cents($invoice['TOTAL'] ?? '0.00')
                ),
                'estat_factura' => (string) (
                    $invoice['ESTAT_FACTURA'] ?? ''
                ),
                'estat_cobrament' => (string) (
                    $invoice['ESTAT_COBRAMENT'] ?? ''
                ),
                'estat_aeat' => (string) ($invoice['ESTAT_AEAT'] ?? ''),
                'billing_name' => (string) (
                    $invoice['BILLING_NOM_RAO'] ?? ''
                ),
                'billing_nif' => (string) (
                    $invoice['BILLING_NIF_CIF'] ?? ''
                ),
                'net_paid' => $this->money($invoiceNet),
                'fiscal_role' => $isRectificative
                    ? 'RECTIFICATIVE'
                    : 'ROOT',
                'enrollment_attribution' => $exclusiveAttribution
                    ? 'EXCLUSIVE_OR_SINGLE_ENROLLMENT'
                    : 'REVIEW_REQUIRED',
                'rectifications' => $outgoingRectifications,
                'rectifies' => $incomingRectifications,
            ];
            $invoiceSummaries[] = $summary;

            if (!$isRectificative) {
                $fiscalRoots[] = $summary;
                if ($outgoingRectifications === []) {
                    $allFiscalRootsRectified = false;
                }
            }
        }

        $fundScope = $this->fundAttributionScope(
            $idInsc,
            array_map(
                static fn (array $invoice): string =>
                    strtolower(trim((string) ($invoice['UUID_FACTURA'] ?? ''))),
                $rows
            )
        );
        $movementCount = (int) $fundScope['movement_count'];

        if ($movementCount > 0) {
            $available = $this->cents(
                $this->funds->availableAmountForInscription(
                    $this->db,
                    $idInsc
                )
            );
            if (($fundScope['safe'] ?? false) === true) {
                // A canonical enrollment ledger with invoice provenance
                // resolves the ambiguity of a shared/group invoice.
                $attributionReviewRequired = false;
                $fundSource = 'ENROLLMENT_FUND_LEDGER';
            } else {
                $attributionReviewRequired = true;
                $fundSource = 'ENROLLMENT_FUND_LEDGER_REVIEW_REQUIRED';
            }
        } elseif ($attributionReviewRequired) {
            // payment_allocation is invoice-level. Without an enrollment ledger,
            // a shared/group invoice cannot safely attribute the full payment to
            // the participant being cancelled.
            $available = 0;
            $fundSource = 'ATTRIBUTION_REVIEW_REQUIRED';
        } else {
            $available = max(0, $netAllocated);
            $fundSource = 'SIF_PAYMENT_ALLOCATION_FALLBACK';
        }

        $invoiceBeforePayment = false;
        if ($rows !== [] && $netAllocated === 0) {
            foreach ($rows as $invoice) {
                $state = strtoupper((string) (
                    $invoice['ESTAT_FACTURA'] ?? ''
                ));
                $collection = strtoupper((string) (
                    $invoice['ESTAT_COBRAMENT'] ?? ''
                ));
                if (str_contains($state, 'ABANS')
                    || !in_array(
                        $collection,
                        ['PAID', 'COBRADA', 'COBRAT'],
                        true
                    )
                ) {
                    $invoiceBeforePayment = true;
                    break;
                }
            }
        }

        $rootCount = count($fiscalRoots);

        return [
            'enrollment_id' => $idInsc,
            // Fiscal decisions are made per original/root obligation. A
            // rectificative inherited into the student read model belongs to
            // the same fiscal family and is not a second independent invoice.
            'invoice_count' => $rootCount,
            'related_invoice_count' => count($rows),
            'invoices' => $invoiceSummaries,
            'fiscal_roots' => $fiscalRoots,
            'net_paid_allocated' => $this->money(max(0, $netAllocated)),
            'available_funds' => $this->money($available),
            'fund_source' => $fundSource,
            'fund_attribution_review_required' => $attributionReviewRequired,
            'fund_attribution_review_reason' => $attributionReviewRequired
                ? ($fundScope['reason'] ?? 'SHARED_INVOICE_WITHOUT_ENROLLMENT_LEDGER')
                : null,
            'invoice_before_payment_detected' => $invoiceBeforePayment,
            'fiscal_status' => $rows === []
                ? 'NO_ISSUED_INVOICE'
                : ($rootCount === 0
                    ? 'REVIEW_REQUIRED'
                    : ($allFiscalRootsRectified
                        ? 'RECTIFICATION_PRESENT'
                        : 'REVIEW_REQUIRED')),
        ];
    }

    private function fundAttributionScope(
        int $idInsc,
        array $relatedInvoiceUuids
    ): array {
        $knownInvoices = array_fill_keys(
            array_values(array_filter($relatedInvoiceUuids)),
            true
        );

        $stmt = $this->db->prepare(
            "SELECT m.MOVEMENT_TYPE, m.UUID_FACTURA,
                    m.ID_INSC_ORIGEN, m.ID_INSC_DESTI
             FROM enrollment_fund_movement m
             WHERE (m.ID_INSC_ORIGEN = ? OR m.ID_INSC_DESTI = ?)
               AND m.MOVEMENT_TYPE <> 'REVERSAL'
               AND NOT EXISTS (
                   SELECT 1
                   FROM enrollment_fund_movement r
                   WHERE r.MOVEMENT_TYPE = 'REVERSAL'
                     AND r.REVERSES_UUID_MOVEMENT = m.UUID_MOVEMENT
               )
             ORDER BY m.ID"
        );
        $stmt->execute([$idInsc, $idInsc]);
        $movements = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        if ($movements === []) {
            return [
                'movement_count' => 0,
                'safe' => false,
                'reason' => 'NO_ENROLLMENT_FUND_LEDGER',
            ];
        }

        foreach ($movements as $movement) {
            $type = strtoupper((string) ($movement['MOVEMENT_TYPE'] ?? ''));
            $invoiceUuid = strtolower(trim((string) (
                $movement['UUID_FACTURA'] ?? ''
            )));

            if ($type === 'INTERNAL_TRANSFER') {
                if ($invoiceUuid === '') {
                    return [
                        'movement_count' => count($movements),
                        'safe' => false,
                        'reason' => 'INTERNAL_TRANSFER_WITHOUT_PROVEN_INVOICE_SCOPE',
                    ];
                }
                if (!isset($knownInvoices[$invoiceUuid])) {
                    return [
                        'movement_count' => count($movements),
                        'safe' => false,
                        'reason' => 'INTERNAL_TRANSFER_OUTSIDE_RELATED_INVOICES',
                    ];
                }
                continue;
            }

            if (in_array(
                $type,
                [
                    'EXTERNAL_ALLOCATION',
                    'COMPENSATION_ALLOCATION',
                    'REFUND_EXIT',
                    'CREDIT_CREATE',
                    'NON_RETURN_EXIT',
                ],
                true
            )) {
                if ($invoiceUuid === '') {
                    return [
                        'movement_count' => count($movements),
                        'safe' => false,
                        'reason' => 'FUND_MOVEMENT_WITHOUT_INVOICE_SCOPE',
                    ];
                }
                if (!isset($knownInvoices[$invoiceUuid])) {
                    return [
                        'movement_count' => count($movements),
                        'safe' => false,
                        'reason' => 'FUND_MOVEMENT_OUTSIDE_RELATED_INVOICES',
                    ];
                }
            }
        }

        return [
            'movement_count' => count($movements),
            'safe' => true,
            'reason' => null,
        ];
    }

    private function netPayments(array $payments): int
    {
        $cents = 0;
        foreach ($payments as $payment) {
            if (strtoupper((string) ($payment['ESTAT'] ?? ''))
                !== 'CONFIRMED'
            ) {
                continue;
            }

            $amount = $this->cents(
                $payment['IMPORT_ASSIGNAT'] ?? '0.00'
            );
            $type = strtoupper((string) (
                $payment['TIPUS_MOVIMENT'] ?? ''
            ));

            if (in_array($type, ['CHARGE', 'COMPENSATION'], true)) {
                $cents += $amount;
            } elseif ($type === 'REFUND') {
                $cents -= $amount;
            }
        }

        return max(0, $cents);
    }

    private function groupRelation(string $uuidFactura): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT SOURCE_ID, IDPAG
             FROM fact_rels
             WHERE UUID_FACTURA = ?
               AND SOURCE_TYPE = 'GRUP'
             ORDER BY ID"
        );
        $stmt->execute([$uuidFactura]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        if ($rows === []) {
            return null;
        }
        if (count($rows) !== 1) {
            throw SifException::conflict(
                'Expected at most one GRUP relation for cancellation invoice'
            );
        }

        $idpag = $rows[0]['IDPAG'] ?? $rows[0]['SOURCE_ID'] ?? null;
        if (!is_numeric($idpag) || (int) $idpag <= 0) {
            throw SifException::conflict(
                'Invalid GRUP relation IDPAG for cancellation invoice'
            );
        }

        return [
            'idpag' => (int) $idpag,
        ];
    }

    private function isExclusiveEnrollmentInvoice(
        string $uuidFactura,
        int $idInsc
    ): bool {
        $stmt = $this->db->prepare(
            "SELECT COUNT(DISTINCT SOURCE_ID)
             FROM factura_linia
             WHERE UUID_FACTURA = ?
               AND SOURCE_TYPE = 'INSCRIPCIO'"
        );
        $stmt->execute([$uuidFactura]);
        $enrollmentCount = (int) $stmt->fetchColumn();

        if ($enrollmentCount !== 1) {
            return false;
        }

        $stmt = $this->db->prepare(
            "SELECT COUNT(*)
             FROM factura_linia
             WHERE UUID_FACTURA = ?
               AND SOURCE_TYPE = 'INSCRIPCIO'
               AND SOURCE_ID = ?"
        );
        $stmt->execute([$uuidFactura, $idInsc]);

        return (int) $stmt->fetchColumn() > 0;
    }

    private function cents(mixed $value): int
    {
        $text = str_replace(',', '.', trim((string) $value));
        if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $text) !== 1) {
            throw SifException::validation(
                'Invalid canonical cancellation monetary value'
            );
        }

        [$whole, $decimal] = array_pad(
            explode('.', $text, 2),
            2,
            ''
        );

        return ((int) $whole * 100)
            + (int) str_pad($decimal, 2, '0');
    }

    private function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }


}
