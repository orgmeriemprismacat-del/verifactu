<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** Read-only document scope from the immutable native origin, never from a browser UUID. */
final class Fac044SpecialistDocuments
{
    private static function need(bool $ok):void
    {
        if(!$ok)throw new \DomainException('FAC044 specialist document scope unavailable');
    }

    private static function origin(PDO $db,string $actor,string $id):array
    {
        self::need(CourseReceiptOwnershipJournal::uuid($id));
        $row=InvoicePaymentLinkService::one($db,"SELECT c.*,e.action_name,e.allocation_json
            FROM pending_refund_case c JOIN pending_refund_access a ON a.case_id=c.case_id
            JOIN pending_refund_event e ON e.case_id=c.case_id AND e.version=1
            WHERE c.case_id=? AND a.actor_id=?",[$id,$actor]);
        self::need(is_array($row));
        $display=json_decode($row['display_json'],true,16,JSON_THROW_ON_ERROR);
        $raw=json_decode($row['allocation_json'],true,32,JSON_THROW_ON_ERROR);
        self::need(is_array($raw)&&($display['enrollment_ids']??null)===[]
            &&InvoicePaymentLinkService::rows($db,'SELECT lot_uuid FROM pending_refund_lot WHERE case_id=?',[$id])===[]);
        if($row['action_name']==='usoc_entity_review'){
            $keys=['schema','request','enrollment_id','idpag','account','invoice_uuid','invoice_hash','available_cents','deferred_economic','deferred_fiscal'];
            self::need(($display['usoc_entity_account']??null)===true&&($raw['schema']??null)==='FAC044_USOC_ENTITY_V1');
            $root=$raw['invoice_uuid'];$key='UC013|ENTITY|'.$root;
        }elseif($row['action_name']==='uc004_entity_review'){
            $keys=['schema','root','target','rectifying','snapshot','cents'];
            self::need(($display['uc004_entity_account']??null)===true&&($raw['schema']??null)==='FAC044_UC004_ENTITY_LINE_V1');
            $root=$raw['root'];$key='UC004|ENTITY|'.$root.'|'.$raw['target'].'|'.$raw['rectifying'];
        }elseif($row['action_name']==='uc004_independent_review'){
            $keys=['schema','root','line','ordinal','rectifying','snapshot','cents'];
            if(array_key_exists('direct_receipt',$raw))$keys[]='direct_receipt';
            self::need(($display['uc004_entity_account']??null)===true&&($raw['schema']??null)==='FAC044_INDEPENDENT_COMPENSATION_RETURN_V1');
            $root=$raw['root'];$key='UC004|INDEPENDENT|'.$root.'|'.$raw['line'].'|'.$raw['rectifying'];
        }else throw new \DomainException('Not a specialist case');
        $proof=[];foreach($keys as $k){self::need(array_key_exists($k,$raw));$proof[$k]=$raw[$k];}
        $hash=$row['action_name']==='uc004_independent_review'
            ?hex2bin((new PayloadIdempotencyValidator())->calculateHash($proof))
            :hash('sha256',json_encode($proof,JSON_THROW_ON_ERROR),true);
        self::need(count($raw)===count($keys)&&hash_equals($row['input_hash'],$hash)
            &&hash_equals($row['origin_key'],hash('sha256',$key,true))&&CourseReceiptOwnershipJournal::uuid($root));
        return [$row,$display,$proof,$root];
    }

    public static function invoice(PDO $db,string $actor,array $cmd):array
    {
        self::need(count($cmd)===4&&is_string($cmd['case_id']??null)&&is_int($cmd['version']??null)
            &&is_int($cmd['invoice_index']??null)&&$cmd['invoice_index']>=0&&$cmd['invoice_index']<=1);
        [$row,$display,$proof,$root]=self::origin($db,$actor,$cmd['case_id']);
        self::need((int)$row['version']===$cmd['version']);
        $i=$cmd['invoice_index'];$selected=$display['invoices'][$i]??null;
        self::need(is_array($selected));
        $uuid=$root;
        if($i===1){
            if($row['action_name']==='usoc_entity_review'){
                $events=InvoicePaymentLinkService::rows($db,"SELECT allocation_json FROM pending_refund_event
                    WHERE case_id=? AND action_name='usoc_entity_fiscal' AND version<=?",[$cmd['case_id'],$cmd['version']]);
                self::need(count($events)===1);
                $fiscal=json_decode($events[0]['allocation_json'],true,16,JSON_THROW_ON_ERROR);
                self::need(($fiscal['schema']??null)==='FAC044_USOC_ENTITY_TERMINAL_V1'&&($fiscal['action']??null)==='RECTIFY');
                $uuid=$fiscal['uuid']??null;
            }else $uuid=$proof['rectifying'];
            self::need(CourseReceiptOwnershipJournal::uuid($uuid)&&count(InvoicePaymentLinkService::rows($db,
                'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? AND UUID_FACTURA_RECTIFICATIVA=?',[$root,$uuid]))===1);
        }
        $invoice=InvoicePaymentLinkService::one($db,'SELECT UUID_FACTURA,NUM_VISIBLE,TIPUS_FACTURA FROM factura WHERE UUID_FACTURA=?',[$uuid]);
        self::need(is_array($invoice)&&$invoice['UUID_FACTURA']===$uuid&&$invoice['NUM_VISIBLE']===($selected['number']??null)
            &&$invoice['TIPUS_FACTURA']===($selected['type']??null));
        return ['uuid_factura'=>$uuid,'number'=>$invoice['NUM_VISIBLE'],'type'=>$invoice['TIPUS_FACTURA']];
    }

    public static function receiptPart(PDO $db,array $identity,string $id,int $version,int $offset,array $config):array
    {
        self::need($offset>=0&&$offset<4194304&&$offset%393216===0&&$version>1);
        [$row,,$proof]=self::origin($db,$identity['actor_id'],$id);
        self::need($version<=(int)$row['version']&&(int)$row['confirmed_cents']>0);
        if($row['action_name']==='usoc_entity_review'){
            (new UsocCancellationExecutionScopeGuard())->assertAllowed($identity,$config['usoc']??[],
                ['student'=>['economic_action'=>'NO_REFUND'],'entity'=>['economic_action'=>'REFUND']]);
            $action='usoc_entity_return';
            $status=UsocEntityPendingRefund::projectionStatus($db,$id,(int)$row['version'],(int)$row['confirmed_cents']);
        }else{
            $action=$row['action_name']==='uc004_independent_review'?'uc004_independent_return':'uc004_entity_return';
            $status=Uc004MultilinePendingRefund::projectionStatus($db,$id,(int)$row['version'],(int)$row['confirmed_cents']);
        }
        self::need($status==='ACKNOWLEDGED');
        $event=InvoicePaymentLinkService::one($db,'SELECT allocation_json FROM pending_refund_event WHERE case_id=? AND version=? AND action_name=?',[$id,$version,$action]);
        self::need(is_array($event));
        $e=json_decode($event['allocation_json'],true,32,JSON_THROW_ON_ERROR);
        $parts=$action==='uc004_independent_return'?($e['returns']??[$e['return']??null]):[$e];
        self::need(is_array($parts)&&$parts!==[]);
        $key=$parts[0]['evidence_id']??null;$digest=$parts[0]['digest']??null;
        self::need(is_string($key)&&preg_match('/^[a-f0-9]{64}$/D',$key)===1&&is_string($digest)&&preg_match('/^[a-f0-9]{64}$/D',$digest)===1);
        foreach($parts as $part)self::need(($part['evidence_id']??null)===$key&&($part['digest']??null)===$digest);
        self::need(RefundRegistrationReceiptClaim::imported($db,'DEVELOPMENT',$digest)===$key);
        $verified=(new RefundRegistrationEvidenceSource($config))->load($key);
        self::need(($verified['source_evidence_sha256']??null)===$digest);
        $dir=RefundRegistrationEvidenceSource::assertPrivateDirectory($config['refund_registration']['private_evidence_dir']);
        $bytes=RefundRegistrationEvidenceSource::readPrivateFile($dir.'/'.$key.'.source',4194304);
        self::need($offset<strlen($bytes)&&hash_equals($digest,hash('sha256',$bytes)));
        return ['digest'=>$digest,'size'=>strlen($bytes),'offset'=>$offset,'data'=>base64_encode(substr($bytes,$offset,393216))];
    }
}
