<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-014: a signed, terminal non-authorisation is NOT a payment.
 *
 * Only the canonical callback ingress can create CAPTURED signed evidence.
 * This guard must run inside the enrollment-locked SIF transaction while the
 * Redsys DS_ORDER advisory lock is held. Missing/contradictory custody fails
 * closed; browser KO, HTTP failure and simple expiry never qualify.
 */
final class RedsysCourseSignedDenialEvidence
{
    public const RETIRED_BY = 'sif:uc014:signed-ko-v1';

    public static function reference(string $dsOrder): string
    {
        return 'REDSYS_SIGNED_KO:' . $dsOrder;
    }

    /** @return string Original signed MerchantParameters SHA-256. */
    public function verify(\PDO $db, array $intent, ?string $expectedDigest = null): string
    {
        if (!$db->inTransaction()) {
            throw SifException::conflict('Signed denial verification requires a locked transaction');
        }
        $order = $intent['DS_ORDER'] ?? null;
        $uuid = $intent['UUID_INTENT'] ?? null;
        if (!is_string($order)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || !is_string($uuid) || $uuid === '') {
            throw SifException::conflict('Signed denial bank identity is invalid');
        }

        $evidence = $this->rows($db,
            'SELECT PAYLOAD_HASH, IMPORT, RESPONSE_CODE, SIGNATURE_VERSION, SIGNED_PAYLOAD_JSON, STATUS
             FROM redsys_signed_callback_evidence
             WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ? LIMIT 3 FOR UPDATE',
            [$order, $order]);
        $notifications = $this->rows($db,
            'SELECT * FROM redsys_notifications
             WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ? LIMIT 2 FOR UPDATE',
            [$order, $order]);
        if (count($evidence) !== 1 || count($notifications) !== 1) {
            throw SifException::conflict('Signed course denial custody is missing or ambiguous');
        }
        $digest = self::verifyRows($intent, $notifications[0], $evidence[0]);
        if ($expectedDigest !== null && !hash_equals($expectedDigest, $digest)) {
            throw SifException::conflict('Signed course denial retirement proof changed');
        }

        foreach ([
            ['SELECT 1 FROM payment_transaction WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ? LIMIT 1 FOR UPDATE', [$order, $order]],
            ['SELECT 1 FROM payment_external_receipt_claim WHERE RECEIPT_KEY = ? LIMIT 1 FOR UPDATE', ['DS_ORDER|' . $order]],
            ['SELECT 1 FROM redsys_callback_queue WHERE UUID_INTENT = ? LIMIT 1 FOR UPDATE', [$uuid]],
        ] as [$sql, $parameters]) {
            if ($this->rows($db, $sql, $parameters) !== []) {
                throw SifException::conflict('Signed denial has a payment, receipt claim or queued callback');
            }
        }
        return $digest;
    }

