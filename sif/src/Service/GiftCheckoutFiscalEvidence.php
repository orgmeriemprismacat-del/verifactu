<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Link a new REGAL intent to the existing authenticated PAY request.
 * This is provenance only, NOT UC069 operator confirmation or authority to
 * send an invoice. No mail, billing writes, or historic snapshot backfill.
 */
final class GiftCheckoutFiscalEvidence
{
    public const POLICY = 'REGAL_PAY_CHECKOUT_HMAC_V1';

    public static function capture(\PDO $db, array $request, array $snapshot): array
    {
        $actor = $request['actor'] ?? null;
        $path = $request['path'] ?? null;
        $raw = $request['raw_body'] ?? null;
        if (!is_array($actor) || ($actor['source_channel'] ?? null) !== 'INTERNAL_API'
            || !is_array($actor['roles'] ?? null) || !in_array('PAYMENT_CHANNEL', $actor['roles'], true)
            || !is_string($actor['actor_id'] ?? null) || trim($actor['actor_id']) === ''
            || !is_string($path) || $path !== (getenv('SIF_INTERNAL_REDSYS_GIFT_INTENT_SIGNED_PATH') ?: '/api/redsys/gift-intent.php')
            || !is_string($raw)) {
            throw SifException::conflict('REGAL authenticated checkout provenance unavailable');
        }
        try {
            $input = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('REGAL authenticated checkout payload invalid');
        }
        if (!is_array($input) || (string) ($input['gift_id'] ?? '') !== (string) ($snapshot['gift']['ID'] ?? '')) {
            throw SifException::conflict('REGAL authenticated checkout identity mismatch');
        }
        if (isset($snapshot['gift_first_charge']) && (!isset($input['charge_amount'])
            || ManualLinkedSettlementPolicy::cents($input['charge_amount'])!==ManualLinkedSettlementPolicy::cents($snapshot['gift_first_charge']))) {
            throw SifException::conflict('REGAL signed installment amount differs');
        }
        $normalized = GiftBillingConfirmationPolicy::normalize($input['billing_confirmation'] ?? null, $snapshot);
        GiftBillingConfirmationPolicy::assertSameFrozen($snapshot, $normalized);
        if (($snapshot['billing_confirmed_at'] ?? null) !== $normalized['confirmed_at']) {
            throw SifException::conflict('REGAL checkout confirmation timestamp mismatch');
        }
        $evidence = [
            'policy' => self::POLICY,
            'hmac_request_uuid' => $actor['request_id'] ?? null,
            'signed_path' => $path,
            'body_sha256' => hash('sha256', $raw),
            'actor_sha256' => hash('sha256', $actor['actor_id']),
            'confirmation_sha256' => self::confirmationHash($snapshot),
        ];
        self::assertLinked($db, $snapshot, $evidence);
        return $evidence;
    }

    /** Recheck a frozen link without trusting current WEB fiscal data. */
    public static function assertLinked(\PDO $db, array $snapshot, array $evidence): void
    {
        self::assertSnapshot($snapshot, $evidence);
        if ($db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
            throw SifException::unavailable('REGAL checkout journal read unavailable');
        }
        $stmt = $db->prepare('SELECT ACTOR_ID, ACTOR_ROLES, HTTP_METHOD, REQUEST_PATH, BODY_HASH
            FROM internal_api_request WHERE REQUEST_ID = ? LIMIT 2');
        if (!$stmt || !$stmt->execute([$evidence['hmac_request_uuid']])) {
            throw SifException::unavailable('REGAL checkout journal read unavailable');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $row = $rows[0] ?? null;
        if ($stmt->errorCode() !== '00000' || count($rows) !== 1 || !is_array($row)
            || ($row['HTTP_METHOD'] ?? null) !== 'POST'
            || ($row['REQUEST_PATH'] ?? null) !== $evidence['signed_path']
            || !in_array('PAYMENT_CHANNEL', explode(',', (string) ($row['ACTOR_ROLES'] ?? '')), true)
            || !hash_equals($evidence['body_sha256'], (string) ($row['BODY_HASH'] ?? ''))
            || !hash_equals($evidence['actor_sha256'], hash('sha256', (string) ($row['ACTOR_ID'] ?? '')))) {
            throw SifException::conflict('REGAL checkout journal identity mismatch');
        }
    }

    public static function assertSnapshot(array $snapshot, array $evidence): void
    {
        $keys = array_keys($evidence);
        sort($keys);
        if ($keys !== ['actor_sha256','body_sha256','confirmation_sha256','hmac_request_uuid','policy','signed_path']
            || ($evidence['policy'] ?? null) !== self::POLICY
            || !is_string($evidence['hmac_request_uuid'] ?? null)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $evidence['hmac_request_uuid']) !== 1
            || !is_string($evidence['signed_path'] ?? null) || !str_starts_with($evidence['signed_path'], '/')
            || !is_string($evidence['actor_sha256'] ?? null) || preg_match('/^[a-f0-9]{64}$/D', $evidence['actor_sha256']) !== 1
            || !is_string($evidence['body_sha256'] ?? null) || preg_match('/^[a-f0-9]{64}$/D', $evidence['body_sha256']) !== 1
            || !is_string($evidence['confirmation_sha256'] ?? null)
            || !hash_equals(self::confirmationHash($snapshot), $evidence['confirmation_sha256'])) {
            throw SifException::conflict('REGAL frozen checkout provenance mismatch');
        }
    }

    public static function confirmationHash(array $snapshot): string
    {
        foreach (['confirmed_billing', 'declared_payer', 'confirmed_gift_scope'] as $field) {
            if (!is_array($snapshot[$field] ?? null) || $snapshot[$field] === []) {
                throw SifException::conflict('REGAL frozen checkout confirmation missing');
            }
        }
        $time = $snapshot['billing_confirmed_at'] ?? null;
        if (!is_string($time) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $time) !== 1) {
            throw SifException::conflict('REGAL frozen checkout time missing');
        }
        return (new PayloadIdempotencyValidator())->calculateHash([
            'confirmed_billing' => $snapshot['confirmed_billing'],
            'declared_payer' => $snapshot['declared_payer'],
            'confirmed_gift_scope' => $snapshot['confirmed_gift_scope'],
            'billing_confirmed_at' => $time,
        ] + (isset($snapshot['gift_first_charge']) ? ['gift_first_charge'=>$snapshot['gift_first_charge']] : []));
    }
}

