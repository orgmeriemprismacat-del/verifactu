<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

final class RedsysGroupPaymentIntentService
{
    private GroupPaymentCommercialStager $commercialStager;
    private RedsysPaymentIntentRepository $intentRecords;
    private RedsysNotificationRepository $notifications;

    public function __construct(
        private RedsysPaymentIntentService $intents,
        ?GroupPaymentCommercialStager $commercialStager = null,
        ?RedsysPaymentIntentRepository $intentRecords = null,
        ?RedsysNotificationRepository $notifications = null
    ) {
        $this->commercialStager = $commercialStager
            ?? new GroupPaymentCommercialStager(new UuidGenerator());
        $this->intentRecords = $intentRecords ?? new RedsysPaymentIntentRepository();
        $this->notifications = $notifications ?? new RedsysNotificationRepository();
    }

    public function create(\PDO $db, array $input): array
    {
        $sourceType = strtoupper(trim((string) ($input['source_type'] ?? '')));
        if ($sourceType !== 'GRUP') {
            throw SifException::validation(
                'Group payment intent requires source_type GRUP'
            );
        }

        $idpag = $this->positiveInt($input['idpag'] ?? null, 'group IDPAG');
        $sourceId = trim((string) ($input['source_id'] ?? ''));
        if ($sourceId !== (string) $idpag) {
            throw SifException::conflict(
                'Group source ID must match authoritative IDPAG'
            );
        }

        $expectedAmount = $this->positiveMoney(
            $input['expected_amount'] ?? null,
            'group expected amount'
        );
        $currency = strtoupper(trim((string) ($input['currency'] ?? 'EUR')));
        if ($currency !== 'EUR') {
            throw SifException::validation('Group payment intent currency must be EUR');
        }

        $terminal = trim((string) ($input['terminal'] ?? ''));
        if (!preg_match('/^[0-9]{1,3}$/D', $terminal)) {
            throw SifException::validation('Invalid group Redsys terminal');
        }

        $snapshot = $input['snapshot'] ?? null;
        if (!is_array($snapshot) || $snapshot === []) {
            throw SifException::validation('Group payment intent snapshot is required');
        }

        $payment = $snapshot['payment'] ?? null;
        if (!is_array($payment)
            || (int) ($payment['idpag'] ?? 0) !== $idpag
            || !$this->moneyEquals($payment['amount'] ?? null, $expectedAmount)
        ) {
            throw SifException::conflict(
                'Group payment snapshot does not match requested charge'
            );
        }

        $createdBy = trim((string) ($input['created_by'] ?? ''));
        $ownsTransaction = !$db->inTransaction();
        if ($ownsTransaction) {
            $db->beginTransaction();
        }

        try {
            $staged = $this->commercialStager->stage(
                $db,
                $snapshot,
                $idpag,
                $expectedAmount,
                $createdBy
            );

            $snapshot = $this->withCommercialReferences(
                $snapshot,
                (string) $staged['uuid_operation'],
                (array) $staged['line_uuids_by_ordinal']
            );

            if ($staged['uuid_intent'] !== null) {
                $existing = $this->intentRecords->findByUuid(
                    $db,
                    (string) $staged['uuid_intent'],
                    true
                );
                $result = $this->existingIntentResult(
                    $db,
                    $existing,
                    $idpag,
                    $expectedAmount,
                    $terminal,
                    $snapshot,
                    $staged
                );

                if ($ownsTransaction) {
                    $db->commit();
                }

                return $result;
            }

            $intentInput = $input;
            $intentInput['idpag'] = $idpag;
            $intentInput['source_type'] = 'GRUP';
            $intentInput['source_id'] = (string) $idpag;
            $intentInput['expected_amount'] = $expectedAmount;
            $intentInput['currency'] = 'EUR';
            $intentInput['terminal'] = $terminal;
            $intentInput['snapshot'] = $snapshot;
            $intentInput['created_by'] = $createdBy;

            $intent = $this->intents->create($db, $intentInput);
            $this->commercialStager->attachIntent(
                $db,
                (string) $staged['uuid_operation'],
                (string) $intent['uuid_intent']
            );

            if ($ownsTransaction) {
                $db->commit();
            }

            return $intent + [
                'uuid_operation' => (string) $staged['uuid_operation'],
                'operation_line_uuids' => array_values(
                    (array) $staged['line_uuids_by_ordinal']
                ),
            ];
        } catch (\Throwable $exception) {
            if ($ownsTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }
    }

    private function existingIntentResult(
        \PDO $db,
        ?array $intent,
        int $idpag,
        string $expectedAmount,
        string $terminal,
        array $snapshot,
        array $staged
    ): array {
        if ($intent === null) {
            throw SifException::conflict(
                'Group commercial operation references a missing Redsys intent'
            );
        }

        $matches = (int) ($intent['IDPAG'] ?? 0) === $idpag
            && (string) ($intent['SOURCE_TYPE'] ?? '') === 'GRUP'
            && (string) ($intent['SOURCE_ID'] ?? '') === (string) $idpag
            && $this->moneyEquals($intent['EXPECTED_AMOUNT'] ?? null, $expectedAmount)
            && (string) ($intent['CURRENCY'] ?? '') === 'EUR'
            && (string) ($intent['TERMINAL'] ?? '') === $terminal
            && $this->canonicalSnapshot((string) ($intent['SNAPSHOT_JSON'] ?? ''))
                === $this->canonicalSnapshot($snapshot);

        if (!$matches) {
            throw SifException::conflict(
                'Existing Redsys intent conflicts with staged group purchase'
            );
        }

        $dsOrder = trim((string) ($intent['DS_ORDER'] ?? ''));
        if ($dsOrder === '') {
            throw SifException::conflict('Staged group intent has no DS_ORDER');
        }

        if ($this->notifications->findByDsOrder($db, $dsOrder) !== null) {
            throw SifException::conflict(
                'Group purchase already has a Redsys callback and requires reconciliation'
            );
        }

        if (strtoupper(trim((string) ($intent['STATUS'] ?? ''))) !== 'PENDING') {
            throw SifException::conflict(
                'Group purchase has a non-pending Redsys intent and requires reconciliation'
            );
        }

        $expiresAt = trim((string) ($intent['EXPIRES_AT'] ?? ''));
        if ($expiresAt !== '') {
            $expiry = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $expiresAt);
            if (!$expiry instanceof \DateTimeImmutable
                || $expiry <= new \DateTimeImmutable('now')
            ) {
                throw SifException::conflict(
                    'Group payment intent expired and requires reconciliation before retry'
                );
            }
        }

        return [
            'uuid_intent' => (string) $intent['UUID_INTENT'],
            'ds_order' => $dsOrder,
            'status' => (string) $intent['STATUS'],
            'idempotency_reused' => true,
            'uuid_operation' => (string) $staged['uuid_operation'],
            'operation_line_uuids' => array_values(
                (array) $staged['line_uuids_by_ordinal']
            ),
        ];
    }

