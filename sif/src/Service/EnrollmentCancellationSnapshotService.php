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
        // An exact canonical invoice line is fiscal evidence even if an old
        // writer omitted the redundant fact_rels origin. Use the existing
        // selected-enrollment reader (line + relation + fiscal family), not
        // the broader legacy FACTURA_RELACIONADA group. No inferred ownership.
        $rows = $this->invoices->search($this->db, [
            'source_type' => 'INSCRIPCIO',
            'source_ids' => [$idInsc],
        ], 100, 0, true);

        $invoiceSummaries = [];
        $fiscalRoots = [];
        $netAllocated = 0;
        $allFiscalRootsRectified = true;
        $attributionReviewRequired = false;

        // Resolve group scope before iterating documents: inherited relations
        // alone do not prove that a rectification concerns this enrollment.
        $groupScopes=[];$groupCorrections=[];
        foreach($rows as $candidate){
            $uuid=(string)$candidate['UUID_FACTURA'];
            if(!GroupedUc004Coverage::isCandidateKey($candidate['IDEMPOTENCY_KEY']??null)
                ||!GroupedUc004Coverage::isShared($this->db,$uuid,$this->db->inTransaction()))continue;
            $members=GroupedUc004Coverage::readAll($this->db,$uuid,$this->db->inTransaction(),true);
            if(!isset($members[$idInsc]))throw SifException::conflict('Grouped cancellation member missing');
            $state=GroupedUc004Coverage::correctionState($this->db,$uuid,$members,$this->db->inTransaction());
            $paid=GroupedUc004Coverage::paidByMember($this->db,$uuid,$members,$this->db->inTransaction());
            $groupScopes[$uuid]=['total'=>$members[$idInsc]['TOTAL'],'net'=>$state['balances'][$idInsc],'paid'=>$paid[$idInsc]];
            foreach($state['history'] as $r=>$proof){
                $effect=$this->cents($proof['before'][$idInsc])-$this->cents($proof['after'][$idInsc]);
                $groupCorrections[$r]=['original'=>$uuid,'effect'=>$effect,'mode'=>$proof['mode']];
            }
        }

        foreach ($rows as $invoice) {
            $uuid = (string) $invoice['UUID_FACTURA'];
            if(isset($groupCorrections[$uuid])&&$groupCorrections[$uuid]['effect']===0)continue;
            $payments = $this->invoices->findPayments($this->db, $uuid);
            $invoiceNet = $this->netPayments($payments);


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
            if(isset($groupScopes[$uuid]))$outgoingRectifications=array_values(array_filter($outgoingRectifications,
                static fn(array $r):bool=>($groupCorrections[$r['UUID_FACTURA_RECTIFICATIVA']]['effect']??0)>0));
            $isRectificative = $incomingRectifications !== [];

            $exclusiveAttribution =
                $this->isExclusiveEnrollmentInvoice($uuid, $idInsc);
            $grouped=false;
            $memberTotal=null;
            if(isset($groupScopes[$uuid])){
                $scope=$groupScopes[$uuid];
                $invoiceNet=$scope['paid'];$memberTotal=$scope['total'];$grouped=true;
            }elseif(isset($groupCorrections[$uuid])){
                // A rectifying document does not itself receive payments.
                if($invoiceNet!==0)$attributionReviewRequired=true;
                $grouped=true;
            } elseif(!$exclusiveAttribution&&$invoiceNet>0) {
                $attributionReviewRequired=true;
            }
            $netAllocated += $invoiceNet;

            $summary = [
                'uuid_factura' => $uuid,
                'num_visible' => (string) ($invoice['NUM_VISIBLE'] ?? ''),
                'total' => $this->money(
                    $this->invoiceCents($invoice['TOTAL'] ?? '0.00', $isRectificative)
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
                    : ($grouped?'GROUPED_UC004_MEMBER':'REVIEW_REQUIRED'),
                'rectifications' => $outgoingRectifications,
                'rectifies' => $incomingRectifications,
            ];
            if(isset($groupScopes[$uuid])){
                $summary['document_total']=$summary['total'];
                $summary['total']=$memberTotal;
                $summary['member_fiscal_capacity']=$memberTotal;
                $summary['member_fiscal_net']=$groupScopes[$uuid]['net'];
            }elseif(isset($groupCorrections[$uuid])){
                $summary['document_total']=$summary['total'];
                $summary['total']=$this->money(-$groupCorrections[$uuid]['effect']);
                $summary['member_fiscal_effect']=$summary['total'];
                $summary['member_rectification_mode']=$groupCorrections[$uuid]['mode'];
            }
            $invoiceSummaries[] = $summary;

            if (!$isRectificative) {
                $fiscalRoots[] = $summary;
                if ($outgoingRectifications === []) {
                    $allFiscalRootsRectified = false;
                }
            }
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
                if(isset($groupScopes[(string)$invoice['UUID_FACTURA']])){
                    $invoiceBeforePayment=true;break;
                }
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
            'related_invoice_count' => count($invoiceSummaries),
            'invoices' => $invoiceSummaries,
            'fiscal_roots' => $fiscalRoots,
            'net_paid_allocated' => $this->money(max(0, $netAllocated)),
            'available_funds' => $this->money($available),
            'fund_source' => $fundSource,
            'fund_attribution_review_required' => $attributionReviewRequired,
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

    /** Only a linked rectification may carry a negative document total.
     * Allocations, balances and original totals retain unsigned validation.
     */
    private function invoiceCents(mixed $value, bool $rectification): int
    {
        $raw = trim((string)$value);
        if ($rectification && preg_match('/^-[0-9]{1,10}(?:[.,][0-9]{1,2})?$/D', $raw)) {
            return -$this->cents(substr($raw, 1));
        }
        return $this->cents($raw);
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
