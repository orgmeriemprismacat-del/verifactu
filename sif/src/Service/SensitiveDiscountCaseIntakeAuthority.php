<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;

/**
 * UC-020b signed internal registration of a documentary REQUEST, not a right.
 *
 * Both an explicit role and an unexpired/revocable operation+subject grant
 * must exist. Category/product requestability comes from a private, explicitly
 * configured catalog. No discount amount, proof or personal cause is accepted.
 * Registration only opens discount_validation.PENDING; no WEB/fiscal/payment IO.
 */
final class SensitiveDiscountCaseIntakeAuthority
{
    private array $roles;
    private array $rules;
    private array $statuses;
    private array $partyRoles;

    /**
     * @param array{request_roles:array,pending_states:array,beneficiary_roles:array,rules:array} $policy
     */
    public function __construct(array $policy, private SensitiveDiscountPendingEnrollmentGuard $webGuard)
    {
        $keys = array_keys($policy);
        sort($keys);
        if ($keys !== ['beneficiary_roles','pending_states','request_roles','rules']) {
            throw SifException::unavailable('UC020b intake policy is incomplete.');
        }
        $this->roles = self::names($policy['request_roles'], 63, 'UC020b request roles');
        $this->statuses = self::names($policy['pending_states'], 39, 'UC020b operation statuses');
        $this->partyRoles = self::names($policy['beneficiary_roles'], 29, 'UC020b party roles');
        $this->rules = [];
        if (!is_array($policy['rules']) || $policy['rules'] === []) {
            throw SifException::unavailable('UC020b documentary catalog has not been approved.');
        }
        foreach ($policy['rules'] as $type => $rule) {
            $type = (string)$type;
            if (!in_array($type, ['5','6','7','8'], true) || !is_array($rule)) {
                throw SifException::validation('UC020b documentary catalog category invalid.');
            }
            $fields=array_keys($rule);
            sort($fields);
            if ($fields !== ['product_codes','rule_code','rule_version']
                || !is_string($rule['rule_code'])
                || preg_match('/^[A-Z][A-Z0-9_.:-]{2,59}$/D',$rule['rule_code']) !== 1
                || !is_string($rule['rule_version'])
                || preg_match('/^[A-Za-z0-9_.:-]{1,40}$/D',$rule['rule_version']) !== 1) {
                throw SifException::validation('UC020b approved rule format is invalid.');
            }
            $products = self::names($rule['product_codes'], 79, 'UC020b rule product codes', true);
            $this->rules[$type] = [
                'rule_code'=>$rule['rule_code'],
                'rule_version'=>$rule['rule_version'],
                'product_codes'=>$products,
            ];
        }
    }

    /** @return array{uuid_validation:string,status:string,idempotency_reused:bool,commercial_applied:false,payment_enabled:false} */
    public function register(
        \PDO $sif,
        string $actor,
        array $trustedRoles,
        string $requestId,
        string $operationUuid,
        string $subjectKey,
        string $documentType
    ): array {
        if ($actor === '' || strlen($actor)>100 || $trustedRoles === []) {
            throw SifException::unauthorized('UC020b intake actor and roles are missing.');
        }
        foreach($trustedRoles as $role) {
            if(!is_string($role)||preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D',$role)!==1) {
                throw SifException::unauthorized('UC020b intake roles are not authenticated.');
            }
        }
        if (!isset($this->rules[$documentType])) {
            throw SifException::unavailable('UC020b documentary category has no approved request policy.');
        }
        if (array_intersect($trustedRoles,$this->roles)===[]) {
            throw SifException::forbidden('UC020b intake actor lacks approved operation role.');
        }
        // Registered service locks commercial_operation BEFORE the grant check.
        $service = new SensitiveDiscountCaseRegistrationService(
            new UuidGenerator(),
            array_keys($this->rules),
            $this->statuses,
            $this->partyRoles,
            function(string $actorId, array $operation, string $subject, string $type)
                use ($sif): bool {
                if (!$this->matchesProduct($operation,$type)) return false;
                // Keep the WEB InnoDB shared lock until this SIF registration
                // has committed, not merely until the initial price read.
                $this->webGuard->assertPendingHoldingLock($operation, $type);
                $query=$sif->prepare(
                    "SELECT ACTOR_ID FROM uc020b_operation_request_grant
                     WHERE UUID_OPERATION=? AND SUBJECT_PARTY_KEY=? AND ACTOR_ID=?
                       AND ACTION_CODE='REQUEST_SENSITIVE_DISCOUNT'
                       AND REVOKED_AT IS NULL AND EXPIRES_AT>UTC_TIMESTAMP()
                     LIMIT 2 FOR UPDATE"
                );
                if ($query === false || $query->execute([
                    $operation['UUID_OPERATION'],$subject,$actorId
                ]) !== true) {
                    throw SifException::unavailable('UC020b operation grant check unavailable.');
                }
                $rows=$query->fetchAll(\PDO::FETCH_ASSOC);
                return count($rows)===1 && (string)($rows[0]['ACTOR_ID']??'')===$actorId;
            },
            function(\PDO $db, array $operation, string $subject, string $type): array {
                if (!$this->matchesProduct($operation,$type)) {
                    throw SifException::unavailable('UC020b case has no approved product/request rule.');
                }
                return [
                    'configured'=>true,
                    'rule_code'=>$this->rules[$type]['rule_code'],
                    'rule_version'=>$this->rules[$type]['rule_version'],
                ];
            }
        );
        try {
            $result = $service->request(
                $sif,$actor,$requestId,$operationUuid,$subjectKey,
                $documentType,new \DateTimeImmutable('now',new \DateTimeZone('UTC'))
            );
        } catch (\Throwable $error) {
            $this->webGuard->releaseHeld(false);
            throw $error;
        }
        // SIF has committed before releasing the WEB reader. If the WEB
        // lock release is ambiguous we return a conflict, not a fake success.
        $this->webGuard->releaseHeld(true);
        return $result;
    }

    private function matchesProduct(array $operation, string $type): bool
    {
        $product = $operation['PRODUCT_CODE'] ?? null;
        return isset($this->rules[$type])
            && is_string($product)
            && (in_array($product,$this->rules[$type]['product_codes'],true)
                || in_array('TOTS',$this->rules[$type]['product_codes'],true));
    }

    /** @return list<string> */
    private static function names(mixed $names, int $limit, string $label, bool $product = false): array
    {
        if (!is_array($names) || !array_is_list($names) || $names===[]) {
            throw SifException::unavailable($label . ' must be configured explicitly.');
        }
        $out=[];
        foreach($names as $name) {
            $pattern = $product ? '/^[A-Za-z0-9_.:-]{1,79}$/D'
                : '/^[A-Z][A-Z0-9_.:-]{1,63}$/D';
            if (!is_string($name) || strlen($name)>$limit
                || preg_match($pattern,$name)!==1) {
                throw SifException::validation($label . ' contains an invalid value.');
            }
            $out[$name]=true;
        }
        return array_keys($out);
    }
}
