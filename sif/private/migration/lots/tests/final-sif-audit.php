<?php
declare(strict_types=1);
// No database connection, no business record, no flag. All fixtures synthetic.
define('PRISMA_MIGRATION_ANALYSIS',true);
require_once dirname(__DIR__).'/analysis-core.php';
require_once dirname(__DIR__).'/final-sif-audit.php';
require_once dirname(__DIR__,4).'/src/Exception/SifException.php';
require_once dirname(__DIR__,4).'/src/Service/HistoricalInvoicePayloadBuilder.php';
$n=0;
function auditOk(bool $condition,string $why):void{global $n;if(!$condition)throw new RuntimeException($why);$n++;}
function auditReject(callable $f,string $reason):void{
    try{$f();}catch(DomainException $ex){auditOk($ex->getMessage()===$reason,'wrong code '.$ex->getMessage());return;}
    throw new RuntimeException('accepted '.$reason);
}
$A=FinalSifAudit::class;$h=str_repeat('a',64);$server='11111111-2222-4333-8444-555555555555';
$dir=sys_get_temp_dir().'/audit-fixture-'.bin2hex(random_bytes(5));mkdir($dir,0700);
function auditArtifact(string $dir,array|string $value):string{
    $bytes=is_array($value)?json_encode($value,JSON_THROW_ON_ERROR):$value;$h=hash('sha256',$bytes);file_put_contents($dir.'/'.$h,$bytes);chmod($dir.'/'.$h,0600);return $h;
}
try{
    $keys=[];$fields=['supplement_of','supplement_previous','supplement_remainder','supplement_structured','supplement_historical'];
    for($i=0;$i<6;$i++){
        $p=['format'=>MigrationDocumentPlan::FORMAT,'status'=>'COMPILED_REQUIRES_PROD_PREFLIGHT','go'=>'NO_GO','environment'=>'production',
            'source'=>'gestio','snapshot'=>$h,'source_server'=>$server,'dev_final_manifest'=>$h,'gestio_index'=>$h,'sif_dev_index'=>$h,
            'fingerprint_index'=>$h,'baseline'=>$i?$keys[0]:null,'manifests'=>[hash('sha256','fixture manifest '.$i)],'counts'=>[1,0,0,0,0,0]];
        foreach($fields as $j=>$k)if($i>$j)$p[$k]=$keys[$j];
        $keys[]=auditArtifact($dir,$p);
    }
    [$plans,$manifestList]=$A::plans($dir,$keys,$h,$server);
    auditOk(count($plans)===6&&count($manifestList)===6,'six-plan chain');
    auditReject(fn()=>$A::plans($dir,[$keys[0],$keys[2]],$h,$server),'AUDIT_PLAN_CHAIN');
    auditReject(fn()=>$A::plans($dir,[$keys[0],$keys[0]],$h,$server),'AUDIT_PLANS');
    auditReject(fn()=>$A::artifact($dir,str_repeat('f',64)),'AUDIT_ARTIFACT_MISSING');
    $bad=$A::artifact($dir,$keys[5]);$bad['manifests']=[$manifestList[0]['hash']];$b=auditArtifact($dir,$bad);
    auditReject(fn()=>$A::plans($dir,[...array_slice($keys,0,5),$b],$h,$server),'AUDIT_MANIFEST_OVERLAP');
    $state=['run'=>'fixture-audit-1','work'=>FinalSifAuditCron::fresh(2,6)];$state['first']=FinalSifAuditCron::summary($state['work']);
    $r=FinalSifAuditCron::report($state,$plans,'FINISHED');
    auditOk($r['assessment']==='RECONCILED_OBSERVATION'&&$r['go']==='NO_GO'&&!$r['apply_authorized'],'no operational authorization');
    auditOk(FinalSifAuditCron::report($state,array_slice($plans,0,5),'FINISHED')['assessment']==='PARTIAL_PLAN_PREFIX','partial cannot finish final');
    $state['work']['chain']=$h;
    auditOk(FinalSifAuditCron::report($state,$plans,'FINISHED')['assessment']==='DRIFT_REVIEW','drift downgrades');
    $state['first']['chain']=$h;$state['work']['findings']=['SOURCE_REVIEW'=>1];
    auditOk(FinalSifAuditCron::report($state,$plans,'FINISHED')['assessment']==='REVIEW_REQUIRED','unresolved blocks observation');
    auditOk(FinalSifAuditCron::report($state,$plans,'ERROR')['assessment']==='INCOMPLETE','error cannot certify');
    $state['work']['counts']['SOURCE']=['rows'=>1];$state['work']['checks']['SOURCE_INVOICE_ROWS']=2;
    auditOk(in_array('AUDIT_INVENTORY_COUNT_CHANGED',array_column(FinalSifAuditCron::countsReview($state['work']),'code'),true),'count drift');
    foreach($A::checks(true) as [$role,$sql,$review]){MigrationLiveAnalysis::readSql($sql);auditOk(true,'fixed read query');}
    foreach(['UPDATE factura SET TOTAL=0','SELECT * FROM factura FOR UPDATE','SELECT * INTO OUTFILE \'/tmp/x\' FROM factura','SELECT 1; SELECT 2'] as $sql)
        auditReject(fn()=>MigrationLiveAnalysis::readSql($sql),'READ_QUERY');
    $proof=auditArtifact($dir,'fixture proof only');
    $e=['kind'=>'INVOICE','invoice'=>101,'decision'=>['proof'=>$proof]];
    [$role,$job,$type,$ev]=$A::ledgerIdentity($e);
    auditOk($role==='factures'&&$type==='INVOICE'&&$ev===null&&$job===$A::hash(['production','INVOICE',101]),'invoice ledger identity');
    [$role,$job,$type,$ev]=$A::ledgerIdentity(['kind'=>'EVENT','decision'=>['kind'=>'CHANGE','ref'=>'FIXTURE','proof'=>$proof]]);
    auditOk($role==='web'&&$job===hash('sha256','CHANGE|FIXTURE')&&$ev===$proof,'event journal role');
    auditOk($A::ledgerMatches([['job_type'=>'INVOICE','body_hash'=>$h,'plan_hash'=>$h,'evidence'=>null]],'INVOICE',null),'valid direct journal');
    auditOk(!$A::ledgerMatches([['job_type'=>'INVOICE','body_hash'=>$h,'plan_hash'=>$h,'evidence'=>null]],'INVOICE',$h),'wrong evidence');
    auditOk(!$A::ledgerMatches([],'INVOICE',null),'missing journal');
    auditOk($A::money('-10.00','-10')&&!$A::money('1.00','1.01'),'exact signed cents');
    auditOk($A::lineSum([['TOTAL'=>'-10.00'],['TOTAL'=>'2.00']])===-800,'signed rectification sum');
    auditOk($A::relationsMatch([['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'301','RELATION_TYPE'=>'ORIGIN','FACTURA_RELACIONADA'=>'201',
        'IDPAG'=>'401','DS_ORDER'=>null,'VISIBLE_ALUMNE'=>'0','ID_FACTURA_LINIA'=>'11']],
        [['source_type'=>'INSCRIPCIO','source_id'=>301,'relation_type'=>'ORIGIN','factura_relacionada'=>201,'idpag'=>401,'visible_alumne'=>0,'line_order'=>1]],
        [['ID'=>'11','ORDRE'=>'1']]),'line relation fingerprint');
    auditOk(!$A::relationsMatch([['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'301','RELATION_TYPE'=>'ORIGIN','FACTURA_RELACIONADA'=>'201',
        'IDPAG'=>'402','DS_ORDER'=>null,'VISIBLE_ALUMNE'=>'0','ID_FACTURA_LINIA'=>'11']],
        [['source_type'=>'INSCRIPCIO','source_id'=>301,'relation_type'=>'ORIGIN','factura_relacionada'=>201,'idpag'=>401,'visible_alumne'=>0,'line_order'=>1]],
        [['ID'=>'11','ORDRE'=>'1']]),'historical IDPAG differs');
    if(class_exists(PDO::class)){
        final class AuditStmt extends PDOStatement{
            private array $r=[];
            function __construct(private AuditPDO $d,private string $sql){}
            public function execute(?array $params=null):bool{$this->r=($this->d->handler)($this->sql,$params??[]);return true;}
            public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->r;}
            public function closeCursor():bool{return true;}
        }
        final class AuditPDO extends PDO{
            function __construct(public Closure $handler,private bool $transaction=true){}
            public function inTransaction():bool{return $this->transaction;}
            public function prepare(string $query,array $options=[]):PDOStatement|false{
                MigrationLiveAnalysis::readSql($query);return new AuditStmt($this,$query);
            }
            public function exec(string $statement):int|false{throw new RuntimeException('write attempted');}
        }
        $source=['id'=>'101','factura_relacionada'=>'201','num'=>'A2024/15','tipus'=>'A','any'=>'2024','ordre'=>'15','generada'=>null,'E_FACT'=>'0','import'=>'15.00'];
        $source2=array_replace($source,['id'=>'102','num'=>'A2024/16','ordre'=>'16','generada'=>'2024-01-01']);
        $f=['AUDIT_SOURCE_ID'=>'101','CLAIM_UUID'=>'uuid-fixture','CLAIM_KEY'=>'HISTORIC_WEB_FACTURES:101','UUID_FACTURA'=>'uuid-fixture',
            'IDEMPOTENCY_KEY'=>'HISTORIC_WEB_FACTURES:101','NUM_VISIBLE'=>'A2024/15','TOTAL'=>'15.00','E_FACT'=>'0','ESTAT_FACTURA'=>'HISTORICAL','ESTAT_AEAT'=>'NO_VERIFACTU','SOURCE_CHANNEL'=>'MIGRACIO'];
        $gest=new AuditPDO(fn($sql,$args)=>str_contains($sql,'FROM `factures`')?[$source,$source2]:throw new RuntimeException('unexpected query'));
        $sif=new AuditPDO(function($sql,$args)use($f){
            if(str_contains($sql,'FROM historical_invoice_legacy_coverage h'))return [$f];
            if(str_contains($sql,'FROM fiscal_sequence'))return [['TIPUS_SERIE'=>'A','ANY_FACT'=>'2024','LAST_NUM'=>'15']];
            if(str_contains($sql,'FROM factura_registres'))return [['n'=>'0','distinct_orders'=>'0','max_order'=>'0','min_order'=>'0']];
            if(str_contains($sql,'FROM fiscal_chain_state'))return [];
            throw new RuntimeException('unexpected query '.$sql);
        });
        auditReject(fn()=>$A::read(new AuditPDO(fn()=>[],false),'SELECT 1'),'AUDIT_TRANSACTION');
        $s=FinalSifAuditCron::fresh(1,6);$s['documents']['INVOICE:101']=true;
        [$find,$counts,$digest,$end]=$A::sourcePage($gest,$sif,$s,false);
        auditOk($counts['COVERED']===1&&$counts['UNCOVERED_ISSUED_OR_UNKNOWN']===1&&$find[0]['ref']==='102'&&$end,'source-only original uncovered');
        $s['sif_max']['A:2024']=15;[$find,$rows,$chain,$digest]=$A::sequence($sif,$s,[2024,2025]);
        auditOk($find[0]['code']==='SEQUENCE_BELOW_KNOWN_MAX'&&$rows['A:2024']['source_max']===16&&$chain['records']===0,'sequence protects legacy maximum');
        $s['legacy_max']['A:2024']=15;
        [$find]=$A::sequence($sif,$s,[2024,2025]);auditOk(!$find,'empty chain permitted without head');
        $p=FinalSifAuditCron::fresh(1,6);$p['documents']['INVOICE:101']=true;
        FinalSifAuditCron::record($p,'SOURCE',[['code'=>'SOURCE_UNCOVERED','ref'=>'101']],['rows'=>1],$h,$dir);
        auditOk($p['step']===1&&$p['findings']['SOURCE_UNCOVERED']===1&&is_file($dir.'/'.$p['details'][0]['file']),'private checkpoint evidence');
    }else throw new RuntimeException('PDO fixture unavailable');
    echo "FINAL_SIF_AUDIT ".$n." checks PASS\n";
}finally{foreach(glob($dir.'/*') as $file)unlink($file);rmdir($dir);}
