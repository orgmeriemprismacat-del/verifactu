<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;

final class RedsysCourseInvoiceService implements RedsysCourseReceiptIssuer
{
    public function __construct(
        private RedsysNotificationRepository $notifications,
        private LegacyCourseSnapshotRepository $legacySnapshots,
        private LegacyCourseInvoicePayloadBuilder $legacyPayloads,
        private RedsysInvoicePayloadBuilder $redsysPayloads,
        private InvoiceService $invoices,
        private ?NovicePromotionInvoiceLinkService $noviceLinks = null,
        private ?NovicePromotionGrantService $noviceGrants = null,
        private ?NovicePromotionCodePreparationService $noviceCodes = null,
        private string $noviceWrappingKeyHex = '',
        private string $noviceKeyVersion = 'v1',
        private ?CourseEnrollmentFundAllocationService $fundAllocations = null
    ) {
    }

    public function sourceType(): string
    {
        return 'CURS';
    }

    public function issueFromIntentSnapshot(\PDO $sifDb, string $dsOrder, array $snapshot): array
    {
        return $this->issueCourseReceipt($sifDb, $dsOrder, $snapshot,
            (string) $snapshot['payment']['amount'], [], null);
    }

    public function resumeReceiptSettlement(\PDO $db,string $dsOrder,array $snapshot,array $result): array
    {
        return $this->afterCommittedCourseInvoice($db,$dsOrder,$snapshot,$result);
    }

    public function issueReceiptSettlement(
        \PDO $db, string $dsOrder, array $snapshot, string $newInvoiceAmount,
        array $existingInvoiceAllocations, callable $beforeCommit
    ): array {
        return $this->issueCourseReceipt($db, $dsOrder, $snapshot,
            $newInvoiceAmount, $existingInvoiceAllocations, $beforeCommit);
    }

    private function issueCourseReceipt(
        \PDO $sifDb, string $dsOrder, array $snapshot, string $newInvoiceAmount,
        array $existingInvoiceAllocations, ?callable $beforeCommit
    ): array {
        $invoiceSnapshot = $snapshot;
        $invoiceSnapshot['payment']['amount'] = $newInvoiceAmount;
        // Discounts follow cumulative fiscal coverage, not money already
        // collected: a mixed receipt invoices only the uncovered remainder.
        $invoiceSnapshot['payment']['paid_before'] = $snapshot['payment']['covered_before']
            ?? $snapshot['payment']['paid_before'] ?? '0.00';
        $basePayload = $this->legacyPayloads->build($invoiceSnapshot);
        // For a receipt preceding a full invoice, the F1 document records
        // precisely the advance received, not the entire contract value.
        if (($snapshot['payment']['fiscal_treatment'] ?? '') === 'ADVANCE') {
            $basePayload['lines'][0]['detail'] = trim(
                (string) ($basePayload['lines'][0]['detail'] ?? '') . ' - Factura de bestreta'
            );
        }
        $payload = $this->redsysPayloads->buildFromValidatedNotification($sifDb, $dsOrder, $basePayload);
        if (($snapshot['payment']['fiscal_treatment'] ?? '') === 'ADVANCE') {
            // An advance is dated by the *signed provider receipt*, not by
            // callback arrival, worker execution or the course start day.
            $notification = $this->notifications->findByDsOrder($sifDb, $dsOrder);
            if (!is_array($notification)) {
                throw SifException::conflict('Confirmed advance is missing its Redsys evidence');
            }
            $signedReceiptDate = (new ConfirmedRedsysReceiptDate())->fromNotification($notification);
            if ($signedReceiptDate === null) {
                throw SifException::conflict('Confirmed advance requires signed provider date and time');
            }
            $payload['operation_date'] = InvoiceOperationDate::fromConfirmedAdvance($signedReceiptDate);
        } elseif (in_array(
            ($snapshot['payment']['fiscal_treatment'] ?? ''),
            ['FULL_PAYMENT_INVOICE', 'INSTALLMENT_INVOICE'],
            true
        )) {
            // A late receipt cannot move the operation of a completed
            // single-service course into a later tax period.
            $notification = $this->notifications->findByDsOrder($sifDb, $dsOrder);
            if (!is_array($notification)) {
                throw SifException::conflict('Completed course invoice requires Redsys evidence');
            }
            $signedReceiptDate = (new ConfirmedRedsysReceiptDate())->fromNotification($notification);
            $payload['operation_date'] = InvoiceOperationDate::fromCompletedCourse(
                $snapshot['course']['DATAF'] ?? null,
                $signedReceiptDate
            );
        }

        // An uncovered fraction with a frozen commercial course contract
        // MUST use UC-023's atomic issuance + confirmed charge + immutable
        // course coverage ledger. issueInvoice() retains the legacy guard
        // against issuing a second fiscal invoice for the same operation.
        $contract = $snapshot['payment']['contract_total'] ?? null;
        $receipt = $snapshot['payment']['amount'] ?? null;
        $isFraction = $existingInvoiceAllocations !== [] || ($contract !== null
            && $this->exactCents($newInvoiceAmount) < $this->exactCents($contract));
        if ($isFraction) {
            if (!method_exists($this->invoices, 'issueCourseInstallmentInvoice')) {
                throw SifException::conflict(
                    'Partial course fiscal issuer is not integrated; merge and verify UC-023 first'
                );
            }
            $invoice = $this->invoices->issueCourseInstallmentInvoice($payload, $beforeCommit, $existingInvoiceAllocations);
        } else {
            $invoice = $this->invoices->issueInvoice($payload, $beforeCommit);
        }

        if ($beforeCommit !== null) { $invoice['fund_allocations'] = ['atomic_settlement'=>true]; }
        return $this->afterCommittedCourseInvoice($sifDb, $dsOrder, $snapshot, $invoice);
    }

