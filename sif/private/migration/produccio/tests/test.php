<?php
declare(strict_types=1);
require __DIR__.'/../core.php';
require __DIR__.'/../jobs.php';
function blocked(callable $f):void {
    try{$f();}catch(DomainException){return;}
    throw new Exception('Expected rejection');
}
$map=prodMap();
$bytes=file_get_contents(dirname(__DIR__,2).'/incremental-dev/panell/mapa.json');
$full=prodMapSpec($bytes);
guard(prodMapSpec(str_replace("\n","\r\n",$bytes))===$full&&prodMapSpec(json_encode($full,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT))===$full,'MAP_ENCODING');
$bad=$full;$bad['acredit_cdd']['dest']='gestio_dev';blocked(fn()=>prodMapSpec(json_encode($bad,JSON_THROW_ON_ERROR)));
blocked(fn()=>prodMapSpec('{invalid}'));
guard(count($map)===62&&isset($map['inscripcions'])&&!array_intersect(['params','factures','intranet','fact_rels','facts_rels'],array_keys($map)),'MAP');
$p=['server'=>'11111111-2222-3333-4444-555555555555','account'=>'user@host'];
$actual=$p+['cs'=>'utf8mb4','fk'=>1,'uq'=>1,'modes'=>'STRICT_ALL_TABLES'];
foreach(['gestio','web','factures','intranet_prisma'] as $name)prodPin($name,$actual+['db'=>$name],$p);
foreach(['gestio_dev','web_dev','sif_dev','intra_dev','web_pre','test'] as $bad){
    blocked(fn()=>prodPin($bad,$actual+['db'=>$bad],$p));
    blocked(fn()=>prodPin('web',$actual+['db'=>$bad],$p));
}
blocked(fn()=>prodPin('web',$actual+['db'=>'web_prisma'],$p));
prodPin('web',$actual+['db'=>'web_prisma'],['schema'=>'web_prisma']+$p);
blocked(fn()=>prodPin('web',$actual+['db'=>'web'],['schema'=>'web_prisma']+$p));
blocked(fn()=>prodPin('web',$actual+['db'=>'web_dev'],['schema'=>'web_dev']+$p));
blocked(fn()=>prodPin('factures',$actual+['db'=>'web_prisma'],['schema'=>'web_prisma']+$p));
blocked(fn()=>prodPin('web',$actual+['db'=>'web'],['account'=>'other']+$p));
blocked(fn()=>prodPin('web',$actual+['db'=>'web'],['server'=>'other']+$p));
guard(disposition('x',null,null)==='INSERT'&&disposition('x','a','a')==='UPDATE'&&disposition('x','x','x')==='SAME','IDEMPOTENCY');
blocked(fn()=>disposition('x','x',null));
blocked(fn()=>disposition('x',null,'x'));
blocked(fn()=>disposition('x','z','y'));
guard(prodRowHash(['cols'=>['x']],['x'=>''])!==prodRowHash(['cols'=>['x']],['x'=>null]),'NULL');
$r=['plan'=>'p','mode'=>'preview','results'=>[1],'time'=>time()];
prodApproval($r,'p');
blocked(fn()=>prodApproval($r,'z'));
blocked(fn()=>prodApproval(['time'=>time()-1801]+$r,'p'));
blocked(fn()=>prodApproval(['mode'=>'apply']+$r,'p'));
$c=['pins'=>[$p],'release'=>'r','snapshot'=>'t'];
$b=$c+['environment'=>'production','phase'=>'OFFLINE_BEFORE_OPEN','restore_tested'=>true,'frozen'=>true,'writers_stopped'=>true,'expires'=>time()+600,
    'copies'=>array_fill_keys(['gestio','web','factures','intranet_prisma','files','config'],str_repeat('a',64))];
prodFreeze($b,$c);
foreach(['environment'=>'development','phase'=>'OPEN','restore_tested'=>false,'frozen'=>false,'writers_stopped'=>false,'expires'=>time()-1] as $k=>$v)
    blocked(fn()=>prodFreeze([$k=>$v]+$b,$c));
