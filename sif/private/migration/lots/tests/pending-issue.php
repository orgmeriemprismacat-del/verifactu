<?php
declare(strict_types=1);
// Synthetic fixtures only. No DB connection, production flags or actual invoices.
define('PRISMA_MIGRATION_ANALYSIS',true);
define('PRISMA_BATCH_PRIVATE',true);
require_once dirname(__DIR__).'/sif-dev-transfer.php';
require_once dirname(__DIR__,2).'/produccio/core.php';
require_once dirname(__DIR__,2).'/produccio/jobs.php';
$n=0;
function pendingOk(bool $condition,string $why):void{global $n;if(!$condition)throw new RuntimeException($why);$n++;}
function pendingReject(callable $f,string $reason):void{
    try{$f();}catch(DomainException $e){pendingOk($e->getMessage()===$reason,'wrong code '.$e->getMessage());return;}
    throw new RuntimeException('accepted '.$reason);
}
$a=['pending_policy'=>MigrationPendingIssue::POLICY,'not_issued'=>true,'source_id'=>101,'owner_source_id'=>102,
    'number'=>'A2024/15','family'=>201,'owner_family'=>202,'amount'=>'15.00','owner_amount'=>'25.00',
    'method'=>'TPV','order'=>'EXAMPLE','members'=>[['id'=>301,'idpag'=>401]]];
$s=['id'=>'101','factura_relacionada'=>'201','num'=>'A2024/15','tipus'=>'A','any'=>'2024','ordre'=>'15','generada'=>null,
    'E_FACT'=>'0','import'=>'15.00','entitat'=>'FIXTURE','forma_pagament'=>'TPV','num_comanda'=>'EXAMPLE'];
$o=array_replace($s,['id'=>'102','factura_relacionada'=>'202','import'=>'25.00']);
$member=array_fill_keys(prodMap()['inscripcions']['cols'],null);
$member=array_replace($member,['ID'=>'301','IDPAG'=>'401','FACTURA_RELACIONADA'=>'201']);
MigrationPendingIssue::source($a,$s,$o);MigrationPendingIssue::members($a,[$member]);pendingOk(true,'source and family');
pendingReject(fn()=>MigrationPendingIssue::source($a,array_replace($s,['generada'=>'2024-01-01']),$o),'PENDING_ISSUE_SOURCE_CHANGED');
pendingReject(fn()=>MigrationPendingIssue::source($a,$s,array_replace($o,['E_FACT'=>'1'])),'PENDING_ISSUE_SOURCE_CHANGED');
pendingReject(fn()=>MigrationPendingIssue::source($a,array_replace($s,['import'=>'16.00']),$o),'PENDING_ISSUE_SOURCE_CHANGED');
pendingReject(fn()=>MigrationPendingIssue::source($a,array_replace($s,['num_comanda'=>'OTHER']),$o),'PENDING_ISSUE_SOURCE_CHANGED');
pendingReject(fn()=>MigrationPendingIssue::source(array_replace($a,['not_issued'=>false]),$s,$o),'PENDING_ISSUE_DECISION');
pendingReject(fn()=>MigrationPendingIssue::members($a,[]),'PENDING_ISSUE_FAMILY_CHANGED');
pendingReject(fn()=>MigrationPendingIssue::members($a,[array_replace($member,['IDPAG'=>'402'])]),'PENDING_ISSUE_MEMBER_CHANGED');
$h=str_repeat('a',64);
$a+=['owner_source_digest'=>MigrationInitialSource::invoice($o),'approved'=>true,'proof'=>$h];
$sd=MigrationInitialSource::invoice($s);
$e=['kind'=>'PENDING_ISSUE','invoice'=>101,'source_digest'=>$sd,'record_policy'=>MigrationDocumentPlan::RECORD_POLICY,
    'member_digests'=>[301=>MigrationInitialSource::digest($member,prodMap()['inscripcions']['cols'])],
    'dev_transfer'=>['key'=>'PENDING_ISSUE:101','source_digest'=>$sd,'dev_digest'=>$h],'decision'=>$a];
