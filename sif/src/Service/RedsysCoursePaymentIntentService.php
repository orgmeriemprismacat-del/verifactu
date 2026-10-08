<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

final class RedsysCoursePaymentIntentService
{
    private ?LegacyUsocPriceSnapshotResolver $usocPrices;
    private ?LegacyUsocInvoicePayloadBuilder $usocPayloads;
    private ?UsocCommercialStager $usocCommercialStager;
    private RedsysPaymentIntentRepository $intentRecords;
    private RedsysNotificationRepository $notifications;
    private CommercialOperationRepository $commercialOperations;

    public function __construct(
        private LegacyCourseSnapshotRepository $legacySnapshots,
        private RedsysPaymentIntentService $intents,
        private RedsysDsOrderGenerator $orders,
        private ?PrismaStudentCourseCheckoutService $prismaStudentCheckout = null,
        private ?LegacyPrismaStudentPriceSnapshotResolver $prismaStudentPrices = null,
        ?LegacyUsocPriceSnapshotResolver $usocPrices = null,
        ?LegacyUsocInvoicePayloadBuilder $usocPayloads = null,
        ?UsocCommercialStager $usocCommercialStager = null,
        ?RedsysPaymentIntentRepository $intentRecords = null,
        ?RedsysNotificationRepository $notifications = null,
        ?CommercialOperationRepository $commercialOperations = null
    ) {
        $this->usocPrices = $usocPrices;
        $this->usocPayloads = $usocPayloads;
        $this->usocCommercialStager = $usocCommercialStager;
        $this->intentRecords = $intentRecords ?? new RedsysPaymentIntentRepository();
        $this->notifications = $notifications ?? new RedsysNotificationRepository();
        $this->commercialOperations = $commercialOperations ?? new CommercialOperationRepository();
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

        $dsOrder = trim((string) ($input['ds_order'] ?? ''));
        if ($dsOrder === '') {
            $dsOrder = $this->orders->generate();
        }
        if (!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $dsOrder)) {
            throw SifException::validation(
                'Redsys course DS_ORDER must be 4-12 alphanumeric characters and start with four digits'
            );
        }

        if ((int) ($inscription['TIPUS_DESC'] ?? 0) === 4) {
            return $this->createUsocIntent(
                $sifDb,
                $legacyDb,
                $context,
                $idpag,
                $terminal,
                $dsOrder,
                $fractional,
                $paidCents,
                $pendingCents,
                $requestedCents,
                $input
            );
        }

        if ((int) ($inscription['TIPUS_DESC'] ?? 0) === 1) {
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

        $snapshot = $context;
        $snapshot['payment'] = [
            'idpag' => $idpag,
            'amount' => $requested,
            'pending_before' => $pending,
            'paid_before' => $paid,
            'contract_total' => $total,
            'fractional' => $fractional,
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
            'created_by' => trim((string) ($input['created_by'] ?? 'pay-prisma-cat')),
            'expires_at' => isset($input['expires_at']) ? trim((string) $input['expires_at']) : null,
        ]);

