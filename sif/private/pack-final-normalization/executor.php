<?php
declare(strict_types=1);
require_once __DIR__.'/reconcile.php';

final class PackFinalExecutor
{
    const FORMAT='PACK_FINAL_EXECUTION_V1';
    static function previewRows(string $root,array $report):array{
        $op=PackFinalPlan::scopeMode($report)===PackFinalPlan::OPERATIONAL;$pass=$op?1:2;
        PackFinalPlan::check(($report['format']??null)===PackFinalPlan::FORMAT&&($report['status']??null)==='FINISHED'
            &&($op?(($report['single_pass_operational']??null)===true&&($report['stable_two_passes']??null)===false):($report['stable_two_passes']??null)===true)
            &&($report['pass']??null)===$pass&&($report['database_writes']??null)===0,'PREVIEW_NOT_STABLE');
        $chain=PackFinalPlan::hash([str_repeat('0',64),$report['no_idpag']]);$last=0;$rows=[];
        for($i=1;$i<=$report['detail_pages'];++$i){
            $p=MigrationPreparation::read($root.'/pass-'.$pass.'/page-'.sprintf('%06d',$i).'.json',16777216);
            PackFinalPlan::check($p['page']===$i&&$p['sha256']===PackFinalPlan::hash($p['rows']),'PREVIEW_PAGE_HASH');
            foreach($p['rows'] as $r){
                PackFinalPlan::check(is_int($r['idpag'])&&$r['idpag']>$last,'PREVIEW_PAGE_ORDER');
                $last=$r['idpag'];$chain=PackFinalPlan::hash([$chain,$r]);$rows[]=$r;
            }
            PackFinalPlan::check($last===$p['through_idpag'],'PREVIEW_PAGE_CURSOR');
        }
        PackFinalPlan::check($last===$report['last_idpag']&&$chain===$report['preview_chain_sha256'],'PREVIEW_CHAIN_HASH');
        return $rows;
    }
    /** A new/removed IDPAG during the supposed frozen window invalidates
     * the sealed census. Never report success over only a stale subset. */
    static function assertCensus(array $db,array $preview,array $noKey,bool $operational=false):void{
        $cursor=0;$actual=[];
        do{
            $ids=array_values(array_unique(array_merge(PackFinalReader::census($db['gestio'],$cursor,$operational),PackFinalReader::census($db['web'],$cursor,$operational))));
            sort($ids,SORT_NUMERIC);$ids=array_slice($ids,0,$operational?50:PackFinalPlan::PAGE);
            if(!$ids)break;
            foreach($ids as $id){PackFinalPlan::check(count($actual)<count($preview)&&$id===$preview[count($actual)]['idpag'],'SEALED_CENSUS_CHANGED');$actual[]=$id;}
            $cursor=end($ids);
        }while(true);
        PackFinalPlan::check(count($actual)===count($preview)&&$noKey===['gestio'=>PackFinalReader::noKey($db['gestio'],$operational),'web'=>PackFinalReader::noKey($db['web'],$operational)],'SEALED_CENSUS_CHANGED');
    }
    static function compile(array $db,array $p,array $fees,array $cols,bool $operational=false):array{
        if($operational&&!PackFinalPlan::operationalCandidate($p)){
            $status=in_array($p['status'],['ALREADY_NORMALIZED','PRESERVE_HISTORY','EXCLUDED_DUPLICATES','DEFERRED_HISTORICAL_MEMBERS','DEFERRED_INACTIVE_PACK'],true)?$p['status']
                :(($p['status']==='REVIEW_FISCAL_OR_PAYMENT'||($p['code']??null)==='OPERATIONAL_PACK_LEGACY_EVIDENCE')?'DEFERRED_FISCAL_REVIEW':'REVIEW');
            return ['idpag'=>$p['idpag'],'status'=>$status,'reason'=>$p['code']??$p['status']];
        }
        if(!isset($p['lines']))return ['idpag'=>$p['idpag'],'status'=>$p['status'],'reason'=>$p['code']??null];
        // Never start a second normalization over an existing journal. Its own
        // sealed run must be reconciled, including if its ACK was interrupted.
        foreach(['web','factures'] as $name)if(PackFinalReconciliation::table($db[$name],'pack_final_normalization_journal')&&self::journal($db[$name],$p['idpag'])!==null)
            return ['idpag'=>$p['idpag'],'status'=>'REVIEW','reason'=>'PREVIOUS_NORMALIZATION_RECONCILE_ORIGINAL_RUN'];
        try{
            $fresh=PackFinalReader::inspect($db,$p['idpag'],$fees,$operational);
            PackFinalPlan::check($fresh===$p,'PREVIEW_CASE_DRIFT');
            $p['web_proof']=PackFinalReconciliation::webProof($db,$p,$cols,false);
            [$p,$g]=self::fiscalPlan($db,$p);
            if($operational){
                PackFinalPlan::check(!$g['inv']&&!$g['payments']&&!$g['moves']&&!$g['intents']&&!$p['transfers'],'OPERATIONAL_PACK_FISCAL_DEPENDENCY');
                self::operationalFence($db,$p);
            }
            $p['status']='READY';return $p;
        }catch(DomainException $e){return ['idpag'=>$p['idpag'],'status'=>'REVIEW','reason'=>$e->getMessage()];}
    }
    /** Shared read-only fiscal preflight. DEV observation can exercise this
     * without implying a production original claim or authorizing writing. */
    static function fiscalPlan(array $db,array $p):array{
        PackFinalPlan::check($p['totals']['fees_cents']===0||$p['totals']['before_pending_cents']===0,'UNPAID_FEE_CHECKOUT_REVIEW');
        $g=PackFinalReconciliation::graph($db['factures'],$p);
        if(!$g['inv']){
            foreach(PackFinalReader::cohort($db['gestio'],$p['idpag']) as $row){
                if(PackFinalPlan::state($row)==='D')continue;
                PackFinalPlan::check(in_array($row['FACTURA_RELACIONADA'],[null,'','0'],true)&&$row['DATA_PAG']===null&&$row['FORMA_PAGAMENT_PRESENT']==='0','LEGACY_PAYMENT_OR_INVOICE_NOT_RECONSTRUCTED');
            }
        }
        $p['transfers']=PackFinalReconciliation::transfers($p,$g);
        $p['fiscal_sha256']=$g['immutable'];$p['original_movements_sha256']=PackFinalPlan::hash($g['moves']);
        return [$p,$g];
    }
    /** No new receipt can be inferred from absent member links. Check direct
     * family identity as well, both at prepare and again under writer freeze. */
    static function operationalFence(array $db,array $case):void{
        PackFinalPlan::check(PackFinalPlan::activeOnly($case),'OPERATIONAL_PACK_ACTIVE_ONLY');
        $id=$case['idpag'];$s=$db['factures'];
        foreach(['fact_rels','payment_transaction','redsys_payment_intent','redsys_notifications'] as $table)
            PackFinalPlan::check(!PackFinalReconciliation::rows($s,'SELECT IDPAG FROM '.$table.' WHERE IDPAG=? LIMIT 1',[$id]),'OPERATIONAL_PACK_DIRECT_EVIDENCE');
        foreach(PackFinalReader::cohort($db['gestio'],$id) as $row){
            if(PackFinalPlan::state($row)==='D')continue;
            PackFinalPlan::check(PackFinalPlan::active(PackFinalPlan::state($row)),'OPERATIONAL_PACK_ACTIVE_ONLY');
            PackFinalPlan::check(in_array($row['FACTURA_RELACIONADA'],[null,'','0'],true)&&$row['DATA_PAG']===null&&$row['FORMA_PAGAMENT_PRESENT']==='0'
                &&PackFinalPlan::cents($row['PAGAMENT'])===0,'OPERATIONAL_PACK_LEGACY_EVIDENCE');
        }
    }
    static function journal(PDO $d,int $id,bool $lock=false):?array{
        $r=PackFinalReconciliation::rows($d,'SELECT * FROM pack_final_normalization_journal WHERE idpag=?'.($lock?' FOR UPDATE':''),[$id]);
        PackFinalPlan::check(count($r)<=1,'JOURNAL_DUPLICATE');
        return $r[0]??null;
    }
    static function insert(PDO $d,int $id,string $plan,string $case,string $payload,string $state):void{
        $q=$d->prepare('INSERT INTO pack_final_normalization_journal (idpag,plan_sha256,case_sha256,payload,state) VALUES (?,?,?,?,?)');
        $q->execute([$id,$plan,$case,$payload,$state]);
    }
    static function assertJournal(array $j,string $plan,string $hash,array $states):array{
        PackFinalPlan::check($j['plan_sha256']===$plan&&$j['case_sha256']===$hash&&in_array($j['state'],$states,true),'JOURNAL_OTHER_PLAN');
        $p=json_decode($j['payload'],true,128,JSON_THROW_ON_ERROR);
        PackFinalPlan::check(is_array($p),'JOURNAL_PAYLOAD');return $p;
    }
    static function canonical(array $a):array {
        if(!array_is_list($a))ksort($a,SORT_STRING);
        foreach($a as &$v)if(is_array($v))$v=self::canonical($v);
        return $a;
    }
    static function samePayload(array $a,array $b):bool{return self::canonical($a)===self::canonical($b);}
    static function payload(array $case,array $created):string{
        $lines=[];
        foreach($case['lines'] as $i=>$l)$lines[]=[
            'id'=>$l['id'],'ordinal'=>$i+1,'base_cents'=>$l['base_cents'],'fee_cents'=>$l['fee_cents'],
            'net_cents'=>$l['after_a_pagar_cents'],'observations_sha256'=>$case['web_proof'][$i]['observations_sha256'],
        ];
        return json_encode(['pack_id'=>$case['pack_id'],'lines'=>$lines,'transfers'=>$created],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
    }
    static function proof(array $db,array $c,array $cols,bool $after,bool $lock=false):void{
        PackFinalPlan::check(PackFinalReconciliation::webProof($db,$c,$cols,$after,$lock)===$c['web_proof'],'SEALED_WEB_PRECONDITION');
        $original=PackFinalReader::cohort($db['gestio'],$c['idpag']);
        $scope=PackFinalPlan::scope($original,$original,($c['operational']??false)===true);
        PackFinalPlan::check($scope['status']==='ACTIVE'&&$scope['history_ids']===($c['history_ids']??[]),'SEALED_COHORT_PRECONDITION');
        $op=($c['operational']??false)===true;
        $legacy=PackFinalReader::catalog($db['gestio'],$scope['rows'],$op);$current=PackFinalReader::catalog($db['web'],$scope['rows'],$op);
        PackFinalPlan::check(PackFinalReader::equivalent($legacy,$current,$op)&&PackFinalPlan::hash([$legacy,$current])===$c['historical_catalog_sha256'],'SEALED_CATALOG_PRECONDITION');
    }
    /** SIF first, WEB second, SIF acknowledgement last. A crash can only
     * leave a durable SIF_PREPARED or WEB_APPLIED journal; exact plan resumes. */
    static function apply(array $db,array $c,array $cols,string $plan):void{
        $id=$c['idpag'];$hash=PackFinalPlan::hash($c);$w=$db['web'];$s=$db['factures'];
        PackFinalPlan::check($w->inTransaction()&&$s->inTransaction(),'APPLY_TRANSACTION');
        $wj=self::journal($w,$id,true);$sj=self::journal($s,$id,true);
        PackFinalPlan::check($wj===null||$sj!==null,'WEB_WITHOUT_SIF_JOURNAL');
        self::proof($db,$c,$cols,$wj!==null,true);
        if($sj){
            $p=self::assertJournal($sj,$plan,$hash,['SIF_PREPARED','ACK']);
            $created=$p['transfers'];
            PackFinalPlan::check(self::samePayload($p,json_decode(self::payload($c,$created),true)),'SIF_JOURNAL_PAYLOAD_CHANGED');
            PackFinalPlan::check($sj['state']!=='ACK'||$wj!==null,'ACK_WITHOUT_WEB');
        }else{
            $g=PackFinalReconciliation::graph($s,$c);
            PackFinalPlan::check($g['immutable']===$c['fiscal_sha256']&&PackFinalPlan::hash($g['moves'])===$c['original_movements_sha256']
                &&PackFinalReconciliation::transfers($c,$g)===$c['transfers'],'SEALED_FISCAL_PRECONDITION');
            $created=$c['transfers']?PackFinalReconciliation::executeTransfers($s,$c,$hash):[];
            self::insert($s,$id,$plan,$hash,self::payload($c,$created),'SIF_PREPARED');
        }
        PackFinalReconciliation::verify($c,PackFinalReconciliation::graph($s,$c),$created);
        $s->commit();
        // Keep the WEB rows locked across the SIF commit. After a crash the
        // journal proves which exact movements already exist; do not reinsert.
        if($wj){
            $p=self::assertJournal($wj,$plan,$hash,['WEB_APPLIED']);
            PackFinalPlan::check(self::samePayload($p,json_decode(self::payload($c,$created),true)),'WEB_JOURNAL_PAYLOAD_CHANGED');
        }else{
            foreach($c['lines'] as $l){
                if($l['before_a_pagar_cents']===$l['after_a_pagar_cents']&&$l['before_pagament_cents']===$l['proposed_pagament_cents'])continue;
                $q=$w->prepare('UPDATE inscripcions SET A_PAGAR=?,PAGAMENT=?,antibug=antibug WHERE ID=? AND IDPAG=? AND A_PAGAR=? AND PAGAMENT=?');
                $q->execute([PackFinalPlan::money($l['after_a_pagar_cents']),PackFinalPlan::money($l['proposed_pagament_cents']),$l['id'],$id,
                    PackFinalPlan::money($l['before_a_pagar_cents']),PackFinalPlan::money($l['before_pagament_cents'])]);
                PackFinalPlan::check($q->rowCount()===1,'WEB_UPDATE_CAS');
            }
            self::proof($db,$c,$cols,true,true);
            self::insert($w,$id,$plan,$hash,self::payload($c,$created),'WEB_APPLIED');
        }
        $w->commit();
        $s->beginTransaction();
        $j=self::journal($s,$id,true);
        PackFinalPlan::check($j!==null,'SIF_JOURNAL_MISSING');
        $ack=self::assertJournal($j,$plan,$hash,['SIF_PREPARED','ACK']);
        PackFinalPlan::check(self::samePayload($ack,json_decode(self::payload($c,$created),true)),'SIF_JOURNAL_PAYLOAD_CHANGED');
        PackFinalReconciliation::verify($c,PackFinalReconciliation::graph($s,$c),$created);
        $q=$s->prepare("UPDATE pack_final_normalization_journal SET state='ACK' WHERE idpag=? AND plan_sha256=? AND case_sha256=? AND state='SIF_PREPARED'");
        $q->execute([$id,$plan,$hash]);$s->commit();
    }
    static function reconcile(array $db,array $c,array $cols,string $plan):void{
        $hash=PackFinalPlan::hash($c);$id=$c['idpag'];
        $w=self::journal($db['web'],$id);$s=self::journal($db['factures'],$id);
        PackFinalPlan::check($w!==null&&$s!==null,'NORMALIZATION_NOT_APPLIED');
        $p=self::assertJournal($w,$plan,$hash,['WEB_APPLIED']);$q=self::assertJournal($s,$plan,$hash,['ACK']);
        PackFinalPlan::check(self::samePayload($p,$q)&&self::samePayload($p,json_decode(self::payload($c,$p['transfers']),true)),'JOURNAL_RECONCILIATION');
        self::proof($db,$c,$cols,true);
        PackFinalReconciliation::verify($c,PackFinalReconciliation::graph($db['factures'],$c),$p['transfers']);
    }
}

