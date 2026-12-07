<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * F-01: validate an immutable, SIF-frozen per-enrolment fiscal-recipient scope.
 *
 * This is an authorization boundary, not a browser-side receiver selector and
 * not a payment executor. It must run with the signed intent and the commercial
 * parties locked by the caller. No per-item recipient may be guessed from the
 * enrolment holder, PAY payer, operational group responsible or legacy billing.
 */
final class PackMultiRecipientFrozenRecipientGuard
{
    /**
     * @param array<string,mixed> $snapshot Locked redsys_payment_intent.SNAPSHOT_JSON
     * @param array<string,array{id_insc:int,recipient_key:string}> $commercial
     *   Complete SIF-locked operation lines keyed by UUID_LINE.
     */
    public static function assertMatches(array $snapshot, array $commercial, int $idpag): void
    {
        $sharedScope = $snapshot['confirmed_pack_scope'] ?? null;
        $recipientScope = $snapshot['confirmed_pack_recipients'] ?? null;
        $confirmedAt = $snapshot['billing_confirmed_at'] ?? null;
        if ($idpag <= 0 || !is_array($sharedScope) || !is_array($recipientScope)
            || !is_string($confirmedAt)
            || !self::validUtcConfirmationTime($confirmedAt)
            || self::positiveCanonicalId($sharedScope['idpag'] ?? null) !== $idpag
            || self::positiveCanonicalId($recipientScope['idpag'] ?? null) !== $idpag
            || self::positiveCanonicalId($sharedScope['pack_id'] ?? null) === null
            || self::positiveCanonicalId($recipientScope['pack_id'] ?? null) === null
            || ($recipientScope['pack_id'] ?? null) !== $sharedScope['pack_id']
            || ($recipientScope['snapshot_sha256'] ?? null) !== ($sharedScope['snapshot_sha256'] ?? null)
            || !is_string($sharedScope['snapshot_sha256'] ?? null)
            || preg_match('/^[0-9a-f]{64}$/D', $sharedScope['snapshot_sha256']) !== 1
            || !is_array($sharedScope['inscription_ids'] ?? null)
            || !is_array($recipientScope['recipients'] ?? null)) {
            throw SifException::conflict('PACK multi-recipient settlement requires the complete SIF-frozen PAY fiscal consent');
        }

        $expected = [];
        foreach ($commercial as $line) {
            if (!is_array($line) || !is_int($line['id_insc'] ?? null)
                || $line['id_insc'] <= 0 || !is_string($line['recipient_key'] ?? null)
                || !preg_match('/^NIF:[A-Z0-9]{9}$/D', $line['recipient_key'])
                || isset($expected[$line['id_insc']])) {
                throw SifException::conflict('PACK locked fiscal line has duplicated or invalid recipient ownership');
            }
            $expected[$line['id_insc']] = $line['recipient_key'];
        }
        if (count($expected) < 2 || count($expected) > 500) {
            throw SifException::conflict('PACK multi-recipient requires a bounded complete enrolment family');
        }
        $ids = array_keys($expected);
        sort($ids, SORT_NUMERIC);
        if ($sharedScope['inscription_ids'] !== $ids) {
            throw SifException::conflict('PACK confirmed commercial enrolments differ from locked fiscal coverage');
        }

        $confirmed = [];
        $lastId = 0;
        foreach ($recipientScope['recipients'] as $row) {
            if (!is_array($row) || !is_int($row['id_insc'] ?? null)
                || $row['id_insc'] <= $lastId
                || !is_string($row['recipient_key'] ?? null)
                || !preg_match('/^NIF:[A-Z0-9]{9}$/D', $row['recipient_key'])) {
                throw SifException::conflict('PACK recipient consent contains invalid or unordered enrolment recipients');
            }
            $id = $row['id_insc'];
            if (!isset($expected[$id]) || $expected[$id] !== $row['recipient_key']) {
                throw SifException::conflict('PACK confirmed fiscal recipient does not match immutable SIF line ownership');
            }
            // An explicit recipient is required for every line, even if its
            // amount is not included in the current partial receipt.
            $confirmed[$id] = $row['recipient_key'];
            $lastId = $id;
        }
        if ($confirmed !== $expected && self::sorted($confirmed) !== self::sorted($expected)) {
            throw SifException::conflict('PACK fiscal consent does not cover every commercial enrolment');
        }
        if (count(array_unique($expected)) < 2) {
            throw SifException::conflict('One fiscal recipient must use the existing single-recipient PACK route');
        }
    }

    /**
     * Bind the complete frozen fiscal scope to the two actual locked SIF
     * identities, not merely to another user-provided consent map.
     *
     * A valid confirmed_pack_scope and recipients map with PACK=21 must not
     * settle an operation/intent belonging to PACK=22 under the same IDPAG.
     * Caller holds locks on the intent and commercial operation.
     */
    public static function assertOriginMatches(
        array $snapshot,
        int $idpag,
        string $operationSourceId,
        string $intentSourceId
    ): void {
        if ($idpag <= 0
            || preg_match('/^IDPAG:([1-9][0-9]*)\\|PACK:([1-9][0-9]*)$/D',
                $operationSourceId, $matches) !== 1
            || $matches[1] !== (string) $idpag
            || $matches[2] !== $intentSourceId) {
            throw SifException::conflict(
                'PACK frozen fiscal scope does not match locked operation identity'
            );
        }
        $packId = self::positiveCanonicalId($snapshot['pack']['ID_PACK'] ?? null);
        $shared = self::positiveCanonicalId(
            $snapshot['confirmed_pack_scope']['pack_id'] ?? null
        );
        $recipient = self::positiveCanonicalId(
            $snapshot['confirmed_pack_recipients']['pack_id'] ?? null
        );
        if ($packId === null || $shared === null || $recipient === null
            || (string) $packId !== $matches[2]
            || $packId !== $shared || $packId !== $recipient) {
            throw SifException::conflict(
                'PACK immutable fiscal consent differs from locked PACK ID'
            );
        }
    }

    /**
     * Validate calendar values without imposing a settlement-time TTL:
     * legitimately delayed/replayed consent can be years old.
     */
    private static function validUtcConfirmationTime(string $raw): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $raw) !== 1) {
            return false;
        }
        $date = \DateTimeImmutable::createFromFormat(
            '!Y-m-d\TH:i:s\Z', $raw, new \DateTimeZone('UTC')
        );
        return $date instanceof \DateTimeImmutable
            && $date->format('Y-m-d\TH:i:s\Z') === $raw;
    }

    /**
     * SIF snapshots may encode canonical integer ids as JSON numbers or text.
     * Never treat "940junk", floats, arrays, booleans or overflowing decimals
     * as the same immutable IDPAG or PACK identity.
     */
    private static function positiveCanonicalId(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (!is_string($value) || preg_match('/^[1-9][0-9]*$/D', $value) !== 1
            || (string) (int) $value !== $value) {
            return null;
        }
        return (int) $value;
    }

    private static function sorted(array $pairs): array
    {
        ksort($pairs, SORT_NUMERIC);
        return $pairs;
    }
}
