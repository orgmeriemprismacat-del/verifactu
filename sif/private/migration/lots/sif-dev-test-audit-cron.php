<?php
declare(strict_types=1);
// Independent private PAY-DEV audit. No application engine, DML, fiscal call,
// approval, production connection or modification of transfer manifests.
final class SifDevTestAudit
{
    const FORMAT='SIF_DEV_TEST_AUDIT_V1';
    const PAGE=500;
    const BUDGET=10.0;
    // Closed catalogue: only business roots. Other SIF tables are inventoried
    // and selected relationships are checked separately, never certified clean.
    const ROOTS=[
        'factura'=>['ID',['IDEMPOTENCY_KEY','NUM_VISIBLE','BILLING_NOM_RAO','BILLING_EMAIL','DESCRIPCIO_OPERACIO','CREATED_BY']],
        'payment_transaction'=>['ID',['IDEMPOTENCY_KEY','SOURCE_CHANNEL','PROVIDER_REF','DS_ORDER','REFERENCIA_BANCARIA','NOTES']],
        'enrollment_fund_movement'=>['ID',['IDEMPOTENCY_KEY','NOTES','CORRELATION_ID']],
        'credit_balance'=>['ID',['IDEMPOTENCY_KEY','SOURCE_TYPE','HOLDER_NOM_RAO']],
        'redsys_payment_intent'=>['UUID_INTENT',['DS_ORDER','SOURCE_TYPE','SOURCE_ID','CREATED_BY']],
        'redsys_notifications'=>['ID',['DS_ORDER','STATUS']],
        'redsys_callback_queue'=>['ID',['STATUS','LAST_ERROR']],
        'commercial_operation'=>['UUID_OPERATION',['IDEMPOTENCY_KEY','SOURCE_TYPE','SOURCE_CHANNEL','SOURCE_ID','CREATED_BY','CLASSIFICATION_REASON']],
        'aeat_submission_attempt'=>['ID',['ENVIRONMENT','ENDPOINT_CODE']],
        'fiscal_queue'=>['ID',['IDEMPOTENCY_KEY','STATUS']],
        'document_job'=>['ID',['IDEMPOTENCY_KEY','STATUS']],
        'notification_outbox'=>['ID',['IDEMPOTENCY_KEY','TEMPLATE_CODE','STATUS','CANCEL_REASON']],
        'course_change_event'=>['UUID_EVENT',['IDEMPOTENCY_KEY','REASON','ACTOR_ID']],
        'enrollment_cancellation_event'=>['ID',['CANCELLATION_REASON']],
        'errors_verifactu'=>['ID',['IDEMPOTENCY_KEY','REASON_CODE','TIPUS_INCIDENCIA']]
    ];
    // Explicit, closed FK-shaped checks. NULL references are not orphans.
    const LINKS=[
        ['factura_linia','UUID_FACTURA','factura','UUID_FACTURA'],
        ['fact_rels','UUID_FACTURA','factura','UUID_FACTURA'],
        ['fact_rels','ID_FACTURA_LINIA','factura_linia','ID'],
        ['factura_documents','UUID_FACTURA','factura','UUID_FACTURA'],
        ['factura_rectificacio','UUID_FACTURA_RECTIFICATIVA','factura','UUID_FACTURA'],
        ['factura_rectificacio','UUID_FACTURA_RECTIFICADA','factura','UUID_FACTURA'],
        ['historical_invoice_legacy_coverage','UUID_FACTURA','factura','UUID_FACTURA'],
        ['invoice_before_payment_coverage','UUID_FACTURA','factura','UUID_FACTURA'],
        ['factura_registres','UUID_FACTURA','factura','UUID_FACTURA'],
        ['fiscal_queue','UUID_FACTURA','factura','UUID_FACTURA'],
        ['payment_allocation','UUID_FACTURA','factura','UUID_FACTURA'],
        ['payment_allocation','UUID_PAYMENT','payment_transaction','UUID_PAYMENT'],
        ['enrollment_fund_movement','UUID_FACTURA','factura','UUID_FACTURA'],
        ['enrollment_fund_movement','UUID_PAYMENT','payment_transaction','UUID_PAYMENT'],
        ['enrollment_fund_movement','UUID_CREDIT','credit_balance','UUID_CREDIT'],
        ['enrollment_fund_movement','ID_FACTURA_LINIA','factura_linia','ID'],
        ['enrollment_fund_movement_provenance','UUID_MOVEMENT','enrollment_fund_movement','UUID_MOVEMENT'],
        ['enrollment_fund_movement_provenance','UUID_SOURCE_MOVEMENT','enrollment_fund_movement','UUID_MOVEMENT'],
        ['credit_balance','UUID_FACTURA_ORIGEN','factura','UUID_FACTURA'],
        ['credit_balance','UUID_FACTURA_RECTIFICATIVA','factura','UUID_FACTURA'],
        ['redsys_callback_queue','NOTIFICATION_ID','redsys_notifications','ID'],
        ['redsys_callback_queue','UUID_INTENT','redsys_payment_intent','UUID_INTENT'],
        ['redsys_callback_queue','UUID_FACTURA','factura','UUID_FACTURA'],
        ['redsys_callback_queue','UUID_PAYMENT','payment_transaction','UUID_PAYMENT'],
        ['commercial_operation','UUID_FACTURA','factura','UUID_FACTURA'],
        ['commercial_operation','UUID_PAYMENT','payment_transaction','UUID_PAYMENT'],
        ['commercial_operation','UUID_INTENT','redsys_payment_intent','UUID_INTENT'],
        ['document_job','UUID_FACTURA','factura','UUID_FACTURA'],
        ['notification_outbox','UUID_FACTURA','factura','UUID_FACTURA'],
        ['notification_outbox','UUID_PAYMENT','payment_transaction','UUID_PAYMENT'],
        ['aeat_submission_attempt','FACTURA_REGISTRE_ID','factura_registres','ID'],
        ['aeat_submission_attempt','FISCAL_QUEUE_ID','fiscal_queue','ID']
    ];
    static function check(bool $ok,string $why):void{if(!$ok)throw new DomainException($why);}
    static function ident(string $s):string{self::check(preg_match('/^[a-zA-Z0-9_]+$/D',$s)===1,'AUDIT_CATALOG');return '`'.$s.'`';}
    static function markers(array $row,array $fields):array{
        $out=[];
        foreach($fields as $f){
            if(!is_scalar($row[$f]??null))continue;
            $v=(string)$row[$f];
            // Explicit token, not arbitrary substring ("contestació", etc.).
            // A marker is a candidate, not proof: a real source may also say test.
            if(preg_match('/(?:^|[^a-z0-9])(?:test|tests|prova|proves|prueba|pruebas|smoke|fixture|dummy|sandbox|demo|qa)(?:$|[^a-z0-9])/i',$v)
                ||($f==='BILLING_EMAIL'&&preg_match('/@(?:example\.(?:com|org|net)|[^@\s]+\.invalid|[^@\s]+\.test)$/iD',$v)))
                $out[]=$f;
        }
        return $out;
    }
    static function invoiceEvidence(array $row,array $claims,array $sources,callable $matches):string{
        if(($row['ESTAT_FACTURA']??null)!=='HISTORICAL'||($row['ESTAT_AEAT']??null)!=='NO_VERIFACTU'||($row['SOURCE_CHANNEL']??null)!=='MIGRACIO')
            return 'NATIVE_OR_UNPROVEN_REVIEW';
        if(count($claims)!==1)return $claims?'MULTIPLE_CLAIMS_REVIEW':'NO_ORIGINAL_CLAIM_REVIEW';
        $c=$claims[0];
        if(($c['SOURCE_TYPE']??null)!=='HISTORIC_WEB_FACTURES'||($c['UUID_FACTURA']??null)!==($row['UUID_FACTURA']??null)
            ||($c['IDEMPOTENCY_KEY']??null)!==($row['IDEMPOTENCY_KEY']??null))return 'CLAIM_MISMATCH_REVIEW';
        $id=(string)($c['SOURCE_ID']??'');
        if(!isset($sources[$id]))return 'ORIGINAL_MISSING_REVIEW';
        return $matches($sources[$id],$row)?'ORIGINAL_FIELDS_MATCH':'ORIGINAL_FIELDS_DIFFER_REVIEW';
    }
    static function rootEvidence(string $table,array $r):string{
        $key=(string)($r['IDEMPOTENCY_KEY']??'');
        if(($table==='payment_transaction'&&($r['SOURCE_CHANNEL']??null)==='MIGRATION'&&str_starts_with($key,'MIG3|CHARGE|'))
            ||($table==='enrollment_fund_movement'&&str_starts_with($key,'MIG3|'))
            ||($table==='credit_balance'&&str_starts_with($key,'MIG3|')))
            return 'MIGRATION_MARKER_UNVERIFIED';
        return 'ORIGIN_NOT_PROVEN_BY_THIS_AUDIT';
    }
    static function has(array $columns,string $table,array $want):bool{return isset($columns[$table])&&!array_diff($want,$columns[$table]);}
    static function read(PDO $db,string $sql,array $args=[]):array{
        self::check($db->inTransaction()&&str_starts_with($sql,'SELECT '),'AUDIT_READ_ONLY');
        return MigrationAnalysisDb::query($db,$sql,$args);
    }
    static function page(PDO $db,string $table,string $pk,array $fields,mixed $cursor):array{
        $full=in_array($table,['factura','payment_transaction','enrollment_fund_movement'],true);
        $column=$full?'*':implode(',',array_map([self::class,'ident'],array_values(array_unique([$pk,...$fields]))));
        return self::read($db,'SELECT '.$column.' FROM '.self::ident($table)
            .($cursor===null?'':' WHERE '.self::ident($pk).'>?').' ORDER BY '.self::ident($pk).' LIMIT '.(in_array($table,['payment_transaction','enrollment_fund_movement'],true)?100:self::PAGE),$cursor===null?[]:[$cursor]);
    }
    static function report(array $s,string $status,?array $error=null):array{
        return ['format'=>self::FORMAT,'run'=>$s['run']??null,'status'=>$status,'updated'=>gmdate('c'),
            'database_writes'=>0,'production_writes'=>0,'go'=>'NO_GO','source_frozen'=>false,
            'stage'=>$s['stage']??'START','roots_completed'=>$s['root_index']??0,'roots_total'=>count(self::ROOTS),
            'roots'=>$s['roots']??[],'relationships_completed'=>$s['link_index']??0,'relationships_total'=>count(self::LINKS),
            'relationships'=>$s['relationships']??[],'inventory'=>$s['inventory']??[],
            'marker_candidates'=>array_sum(array_column($s['roots']??[],'marker_candidates')),
            'note'=>'Markers and unproven origins are review candidates, not evidence for deletion; no all-table cleanliness certification.',
            'error'=>$error];
    }
}
if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__)return;
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
define('PRISMA_BATCH_PRIVATE',true);
ini_set('display_errors','0');umask(0077);
$C=SifDevTestAudit::class;$base=dirname(__DIR__,2).'/migration-data/sif-dev-test-audit';
$start=microtime(true);$s=[];$lock=null;$active=false;$done=false;
$publish=static function(string $status,?array $error=null)use($C,$base,&$s):void{
    MigrationLiveAnalysis::atomic($base.'/report.json',$C::report($s,$status,$error));
};
register_shutdown_function(static function()use(&$active,&$done,$publish):void{
    if($active&&!$done)try{$publish('ERROR',['code'=>'AUDIT_EARLY_EXIT_OR_TIMEOUT']);}catch(Throwable){}
});
try{
    require_once __DIR__.'/sif-dev-transfer.php';
    MigrationPreparation::privateDir(dirname($base));MigrationPreparation::privateDir($base);
    $C::check(!is_link($base.'/lock'),'AUDIT_PATH');
    $lock=fopen($base.'/lock','c');$C::check(is_resource($lock),'AUDIT_LOCK');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "SIF_DEV_TEST_AUDIT_BUSY\n";exit;}
    $active=true;
    $config=__DIR__.'/analysis.local.php';MigrationLiveAnalysis::sourceConfigPrivate($config);
    $c=require $config;MigrationLiveAnalysis::validate($c);
    $run=$c['sif_test_audit_run']??'neteja-proves-20261231-01';
    $C::check(MigrationLiveAnalysis::validRun($run)&&in_array(MigrationLiveAnalysis::sourceMode($c),['direct','direct-existing-account'],true),'AUDIT_RUN');
    $dir=$base.'/'.$run;MigrationPreparation::privateDir($dir);
    $statePath=$dir.'/state.json';$s=['run'=>$run,'stage'=>'CONNECT'];$publish('IN_PROGRESS');
    [$db,$pins]=MigrationAnalysisDb::open($c);
    $dev=$db['sif_dev'];$gest=$db['gestio'];$memberColumns=MigrationLiveAnalysis::map()['inscripcions']['cols'];
    // Same exact read-only sessions/pins as the canonical historical reader.
    foreach([$dev,$gest] as $d){
        $C::check($d->inTransaction()&&$d->exec("SET SESSION time_zone='+00:00'")!==false
            &&$d->query('SELECT @@session.time_zone')->fetchColumn()==='+00:00','AUDIT_READ_ONLY');
    }
    $columns=[];foreach($C::read($dev,'SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION') as $r)$columns[$r['TABLE_NAME']][]=$r['COLUMN_NAME'];
    $primary=[];foreach($C::read($dev,"SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND INDEX_NAME='PRIMARY' ORDER BY TABLE_NAME,SEQ_IN_INDEX") as $r)$primary[$r['TABLE_NAME']][]=$r['COLUMN_NAME'];
    $binding=SifDevTransfer::hash([$C::FORMAT,$pins['sif_dev'],$pins['gestio'],$C::ROOTS,$C::LINKS,$columns,$primary]);
    $inventory=[];foreach($C::read($dev,"SELECT TABLE_NAME,ENGINE,TABLE_ROWS FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME") as $r){
        $table=$r['TABLE_NAME'];$inventory[$table]=['estimated_rows'=>$r['TABLE_ROWS']===null?null:(int)$r['TABLE_ROWS'],
            'policy'=>isset($C::ROOTS[$table])?'ROOT_SCAN':(in_array($table,array_column($C::LINKS,0),true)?'RELATION_CHECK':'INVENTORY_ONLY')];
    }
    $s=is_file($statePath)?MigrationPreparation::read($statePath):['run'=>$run,'binding'=>$binding,'stage'=>'ROOT_SCAN',
        'root_index'=>0,'cursor'=>null,'roots'=>[],'link_index'=>0,'relationships'=>[],'inventory'=>$inventory];
    $C::check(($s['run']??null)===$run&&($s['binding']??null)===$binding&&is_int($s['root_index'])&&is_int($s['link_index'])
        &&$s['root_index']>=0&&$s['root_index']<=count($C::ROOTS)&&$s['link_index']>=0&&$s['link_index']<=count($C::LINKS),'AUDIT_CHECKPOINT');
    $save=static function()use($statePath,&$s,$publish):void{MigrationLiveAnalysis::atomic($statePath,$s);$publish('IN_PROGRESS');};
    do{
        if($s['root_index']<count($C::ROOTS)){
            $s['stage']='ROOT_SCAN';$t=array_keys($C::ROOTS)[$s['root_index']];[$pk,$fields]=$C::ROOTS[$t];
            $row=&$s['roots'][$t];$row??=['rows'=>0,'marker_candidates'=>0,'marker_fields'=>[],'origins'=>[],'status'=>'SCANNING'];
            if(!$C::has($columns,$t,[$pk,...$fields])||($primary[$t]??[])!==[$pk]){
                $row['status']='STRUCTURE_UNVERIFIED';$s['root_index']++;$s['cursor']=null;unset($row);$save();continue;
            }
            $page=$C::page($dev,$t,$pk,$fields,$s['cursor']);
            if(!$page){$row['status']='FINISHED';$s['root_index']++;$s['cursor']=null;unset($row);$save();continue;}
            $claims=[];$sources=[];
            if($t==='factura'){
                $claims=SifDevTransfer::group(SifDevTransfer::select($dev,'historical_invoice_legacy_coverage','UUID_FACTURA',array_column($page,'UUID_FACTURA')),'UUID_FACTURA');
                $ids=array_column(array_merge(...array_values($claims?:[[]])),'SOURCE_ID');
                $sources=array_column(SifDevTransfer::select($gest,'factures','id',$ids),null,'id');
            }
            $provenance=null;
            // Reuse the canonical evidence validators for actual historical
            // payment and fund roots; do not infer legitimacy from MIG3 alone.
            if($t==='payment_transaction')$provenance=SifDevTransfer::stepPayments($dev,$gest,$page,$memberColumns);
            elseif($t==='enrollment_fund_movement')$provenance=SifDevTransfer::stepFunds($dev,$gest,$page,$memberColumns);
            if($provenance!==null)$C::check(count($provenance)===count($page),'AUDIT_PROVENANCE_COUNT');
            $findings=[];
            foreach($page as $i=>$r){
                $markers=$C::markers($r,$fields);
                $origin=$t==='factura'?$C::invoiceEvidence($r,$claims[$r['UUID_FACTURA']]??[],$sources,[SifDevTransfer::class,'originalMatch']):$C::rootEvidence($t,$r);
                if($provenance!==null){
                    $observed=$provenance[$i]['status']??'UNKNOWN_REVIEW';
                    $origin=$observed==='CANDIDATE_REVIEW'?'HISTORICAL_GRAPH_MATCH':($observed==='DEPENDENT_CHARGE_ROOT'?'DEPENDENT_CHARGE_ROOT_UNVERIFIED':'REVIEW_'.$observed);
                }
                $row['rows']++;$row['origins'][$origin]=($row['origins'][$origin]??0)+1;
                if($markers){$row['marker_candidates']++;foreach($markers as $f)$row['marker_fields'][$f]=($row['marker_fields'][$f]??0)+1;}
                // Stable keys only, no names, DNI, mail, raw payload or amount.
                if($markers||($t==='factura'&&$origin!=='ORIGINAL_FIELDS_MATCH')||($provenance!==null&&!in_array($origin,['HISTORICAL_GRAPH_MATCH','DEPENDENT_CHARGE_ROOT_UNVERIFIED'],true)))$findings[]=['key'=>(string)$r[$pk],'origin'=>$origin,'marker_fields'=>$markers];
            }
            if($findings||$t==='factura'||$provenance!==null)MigrationLiveAnalysis::atomic($dir.'/findings-'.hash('sha256',json_encode([$t,$s['cursor']],JSON_THROW_ON_ERROR)).'.json',['table'=>$t,'rows'=>$findings]);
            $next=$page[count($page)-1][$pk];$C::check(is_scalar($next)&&(string)$next!==''&&(string)$next!==(string)$s['cursor'],'AUDIT_CURSOR');
            $s['cursor']=$next;unset($row);$save();continue;
        }
        if($s['link_index']<count($C::LINKS)){
            $s['stage']='RELATION_CHECK';[$child,$fk,$parent,$key]=$C::LINKS[$s['link_index']];
            $label=$child.'.'.$fk.'->'.$parent.'.'.$key;
            if(!$C::has($columns,$child,[$fk])||!$C::has($columns,$parent,[$key]))$r=['status'=>'STRUCTURE_UNVERIFIED','orphans'=>null];
            else try{
                $q='SELECT COUNT(*) n FROM '.$C::ident($child).' c LEFT JOIN '.$C::ident($parent).' p ON c.'.$C::ident($fk).'=p.'.$C::ident($key)
                    .' WHERE c.'.$C::ident($fk).' IS NOT NULL AND p.'.$C::ident($key).' IS NULL';
                $r=['status'=>'CHECKED','orphans'=>(int)$C::read($dev,$q)[0]['n']];
            }catch(PDOException $e){$r=['status'=>'QUERY_UNVERIFIED','orphans'=>null,'mysql_errno'=>(int)($e->errorInfo[1]??0)];}
            $s['relationships'][$label]=$r;$s['link_index']++;$save();continue;
        }
        $s['stage']='COMPLETE';MigrationLiveAnalysis::atomic($statePath,$s);$publish('FINISHED_REVIEW_REQUIRED');$done=true;echo "SIF_DEV_TEST_AUDIT_FINISHED\n";exit;
    }while(microtime(true)-$start<$C::BUDGET);
    $done=true;echo "SIF_DEV_TEST_AUDIT_IN_PROGRESS\n";
}catch(Throwable $e){
    $code=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'AUDIT_ERROR';
    if($active)try{$publish('ERROR',['code'=>$code,'file'=>basename($e->getFile()),'line'=>$e->getLine()]+($e instanceof PDOException?['mysql_errno'=>(int)($e->errorInfo[1]??0)]:[]));}catch(Throwable){}
    $done=true;error_log('SIF_DEV_TEST_AUDIT '.$code);exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
