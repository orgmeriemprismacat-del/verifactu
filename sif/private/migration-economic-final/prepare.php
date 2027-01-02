<?php
declare(strict_types=1);
/** File-only batch compiler. Never calls a writer, authenticates a bank receipt,
 * approves a proof or starts PREVIEW/APPLY. Current rows only establish priority
 * and eligibility; they are not evidence of settlement. */
final class EconomicFinalPreparation
{
    const FORMAT='PRISMA_ECONOMIC_PREPARATION_V1';
    const INPUT='PRISMA_ECONOMIC_PREPARE_INPUT_V1';
    const EXPORT='PRISMA_REVIEWED_REDSYS_EXPORT_V1';
    const MAX_PROOFS=20000;
    const MAX_BATCH=50;
    static function need(bool $ok,string $why):void{EconomicFinalBatch::need($ok,$why);}
    static function code(Throwable $e):string{
        if($e instanceof DomainException&&preg_match('/^[A-Z0-9_]{2,100}$/D',$e->getMessage()))return $e->getMessage();
        if($e instanceof PDOException)return 'PDO_'.(int)($e->errorInfo[1]??0);
        return 'PREPARE_RUNTIME_ERROR';
    }
    static function source(string $pay,array $cfg):array{
        $root=$pay.'/private/migration-economic-final-data/'.$cfg['queue_run'];
        $q=EconomicFinalFiles::json($root.'/report.json',2097152,$cfg['queue_report_sha256']);
        self::need(($q['format']??null)==='PRISMA_HISTORICAL_ECONOMIC_FINAL_V1'&&($q['mode']??null)==='queue'
            &&($q['run']??null)===$cfg['queue_run']&&($q['environment']??null)==='production'
            &&($q['status']??null)==='FINISHED'&&($q['database_writes']??null)===0&&($q['flags_changed']??null)===0
            &&($q['apply_authorized']??null)===false&&MigrationEconomic::hex($q['report_sha256']??null)
            &&MigrationLiveAnalysis::validRun($q['census_run']??null),'PREPARE_QUEUE');
        $sealed=EconomicFinalFiles::json($root.'/'.$q['report_sha256'],2097152,$q['report_sha256']);
        $copy=$q;unset($copy['report_sha256']);self::need($copy===$sealed,'PREPARE_QUEUE_BINDING');
        self::need(is_array($q['review_pages'])&&array_is_list($q['review_pages'])&&count($q['review_pages'])<=1000
            &&count(array_unique($q['review_pages']))===count($q['review_pages']),'PREPARE_QUEUE_PAGES');
        foreach($q['review_pages'] as $h)self::need(MigrationEconomic::hex($h),'PREPARE_QUEUE_PAGES');
        $census=$pay.'/private/migration-economics-data/'.$q['census_run'];
        $r=EconomicFinalFiles::json($census.'/report.json',2097152,$q['source_report_sha256']);
        self::need(($r['status']??null)==='FINISHED'&&($r['run']??null)===$q['census_run']&&($r['environment']??null)==='production'
            &&($r['format']??null)===MigrationEconomic::FORMAT&&($r['counts']??null)===$q['counts'],'PREPARE_CENSUS');
        return [$root,$q,$r];
    }
    /** Inputs already reviewed by the responsible person. A reviewed export
     * admits a whole provider file, not thousands of approval clicks. Its
     * raw original is kept under its SHA; never build it from GESTIO hints. */
    static function intake(string $vault,string $sha):array{
        if($sha==='')return [];
        $a=EconomicFinalFiles::json($vault.'/'.$sha,4194304,$sha);
        MigrationEconomic::keys($a,['format','environment','reviewed_proofs','redsys_exports']);
        self::need($a['format']===self::INPUT&&$a['environment']==='production','PREPARE_INPUT');
        $out=[];
        foreach(['reviewed_proofs','redsys_exports'] as $key){
            $list=$a[$key];self::need(is_array($list)&&array_is_list($list)&&count($list)<=self::MAX_PROOFS&&count(array_filter($list,fn($h)=>MigrationEconomic::hex($h)))===count($list)&&count(array_unique($list))===count($list),'PREPARE_INPUT_LIST');
            foreach($list as $h){
                self::need(MigrationEconomic::hex($h),'PREPARE_INPUT_HASH');
                if($key==='reviewed_proofs')$out[]=['proof'=>$h];
                else{
                    $b=EconomicFinalFiles::json($vault.'/'.$h,4194304,$h);
                    MigrationEconomic::keys($b,['format','environment','reviewed','reviewer','reviewed_at','original_artifact','receipts']);
                    self::need($b['format']===self::EXPORT&&$b['environment']==='production'&&$b['reviewed']===true
                        &&is_string($b['reviewer'])&&trim($b['reviewer'])!==''&&strlen($b['reviewer'])<=120&&MigrationEconomic::timestamp($b['reviewed_at'])
                        &&MigrationEconomic::hex($b['original_artifact'])&&is_array($b['receipts'])&&array_is_list($b['receipts'])
                        &&count($b['receipts'])>0&&count($b['receipts'])<=5000,'PREPARE_EXPORT');
                    EconomicFinalFiles::bytes($vault.'/'.$b['original_artifact'],33554432,$b['original_artifact']);
                    foreach($b['receipts'] as $i=>$row)$out[]=['export'=>$h,'row'=>$i];
                }
                self::need(count($out)<=self::MAX_PROOFS,'PREPARE_INPUT_LIMIT');
            }
        }
        return $out;
    }
    static function exportProof(array $db,string $vault,array $item):array{
        $b=EconomicFinalFiles::json($vault.'/'.$item['export'],4194304,$item['export']);
        $a=$b['receipts'][$item['row']];MigrationEconomic::keys($a,['ref','date','amount'],['idpag']);
        self::need(is_string($a['ref'])&&ctype_digit($a['ref'])&&MigrationEconomic::timestamp($a['date'])
            &&MigrationEconomic::cents($a['amount'])>0,'PREPARE_EXPORT_ROW');
        MigrationEconomic::ref('REDSYS',$a['ref']);
        if(!isset($a['idpag'])){
            $n=ltrim($a['ref'],'0');$refs=[];for($w=strlen($n);$w<=12;$w++)$refs[]=str_pad($n,$w,'0',STR_PAD_LEFT);
            $f=MigrationEconomicRuntime::one(MigrationEconomic::read($db['GESTIO'],'SELECT id,factura_relacionada FROM factures WHERE num_comanda IN ('.implode(',',array_fill(0,count($refs),'?')).') LIMIT 2',$refs),'FINAL_MATCH_SHARED_OR_MISSING_ORDER');
            $m=MigrationEconomicRuntime::one(MigrationEconomic::read($db['GESTIO'],'SELECT DISTINCT IDPAG FROM inscripcions WHERE FACTURA_RELACIONADA=? LIMIT 2',[MigrationEconomic::dbId($f['factura_relacionada'])]),'PREPARE_MATCH_IDPAG');
            $a['idpag']=MigrationEconomic::dbId($m['IDPAG']);
        }
        // No guessed receipt, date, method, amount or reviewer. The exact
        // live match below supplies only the unambiguous original family.
        $p=['format'=>MigrationEconomic::PROOF_FORMAT,'reviewed'=>true,'reviewer'=>$b['reviewer'],'reviewed_at'=>$b['reviewed_at'],
            'original_artifact'=>$b['original_artifact'],'artifact_kind'=>'REDSYS_SETTLEMENT','decision'=>['kind'=>'MATCH_REDSYS','method'=>'REDSYS',...$a]];
        EconomicFinalOwners::matchRedsys($db,$p);
        $h=EconomicFinalFiles::save($vault,$p);return [$h,$p];
    }
    /** Only active enrollment states 0/1/M are candidates for the ordering.
     * C/X/D preserved as history. Never use these amounts to invent receipts. */
    static function rank(array $rows):int{
        $rank=2;foreach($rows as $m){
            if(!in_array((string)($m['state']??''),['0','1','M'],true))continue;
            $rank=min($rank,1);
            try{if(MigrationEconomic::dbCents($m['A_PAGAR'])>MigrationEconomic::dbCents($m['PAGAMENT']))$rank=0;}
            catch(DomainException){$rank=0;}
        }return $rank;
    }
    static function key(array $p):string{
        $a=$p['decision'];$k=$a['kind'];
        return match($k){
            'MATCH_REDSYS','CHARGE','REFUND'=>'RECEIPT:'.MigrationEconomic::ref($a['method'],$a['ref']),
            'PRICE'=>'PRICE:'.MigrationEconomic::id($a['idpag']),
            'CHANGE'=>'CHANGE:'.$a['ref'],
            'BRIDGE','BEFORE_PAYMENT'=>$k.':'.MigrationEconomic::id($a['invoice']),
            'FUND_PARTITION'=>'FUND:'.$a['payment'],
            'OPERATION_LINK'=>'OPERATION:'.$a['commercial_line'],
            'TEMPORAL_RESTORE'=>'TEMPORAL:'.MigrationEconomic::id($a['student']),
            default=>throw new DomainException('PREPARE_KIND')
        };
    }
    static function priority(array $db,array $p,array $invoiceIds):array{
        $a=$p['decision'];$ids=[];$students=[];
        if(isset($a['idpag']))$ids[] = MigrationEconomic::id($a['idpag']);
        if(isset($a['student']))$students[]=MigrationEconomic::id($a['student']);
        if($a['kind']==='CHANGE')$students=[$a['origin'],$a['target']];
        if($invoiceIds){
            $f=MigrationCoverageSupport::in($db['GESTIO'],'SELECT id,factura_relacionada FROM factures WHERE id IN',$invoiceIds);
            $families=array_values(array_unique(array_filter(array_map('intval',array_column($f,'factura_relacionada')))));
            $members=MigrationCoverageSupport::in($db['GESTIO'],'SELECT ID,IDPAG FROM inscripcions WHERE FACTURA_RELACIONADA IN',$families);
            foreach($members as $m)if((int)$m['IDPAG']>0)$ids[]=(int)$m['IDPAG'];
        }
        foreach(MigrationCoverageSupport::in($db['GESTIO'],'SELECT ID,IDPAG FROM inscripcions WHERE ID IN',$students) as $m)
            if((int)$m['IDPAG']>0)$ids[]=(int)$m['IDPAG'];
        $ids=array_values(array_unique($ids));sort($ids,SORT_NUMERIC);
        self::need(count($ids)<=1000,'PREPARE_FAMILY_LIMIT');
        $rank=2;foreach(['GESTIO','WEB'] as $role){
            $rows=MigrationCoverageSupport::in($db[$role],'SELECT ID,IDPAG,`INSC CURS` AS state,A_PAGAR,PAGAMENT FROM inscripcions WHERE IDPAG IN',$ids);
            $rank=min($rank,self::rank($rows));
        }
        return [$rank,$ids];
    }
    /** The input proof is checked with the existing owner. The three
     * specialist writers use locking reads; they are deferred to their
     * mandatory frozen PREVIEW, not called in a READ ONLY transaction. */
    static function candidate(array $db,array $spec,string $vault,array $item,array $prior,int $planCount,int $sourceMax):array{
        if(isset($item['proof'])){
            $h=$item['proof'];$p=EconomicFinalBatch::proof(EconomicFinalFiles::json($vault.'/'.$h,1048576,$h),$h);
        }else [$h,$p]=self::exportProof($db,$vault,$item);
        $original=EconomicFinalFiles::bytes($vault.'/'.$p['original_artifact'],33554432,$p['original_artifact']);if(EconomicLegacySource::isProof($p))EconomicLegacySource::artifact($p,$original);
        $role=EconomicFinalOwners::type($p);$kind=$p['decision']['kind'];
        EconomicPriorityDocuments::proofScope($p,$planCount);
        if($kind==='MATCH_REDSYS')$p=EconomicFinalOwners::matchRedsys($db,$p);
        $invoiceIds=EconomicPriorityDocuments::invoiceIds($p,$db);
        foreach($invoiceIds as $i)self::need($i<=$sourceMax,'PREPARE_OUTSIDE_CENSUS');
        if(!in_array($kind,['BEFORE_PAYMENT',...EconomicFinalReconstruction::KINDS],true)){
            $e=EconomicFinalOwners::prepare($db,$spec,$p,$h,$prior);
            EconomicFinalBatch::reserve($e,$prior);
            // Existing canonical job identity: do not propose a repeated job.
            $key=FinalSifAudit::ledgerIdentity($e)[1];
            self::need(!MigrationEconomic::read($db[$role==='web'?'WEB':'SIF'],'SELECT job_key FROM prisma_migration_v3 WHERE job_key=? OR evidence=? LIMIT 1',[$key,$h]),'FINAL_JOURNAL_EXISTS_RECONCILE');
        }
        [$rank,$ids]=self::priority($db,$p,$invoiceIds);
        $keys=[];foreach($invoiceIds as $i){$keys[]='INVOICE:'.$i;if($kind!=='BRIDGE')$keys[]='BRIDGE:'.$i;}
        $a=$p['decision'];$alias=null;
        if(in_array($kind,['MATCH_REDSYS','CHARGE','REFUND'],true)){
            $raw=strtoupper($a['ref']);$alias=ctype_digit($raw)?ltrim($raw,'0'):$raw;
        }
        return ['proof'=>$h,'role'=>$role,'kind'=>$kind,'key'=>self::key($p),'alias'=>$alias,'rank'=>$rank,'idpags'=>$ids,'documents'=>$keys,
            'single'=>in_array($kind,['BEFORE_PAYMENT',...EconomicFinalReconstruction::KINDS],true)];
    }
    /** Only original queue groups, no new all-table census. Preserve shared
     * orders intact. Creates a private evidence-request list ordered by
     * current active membership, not claims of absence or unpaid status. */
    static function requests(array $db,array $groups):array{
        $ids=[];foreach($groups as $g){
            self::need(($g['requires_original']??null)===true&&($g['apply_authorized']??null)===false&&is_array($g['invoice_ids']??null),'PREPARE_QUEUE_GROUP');
            foreach($g['invoice_ids'] as $i)$ids[]=MigrationEconomic::id($i);
        }
        $f=MigrationCoverageSupport::in($db['GESTIO'],'SELECT id,factura_relacionada FROM factures WHERE id IN',$ids);
        $by=array_column($f,'factura_relacionada','id');$families=array_values(array_unique(array_filter(array_map('intval',array_column($f,'factura_relacionada')))));
        $ranks=[];foreach(['GESTIO','WEB'] as $role){
            $m=MigrationCoverageSupport::in($db[$role],'SELECT FACTURA_RELACIONADA,`INSC CURS` AS state,A_PAGAR,PAGAMENT FROM inscripcions WHERE FACTURA_RELACIONADA IN',$families);
            foreach(MigrationCoverageSupport::groups($m,'FACTURA_RELACIONADA') as $family=>$rows)$ranks[$family]=min($ranks[$family]??2,self::rank($rows));
        }
        $out=[[],[],[]];foreach($groups as $g){
            $rank=2;foreach($g['invoice_ids'] as $i)$rank=min($rank,$ranks[$by[$i]??0]??2);
            $out[$rank][]=['lane'=>$g['lane'],'invoice_ids'=>$g['invoice_ids'],'reference_hint'=>$g['reference_hint'],'requires_original'=>true];
        }return $out;
    }
    /** A residual inference run may additionally restore reviewed derived
     * WEB/SIF records, never import reviewed monetary instructions into the
     * same run as sign-based receipts. Ordinary evidence runs still exist. */
    static function residualInputs(string $vault,array $items):array{
        foreach($items as $item){
            self::need(isset($item['proof'])&&!isset($item['export']),'RESIDUAL_DERIVED_ONLY');
            $h=$item['proof'];$p=EconomicFinalBatch::proof(EconomicFinalFiles::json($vault.'/'.$h,1048576,$h),$h);
            self::need(($p['reviewed']??false)===true&&in_array($p['decision']['kind']??null,
                ['PRICE','CHANGE','BEFORE_PAYMENT','FUND_PARTITION','OPERATION_LINK','TEMPORAL_RESTORE'],true),'RESIDUAL_DERIVED_ONLY');
        }
        return $items;
    }
    static function verifiedExclusion(string $private,array $export,string $sha):void{
        self::need(MigrationLiveAnalysis::validRun($export['graph_verify_run']??null)&&MigrationEconomic::hex($export['graph_verified_manifest']??null),'DEV_GRAPH_VERIFY_REQUIRED');
        $root=$private.'/migration-dev-graph-data/'.$export['graph_verify_run'];
        $v=EconomicFinalFiles::json($root.'/verify-report.json',67108864);
        self::need(($v['format']??null)==='PRISMA_DEV_HISTORICAL_GRAPH_V1'&&($v['environment']??null)==='production'
            &&($v['mode']??null)==='VERIFY'&&($v['run']??null)===$export['graph_verify_run']&&($v['status']??null)==='FINISHED'
            &&($v['manifest_sha256']??null)===$export['graph_verified_manifest']&&($v['residual_exclusion_sha256']??null)===$sha
            &&is_int($v['total']??null)&&($v['verified']??null)===$v['total']&&($v['processed']??null)===$v['total']
            &&($v['flags_changed']??null)===0&&MigrationEconomic::hex($v['report_sha256']??null),'DEV_GRAPH_VERIFY_REQUIRED');
        $proof=EconomicFinalFiles::json($root.'/'.$v['report_sha256'],67108864,$v['report_sha256']);
        unset($v['report_sha256']);self::need($proof===$v,'DEV_GRAPH_VERIFY_REQUIRED');
        // V1 exclusions produced before cutoff was recorded use this same
        // fixed policy. Never broaden a historical run to current operations.
        self::need(($export['cutoff']??'2026-10-30')==='2026-10-30','RESIDUAL_CUTOFF');
    }
    static function residualClass(array $src,array $occupied):string{
        $id=MigrationEconomic::dbId($src['id']);if(isset($occupied[$id]))return 'DEV_EXCLUDED';
        $date=substr((string)($src['data']??''),0,10);
        self::need(preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)===1&&checkdate((int)substr($date,5,2),(int)substr($date,8,2),(int)substr($date,0,4)),'RESIDUAL_ORIGINAL_DATE');
        if($date>='2026-10-30')return 'OUTSIDE_CUTOFF';
        return 'CANDIDATE';
    }
    /** Page-level orphan exclusions read both authorities with indexed IN
     * probes; the canonical candidate still checks the exact live membership. */
    static function residualOrphans(array $db,array $families,array $orphans):array{
        $blocked=[];
        if(!$orphans)return $blocked;
        foreach(['GESTIO','WEB'] as $role){
            $rows=MigrationCoverageSupport::in($db[$role],'SELECT FACTURA_RELACIONADA,IDPAG FROM inscripcions WHERE FACTURA_RELACIONADA IN',$families);
            foreach($rows as $m)if(isset($orphans[(int)$m['IDPAG']]))$blocked[(int)$m['FACTURA_RELACIONADA']]=true;
        }
        return $blocked;
    }
    /** Strict global identity uniqueness, independent of the tick size.
     * Seal only after all inputs and manifest dependencies are enumerated. */
    static function sealStart(array $rows):array{
        $keyCounts=[];$aliases=[];
        foreach($rows as $r){
            $keyCounts[$r['key']]=($keyCounts[$r['key']]??0)+1;
            if(($r['alias']??null)!==null)$aliases[$r['alias']]=($aliases[$r['alias']]??0)+1;
        }
        usort($rows,fn($a,$b)=>($a['rank']<=>$b['rank'])?:strcmp($a['role'],$b['role'])?:strcmp($a['kind'],$b['kind'])?:strcmp($a['proof'],$b['proof']));
        return ['rows'=>$rows,'keys'=>$keyCounts,'aliases'=>$aliases,'cursor'=>0,'current'=>[],'finished'=>false];
    }
    static function sealStep(array &$s,array $map,array $plans,string $snapshot,callable $save,array &$out,array &$reviews,int $limit,float $deadline):void{
        $flush=static function()use(&$s,&$out,$plans,$snapshot,$save):void{
            $current=$s['current'];if(!$current)return;
            $docs=[];foreach($current as $r)foreach($r['manifests'] as $h)$docs[$h]=true;
            $p=EconomicFinalBatch::layout(['format'=>EconomicFinalBatch::OPERATIONAL_FORMAT,'environment'=>'production','snapshot'=>$snapshot,
                'prior_plans'=>$plans,'document_manifests'=>array_keys($docs),'reviewed_proofs'=>array_column($current,'proof')]);
            $h=$save($p);
            $out[]=['batch'=>$h,'run'=>'econ-batch-'.$h,'role'=>$current[0]['role'],'kind'=>$current[0]['kind'],'priority'=>$current[0]['rank'],'proofs'=>count($current),'state'=>'SEALED_PENDING_PREVIEW'];
            $s['current']=[];
        };
        $n=count($s['rows']);
        while($s['cursor']<$n&&$limit-->0&&microtime(true)<$deadline){
            $r=$s['rows'][$s['cursor']++];
            if($s['keys'][$r['key']]!==1||(($r['alias']??null)!==null&&$s['aliases'][$r['alias']]!==1)){$reviews[]=['proof'=>$r['proof'],'code'=>'PREPARE_DUPLICATE_DECISION'];continue;}
            $docs=[];$missing=false;foreach($r['documents'] as $k){
                if(!isset($map[$k])){$missing=true;break;}$docs[$map[$k]]=true;
            }
            if($missing||count($docs)>EconomicFinalBatch::MAX){$reviews[]=['proof'=>$r['proof'],'code'=>'PRIORITY_DOCUMENT_NOT_IN_SELECTED_MANIFESTS'];continue;}
            $r['manifests']=array_keys($docs);$overlap=false;$all=$docs;$current=$s['current'];
            foreach($current as $x){
                if(array_intersect($x['idpags'],$r['idpags'])||array_intersect($x['documents'],$r['documents']))$overlap=true;
                foreach($x['manifests'] as $h)$all[$h]=true;
            }
            if($current&&($r['single']||$current[0]['single']||$current[0]['rank']!==$r['rank']||$current[0]['role']!==$r['role']
                ||$current[0]['kind']!==$r['kind']||$overlap||count($all)>EconomicFinalBatch::MAX||count($current)>=self::MAX_BATCH))$flush();
            $s['current'][]=$r;if($r['single'])$flush();
        }
        if($s['cursor']===$n){$flush();$s['finished']=true;}
    }
    /** Compatible pure entry used by existing contract checks. */
    static function seal(array $rows,array $map,array $plans,string $snapshot,callable $save):array{
        $s=self::sealStart($rows);$out=[];$reviews=[];
        self::sealStep($s,$map,$plans,$snapshot,$save,$out,$reviews,PHP_INT_MAX,INF);
        return [$out,$reviews];
    }
}
