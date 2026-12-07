<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/**
 * UC-090: authenticated intake of a claim AFTER a confirmed CHARGE.
 * Stores an immutable request and its real fiscal/fund references, NOT an
 * approved discount, adjusted invoice, payer entitlement or monetary action.
 * Caller owns the SIF transaction; never accept client-provided financial
 * totals, validated statuses or browser-supplied actors.
 */
final class LateDiscountPostpaymentRequestService
{
    private const MAX_LOTS = 200;

    /** @param list<string> $allowedRoles Trusted server configuration, not HTTP JSON. */
    public function __construct(private array $allowedRoles)
    {
        if ($allowedRoles === []) {
            throw new \LogicException('UC090 intake requires an explicit role allowlist.');
        }
        foreach ($allowedRoles as $role) {
            if (!is_string($role) || preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D', $role) !== 1) {
                throw new \InvalidArgumentException('UC090 invalid intake role policy.');
            }
        }
    }

    /**
     * @param array{actor_id:string,roles:list<string>} $authenticated Trusted HMAC identity.
     * @param array{request_id:string,id_insc:int,uuid_payment:string,requested_discount_type:int} $input
     * @return array<string,mixed>
     */
    public function open(\PDO $db, array $authenticated, array $input): array
    {
        $actor = $this->requireActorAndTransaction($db, $authenticated);
        $request = self::requestId($input['request_id'] ?? null);
        $enrollment = $input['id_insc'] ?? null;
        if (!is_int($enrollment) || $enrollment <= 0 || $enrollment > 999999999999) {
            throw new \InvalidArgumentException('UC090 invalid enrollment identifier.');
        }
        $payment = self::uuid($input['uuid_payment'] ?? null);
        $type = $input['requested_discount_type'] ?? null;
        if (!is_int($type) || $type < 1 || $type > 99) {
            throw new \InvalidArgumentException('UC090 invalid requested discount type.');
        }

        // Serialize with the SIF enrollment payment writers before CHARGE.
        // No WEB/SIF distributed transaction or bank ownership is inferred.
        (new EnrollmentPaymentFlowLockRepository())->lockInscription($db, $enrollment);

        $paymentRows = $this->rows($db,
            'SELECT UUID_PAYMENT,TIPUS_MOVIMENT,ESTAT,IDPAG,IMPORT,DATA_MOVIMENT '
            . 'FROM payment_transaction WHERE UUID_PAYMENT=? LIMIT 2 FOR UPDATE', [$payment]);
        if (count($paymentRows) !== 1 || self::uuid($paymentRows[0]['UUID_PAYMENT'] ?? null) !== $payment
            || ($paymentRows[0]['TIPUS_MOVIMENT'] ?? null) !== 'CHARGE'
            || ($paymentRows[0]['ESTAT'] ?? null) !== 'CONFIRMED') {
            throw new \DomainException('UC090 request needs one confirmed payment.');
        }
        $charge = $paymentRows[0];
        $gross = self::positiveMoney($charge['IMPORT'] ?? null);
        $idpag = self::positiveOrNull($charge['IDPAG'] ?? null);
        $date = $charge['DATA_MOVIMENT'] ?? null;
        if (!is_string($date) || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $date) !== 1) {
            throw new \DomainException('UC090 confirmed charge date is unavailable.');
        }

