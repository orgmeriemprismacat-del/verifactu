<?php
declare(strict_types=1);
/** Operational batches do not wait for global audit. Read-only, exact material
 * checks for the selected original documents; no changes to a sealed plan. */
final class EconomicPriorityDocuments
{
    static function need(bool $ok,string $why):void{EconomicFinalBatch::need($ok,$why);}
    static function proofScope(array $p,int $count):void{
        $kind=$p['decision']['kind']??null;
        // A future sealed document plan may contain a receipt, PRICE, CHANGE
        // or BRIDGE. Reserve all seven indexes before such an independent job.
        if(EconomicLegacySource::isProof($p)){self::need($count>=1,'PRIORITY_SEAL_DOCUMENT_CHAIN');return;}
        if(!in_array($kind,['BEFORE_PAYMENT','FUND_PARTITION','OPERATION_LINK','TEMPORAL_RESTORE'],true))
            self::need($count===FinalSifAudit::PLAN_COUNT,'PRIORITY_SEAL_DOCUMENT_CHAIN');
    }
    static function invoiceIds(array $p,array $logical):array{
        $a=$p['decision'];$k=$a['kind'];
        if($k==='MATCH_REDSYS'){$p=EconomicFinalOwners::matchRedsys($logical,$p);$a=$p['decision'];$k=$a['kind'];}
        if(in_array($k,['CHARGE','REFUND'],true)){
            $ids=array_column($a['parts'],'invoice');
            if($k==='REFUND')array_push($ids,$a['original'],$a['rectifier']);
        }elseif(in_array($k,['BEFORE_PAYMENT','BRIDGE','OPERATION_LINK'],true))$ids=[$a['invoice']];
        else $ids=[];
        foreach($ids as $i)MigrationEconomic::id($i);
        return array_values(array_unique($ids));
    }
    static function select(array $c,array $a,array $batch,array $descriptors,array $plans):array{
        $byHash=array_column($descriptors,null,'hash');$selected=[];$keys=[];
        foreach($batch['document_manifests'] as $h){
            self::need(isset($byHash[$h]),'PRIORITY_MANIFEST_NOT_IN_CHAIN');
            $d=$byHash[$h];
            $m=FinalSifAuditCron::manifest($c['private'],$d,$a['document_snapshot'],$c['pins']['gestio']['server']);
            $plan=FinalSifAudit::artifact($c['private'],$plans[$d['plan']]['hash']);
            $idx=FinalSifAudit::artifact($c['private'],$plan['fingerprint_index'],33554432);
            foreach($m['entries'] as $e){
                if(!in_array($e['kind'],['INVOICE','BRIDGE'],true))continue;
                $key=MigrationDocumentPlan::key($e);
                self::need(!isset($keys[$key])&&isset($idx[$key])&&hash_equals($idx[$key],MigrationDocumentPlan::digest($e)),'PRIORITY_MANIFEST_INDEX');
                $keys[$key]=true;$selected[$key]=['manifest'=>$h,'entry'=>$e,'clock'=>isset($m['dev_transfer_manifest'])?'UTC':'LEGACY'];
            }
        }
        return ['audit_config'=>$a,'entries'=>$selected];
    }
    static function validate(string $pay,array $c,array $scope,array $proofs,array $logical):void{
        $required=[];
        foreach($proofs as $p)foreach(self::invoiceIds($p,$logical) as $id){
            $required['INVOICE:'.$id]=true;
            // A bridge repair is itself the requested writer. Other receipts
            // and before-payment/operation routes require its existing owner.
            if($p['decision']['kind']!=='BRIDGE')$required['BRIDGE:'.$id]=true;
        }
        $groups=[];
        foreach($required as $key=>$_){
            self::need(isset($scope['entries'][$key]),'PRIORITY_DOCUMENT_NOT_IN_SELECTED_MANIFESTS');
            $r=$scope['entries'][$key];$groups[$r['clock']][]=$r['entry'];
        }
        if(!$groups)return;
        $runtime=require $pay.'/config/sif.php';
        $spec=FinalSifAudit::map(file_get_contents($pay.'/private/migration/incremental-dev/panell/mapa.json'));
        foreach($groups as $clock=>$entries){
            $db=[];
            try{
                // Read-only independent sessions use the exact clock of the
                // original manifest. The canonical writer keeps LEGACY.
                [$db,$pins]=FinalSifAuditCron::connect($c,$runtime,$scope['audit_config'],$clock);
                $state=FinalSifAuditCron::fresh(1,1);
                $pending=FinalSifAudit::table($db['factures'],'historical_pending_issue');
                foreach(array_chunk($entries,20) as $chunk){
                    [$find,$counts,$sha]=FinalSifAudit::manifest($db['gestio'],$db['web'],$db['factures'],
                        ['entries'=>$chunk],$spec,$c['private'],$c['vault'],$state,0,$pending);
                    self::need(!$find,'PRIORITY_DOCUMENT_DEPENDENCY_REVIEW');
                }
            }finally{foreach($db as $d)if($d->inTransaction())$d->rollBack();}
        }
    }
}