    /**
     * Deterministic validation for fixtures and persisted rows. Does not
     * authenticate a browser payload: records must come from SIF custody.
     */
    public static function verifyRows(array $intent, array $notification, array $evidence): string
    {
        $order = $intent['DS_ORDER'] ?? null;
        $amount = $intent['EXPECTED_AMOUNT'] ?? null;
        $response = $notification['RESPONSE_CODE'] ?? null;
        $digest = $evidence['PAYLOAD_HASH'] ?? null;
        $signed = json_decode((string) ($evidence['SIGNED_PAYLOAD_JSON'] ?? ''), true);
        if (!is_string($order) || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || !in_array($intent['SOURCE_TYPE'] ?? null, ['CURS'], true)
            || !in_array($intent['STATUS'] ?? null, ['PENDING', 'CANCELLED'], true)
            || !is_string($intent['SOURCE_ID'] ?? null)
            || preg_match('/^[1-9][0-9]*$/D', $intent['SOURCE_ID']) !== 1
            || (int) ($intent['IDPAG'] ?? 0) <= 0
            || ($intent['CURRENCY'] ?? null) !== 'EUR'
            || !is_string($intent['TERMINAL'] ?? null)
            || preg_match('/^[0-9]{1,3}$/D', $intent['TERMINAL']) !== 1
            || !is_string($amount)
            || preg_match('/^(?:0|[1-9][0-9]{0,9})\.[0-9]{2}$/D', $amount) !== 1
            || $amount === '0.00'
            || !is_string($response)
            || preg_match('/^[0-9]{1,4}$/D', $response) !== 1
            // Not every nonzero bank response is terminal. 300, 400,
            // 481 and 900 are completed non-payment operations; 8210/8220,
            // 9997/9998/9999 can be in flight. Restrict automatic renewal
            // to explicitly identified final payment refusals only.
            || !self::isFinalPaymentRefusal((int) $response)
            || ($notification['STATUS'] ?? null) !== 'ERROR'
            || !in_array($notification['SIGNATURE_VALID'] ?? null, [1, '1', true], true)
            || (string) ($notification['IDPAG'] ?? '') !== (string) $intent['IDPAG']
            || ($notification['DS_ORDER'] ?? null) !== $order
            || ($notification['IMPORT'] ?? null) !== $amount
            || (string) ($notification['CURRENCY_CODE'] ?? '') !== '978'
            || (string) ($notification['TERMINAL'] ?? '') !== $intent['TERMINAL']
            || ($evidence['STATUS'] ?? null) !== 'CAPTURED'
            || !is_string($digest) || preg_match('/^[a-f0-9]{64}$/D', $digest) !== 1
            || !is_string($notification['PAYLOAD_HASH'] ?? null)
            || !hash_equals($digest, $notification['PAYLOAD_HASH'])
            || ($evidence['IMPORT'] ?? null) !== $amount
            || ($evidence['RESPONSE_CODE'] ?? null) !== $response
            || ($evidence['SIGNATURE_VERSION'] ?? null) !== ($notification['SIGNATURE_VERSION'] ?? null)
            || !in_array($evidence['SIGNATURE_VERSION'] ?? null, ['HMAC_SHA256_V1', 'HMAC_SHA512_V2'], true)
            || !is_array($signed)
            || ($signed['schema'] ?? null) !== 'REDSYS_SIGNED_CALLBACK/1'
            || ($signed['ds_order'] ?? null) !== $order
            || ($signed['amount'] ?? null) !== $amount
            || ($signed['response_code'] ?? null) !== $response
            || ($signed['currency'] ?? null) !== 'EUR'
            || ($signed['terminal'] ?? null) !== $intent['TERMINAL']
            || !is_string($signed['merchant_code'] ?? null) || $signed['merchant_code'] === ''
            || ($signed['signature_version'] ?? null) !== $evidence['SIGNATURE_VERSION']
            || !is_string($signed['merchant_parameters'] ?? null) || $signed['merchant_parameters'] === ''
            || !is_string($signed['received_signature'] ?? null) || $signed['received_signature'] === ''
            || ($signed['signed_parameters_sha256'] ?? null) !== $digest
            || !hash_equals($digest, hash('sha256', $signed['merchant_parameters']))
        ) {
            throw SifException::conflict('Redsys signed course denial is not a coherent final non-payment');
        }
        return $digest;
    }

    private static function isFinalPaymentRefusal(int $code): bool
    {
        // Redsys's published Ds_Response table explicitly describes
        // 0101–0290 as card/issuer declines. 9754 is the V2 authentication
        // refusal in this checkout, 9915 a holder-cancelled payment.
        // Unlisted technical and intermediate 3DS results remain blocked.
        return ($code >= 101 && $code <= 299)
            || in_array($code, [9754, 9915], true);
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(\PDO $db, string $sql, array $parameters): array
    {
        try {
            $stmt = $db->prepare($sql);
            if ($stmt === false || $stmt->execute($parameters) !== true) {
                throw SifException::unavailable('Signed denial bank custody query failed');
            }
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows) || !in_array($stmt->errorCode(), ['00000', '02000'], true)) {
                throw SifException::unavailable('Signed denial bank custody query failed');
            }
            return $rows;
        } catch (\PDOException $exception) {
            throw SifException::unavailable('Signed denial bank custody query failed');
        }
    }
}
