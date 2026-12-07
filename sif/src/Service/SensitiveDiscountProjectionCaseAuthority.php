<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-020b: separately configured, revocable actor+case+ACTION_CODE permission.
 * Reuses UC-116's grant table and reader, NOT its UC116_DOC-only grant writer.
 * No UC-116 read/decision grant implicitly authorizes an INSCRIPCIO price.
 */
final class SensitiveDiscountProjectionCaseAuthority
{
    private const ACTIONS = [
        'inspect','bind-approved-amount','prepare','acknowledge','complete',
        'reconcile','reconcile-notification',
    ];
    /** @var array<string,list<string>> */
    private array $roles = [];
    /** @var array<string,string> */
    private array $grantCodes = [];

    /**
     * @param array<string,list<string>> $rolesByAction No defaults permitted.
     * @param array<string,string> $grantCodesByAction Explicit UC020B_* codes.
     */
    public function __construct(array $rolesByAction, array $grantCodesByAction,
        private ?DiscountSectionIntranetAcl $verifiedStaff = null)
    {
        $roleActions = array_keys($rolesByAction);
        $grantActions = array_keys($grantCodesByAction);
        sort($roleActions);
        sort($grantActions);
        if ($rolesByAction === [] || $grantCodesByAction === []
            || $roleActions !== $grantActions) {
            throw SifException::unavailable('UC020b projection permissions not configured.');
        }
        $seen = [];
        foreach ($rolesByAction as $action => $roles) {
            $code = $grantCodesByAction[$action] ?? null;
            if (!in_array($action, self::ACTIONS, true)
                || !is_array($roles) || !array_is_list($roles) || $roles === []
                || !is_string($code)
                || preg_match('/^UC020B_[A-Z0-9_]{2,23}$/D', $code) !== 1
                || isset($seen[$code])) {
                throw SifException::unavailable('UC020b case action/grant configuration invalid.');
            }
            $seen[$code] = true;
            $unique = [];
            foreach ($roles as $role) {
                if (!is_string($role)
                    || preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D', $role) !== 1) {
                    throw SifException::unavailable('UC020b projection role invalid.');
                }
                $unique[$role] = true;
            }
            $this->roles[$action] = array_keys($unique);
            $this->grantCodes[$action] = $code;
        }
    }

    /**
     * Check case origin, reviewed outcome, request binding and CURRENT explicit
     * role + unexpired, unrevoked grant. SIF's own phase services must repeat
     * a locked authorization/fresh-quote check before any economic mutation.
     * @param list<string> $roles Authenticated HMAC actor roles, never POST.
     */
    public function assertAllowed(
        \PDO $sif, string $actor, array $roles, string $validation,
        string $requestId, string $action
    ): void {
        if (!isset($this->roles[$action])
            || preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D', $actor) !== 1
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $validation) !== 1
            || preg_match('/^[A-Za-z0-9._:-]{8,120}$/D', $requestId) !== 1) {
            throw SifException::forbidden('UC020b projection action or case not authorized.');
        }
        $claimedRoles = [];
        foreach ($roles as $role) {
            if (!is_string($role)
                || preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D', $role) !== 1) {
                throw SifException::forbidden('UC020b authenticated roles invalid.');
            }
            $claimedRoles[$role] = true;
        }
        if (array_intersect(array_keys($claimedRoles), $this->roles[$action]) === []) {
            throw SifException::forbidden('UC020b projection actor role is not permitted.');
        }