$proof=MigrationDocumentPlan::recordEvidence($e);
pendingOk($proof['key']==='PENDING_ISSUE:101'&&MigrationDocumentPlan::stage($e)===2,'new key and order');
MigrationDocumentPlan::recordProof(['format'=>MigrationDocumentPlan::RECORD_POLICY,'apply_authorized'=>false,'records'=>[$proof['key']=>$proof]],$proof);
pendingOk(true,'exact proof');
foreach(['INVOICE','BRIDGE'] as $kind){
    pendingReject(fn()=>MigrationDocumentPlan::supplementDisjoint([$kind.':101'=>$h],['PENDING_ISSUE:101'=>$h]),'PENDING_ISSUE_OVERLAP');
    pendingReject(fn()=>MigrationDocumentPlan::supplementDisjoint(['PENDING_ISSUE:101'=>$h],[$kind.':101'=>$h]),'PENDING_ISSUE_OVERLAP');
}
MigrationDocumentPlan::supplementDisjoint(['INVOICE:102'=>$h],['PENDING_ISSUE:101'=>$h]);pendingOk(true,'distinct retained owner');
prodDevTransferEntry($e);pendingOk(true,'manifest entry');
pendingReject(fn()=>MigrationDocumentPlan::recordEvidence(array_replace($e,['decision'=>array_replace($a,['document'=>'F1'])])),'PENDING_ISSUE_EVIDENCE');
pendingReject(fn()=>prodJob([], $e,null,false),'TRANSFER_RECORD_SCOPE');
pendingOk(prodDocumentWindows([$e,$e],false,true)===[[0],[1]],'independent windows');
if(class_exists(PDO::class)){
    final class PendingStatement extends PDOStatement{
        private array $result=[];private int $count=0;
        function __construct(private PendingPDO $d,private string $q){}
        public function execute(?array $params=null):bool{[$this->result,$this->count]=$this->d->read($this->q,$params??[]);return true;}
        public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->result;}
        public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return false;}
        public function closeCursor():bool{return true;}
        public function rowCount():int{return $this->count;}
    }
    final class PendingPDO extends PDO{
        public array $pending=[];public int $writes=0;public bool $linked=false;
        function __construct(public string $role,public array $source,public array $owner,public array $member,public array $invoice){}
        public function prepare(string $query,array $options=[]):PDOStatement|false{return new PendingStatement($this,$query);}
        public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false{return new PendingStatement($this,$query);}
        public function getAttribute(int $attribute):mixed{return true;}
        public function inTransaction():bool{return true;}
        public function read(string $q,array $args):array{
            if($this->role==='gestio'){
                if(str_contains($q,'FROM factures'))return [[($args[0]===101?$this->source:$this->owner)],0];
                if(str_contains($q,'FROM inscripcions'))return [[$this->member],0];
            }
            if($this->role==='web'&&str_contains($q,'FROM inscripcions'))return [[$this->member],0];
            if($this->role!=='sif')throw new RuntimeException('unexpected query '.$q);
            if(str_contains($q,'information_schema.TABLES'))return [[['ENGINE'=>'InnoDB']],0];
            if(str_contains($q,'information_schema.TRIGGERS'))return [[],0];
            if(str_contains($q,'information_schema.STATISTICS'))return [[['COLUMN_NAME'=>'source_id']],0];
            if(str_contains($q,'information_schema.COLUMNS')){
                $cols=['source_id','original_reference','family_id','original_amount','original_method','original_order','members_json','owner_source_id','owner_uuid','source_digest','owner_source_digest','entry_digest','status'];
                return [array_map(fn($c)=>['COLUMN_NAME'=>$c],$cols),0];
            }
            if(str_contains($q,'FROM factura WHERE IDEMPOTENCY_KEY'))return [$this->linked?[$this->invoice]:[],0];
            if(str_contains($q,'FROM factura WHERE NUM_VISIBLE'))return [[$this->invoice],0];
            if(str_contains($q,'FROM historical_invoice_legacy_coverage'))return [$args[1]===102?[$this->invoice]:[],0];
            if(str_contains($q,'FROM fact_rels WHERE SOURCE_TYPE'))return [$args[1]===102?[$this->invoice+['FACTURA_RELACIONADA'=>202]]:[],0];
            if(str_contains($q,'FROM fact_rels WHERE FACTURA_RELACIONADA'))return [[],0];
            if(str_contains($q,'FROM historical_pending_issue'))return [$this->pending?[$this->pending]:[],0];
            if(str_starts_with($q,'INSERT INTO `historical_pending_issue`')){
                preg_match('/\(([^)]+)\) VALUES/',$q,$m);$keys=explode(',',str_replace('`','',$m[1]));
                $this->pending=array_combine($keys,$args);$this->writes++;return [[],1];
            }
            throw new RuntimeException('unexpected query '.$q);
        }
    }
    $f=['UUID_FACTURA'=>'10000000-0000-4000-8000-000000000001','IDEMPOTENCY_KEY'=>'HISTORIC_WEB_FACTURES:102',
        'NUM_VISIBLE'=>'A2024/15','TOTAL'=>'25.00','ESTAT_FACTURA'=>'HISTORICAL','ESTAT_AEAT'=>'NO_VERIFACTU','SOURCE_CHANNEL'=>'MIGRACIO'];
    $g=new PendingPDO('gestio',$s,$o,$member,$f);$w=new PendingPDO('web',$s,$o,$member,$f);$d=new PendingPDO('sif',$s,$o,$member,$f);
    $private=$a;unset($private['approved'],$private['proof'],$private['owner_source_digest']);
    $candidate=MigrationPendingIssue::candidate($d,$g,$w,$private,['INVOICE:102'=>$a['owner_source_digest']],prodMap()['inscripcions']['cols']);
    pendingOk($candidate['key']==='PENDING_ISSUE:101'&&$candidate['entry']['decision']['approved']===false,'reader candidate not approved');
    $compiled=SifDevTransfer::recordEntry($candidate);$compiled['decision']['proof']=$h;
    pendingOk($compiled['decision']['approved']===true&&MigrationDocumentPlan::recordEvidence($compiled)['source_digest']===$sd,'compilation seals exact source');
    $manifest=['format'=>'GESTIO_INITIAL_DOCUMENTS_V1','source'=>'gestio','source_server'=>'FIXTURE','environment'=>'production','snapshot'=>$h,'approved'=>true,'entries'=>[$compiled],'dev_transfer_manifest'=>$h];
    prodInitialDocumentManifest($manifest,['snapshot'=>$h,'pins'=>['gestio'=>['server'=>'FIXTURE']]]);
    pendingOk(true,'manifest accepted');
    $selected=[];$stats=['overlap_identical'=>0];$proofs=[];
    MigrationDocumentPlan::add($selected,$stats,$proofs,$compiled,0,0,true);
    pendingOk(isset($selected['PENDING_ISSUE:101']),'coordinator keeps candidate');
    pendingReject(fn()=>MigrationPendingIssue::candidate($d,$g,$w,$private,['INVOICE:101'=>$sd],prodMap()['inscripcions']['cols']),'PENDING_ISSUE_PRIOR_SELECTED');
    $j=prodJob(['gestio'=>$g,'web'=>$w,'factures'=>$d],$compiled,null,true);
    pendingOk($j['kind']==='PENDING_ISSUE'&&!isset($j['payload'],$j['event'],$j['pricing']),'no issued invoice or payment job');
    MigrationPendingIssue::execute($d,$j,false);
    pendingOk($d->writes===0,'preview read only');
    MigrationPendingIssue::execute($d,$j,true);
    pendingOk($d->writes===1&&$d->pending['source_id']===101&&$d->pending['owner_uuid']===$f['UUID_FACTURA'],'isolated insert');
    MigrationPendingIssue::execute($d,$j,false,true);pendingOk($d->writes===1,'committed replay read only');
    pendingReject(fn()=>MigrationPendingIssue::execute($d,$j,true),'PENDING_ISSUE_UNOWNED_ROW');
    pendingReject(fn()=>MigrationPendingIssue::guardNoPendingInvoice($d,101),'PENDING_ISSUE_ALREADY_REGISTERED');
    $d->pending['original_amount']='16.00';
    pendingReject(fn()=>MigrationPendingIssue::execute($d,$j,false,true),'PENDING_ISSUE_COMMITTED_CHANGED');
    $d->linked=true;pendingReject(fn()=>MigrationPendingIssue::execute($d,$j,false),'PENDING_ISSUE_ALREADY_LINKED');
    $g->source['import']='16.00';
    pendingReject(fn()=>prodJob(['gestio'=>$g,'web'=>$w,'factures'=>$d],$e,null,true),'PENDING_ISSUE_SOURCE_CHANGED');
}else echo "PDO unavailable; database fixture checks skipped\n";
echo "PENDING_ISSUE contracts: ".$n." OK\n";
