<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/**
 * Candidate audit contract for an ORIGINAL scoped batch, not a second ledger.
 * No audit append or authorization here. The future authorized executor must
 * append the candidate via SifAuditEventRepository in the same transaction
 * as the new batch, not backfill it for an already committed transfer.
 */
final class TransitionalEnrollmentInvoiceScopeJournal
{
    private const RESOURCE='TRANSITIONAL_FUND_SCOPE';
    private const ACTION='FUND_SCOPE_MANIFEST_SEALED';

    public static function correlation(string $key):string
    {
        if (strlen($key)>160||preg_match('/^[A-Za-z][A-Za-z0-9._:|-]*$/D',$key)!==1)
            throw new \DomainException('REVIEW: unsupported durable operation key');
        return hash('sha256',strtolower($key));
    }

    /** The decision reference is opaque, not proof of fiscal approval.
     * $verified must originate from the locked canonical batch reader.
     * Store canonical JSON as a string so MySQL JSON key ordering cannot
     * silently change the original manifest or the full payload digest.
     */
    public static function auditCandidate(array $proposal,array $payload,array $verified,
        string $decisionEvent,string $decisionDigest):array
    {
        $contract=TransitionalEnrollmentInvoiceScopePlan::writerContract($proposal,$payload);
        $key=$payload['idempotency_key'];
        $correlation=self::correlation($key);
        // No arbitrary free-text notes in the durable economic journal.
        if ($payload['notes']!==null
            ||preg_match('/^[A-Za-z0-9._:|-]{1,120}$/D',$payload['correlation_id'])!==1
            ||!self::uuid($decisionEvent)||!self::digest($decisionDigest)
            ||($verified['status']??null)!=='REVIEW'||($verified['executable']??null)!==false
            ||($verified['scope_manifest_sha256']??null)!==$contract['scope_manifest_sha256'])
            throw new \DomainException('REVIEW: incomplete durable scope evidence');
        $moves=$verified['movement_uuids']??null;
        if (!is_array($moves)||!array_is_list($moves)||count($moves)!==count($contract['children']))
            throw new \DomainException('REVIEW: incomplete durable movement set');
        $seen=[];
        foreach ($moves as $uuid) {
            if (!self::uuid($uuid)||isset($seen[$uuid]))
                throw new \DomainException('REVIEW: invalid durable movement set');
            $seen[$uuid]=true;
        }
        $normalized=[];
        foreach (['idempotency_key','order','id_insc_origin','id_insc_destination','amount',
            'currency','uuid_operation','correlation_id','notes'] as $field)
            $normalized[$field]=$payload[$field];
        $body=['schema'=>'FUND1986_SCOPE_V1','proposal'=>$proposal,'payload'=>$normalized,
            'movement_uuids'=>$moves,'decision_event_uuid'=>$decisionEvent,'decision_sha256'=>$decisionDigest];
        $json=json_encode($body,JSON_THROW_ON_ERROR);
        $hash=hash('sha256',$json);
        return ['resource_type'=>self::RESOURCE,'resource_id'=>$moves[0],'correlation_id'=>$correlation,
            'causation_id'=>$decisionEvent,'action'=>self::ACTION,'result'=>'PENDING',
            'before_hash'=>null,'after_hash'=>$hash,
            'changeset'=>['canonical_json'=>$json,'sha256'=>$hash]];
    }

    /** Read actual event metadata as well as the sealed body; never treat
     * an intact digest or PENDING event as authorization or projection ACK. */
    public static function decodeEvent(array $row,string $operationKey):array
    {
        if (($row['RESOURCE_TYPE']??null)!==self::RESOURCE||($row['ACTION']??null)!==self::ACTION
            ||($row['RESULT']??null)!=='PENDING'||!self::uuid($row['UUID_EVENT']??null)
            ||($row['CORRELATION_ID']??null)!==self::correlation($operationKey)
            ||!array_key_exists('BEFORE_HASH',$row)||$row['BEFORE_HASH']!==null
            ||!is_string($row['CHANGESET_JSON']??null))
            throw new \DomainException('REVIEW: invalid scope audit event');
        $changes=json_decode($row['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR);
        $json=$changes['canonical_json']??null;$hash=$changes['sha256']??null;
        if (!is_array($changes)||count($changes)!==2||!is_string($json)||strlen($json)>524288
            ||!self::digest($hash)||!hash_equals($hash,hash('sha256',$json))
            ||($row['AFTER_HASH']??null)!==$hash)
            throw new \DomainException('REVIEW: changed scope audit digest');
        $body=json_decode($json,true,32,JSON_THROW_ON_ERROR);
        if (!is_array($body)||($body['schema']??null)!=='FUND1986_SCOPE_V1'
            ||!is_array($body['proposal']??null)||!is_array($body['payload']??null)
            ||($body['payload']['idempotency_key']??null)!==$operationKey
            ||!is_string($body['decision_event_uuid']??null)||!is_string($body['decision_sha256']??null))
            throw new \DomainException('REVIEW: invalid original scope audit body');
        $verified=['status'=>'REVIEW','executable'=>false,
            'scope_manifest_sha256'=>$body['proposal']['manifest_sha256']??null,
            'movement_uuids'=>$body['movement_uuids']??null];
        $expected=self::auditCandidate($body['proposal'],$body['payload'],$verified,
            $body['decision_event_uuid'],$body['decision_sha256']);
        if ($expected['changeset']['canonical_json']!==$json
            ||($row['RESOURCE_ID']??null)!==$expected['resource_id']
            ||($row['CAUSATION_ID']??null)!==$expected['causation_id'])
            throw new \DomainException('REVIEW: divergent scope audit identity');
        return ['status'=>'REVIEW','executable'=>false,'event_uuid'=>$row['UUID_EVENT'],
            'manifest'=>$body,'sha256'=>$hash];
    }

    /** Locked read only after the caller has acquired FLOW and the anchor.
     * The initial unlocked read is only discovery, never authority.
     * Reject every additional event for this resource/key, including a
     * duplicate with identical content; no latest-event fallback.
     */
    public static function load(PDO $db,string $operationKey,bool $locked=true):?array
    {
        if (!$db->inTransaction()||$db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)
            throw new \LogicException('Owning SIF transaction required for scope journal');
        $q=$db->prepare('SELECT UUID_EVENT,RESOURCE_TYPE,RESOURCE_ID,CORRELATION_ID,CAUSATION_ID,
            ACTION,RESULT,BEFORE_HASH,AFTER_HASH,CHANGESET_JSON FROM sif_audit_event
            WHERE RESOURCE_TYPE=? AND CORRELATION_ID=? ORDER BY ID LIMIT 2'.($locked?' FOR UPDATE':''));
        if (!$q||!$q->execute([self::RESOURCE,self::correlation($operationKey)]))
            throw new \RuntimeException('Scope audit lookup unavailable');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if ($rows===[]) return null;
        if (count($rows)!==1) throw new \DomainException('REVIEW: ambiguous scope audit events');
        return self::decodeEvent($rows[0],$operationKey);
    }

    private static function uuid(mixed $v):bool
    {
        return is_string($v)&&preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$v)===1;
    }

    private static function digest(mixed $v):bool
    {
        return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;
    }
}