        $owner = $this->rows($sif,
            'SELECT v.UUID_VALIDATION,v.UUID_OPERATION,v.SUBJECT_PARTY_KEY,'
            . 'v.DISCOUNT_TYPE,v.STATUS,v.RULE_SNAPSHOT_JSON,'
            . 'o.SOURCE_TYPE,o.SOURCE_ID '
            . 'FROM discount_validation v '
            . 'JOIN commercial_operation o ON o.UUID_OPERATION=v.UUID_OPERATION '
            . 'WHERE v.UUID_VALIDATION=? LIMIT 2',
            [$validation]);
        if (count($owner) !== 1 || !is_array($owner[0])) {
            throw SifException::forbidden('UC020b case owner is absent or ambiguous.');
        }
        $case = $owner[0];
        $operation = $case['UUID_OPERATION'] ?? null;
        $subject = $case['SUBJECT_PARTY_KEY'] ?? null;
        if (($case['UUID_VALIDATION'] ?? null) !== $validation
            || !is_string($operation)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $operation) !== 1
            || !is_string($subject) || $subject === '' || strlen($subject) > 100
            || ($case['SOURCE_TYPE'] ?? null) !== 'INSCRIPCIO'
            || preg_match('/^[1-9][0-9]{0,9}$/D', (string)($case['SOURCE_ID'] ?? '')) !== 1
            || (int)$case['SOURCE_ID'] > 2147483647
            || !in_array((string)($case['DISCOUNT_TYPE'] ?? ''), ['5','6','7','8'], true)
            || !in_array(($case['STATUS'] ?? null), ['APPROVED','REJECTED'], true)) {
            throw SifException::forbidden('UC020b case is not a resolved documentary enrollment.');
        }
        try {
            $rule = json_decode((string)($case['RULE_SNAPSHOT_JSON'] ?? ''), true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $rule = null;
        }
        if (!is_array($rule)
            || ($rule['kind'] ?? null) !== 'SENSITIVE_DOCUMENTARY_PENDING'
            || ($rule['discount_type'] ?? null) !== (string)$case['DISCOUNT_TYPE']
            || ($rule['price_applied'] ?? null) !== 'NO') {
            throw SifException::forbidden('UC020b case is not a trusted pending documentary origin.');
        }

        $work = $this->rows($sif,
            'SELECT UUID_VALIDATION,WORK_KIND,STATUS FROM discount_evidence_work '
            . 'WHERE REQUEST_ID=? LIMIT 2', [$requestId]);
        if (count($work) > 1 || ($work !== []
            && (($work[0]['UUID_VALIDATION'] ?? null) !== $validation
                || ($work[0]['WORK_KIND'] ?? null) !== 'PRICE_PROJECTION'))
            || (!in_array($action, ['inspect','bind-approved-amount','prepare'], true) && $work === [])) {
            throw SifException::forbidden('UC020b projection business request belongs to another case or does not exist.');
        }

        // Staff authority was independently verified against the live INTRA
        // section for this exact HMAC actor and action on this request. Case
        // origin, reviewed outcome, request binding and economic fences above
        // still apply. Non-INTRA callers retain per-case grants and locks.
        if ($this->verifiedStaff !== null) {
            if (!$this->verifiedStaff->permitsProjectionAction($actor,$action)) {
                throw SifException::forbidden('UC020b staff projection section permission denied.');
            }
            return;
        }

        // The database constraint is actor+case+action for non-staff callers.
        // The configured code must be UC020B_*, never an evidence decision grant.
        $access = new DiscountEvidenceCaseAccess(
            $sif, [$this->grantCodes[$action] => $this->roles[$action]]
        );
        if ($access->allowed(
            $actor, $validation, $operation, $subject,
            $this->grantCodes[$action], array_keys($claimedRoles)
        ) !== true) {
            throw SifException::forbidden('UC020b price action lacks an active case grant.');
        }
        if ($sif->inTransaction()) {
            // Keep the current grant stable through the writer's SIF commit.
            // The grant administrator's revocation UPDATE must wait until
            // this transaction releases its reader lock.
            $locked = $this->rows($sif,
                'SELECT UUID_VALIDATION FROM discount_evidence_access_grant '
                . 'WHERE UUID_VALIDATION=? AND ACTOR_ID=? AND ACTION_CODE=? '
                . 'AND REVOKED_AT IS NULL AND EXPIRES_AT>UTC_TIMESTAMP() '
                . 'LIMIT 2 FOR SHARE',
                [$validation, $actor, $this->grantCodes[$action]]);
            if (count($locked) !== 1
                || ($locked[0]['UUID_VALIDATION'] ?? null) !== $validation) {
                throw SifException::forbidden('UC020b grant changed before writer commit.');
            }
        }
    }

    /** @return list<array<string,mixed>> */
    private function rows(\PDO $db, string $sql, array $args): array
    {
        $query = $db->prepare($sql);
        if ($query === false || $query->execute($args) !== true) {
            throw SifException::unavailable('UC020b projection grant lookup unavailable.');
        }
        $rows = $query->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > 2) {
            throw SifException::unavailable('UC020b projection grant lookup inconsistent.');
        }
        return $rows;
    }
}
