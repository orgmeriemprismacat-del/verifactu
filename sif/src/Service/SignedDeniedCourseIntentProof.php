<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * One immutable signed, terminal Redsys refusal (CURS only).
 *
 * Never infers non-payment from HTTP failure, email status, order expiry,
 * absent callback or a browser return. Both first retirement and ALL later
 * checkout renewals verify the same proof and four money/queue ledgers.
 */
final class SignedDeniedCourseIntentProof
{
    public const VERIFIED_BY = 'REDSYS_SIGNED_DENIAL';
    public const REFERENCE_PREFIX = 'SIGNED_REDSYS_DENIAL:';

    /**
     * @return array{bank_hash:string,bank_reference:string}
     */
    public function verify(\PDO $db, array $intent): array
    {
        return $this->verifyForSource($db,$intent,'CURS');
    }

    /** Same signed bank and money proof, but REGAL deliberately has no IDPAG. */
    public function verifyGift(\PDO $db,array $intent): array
    {
        return $this->verifyForSource($db,$intent,'REGAL');
    }

    private function verifyForSource(\PDO $db,array $intent,string $source): array
    {
        if (!$db->inTransaction()
            || ($intent['SOURCE_TYPE'] ?? null) !== $source
            || !in_array($intent['STATUS'] ?? null, ['PENDING', 'CANCELLED'], true)
            || !is_string($intent['DS_ORDER'] ?? null)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $intent['DS_ORDER']) !== 1
            || !is_string($intent['UUID_INTENT'] ?? null)
            || !preg_match('/^[1-9][0-9]*$/D', (string) ($intent['SOURCE_ID'] ?? ''))
            || ($source === 'REGAL' ? (!array_key_exists('IDPAG',$intent) || $intent['IDPAG'] !== null) : (int) ($intent['IDPAG'] ?? 0) < 1)
            || (string) ($intent['CURRENCY'] ?? '') !== 'EUR'
        ) {
            throw SifException::conflict('Signed denial retirement requires locked source identity');
        }
        $order = $intent['DS_ORDER'];
        $bank = $this->all($db,
            "SELECT n.ID, n.DS_ORDER, n.STATUS, n.SIGNATURE_VALID, n.RESPONSE_CODE,
                    n.IMPORT, n.CURRENCY_CODE, n.TERMINAL, n.PAYLOAD_HASH
             FROM redsys_notifications n
             WHERE n.DS_ORDER = ? AND BINARY n.DS_ORDER = BINARY ?
             LIMIT 2 FOR UPDATE",
            [$order, $order]
        );
        if (count($bank) !== 1) {
            throw SifException::conflict('Signed bank denial is missing or ambiguous');
        }
        $n = $bank[0];
        $code = (string) ($n['RESPONSE_CODE'] ?? '');
        $hash = $n['PAYLOAD_HASH'] ?? null;
        if (($n['STATUS'] ?? null) !== 'ERROR'
            || (int) ($n['SIGNATURE_VALID'] ?? 0) !== 1
            || !self::isVerifiedFinalUnpaidResponseForRetry($code)
            || !is_string($hash)
            || preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1
            || (string) ($n['CURRENCY_CODE'] ?? '') !== '978'
            || (string) ($n['TERMINAL'] ?? '') !== (string) ($intent['TERMINAL'] ?? '')
            || CourseLegacyNoticePolicy::cents($n['IMPORT'] ?? null) <= 0
            || CourseLegacyNoticePolicy::cents($n['IMPORT'] ?? null)
                !== CourseLegacyNoticePolicy::cents($intent['EXPECTED_AMOUNT'] ?? null)) {
            throw SifException::conflict('Signed bank result is not a coherent terminal refusal');
        }
        // A second signed envelope, late success, review row or hash change
        // is NOT a final unpaid result. Require the sole original envelope.
        $evidence = $this->all($db,
            "SELECT e.DS_ORDER, e.PAYLOAD_HASH, e.STATUS, e.RESPONSE_CODE, e.IMPORT
             FROM redsys_signed_callback_evidence e
             WHERE e.DS_ORDER = ? AND BINARY e.DS_ORDER = BINARY ?
             LIMIT 2 FOR UPDATE",
            [$order, $order]
        );
        if (count($evidence) !== 1
            || ($evidence[0]['STATUS'] ?? null) !== 'CAPTURED'
            || (string) ($evidence[0]['PAYLOAD_HASH'] ?? '') !== $hash
            || (string) ($evidence[0]['RESPONSE_CODE'] ?? '') !== $code
            || CourseLegacyNoticePolicy::cents($evidence[0]['IMPORT'] ?? null)
                !== CourseLegacyNoticePolicy::cents($intent['EXPECTED_AMOUNT'] ?? null)) {
            throw SifException::conflict('Signed Redsys journal is incomplete or contradictory');
        }
        // These are non-optional, authoritative source reads; any error
        // aborts the whole transaction rather than authorizing another TPV.
        foreach ([
            ["SELECT 1 FROM payment_transaction WHERE DS_ORDER = ? LIMIT 1", [$order]],
            ["SELECT 1 FROM payment_external_receipt_claim WHERE RECEIPT_KEY = ? LIMIT 1",
                ['DS_ORDER|' . $order]],
            ["SELECT 1 FROM redsys_callback_queue WHERE UUID_INTENT = ? LIMIT 1",
                [(string) $intent['UUID_INTENT']]],
            ["SELECT 1 FROM course_payment_fiscal_link WHERE DS_ORDER = ? LIMIT 1", [$order]],
        ] as [$sql, $args]) {
            if ($this->all($db, $sql, $args) !== []) {
                throw SifException::conflict('Bank refusal has a money, fiscal or queued settlement');
            }
        }
        return [
            'bank_hash' => $hash,
            'bank_reference' => self::REFERENCE_PREFIX . $order,
        ];
    }

    /**
     * Verified final bank refusal eligible for re-attempting CURS in SIF DEV.
     * Keep this predicate with the bank proof verifier, not a separately
     * deployed legacy email policy: FTP releases can be temporarily skewed.
     * Classification alone NEVER authorizes a new bank order: verify()
     * still needs unique signed evidence and absence of money/queue/fiscal
     * settlement under the existing locks.
     */
    public static function isVerifiedFinalUnpaidResponseForRetry(mixed $response): bool
    {
        if (!is_string($response) || preg_match('/^[0-9]{1,4}$/D', $response) !== 1) {
            return false;
        }
        $code = (int) $response;
        if (($code >= 101 && $code <= 299) || in_array($code, [9754, 9915], true)) {
            return true;
        }
        return in_array($code, [
            9064, // Invalid card digits: not authorized
            9078, // Operation not permitted for this card
            9093, // Card does not exist
            9094, // International processor refused
            9104, // Cardholder not enabled for secure authentication
            9218, // Merchant does not accept secure operations on this entry
            9253, // Card check-digit failed
            9256, // Merchant cannot preauthorize
            9257, // Card does not allow preauthorization
            9261, // Operation stopped by Redsys restrictions
            9600, // Issuer cannot authenticate (AReq N)
            9601, // Issuer rejected authentication (AReq R)
            9651, // Required SCA could not be performed
            9653, // Authentication rejected
            9671, // TRA Lynx denial
            9672, // Authentication blocked after three attempts
            9673, // Customer cancelled the operation
            9675, // Payer rejected charge
            9676, // Processor rejected operation
            9677, // Insufficient balance
            9680, // 3DS authentication failure without fallback
            9885, // Operation rejected by anti-repeat controls
        ], true);
    }

    public static function isSignedRetirement(array $proof): bool
    {
        return ($proof['VERIFIED_BY'] ?? null) === self::VERIFIED_BY;
    }

    public function verifyRetired(\PDO $db, array $intent, array $retirement): void
    {
        if (($intent['STATUS'] ?? null) !== 'CANCELLED'
            || !self::isSignedRetirement($retirement)
            || ($retirement['BANK_REFERENCE'] ?? null)
                !== self::REFERENCE_PREFIX . (string) ($intent['DS_ORDER'] ?? '')
        ) {
            throw SifException::conflict('Signed denial retirement identity inconsistent');
        }
        $current = $this->verify($db, $intent);
        $digest = $retirement['BANK_EVIDENCE_SHA256'] ?? null;
        if (!is_string($digest)
            || !hash_equals($current['bank_hash'], $digest)
            || !hash_equals($current['bank_reference'],
                (string) $retirement['BANK_REFERENCE'])) {
            throw SifException::conflict('Signed denial proof changed after retirement');
        }
    }

    /** @return list<array<string,mixed>> */
    private function all(\PDO $db, string $sql, array $args): array
    {
        try {
            $stmt = $db->prepare($sql);
            if (!$stmt instanceof \PDOStatement || $stmt->execute($args) !== true) {
                throw SifException::unavailable('Signed refusal custody read unavailable');
            }
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows)
                || !in_array($stmt->errorCode(), [null, '00000', '02000'], true)) {
                throw SifException::unavailable('Signed refusal custody fetch unavailable');
            }
            return $rows;
        } catch (\PDOException $error) {
            throw SifException::unavailable('Signed refusal custody read unavailable');
        }
    }
}
