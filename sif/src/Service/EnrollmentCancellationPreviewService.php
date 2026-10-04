<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentCancellationCaseRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;

final class EnrollmentCancellationPreviewService
{
    public function __construct(
        private \PDO $db,
        private EnrollmentCancellationCaseRepository $cases,
        private InvoiceReadRepository $invoices,
        private EnrollmentFundMovementRepository $funds,
        private EnrollmentCancellationDecisionValidator $decisions
    ) {
    }

    public function preview(
        string $requestId,
        int $enrollmentId,
        string $reasonCode,
        string $actorId,
        array $roles
    ): array {
        if ($enrollmentId <= 0) {
            throw SifException::validation('Invalid cancellation enrollment ID');
        }

        $request = [
            'enrollment_id' => $enrollmentId,
            'reason_code' => strtoupper(trim($reasonCode)),
        ];

        $ownsTransaction = !$this->db->inTransaction();
        if ($ownsTransaction) {
            $this->db->beginTransaction();
        }

        try {
            $case = $this->cases->begin(
                $this->db,
                $requestId,
                $enrollmentId,
                $request['reason_code'],
                $actorId,
                $roles,
                $request
            );

            if ($case['SNAPSHOT_JSON'] !== null) {
                $snapshot = $this->decode((string) $case['SNAPSHOT_JSON']);
            } else {
                $snapshot = $this->canonicalSnapshot($enrollmentId);
                $case = $this->cases->attachSnapshot(
                    $this->db,
                    $requestId,
                    $snapshot
                );
            }

            if ($ownsTransaction) {
                $this->db->commit();
            }

            return [
                'ok' => true,
                'request_id' => $requestId,
                'state' => (string) $case['STATE'],
                'snapshot' => $snapshot,
                'capabilities' => $this->decisions->capabilities($snapshot),
                'invoice_before_payment_detected' => (bool) (
                    $snapshot['invoice_before_payment_detected'] ?? false
                ),
            ];
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    private function canonicalSnapshot(int $idInsc): array
    {
        $rows = $this->invoices->search($this->db, [
            'source_type' => 'INSCRIPCIO',
            'source_ids' => [$idInsc],
        ], 100);

        $invoiceSummaries = [];
        $netAllocated = 0;
        $allRectified = $rows !== [];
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
            if ($outgoingRectifications === []) {
                $allRectified = false;
            }

            $exclusiveAttribution =
                $this->isExclusiveEnrollmentInvoice($uuid, $idInsc);
            if (!$exclusiveAttribution && $invoiceNet > 0) {
                $attributionReviewRequired = true;
            }

            $invoiceSummaries[] = [
                'uuid_factura' => $uuid,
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
                'enrollment_attribution' => $exclusiveAttribution
                    ? 'EXCLUSIVE_OR_SINGLE_ENROLLMENT'
                    : 'REVIEW_REQUIRED',
                'rectifications' => $outgoingRectifications,
            ];
        }

        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM enrollment_fund_movement
             WHERE ID_INSC_ORIGEN = ? OR ID_INSC_DESTI = ?'
        );
        $stmt->execute([$idInsc, $idInsc]);
        $movementCount = (int) $stmt->fetchColumn();

        if ($movementCount > 0) {
            $available = $this->cents(
                $this->funds->availableAmountForInscription(
                    $this->db,
                    $idInsc
                )
            );
            $fundSource = 'ENROLLMENT_FUND_LEDGER';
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

        return [
            'enrollment_id' => $idInsc,
            'invoice_count' => count($rows),
            'invoices' => $invoiceSummaries,
            'net_paid_allocated' => $this->money(max(0, $netAllocated)),
            'available_funds' => $this->money($available),
            'fund_source' => $fundSource,
            'fund_attribution_review_required' => $attributionReviewRequired,
            'invoice_before_payment_detected' => $invoiceBeforePayment,
            'fiscal_status' => $rows === []
                ? 'NO_ISSUED_INVOICE'
                : ($allRectified
                    ? 'RECTIFICATION_PRESENT'
                    : 'REVIEW_REQUIRED'),
            'captured_at' => (new \DateTimeImmutable(
                'now',
                new \DateTimeZone('Europe/Madrid')
            ))->format('Y-m-d H:i:s'),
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

    private function decode(string $json): array
    {
        $value = json_decode($json, true);
        if (!is_array($value)) {
            throw SifException::conflict(
                'Stored cancellation snapshot is invalid'
            );
        }

        return $value;
    }
}