$s=['id'=>'1','factura_relacionada'=>'2','generada'=>'1','entitat'=>'X','any'=>'2026','ordre'=>'4','num'=>'A2026/4','tipus'=>'A','data'=>'2026-10-10','E_FACT'=>'1','import'=>'25','cif'=>'TEST','rao'=>'T','adreca'=>'','poblacio'=>'','cp'=>''];
$a=['entity'=>'X','type'=>'F1','before'=>0,'issuer'=>[],'country'=>'ES','totals'=>['total'=>'25.00'],'lines'=>[['total'=>'25']]];
$i=prodInvoice($s,$a,[]);
guard($i['legacy_e_fact']===1&&$i['emesa_abans_cobrament']===0&&$i['payment_status']==='UNKNOWN','HISTORY');
blocked(fn()=>prodInvoice($s,['before'=>1]+$a,[]));
blocked(fn()=>prodInvoice($s,$a,[['FACTURA_RELACIONADA'=>3]]));
blocked(fn()=>prodInvoice(['import'=>'26']+$s,$a,[]));
$e=['kind'=>'CHARGE','method'=>'REDSYS','idpag'=>5,'settled'=>true,'date'=>'2026-10-12 00:00:00','ref'=>'R1','amount'=>'10','parts'=>[['amount'=>'10','line'=>1]]];
prodEvent($e);
foreach(['settled'=>false,'idpag'=>19680,'kind'=>'ISSUE','amount'=>'11'] as $k=>$v)blocked(fn()=>prodEvent([$k=>$v]+$e));
echo "PROD controls OK\n";

$spec=['pk'=>['ID'],'cols'=>['ID','x']];
$page=[['ID'=>'1','x'=>'a'],['ID'=>'2','x'=>null]];
$k1=prodHash(['1']);$k2=prodHash(['2']);$h1=prodRowHash($spec,$page[0]);
$plan=prodBulkPlan($spec,$page,[$k1=>$page[0]],[$k1=>$h1]);
guard($plan['counts']===['INSERT'=>1,'UPDATE'=>0,'SAME'=>1]&&array_keys($plan['inserts'])===[$k2],'BULK_PLAN');
guard($plan['proof']===[[$k1,$h1,$h1],[$k2,prodRowHash($spec,$page[1]),null]],'BULK_PROOF');
blocked(fn()=>prodBulkPlan($spec,$page,[$k1=>$page[0]],[]));
blocked(fn()=>prodBulkPlan($spec,$page,[],[$k1=>$h1]));
blocked(fn()=>prodBulkPlan($spec,[$page[0],$page[0]],[],[]));
$changed=['ID'=>'1','x'=>'b'];
guard(prodBulkPlan($spec,$page,[$k1=>$changed],[$k1=>prodRowHash($spec,$changed)])===null,'CAS_FALLBACK');
[$sql,$params]=prodBulkInsertSql('cursos',$page);
guard($sql==='INSERT INTO `cursos` (`ID`,`x`) VALUES (?,?),(?,?)'&&$params===['1','a','2',null],'BULK_SQL');
[$where,$args]=prodBulkFilter(['A','B'],[['1','2'],['3','4']]);
guard($where==='(`A`,`B`) IN ((?,?),(?,?))'&&$args===['1','2','3','4'],'COMPOSITE');
guard(array_map('count',prodBulkChunks(array_fill(0,201,['ID'=>'1','x'=>'x']),1048576))===[100,100,1],'ROW_CAP');
guard(count(prodBulkChunks(array_fill(0,3,['x'=>str_repeat('x',1100)]),4096))===3,'BYTE_CAP');
blocked(fn()=>prodBulkChunks([['x'=>str_repeat('x',4000)]],4096));
blocked(fn()=>prodBulkInsertSql('t',[['x'=>1],['y'=>2]]));
$f1=['kind'=>'INVOICE','decision'=>['type'=>'F1']];
$rect=['kind'=>'INVOICE','decision'=>['type'=>'R1','rectifies'=>[1]]];
$items=[...array_fill(0,21,$f1),$rect,$f1,['kind'=>'BRIDGE'],$f1];
guard(array_map('count',prodDocumentWindows($items,false))===[20,1,1,1,1,1],'DOCUMENT_WINDOWS');
guard(prodDocumentWindows([$f1,$rect],true)===[[0],[1]],'WEB_WINDOW');
echo "PROD bulk contracts OK\n";