    private function withCommercialReferences(
        array $snapshot,
        string $uuidOperation,
        array $lineUuidsByOrdinal
    ): array {
        $snapshot['operation'] = ['uuid' => $uuidOperation];

        $items = $snapshot['items'] ?? null;
        if (!is_array($items) || $items === []) {
            throw SifException::validation('Group snapshot items are required');
        }

        foreach ($items as $index => $item) {
            if (!is_array($item)) {
                throw SifException::validation('Invalid group snapshot item');
            }
            $ordinal = $item['ordinal'] ?? ($index + 1);
            if ((!is_int($ordinal) && !(is_string($ordinal) && ctype_digit($ordinal)))
                || (int) $ordinal <= 0
            ) {
                throw SifException::validation('Invalid group snapshot ordinal');
            }

            $uuidLine = trim((string) ($lineUuidsByOrdinal[(int) $ordinal] ?? ''));
            if ($uuidLine === '') {
                throw SifException::conflict(
                    'Group commercial operation line is missing for snapshot ordinal'
                );
            }
            $snapshot['items'][$index]['ordinal'] = (int) $ordinal;
            $snapshot['items'][$index]['operation_line_uuid'] = $uuidLine;
        }

        return $snapshot;
    }

    private function canonicalSnapshot(string|array $snapshot): string
    {
        if (is_string($snapshot)) {
            $decoded = json_decode($snapshot, true);
            if (!is_array($decoded)) {
                throw SifException::conflict(
                    'Persisted group intent snapshot is invalid'
                );
            }
            $snapshot = $decoded;
        }

        $json = json_encode(
            $this->canonicalize($snapshot),
            JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_PRESERVE_ZERO_FRACTION
        );
        if ($json === false) {
            throw SifException::validation(
                'Group intent snapshot is not serializable'
            );
        }

        return $json;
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
        if ($raw === '' || !ctype_digit($raw) || (int) $raw <= 0) {
            throw SifException::validation('Invalid ' . $label);
        }

        return (int) $raw;
    }

    private function positiveMoney(mixed $value, string $label): string
    {
        $raw = trim(str_replace(',', '.', (string) $value));
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $raw)) {
            throw SifException::validation('Invalid ' . $label);
        }
        [$euros, $decimals] = array_pad(explode('.', $raw, 2), 2, '');
        $cents = (int) $euros * 100 + (int) str_pad($decimals, 2, '0');
        if ($cents <= 0) {
            throw SifException::validation('Invalid ' . $label);
        }

        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function moneyEquals(mixed $left, mixed $right): bool
    {
        return is_numeric($left)
            && is_numeric($right)
            && number_format((float) $left, 2, '.', '')
                === number_format((float) $right, 2, '.', '');
    }
}
