<?php
declare(strict_types=1);
require_once __DIR__.'/reader.php';

use Prisma\Sif\Repository\StudentEconomicReadRepository;
use Prisma\Sif\Service\AcademicNoticePaymentRead;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Domain\UuidGenerator;

/** Separate normalization owner: fiscal identities and original lots are immutable. */
final class PackFinalReconciliation
{
    static function rows(PDO $d,string $sql,array $args=[]):array {
        PackFinalPlan::check($d->inTransaction(),'NORMALIZATION_TRANSACTION');
        $q=$d->prepare($sql);$q->execute($args);return $q->fetchAll(PDO::FETCH_ASSOC);
    }
    static function marks(array $a):string{return implode(',',array_fill(0,count($a),'?'));}
    static function table(PDO $d,string $name):bool{
        return count(self::rows($d,'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$name]))===1;
    }
    static function in(PDO $d,string $prefix,array $ids,string $suffix):array{
        return $ids?self::rows($d,$prefix.' ('.self::marks($ids).') '.$suffix,$ids):[];
    }
    static function sorted(array $rows):array{
        usort($rows,static fn(array $a,array $b):int=>strcmp(PackFinalPlan::hash($a),PackFinalPlan::hash($b)));
        return $rows;
    }
    /** Full original row hashes, not just the two economic columns. Preserve
     * the initial import ownership claims verbatim. */
    static function webProof(array $db,array $case,array $cols,bool $after,bool $lock=false):array{
        $idpag=$case['idpag'];$ids=array_column($case['lines'],'id');
        $g=self::rows($db['gestio'],'SELECT * FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 201',[$idpag]);
        $w=self::rows($db['web'],'SELECT * FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 201'.($lock?' FOR UPDATE':''),[$idpag]);
        PackFinalPlan::check(count($g)<=200&&count($w)<=200,'COHORT_TOO_LARGE');
        $keep=static fn(array $r):bool=>strtoupper((string)$r['INSC CURS'])!=='D';
        $g=array_values(array_filter($g,$keep));$w=array_values(array_filter($w,$keep));
        $historic=static fn(array $r):bool=>in_array(strtoupper((string)$r['INSC CURS']),['C','X'],true);
        $gh=array_values(array_filter($g,$historic));$wh=array_values(array_filter($w,$historic));
        $protected=$case['history_ids']??[];
        PackFinalPlan::check(array_map('intval',array_column($gh,'ID'))===$protected&&array_map('intval',array_column($wh,'ID'))===$protected
            &&(!$protected||($case['operational']??false)===true),'PROTECTED_COHORT_CHANGED');
        // Observe complete archived rows at both destinations. Do not write
        // or include them in the price delta. A change to either invalidates
        // the sealed proof, including after a crash or during reconciliation.
        foreach($gh as $i=>$src)PackFinalPlan::check(MigrationInitialSource::digest($src,$cols)===MigrationInitialSource::digest($wh[$i],$cols),'PROTECTED_ROW_DRIFT');
        $protectedHash=PackFinalPlan::hash([$gh,$wh]);
        $g=array_values(array_filter($g,fn($r)=>!$historic($r)));$w=array_values(array_filter($w,fn($r)=>!$historic($r)));
        PackFinalPlan::check(array_map('intval',array_column($g,'ID'))===$ids&&array_map('intval',array_column($w,'ID'))===$ids,'COHORT_CHANGED');
        $proof=[];
        foreach($case['lines'] as $i=>$line){
            $src=$g[$i];$dst=$w[$i];$id=$line['id'];
            PackFinalPlan::check(strtoupper((string)$src['TIPUS_INSC'])==='P'&&PackFinalPlan::active((string)$src['INSC CURS']),'ACTIVE_PACK_REQUIRED');
            $old=MigrationInitialSource::digest($src,$cols);
            PackFinalPlan::check(PackFinalPlan::cents($src['A_PAGAR'])===$line['before_a_pagar_cents']&&PackFinalPlan::cents($src['PAGAMENT'])===$line['before_pagament_cents'],'SOURCE_PRICE_CHANGED');
            $key=MigrationInitialSource::hash([(string)$id]);
            $owner=self::rows($db['web'],"SELECT key_hash,row_hash,batch_hash FROM prisma_web_origin WHERE table_name='inscripcions' AND key_hash=?",[$key]);
            PackFinalPlan::check(count($owner)===1&&$owner[0]['row_hash']===$old&&MigrationInitialSource::hex($owner[0]['batch_hash']),'ORIGINAL_OWNER_NOT_PROVEN');
            $src['A_PAGAR']=PackFinalPlan::money($line['after_a_pagar_cents']);
            $src['PAGAMENT']=PackFinalPlan::money($line['proposed_pagament_cents']);
            $new=MigrationInitialSource::digest($src,$cols);
            PackFinalPlan::check(MigrationInitialSource::digest($dst,$cols)===($after?$new:$old),'WEB_ROW_DRIFT');
            // Include the complete destination row, including non-migrated fields.
            $dst['A_PAGAR']=PackFinalPlan::money($line['before_a_pagar_cents']);
            $dst['PAGAMENT']=PackFinalPlan::money($line['before_pagament_cents']);
            $proof[]=['id'=>$id,'before'=>$old,'after'=>$new,'owner'=>PackFinalPlan::hash($owner),'full_before'=>PackFinalPlan::hash($dst),
                'observations_sha256'=>hash('sha256',(string)$dst['OBSERVACIONS']),'protected_sha256'=>$protectedHash];
        }
        return $proof;
    }

    /** Fetch complete receipt and invoice closure. Physical lot identity is
     * required for a native reattribution; virtual/mixed families are REVIEW. */
    static function graph(PDO $s,array $case):array{
        $ids=array_merge(array_column($case['lines'],'id'),$case['history_ids']??[]);$repo=new StudentEconomicReadRepository();
        $inv=$repo->expandInvoiceRectificationClosure($s,$repo->findInvoiceUuidsForEnrollments($s,$ids));
        sort($inv,SORT_STRING);
        $relations=$repo->findFactRelations($s,$inv);
        $moves=self::rows($s,'SELECT * FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN IN ('.self::marks($ids).') OR ID_INSC_DESTI IN ('.self::marks($ids).') ORDER BY ID',array_merge($ids,$ids));
        PackFinalPlan::check(count($moves)<=1000&&count($inv)<=100,'FISCAL_SCOPE_TOO_LARGE');
        $payments=$repo->findPayments($s,$inv,$moves,array_merge($relations,[['IDPAG'=>$case['idpag']]]));
        $pu=array_column($payments,'UUID_PAYMENT');sort($pu,SORT_STRING);
        $alloc=self::in($s,'SELECT * FROM payment_allocation WHERE UUID_PAYMENT IN',$pu,'ORDER BY ID');
        $receiptMoves=self::in($s,'SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT IN',$pu,'ORDER BY ID');
        $seen=array_column($moves,'UUID_MOVEMENT');
        foreach($receiptMoves as $m)PackFinalPlan::check(in_array($m['UUID_MOVEMENT'],$seen,true),'RECEIPT_MOVEMENT_OUTSIDE_PACK');
        PackFinalPlan::check(!$repo->findCredits($s,$ids,$inv,$moves,null),'CREDIT_LINEAGE_REVIEW');
        $lines=self::in($s,'SELECT * FROM factura_linia WHERE UUID_FACTURA IN',$inv,'ORDER BY ID');
        $headers=self::in($s,'SELECT * FROM factura WHERE UUID_FACTURA IN',$inv,'ORDER BY ID');
        $docs=self::in($s,'SELECT * FROM factura_documents WHERE UUID_FACTURA IN',$inv,'ORDER BY ID');
        $registers=self::in($s,'SELECT * FROM factura_registres WHERE UUID_FACTURA IN',$inv,'ORDER BY ID');
        $rawPayments=self::in($s,'SELECT * FROM payment_transaction WHERE UUID_PAYMENT IN',$pu,'ORDER BY UUID_PAYMENT');
        $notifications=self::rows($s,'SELECT * FROM redsys_notifications WHERE IDPAG=? ORDER BY ID',[$case['idpag']]);
        $rect=$repo->findRectifications($s,$inv);
        $intents=self::rows($s,'SELECT * FROM redsys_payment_intent WHERE IDPAG=? ORDER BY UUID_INTENT',[$case['idpag']]);
        foreach($intents as $i)PackFinalPlan::check(($i['STATUS']??null)==='PROCESSED','REDSYS_INTENT_NOT_SETTLED');
        foreach($notifications as $n)PackFinalPlan::check(($n['STATUS']??null)==='PROCESSED'&&$pu!==[],'REDSYS_NOTIFICATION_NOT_RECONCILED');
        PackFinalPlan::check(!$repo->findPendingPaymentActions($s,$pu)&&!$repo->findPendingReconciliation($s,$inv,$pu),'PENDING_PAYMENT_ACTION');
        // Reject presence of any refund/discount reservation for the cohort;
        // never infer that disabling a feature releases a reserved lot.
        if(self::table($s,'pending_refund_lot'))PackFinalPlan::check(!self::in($s,'SELECT enrollment_id FROM pending_refund_lot WHERE enrollment_id IN',$ids,'LIMIT 1'),'REFUND_RESERVATION_REVIEW');
        $mu=array_column($moves,'UUID_MOVEMENT');
        if(self::table($s,'uc090_family_payer_lot_reservation'))PackFinalPlan::check(!self::in($s,'SELECT UUID_MOVEMENT FROM uc090_family_payer_lot_reservation WHERE UUID_MOVEMENT IN',$mu,'LIMIT 1'),'PAYER_RESERVATION_REVIEW');
        $edges=$mu?self::rows($s,'SELECT * FROM enrollment_fund_movement_provenance WHERE UUID_MOVEMENT IN ('.self::marks($mu).') OR UUID_SOURCE_MOVEMENT IN ('.self::marks($mu).') ORDER BY ID',array_merge($mu,$mu)):[];
        // Stable fingerprint of all original receipt/document identities.
        $immutable=PackFinalPlan::hash([$inv,self::sorted($relations),self::sorted($payments),self::sorted($alloc),self::sorted($lines),self::sorted($headers),self::sorted($docs),self::sorted($registers),self::sorted($rawPayments),self::sorted($notifications),self::sorted($rect),self::sorted($intents)]);
        return compact('inv','relations','moves','payments','alloc','lines','headers','rect','intents','edges','immutable');
    }

    /** Deterministically split actual incoming roots between surplus and
     * deficit members. Only the same original shared invoice may donate. */
    static function transfers(array $case,array $g):array{
        $ids=array_column($case['lines'],'id');$members=[];$delta=[];$paid=0;
        foreach($case['lines'] as $l){
            $members[]=['ID'=>$l['id'],'INSC CURS'=>'1','PAGAMENT'=>PackFinalPlan::money($l['before_pagament_cents'])];
            $delta[$l['id']]=$l['before_pagament_cents']-$l['proposed_pagament_cents'];$paid+=$l['before_pagament_cents'];
        }
        PackFinalPlan::check(!$g['rect']&&!$g['edges'],'COMPLEX_FISCAL_GRAPH_REVIEW');
        if($paid===0){
            PackFinalPlan::check(!$g['inv']&&!$g['moves']&&!$g['payments']&&!$g['alloc']&&!$g['intents'],'UNPAID_FISCAL_EVIDENCE_REVIEW');
            return [];
        }
        // PACK is not fractionated. Never reattribute an incompletely settled
        // existing invoice or cross two different fiscal owners.
        PackFinalPlan::check($paid===$case['totals']['before_a_pagar_cents']&&count($g['inv'])===1&&count($g['headers'])===1,'PARTIAL_OR_MULTI_INVOICE_REVIEW');
        $invoice=$g['inv'][0];$covered=[];$byLine=[];$fiscalTotals=[];
        PackFinalPlan::check(PackFinalPlan::cents($g['headers'][0]['TOTAL'])===$paid,'FISCAL_TOTAL_NOT_RECONCILED');
        foreach($g['lines'] as $line){
            PackFinalPlan::check(in_array($line['SOURCE_TYPE'],['INSCRIPCIO','ENROLLMENT'],true)&&in_array((int)$line['SOURCE_ID'],$ids,true),'FOREIGN_INVOICE_LINE');
            $member=(int)$line['SOURCE_ID'];
            $covered[$member]=true;$byLine[(string)$line['ID']]=$line;
            $fiscalTotals[$member]=($fiscalTotals[$member]??0)+PackFinalPlan::cents($line['TOTAL']);
        }
        foreach($case['lines'] as $member){
            $id=$member['id'];
            PackFinalPlan::check(isset($covered[$id])&&$fiscalTotals[$id]===$member['before_a_pagar_cents'],'INVOICE_MEMBER_NOT_PROVEN');
        }
        foreach($g['relations'] as $r)if(in_array(strtoupper((string)$r['SOURCE_TYPE']),['INSCRIPCIO','ENROLLMENT'],true))
            PackFinalPlan::check(in_array((int)$r['SOURCE_ID'],$ids,true),'FOREIGN_INVOICE_RELATION');
        foreach($g['payments'] as $p)PackFinalPlan::check((int)$p['IDPAG']===$case['idpag'],'FOREIGN_RECEIPT');
        foreach($g['moves'] as $m){
            $l=$byLine[(string)$m['ID_FACTURA_LINIA']]??null;
            PackFinalPlan::check(is_string($m['UUID_MOVEMENT']??null)&&preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$m['UUID_MOVEMENT'])===1,'ROOT_UUID_INVALID');
            PackFinalPlan::check($l!==null&&(int)$l['SOURCE_ID']===(int)$m['ID_INSC_DESTI']&&$m['UUID_FACTURA']===$invoice,'ROOT_LINE_NOT_PROVEN');
        }
        try{AcademicNoticePaymentRead::directReceipts($members,$g['moves'],$g['payments'],$g['alloc'],true);}
        catch(RuntimeException $e){throw new DomainException('DIRECT_RECEIPTS_NOT_RECONCILED',0,$e);}
        $out=[];
        foreach($g['moves'] as $m){
            $from=(int)$m['ID_INSC_DESTI'];$available=PackFinalPlan::cents($m['IMPORT']);
            foreach($delta as $to=>$v){
                if($v>=0||$delta[$from]<=0||$available<=0)continue;
                $n=min(-$v,$available,$delta[$from]);$available-=$n;$delta[$from]-=$n;$delta[$to]+=$n;
                $out[]=['from'=>$from,'to'=>$to,'cents'=>$n,'root'=>$m['UUID_MOVEMENT'],'invoice'=>$invoice];
            }
        }
        PackFinalPlan::check(!array_filter($delta),'REALLOCATION_NOT_CONSERVED');
        return $out;
    }

    /** Verify immutable origin graph plus exact additive movements and edges.
     * This is not a new receipt, allocation, refund, invoice or fiscal line. */
    static function verify(array $case,array $g,array $created):void{
        PackFinalPlan::check($g['immutable']===$case['fiscal_sha256'],'FISCAL_DOCUMENT_OR_PAYMENT_DRIFT');
        $new=array_column($created,'uuid');$orig=[];$actual=[];$edges=[];
        PackFinalPlan::check(count($new)===count($created)&&count(array_unique($new))===count($new),'TRANSFER_UUID_DUPLICATE');
        $hash=PackFinalPlan::hash($case);
        foreach($g['moves'] as $m){
            if(in_array($m['UUID_MOVEMENT'],$new,true))$actual[$m['UUID_MOVEMENT']]=$m;
            else $orig[]=$m;
        }
        PackFinalPlan::check(PackFinalPlan::hash($orig)===$case['original_movements_sha256']&&count($actual)===count($created),'ORIGINAL_MOVEMENT_DRIFT');
        foreach($g['edges'] as $e){
            PackFinalPlan::check(in_array($e['UUID_MOVEMENT'],$new,true),'ORIGINAL_PROVENANCE_DRIFT');
            $edges[$e['UUID_MOVEMENT']][]=$e;
        }
        PackFinalPlan::check(count($created)===count($case['transfers']),'TRANSFER_COUNT');
        $held=[];foreach($case['lines'] as $l)$held[$l['id']]=$l['before_pagament_cents'];
        foreach($created as $i=>$c){
            $t=$case['transfers'][$i];$m=$actual[$c['uuid']]??[];$e=$edges[$c['uuid']]??[];
            PackFinalPlan::check(($m['MOVEMENT_TYPE']??null)==='INTERNAL_TRANSFER'&&(int)$m['ID_INSC_ORIGEN']===$t['from']&&(int)$m['ID_INSC_DESTI']===$t['to']
                &&PackFinalPlan::cents($m['IMPORT'])===$t['cents']&&$m['SOURCE_UUID_FACTURA']===$t['invoice']&&$m['DESTINATION_UUID_FACTURA']===$t['invoice']
                &&$m['UUID_PAYMENT']===null&&$m['UUID_FACTURA']===null&&($m['UUID_CREDIT']??null)===null&&($m['ID_FACTURA_LINIA']??null)===null
                &&($m['IDEMPOTENCY_KEY']??null)==='PACK-NORM:'.$hash.':'.$i&&($m['CORRELATION_ID']??null)==='PACK-NORM:'.$hash
                &&(int)($m['ORDRE']??0)===$i+1&&($m['CURRENCY']??null)==='EUR'&&($m['REVERSES_UUID_MOVEMENT']??null)===null&&count($e)===1&&$e[0]['UUID_SOURCE_MOVEMENT']===$t['root']
                &&($e[0]['RELATION_TYPE']??null)==='CONSUMES'&&(int)($e[0]['ORDRE']??0)===1&&PackFinalPlan::cents($e[0]['IMPORT'])===$t['cents'],'TRANSFER_PROVENANCE_NOT_EXACT');
            $held[$t['from']]-=$t['cents'];$held[$t['to']]+=$t['cents'];
        }
        foreach($case['lines'] as $l)PackFinalPlan::check($held[$l['id']]===$l['proposed_pagament_cents'],'SIF_WEB_PAID_DIFFERENT');
    }

    static function executeTransfers(PDO $s,array $case,string $hash):array{
        $ids=array_column($case['lines'],'id');
        \Prisma\Sif\Service\SensitiveDiscountPaymentFence::lockAndAssertIds($s,$ids);
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($s,$ids);
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());$created=[];
        foreach($case['transfers'] as $i=>$t){
            $r=$repo->insertOrReuseInternalTransfer($s,[
                'idempotency_key'=>'PACK-NORM:'.$hash.':'.$i,'order'=>$i+1,'id_insc_origin'=>$t['from'],'id_insc_destination'=>$t['to'],
                'amount'=>PackFinalPlan::money($t['cents']),'currency'=>'EUR','correlation_id'=>'PACK-NORM:'.$hash,
                'source_invoice'=>$t['invoice'],'destination_invoice'=>$t['invoice'],'notes'=>'Final pack commercial normalization',
            ],[$t['root']=>$t['cents']]);
            $created[]=['uuid'=>$r['uuid_movement']];
        }
        return $created;
    }
}