$sourceMap=prodMap();$order=MigrationInitialSource::tables($sourceMap);
$tables=array_fill_keys($order,['count'=>0,'pages'=>[]]);$t=$order[0];
$m=$sourceMap[$t];$row=array_fill_keys($m['cols'],'');foreach($m['pk'] as $col)$row[$col]='1';
if(isset($row['import']))$row['import']='0.00';
$digest=MigrationInitialSource::page([$row],$m);$end=prodKey($m,$row);
guard(MigrationInitialSource::digest($row,$m['cols'])===prodRowHash($m,$row),'INITIAL_HASH_COMPAT');
$tables[$t]=['count'=>1,'pages'=>[['n'=>1,'after'=>[],'end'=>$end,'digest'=>$digest]]];
$sealed=['format'=>MigrationInitialSource::FORMAT,'source'=>'gestio','server'=>$p['server'],'map'=>MigrationInitialSource::hash($sourceMap),
    'page_size'=>500,'finished'=>true,'tables'=>$tables];
$groups=MigrationInitialSource::groups($sealed,$sourceMap,$p['server']);
guard(count($groups)===1&&$groups[0]['source_digest']===$digest&&$groups[0]['table_end'],'INITIAL_GROUP');
blocked(fn()=>MigrationInitialSource::groups(['source'=>'web_dev']+$sealed,$sourceMap,$p['server']));
blocked(fn()=>MigrationInitialSource::groups(['finished'=>false]+$sealed,$sourceMap,$p['server']));
blocked(fn()=>MigrationInitialSource::groups($sealed,$sourceMap,'other'));
$changed=$sealed;$changed['tables'][$t]['count']=2;blocked(fn()=>MigrationInitialSource::groups($changed,$sourceMap,$p['server']));
$changed=$sealed;$changed['tables'][$t]['pages'][0]['after']=['wrong'];blocked(fn()=>MigrationInitialSource::groups($changed,$sourceMap,$p['server']));
guard(MigrationInitialSource::invoice(['id'=>'1','import'=>'25'])===MigrationInitialSource::invoice(['import'=>'25.00','id'=>'1']),'INITIAL_INVOICE_CANONICAL');
$decision=['kind'=>'INVOICE','invoice'=>1,'source_digest'=>str_repeat('a',64),'decision'=>['approved'=>true,'proof'=>str_repeat('b',64),'type'=>'F1']];
$dm=['format'=>'GESTIO_INITIAL_DOCUMENTS_V1','source'=>'gestio','source_server'=>$p['server'],'environment'=>'production','snapshot'=>'t','approved'=>true,'entries'=>[$decision]];
$dc=['pins'=>['gestio'=>$p],'snapshot'=>'t'];prodInitialDocumentManifest($dm,$dc);
blocked(fn()=>prodInitialDocumentManifest(['source'=>'gestio_dev']+$dm,$dc));
blocked(fn()=>prodInitialDocumentManifest(['entries'=>[['decision'=>['approved'=>false]]+$decision]]+$dm,$dc));
blocked(fn()=>prodInitialDocumentManifest(['entries'=>[['source_digest'=>'']+$decision]]+$dm,$dc));
guard(prodInitialDocumentOrder($decision)===0&&prodInitialDocumentOrder(['kind'=>'BRIDGE'])===2,'INITIAL_ORDER');
echo "PROD initial source contracts OK\n";

