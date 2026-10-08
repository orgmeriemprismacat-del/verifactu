<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

final class RedsysCoursePaymentIntentService
{
    private CoursePaymentCommercialStager $commercialStager;
    private RedsysPaymentIntentRepository $intentRecords;
    private RedsysNotificationRepository $notifications;

    public function __construct(
        private LegacyCourseSnapshotRepository $legacySnapshots,
        private RedsysPaymentIntentService $intents,
        private RedsysDsOrderGenerator $orders,
        private ?PrismaStudentCourseCheckoutService $prismaStudentCheckout = null,
        private ?LegacyPrismaStudentPriceSnapshotResolver $prismaStudentPrices = null,
        ?CoursePaymentCommercialStager $commercialStager = null,
        ?RedsysPaymentIntentRepository $intentRecords = null,
        ?RedsysNotificationRepository $notifications = null
    ) {
        $this->commercialStager = $commercialStager
            ?? new CoursePaymentCommercialStager(new UuidGenerator());
        $this->intentRecords = $intentRecords ?? new RedsysPaymentIntentRepository();
        $this->notifications = $notifications ?? new RedsysNotificationRepository();
    }

    public function create(\PDO $sifDb, \PDO $legacyDb, array $input): array
    {
        $idpag = $this->positiveInt($input['idpag'] ?? null, 'IDPAG');
        $terminal = trim((string) ($input['terminal'] ?? ''));
        if (!preg_match('/^[0-9]{1,3}$/D', $terminal)) {
            throw SifException::validation('Invalid Redsys course terminal');
        }

        $context = $this->legacySnapshots->loadCourseContextByIdpag($legacyDb, $idpag);
        $inscription = $context['inscription'];

        $totalCents = $this->cents($inscription['A_PAGAR'] ?? null, 'A_PAGAR');
        $paidCents = $this->cents($inscription['PAGAMENT'] ?? 0, 'PAGAMENT');
        $pendingCents = max(0, $totalCents - $paidCents);

        if ($pendingCents <= 0) {
            throw SifException::conflict('Course inscription is already fully paid');
        }

        $requestedCents = array_key_exists('requested_amount', $input)
            ? $this->cents($input['requested_amount'], 'requested amount')
            : $pendingCents;

        if ($requestedCents <= 0 || $requestedCents > $pendingCents) {
            throw SifException::validation('Requested course payment amount is outside the pending balance');
        }

        $total = $this->amount($totalCents);
        $paid = $this->amount($paidCents);
        $pending = $this->amount($pendingCents);
        $requested = $this->amount($requestedCents);

        $fractional = (int) ($inscription['FRACCIONAT'] ?? 0) === 1;
        if (!$fractional && $requestedCents !== $pendingCents) {
            throw SifException::conflict('Partial payment is not enabled for this course inscription');
        }

        $requestedDsOrder = trim((string) ($input['ds_order'] ?? ''));

        if ((int) ($inscription['TIPUS_DESC'] ?? 0) === 1) {
            $dsOrder = $this->dsOrder($requestedDsOrder);
            if ($this->prismaStudentCheckout === null || $this->prismaStudentPrices === null) {
                throw SifException::conflict('Alumne PrisMa checkout staging is not configured.');
            }
            if ((int) ($inscription['VALID_DESC'] ?? 0) !== 1) {
                throw SifException::conflict('Alumne PrisMa discount is not in a payable state.');
            }
            if ($fractional || $paidCents > 0 || $requestedCents !== $pendingCents) {
                throw SifException::conflict(
                    'Alumne PrisMa fractional or resumed payment requires an explicit fiscal checkout model.'
                );
            }

            $trustedPrice = $this->prismaStudentPrices->resolve($legacyDb, $context);
            $canonicalPartyKey = 'legacy-dni-sha256:' . hash(
                'sha256',
                strtoupper((string) preg_replace('/[\s.\-]+/u', '', trim((string) $inscription['DNI'])))
            );

            $staged = $this->prismaStudentCheckout->stageAndCreateIntent(
                $sifDb,
                $legacyDb,
                (int) $inscription['ID'],
                $canonicalPartyKey,
                $trustedPrice,
                [
                    'ds_order' => $dsOrder,
                    'terminal' => $terminal,
                    'created_by' => trim((string) ($input['created_by'] ?? 'pay-prisma-cat')),
                    'expires_at' => isset($input['expires_at']) ? trim((string) $input['expires_at']) : null,
                ]
            );

            return $staged + [
                'idpag' => $idpag,
                'source_id' => (int) $inscription['ID'],
                'amount' => $trustedPrice['net_amount'],
                'pending_before' => $pending,
                'currency' => 'EUR',
                'terminal' => $terminal,
            ];
        }

        $createdBy = trim((string) ($input['created_by'] ?? 'pay-prisma-cat'));
        $ownsTransaction = !$sifDb->inTransaction();
        if ($ownsTransaction) {
            $sifDb->beginTransaction();
        }

        try {
            $staged = $this->commercialStager->stage(
                $sifDb,
                $context,
                $idpag,
                $requested,
                $paid,
                $total,
                $fractional,
                $createdBy
            );

            if ($staged['uuid_intent'] !== null) {
                $existingIntent = $this->intentRecords->findByUuid(
                    $sifDb,
                    (string) $staged['uuid_intent'],
                    true
                );
                $result = $this->existingIntentResult(
                    $sifDb,
                    $existingIntent,
                    $requestedDsOrder,
                    $idpag,
                    (int) $inscription['ID'],
                    $requested,
                    $terminal,
                    $staged
                );

                if ($ownsTransaction) {
                    $sifDb->commit();
                }

                return $result + [
                    'idpag' => $idpag,
                    'source_id' => (int) $inscription['ID'],
                    'amount' => $requested,
                    'pending_before' => $pending,
                    'currency' => 'EUR',
                    'terminal' => $terminal,
                ];
            }

            $dsOrder = $this->dsOrder($requestedDsOrder);
            $snapshot = $context;
            $snapshot['payment'] = [
                'idpag' => $idpag,
                'amount' => $requested,
                'pending_before' => $pending,
                'paid_before' => $paid,
                'contract_total' => $total,
                'fractional' => $fractional,
            ];
            $snapshot['operation'] = [
                'uuid' => $staged['uuid_operation'],
                'line_uuid' => $staged['uuid_operation_line'],
            ];

            $result = $this->intents->create($sifDb, [
                'ds_order' => $dsOrder,
                'idpag' => $idpag,
                'source_type' => 'CURS',
                'source_id' => (string) $this->positiveInt($inscription['ID'] ?? null, 'inscription.ID'),
                'expected_amount' => $requested,
                'currency' => 'EUR',
                'terminal' => $terminal,
                'snapshot' => $snapshot,
                'created_by' => $createdBy,
                'expires_at' => isset($input['expires_at']) ? trim((string) $input['expires_at']) : null,
            ]);
            $this->commercialStager->attachIntent(
                $sifDb,
                (string) $staged['uuid_operation'],
                (string) $result['uuid_intent']
            );

            if ($ownsTransaction) {
                $sifDb->commit();
            }

            return $result + [
                'uuid_operation' => $staged['uuid_operation'],
                'uuid_operation_line' => $staged['uuid_operation_line'],
                'idpag' => $idpag,
                'source_id' => (int) $inscription['ID'],
                'amount' => $requested,
                'pending_before' => $pending,
                'currency' => 'EUR',
                'terminal' => $terminal,
            ];
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $sifDb->inTransaction()) {
                $sifDb->rollBack();
            }
            throw $exception;
        }
    }

    private function existingIntentResult(
        \PDO $db,
        ?array $intent,
        string $requestedDsOrder,
        int $idpag,
        int $inscriptionId,
        string $amount,
        string $terminal,
        array $staged
    ): array {
        if ($intent === null) {
            throw SifException::conflict(
                'Course commercial operation references a missing Redsys intent'
            );
        }

        $dsOrder = trim((string) ($intent['DS_ORDER'] ?? ''));
        if ($requestedDsOrder !== '' && !hash_equals($dsOrder, $requestedDsOrder)) {
            throw SifException::conflict(
                'Course payment event is already linked to another Redsys order'
            );
        }

        $matches = (int) ($intent['IDPAG'] ?? 0) === $idpag
            && (string) ($intent['SOURCE_TYPE'] ?? '') === 'CURS'
            && (string) ($intent['SOURCE_ID'] ?? '') === (string) $inscriptionId
            && $this->amountEquals($intent['EXPECTED_AMOUNT'] ?? null, $amount)
            && (string) ($intent['CURRENCY'] ?? '') === 'EUR'
            && (string) ($intent['TERMINAL'] ?? '') === $terminal;
        if (!$matches) {
            throw SifException::conflict(
                'Existing Redsys intent conflicts with the staged course payment event'
            );
        }

        // Reuse is safe only while the original intent is still pending.
        // A failed/cancelled/completed intent without a local notification must
        // never be returned as a fresh checkout. Reconciliation comes first.
        if (strtoupper(trim((string) ($intent['STATUS'] ?? ''))) !== 'PENDING') {
            throw SifException::conflict(
                'Course payment intent is not pending and requires reconciliation before retry'
            );
        }

        $notification = $this->notifications->findByDsOrder($db, $dsOrder);
        if ($notification !== null) {
            throw SifException::conflict(
                'Course payment event already has a Redsys callback and requires reconciliation'
            );
        }

        $expiresAt = trim((string) ($intent['EXPIRES_AT'] ?? ''));
        if ($expiresAt !== '') {
            $expiry = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $expiresAt);
            if (!$expiry instanceof \DateTimeImmutable || $expiry <= new \DateTimeImmutable('now')) {
                throw SifException::conflict(
                    'Course payment intent expired and requires reconciliation before retry'
                );
            }
        }

        return [
            'uuid_intent' => (string) $intent['UUID_INTENT'],
            'ds_order' => $dsOrder,
            'status' => (string) ($intent['STATUS'] ?? 'PENDING'),
            'idempotency_reused' => true,
            'uuid_operation' => (string) $staged['uuid_operation'],
            'uuid_operation_line' => (string) $staged['uuid_operation_line'],
        ];
    }

    private function dsOrder(string $requested): string
    {
        $dsOrder = trim($requested);
        if ($dsOrder === '') {
            $dsOrder = $this->orders->generate();
        }
        if (!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder)) {
            throw SifException::validation(
                'Redsys course DS_ORDER must be 4-12 alphanumeric characters and start with four digits'
            );
        }

        return $dsOrder;
    }

    private function amountEquals(mixed $left, mixed $right): bool
    {
        return is_numeric($left)
            && is_numeric($right)
            && number_format((float) $left, 2, '.', '')
                === number_format((float) $right, 2, '.', '');
    }

    private function positiveInt(mixed $value, string $label): int
    {
        $raw = trim((string) $value);
        if ($raw === '' || !ctype_digit($raw) || (int) $raw < 1) {
            throw SifException::validation("Invalid {$label}");
        }

        return (int) $raw;
    }

    private function cents(mixed $value, string $label): int
    {
        $raw = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation("Invalid {$label}");
        }

        [$euros, $decimals] = array_pad(explode('.', $raw, 2), 2, '');

        return (int) $euros * 100 + (int) str_pad($decimals, 2, '0');
    }

    private function amount(int $cents): string
    {
        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