    public function issueFromValidatedNotification(
        \PDO $sifDb,
        \PDO $legacyDb,
        string $dsOrder,
        ?array $discountSnapshot = null
    ): array
    {
        $notification = $this->validatedNotification($sifDb, $dsOrder);
        $idpag = $this->idpag($notification);
        $amount = $this->amount($notification);

        $snapshot = $this->legacySnapshots->loadByIdpag($legacyDb, $idpag, $amount);
        // A legacy explicit discount file must never replace a frozen
        // UC-020c commercial decision from WEB (both payment channels).
        TemporalCourseDiscountOverrideGuard::assertAllowed($snapshot, $discountSnapshot);
        if ($discountSnapshot !== null) {
            $snapshot['discount'] = $discountSnapshot;
        }

        $basePayload = $this->legacyPayloads->build($snapshot);
        $payload = $this->redsysPayloads->buildFromValidatedNotification($sifDb, $dsOrder, $basePayload);
        $result = $this->invoices->issueInvoice($payload);
        $result = $this->afterCommittedCourseInvoice($sifDb, $dsOrder, $snapshot, $result);
        $result['legacy_sync'] = [
            'relations' => $payload['relations'] ?? [],
            'estat_cobrament' => isset($payload['payment']) ? 'PAID' : 'PENDING',
        ];

        return $result;
    }

    /**
     * Independent post-commit promotion step. InvoiceService has already
     * committed the real invoice/payment; any failure below is retried by the
     * Redsys job with the existing invoice's idempotency key.
     *
     * NOT_STAGED must be monitored: we refuse to infer secretary approval or
     * invent a canonical identity from a callback snapshot.
     */
    private function afterCommittedCourseInvoice(
        \PDO $sifDb,
        string $dsOrder,
        array $snapshot,
        array $invoiceResult
    ): array {
        if ($this->fundAllocations !== null && !isset($invoiceResult['fund_allocations'])) {
            $invoiceResult['fund_allocations'] = $this->fundAllocations->allocate(
                $sifDb,
                $dsOrder,
                $snapshot,
                $invoiceResult
            );
        }

        if ($this->noviceLinks === null || $this->noviceGrants === null) {
            return $invoiceResult;
        }

        $inscription = $snapshot['inscription'] ?? [];
        if (!is_array($inscription) || strtoupper(trim((string) ($inscription['CURS'] ?? $inscription['curs'] ?? ''))) !== 'JASOM') {
            return $invoiceResult;
        }

        $rawId = (string) ($inscription['ID'] ?? $inscription['id'] ?? '');
        if ($rawId === '' || !ctype_digit($rawId) || (int) $rawId < 1) {
            throw SifException::validation('JASOM callback lacks a verified enrollment reference.');
        }

        $uuidInvoice = trim((string) ($invoiceResult['uuid_factura'] ?? ''));
        if ($uuidInvoice === '') {
            throw SifException::conflict('JASOM invoice response has no persisted invoice reference.');
        }

        $link = $this->noviceLinks->attach($sifDb, (int) $rawId, $uuidInvoice);
        $invoiceResult['novice_promotion_sync'] = $link['status'];

        if ($link['grant_eligible']) {
            // The economic invoice/payment is already committed. Granting and
            // code preparation are intentionally two idempotent transactions:
            // a retry reuses the same entitlement and the same prepared code.
            $grant = $this->noviceGrants->issueForOperation(
                $sifDb,
                (string) $link['uuid_operation']
            );
            $invoiceResult['novice_promotion'] = $grant;

            if ($this->noviceCodes === null) {
                throw SifException::conflict('Novice promotion code preparation is not configured.');
            }

            $invoiceResult['novice_promotion_code'] = $this->noviceCodes->prepare(
                $sifDb,
                (string) $grant['uuid_entitlement'],
                $this->noviceWrappingKeyHex,
                $this->noviceKeyVersion
            );
        }

        return $invoiceResult;
    }

    private function validatedNotification(\PDO $sifDb, string $dsOrder): array
    {
        $notification = $this->notifications->findByDsOrder($sifDb, $dsOrder);
        if ($notification === null) {
            throw SifException::validation('Redsys notification not found');
        }

        if ((string) $notification['STATUS'] !== 'VALIDATED') {
            throw SifException::conflict('Redsys notification is not validated');
        }

        return $notification;
    }

    private function idpag(array $notification): int
    {
        if (!array_key_exists('IDPAG', $notification) || $notification['IDPAG'] === null || $notification['IDPAG'] === '') {
            throw SifException::validation('Validated Redsys course notification requires IDPAG');
        }

        $idpag = (int) $notification['IDPAG'];
        if ($idpag <= 0) {
            throw SifException::validation('Invalid Redsys course IDPAG');
        }

        return $idpag;
    }

    private function exactCents(mixed $raw): int
    {
        if (!is_string($raw)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation('Invalid exact course contract/receipt amount');
        }
        [$euros, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        return (int) $euros * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }

    private function amount(array $notification): string
    {
        if (!array_key_exists('IMPORT', $notification)) {
            throw SifException::validation('Invalid Redsys course amount');
        }

        $raw = trim(str_replace(',', '.', (string) $notification['IMPORT']));
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation('Invalid Redsys course amount');
        }

        [$euros, $decimals] = array_pad(explode('.', $raw, 2), 2, '');
        $cents = (int) $euros * 100 + (int) str_pad($decimals, 2, '0');

        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}