$three=['gestio'=>$p,'web'=>$p,'factures'=>$p];$four=$three+['intranet_prisma'=>$p];
$initialConfig=['migration_scope'=>'INITIAL_WEB','pins'=>$three,'release'=>'r','snapshot'=>'t'];
prodScopePins($initialConfig);
prodScopePins(['pins'=>$four]);
blocked(fn()=>prodScopePins(['pins'=>$three]));
blocked(fn()=>prodScopePins(['pins'=>$four]+$initialConfig));
$backup=['environment'=>'production','phase'=>'OFFLINE_BEFORE_OPEN','restore_tested'=>true,'frozen'=>true,'writers_stopped'=>true,'expires'=>time()+600,
    'pins'=>$three,'release'=>'r','snapshot'=>'t','old_intranet'=>['database'=>'gestio','files_and_config_included'=>true],
    'copies'=>array_fill_keys(['gestio','web','factures','files','config'],str_repeat('a',64))];
prodFreeze($backup,$initialConfig);
blocked(fn()=>prodFreeze(['old_intranet'=>['database'=>'separate','files_and_config_included'=>true]]+$backup,$initialConfig));
blocked(fn()=>prodFreeze(['old_intranet'=>null]+$backup,$initialConfig));
prodFreeze(['old_intranet'=>['database'=>'separate','files_and_config_included'=>true],'copies'=>$backup['copies']+['legacy_intranet'=>str_repeat('b',64)]]+$backup,$initialConfig);
prodInitialFamily([1,2],[2,1],[1]);
prodInitialFamily([],[],[]);
blocked(fn()=>prodInitialFamily([1,2],[1],[1]));
blocked(fn()=>prodInitialFamily([1,2],[1,2],[3]));
blocked(fn()=>prodInitialFamily([1,2],[1,2],[1,1]));
prodInitialMemberProof(['member_digests'=>[]],[]);
blocked(fn()=>prodInitialMemberProof(['member_digests'=>[1=>str_repeat('a',64)]],[]));
echo "Three-role rollback, exact document family and proof controls OK\n";

guard(array_map('count',prodDocumentWindows([...array_fill(0,21,['kind'=>'BRIDGE']),...array_fill(0,21,['kind'=>'PRICE']),['kind'=>'EVENT']],false,true))===[20,1,20,1,1],'INITIAL_HOMOGENEOUS_WINDOWS');

$pairs=['1:2'=>[1,2],'2:1'=>[2,1],'3:8'=>[3,8]];
prodInitialAssertPairs($pairs,[1,2],['2:1'=>[2,1],'1:2'=>[1,2]]);
prodInitialAssertPairs($pairs,[2],['1:2'=>[1,2]]);
blocked(fn()=>prodInitialAssertPairs($pairs,[1,2],['1:2'=>[1,2]]));
blocked(fn()=>prodInitialAssertPairs($pairs,[1,2],['1:2'=>[1,2],'2:1'=>[2,1],'1:9'=>[1,9]]));
blocked(fn()=>prodInitialAssertPairs($pairs,[2],['1:2'=>[1,2],'3:8'=>[3,8]]));
guard(prodInitialSameMap(['a'=>'1','b'=>'2'],['b'=>'2','a'=>'1']),'INITIAL_EDITION_SET_ORDER');
guard(!prodInitialSameMap(['a'=>'1'],['a'=>'2']),'INITIAL_EDITION_SET_DRIFT');
echo "Initial legacy duplicate exact-pair contracts OK\n";

