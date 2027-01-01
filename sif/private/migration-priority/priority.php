<?php
declare(strict_types=1);
// A dedicated observation lane. No capability to apply, issue, or take payment.
final class MigrationPriority
{
    const FORMAT='PRISMA_MIGRATION_OPERATIONAL_PRIORITY_V1';
    const MAX=200;
    // Do not infer settlement from status alone. Closed with debt, uncertain
    // money, or unknown states remain in the priority lane. D alone is not debt evidence.
    const FILTER="(`INSC CURS` IS NULL OR UPPER(`INSC CURS`) NOT IN ('C','X','D') OR (UPPER(`INSC CURS`)<>'D' AND (A_PAGAR IS NULL OR PAGAMENT IS NULL OR A_PAGAR<0 OR PAGAMENT<0 OR A_PAGAR<>PAGAMENT)))";
    const INTENTS="(STATUS IS NULL OR STATUS<>'PROCESSED')";
    static function need(bool $ok,string $code):void{if(!$ok)throw new DomainException($code);}
    static function id(mixed $v):int{
        self::need((is_int($v)||is_string($v))&&preg_match('/^[1-9][0-9]{0,9}$/D',(string)$v)===1,'PRIORITY_ID');return (int)$v;
    }
    static function read(PDO $d,string $sql,array $args=[]):array{return MigrationCoverageSupport::read($d,$sql,$args);}
    static function cfg(array $c):void{
        self::need(($c['environment']??null)==='production'&&is_string($c['run']??null)&&preg_match('/^[A-Za-z0-9._-]{12,80}$/D',$c['run'])===1&&!str_contains($c['run'],'..'),'PRIORITY_CONFIG');
        self::need(is_int($c['budget_seconds']??null)&&$c['budget_seconds']>=1&&$c['budget_seconds']<=12&&is_int($c['max_steps']??null)&&$c['max_steps']>=1&&$c['max_steps']<=20,'PRIORITY_BUDGET');
        self::need(is_array($c['ca']??null)&&!array_diff(array_keys($c['ca']),['gestio','web','factures']),'PRIORITY_CA');
        foreach($c['ca'] as $ca)self::need(is_string($ca),'PRIORITY_CA');
    }
    static function next(array $db,int $cursor):?int{
        $ids=[];
        foreach(['gestio','web'] as $role){
            $r=self::read($db[$role],'SELECT IDPAG FROM inscripcions WHERE IDPAG>? AND '.self::FILTER.' ORDER BY IDPAG LIMIT 1',[$cursor]);
            if($r)$ids[]=self::id($r[0]['IDPAG']);
        }
        $r=self::read($db['factures'],'SELECT IDPAG FROM redsys_payment_intent WHERE IDPAG>? AND '.self::INTENTS.' ORDER BY IDPAG LIMIT 1',[$cursor]);
        if($r)$ids[]=self::id($r[0]['IDPAG']);
        $r=self::read($db['factures'],"SELECT IDPAG FROM payment_transaction WHERE IDPAG>? AND (ESTAT IS NULL OR ESTAT<>'CONFIRMED') ORDER BY IDPAG LIMIT 1",[$cursor]);
        if($r)$ids[]=self::id($r[0]['IDPAG']);
        return $ids?min($ids):null;
    }
    static function noKey(array $db):array{
        $out=[];
        foreach(['gestio','web'] as $role)$out[$role]=(int)self::read($db[$role],'SELECT COUNT(*) n FROM inscripcions WHERE (IDPAG IS NULL OR IDPAG<=0) AND '.self::FILTER)[0]['n'];
        $out['intents']=(int)self::read($db['factures'],'SELECT COUNT(*) n FROM redsys_payment_intent WHERE (IDPAG IS NULL OR IDPAG<=0) AND '.self::INTENTS)[0]['n'];
        $out['payments']=(int)self::read($db['factures'],"SELECT COUNT(*) n FROM payment_transaction WHERE (IDPAG IS NULL OR IDPAG<=0) AND (ESTAT IS NULL OR ESTAT<>'CONFIRMED')")[0]['n'];
        return $out;
    }
    static function members(PDO $d,int $id,array $cols):array{
        return self::read($d,'SELECT '.implode(',',array_map([MigrationCoverage::class,'id'],$cols)).' FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT '.(self::MAX+1),[$id]);
    }
    static function classify(array $g,array $w,array $cols):array{
        $codes=[];$ids=[];$families=[];$paid=0;$pack=false;$active=0;
        if(count($g)>self::MAX||count($w)>self::MAX)return ['codes'=>['COHORT_TOO_LARGE'],'members'=>[],'families'=>[],'paid'=>0,'active'=>0,'pack'=>false];
        $by=[];
        foreach(['GESTIO'=>$g,'WEB'=>$w] as $role=>$rows){
            foreach($rows as $r){
                $id=self::id($r['ID']);$ids[$id]=true;
                self::need(!isset($by[$role][$id]),'PRIORITY_DUPLICATE_ID');
                $by[$role][$id]=MigrationInitialSource::digest($r,$cols);
                $state=strtoupper((string)$r['INSC CURS']);
                if($state==='D')continue;
                if(!in_array($state,['0','1','C','X'],true))$codes['UNKNOWN_STATE']=true;
                if(in_array($state,['0','1'],true))$active++;
                try{
                    $a=MigrationCoverageSupport::cents($r['A_PAGAR']);$p=MigrationCoverageSupport::cents($r['PAGAMENT']);
                    if($a<0||$p<0||$p>$a)$codes['MONEY_REVIEW']=true;
                    if($p>0)$paid++;
                }catch(DomainException){$codes['MONEY_REVIEW']=true;}
                $f=$r['FACTURA_RELACIONADA'];
                if($f!==null&&(string)$f!==''&&(string)$f!=='0'){
                    try{$families[self::id($f)]=true;}catch(DomainException){$codes['FAMILY_INVALID']=true;}
                }
                $pack=$pack||strtoupper((string)$r['TIPUS_INSC'])==='P'||stripos((string)$r['OBSERVACIONS'],'PACK|')!==false;
            }
        }
        foreach($ids as $id=>$_){
            if(!isset($by['GESTIO'][$id]))$codes['WEB_ONLY_NATIVE_OR_REVIEW']=true;
            elseif(!isset($by['WEB'][$id]))$codes['WEB_COUNTERPART_MISSING']=true;
            elseif($by['GESTIO'][$id]!==$by['WEB'][$id])$codes['WEB_SOURCE_TARGET_DRIFT']=true;
        }
        if(!$ids)$codes['NO_WEB_COHORT']=true;
        if($paid&&!$families)$codes['PAID_WITHOUT_LEGACY_FAMILY']=true;
        return ['codes'=>array_keys($codes),'members'=>array_keys($ids),'families'=>array_keys($families),'paid'=>$paid,'active'=>$active,'pack'=>$pack];
    }
    static function reportFamily(array $db,int $id,array $cols,bool $clockMatch):array{
        $g=self::members($db['gestio'],$id,$cols);$w=self::members($db['web'],$id,$cols);
        $r=self::classify($g,$w,$cols);$codes=$r['codes'];$docs=[];$missing=[];$pending=0;
        if(!$clockMatch)$codes[]='SESSION_CLOCK_REVIEW';
        if(!in_array('COHORT_TOO_LARGE',$codes,true)){
            // Full original invoice family (not one arbitrary invoice ID).
            foreach($r['families'] as $family){
                $found=self::read($db['gestio'],'SELECT id,num,import,E_FACT,generada,factura_relacionada FROM factures WHERE factura_relacionada=? ORDER BY id LIMIT '.(self::MAX+1),[$family]);
                if(!$found){$codes[]='LEGACY_FAMILY_NOT_FOUND';continue;}
                if(count($found)>self::MAX||count($docs)+count($found)>self::MAX){$codes[]='DOCUMENT_FAMILY_TOO_LARGE';break;}
                $ids=array_map(fn($v)=>self::id($v['id']),$found);
                $coverage=MigrationCoverageSupport::coverage($db['factures'],$ids);
                $pendingRows=MigrationCoverageSupport::groups(MigrationCoverageSupport::in($db['factures'],'SELECT source_id,original_reference,family_id,original_amount,status FROM historical_pending_issue WHERE source_id IN',$ids),'source_id');
                foreach($found as $original){
                    $source=self::id($original['id']);$class=MigrationCoverage::fiscalClass($original,$coverage[$source]??[],$pendingRows[$source]??[],true);
                    $docs[$source]=$class;
                    if($class==='PENDING_ISSUE_MATCH'){$pending++;$codes[]='PENDING_ISSUE_REVIEW';continue;}
                    if($class!=='ORIGIN_CLAIM_MATCH'){$missing[]=$source;$codes[]='DOCUMENT_DEPENDENCY_REVIEW';continue;}
                    $uuid=$coverage[$source][0]['UUID_FACTURA'];
                    $rel=self::read($db['factures'],"SELECT ID FROM fact_rels WHERE UUID_FACTURA=? AND SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND SOURCE_ID=? AND RELATION_TYPE='HISTORIC_LINK' AND FACTURA_RELACIONADA=? LIMIT 2",[$uuid,$source,$family]);
                    if(count($rel)!==1)$codes[]='HISTORIC_BRIDGE_REVIEW';
                    // Fiscal coverage is not payment coverage nor proof of native ownership.
                    $members=self::read($db['factures'],"SELECT SOURCE_ID,IDPAG FROM fact_rels WHERE UUID_FACTURA=? AND SOURCE_TYPE='INSCRIPCIO' AND RELATION_TYPE='ORIGIN' LIMIT ".(self::MAX+1),[$uuid]);
                    if(!$members||count($members)>self::MAX)$codes[]='ORIGIN_MEMBER_LINK_REVIEW';
                    else foreach($members as $m)if((string)$m['IDPAG']!==(string)$id||!in_array((int)$m['SOURCE_ID'],$r['members'],true))$codes[]='SHARED_OR_FOREIGN_MEMBER_REVIEW';
                }
            }
        }
        $payments=(int)self::read($db['factures'],'SELECT COUNT(*) n FROM payment_transaction WHERE IDPAG=?',[$id])[0]['n'];
        $intents=(int)self::read($db['factures'],'SELECT COUNT(*) n FROM redsys_payment_intent WHERE IDPAG=? AND '.self::INTENTS,[$id])[0]['n'];
        $allocations=0;$funds=0;
        if($payments){
            $allocations=(int)self::read($db['factures'],'SELECT COUNT(*) n FROM payment_allocation a JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT WHERE p.IDPAG=?',[$id])[0]['n'];
            $funds=(int)self::read($db['factures'],'SELECT COUNT(*) n FROM enrollment_fund_movement m JOIN payment_transaction p ON p.UUID_PAYMENT=m.UUID_PAYMENT WHERE p.IDPAG=?',[$id])[0]['n'];
        }
        if($r['paid']||$payments){
            $codes[]='ECONOMIC_PROVENANCE_REVIEW'; // Never equate legacy payment or SIF row count with settlement.
            if(!$payments)$codes[]='PAYMENT_BY_IDPAG_NOT_OBSERVED';
            else {
                if(!$allocations)$codes[]='ALLOCATION_BY_IDPAG_NOT_OBSERVED';
                if(!$funds)$codes[]='FUND_BY_IDPAG_NOT_OBSERVED';
            }
        }
        if($intents)$codes[]='INTENT_REVIEW_NO_BANK_QUERY';
        $packStatus=null;
        if($r['pack']){
            $p=PackFinalReader::inspect($db,$id,[]);
            $packStatus=$p['status'];
            if(!in_array($packStatus,['ALREADY_NORMALIZED','PRESERVE_HISTORY','EXCLUDED_DUPLICATES'],true))$codes[]='PACK_REVIEW';
        }
        $codes=array_values(array_unique($codes));sort($codes,SORT_STRING);
        // Only private identities and reason codes. No personal or financial data, no runnable commands.
        return ['idpag'=>$id,'members'=>$r['members'],'family_ids'=>$r['families'],'document_classes'=>$docs,'document_ids_review'=>$missing,
            'pending_originals'=>$pending,'payment_rows'=>$payments,'allocation_rows'=>$allocations,'fund_rows'=>$funds,'nonprocessed_intents'=>$intents,'pack_status'=>$packStatus,'reasons'=>$codes,
            'assessment'=>$codes?'REVIEW_REQUIRED':'OBSERVED_NO_HOLD_IN_SCOPE','apply_authorized'=>false];
    }
    static function countResult(array &$counts,array $r):void{
        $counts['families']++;$counts[$r['reasons']?'review':'observed']++;
        if($r['document_ids_review'])$counts['document_families']++;
        if(in_array('ECONOMIC_PROVENANCE_REVIEW',$r['reasons'],true))$counts['economic_families']++;
        if(in_array('PACK_REVIEW',$r['reasons'],true))$counts['pack_families']++;
        if($r['nonprocessed_intents'])$counts['intent_families']++;
        foreach($r['reasons'] as $code)$counts['reasons'][$code]=($counts['reasons'][$code]??0)+1;
    }
    static function counts():array{return ['families'=>0,'review'=>0,'observed'=>0,'document_families'=>0,'economic_families'=>0,'pack_families'=>0,'intent_families'=>0,'reasons'=>[]];}
    static function report(array $s,string $status,?string $code=null):array{
        return ['format'=>self::FORMAT,'environment'=>'production','run'=>$s['run'],'status'=>$status,'counts'=>$s['counts'],'no_key'=>$s['no_key'],
            'assessment'=>$status!=='FINISHED'?'INCOMPLETE':($s['counts']['review']||array_sum($s['no_key'])?'REVIEW_REQUIRED':'OBSERVED_NO_HOLD_IN_SCOPE'),
            'go'=>'NO_GO','apply_authorized'=>false,'database_writes'=>0,'historical_archive_complete'=>false,'global_snapshot'=>false,
            'code'=>$code,'updated_at'=>gmdate('c')];
    }
}
