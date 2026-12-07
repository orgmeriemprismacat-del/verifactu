<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Exception\SifException;
/** Explicit, time-limited, per-actor sensitive-evidence grants. No auto roles. */
final class DiscountEvidenceGrantAdminService
{
    /** @return array{allowed:bool,already_granted:bool,applied:bool,revoked:bool} */
    public function change(\PDO $db,array $rolesByAction,string $admin,string $validation,
        string $actor,string $role,string $action,int $hours,bool $apply,bool $revoke=false):array
    {
        if($db->inTransaction())throw new \LogicException('UC116 grant change owns its transaction.');
        $priceAction=preg_match('/^UC020B_[A-Z0-9_]{2,23}$/D',$action)===1&&isset($rolesByAction[$action]);
        if((!in_array($action,['READ_EVIDENCE','DECIDE_DISCOUNT','PURGE_EVIDENCE'],true)&&!$priceAction)
            ||!preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D',$actor)
            ||!preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D',$admin)
            ||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$validation)
            ||$hours<1||$hours>24*30
            ||!in_array($role,(array)($rolesByAction[$action]??[]),true)){
            throw SifException::validation('UC116 grant request or configured role is invalid.');
        }
        $db->beginTransaction();
        try {
            $s=$db->prepare('SELECT v.STATUS,v.DISCOUNT_TYPE,v.RULE_SNAPSHOT_JSON,o.SOURCE_TYPE,o.SOURCE_ID '
                .'FROM discount_validation v JOIN commercial_operation o ON o.UUID_OPERATION=v.UUID_OPERATION '
                .'WHERE v.UUID_VALIDATION=? FOR UPDATE');
            $s->execute([$validation]);$rows=$s->fetchAll(\PDO::FETCH_ASSOC);
            // The same grant owner may authorize ONLY reading a novice
            // qualification. No documentary decision/purge/price capability
            // is inherited by the novice review or by the section's WRITE ACL.
            $novice=count($rows)===1 && ($rows[0]['DISCOUNT_TYPE']??null)==='NOVICE_TEACHER';
            if($novice && ($action!=='READ_EVIDENCE' || ($rows[0]['SOURCE_TYPE']??null)!=='CURS'
                || !ctype_digit((string)($rows[0]['SOURCE_ID']??''))
                || !in_array($rows[0]['STATUS']??null,['PENDING','VALIDATED','REJECTED'],true))) {
                throw SifException::conflict('Novice grants authorize private qualification reading only.');
            }
            if(!$novice && (count($rows)!==1
                ||($revoke ? !in_array((string)$rows[0]['STATUS'],['PENDING','APPROVED','REJECTED'],true) : ($action==='PURGE_EVIDENCE'||$priceAction
                    ? !in_array((string)$rows[0]['STATUS'],$priceAction?['PENDING','APPROVED','REJECTED']:['APPROVED','REJECTED'],true)
                    : (string)$rows[0]['STATUS']!=='PENDING'))
                ||!in_array((string)$rows[0]['DISCOUNT_TYPE'],['5','6','7','8'],true)
                ||!in_array($rows[0]['SOURCE_TYPE'],['UC116_DOC','INSCRIPCIO'],true)
                ||!ctype_digit((string)$rows[0]['SOURCE_ID'])))
                throw SifException::conflict('UC116 grant requires an unresolved documentary source.');
            if($rows[0]['SOURCE_TYPE']==='INSCRIPCIO'){
                $rule=json_decode((string)($rows[0]['RULE_SNAPSHOT_JSON']??''),true);
                if(!is_array($rule)||($rule['kind']??null)!=='SENSITIVE_DOCUMENTARY_PENDING'
                    ||($rule['discount_type']??null)!==(string)$rows[0]['DISCOUNT_TYPE']){
                    throw SifException::conflict('UC020b grant origin is not a documentary case.');
                }
            }elseif($priceAction){
                throw SifException::conflict('UC020b price grant cannot target another source.');
            }
            // Revocation never depends on retaining the document. A price
            // action may also recover after mandatory erasure: its services
            // independently verify REVIEW and the completed erasure journal.
            if(!$revoke && !$priceAction && $action!=='DECIDE_DISCOUNT'){
                $s=$db->prepare("SELECT UUID_EVIDENCE FROM discount_evidence WHERE UUID_VALIDATION=? "
                    ."AND STORAGE_STATUS='READY' AND DELETED_AT IS NULL LIMIT 2 FOR UPDATE");
                $s->execute([$validation]);$evidence=$s->fetchAll(\PDO::FETCH_ASSOC);
                if(count($evidence)!==1)throw SifException::conflict('UC116 grant requires one ready private evidence.');
            }
            $s=$db->prepare('SELECT ACTOR_ID,REVOKED_AT,EXPIRES_AT,GRANTED_BY '
                .'FROM discount_evidence_access_grant WHERE UUID_VALIDATION=? AND ACTOR_ID=? AND ACTION_CODE=? FOR UPDATE');
            $s->execute([$validation,$actor,$action]);$existing=$s->fetchAll(\PDO::FETCH_ASSOC);
            if(count($existing)>1)throw SifException::conflict('UC116 duplicate case grant.');
            if($revoke){
                if($existing===[]||$existing[0]['REVOKED_AT']!==null){
                    $db->commit();return ['allowed'=>false,'already_granted'=>false,'applied'=>false,'revoked'=>false];
                }
                if($apply){
                    $s=$db->prepare('UPDATE discount_evidence_access_grant SET REVOKED_AT=UTC_TIMESTAMP() '
                        .'WHERE UUID_VALIDATION=? AND ACTOR_ID=? AND ACTION_CODE=? AND REVOKED_AT IS NULL');
                    $s->execute([$validation,$actor,$action]);
                    if($s->rowCount()!==1)throw SifException::conflict('UC116 grant revocation raced.');
                }
                $db->commit();return ['allowed'=>true,'already_granted'=>true,'applied'=>$apply,'revoked'=>$apply];
            }
            if($existing!==[]){
                $expiry=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',(string)$existing[0]['EXPIRES_AT'],new \DateTimeZone('UTC'));
                if($existing[0]['REVOKED_AT']!==null || !$expiry || $expiry<=new \DateTimeImmutable('now',new \DateTimeZone('UTC')))
                    throw SifException::forbidden('UC116 expired or revoked grant cannot be reinstated implicitly.');
                $db->commit();return ['allowed'=>true,'already_granted'=>true,'applied'=>false,'revoked'=>false];
            }
            if($apply){
                $expires=gmdate('Y-m-d H:i:s',time()+$hours*3600);
                // CREATED_AT must match the UTC time basis of EXPIRES_AT and the
                // UTC_TIMESTAMP() used to authorize every per-case action.
                $s=$db->prepare('INSERT INTO discount_evidence_access_grant '
                    .'(UUID_VALIDATION,ACTOR_ID,ACTION_CODE,GRANTED_BY,EXPIRES_AT,CREATED_AT) '
                    .'VALUES (?,?,?,?,?,UTC_TIMESTAMP())');
                $s->execute([$validation,$actor,$action,$admin,$expires]);
            }
            $db->commit();return ['allowed'=>true,'already_granted'=>false,'applied'=>$apply,'revoked'=>false];
        }catch(\Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}
    }
}
