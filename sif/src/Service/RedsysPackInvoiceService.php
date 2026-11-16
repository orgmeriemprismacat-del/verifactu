<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyPackSnapshotRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;

final class RedsysPackInvoiceService implements RedsysIntentHandler
{
    public function __construct(
        private RedsysNotificationRepository $notifications,
        private LegacyPackSnapshotRepository $legacySnapshots,
        private LegacyPackInvoicePayloadBuilder $legacyPayloads,
        private RedsysInvoicePayloadBuilder $redsysPayloads,
        private InvoiceService $invoices,
        private ?PackPaymentNotificationService $packNotifications = null,
        private ?PackEnrollmentFundAllocationService $fundAllocations = null
    ) {
    }

    public function sourceType(): string
    {
        return 'PACK';
    }

    public function issueFromIntentSnapshot(\PDO $sifDb, string $dsOrder, array $snapshot): array
    {
        $intent = (new \Prisma\Sif\Repository\RedsysPaymentIntentRepository())->findByDsOrder($sifDb, $dsOrder);
        $frozen = is_array($intent) ? json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true) : null;
        if (RecipientScopedReceiptContract::isScoped($snapshot)
            || (is_array($frozen) && RecipientScopedReceiptContract::isScoped($frozen))) {
            return (new RecipientScopedReceiptWorkerBridge())->settle($sifDb, $this->invoices, $dsOrder, $snapshot);
        }
        $basePayload = $this->legacyPayloads->build($snapshot);
        if ((new SharedReceiptRuntimePolicy())->enabled()) {
            return (new SharedReceiptWorkerBridge())->settle(
                $sifDb, $this->invoices,
                (string) ($snapshot['operation']['uuid'] ?? ''),
                $dsOrder, (array) ($basePayload['billing'] ?? []),
                $this->atomicPackNotification($dsOrder, $snapshot)
            );
        }
        $payload = $this->redsysPayloads->buildFromValidatedNotification($sifDb, $dsOrder, $basePayload);
        $this->assertPaymentMatchesInvoice($payload);

        $result = $this->issueAndAttribute($dsOrder, $snapshot, $payload);
        if ($this->packNotifications !== null) {
            $result['notification_outbox'] = $this->packNotifications->enqueue(
                $sifDb,
                $dsOrder,
                $snapshot,
                $result
            );
        }
        $result['legacy_sync'] = $this->legacySyncFromIssuedPayload($payload);

