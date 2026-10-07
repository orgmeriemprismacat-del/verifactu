<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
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
        private ?RedsysCoveredInvoicePaymentService $coveredPayments = null
    ) {
    }

    public function sourceType(): string
    {
        return 'CURS';
    }

    public function issueFromIntentSnapshot(\PDO $sifDb, string $dsOrder, array $snapshot): array
    {
        $basePayload = $this->legacyPayloads->build($snapshot);
        $payload = $this->redsysPayloads->buildFromValidatedNotification(
            $sifDb,
            $dsOrder,
            $basePayload
        );
        $result = $this->issueOrRegisterCoveredPayment(
            $sifDb,
            $dsOrder,
            $snapshot,
            $payload
        );

        return $this->afterCommittedCourseInvoice($sifDb, $dsOrder, $snapshot, $result);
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
        $payload = $this->redsysPayloads->buildFromValidatedNotification(
            $sifDb,
            $dsOrder,
            $basePayload
        );
        $result = $this->issueOrRegisterCoveredPayment(
            $sifDb,
            $dsOrder,
            $snapshot,
            $payload
        );
        $result = $this->afterCommittedCourseInvoice($sifDb, $dsOrder, $snapshot, $result);
        $result['legacy_sync'] = [
            'relations' => $payload['relations'] ?? [],
            'estat_cobrament' => (string) (
                $result['payment_status']
                ?? (isset($payload['payment']) ? 'PAID' : 'PENDING')
            ),
        ];

        return $result;
    }

    private function issueOrRegisterCoveredPayment(
        \PDO $sifDb,
        string $dsOrder,
        array $snapshot,
        array $payload
    ): array {
        if ($this->coveredPayments === null) {
            return $this->invoices->issueInvoice($payload);
        }

        $covered = $this->coveredPayments->registerIfCovered(
            $sifDb,
            $dsOrder,
            $snapshot,
            $payload
        );
        if ($covered !== null) {
            return $covered;
        }

        try {
            return $this->invoices->issueInvoiceRespectingBeforePaymentCoverage($payload);
        } catch (SifException $exception) {
            if ($exception->getCode() !== 409) {
                throw $exception;
            }

            // UC-004 may have claimed the inscription after the first lookup.
            // Re-resolve under the shared origin mutex before surfacing conflict.
            $covered = $this->coveredPayments->registerIfCovered(
                $sifDb,
                $dsOrder,
                $snapshot,
                $payload
            );
            if ($covered !== null) {
                return $covered;
            }

            throw $exception;
        }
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