        // Require a real allocation to this enrollment, tied to an actual
        // invoice line. IDPAG alone is not proof of payment for PACK/GRUP.
        $funds = $this->rows($db,
            'SELECT m.UUID_MOVEMENT,m.UUID_PAYMENT,m.ID_INSC_DESTI,m.UUID_FACTURA,'
            . 'm.ID_FACTURA_LINIA,m.MOVEMENT_TYPE,m.IMPORT,m.CURRENCY,'
            . 'm.REVERSES_UUID_MOVEMENT,fl.SOURCE_TYPE,fl.SOURCE_ID '
            . 'FROM enrollment_fund_movement m '
            . 'LEFT JOIN factura_linia fl ON fl.ID=m.ID_FACTURA_LINIA '
            . 'AND fl.UUID_FACTURA=m.UUID_FACTURA '
            . 'WHERE m.UUID_PAYMENT=? AND m.ID_INSC_DESTI=? '
            . 'ORDER BY m.ID LIMIT 201 FOR UPDATE', [$payment, $enrollment]);
        if ($funds === [] || count($funds) > self::MAX_LOTS) {
            throw new \DomainException('UC090 payment has no bounded enrollment attribution.');
        }
        $ids = [];
        $frozenFunds = [];
        $sum = 0;
        foreach ($funds as $row) {
            $movement = self::uuid($row['UUID_MOVEMENT'] ?? null);
            if (isset($ids[$movement]) || self::uuid($row['UUID_PAYMENT'] ?? null) !== $payment
                || (string)($row['ID_INSC_DESTI'] ?? '') !== (string)$enrollment
                || ($row['MOVEMENT_TYPE'] ?? null) !== 'EXTERNAL_ALLOCATION'
                || ($row['CURRENCY'] ?? null) !== 'EUR'
                || ($row['REVERSES_UUID_MOVEMENT'] ?? null) !== null
                || ($row['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO'
                || (string)($row['SOURCE_ID'] ?? '') !== (string)$enrollment) {
                throw new \DomainException('UC090 fund attribution requires reconciliation.');
            }
            $ids[$movement] = true;
            $invoice = self::uuid($row['UUID_FACTURA'] ?? null);
            $line = self::positiveOrNull($row['ID_FACTURA_LINIA'] ?? null);
            if ($line === null) {
                throw new \DomainException('UC090 fund movement has no frozen invoice line.');
            }
            $amount = self::positiveMoney($row['IMPORT'] ?? null);
            $sum += $amount;
            if ($sum > $gross) {
                throw new \DomainException('UC090 attribution exceeds confirmed CHARGE.');
            }
            $frozenFunds[$movement] = [
                'uuid_movement' => $movement,
                'uuid_factura' => $invoice,
                'invoice_line_id' => $line,
                'amount_cents' => $amount,
            ];
        }
        ksort($frozenFunds, SORT_STRING);
        // One commercial claim per enrollment/discount type, even across N fractions.
        // UUID_PAYMENT remains the immutable historical anchor in its snapshot.
        $sourceRef = 'UC090.REQUEST.' . hash('sha256', $enrollment . '|' . $type);
        $snapshot = [
            'version' => 'UC090_POSTPAY_REQUEST_V1',
            'id_insc' => $enrollment,
            'idpag' => $idpag,
            'uuid_payment' => $payment,
            'charge_amount_cents' => $gross,
            'charge_at' => $date,
            'requested_discount_type' => $type,
            'funds' => array_values($frozenFunds),
        ];
        $json = json_encode($snapshot, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (strlen($json) > 65535) {
            throw new \DomainException('UC090 evidence snapshot is too large.');
        }
        $sourceHash = hash('sha256', $json);
        $requestHash = hash('sha256', json_encode([
            $request, $actor, $sourceRef, $sourceHash,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $existing = $this->rows($db,
            'SELECT REQUEST_ID,CREATED_BY,SOURCE_REF,SOURCE_HASH,REQUEST_HASH,SOURCE_SNAPSHOT_JSON,STATUS '
            . 'FROM uc090_postpayment_request WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE', [$request]);
        if (count($existing) > 1) {
            throw new \DomainException('UC090 duplicate business request identifier.');
        }
        if ($existing !== []) {
            $old = $existing[0];
            if (($old['CREATED_BY'] ?? null) !== $actor
                || ($old['SOURCE_REF'] ?? null) !== $sourceRef
                || ($old['SOURCE_HASH'] ?? null) !== $sourceHash
                || !is_string($old['SOURCE_SNAPSHOT_JSON'] ?? null)
                || !hash_equals($sourceHash, hash('sha256', $old['SOURCE_SNAPSHOT_JSON']))
                || ($old['REQUEST_HASH'] ?? null) !== $requestHash
                || ($old['STATUS'] ?? null) !== 'PENDING_COMMERCIAL_REVIEW') {
                throw new \DomainException('UC090 request replay is not the same immutable claim.');
            }
            return self::result($request, $sourceRef, true);
        }
        $collision = $this->rows($db,
            'SELECT REQUEST_ID FROM uc090_postpayment_request WHERE SOURCE_REF=? LIMIT 2 FOR UPDATE',
            [$sourceRef]);
        if ($collision !== []) {
            throw new \DomainException('UC090 source already has a pending request.');
        }
        $stmt = $db->prepare('INSERT INTO uc090_postpayment_request '
            . '(REQUEST_ID,SOURCE_REF,ID_INSC,IDPAG,UUID_PAYMENT,REQUESTED_DISCOUNT_TYPE,'
            . 'CREATED_BY,SOURCE_HASH,REQUEST_HASH,SOURCE_SNAPSHOT_JSON,STATUS) '
            . "VALUES (?,?,?,?,?,?,?,?,?,?,'PENDING_COMMERCIAL_REVIEW')");
        if (!$stmt instanceof \PDOStatement || !$stmt->execute([
            $request, $sourceRef, $enrollment, $idpag, $payment, $type,
            $actor, $sourceHash, $requestHash, $json,
        ]) || $stmt->rowCount() !== 1) {
            throw new \RuntimeException('UC090 request was not persisted.');
        }
        return self::result($request, $sourceRef, false);
    }

    /** Retrieve only the request created by this authenticated actor. */
    public function status(\PDO $db, array $authenticated, string $requestId): array
    {
        $actor = $this->requireActorAndTransaction($db, $authenticated);
        $request = self::requestId($requestId);
        $rows = $this->rows($db,
            'SELECT REQUEST_ID,CREATED_BY,SOURCE_REF,SOURCE_HASH,REQUEST_HASH,'
            . 'SOURCE_SNAPSHOT_JSON,STATUS FROM uc090_postpayment_request '
            . 'WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE', [$request]);
        if (count($rows) !== 1 || ($rows[0]['CREATED_BY'] ?? null) !== $actor) {
            throw new \DomainException('UC090 request is missing or not accessible.');
        }
        $row = $rows[0];
        if (!is_string($row['SOURCE_SNAPSHOT_JSON'] ?? null)
            || !is_string($row['SOURCE_HASH'] ?? null)
            || !hash_equals($row['SOURCE_HASH'], hash('sha256', $row['SOURCE_SNAPSHOT_JSON']))
            || ($row['STATUS'] ?? null) !== 'PENDING_COMMERCIAL_REVIEW'
            || !hash_equals((string)($row['REQUEST_HASH'] ?? ''), hash('sha256', json_encode([
                $request, $actor, $row['SOURCE_REF'], $row['SOURCE_HASH'],
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)))) {
            throw new \DomainException('UC090 immutable request needs review.');
        }
        return self::result($request, (string)$row['SOURCE_REF'], true);
    }

    private function requireActorAndTransaction(\PDO $db, array $auth): string
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 intake requires caller-owned SIF transaction.');
        }
        $actor = $auth['actor_id'] ?? null;
        $roles = $auth['roles'] ?? null;
        if (!is_string($actor) || strlen($actor) < 1 || strlen($actor) > 100
            || preg_match('/^[A-Za-z0-9@._:-]+$/D', $actor) !== 1
            || !is_array($roles) || array_intersect($this->allowedRoles, $roles) === []) {
            throw new \DomainException('UC090 authenticated secretary role is not allowed.');
        }
        return $actor;
    }

    private static function result(string $request, string $source, bool $reused): array
    {
        return [
            'request_id' => $request,
            'source_ref' => $source,
            'status' => 'PENDING_COMMERCIAL_REVIEW',
            'reused' => $reused,
            'commercial_approval_granted' => false,
            'fiscal_effect_authorized' => false,
            'financial_effect_authorized' => false,
        ];
    }

    private function rows(\PDO $db, string $sql, array $params): array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || !$stmt->execute($params)) {
            throw new \RuntimeException('UC090 locked intake evidence query failed.');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > 201) {
            throw new \DomainException('UC090 intake evidence is unbounded.');
        }
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new \DomainException('UC090 intake evidence contains malformed rows.');
            }
        }
        return $rows;
    }

    private static function positiveMoney(mixed $value): int
    {
        if (!is_string($value) || preg_match('/^(0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw new \DomainException('UC090 requires exact SIF decimal strings.');
        }
        $amount = DecimalAmount::cents($value);
        if ($amount < 1) {
            throw new \DomainException('UC090 zero-amount CHARGE/fund attribution.');
        }
        return $amount;
    }

    private static function positiveOrNull(mixed $value): ?int
    {
        if ($value === null) return null;
        if (!is_int($value) && !is_string($value)) {
            throw new \DomainException('UC090 invalid payment group identity.');
        }
        if (preg_match('/^[1-9][0-9]{0,14}$/D', (string)$value) !== 1) {
            throw new \DomainException('UC090 invalid positive reference.');
        }
        return (int)$value;
    }

    private static function uuid(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $value) !== 1) {
            throw new \DomainException('UC090 malformed UUID.');
        }
        return strtolower($value);
    }

    private static function requestId(mixed $value): string
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $value) !== 1) {
            throw new \InvalidArgumentException('UC090 request needs a UUIDv4.');
        }
        return strtolower($value);
    }
}
