<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-014/058: the payment confirmation recipient is the email explicitly
 * entered in PAY's billing confirmation, NOT the academic enrollment email.
 *
 * The immutable SIF Redsys intent is the only authority. A delivery must
 * never substitute mutable WEB/CORREU, the fiscal payer's bank identity, or
 * an arbitrary SMTP address when the frozen billing email is unavailable.
 */
final class CoursePaymentBillingRecipient
{
    public const RESOLUTION = 'FROZEN_PAY_BILLING_EMAIL_HASH';

    /** @return array{email:string,name:string} */
    public static function fromSnapshot(array $snapshot): array
    {
        $billing = $snapshot['confirmed_billing'] ?? null;
        if (!is_array($billing)) {
            throw SifException::validation('Course payment notice lacks frozen billing confirmation');
        }
        $rawEmail = $billing['email'] ?? null;
        $rawName = $billing['name'] ?? null;
        if (!is_string($rawEmail) || !is_string($rawName)) {
            throw SifException::validation('Invalid course billing notice recipient');
        }

        $email = strtolower(trim($rawEmail));
        $name = trim($rawName);
        if (strlen($email) < 3 || strlen($email) > 190
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || strpbrk($rawEmail, "\r\n") !== false
            || $name === '' || strlen($name) > 360
        ) {
            throw SifException::validation('Invalid course billing notice recipient');
        }

        return ['email' => $email, 'name' => $name];
    }

    /**
     * Re-resolve the same email from the original frozen SIF intent, before
     * SMTP preparation AND again after the locked delivery claim.
     *
     * Intentionally reject legacy outbox items naming academic email:
     * automatic conversion could send a fiscal invoice to the wrong party.
     *
     * @return array{email:string,name:string}
     */
    public static function resolveFromSif(
        \PDO $sif,
        array $payload,
        string $expectedHash
    ): array {
        if (($payload['recipient_resolution'] ?? null) !== self::RESOLUTION) {
            throw SifException::conflict('Course payment notice requires billing recipient reconciliation');
        }

        $order = $payload['ds_order'] ?? null;
        $idpag = $payload['idpag'] ?? null;
        $inscriptionId = $payload['inscription_id'] ?? null;
        $source = $payload['source_type'] ?? null;
        if (!is_string($order)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || !is_int($idpag) || $idpag <= 0
            || !is_int($inscriptionId) || $inscriptionId <= 0
            || !in_array($source, ['CURS', 'USOC_ALUMNE'], true)
            || preg_match('/^[a-f0-9]{64}$/iD', $expectedHash) !== 1
        ) {
            throw SifException::conflict('Course payment notice recipient identity is invalid');
        }

        $stmt = $sif->prepare(
            'SELECT IDPAG, SOURCE_TYPE, SOURCE_ID, SNAPSHOT_JSON
             FROM redsys_payment_intent WHERE DS_ORDER = ? LIMIT 2'
        );
        if (!$stmt instanceof \PDOStatement || $stmt->execute([$order]) !== true) {
            throw SifException::unavailable('Course payment recipient intent lookup unavailable');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) !== 1) {
            throw SifException::conflict('Course payment recipient intent is missing or ambiguous');
        }

        $intent = $rows[0];
        if ((string) ($intent['IDPAG'] ?? '') !== (string) $idpag
            || ($intent['SOURCE_TYPE'] ?? null) !== $source
            || (string) ($intent['SOURCE_ID'] ?? '') !== (string) $inscriptionId
        ) {
            throw SifException::conflict('Course payment recipient differs from frozen intent ownership');
        }

        try {
            $snapshot = json_decode(
                (string) ($intent['SNAPSHOT_JSON'] ?? ''),
                true,
                64,
                JSON_THROW_ON_ERROR
            );
        } catch (\JsonException) {
            throw SifException::conflict('Course payment recipient frozen intent is invalid');
        }
        if (!is_array($snapshot)
            || (string) ($snapshot['inscription']['ID'] ?? '') !== (string) $inscriptionId
            || (string) ($snapshot['payment']['idpag'] ?? '') !== (string) $idpag
        ) {
            throw SifException::conflict('Course payment recipient frozen source is inconsistent');
        }

        $recipient = self::fromSnapshot($snapshot);
        if (!hash_equals(strtolower($expectedHash), hash('sha256', $recipient['email']))) {
            throw SifException::conflict('Course payment billing recipient hash mismatch');
        }
        return $recipient;
    }
}
