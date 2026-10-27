<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Reads and attests the immutable UC090 request created by Secretariat.
 * This is historical commercial intake evidence, NOT a grant or current
 * settlement proof. Caller must acquire the canonical enrollment lock FIRST,
 * own the SIF transaction and authorize the reviewer independently.
 */
final class LateDiscountPostpaymentRequestEvidenceReader
{
    /** @return array<string,mixed> */
    public function inspect(\PDO $db, string $requestId, int $idInsc, string $uuidPayment): array
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 request evidence requires a caller-owned transaction.');
        }
        $requestId = self::uuidV4($requestId);
        $uuidPayment = self::uuid($uuidPayment);
        if ($idInsc < 1) {
            throw new \InvalidArgumentException('UC090 request needs a positive enrollment identifier.');
        }
        $stmt = $db->prepare(
            'SELECT REQUEST_ID,SOURCE_REF,ID_INSC,IDPAG,UUID_PAYMENT,REQUESTED_DISCOUNT_TYPE,'
            . 'CREATED_BY,SOURCE_HASH,REQUEST_HASH,SOURCE_SNAPSHOT_JSON,STATUS '
            . 'FROM uc090_postpayment_request WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE'
        );
        if (!$stmt instanceof \PDOStatement || !$stmt->execute([$requestId])) {
            throw new \RuntimeException('UC090 locked request evidence is unavailable.');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) !== 1 || !is_array($rows[0])) {
            throw new \DomainException('UC090 request source missing or ambiguous.');
        }
        $row = $rows[0];
        $type = self::positive($row['REQUESTED_DISCOUNT_TYPE'] ?? null, 99);
        $idpag = self::nullablePositive($row['IDPAG'] ?? null);
        $sourceRef = 'UC090.REQUEST.' . hash('sha256', $idInsc . '|' . $type);
        $actor = $row['CREATED_BY'] ?? null;
        $json = $row['SOURCE_SNAPSHOT_JSON'] ?? null;
        $sourceHash = $row['SOURCE_HASH'] ?? null;
        $requestHash = $row['REQUEST_HASH'] ?? null;
        if (($row['REQUEST_ID'] ?? null) !== $requestId
            || (string)($row['ID_INSC'] ?? '') !== (string)$idInsc
            || self::uuid($row['UUID_PAYMENT'] ?? null) !== $uuidPayment
            || ($row['SOURCE_REF'] ?? null) !== $sourceRef
            || ($row['STATUS'] ?? null) !== 'PENDING_COMMERCIAL_REVIEW'
            || !is_string($actor)
            || preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D', $actor) !== 1
            || !is_string($json) || strlen($json) > 65535
            || !self::sha($sourceHash) || !self::sha($requestHash)
            || !hash_equals($sourceHash, hash('sha256', $json))) {
            throw new \DomainException('UC090 request identity, status or immutable source changed.');
        }
        $expectedRequestHash = hash('sha256', json_encode(
            [$requestId, $actor, $sourceRef, $sourceHash],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES
        ));
        if (!hash_equals($requestHash, $expectedRequestHash)) {
            throw new \DomainException('UC090 request replay hash is inconsistent.');
        }
        try {
            $snapshot = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \DomainException('UC090 frozen request JSON is unreadable.', 0, $e);
        }
        if (!is_array($snapshot)
            || array_keys($snapshot) !== [
                'version', 'id_insc', 'idpag', 'uuid_payment',
                'charge_amount_cents', 'charge_at', 'requested_discount_type', 'funds'
            ]
            || ($snapshot['version'] ?? null) !== 'UC090_POSTPAY_REQUEST_V1'
            || ($snapshot['id_insc'] ?? null) !== $idInsc
            || ($snapshot['idpag'] ?? null) !== $idpag
            || ($snapshot['uuid_payment'] ?? null) !== $uuidPayment
            || ($snapshot['requested_discount_type'] ?? null) !== $type
            || !is_int($snapshot['charge_amount_cents'] ?? null)
            || $snapshot['charge_amount_cents'] < 1
            || !is_string($snapshot['charge_at'] ?? null)
            || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $snapshot['charge_at']) !== 1
            || !is_array($snapshot['funds'] ?? null)
            || count($snapshot['funds']) < 1 || count($snapshot['funds']) > 200
            || !array_is_list($snapshot['funds'])) {
            throw new \DomainException('UC090 commercial request snapshot has malformed fields.');
        }
        $sum = 0;
        $previous = null;
        foreach ($snapshot['funds'] as $lot) {
            if (!is_array($lot) || array_keys($lot) !== [
                'uuid_movement', 'uuid_factura', 'invoice_line_id', 'amount_cents'
            ]) {
                throw new \DomainException('UC090 request frozen lot is malformed.');
            }
            $movement = self::uuid($lot['uuid_movement'] ?? null);
            self::uuid($lot['uuid_factura'] ?? null);
            if ($previous !== null && strcmp($previous, $movement) >= 0) {
                throw new \DomainException('UC090 request contains unordered or duplicate lots.');
            }
            $previous = $movement;
            if (!is_int($lot['invoice_line_id'] ?? null) || $lot['invoice_line_id'] < 1
                || !is_int($lot['amount_cents'] ?? null) || $lot['amount_cents'] < 1) {
                throw new \DomainException('UC090 request lot has invalid amount or fiscal line.');
            }
            $sum += $lot['amount_cents'];
            if ($sum > $snapshot['charge_amount_cents']) {
                throw new \DomainException('UC090 request funds exceed the frozen confirmed charge.');
            }
        }
        return [
            'status' => 'PENDING_COMMERCIAL_REVIEW',
            'request_id' => $requestId,
            'source_ref' => $sourceRef,
            'created_by' => $actor,
            'id_insc' => $idInsc,
            'idpag' => $idpag,
            'uuid_payment' => $uuidPayment,
            'requested_discount_type' => $type,
            'source_fingerprint' => $sourceHash,
            'request_fingerprint' => $requestHash,
            'frozen_payment_cents' => $snapshot['charge_amount_cents'],
            'frozen_fund_cents' => $sum,
            'snapshot' => $snapshot,
            'commercial_approval_granted' => false,
            'eligibility_verified' => false,
            'retroactivity_verified' => false,
            'fiscal_effect_authorized' => false,
            'financial_effect_authorized' => false,
        ];
    }

    private static function positive(mixed $value, int $max): int
    {
        $s = is_int($value) ? (string)$value : $value;
        if (!is_string($s) || preg_match('/^[1-9][0-9]{0,14}$/D', $s) !== 1
            || strlen($s) > strlen((string)$max)
            || (strlen($s) === strlen((string)$max) && strcmp($s, (string)$max) > 0)) {
            throw new \DomainException('UC090 invalid frozen positive identifier.');
        }
        return (int)$s;
    }

    private static function nullablePositive(mixed $value): ?int
    {
        return $value === null ? null : self::positive($value, PHP_INT_MAX);
    }

    private static function uuid(mixed $value): string
    {
        if (!is_string($value)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $value) !== 1) {
            throw new \DomainException('UC090 invalid frozen payment or movement UUID.');
        }
        return strtolower($value);
    }

    private static function uuidV4(string $value): string
    {
        if (preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $value) !== 1) {
            throw new \InvalidArgumentException('UC090 invalid request UUIDv4.');
        }
        return strtolower($value);
    }

    private static function sha(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/D', $value) === 1;
    }
}