        return $result + [
            'idpag' => $idpag,
            'source_id' => (int) $inscription['ID'],
            'amount' => $requested,
            'pending_before' => $pending,
            'currency' => 'EUR',
            'terminal' => $terminal,
        ];
    }

    private function createUsocIntent(
        \PDO $sifDb,
        \PDO $legacyDb,
        array $context,
        int $idpag,
        string $terminal,
        string $dsOrder,
        bool $fractional,
        int $paidCents,
        int $pendingCents,
        int $requestedCents,
        array $input
    ): array {
        $inscription = $context['inscription'] ?? null;
        if (!is_array($inscription)) {
            throw SifException::validation('USOC checkout requires inscription context');
        }
        if ((int) ($inscription['VALID_DESC'] ?? 0) !== 1) {
            throw SifException::conflict('USOC discount is not in a payable state');
        }
        if ($fractional || $paidCents > 0 || $requestedCents !== $pendingCents) {
            throw SifException::conflict(
                'USOC student payment must be completed in one validated checkout'
            );
        }
        if ($this->usocPrices === null
            || $this->usocPayloads === null
            || $this->usocCommercialStager === null
        ) {
            throw SifException::conflict('USOC checkout staging is not configured');
        }

        $price = $this->usocPrices->resolve($legacyDb, $context);
        $studentCents = $this->cents($price['student_amount'], 'USOC student amount');
        if ($studentCents !== $pendingCents || $studentCents !== $requestedCents) {
            throw SifException::conflict(
                'USOC authorised student amount differs from the pending checkout amount'
            );
        }

        $snapshot = $context;
        $snapshot['usoc'] = [
            'student_amount' => $price['student_amount'],
            'entity_amount' => $price['entity_amount'],
            'base_amount' => $price['base_amount'],
            'discount_amount' => $price['discount_amount'],
            'price_id' => $price['price_id'],
            'tipus_desc' => 4,
            'valid_desc' => 1,
        ];
        $snapshot['payment'] = [
            'idpag' => $idpag,
            'amount' => $price['student_amount'],
        ];

        $payload = $this->usocPayloads->buildStudentPayload($snapshot);
        $ownsTransaction = !$sifDb->inTransaction();
        if ($ownsTransaction) {
            $sifDb->beginTransaction();
        }

        try {
            $payload = $this->usocCommercialStager->stageStudent(
                $sifDb,
                $snapshot,
                $payload
            );
            $uuidOperation = trim((string) ($payload['uuid_operation'] ?? ''));
            $uuidLine = trim((string) ($payload['lines'][0]['uuid_operation_line'] ?? ''));
            if ($uuidOperation === '' || $uuidLine === '') {
                throw SifException::conflict('USOC commercial staging is incomplete');
            }

            $operation = $this->commercialOperations->findByUuid(
                $sifDb,
                $uuidOperation,
                true
            );
            if ($operation === null) {
                throw SifException::conflict('USOC commercial operation disappeared');
            }
            if (trim((string) ($operation['UUID_FACTURA'] ?? '')) !== '') {
                throw SifException::conflict('USOC student obligation is already invoiced');
            }

            $snapshot['operation'] = [
                'uuid' => $uuidOperation,
                'line_uuid' => $uuidLine,
            ];

            $existingIntentUuid = trim((string) ($operation['UUID_INTENT'] ?? ''));
            if ($existingIntentUuid !== '') {
                $intent = $this->intentRecords->findByUuid(
                    $sifDb,
                    $existingIntentUuid,
                    true
                );
                $result = $this->reuseUsocIntent(
                    $sifDb,
                    $intent,
                    $idpag,
                    (int) ($inscription['ID'] ?? 0),
                    (string) $price['student_amount'],
                    $terminal,
                    $snapshot
                );

                if ($ownsTransaction) {
                    $sifDb->commit();
                }

                return $result + [
                    'uuid_operation' => $uuidOperation,
                    'uuid_operation_line' => $uuidLine,
                    'idpag' => $idpag,
                    'source_id' => (int) $inscription['ID'],
                    'amount' => $price['student_amount'],
                    'entity_amount' => $price['entity_amount'],
                    'base_amount' => $price['base_amount'],
                    'billing' => $payload['billing'],
                    'currency' => 'EUR',
                    'terminal' => $terminal,
                ];
            }

            $result = $this->intents->create($sifDb, [
                'ds_order' => $dsOrder,
                'idpag' => $idpag,
                'source_type' => 'USOC_ALUMNE',
                'source_id' => (string) $this->positiveInt(
                    $inscription['ID'] ?? null,
                    'inscription.ID'
                ),
                'expected_amount' => $price['student_amount'],
                'currency' => 'EUR',
                'terminal' => $terminal,
                'snapshot' => $snapshot,
                'created_by' => trim((string) ($input['created_by'] ?? 'pay-prisma-cat')),
                'expires_at' => isset($input['expires_at'])
                    ? trim((string) $input['expires_at'])
                    : null,
            ]);
            $this->usocCommercialStager->attachIntent(
                $sifDb,
                $uuidOperation,
                (string) $result['uuid_intent']
            );

            if ($ownsTransaction) {
                $sifDb->commit();
            }

            return $result + [
                'uuid_operation' => $uuidOperation,
                'uuid_operation_line' => $uuidLine,
                'idpag' => $idpag,
                'source_id' => (int) $inscription['ID'],
                'amount' => $price['student_amount'],
                'entity_amount' => $price['entity_amount'],
                'base_amount' => $price['base_amount'],
                'billing' => $payload['billing'],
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

    private function reuseUsocIntent(
        \PDO $db,
        ?array $intent,
        int $idpag,
        int $inscriptionId,
        string $amount,
        string $terminal,
        array $snapshot
    ): array {
        if ($intent === null) {
            throw SifException::conflict(
                'USOC commercial operation references a missing Redsys intent'
            );
        }

        $matches = (int) ($intent['IDPAG'] ?? 0) === $idpag
            && (string) ($intent['SOURCE_TYPE'] ?? '') === 'USOC_ALUMNE'
            && (string) ($intent['SOURCE_ID'] ?? '') === (string) $inscriptionId
            && number_format((float) ($intent['EXPECTED_AMOUNT'] ?? 0), 2, '.', '') === $amount
            && (string) ($intent['CURRENCY'] ?? '') === 'EUR'
            && (string) ($intent['TERMINAL'] ?? '') === $terminal;

        if (!$matches) {
            throw SifException::conflict(
                'Existing USOC Redsys intent conflicts with authoritative checkout'
            );
        }

        $storedSnapshot = json_decode(
            (string) ($intent['SNAPSHOT_JSON'] ?? ''),
            true
        );
        if (!is_array($storedSnapshot)
            || $this->canonicalJson($storedSnapshot) !== $this->canonicalJson($snapshot)
        ) {
            throw SifException::conflict(
                'Existing USOC Redsys intent snapshot differs from authoritative checkout'
            );
        }

        $dsOrder = trim((string) ($intent['DS_ORDER'] ?? ''));
        if ($dsOrder === '') {
            throw SifException::conflict('Existing USOC Redsys intent has no DS_ORDER');
        }
        if ($this->notifications->findByDsOrder($db, $dsOrder) !== null) {
            throw SifException::conflict(
                'USOC Redsys callback already exists and requires reconciliation'
            );
        }
        if (strtoupper(trim((string) ($intent['STATUS'] ?? ''))) !== 'PENDING') {
            throw SifException::conflict(
                'Existing USOC Redsys intent is not pending'
            );
        }

        $expiresAt = trim((string) ($intent['EXPIRES_AT'] ?? ''));
        if ($expiresAt !== '') {
            $expiry = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $expiresAt);
            if (!$expiry instanceof \DateTimeImmutable
                || $expiry <= new \DateTimeImmutable('now')
            ) {
                throw SifException::conflict(
                    'Existing USOC Redsys intent expired and requires reconciliation'
                );
            }
        }

        return [
            'uuid_intent' => (string) $intent['UUID_INTENT'],
            'ds_order' => $dsOrder,
            'status' => (string) $intent['STATUS'],
            'idempotency_reused' => true,
        ];
    }

    private function canonicalJson(array $value): string
    {
        $normalized = $this->canonicalize($value);

        return json_encode(
            $normalized,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }

    private function canonicalize(array $value): array
    {
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->canonicalize($item);
            }
        }
        if (!$this->isList($value)) {
            ksort($value);
        }

        return $value;
    }

    private function isList(array $value): bool
    {
        $expected = 0;
        foreach (array_keys($value) as $key) {
            if ($key !== $expected) {
                return false;
            }
            $expected++;
        }

        return true;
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
