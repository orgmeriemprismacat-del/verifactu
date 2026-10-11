<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationLineRepository;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

final class RedsysInvoicePayloadBuilder
{
    private CommercialOperationLineRepository $commercialOperationLines;

    public function __construct(
        private RedsysNotificationRepository $notifications,
        private ?RedsysPaymentIntentRepository $intents = null,
        private ?CommercialOperationRepository $commercialOperations = null,
        ?CommercialOperationLineRepository $commercialOperationLines = null
    ) {
        $this->intents ??= new RedsysPaymentIntentRepository();
        $this->commercialOperations ??= new CommercialOperationRepository();
        $this->commercialOperationLines = $commercialOperationLines
            ?? new CommercialOperationLineRepository();
    }

    public function buildFromValidatedNotification(\PDO $db, string $dsOrder, array $invoicePayload): array
    {
        $notification = $this->notifications->findByDsOrder($db, $dsOrder);
        if ($notification === null) {
            throw SifException::validation('Redsys notification not found');
        }

        if ((string) $notification['STATUS'] !== 'VALIDATED') {
            throw SifException::conflict('Redsys notification is not validated');
        }

        $payload = $this->withRedsysPayment($invoicePayload, $notification);

        return $this->withCommercialOperation($db, $dsOrder, $payload);
    }


    private function withCommercialOperation(\PDO $db, string $dsOrder, array $payload): array
    {
        $intent = $this->intents->findByDsOrder($db, $dsOrder);
        if ($intent === null) {
            return $payload;
        }

        $uuidIntent = trim((string) ($intent['UUID_INTENT'] ?? ''));
        if ($uuidIntent === '') {
            return $payload;
        }

        $operation = $this->commercialOperations->findByIntentUuid($db, $uuidIntent);
        if ($operation === null) {
            return $payload;
        }

        $uuidOperation = (string) $operation['UUID_OPERATION'];
        $payload['uuid_operation'] = $uuidOperation;

        // Single-line commercial operations can be materialised without
        // guessing. Multi-line products (PACK/GRUP) must carry explicit
        // line UUIDs from their own authoritative staging.
        if (count((array) ($payload['lines'] ?? [])) === 1) {
            $operationLine = $this->commercialOperationLines->findByOperationAndOrder(
                $db,
                $uuidOperation,
                1
            );
            if ($operationLine !== null) {
                $payload['lines'][0]['uuid_operation_line'] = (string) $operationLine['UUID_LINE'];
            }
        }

        return $payload;
    }

    private function withRedsysPayment(array $payload, array $notification): array
    {
        $dsOrder = (string) $notification['DS_ORDER'];
        $idpag = $notification['IDPAG'] === null ? null : (int) $notification['IDPAG'];
        $amount = $this->exactReceiptAmount($notification['IMPORT'] ?? null);
        $sourceType = $this->invoiceSourceType($payload);

        $payload['idempotency_key'] = $this->invoiceIdempotencyKey(
            $sourceType,
            $idpag,
            $dsOrder,
            $payload
        );
        $payload['source_channel'] = 'REDSYS';
        $payload['relations'] = $this->withRedsysRelations($payload['relations'] ?? [], $idpag, $dsOrder);
        $payload['payment'] = $this->withRedsysPaymentBlock($payload['payment'] ?? [], $notification, $amount);

        return $payload;
    }

    private function withRedsysRelations(array $relations, ?int $idpag, string $dsOrder): array
    {
        if ($relations === []) {
            $relations[] = [
                'source_type' => 'INSCRIPCIO',
                'source_id' => $idpag,
                'visible_alumne' => 1,
            ];
        }

        foreach ($relations as $index => $relation) {
            $relations[$index]['idpag'] = $idpag;
            $relations[$index]['ds_order'] = $dsOrder;
        }

        return $relations;
    }

    private function withRedsysPaymentBlock(array $payment, array $notification, string $amount): array
    {
        $dsOrder = (string) $notification['DS_ORDER'];
        $idpag = $notification['IDPAG'] === null ? null : (int) $notification['IDPAG'];

        return array_replace($payment, [
            'idempotency_key' => 'PAYMENT|REDSYS|ORDER:' . $dsOrder,
            'movement_type' => 'CHARGE',
            'method' => 'REDSYS',
            'source_channel' => 'REDSYS',
            'amount' => $amount,
            'movement_date' => (new ConfirmedRedsysReceiptDate())->fromNotification($notification)
                ?? (string) $notification['CREATED_AT'],
            'provider_ref' => $dsOrder,
            'ds_order' => $dsOrder,
            'idpag' => $idpag,
        ]);
    }

    /**
     * Redsys receipt amount is a DECIMAL, never an approximate PHP float.
     * Third decimal digits are rejected rather than silently rounded.
     */
    private function exactReceiptAmount(mixed $value): string
    {
        $raw = trim((string) $value);
        if (preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $raw) !== 1) {
            throw SifException::validation('Invalid exact confirmed Redsys invoice amount');
        }
        [$whole, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        $cents = (int) $whole * 100 + (int) str_pad($fraction, 2, '0', STR_PAD_RIGHT);
        if ($cents <= 0) {
            throw SifException::validation('Redsys invoice amount must be positive');
        }
        return intdiv($cents, 100) . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function invoiceIdempotencyKey(
        string $sourceType,
        ?int $idpag,
        string $dsOrder,
        array $payload
    ): string {
        if ($sourceType === 'REGAL') {
            $giftKey = trim((string) ($payload['idempotency_key'] ?? ''));
            if (preg_match('/^LEGACY\\|REGAL\\|ID:[1-9][0-9]*$/D', $giftKey) !== 1) {
                throw SifException::validation(
                    'Redsys gift invoice requires a stable gift-scoped idempotency key'
                );
            }

            return $giftKey;
        }

        return 'REDSYS|' . $sourceType . '|IDPAG:'
            . ($idpag === null ? 'NULL' : (string) $idpag)
            . '|ORDER:' . $dsOrder;
    }

    private function invoiceSourceType(array $payload): string
    {
        $sourceType = strtoupper(trim((string) ($payload['source_type'] ?? 'CURS')));

        return $sourceType === '' ? 'CURS' : $sourceType;
    }
}

