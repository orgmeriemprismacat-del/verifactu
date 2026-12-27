<?php
declare(strict_types=1);

require_once __DIR__.'/FinalDebtClaimReader.php';

/** Read/reconcile only. The output is not authorization for a notice or baixa. */
final class FinalDebtClaimReview
{
    public static function inspect(array $row, string $fingerprint, callable $history, callable $economics, bool $qaEnabled=false): array
    {
        $p=FinalDebtClaimReader::project($row);
        if(!hash_equals($p['fingerprint'],$fingerprint)) throw new RuntimeException('Les dades WEB han canviat. Actualitza el llistat.',409);
        $reasons=$p['issues'];
        try {
            $h=$history((int)$p['id']);
            if(($h['_http_status']??null)!==200||($h['ok']??null)!==true||($h['source_id']??null)!==$p['id']||!is_array($h['history']??null)) throw new RuntimeException();
            $journal=$h['history'];
            foreach($journal as $entry) {
                if(!is_array($entry)||!in_array($entry['STATE']??null,['OPEN','PAUSED','REVIEW_REQUIRED','CLOSED'],true)) throw new RuntimeException();
                if(($entry['UUID_EVENT']??null)!==null) {
                    $reasons[]='FINAL_JOURNAL_EXISTS';
                    if(($entry['EVENT_RESULT']??null)==='APPLIED'&&($entry['DELIVERY_STATUS']??null)==='SENT'&&$p['state']==='1'&&is_int($p['pending'])&&$p['pending']>0) $reasons[]='SIF_APPLIED_WEB_ACTIVE';
                    if(($entry['EVENT_RESULT']??null)==='APPLIED'){
                        $tutor=$entry['TUTOR_REQUIRED']??null;
                        if(($entry['DELIVERY_STATUS']??null)!=='SENT'||($entry['ARCHIVE_STATUS']??null)!=='SENT'
                            ||!in_array((string)$tutor,['0','1'],true)
                            ||((string)$tutor==='1'&&(($entry['TUTOR_STATUS']??null)!=='SENT'||($entry['TUTOR_ARCHIVE_STATUS']??null)!=='SENT')))
                            $reasons[]='DELIVERY_NOT_CONFIRMED';
                    }
                }
                if(($entry['STATE']??null)==='REVIEW_REQUIRED'||($entry['STATE']??null)==='PAUSED') $reasons[]='CASE_REVIEW';
            }
        } catch(Throwable $e) { $journal=null; $reasons[]='UC012_UNAVAILABLE'; }
        try {
            $e=$economics((int)$p['id']);
            if(($e['_http_status']??null)!==200||($e['ok']??null)!==true||($e['read_only']??null)!==true
                ||($e['projection']??null)!=='FULL'||($e['person']['anchor_enrollment_id']??null)!==(int)$p['id']
                ||!is_array($e['pending_review']??null)||!is_array($e['fund_balances']??null)) throw new RuntimeException();
            $balances=array_values(array_filter($e['fund_balances'],static fn($b)=>is_array($b)&&($b['id_insc']??null)===(int)$p['id']));
            if(count($balances)!==1||($balances[0]['integrity_status']??null)!=='OK') throw new RuntimeException();
            $available=FinalDebtClaimReader::cents($balances[0]['available_amount']??null); if($available===null) throw new RuntimeException();
            $pendingReview=false;
            foreach($e['pending_review'] as $x) { if(!is_array($x)) throw new RuntimeException(); if($x!==[]) $pendingReview=true; }
            // Fund availability is not net paid nor the debt; never subtract it from the WEB price.
            $economic=['available_funds'=>$available,'pending_review'=>$pendingReview];
            if($pendingReview) $reasons[]='SIF_REVIEW';
        } catch(Throwable $e) { $economic=null; $reasons[]='SIF_ECONOMICS_UNAVAILABLE'; }
        if(($p['state']!=='1'||FinalDebtClaimReader::hasFinalMarker($row)||FinalDebtClaimReader::hasFinalCancellationTrace($row))&&is_array($journal)&&!array_filter($journal,static fn($r)=>($r['UUID_EVENT']??null)!==null)) $reasons[]='WEB_CLOSED_WITHOUT_FINAL_EVENT';
        // DEC-PAY-DEUTE-ENLLAC: no claim solely from A_PAGAR-PAGAMENT. The
        // current read model is not a contractual debt / attribution authority.
        $reasons[]='DEBT_RECONCILIATION_REQUIRED';
        $reasons[]='FINAL_DELIVERY_ACADEMIC_CUTOVER_PENDING';
        return ['id'=>$p['id'],'candidate'=>$p,'journal'=>$journal,'economic'=>$economic,
            'status'=>'REVIEW_REQUIRED','reasons'=>array_values(array_unique($reasons)),
            'can_execute'=>false,'mutation_attempted'=>false,'delivery_actions'=>self::deliveryActions($journal,$qaEnabled)];
    }

    /** Presentation and server-side allowlist from the same signed history.
     * An action never means the receipt/recipient is valid: SIF rechecks the
     * entire envelope under its locks before any operation. QA is explicit and separately gated. */
    public static function deliveryActions(?array $journal,bool $qaEnabled=false): array
    {
        if($journal===null) return [];
        foreach($journal as $entry) if(!is_array($entry)||!in_array($entry['STATE']??null,['OPEN','PAUSED','REVIEW_REQUIRED','CLOSED'],true)) return [];
        $events=array_values(array_filter($journal,static fn($e)=>($e['UUID_EVENT']??null)!==null));
        if(count($events)!==1) return [];
        $e=$events[0];
        if(($e['EVENT_RESULT']??null)!=='REQUESTED'||!in_array($e['STATE']??null,['OPEN','CLOSED'],true)
            ||!in_array((string)($e['TUTOR_REQUIRED']??''),['0','1'],true)) return [];
        $fields=['PRIMARY'=>['UUID_NOTIFICATION','DELIVERY_STATUS'],'RESGUARD'=>['ARCHIVE_NOTIFICATION','ARCHIVE_STATUS']];
        if((string)$e['TUTOR_REQUIRED']==='1'){
            $fields['TUTOR']=['TUTOR_NOTIFICATION','TUTOR_STATUS'];
            $fields['RESGUARD_TUTOR']=['TUTOR_ARCHIVE_NOTIFICATION','TUTOR_ARCHIVE_STATUS'];
        }elseif(($e['TUTOR_NOTIFICATION']??null)!==null||($e['TUTOR_ARCHIVE_NOTIFICATION']??null)!==null) return [];
        $ids=[];$actions=[];$sent=true;
        foreach($fields as $destination=>[$uuidKey,$statusKey]){
            $uuid=$e[$uuidKey]??null;$state=$e[$statusKey]??null;
            if(!is_string($uuid)||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$uuid)
                ||in_array($uuid,$ids,true)||!in_array($state,['PENDING','SENDING','SENT','FAILED','CANCELLED'],true)) return [];
            $ids[]=$uuid;$sent=$sent&&$state==='SENT';
            if($state==='PENDING'&&$e['STATE']==='OPEN'){
                $actions[]=['action'=>'check_delivery','uuid_notification'=>$uuid,'destination'=>$destination];
                if($qaEnabled) $actions[]=['action'=>'send_qa_delivery','uuid_notification'=>$uuid,'destination'=>$destination];
            }
        }
        // Never allow reconciliation to be mistaken for an SMTP retry.
        if($sent) $actions[]=['action'=>'reconcile_delivery','uuid_notification'=>$ids[0],'destination'=>'PRIMARY'];
        return $actions;
    }
}
