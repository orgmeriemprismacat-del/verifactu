<?php
declare(strict_types=1);
require_once __DIR__.'/executor.php';

/** Read-only DEV observer: a hypothetical projection is NOT a committed
 * movement, actual APPLY or a production cutover proof. No writer callable. */
final class PackFinalDevCheck
{
    /** The migration owners' fiscal-off gates protect potential writers.
     * This observer has a separate, exact-DEV, read-only connection scope.
     * Never alter runtime flags, acquire a shared writer or contact AEAT. */
    static function runtimePolicy(string|false $env,array $cfg,string|false $productionFlag):array{
        PackFinalPlan::check($env==='development','DEV_CHECK_ENV_NOT_DEVELOPMENT');
        PackFinalPlan::check(($cfg['env']??null)==='development','DEV_CHECK_CONFIG_NOT_DEVELOPMENT');
        PackFinalPlan::check(in_array($productionFlag,[false,'0'],true)&&($cfg['aeat']['production_enabled']??false)===false,'DEV_CHECK_PRODUCTION_AEAT_FLAG');
        PackFinalPlan::check(!isset($cfg['shared_dev_owner'])&&($cfg['legacy_db_profile']??'reader')==='reader','DEV_CHECK_READER_PROFILE_REQUIRED');
        PackFinalPlan::check(is_bool($cfg['aeat']['send_enabled']??null)&&is_bool($cfg['documents']['fiscal_qr_enabled']??null),'DEV_CHECK_FISCAL_CONFIG');
        return ['aeat_enabled'=>$cfg['aeat']['send_enabled'],'fiscal_qr_enabled'=>$cfg['documents']['fiscal_qr_enabled'],'production_aeat_enabled'=>false];
    }
    static function connectionBundles(array $cfg,array $history):array{
        SifDatabaseCredentialBoundary::assertSafe($cfg);
        $bundles=['gestio_dev'=>$history,'web_dev'=>$cfg['legacy_db']??[],'sif_dev'=>$cfg['db']??[]];
        // Validate ALL three DSNs before opening even the first connection.
        foreach($bundles as $schema=>$b)DevMigrationWebScope::dsn($b,$b,$schema);
        return $bundles;
    }
    /** Exercise the exact final verifier against an in-memory copy of the
     * actual observed graph. Never call the native monetary writer. */
    static function projected(array $case,array $graph):array{
        $created=[];$hash=PackFinalPlan::hash($case);
        foreach($case['transfers'] as $i=>$t){
            $uuid='dev-projection-'.$i;
            $created[]=['uuid'=>$uuid];
            $graph['moves'][]=['UUID_MOVEMENT'=>$uuid,'MOVEMENT_TYPE'=>'INTERNAL_TRANSFER','ID_INSC_ORIGEN'=>$t['from'],
                'ID_INSC_DESTI'=>$t['to'],'IMPORT'=>PackFinalPlan::money($t['cents']),'CURRENCY'=>'EUR',
                'UUID_PAYMENT'=>null,'UUID_FACTURA'=>null,'UUID_CREDIT'=>null,'ID_FACTURA_LINIA'=>null,
                'SOURCE_UUID_FACTURA'=>$t['invoice'],'DESTINATION_UUID_FACTURA'=>$t['invoice'],
                'IDEMPOTENCY_KEY'=>'PACK-NORM:'.$hash.':'.$i,'CORRELATION_ID'=>'PACK-NORM:'.$hash,'ORDRE'=>$i+1];
            $graph['edges'][]=['UUID_MOVEMENT'=>$uuid,'UUID_SOURCE_MOVEMENT'=>$t['root'],'RELATION_TYPE'=>'CONSUMES',
                'ORDRE'=>1,'IMPORT'=>PackFinalPlan::money($t['cents'])];
        }
        PackFinalReconciliation::verify($case,$graph,$created);
        return [$graph,$created];
    }
    static function journals(array $db,int $id,bool $webTable,bool $sifTable):string{
        if(!$webTable&&!$sifTable)return 'NOT_INSTALLED';
        if(!$webTable||!$sifTable)return 'PARTIAL_SCHEMA_REVIEW';
        try{
            $w=PackFinalExecutor::journal($db['web'],$id);$s=PackFinalExecutor::journal($db['factures'],$id);
            if(!$w&&!$s)return 'NO_JOURNAL';
            if(!$w||!$s)return 'INCOMPLETE_JOURNAL_REVIEW';
            $a=PackFinalExecutor::assertJournal($w,$s['plan_sha256'],$s['case_sha256'],['WEB_APPLIED']);
            $b=PackFinalExecutor::assertJournal($s,$w['plan_sha256'],$w['case_sha256'],['ACK']);
            return PackFinalExecutor::samePayload($a,$b)?'ACK_PAYLOAD_MATCH':'PAYLOAD_REVIEW';
        }catch(DomainException|JsonException $e){return 'JOURNAL_REVIEW';}
    }
    static function observe(array $db,int $idpag,array $cols,bool $sourceAvailable,bool $ownerTable):array{
        $source='WEB_DEV_ONLY';$scope=$db;
        // A DEV-local source is independent only if it actually has this
        // family. Never use live GESTIO or invent an origin claim.
        if($sourceAvailable&&PackFinalReader::cohort($db['gestio'],$idpag)){
            $source='GESTIO_DEV'; 
        }else $scope['gestio']=$db['web'];
        $out=['idpag'=>$idpag,'source'=>$source,'original_claim'=>'NOT_VERIFIED','fiscal'=>'NOT_TESTED','checkout'=>'NOT_TESTED'];
        try{
            $p=PackFinalReader::inspect($scope,$idpag,[]);
            $out['preview']=$p['status'];
            if(!isset($p['lines']))return $out+['reason'=>$p['code']??$p['status']];
            if($source==='GESTIO_DEV'&&$ownerTable){
                try{$p['web_proof']=PackFinalReconciliation::webProof($scope,$p,$cols,false);$out['original_claim']='VERIFIED_DEV';}
                catch(DomainException $e){$out['original_claim']=$e->getMessage();}
            }
            [$p,$g]=PackFinalExecutor::fiscalPlan($scope,$p);
            [$projected,$created]=self::projected($p,$g);
            $out['fiscal']='PROJECTED_RECONCILIATION_PASS';$out['transfers']=count($created);
            $out['changed']=$p['changed'];$out['members']=count($p['lines']);
            // Observe the exact new snapshot in memory, retaining the original
            // observations. It is not published or persisted anywhere.
            if($p['totals']['fees_cents']===0){
                require_once dirname(__DIR__).'/checkout-release/inc/PackNormalizedCommercialSnapshot.php';
                $rows=array_values(array_filter(PackFinalReader::cohort($db['web'],$idpag),static fn($r)=>PackFinalPlan::state($r)!=='D'));
                $byId=[];foreach($p['lines'] as $l)$byId[$l['id']]=$l;
                $p['web_proof']=[];
                foreach($rows as &$r){
                    $l=$byId[(int)$r['ID']];
                    $p['web_proof'][]=['observations_sha256'=>hash('sha256',(string)$r['OBSERVACIONS'])];
                    $r['A_PAGAR']=PackFinalPlan::money($l['after_a_pagar_cents']);
                }unset($r);
                $derived=PackNormalizedCommercialSnapshot::overlay($rows,$idpag,PackFinalExecutor::payload($p,[]));
                PackFinalPlan::check(!PackNormalizedCommercialSnapshot::needsOverlay($derived),'DERIVED_CHECKOUT_SNAPSHOT_INVALID');
                $out['checkout']='DERIVED_SNAPSHOT_PASS';
            }else $out['checkout']='FEE_REVIEW';
            return $out;
        }catch(DomainException $e){return $out+['reason'=>$e->getMessage()];}
        catch(PDOException $e){return $out+['reason'=>'PDO_'.(int)($e->errorInfo[1]??0)];}
        catch(RuntimeException $e){return $out+['reason'=>'DEV_READ_OR_SNAPSHOT_REVIEW'];}
    }
}