$r=MigrationInitialReconciliation::class;
guard($r::classify('a','a',null,true,true)==='ADOPTABLE','ADOPTION_EXACT');
guard($r::classify('a','b',null,true,true)==='DIFFERENT','ADOPTION_DIFFERENT');
guard($r::classify(null,'a',null,true,true)==='EXTRA_TARGET','ADOPTION_EXTRA');
guard($r::classify('a','a','b',true,true)==='OWNER_DRIFT','ADOPTION_OWNER');
guard($r::classify('a','a',null,false,true)==='EXTRA_FIELDS_REVIEW','ADOPTION_EXTRA_FIELDS');
guard($r::classify('a','a',null,true,false)==='ENROLLMENT_REVIEW','ADOPTION_ENROLLMENT');
guard($r::classify('a','a','a',true,false)==='TRACKED','ADOPTION_TRACKED');
guard($r::classify('a','a','a',false,true)==='EXTRA_FIELDS_REVIEW','ADOPTION_TRACKED_EXTRA_FIELDS');
$ad=prodBulkPlan($spec,$page,[$k1=>$page[0]],[],true);
guard($ad['counts']===['INSERT'=>1,'UPDATE'=>0,'SAME'=>0,'ADOPT'=>1]&&array_keys($ad['adopts'])===[$k1]&&array_keys($ad['inserts'])===[$k2],'ADOPTION_PLAN');
$swapped=prodBulkPlan($spec,$page,[$k2=>$page[1]],[],true);
guard($ad['counts']===$swapped['counts']&&$ad['proof']!==$swapped['proof'],'ADOPTION_PREVIEW_ROW_BINDING');
blocked(fn()=>prodBulkPlan($spec,$page,[$k1=>$changed],[],true));
blocked(fn()=>prodBulkPlan($spec,$page,[$k1=>$page[0]+['new'=>'test']],[],true,['new'=>['constant'=>true,'default'=>null]]));
$adExtra=prodBulkPlan($spec,$page,[$k1=>$page[0]+['new'=>null]],[],true,['new'=>['constant'=>true,'default'=>null]]);
guard($adExtra['counts']['ADOPT']===1,'ADOPTION_DEFAULT_EXTRA');
blocked(fn()=>prodBulkPlan($spec,$page,[$k1=>$page[0]+['new'=>'dynamic']],[],true,['new'=>['constant'=>false,'default'=>'dynamic']]));
$c=$r::counts();$c['ADOPTABLE']=2;
guard($r::summarize(3,2,0,$c,0,2,true)['status']==='PARTIAL_EXACT','ADOPTION_PARTIAL');
guard($r::summarize(2,2,0,$c,0,2,true)['status']==='COMPLETE_EXACT','ADOPTION_COMPLETE');
guard($r::summarize(2,2,1,$c,0,2,true)['status']==='REVIEW_REQUIRED','ADOPTION_ORPHAN_CLAIM');
guard($r::summarize(2,2,0,$c,0,2,false)['status']==='OBSERVATION_STALE','ADOPTION_STALE');
guard(in_array('fact_rels',array_keys($r::PROJECTION_POLICY),true)&&count($r::PROJECTION_POLICY)===19,'PROJECTION_POLICY');
echo "Initial manual-import reconciliation contracts OK\n";

