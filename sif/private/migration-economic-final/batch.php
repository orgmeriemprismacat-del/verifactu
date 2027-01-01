<?php
declare(strict_types=1);
require_once __DIR__.'/legacy-source.php';
/** Private sealed batches. No SQL or generic INSERT descriptions accepted. */
final class EconomicFinalBatch
{
    const FORMAT='PRISMA_HISTORICAL_ECONOMIC_BATCH_V1';
    const OPERATIONAL_FORMAT='PRISMA_OPERATIONAL_ECONOMIC_BATCH_V1';
    const MAX=100;
    static function operational(array $b):bool{return ($b['format']??null)===self::OPERATIONAL_FORMAT;}
    static function need(bool $ok,string $why):void{MigrationEconomic::check($ok,$why);}
    static function digest(mixed $v):string{return MigrationEconomic::hash($v);}
    static function layout(array $b):array{
        $op=self::operational($b);
        MigrationEconomic::keys($b,['format','environment','snapshot','prior_plans',$op?'document_manifests':'audit_report','reviewed_proofs']);
        self::need(($op||$b['format']===self::FORMAT)&&$b['environment']==='production'&&MigrationEconomic::hex($b['snapshot'])
            &&($op||MigrationEconomic::hex($b['audit_report']))&&is_array($b['prior_plans'])&&array_is_list($b['prior_plans'])
            &&count($b['prior_plans'])>=($op?1:7)&&count($b['prior_plans'])<=7&&count(array_unique($b['prior_plans']))===count($b['prior_plans']),'FINAL_BATCH_CHAIN');
        if($op){
            $m=$b['document_manifests'];
            self::need(is_array($m)&&array_is_list($m)&&count($m)<=self::MAX,'PRIORITY_MANIFESTS');
            foreach($m as $h)self::need(MigrationEconomic::hex($h),'PRIORITY_MANIFESTS');
            self::need(count($m)===count(array_unique($m)),'PRIORITY_MANIFESTS');
        }
        foreach($b['prior_plans'] as $h)self::need(MigrationEconomic::hex($h),'FINAL_BATCH_CHAIN');
        $proofs=$b['reviewed_proofs'];
        self::need(is_array($proofs)&&array_is_list($proofs)&&count($proofs)>0&&count($proofs)<=self::MAX,'FINAL_BATCH_SIZE');
        foreach($proofs as $h)self::need(MigrationEconomic::hex($h),'FINAL_BATCH_PROOF');
        self::need(count(array_unique($proofs))===count($proofs),'FINAL_DUPLICATE_PROOF');
        return $b;
    }
    static function proof(array $p,string $h):array{
        if(EconomicLegacySource::isProof($p))return EconomicLegacySource::proof($p,$h);
        MigrationEconomic::keys($p,['format','reviewed','reviewer','reviewed_at','original_artifact','artifact_kind','decision']);
        self::need(MigrationEconomic::hex($h)&&$p['format']===MigrationEconomic::PROOF_FORMAT&&$p['reviewed']===true
            &&is_string($p['reviewer'])&&trim($p['reviewer'])!==''&&strlen($p['reviewer'])<=120&&MigrationEconomic::timestamp($p['reviewed_at'])
            &&MigrationEconomic::hex($p['original_artifact'])&&is_array($p['decision']),'FINAL_ORIGINAL_REVIEW');
        return $p;
    }
    /** Each receipt in a batch owns its actual reference. No ref aliases, synthetic bank references or pro-rata allocation. */
    static function eventKey(array $e):string{
        if(in_array($e['kind'],EconomicFinalReconstruction::KINDS,true))return EconomicFinalReconstruction::key($e);
        return $e['kind']==='BEFORE_PAYMENT'?'BEFORE_PAYMENT:'.$e['invoice']:MigrationDocumentPlan::key($e);
    }
    static function role(array $e):string{
        if(in_array($e['kind'],EconomicFinalReconstruction::KINDS,true))return EconomicFinalReconstruction::role($e['kind']);
        if(in_array($e['kind'],['PRICE','BRIDGE'],true)||($e['decision']['kind']??null)==='CHANGE')return 'web';
        self::need($e['kind']==='BEFORE_PAYMENT'||($e['kind']==='EVENT'&&in_array($e['decision']['kind']??null,['CHARGE','REFUND'],true)),'FINAL_SCOPE');
        return 'factures';
    }
    /** Ensure exact prior managed allocation totals are attributed by line and participant.
     * Each allocation belongs to a confirmed, journaled canonical historical CHARGE. */
    static function prior(array $alloc,array $roots,array $lineIds,string $invoice,?string $exclude=null):array{
        $per=[];$by=[];$dates=[];$seen=[];$lines=[];$keys=[];
        foreach($alloc as $a){
            $p=$a['UUID_PAYMENT'];if($p===$exclude)continue;
            $amt=MigrationEconomic::dbCents($a['IMPORT_ASSIGNAT']);
            self::need(MigrationEconomic::uuid($p)&&$a['UUID_FACTURA']===$invoice&&$a['TIPUS_ASSIGNACIO']==='INVOICE_PAYMENT'
                &&$a['ESTAT']==='CONFIRMED'&&$a['TIPUS_MOVIMENT']==='CHARGE'&&$a['SOURCE_CHANNEL']==='MIGRATION'
                &&is_string($a['IDEMPOTENCY_KEY'])&&str_starts_with($a['IDEMPOTENCY_KEY'],'MIG3|CHARGE|')
                &&($a['journal_type']??null)==='CHARGE'&&MigrationEconomic::hex($a['journal_evidence']??null)&&MigrationEconomic::hex($a['journal_body']??null)
                &&$amt>0&&!isset($per[$p]),'FINAL_PRIOR_ALLOCATION_OWNER');
            $per[$p]=$amt;$keys[$p]=$a['IDEMPOTENCY_KEY'];$dates[$a['DATA_MOVIMENT'].'|'.$amt]=true;
        }
        foreach($roots as $r){
            $p=$r['UUID_PAYMENT'];if($p===$exclude)continue;
            $l=(int)$r['ID_FACTURA_LINIA'];$u=$r['UUID_MOVEMENT'];$n=MigrationEconomic::dbCents($r['IMPORT']);
            self::need(MigrationEconomic::uuid($u)&&!isset($seen[$u])&&isset($per[$p],$lineIds[$l])&&$r['UUID_FACTURA']===$invoice
                &&is_string($r['IDEMPOTENCY_KEY'])&&str_starts_with($r['IDEMPOTENCY_KEY'],$keys[$p].'|ROOT|')
                &&$r['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION'&&$r['CURRENCY']==='EUR'&&$r['UUID_CREDIT']===null
                &&(int)$r['ID_INSC_DESTI']>0&&$n>0,'FINAL_PRIOR_ROOT_OWNER');
            $seen[$u]=true;$by[$p]=($by[$p]??0)+$n;
            $lines[$lineIds[$l]]=($lines[$lineIds[$l]]??0)+$n;
        }
        ksort($per);ksort($by);self::need($per===$by,'FINAL_PRIOR_ROOT_SUM');
        return ['invoice'=>array_sum($per),'line'=>$lines??[],'dates'=>$dates];
    }
    static function reserve(array $e,array &$s,bool $replay=false):void{
        $key=self::eventKey($e);
        self::need(!isset($s['keys'][$key]),'FINAL_BATCH_DUPLICATE');
        $s['keys'][$key]=true;
        if(in_array($e['kind'],['BEFORE_PAYMENT','BRIDGE',...EconomicFinalReconstruction::KINDS],true))return;
        if($e['kind']==='EVENT'&&$e['decision']['kind']==='CHANGE')return;
        // Replayed jobs still reserve the method/reference identity, but the
        // live allocations already account for their capacity.
        if($replay){
            $tmp=[];MigrationEconomic::reserve($e,$s['seen'],$tmp);return;
        }
        MigrationEconomic::reserve($e,$s['seen'],$s['taken']);
        if($e['kind']==='EVENT'){
            $a=$e['decision'];$total=[];
            foreach($a['parts'] as $p)$total[$p['invoice']]=($total[$p['invoice']]??0)+MigrationEconomic::cents($p['amount']);
            foreach($total as $i=>$n){
                $k=$a['date'].'|'.$n;self::need(!isset($s['date_parts'][$i][$k]),'FINAL_BATCH_SAME_DATE_AMOUNT');$s['date_parts'][$i][$k]=true;
            }
        }
    }
    /** Queue classifies originals, never declares a receipt settled. Only exact
     * explicit original evidence can be admitted to a subsequent reviewed batch. */
    static function queue(array $hints,array $counts,?callable $emit=null):array{
        self::need(count($hints)<=MigrationEconomic::MAX_SOURCE,'FINAL_CENSUS_LIMIT');
        $groups=[];$ids=[];$seen=[];$summary=[];$finished=[];$page=[];
        $finish=static function(array $g)use(&$summary,&$finished,&$page,$emit):void{
            $g['requires_original']=true;$g['apply_authorized']=false;
            $g['route']=$g['lane']==='REDSYS_ORDER'&&count($g['rows'])===1?'EXACT_MATCH_POSSIBLE_WITH_REVIEWED_RECEIPT':'REVIEW_EXPLICIT_PARTS';
            $c=$g['lane'];$summary[$c]['groups']=($summary[$c]['groups']??0)+1;$summary[$c]['invoices']=($summary[$c]['invoices']??0)+count($g['rows']);
            if(count($g['rows'])>1)$summary[$c]['shared_groups']=($summary[$c]['shared_groups']??0)+1;
            if($emit===null){$finished[]=$g;return;}
            $page[]=$g;if(count($page)===250){$emit($page);$page=[];}
        };
        foreach($hints as $r){
            self::need(is_array($r)&&isset($r['id'],$r['class'])&&array_key_exists('method',$r)&&array_key_exists('order_hint',$r),'FINAL_CENSUS_ROW');
            $i=MigrationEconomic::id($r['id']);self::need(!isset($ids[$i]),'FINAL_CENSUS_DUPLICATE');$ids[$i]=true;
            $class=$r['class'];$seen[$class]=($seen[$class]??0)+1;
            $method=strtolower(trim((string)$r['method']));
            if($class==='DOCUMENT_COVERAGE_REVIEW')$lane='DOCUMENT_COVERAGE';
            elseif($class==='REDSYS_SETTLEMENT_EVIDENCE_REQUIRED')$lane='REDSYS_ORDER';
            elseif($class==='EXISTING_ALLOCATION_REVIEW')$lane='EXISTING_ALLOCATION';
            elseif($class==='REFUND_EVIDENCE_REQUIRED'||MigrationEconomic::dbCents($r['amount'])<0)$lane='NEGATIVE_OR_REFUND_REVIEW';
            elseif(in_array($method,['tpv','redsys'],true))$lane='REDSYS_NO_ORDER';
            elseif(in_array($method,['caixa','bbva','bbva/caixa','la caixa','transferencia','transferència','transfer'],true))$lane='BANK_REFERENCE_REVIEW';
            else $lane='OTHER_ORIGINAL_REVIEW';
            $ref=$lane==='REDSYS_ORDER'?ltrim((string)$r['order_hint'],'0'):null;
            self::need($ref===null||preg_match('/^[1-9][0-9]{0,11}$/D',$ref)===1,'FINAL_CENSUS_ORDER');
            $row=['invoice'=>$i,'amount_hint'=>$r['amount'],'date_hint'=>$r['payment_date_hint']??null,'method_hint'=>$r['method']];
            if($ref===null){$finish(['lane'=>$lane,'reference_hint'=>null,'invoice_ids'=>[$i],'rows'=>[$row]]);continue;}
            $key='REDSYS_ORDER:'.$ref;
            $groups[$key]['lane']=$lane;$groups[$key]['reference_hint']=$ref;$groups[$key]['invoice_ids'][]=$i;$groups[$key]['rows'][]=$row;
        }
        foreach($seen as $c=>$n)self::need(($counts[$c]??null)===$n,'FINAL_CENSUS_COUNT');
        self::need(array_sum($seen)===count($hints),'FINAL_CENSUS_COUNT');
        self::need(count($hints)+($counts['NO_SETTLEMENT_HINT']??0)===$counts['source_rows'],'FINAL_CENSUS_COUNT');
        foreach($groups as $g)$finish($g);
        if($page&&$emit!==null)$emit($page);
        return ['summary'=>$summary,'groups'=>$finished];
    }
}