        return $result;
    }

    public function issueFromValidatedNotification(\PDO $sifDb, \PDO $legacyDb, string $dsOrder): array
    {
        $intent = (new \Prisma\Sif\Repository\RedsysPaymentIntentRepository())->findByDsOrder($sifDb, $dsOrder);
        $frozen = is_array($intent) ? json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true) : null;
        if (is_array($frozen) && RecipientScopedReceiptContract::isScoped($frozen)) {
            return (new RecipientScopedReceiptWorkerBridge())->settle($sifDb, $this->invoices, $dsOrder, $frozen);
        }
        $notification = $this->validatedNotification($sifDb, $dsOrder);
        $idpag = $this->idpag($notification);
        $amount = $this->amount($notification);

        $snapshot = $this->legacySnapshots->loadByIdpag($legacyDb, $idpag, $amount);
        $basePayload = $this->legacyPayloads->build($snapshot);
        if ((new SharedReceiptRuntimePolicy())->enabled()) {
            $intent = (new \Prisma\Sif\Repository\RedsysPaymentIntentRepository())
                ->findByDsOrder($sifDb, $dsOrder);
            $original = is_array($intent)
                ? json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true) : null;
            return (new SharedReceiptWorkerBridge())->settle(
                $sifDb, $this->invoices,
                is_array($original) ? (string) ($original['operation']['uuid'] ?? '') : '',
                $dsOrder, (array) ($basePayload['billing'] ?? []),
                $this->atomicPackNotification($dsOrder, is_array($original) ? $original : [])
            );
        }
        $payload = $this->redsysPayloads->buildFromValidatedNotification($sifDb, $dsOrder, $basePayload);
        $this->assertPaymentMatchesInvoice($payload);
        $result = $this->issueAndAttribute($dsOrder, $snapshot, $payload);
        $result['legacy_sync'] = $this->legacySyncFromIssuedPayload($payload);

        return $result;
    }

    /**
     * Both PACK legacy entry points must hand off the same confirmed payment
     * timestamp to the post-commit WEB projection. Never substitute the
     * worker's current time: SIF's CHARGE already owns the movement date.
     *
     * This timestamp is NOT the invoice fiscal operation date. A fiscal
     * operation date is frozen independently only with qualifying evidence.
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    private function legacySyncFromIssuedPayload(array $payload): array
    {
        $movementDate = $payload['payment']['movement_date'] ?? null;
        if (!is_string($movementDate)
            || preg_match('/^\\d{4}-\\d{2}-\\d{2} \\d{2}:\\d{2}:\\d{2}$/D', $movementDate) !== 1) {
            throw SifException::conflict('Confirmed PACK legacy sync lacks payment movement date');
        }
        return [
            'mode' => 'PACK_FULL_PAYMENT',
            'relations' => $payload['relations'] ?? [],
            'estat_cobrament' => 'PAID',
            'movement_date' => $movementDate,
        ];
    }

    /**
     * The notification MUST be enqueued by the SIF settlement transaction,
     * including an idempotent replay. No SMTP and no legacy/WEB projection here.
     */
    private function atomicPackNotification(string $dsOrder, array $frozenSnapshot): callable
    {
        if ($this->packNotifications === null) {
            throw SifException::conflict('Atomic PACK receipt requires notification outbox dependency');
        }

        return fn (\PDO $tx, array $settled): array =>
            $this->packNotifications->enqueueSharedReceipt(
                $tx, $dsOrder, $frozenSnapshot, $settled
            );
    }

    /**
     * The payment and its per-enrollment lots must commit atomically.
     * Both snapshot and legacy notification paths use this same boundary.
     */
    private function issueAndAttribute(string $dsOrder, array $snapshot, array $payload): array
    {
        $fundResult = null;
        $result = $this->invoices->issueInvoice(
            $payload,
            function (\PDO $db, array $issued) use ($dsOrder, $snapshot, &$fundResult, $payload): void {
                if (!isset($payload['payment'])) {
                    return;
                }
                if (empty($issued['uuid_payment']) || empty($issued['uuid_factura'])) {
                    throw SifException::conflict('Confirmed pack receipt lacks invoice or payment UUID');
                }
                $funds = $this->fundAllocations
                    ?? new PackEnrollmentFundAllocationService(
                        new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(
                            new \Prisma\Sif\Domain\UuidGenerator()
                        )
                    );
                $fundResult = $funds->allocate(
                    $db,
                    $dsOrder,
                    $snapshot,
                    $issued
                );
                (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge(
                    $db,
                    (string) $issued['uuid_payment']
                );
            }
        );
        if ($fundResult !== null) {
            $result['fund_allocations'] = $fundResult;
        }
        return $result;
    }

    /**
     * Legacy full-payment fallback only. The shared atomic PACK worker has its
     * own fiscal coverage guards; do not round a legacy invoice into agreement
     * with an independently validated Redsys receipt.
     */
    private function assertPaymentMatchesInvoice(array $payload): void
    {
        $invoiceCents = $this->exactPositiveCents($payload['totals']['total'] ?? null);
        $paymentCents = $this->exactPositiveCents($payload['payment']['amount'] ?? null);

        if ($invoiceCents !== $paymentCents) {
            throw SifException::conflict('Pack invoice total does not match validated Redsys amount');
        }
    }

    /**
     * Require an exact DECIMAL (or integer), never a PHP float, exponent or
     * extra fractional digits. Mirrors the canonical Redsys invoice adapter's
     * two-decimal policy without widening the legacy fiscal route.
     */
    private function exactPositiveCents(mixed $value): int
    {
        if (!is_string($value) && !is_int($value)) {
            throw SifException::validation('Invalid exact Redsys PACK amount');
        }

        $raw = trim((string) $value);
        if (preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation('Invalid exact Redsys PACK amount');
        }

        [$whole, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        $cents = (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
        if ($cents <= 0) {
            throw SifException::validation('Redsys PACK amount must be positive');
        }

        return $cents;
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
            throw SifException::validation('Validated Redsys pack notification requires IDPAG');
        }

        $idpag = (int) $notification['IDPAG'];
        if ($idpag <= 0) {
            throw SifException::validation('Invalid Redsys pack IDPAG');
        }

        return $idpag;
    }

    private function amount(array $notification): string
    {
        $cents = $this->exactPositiveCents($notification['IMPORT'] ?? null);

        return intdiv($cents, 100) . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

}
