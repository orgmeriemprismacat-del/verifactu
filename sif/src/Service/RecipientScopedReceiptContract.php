<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Aeat\FiscalSnapshotFactory;
use Prisma\Sif\Exception\SifException;

/** The immutable contract of ONE separately reserved recipient receipt. */
final class RecipientScopedReceiptContract
{
    public const PROTOCOL = 'UC088_V1';

    public static function isScoped(array $snapshot): bool
    {
        return array_key_exists('recipient_scoped_protocol', $snapshot);
    }

    /** Input must be read from redsys_payment_intent, never from the browser. */
    public static function fromIntent(array $intent): array
    {
        try {
            $snapshot = json_decode((string) ($intent['SNAPSHOT_JSON'] ?? ''), true, 128, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('Recipient receipt has invalid frozen JSON');
        }
        $source = $intent['SOURCE_TYPE'] ?? null;
        $idpag = (int) ($intent['IDPAG'] ?? 0);
        $order = $intent['DS_ORDER'] ?? null;
        $terminal = $intent['TERMINAL'] ?? null;
        if (!is_array($snapshot) || ($snapshot['recipient_scoped_protocol'] ?? null) !== self::PROTOCOL
            || !in_array($source, ['PACK', 'GRUP'], true) || $idpag <= 0
            || !is_string($order) || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || !self::uuid($intent['UUID_INTENT'] ?? null)
            || !is_string($terminal) || preg_match('/^[0-9]{1,3}$/D', $terminal) !== 1
            || ($intent['CURRENCY'] ?? null) !== 'EUR'
            || !is_array($snapshot['operation'] ?? null)
            || !is_array($snapshot['payment'] ?? null)) {
            throw SifException::conflict('Recipient receipt lacks its reserved protocol identity');
        }
        $operation = $snapshot['operation']['uuid'] ?? null;
        if (!self::uuid($operation) || ($snapshot['payment']['idpag'] ?? null) !== $idpag) {
            throw SifException::conflict('Recipient receipt commercial identity changed');
        }
        $sourceId = $source === 'GRUP' ? (string) $idpag : (string) ($snapshot['pack']['ID_PACK'] ?? '');
        if (!is_string($intent['SOURCE_ID'] ?? null) || $sourceId === '' || $intent['SOURCE_ID'] !== $sourceId) {
            throw SifException::conflict('Recipient receipt belongs to another merchant source');
        }
        $amount = self::cents($snapshot['payment']['amount'] ?? null);
        if ($amount <= 0 || $amount !== self::cents($intent['EXPECTED_AMOUNT'] ?? null)) {
            throw SifException::conflict('Recipient receipt amount differs from frozen intent');
        }
        $scope = $snapshot['recipient_payment_scope'] ?? null;
        $receipt = $snapshot['scoped_receipt'] ?? null;
        $billing = $snapshot['confirmed_billing'] ?? null;
        $payer = $snapshot['declared_payer'] ?? null;
        $confirmed = $snapshot['billing_confirmed_at'] ?? null;
        if (!is_array($scope) || !is_array($receipt) || !is_array($billing)
            || !is_array($payer) || ($receipt['version'] ?? null) !== 1
            || !is_string($receipt['request_key'] ?? null) || $receipt['request_key'] === ''
            || strlen($receipt['request_key']) > 120
            || !is_string($receipt['scope_sha256'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/D', $receipt['scope_sha256']) !== 1
            || !is_string($confirmed)
            || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $confirmed) !== 1
            || ($payer['source'] ?? null) !== 'PAY_CHECKOUT_DECLARED'
            || !is_string($payer['name'] ?? null) || mb_strlen(trim($payer['name'])) < 2
            || !is_string($payer['document'] ?? null)) {
            throw SifException::conflict('Recipient receipt lacks exact checkout confirmation');
        }
        $expiry = $receipt['expires_at'] ?? null;
        $requestedExpiry = $receipt['requested_expires_at'] ?? null;
        $parsedExpiry = is_string($expiry)
            ? \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $expiry, new \DateTimeZone('UTC')) : false;
        if (!$parsedExpiry || $parsedExpiry->format('Y-m-d H:i:s') !== $expiry
            || ($intent['EXPIRES_AT'] ?? null) !== $expiry
            || ($requestedExpiry !== null && (!is_string($requestedExpiry) || $requestedExpiry !== $expiry))) {
            throw SifException::conflict('Recipient receipt deadline differs from its original frozen intent');
        }
        FiscalSnapshotFactory::assertCompleteRecipientBeforeRegistration(['type' => 'F1', 'billing' => $billing]);
        $identifier = FiscalRecipientIdentificationBoundary::toAeatIdentifier($billing);
        // The active scoped checkout supports the already approved domestic
        // NIF contract. Foreign issuer/recipient policy remains with UC087.
        if (!isset($identifier['NIF'])) {
            throw SifException::conflict('Recipient receipt requires supported fiscal identification');
        }
        $key = 'NIF:' . $identifier['NIF'];
        $ids = $receipt['selected_inscription_ids'] ?? null;
        if (($receipt['recipient_key'] ?? null) !== $key
            || ($scope['recipient_key'] ?? null) !== $key
            || ($scope['idpag'] ?? null) !== $idpag
            || self::cents($scope['receipt_amount'] ?? null) !== $amount
            || !is_array($ids) || !array_is_list($ids) || $ids === [] || count($ids) > 500
            || ($scope['inscription_ids'] ?? null) !== $ids) {
            throw SifException::conflict('Recipient receipt scope differs from its confirmed fiscal identity');
        }
        $set = [];
        foreach ($ids as $id) {
            if (!is_int($id) || $id <= 0 || isset($set[$id])) {
                throw SifException::conflict('Recipient receipt has duplicated or invalid enrollments');
            }
            $set[$id] = true;
        }
        $sorted = $ids;
        sort($sorted, SORT_NUMERIC);
        if ($sorted !== $ids) throw SifException::conflict('Recipient receipt enrollments must be canonically ordered');
        $family = [];
        if (!is_array($snapshot['items'] ?? null) || !array_is_list($snapshot['items'])
            || count($snapshot['items']) < ($source === 'PACK' ? 2 : 1) || count($snapshot['items']) > 500) {
            throw SifException::conflict('Recipient receipt lost its complete commercial family');
        }
        foreach ($snapshot['items'] as $item) {
            $id = is_array($item) ? ($item['inscription']['ID'] ?? null) : null;
            if ((!is_int($id) && !(is_string($id) && preg_match('/^[1-9][0-9]*$/D', $id) === 1))
                || (int) $id <= 0 || isset($family[(int) $id])) {
                throw SifException::conflict('Recipient receipt has ambiguous frozen enrollment family');
            }
            $family[(int) $id] = true;
        }
        foreach ($ids as $id) if (!isset($family[$id])) {
            throw SifException::conflict('Recipient receipt selected enrollment is outside its family');
        }
        $allocations = $receipt['allocations'] ?? null;
        if (!is_array($allocations) || !array_is_list($allocations) || count($allocations) !== count($ids)) {
            throw SifException::conflict('Recipient receipt lacks an exact per-enrollment amount');
        }
        $seen = []; $lines = []; $sum = 0;
        foreach ($allocations as $allocation) {
            $id = is_array($allocation) ? ($allocation['id_insc'] ?? null) : null;
            $line = is_array($allocation) ? ($allocation['uuid_line'] ?? null) : null;
            if (!is_int($id) || !isset($set[$id]) || isset($seen[$id])
                || !self::uuid($line) || isset($lines[$line])) {
                throw SifException::conflict('Recipient receipt allocation changed enrollment or commercial line');
            }
            $part = self::cents($allocation['amount'] ?? null);
            if ($part <= 0) throw SifException::conflict('Recipient receipt allocations must be positive');
            $sum += $part; $seen[$id] = true; $lines[$line] = true;
        }
        if ($sum !== $amount) throw SifException::conflict('Recipient receipt allocation sum differs from bank amount');
        $payerIdentity = SharedDeclaredPayerIdentityPolicy::classify($payer['document']);
        return [
            'source_type' => $source, 'idpag' => $idpag, 'ds_order' => $order,
            'uuid_operation' => $operation, 'uuid_intent' => (string) ($intent['UUID_INTENT'] ?? ''),
            'request_key' => $receipt['request_key'], 'recipient_key' => $key,
            'receipt_amount' => self::money($amount), 'selected_inscription_ids' => $ids,
            'allocations' => $allocations, 'scope_sha256' => $receipt['scope_sha256'],
            'billing' => $billing, 'payer' => $payerIdentity, 'declared_payer' => $payer,
            'billing_confirmed_at' => $confirmed, 'snapshot' => $snapshot,
            'snapshot_sha256' => (new PayloadIdempotencyValidator())->calculateHash($snapshot),
            'request_sha256' => (new PayloadIdempotencyValidator())->calculateHash([
                'source_type' => $source, 'idpag' => $idpag, 'amount' => self::money($amount),
                'terminal' => $terminal, 'billing' => $billing, 'payer' => $payer, 'scope' => $scope,
                'requested_expires_at' => $requestedExpiry,
            ]),
        ];
    }

    public static function cents(mixed $value): int
    {
        if (!is_string($value) || preg_match('/^(?:0|[1-9][0-9]{0,6})\.[0-9]{2}$/D', $value) !== 1) {
            throw SifException::validation('Recipient receipt requires exact bounded EUR cents');
        }
        [$whole, $part] = explode('.', $value, 2);
        return (int) $whole * 100 + (int) $part;
    }

    public static function money(int $cents): string
    {
        if ($cents < 0) throw SifException::conflict('Recipient receipt has negative ledger cents');
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function uuid(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $value) === 1;
    }
}
