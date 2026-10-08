<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;

final class RedsysCourseInvoiceService implements RedsysIntentHandler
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
        private ?CourseEnrollmentFundAllocationService $fundAllocations = null,
        private ?InvoiceBeforePaymentCoverageRepository $beforePaymentCoverage = null,
        private ?PaymentService $payments = null
    ) {
    }

    public function sourceType(): string
    {
        return 'CURS';
    }

    public function issueFromIntentSnapshot(\PDO $sifDb, string $dsOrder, array $snapshot): array
    {
        $basePayload = $this->legacyPayloads->build($snapshot);
        $payload = $this->redsysPayloads->buildFromValidatedNotification($sifDb, $dsOrder, $basePayload);

        $invoice = $this->issueInvoiceOrRegisterCoveredPayment($sifDb, $payload);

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
        if ($discountSnapshot !== null) {
            $snapshot['discount'] = $discountSnapshot;
        }

        $basePayload = $this->legacyPayloads->build($snapshot);
        $payload = $this->redsysPayloads->buildFromValidatedNotification($sifDb, $dsOrder, $basePayload);
        $result = $this->issueInvoiceOrRegisterCoveredPayment($sifDb, $payload);
        $result = $this->afterCommittedCourseInvoice($sifDb, $dsOrder, $snapshot, $result);
        $paymentStatus = trim((string) ($result['status']['payment'] ?? ''));
        if ($paymentStatus === '') {
            $paymentStatus = $this->invoicePaymentStatus(
                $sifDb,
                (string) ($result['uuid_factura'] ?? '')
            );
        }
        $result['legacy_sync'] = [
            'relations' => $payload['relations'] ?? [],
            'estat_cobrament' => $paymentStatus,
        ];

        return $result;
    }

    private function issueInvoiceOrRegisterCoveredPayment(
        \PDO $sifDb,
        array $payload
    ): array {
        if ($this->beforePaymentCoverage === null && $this->payments === null) {
            return $this->invoices->issueInvoice($payload);
        }
        if ($this->beforePaymentCoverage === null || $this->payments === null) {
            throw new \RuntimeException(
                'Course invoice-before-payment payment dependencies are incomplete'
            );
        }

        $covered = $this->beforePaymentCoverage->findCoveredInvoice(
            $sifDb,
            (array) ($payload['relations'] ?? [])
        );
        if ($covered === null) {
            return $this->invoices->issueInvoice($payload);
        }

        $payment = $payload['payment'] ?? null;
        if (!is_array($payment)) {
            throw SifException::conflict(
                'Covered course invoice requires a Redsys payment block'
            );
        }

        $uuidFactura = trim((string) ($covered['UUID_FACTURA'] ?? ''));
        $numVisible = trim((string) ($covered['NUM_VISIBLE'] ?? ''));
        $amount = trim((string) ($payment['amount'] ?? ''));
        if ($uuidFactura === '' || $numVisible === '' || $amount === '') {
            throw SifException::conflict(
                'Covered course invoice is missing payment identity'
            );
        }

        $payment['allocations'] = [[
            'uuid_factura' => $uuidFactura,
            'amount' => $amount,
            'allocation_type' => 'INVOICE_PAYMENT',
        ]];

        $registered = $this->payments->registerPayment($payment);

        return [
            'ok' => true,
            'idempotency_reused' => (bool) ($registered['idempotency_reused'] ?? false),
            'uuid_factura' => $uuidFactura,
            'num_visible' => $numVisible,
            'uuid_payment' => (string) ($registered['uuid_payment'] ?? ''),
            'invoice_before_payment_reused' => true,
        ];
    }

    /**
     * Independent post-commit promotion step. The fiscal/economic result has
     * already been committed; any failure below is retried by the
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
        if ($this->fundAllocations !== null) {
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

    private function invoicePaymentStatus(\PDO $db, string $uuidFactura): string
    {
        $uuidFactura = trim($uuidFactura);
        if ($uuidFactura === '') {
            throw SifException::conflict('Course result has no invoice for payment status');
        }

        $stmt = $db->prepare(
            'SELECT ESTAT_COBRAMENT
             FROM factura
             WHERE UUID_FACTURA = ?
             LIMIT 1'
        );
        $stmt->execute([$uuidFactura]);
        $status = $stmt->fetchColumn();
        if ($status === false || trim((string) $status) === '') {
            throw SifException::conflict('Course invoice payment status could not be resolved');
        }

        return (string) $status;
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
