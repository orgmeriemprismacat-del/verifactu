<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** #1986 exact multi-invoice partition and persisted postcondition.
 * This is a REVIEW-only handoff. Fiscal decision, ownership, permissions,
 * reservations, transaction writer and WEB projection are independent.
 * Never infer a destination invoice or use a physical root invoice as the
 * current source scope after A -> B. No economic mutation in this class. */
final class TransitionalEnrollmentMultiInvoiceScopePlan
{
    private const PREFIX='UC006|MULTISCOPE|';

    public static function prefix(string $operationKey):string
    {
        if (strlen($operationKey)>160||preg_match('/^[A-Za-z][A-Za-z0-9._:|-]*$/D',$operationKey)!==1
            ||str_starts_with(strtoupper($operationKey),self::PREFIX)
            ||str_starts_with(strtoupper($operationKey),'FUND|1986|BATCH|')
            ||str_starts_with(strtoupper($operationKey),'FAC044|TRANSFER|'))
            throw new \DomainException('REVIEW: invalid multi-scope operation identity');
        return self::PREFIX.hash('sha256',strtolower($operationKey)).'|';
    }

    /** $destinations is the explicit approved-candidate target per selected
     * lot, never an invoice guessed from the target enrollment or total. */
    public static function prepare(array $payload,array $parts,array $destinations,array $attributions):array
    {
        $fields=['idempotency_key','order','id_insc_origin','id_insc_destination','amount','currency',
            'uuid_operation','correlation_id','notes'];
        if (count($payload)!==count($fields)||array_diff($fields,array_keys($payload))!==[]
            ||!is_string($payload['idempotency_key'])||!is_int($payload['order'])||$payload['order']<1
            ||!is_int($payload['id_insc_origin'])||$payload['id_insc_origin']<1
            ||!is_int($payload['id_insc_destination'])||$payload['id_insc_destination']<1
            ||$payload['id_insc_origin']===$payload['id_insc_destination']||$payload['currency']!=='EUR'
            ||!self::uuid($payload['uuid_operation'])||!is_string($payload['correlation_id'])
            ||preg_match('/^[A-Za-z0-9._:|-]{1,120}$/D',$payload['correlation_id'])!==1||$payload['notes']!==null
            ||!is_string($payload['amount'])||preg_match('/^([1-9][0-9]{0,9}|0)\.[0-9]{2}$/D',$payload['amount'])!==1
            ||$parts===[]||count($parts)>256||array_diff_key($parts,$destinations)!==[]||array_diff_key($destinations,$parts)!==[])
            throw new \DomainException('REVIEW: invalid multi-scope transfer proposal');
        $canonical=[];
        foreach ($fields as $field) $canonical[$field]=$payload[$field];
        $prefix=self::prefix($payload['idempotency_key']);
        $total=0;$groups=[];$identities=[];
        foreach ($parts as $lot=>$n) {
            $a=$attributions[$lot]??null;
            $source=is_array($a)?($a['current_invoice_uuid']??null):null;
            $target=$destinations[$lot];
            if (!self::uuid($lot)||!is_int($n)||$n<=0||$n>999999999999-$total
                ||!self::uuid($source)||!self::uuid($target)||$source===$target
                ||!self::uuid($a['root_movement_uuid']??null))
                throw new \DomainException('REVIEW: incomplete or incompatible multi-scope lot');
            $root=$a['root_movement_uuid'];
            $identity=['payment'=>$a['uuid_payment']??null,'invoice'=>$a['uuid_factura']??null,
                'line'=>$a['line_id']??null,'enrollment'=>$a['root_enrollment_id']??null];
            if (isset($identities[$root])&&$identities[$root]!==$identity)
                throw new \DomainException('REVIEW: receipt root identity diverges between scopes');
            $identities[$root]=$identity;
            // Pairs are sorted, not the order of browser selection.
            $groups[$source.'|'.$target][$lot]=$n;$total+=$n;
        }
        if (self::money($total)!==$payload['amount']||count($groups)>100||count($identities)>100)
            throw new \DomainException('REVIEW: multi-scope transfer amount or scope exceeds plan');
        ksort($groups,SORT_STRING);$proposals=[];$childCount=0;
        foreach ($groups as $pair=>$selection) {
            [$source,$target]=explode('|',$pair,2);
            $key=$prefix.(count($proposals)+1);
            $childPayload=array_replace($canonical,['idempotency_key'=>$key,'amount'=>self::money(array_sum($selection))]);
            $proposal=TransitionalEnrollmentInvoiceScopePlan::prepare($payload['id_insc_origin'],
                $payload['id_insc_destination'],$source,$target,$key,array_sum($selection),$selection,$attributions);
            $contract=TransitionalEnrollmentInvoiceScopePlan::writerContract($proposal,$childPayload);
            $childCount+=count($contract['children']);
            if ($childCount>256) throw new \DomainException('REVIEW: too many scoped movements');
            $proposals[$key]=['proposal'=>$proposal,'payload'=>$childPayload];
        }
        $manifest=['schema'=>'FUND1986_MULTI_SCOPE_V1','payload'=>$canonical,'groups'=>$proposals];
        return ['status'=>'REVIEW','executable'=>false,'manifest'=>$manifest,
            'sha256'=>hash('sha256',json_encode($manifest,JSON_THROW_ON_ERROR))];
    }