final class MigrationReconciliationFakeStatement extends PDOStatement{
    private array $data;
    public function __construct(array $data){$this->data=$data;}
    public function execute(?array $params=null):bool{return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->data;}
    public function closeCursor():bool{return true;}
}
final class MigrationReconciliationFakePDO extends PDO{
    public array $queries=[];
    public function __construct(private array $data){}
    public function inTransaction():bool{return true;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        $this->queries[]=$query;
        return new MigrationReconciliationFakeStatement(array_shift($this->data));
    }
}
$sp=['pk'=>['ID'],'cols'=>['ID','NAME']];
$a=['ID'=>'1','NAME'=>'origin'];$b=['ID'=>'2','NAME'=>'test'];$c=['ID'=>'3','NAME'=>'extra'];
$srcFake=new MigrationReconciliationFakePDO([[$a,['ID'=>'2','NAME'=>'original']]]);
$webFake=new MigrationReconciliationFakePDO([[$a,$b,$c],[]]);
$part=MigrationInitialReconciliation::page($srcFake,$webFake,'catalog',$sp,[],[]);
guard($part['counts']['ADOPTABLE']===1&&$part['counts']['DIFFERENT']===1&&$part['counts']['EXTRA_TARGET']===1&&$part['end'],'RECONCILIATION_TARGET_PAGE');
guard(!str_contains(implode(' ',$webFake->queries),'FOR UPDATE')&&count($srcFake->queries)===1,'RECONCILIATION_READ_ONLY_PAGE');
$srcFake=new MigrationReconciliationFakePDO([[$a]]);
$webFake=new MigrationReconciliationFakePDO([[$a],[]]);
$part=MigrationInitialReconciliation::page($srcFake,$webFake,'catalog',$sp,[],[],true);
guard($part['counts']['ADOPTABLE']===1&&str_contains($webFake->queries[0],'FOR UPDATE')&&!str_contains($srcFake->queries[0],'FOR UPDATE'),'RECONCILIATION_FROZEN_LOCKS');
echo "Initial manual-import page query contracts OK\n";

// Focused enrollment-only dependency proof does not claim or modify manual courses.
$manualProof=prodInitialManualCatalogueProof(['a'=>'source-full'],['a'=>'dest-full'],['a'=>'business'],['a'=>'business'],[]);
guard(is_string($manualProof)&&$manualProof!==prodInitialManualCatalogueProof(['a'=>'source-full'],['a'=>'other-full'],['a'=>'business'],['a'=>'business'],[]),'FOCUS_CATALOGUE_PROOF');
blocked(fn()=>prodInitialManualCatalogueProof(['a'=>'source-full'],['a'=>'dest-full'],['a'=>'business'],['a'=>'changed'],[]));
blocked(fn()=>prodInitialManualCatalogueProof(['a'=>'source-full'],['b'=>'dest-full'],['a'=>'business'],['a'=>'business'],[]));
blocked(fn()=>prodInitialManualCatalogueProof(['a'=>'source-full'],['a'=>'dest-full'],['a'=>'business'],['a'=>'business'],['a'=>'wrong-owner']));
prodInitialManualCatalogueProof(['a'=>'source-full'],['a'=>'dest-full'],['a'=>'business'],['a'=>'business'],['a'=>'dest-full']);
echo "Focused manual catalogue dependencies remain read-only and proof-bound OK\n";

$epochSpec=['pk'=>['ID'],'cols'=>['ID','antibug']];
$epochPDO=new MigrationReconciliationFakePDO([[['COLUMN_NAME'=>'antibug'],['COLUMN_NAME'=>'modern_other']]]);
guard(prodFocusTimestampCols($epochPDO,'inscripcions',$epochSpec)===['antibug'],'FOCUS_EPOCH_COLUMN_SCOPE');
$epochPDO=new MigrationReconciliationFakePDO([[['ID'=>'2','antibug'=>null,'__MIG_EPOCH_0'=>null],['ID'=>'1','antibug'=>'2025-01-01 01:00:00','__MIG_EPOCH_0'=>'1735689600']]]);
guard(prodFocusEpochs($epochPDO,'inscripcions','ID',['1','2'],['antibug'],true)===[1=>['1735689600'],2=>[null]],'FOCUS_TIMESTAMP_EPOCHS');
guard(str_contains($epochPDO->queries[0],'UNIX_TIMESTAMP(`antibug`)')&&str_contains($epochPDO->queries[0],'FOR UPDATE'),'FOCUS_TIMESTAMP_QUERY');
$invalidPDO=new MigrationReconciliationFakePDO([[['ID'=>'1','antibug'=>'0000-00-00 00:00:00','__MIG_EPOCH_0'=>null]]]);
blocked(fn()=>prodFocusEpochs($invalidPDO,'inscripcions','ID',['1'],['antibug']));
echo "Focused timestamp physical epoch contracts OK\n";
