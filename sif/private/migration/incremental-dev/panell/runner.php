<?php
declare(strict_types=1);
use Prisma\Sif\Database\{ConnectionFactory,TransactionRunner};
use Prisma\Sif\Service\FiscalRuntimeFlags;
if(PHP_SAPI!=='cli'&&!defined('PRISMA_BATCH_PRIVATE'))exit(1);
umask(0077);
require_once __DIR__.'/web-scope.php';
require_once __DIR__.'/base.php';
require_once __DIR__.'/rang.php';
require_once __DIR__.'/sif.php';
require_once __DIR__.'/canvi.php';
require_once __DIR__.'/preus.php';
require_once __DIR__.'/IncrementalHistoricalImport.php';
require_once dirname(__DIR__,2).'/lots/document-plan.php';
function safety(PDO $d):string{
    $r=[];
    foreach(['fiscal_sequence','fiscal_chain_state'] as $t){
        $parts=array_map(fn($v)=>hash('sha256',serialize($v)),rows($d,'SELECT * FROM '.$t));
        sort($parts);$r[$t]=$parts;
    }
    foreach(['factura_registres','fiscal_queue','notification_outbox'] as $t)
        $r[$t]=single($d,'SELECT count(*) n FROM '.$t)['n'];
    return hash('sha256',serialize($r));
}
function actionDb(array $j):string{
    return match($j['kind']){
        'ROWS'=>$j['dest'],'INVOICE'=>'sif_dev','BRIDGE','PRICE','DOC_FIELDS'=>'web_dev',
        'EVENT'=>$j['event']['kind']==='CHANGE'?'web_dev':'sif_dev',
        default=>throw new DomainException('JOB_TYPE')
    };
}
function verifyCommitted(PDO $d,array $j,array $map):void{
    if($j['kind']==='ROWS'){
        foreach($j['items'] as $x){
            $r=lockedRow($d,$x['table'],$map[$x['table']],$x['key']);
            guard($r&&matches($r,array_replace($x['before']??[],$x['values'])),'COMMITTED_ROW_CHANGED');
        }
    }elseif($j['kind']==='DOC_FIELDS'){
        migrationDocumentFields($d,$j,$map,false,true);
    }elseif($j['kind']==='PENDING_ISSUE'){
        MigrationPendingIssue::execute($d,$j,false,true);
    }elseif($j['kind']==='INVOICE'){
        $f=doc($d,$j['payload']['legacy_id']);
        guard($f['NUM_VISIBLE']===$j['payload']['num_visible']&&cents($f['TOTAL'])===cents($j['payload']['totals']['total']),'COMMITTED_INVOICE_CHANGED');
        verifyHistoricalRelationReferences($d,$j['payload'],$f['UUID_FACTURA']);
        verifyHistoricalExtraMetadata($d,$j,$f);
    }elseif($j['kind']==='BRIDGE'){
        if($j['uuid']!==null){
            $r=single($d,'SELECT * FROM fact_rels WHERE FACTURA_RELACIONADA=? AND SIF_UUID_FACTURA=?',[$j['source']['factura_relacionada'],$j['uuid']]);
            if(isset($j['record_evidence']))guard(matches($r,['TIPUS_DOCUMENT'=>$j['document'],'FORMA_PAGAMENT'=>$j['method']]),'COMMITTED_BRIDGE_CHANGED');
        }
        else single($d,"SELECT ID FROM fact_rels WHERE FACTURA_RELACIONADA=? AND SUBSTRING_INDEX(IDEMPOTENCY_KEY,':',2)=?",[$j['source']['factura_relacionada'],'HISTORIC_WEB_FACTURES:'.$j['source']['id']]);
    }elseif($j['kind']==='PRICE'){
        foreach($j['pricing']['members'] as $m){
            $table=isset($m['affiliate'])?'usoc_affiliate_enrollment_price_snapshot':'course_enrollment_pricing_snapshot';
            $r=single($d,'SELECT * FROM '.ident($table).' WHERE ID_INSC=? AND IDPAG=?',[$m['student'],$j['pricing']['idpag']]);
            guard(cents($r['NET_AMOUNT'])===cents($m['base'])-cents($m['discount']),'COMMITTED_PRICE_CHANGED');
        }
    }else{
        $e=$j['event'];$k=$e['kind'];$key='MIG3|'.$k.'|'.$e['ref'];
        if($k==='CHANGE')single($d,'SELECT ID FROM historical_course_change_evidence WHERE SOURCE_ENROLLMENT_ID=? AND TARGET_ENROLLMENT_ID=?',[$e['origin'],$e['target']]);
        elseif(in_array($k,['CHARGE','REFUND'],true)){
            $p=single($d,"SELECT UUID_PAYMENT,IMPORT FROM payment_transaction WHERE IDEMPOTENCY_KEY=? AND ESTAT='CONFIRMED' AND TIPUS_MOVIMENT=?",[$key,$k]);
            $a=single($d,'SELECT SUM(IMPORT_ASSIGNAT) s FROM payment_allocation WHERE UUID_PAYMENT=?',[$p['UUID_PAYMENT']]);
            $m=single($d,'SELECT SUM(IMPORT) s FROM enrollment_fund_movement WHERE UUID_PAYMENT=? AND MOVEMENT_TYPE=?',[$p['UUID_PAYMENT'],$k==='REFUND'?'REFUND_EXIT':'EXTERNAL_ALLOCATION']);
            guard(cents($a['s'])===cents($p['IMPORT'])&&cents($m['s'])===cents($e['amount'])&&cents($a['s'])===cents($e['amount']),'COMMITTED_PAYMENT_CHANGED');
        }else{
            $r=single($d,'SELECT IMPORT FROM enrollment_fund_movement WHERE IDEMPOTENCY_KEY=?',[$key.'|FUND']);
            guard(cents($r['IMPORT'])===cents($e['amount']),'COMMITTED_FUND_CHANGED');
        }
    }
}
function runOne(array $dbs,array $map,array $j,bool $write,string $vault,string $plan):string{
    $b=actionDb($j);$d=$dbs[$b];$sif=$dbs['sif_dev'];$web=$dbs['web_dev'];$gest=$dbs['gestio_dev'];
    return migrationUnit($d,$gest,$web,$sif,$j,$map,$write,$vault,$plan);
}
function migrationBodyHash(array $j):string{
    // Packaging may change between runs; the exact per-record evidence stays
    // in the journal body. Legacy jobs retain their existing hash.
    if(isset($j['record_evidence']))unset($j['proof']);
    return hash('sha256',serialize($j));
}
function migrationUnit(PDO $d,PDO $gest,PDO $web,PDO $sif,array $j,array $map,bool $write,string $vault,string $plan,bool $productionInitial=false):string{
    $event=$j['event']??null;
    $key=$event?hash('sha256',$event['kind'].'|'.$event['ref']):$j['id'];
    $body=migrationBodyHash($j);
    schema($d,'prisma_migration_v3');
    if($j['kind']==='PENDING_ISSUE'){
        guard($productionInitial&&$d===$sif,'PENDING_ISSUE_SCOPE');
        MigrationPendingIssue::recheck($gest,$web,$j['pending_issue'],$j['pending_evidence'],prodMap()['inscripcions']['cols']);
    }
    $ledger=rows($d,'SELECT body_hash FROM prisma_migration_v3 WHERE job_key=? FOR UPDATE',[$key]);
    if($ledger){guard($ledger[0]['body_hash']===$body,'LEDGER_CONFLICT');verifyCommitted($d,$j,$map);return 'ALREADY_COMMITTED';}
    if(isset($j['source']))pinned($gest,'factures','id',$j['source']);
    foreach($j['sources']??[] as $src)pinned($gest,'factures','id',$src);
    foreach($j['students']??[] as $student)pinned($web,'inscripcions','ID',$student);
    if($d===$sif&&$j['kind']!=='PENDING_ISSUE'){
        $tables=['factura','factura_linia','fact_rels','historical_invoice_legacy_coverage','sif_audit_event','operational_event'];
        $tables=array_merge($tables,$event?['payment_transaction','payment_allocation','enrollment_fund_movement','enrollment_fund_movement_provenance','credit_balance','payment_external_receipt_claim']:['factura_documents','factura_rectificacio','invoice_before_payment_coverage']);
        foreach($tables as $t)schema($d,$t);
    }
    if($j['kind']==='ROWS'&&$j['items'][0]['table']==='inscripcions'){
        foreach($j['items'] as $x){
            $a=array_replace($x['before']??[],$x['values']);
            if(!$x['before']&&(int)$a['IDPAG']>0){
                guard(!rows($sif,'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=? LIMIT 1',[$a['IDPAG']]),'IDPAG_PAYMENT_EXISTS');
                guard(!rows($sif,'SELECT UUID_INTENT FROM redsys_payment_intent WHERE IDPAG=? LIMIT 1',[$a['IDPAG']]),'IDPAG_INTENT_EXISTS');
            }
        }
    }
    if($event)evidence($d,$event);
    $before=$write&&$d===$sif?safety($sif):null;
    switch($j['kind']){
        case 'ROWS':
            $floor=null;
            if(($j['clock']??null)==='UTC'&&$j['items'][0]['table']==='inscripcions'){
                guard(is_int($j['sequence_floor']??null)&&$j['sequence_floor']>=0,'SEQUENCE_FLOOR');
                $floor=$j['sequence_floor'];
                foreach(['payment_transaction','redsys_payment_intent'] as $t)
                    $floor=max($floor,(int)single($sif,'SELECT COALESCE(MAX(IDPAG),0) n FROM '.ident($t))['n']);
            }
            processRows($d,$j,$map,$write,$floor);break;
        case 'DOC_FIELDS':migrationDocumentFields($d,$j,$map,$write);break;
        case 'INVOICE':invoiceJob($d,$j,$write,$vault);break;
        case 'PENDING_ISSUE':MigrationPendingIssue::execute($d,$j,$write);break;
        case 'PRICE':pricing($d,$j,$write,$productionInitial);break;
        case 'BRIDGE':bridge($web,$sif,$j,$write);break;
        case 'EVENT':
            if($event['kind']==='CHANGE')changeEvidence($web,$sif,$j,$write);
            else economic($sif,$j,$write);
            break;
    }
    if(!$write)return 'CHECKED';
    guard($d->inTransaction(),'LOST_TRANSACTION');
    if($before!==null)guard($before===safety($sif),'FISCAL_DRIFT');
    verifyCommitted($d,$j,$map);
    insertRow($d,'prisma_migration_v3',['job_key'=>$key,'body_hash'=>$body,'plan_hash'=>$plan,'job_type'=>$event['kind']??$j['kind'],'evidence'=>$event['proof']??($j['record_evidence']['entry_digest']??($j['kind']==='DOC_FIELDS'?$j['proof']:null))]);
    return 'COMMITTED';
}
function verifyProofs(array $j,string $directory):void{
    $refs=[];
    foreach($j['items']??[] as $i){
        if(in_array($i['table'],['inscripcions','factures'],true))guard(!empty($i['proof']),'ROW_EVIDENCE');
        if(isset($i['proof']))$refs[]=$i['proof'];
    }
    if($j['kind']!=='ROWS')$refs[]=$j['event']['proof']??$j['pricing']['proof']??$j['proof']??'';
    foreach(array_unique($refs) as $h){
        guard(preg_match('/^[a-f0-9]{64}$/D',$h),'EVIDENCE_HASH');
        $file=$directory.'/'.$h;
        guard(is_file($file)&&!is_link($file)&&filesize($file)>0&&hash_equals($h,hash_file('sha256',$file)),'EVIDENCE_BYTES');
        if(isset($j['record_evidence'])){
            require_once dirname(__DIR__,2).'/lots/document-plan.php';
            guard(filesize($file)<=1048576,'TRANSFER_RECORD_PROOF_SIZE');
            MigrationDocumentPlan::recordProof(json_decode(file_get_contents($file),true,64,JSON_THROW_ON_ERROR),$j['record_evidence']);
        }
        if($j['kind']==='DOC_FIELDS'){
            $proof=json_decode(file_get_contents($file),true,64,JSON_THROW_ON_ERROR);
            guard(($proof['format']??null)==='DEV_CHECKSUM_DOCUMENT_FIELDS_V1'&&($proof['rule']??null)==='DEC-MIG-DEV-LOTS-DEFINITIUS-2026-12-31-14'
                &&($proof['apply_authorized']??null)===false&&($proof['documents']??null)===$j['documents'],'DOC_FIELDS_PROOF');
        }
    }
}
function runPanel(bool $apply):void{
    if(PHP_SAPI!=='cli')exit(1);
    devBatch(require __DIR__.'/local.php',$apply);
}
function devBatch(array $c,bool $apply):array{
    $root=$c['sif_root'];require_once $root.'/src/autoload.php';
    $config=require $root.'/config/sif.php';
    guard(getenv('SIF_ENV')==='development'&&$config['env']==='development'&&!FiscalRuntimeFlags::aeatEnabled()&&!FiscalRuntimeFlags::qrEnabled(),'TRANSITIONAL_DEV_ONLY');
    $upstream=trim(str_replace("\r\n","\n",file_get_contents($root.'/src/Service/HistoricalInvoiceMigrationService.php')));
    guard(hash('sha256',$upstream)==='0cc91beb5fd2a7e6fcc06ab5c4d81ca7dff14d7145c6282d8e4663de56054218','SERVICE_VERSION');
    $path=$c['plan'];$plan=$c['sha256'];$clock=hrtime(true);
    $start=(int)$c['start'];$limit=(int)$c['limit'];guard($start>=1&&$limit>=1&&$limit<=500,'RANGE');
    $selected=verifiedRange($path,$plan,$start,$limit);
    // New direct DEV plans use UTC for actual TIMESTAMP instants. Keep old
    // plans in their original session profile; never mix clock contracts.
    $clocks=array_values(array_unique(array_map(fn($j)=>$j['clock']??'LEGACY',$selected)));
    guard(count($clocks)===1&&in_array($clocks[0],['UTC','LEGACY'],true),'PLAN_CLOCK');
    $utc=$clocks[0]==='UTC';
    $receipt=__DIR__.'/check-'.$plan.'-'.$start.'-'.$limit.'.json';
    if($apply){
        guard(($c['apply_digest']??'')===$plan.':'.$start.':'.$limit&&is_file($receipt),'PREVIEW_REQUIRED');
        $prior=json_decode(file_get_contents($receipt),true,64,JSON_THROW_ON_ERROR);
        if(isset($c['receipt']))guard(hash_equals($c['receipt'],hash('sha256',json_encode($prior,JSON_THROW_ON_ERROR))),'RECEIPT');
        guard($prior['ok']===true&&$prior['servers']===$c['servers']&&$prior['time']>=time()-3600,'STALE_PREVIEW');
    }
    $dbs=['sif_dev'=>ConnectionFactory::make($config)];
    // Same existing WEB DEV credential and private owner as the panel preflight.
    // Never call the unrelated general PAY reader or accept another WEB account.
    $dbs['web_dev']=DevMigrationWebScope::open($config,$c['web_dev']);
    $conn=$c['gestio_dev'];
    $dbs['gestio_dev']=new PDO($conn['dsn'],$conn['user'],$conn['password'],[PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false]+($conn['options']??[]));
    foreach($dbs as $b=>$d){
        $d->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$d->setAttribute(PDO::ATTR_EMULATE_PREPARES,false);
        if($utc){
            require_once dirname(__DIR__,2).'/lots/initial-source.php';
            MigrationInitialSource::prepareSession($d);
            guard($d->exec("SET SESSION time_zone='+00:00'")!==false&&$d->query('SELECT @@session.time_zone')->fetchColumn()==='+00:00','PLAN_CLOCK');
        }
        $p=single($d,'SELECT DATABASE() db,@@server_uuid srv,@@foreign_key_checks fk,@@unique_checks uq,@@session.sql_mode modes,@@character_set_connection cs');
        guard($p['db']===$b&&$p['srv']===$c['servers'][$b]&&$p['fk']&&$p['uq']&&$p['cs']==='utf8mb4'&&str_contains($p['modes'],'STRICT_'),'PIN_'.$b);
        guard((int)single($d,"SELECT GET_LOCK(?,0) AS l",['prisma.migration.v3.'.$b])['l']===1,'BUSY');
    }
    $map=json_decode(file_get_contents(__DIR__.'/mapa.json'),true,64,JSON_THROW_ON_ERROR);
    if($apply)DevMigrationWebScope::registerWriter($dbs['web_dev'],$map);
    $report=['ok'=>false,'servers'=>$c['servers'],'time'=>time(),'results'=>[]];
    $file=$apply?__DIR__.'/apply-'.$plan.'-'.$start.'.json':$receipt;
    $baseline=safety($dbs['sif_dev']);
    $report['safety']=$baseline;
    if($apply)guard(($prior['safety']??null)===$baseline&&count($prior['results'])===count($selected),'DEV_PREVIEW_DRIFT');
    $save=static function()use(&$report,$file){
        guard(file_put_contents($file.'.tmp',json_encode($report,JSON_THROW_ON_ERROR),LOCK_EX)!==false&&rename($file.'.tmp',$file),'REPORT');
    };
    $save();
    foreach($selected as $i=>$j){
        $opClock=hrtime(true);
        $name=actionDb($j);$d=$dbs[$name];$report['line']=$i;
        try{
            if($apply)guard(($prior['results'][$i-$start][1]??null)===$j['id'],'PREVIEW_JOB_MISMATCH');
            verifyProofs($j,$c['evidence']);
            $action=fn(PDO $_)=>runOne($dbs,$map,$j,$apply,$c['vault'],$plan);
            if($apply)$state=(new TransactionRunner($d))->run($action);
            else{
                $d->beginTransaction();
                try{$state=$action($d);}finally{if($d->inTransaction())$d->rollBack();}
            }
            $report['results'][]=[$i,$j['id'],$state,$j['event']['kind']??$j['kind'],round((hrtime(true)-$opClock)/1e6,3)];
        }catch(Throwable $x){
            $report['error']=[$x instanceof DomainException&&preg_match('/^[A-Za-z0-9_]+$/D',$x->getMessage())?$x->getMessage():get_class($x),basename($x->getFile()),$x->getLine()];
            $save();throw $x;
        }
        if($apply)$save();
    }
    guard(count($report['results'])>0&&$baseline===safety($dbs['sif_dev']),'EMPTY_OR_CHANGED');
    $report['elapsed_ms']=round((hrtime(true)-$clock)/1e6,3);$report['next']=$i+1;$report['ok']=true;$save();
    return $report;
}

