<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Authenticated approval needs an explicit, live SIF case grant IN ADDITION
 * to an allowlisted role. No UC116/UC020b permission is inherited. Caller
 * owns the transaction and has already acquired the enrollment flow lock.
 */
final class LateDiscountPostpaymentCaseAccess
{
    private const ACTIONS = [
        'UC090_APPROVE_POSTPAY',
        'UC090_AUTHORIZE_PRICE',
        'UC090_ATTACH_PROOF',
        'UC090_REVIEW_PROOF',
        'UC090_AUTHORIZE_PAYER',
        'UC090_SETTLE_CREDIT',
        'UC090_SETTLE_REFUND',
        'UC090_RECONCILE_NOTIFICATION',
        'UC090_AUTHORIZE_FAMILY_FISCAL',
        'UC090_EXECUTE_FAMILY_FISCAL',
        'UC090_SETTLE_FAMILY_PAYER',
        'UC090_SETTLE_FAMILY_CREDIT',
        'UC090_SETTLE_FAMILY_REFUND',
        'UC090_NOTIFY_FAMILY_PAYER',
        'UC090_RECONCILE_FAMILY_NOTIFICATION',
    ];

    /** @param list<string> $approvalRoles Trusted, explicitly configured role names. */
    public function __construct(
        private array $approvalRoles,
        private string $action = 'UC090_APPROVE_POSTPAY'
    ) {
        if (!in_array($action, self::ACTIONS, true)) {
            throw new \InvalidArgumentException('UC090 approval action not configured.');
        }
        if ($approvalRoles === [] || !array_is_list($approvalRoles)) {
            throw new \LogicException('UC090 reviewer roles are not configured.');
        }
        foreach ($approvalRoles as $role) {
            self::role($role);
        }
    }

    /**
     * @param list<string> $authenticatedRoles HMAC-authenticated server roles.
     * @param array<string,mixed> $intake Already locked by the immutable intake reader.
     */
    public function allowed(\PDO $db, string $actor, array $authenticatedRoles, array $intake): bool
    {
        if (!$db->inTransaction()) {
            throw new \LogicException('UC090 case approval requires a SIF transaction.');
        }
        if (!is_string($actor) || preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D', $actor) !== 1
            || $authenticatedRoles === [] || !array_is_list($authenticatedRoles)) {
            throw new \DomainException('UC090 trusted reviewer identity unavailable.');
        }
        foreach ($authenticatedRoles as $role) self::role($role);
        if (array_intersect($authenticatedRoles, $this->approvalRoles) === []) {
            throw new \DomainException('UC090 reviewer role has no approval authority.');
        }
        $request = $intake['request_id'] ?? null;
        $source = $intake['source_ref'] ?? null;
        $hash = $intake['source_fingerprint'] ?? null;
        $idInsc = $intake['id_insc'] ?? null;
        $payment = $intake['uuid_payment'] ?? null;
        $type = $intake['requested_discount_type'] ?? null;
        if (!is_string($request) || !self::uuid($request, true)
            || !is_string($source) || preg_match('/^UC090\.REQUEST\.[a-f0-9]{64}$/D', $source) !== 1
            || !is_string($hash) || preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1
            || !is_int($idInsc) || $idInsc < 1 || !self::uuid($payment, false)
            || !is_int($type) || $type < 1 || $type > 99
            || ($intake['status'] ?? null) !== 'PENDING_COMMERCIAL_REVIEW') {
            throw new \DomainException('UC090 case approval source is not a frozen request.');
        }
        $caseRows = $this->rows($db,
            'SELECT REQUEST_ID,SOURCE_REF,SOURCE_HASH,ID_INSC,UUID_PAYMENT,REQUESTED_DISCOUNT_TYPE,STATUS '
            . 'FROM uc090_postpayment_request WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE', [$request]);
        if (count($caseRows) !== 1) {
            throw new \DomainException('UC090 reviewer case is unavailable or ambiguous.');
        }
        $case = $caseRows[0];
        if (($case['REQUEST_ID'] ?? null) !== $request
            || ($case['SOURCE_REF'] ?? null) !== $source
            || ($case['SOURCE_HASH'] ?? null) !== $hash
            || (string)($case['ID_INSC'] ?? '') !== (string)$idInsc
            || strtolower((string)($case['UUID_PAYMENT'] ?? '')) !== strtolower($payment)
            || (string)($case['REQUESTED_DISCOUNT_TYPE'] ?? '') !== (string)$type
            || ($case['STATUS'] ?? null) !== 'PENDING_COMMERCIAL_REVIEW') {
            throw new \DomainException('UC090 reviewer case fingerprint changed.');
        }
        // Filter expiration in MySQL UTC and lock the exact grant row. A
        // concurrent revoke must serialize with the final grant transaction.
        $grants = $this->rows($db,
            'SELECT REQUEST_ID,ACTOR_ID,ACTION_CODE,GRANTED_BY '
            . 'FROM uc090_postpayment_reviewer_grant '
            . 'WHERE REQUEST_ID=? AND ACTOR_ID=? AND ACTION_CODE=? '
            . 'AND REVOKED_AT IS NULL AND EXPIRES_AT>UTC_TIMESTAMP() '
            . 'LIMIT 2 FOR UPDATE', [$request, $actor, $this->action]);
        if (count($grants) !== 1
            || ($grants[0]['REQUEST_ID'] ?? null) !== $request
            || ($grants[0]['ACTOR_ID'] ?? null) !== $actor
            || ($grants[0]['ACTION_CODE'] ?? null) !== $this->action
            || !is_string($grants[0]['GRANTED_BY'] ?? null)
            || trim($grants[0]['GRANTED_BY']) === '') {
            throw new \DomainException('UC090 case-specific approval grant absent or revoked.');
        }
        return true;
    }

    private function rows(\PDO $db, string $sql, array $args): array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || !$stmt->execute($args)) {
            throw new \RuntimeException('UC090 reviewer authorization source unavailable.');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > 2) {
            throw new \DomainException('UC090 reviewer authorization is ambiguous.');
        }
        return $rows;
    }

    private static function role(mixed $role): void
    {
        if (!is_string($role) || preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D', $role) !== 1) {
            throw new \DomainException('UC090 malformed authenticated role.');
        }
    }

    private static function uuid(mixed $value, bool $version4): bool
    {
        return is_string($value) && preg_match($version4
            ? '/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di'
            : '/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $value) === 1;
    }
}
