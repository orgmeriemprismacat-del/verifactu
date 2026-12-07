<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-116 read-only review preflight. Never returns a storage reference or bytes.
 * Caller supplies authenticated roles and a per-case authorization callback;
 * role membership ALONE never authorizes access to sensitive material.
 */
final class DiscountEvidenceReviewGate
{
    public const READ = 'READ_EVIDENCE';
    public const DECIDE = 'DECIDE_DISCOUNT';

    /** @var array<string, array<string, true>> */
    private array $grants;
    /** @var array<string, true> */
    private array $types;

    /**
     * @param array<string, list<string>> $rolesByAction Explicit trusted permissions. Empty means deny.
     * @param list<string> $documentDiscountTypes Exact server-side values (never a POST value).
     * @param \Closure(string,string,string,string,string):bool $scopeAuthorized
     * @param \Closure(string,string,int):array<string,mixed> $verifyPrivate
     */
    public function __construct(
        array $rolesByAction,
        array $documentDiscountTypes,
        private string $retentionPolicyCode,
        private \Closure $scopeAuthorized,
        private \Closure $verifyPrivate
    ) {
        if (trim($retentionPolicyCode) === '' || strlen($retentionPolicyCode) > 60
            || $documentDiscountTypes === []) {
            throw SifException::validation('UC-116 review policy is incomplete.');
        }
        $this->types = [];
        foreach ($documentDiscountTypes as $type) {
            if (!is_string($type) || trim($type) === '' || strlen($type) > 40) {
                throw SifException::validation('UC-116 discount type policy is invalid.');
            }
            $this->types[trim($type)] = true;
        }
        $this->grants = [self::READ => [], self::DECIDE => []];
        foreach ($rolesByAction as $action => $roles) {
            if (!array_key_exists($action, $this->grants) || !is_array($roles)) {
                throw SifException::validation('Unknown UC-116 review permission.');
            }
            foreach ($roles as $role) {
                if (!is_string($role) || preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D', strtoupper(trim($role))) !== 1) {
                    throw SifException::validation('Invalid UC-116 review role.');
                }
                $this->grants[$action][strtoupper(trim($role))] = true;
            }
        }
    }

    /**
     * For read UI preflight (not content delivery). READ roles and per-case
     * scope both required; the final byte endpoint must check again.
     * @param list<string> $trustedActorRoles
     * @return array{uuid_validation:string,uuid_evidence:string,content_hash:string,mime_type:string,size_bytes:int}
     */
    public function preview(
        \PDO $db,
        string $actorId,
        array $trustedActorRoles,
        string $uuidValidation,
        string $uuidOperation,
        string $subjectPartyKey
    ): array {
        return $this->check($db, self::READ, $actorId, $trustedActorRoles,
            $uuidValidation, $uuidOperation, $subjectPartyKey, false);
    }

    /**
     * Decision precondition must run INSIDE the future writer's transaction.
     * FOR UPDATE locks cannot replace a subsequent atomic decision/price gate.
     * @param list<string> $trustedActorRoles
     * @return array{uuid_validation:string,uuid_evidence:string,content_hash:string,mime_type:string,size_bytes:int}
     */
    public function assertDecidable(
        \PDO $db,
        string $actorId,
        array $trustedActorRoles,
        string $uuidValidation,
        string $uuidOperation,
        string $subjectPartyKey
    ): array {
        if (!$db->inTransaction()) {
            throw SifException::conflict('UC-116 decision requires an existing writer transaction.');
        }
        return $this->check($db, self::DECIDE, $actorId, $trustedActorRoles,
            $uuidValidation, $uuidOperation, $subjectPartyKey, true);
    }

    /** Transaction-scoped READ permission for actual byte delivery. */
    public function readForDelivery(\PDO $db, string $actor, array $roles, string $validation, string $operation, string $subject): array
    {
        if (!$db->inTransaction()) throw SifException::conflict('UC-116 delivery requires a transaction.');
        return $this->check($db, self::READ, $actor, $roles, $validation, $operation, $subject, true);
    }