    /** Reconstruct the original exact partition. No live residual or
     * post-effect amounts are consulted on replay. */
    public static function contracts(array $original):array
    {
        $m=$original['manifest']??null;
        if (($original['status']??null)!=='REVIEW'||($original['executable']??null)!==false
            ||!is_array($m)||($m['schema']??null)!=='FUND1986_MULTI_SCOPE_V1'
            ||!is_array($m['payload']??null)||!is_array($m['groups']??null)
            ||$m['groups']===[]||count($m['groups'])>100)
            throw new \DomainException('REVIEW: invalid original multi-scope manifest');
        $parts=[];$destinations=[];$attributions=[];$contracts=[];
        foreach ($m['groups'] as $key=>$group) {
            if (!is_array($group)||!is_array($group['proposal']??null)||!is_array($group['payload']??null))
                throw new \DomainException('REVIEW: missing original scope group');
            $proposal=$group['proposal'];$p=$group['payload'];
            $contract=TransitionalEnrollmentInvoiceScopePlan::writerContract($proposal,$p);
            if ($key!==$p['idempotency_key']) throw new \DomainException('REVIEW: scope group key changed');
            $g=$proposal['manifest'];
            foreach ($g['lots'] as $lot=>$a) {
                if (isset($parts[$lot])) throw new \DomainException('REVIEW: repeated selected lot across invoice scopes');
                $parts[$lot]=$a['transfer_cents'];$destinations[$lot]=$g['destination_invoice'];
                $attributions[$lot]=['uuid_factura'=>$a['original_invoice_uuid'],'line_id'=>$a['original_line_id']]+$a;
            }
            $contracts[$key]=$contract;
        }
        if (self::prepare($m['payload'],$parts,$destinations,$attributions)!==$original)
            throw new \DomainException('REVIEW: original multi-scope manifest changed');
        return $contracts;
    }

    /** Cross-group verification of full locked reads. Each existing single
     * pair verifier checks scope, consumed lots, reversal and payload.
     * Same totals with a missing group, swapped child or reused UUID fail. */
    public static function verifyPersisted(array $original,array $recordsByGroup):array
    {
        $contracts=self::contracts($original);
        if (array_diff_key($recordsByGroup,$contracts)!==[]||array_diff_key($contracts,$recordsByGroup)!==[])
            throw new \DomainException('REVIEW: incomplete or extra invoice scope groups');
        $seen=[];$movements=[];
        foreach ($original['manifest']['groups'] as $key=>$group) {
            if (!is_array($recordsByGroup[$key])) throw new \DomainException('REVIEW: invalid scope group records');
            $proof=TransitionalEnrollmentInvoiceScopePlan::verifyPersistedBatch($group['proposal'],$group['payload'],$recordsByGroup[$key]);
            foreach ($proof['movement_uuids'] as $move) {
                if (isset($seen[$move])) throw new \DomainException('REVIEW: movement reused between invoice scopes');
                $seen[$move]=true;$movements[]=$move;
            }
        }
        return ['status'=>'REVIEW','executable'=>false,'manifest_sha256'=>$original['sha256'],'movement_uuids'=>$movements];
    }

    /** Existing per-group journal seals must bind the same decision and
     * exact original proposal. This proves integrity, never authorization. */
    public static function verifySeals(array $original,array $seals):array
    {
        $contracts=self::contracts($original);
        if (array_diff_key($contracts,$seals)!==[]||array_diff_key($seals,$contracts)!==[])
            throw new \DomainException('REVIEW: missing or extra scope seal');
        $decision=null;$seen=[];$movements=[];
        foreach ($original['manifest']['groups'] as $key=>$group) {
            $body=$seals[$key]['manifest']??null;
            if (!is_array($body)||($body['proposal']??null)!==$group['proposal']
                ||($body['payload']??null)!==$group['payload']
                ||!self::uuid($body['decision_event_uuid']??null)
                ||!is_string($body['decision_sha256']??null)
                ||preg_match('/^[a-f0-9]{64}$/D',$body['decision_sha256'])!==1
                ||!is_array($body['movement_uuids']??null)
                ||count($body['movement_uuids'])!==count($contracts[$key]['children']))
                throw new \DomainException('REVIEW: scope seal differs from original manifest');
            $current=[$body['decision_event_uuid'],$body['decision_sha256']];
            if ($decision!==null&&$current!==$decision)
                throw new \DomainException('REVIEW: different fiscal decision across scopes');
            $decision=$current;
            foreach ($body['movement_uuids'] as $uuid) {
                if (!self::uuid($uuid)||isset($seen[$uuid]))
                    throw new \DomainException('REVIEW: repeated or invalid scoped movement');
                $seen[$uuid]=true;$movements[]=$uuid;
            }
        }
        return ['status'=>'REVIEW','executable'=>false,'manifest_sha256'=>$original['sha256'],
            'movement_uuids'=>$movements,'decision_event_uuid'=>$decision[0],'decision_sha256'=>$decision[1]];
    }

    private static function uuid(mixed $id):bool
    { return is_string($id)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$id)===1; }

    private static function money(int $n):string
    { return intdiv($n,100).'.'.str_pad((string)($n%100),2,'0',STR_PAD_LEFT); }
}