    /** Also required for idempotent decision replay on an already resolved case. */
    public function assertCaseAccess(string $action, string $actorId, array $roles, string $validation, string $operation, string $subject): void
    {
        if (!isset($this->grants[$action])) throw SifException::forbidden('Unknown UC-116 action.');
        foreach ([$actorId, $validation, $operation, $subject] as $part) {
            if (trim($part) === '' || strlen($part) > 120) {
                throw SifException::validation('UC-116 review binding is invalid.');
            }
        }
        if ($this->grants[$action] === []) {
            throw SifException::forbidden('UC-116 review access is not configured.');
        }
        $granted = false;
        foreach ($roles as $role) {
            if (is_string($role) && isset($this->grants[$action][strtoupper(trim($role))])) {
                $granted = true;
                break;
            }
        }
        if (!$granted) {
            throw SifException::forbidden('UC-116 review action is forbidden.');
        }
        // The caller must resolve the actor-to-enrollment permission through
        // authenticated, authoritative backend sources. Strict true only.
        if (($this->scopeAuthorized)($actorId, $validation, $operation, $subject, $action) !== true) {
            throw SifException::forbidden('UC-116 review case permission is denied.');
        }
    }


    /** Metadata-only explicit denial preflight; never returns evidence bytes or storage names. */
    public function administrativeState(\PDO $db,string $actor,array $roles,string $validation,string $operation,string $subject,bool $locked=false):array
    {
        if($locked&&!$db->inTransaction())throw SifException::conflict('UC116 administrative review requires its writer transaction.');
        $this->assertCaseAccess(self::DECIDE,$actor,$roles,$validation,$operation,$subject);
        $suffix=$locked?' FOR UPDATE':'';
        $s=$db->prepare('SELECT * FROM discount_validation WHERE UUID_VALIDATION=?'.$suffix);
        if($s===false||$s->execute([$validation])!==true)throw SifException::unavailable('UC116 administrative case unavailable.');
        $case=$s->fetch(\PDO::FETCH_ASSOC);
        if(!is_array($case)||($case['UUID_OPERATION']??null)!==$operation||($case['SUBJECT_PARTY_KEY']??null)!==$subject
            ||!isset($this->types[(string)($case['DISCOUNT_TYPE']??'')]))
            throw SifException::conflict('UC116 administrative case changed.');
        // A confirmed decision is not an absent document. The case must no
        // longer be opened from the operational validation queue.
        if(in_array($case['STATUS']??null,['APPROVED','REJECTED'],true))
            throw SifException::conflict('UC116 case already resolved.');
        if(($case['STATUS']??null)!=='PENDING')
            throw SifException::conflict('UC116 administrative case changed.');
        $s=$db->prepare('SELECT * FROM discount_evidence WHERE UUID_VALIDATION=? LIMIT 2'.$suffix);
        if($s===false||$s->execute([$validation])!==true)throw SifException::unavailable('UC116 administrative evidence unavailable.');
        $rows=$s->fetchAll(\PDO::FETCH_ASSOC);
        if(!is_array($rows)||!in_array($s->errorCode(),['00000','02000',null,''],true))
            throw SifException::unavailable('UC116 administrative evidence unavailable.');
        if(count($rows)>1)throw SifException::conflict('UC116 multiple evidence versions require reconciliation.');
        $state='NOT_PROVIDED';
        if($rows!==[]){
            $storage=$rows[0]['STORAGE_STATUS']??null;
            $state=match($storage){'LEGACY_UNVERIFIED'=>'LEGACY_UNVERIFIED','FAILED','DELETED'=>'UNAVAILABLE','PREPARED'=>'IN_PROGRESS',default=>'UNAVAILABLE'};
            if($storage==='READY'){
                try{
                    // This also validates classification, purpose, version and actual private bytes.
                    $this->check($db,self::DECIDE,$actor,$roles,$validation,$operation,$subject,$locked);
                    $state='REVIEWABLE';
                }catch(SifException $e){
                    if(!in_array($e->getCode(),[409,503],true))throw $e;
                    $state='UNAVAILABLE';
                }
            }
        }
        return ['uuid_validation'=>$validation,'evidence_state'=>$state,
            'evidence_state_hash'=>DiscountEvidenceReviewRecord::stateDigest($rows),
            'allowed_decisions'=>$state==='REVIEWABLE'?['APPROVED','REJECTED']
                :(in_array($state,DiscountEvidenceReviewRecord::REASONS,true)?['REJECTED']:[])];
    }
    private function check(
        \PDO $db,
        string $action,
        string $actorId,
        array $roles,
        string $validation,
        string $operation,
        string $subject,
        bool $forUpdate
    ): array {
        $this->assertCaseAccess($action, $actorId, $roles, $validation, $operation, $subject);

        $lock = $forUpdate ? ' FOR UPDATE' : '';
        $owner = $this->one($db,
            'SELECT UUID_VALIDATION, UUID_OPERATION, SUBJECT_PARTY_KEY, DISCOUNT_TYPE, STATUS'
            . ' FROM discount_validation WHERE UUID_VALIDATION=?' . $lock, [$validation]);
        if ($owner === null || (string) $owner['UUID_OPERATION'] !== $operation
            || (string) $owner['SUBJECT_PARTY_KEY'] !== $subject
            || !isset($this->types[(string) $owner['DISCOUNT_TYPE']])) {
            throw SifException::conflict('UC-116 validation is not a pending matching case.');
        }
        if (in_array((string) $owner['STATUS'], ['APPROVED','REJECTED'], true)) {
            throw SifException::conflict('UC116 case already resolved.');
        }
        if ((string) $owner['STATUS'] !== 'PENDING') {
            throw SifException::conflict('UC-116 validation is not a pending matching case.');
        }

        $stmt = $db->prepare(
            'SELECT UUID_EVIDENCE, UUID_VALIDATION, EVIDENCE_TYPE, STORAGE_REF, CONTENT_HASH,'
            . ' MIME_TYPE, SIZE_BYTES, ACCESS_CLASSIFICATION, PURPOSE_CODE, RETENTION_POLICY_CODE,'
            . ' STORAGE_STATUS, STORED_AT, DELETED_AT, DELETE_AFTER FROM discount_evidence'
            . ' WHERE UUID_VALIDATION=? AND DELETED_AT IS NULL ORDER BY CREATED_AT DESC LIMIT 2' . $lock
        );
        $stmt->execute([$validation]);
        $proofs = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        // No implicit choice between revisions or an incomplete second upload.
        if (count($proofs) === 0) {
            throw SifException::conflict('UC116 evidence unavailable for review.');
        }
        if (count($proofs) > 1) {
            throw SifException::conflict('UC-116 evidence versions require reconciliation.');
        }
        $proof = $proofs[0];
        if ((string) $proof['UUID_VALIDATION'] !== $validation
            || (string) $proof['EVIDENCE_TYPE'] !== 'SOCIAL_DISCOUNT_PROOF'
            || (string) $proof['ACCESS_CLASSIFICATION'] !== 'RESTRICTED'
            || (string) $proof['PURPOSE_CODE'] !== 'DISCOUNT_VALIDATION'
            || (string) $proof['RETENTION_POLICY_CODE'] !== $this->retentionPolicyCode
            || (string) $proof['STORAGE_STATUS'] !== 'READY'
            || empty($proof['STORED_AT']) || $proof['DELETE_AFTER'] !== null
            || preg_match('/^[a-f0-9]{64}$/D', (string) $proof['CONTENT_HASH']) !== 1
            || (int) $proof['SIZE_BYTES'] < 1) {
            throw SifException::conflict('UC-116 evidence is not a valid, ready pending proof.');
        }
        $ref = (string) $proof['STORAGE_REF'];
        if (preg_match('/^discount-evidence\/[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\.bin$/D', $ref) !== 1) {
            throw SifException::conflict('UC-116 evidence has a noncanonical private reference.');
        }
        $verified = ($this->verifyPrivate)($ref, (string) $proof['CONTENT_HASH'], (int) $proof['SIZE_BYTES']);
        if (!is_array($verified)
            || ($verified['content_hash'] ?? null) !== $proof['CONTENT_HASH']
            || ($verified['size_bytes'] ?? null) !== (int) $proof['SIZE_BYTES']
            || ($verified['mime_type'] ?? null) !== $proof['MIME_TYPE']) {
            throw SifException::conflict('UC-116 private proof verification is inconsistent.');
        }
        return [
            'uuid_validation' => $validation,
            'uuid_evidence' => (string) $proof['UUID_EVIDENCE'],
            'content_hash' => (string) $proof['CONTENT_HASH'],
            'mime_type' => (string) $proof['MIME_TYPE'],
            'size_bytes' => (int) $proof['SIZE_BYTES'],
        ];
    }

    /** @return array<string,mixed>|null */
    private function one(\PDO $db, string $sql, array $params): ?array
    {
        $statement = $db->prepare($sql);
        $statement->execute($params);
        $row = $statement->fetch(\PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }
}
