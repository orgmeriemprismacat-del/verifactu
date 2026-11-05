<?php
declare(strict_types=1);
if($argc!==5||extension_loaded('PDO')||extension_loaded('mysqli')||!extension_loaded('mbstring')){
    fwrite(STDERR,"PINNED_NO_DATABASE_PURE_RUNTIME_REQUIRED\n");exit(2);
}
$candidate=realpath($argv[1]);$repo=realpath($argv[2]);$path=realpath($argv[3]);
if($candidate===false||$repo===false||$path===false||hash_file('sha256',$path)!==$argv[4])exit(2);
spl_autoload_register(static function(string $class)use($candidate):void{
    $prefix='Prisma\\Sif\\';if(!str_starts_with($class,$prefix))return;
    $file=$candidate.'/sif/src/'.str_replace('\\','/',substr($class,strlen($prefix))).'.php';
    if(is_file($file))require_once $file;
},true,true);
require $repo.'/sif/src/autoload.php';
use Prisma\Sif\Service\HistoricalInvoiceLineageCorrectionPermit as P;
use Prisma\Sif\Service\HistoricalInvoiceLineageCorrectionReadModel as R;
use Prisma\Sif\Service\HistoricalInvoiceDuplicateAnnotationPolicy as Canonical;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Domain\UuidGenerator;
$checks=0;
function check(bool $v,string $code):void {global $checks;if(!$v)throw new RuntimeException($code);$checks++;}
function rejects(callable $f,string $code):void {
    try{$f();}catch(\Prisma\Sif\Exception\SifException){check(true,$code);return;}
    throw new RuntimeException($code);
}
function encoded(array $v):string {return json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);}
function permutedObjectKeys(mixed $value):mixed {
    if(!is_array($value))return $value;
    foreach($value as $key=>$child)$value[$key]=permutedObjectKeys($child);
    return array_is_list($value)?$value:array_reverse($value,true);
}
function noFloatingValues(mixed $value):bool {
    if(is_float($value))return false;
    if(is_array($value))foreach($value as $child)if(!noFloatingValues($child))return false;
    return true;
}
/** Invoke the actual repositories' pure encoders; never call append or PDO. */
function publisherEncoding(array $before,array $after):array {
    $operations=new OperationalEventRepository(new UuidGenerator());
    $audit=new SifAuditEventRepository(new UuidGenerator());
    $operationEncoder=new ReflectionMethod(OperationalEventRepository::class,'snapshot');
    $auditHasher=new ReflectionMethod(SifAuditEventRepository::class,'snapshotHash');
    return ['op_before'=>$operationEncoder->invoke($operations,$before),
        'op_after'=>$operationEncoder->invoke($operations,$after),
        'audit_before'=>$auditHasher->invoke($audit,$before),
        'audit_after'=>$auditHasher->invoke($audit,$after)];
}
try{
    $bytes=file_get_contents($path);$permit=P::fromJson($bytes,$argv[4]);$source=json_decode($bytes,true,32,JSON_THROW_ON_ERROR);
    check(count($permit->operations())===3&&count($permit->expectedGraph())===9,'EXACT_FINITE_SOURCE_COHORT');
    rejects(static fn()=>P::fromJson($bytes,str_repeat('0',64)),'CALLER_CANNOT_SELF_AUTHORIZE_SHA');
    rejects(static fn()=>P::fromJson($bytes."\n",hash('sha256',$bytes."\n")),'ALTERNATIVE_ARTIFACT_DENIED');
    $altered=$source;$altered['operations'][]=$altered['operations'][0];
    rejects(static fn()=>P::fromJson(encoded($altered),hash('sha256',encoded($altered))),'SCOPE_EXPANSION_DENIED');
    check(!R::scoped('outside-reviewed-history'),'UNRELATED_HISTORY_OUTSIDE_SCOPE');
    $annotations=[];
    foreach($permit->operations()as $op){
        P::assertCompiledOperation($op);$ann=P::annotation($op);$before=P::before($op);$uuid=$op['rectification']['uuid'];
        check(R::scoped($uuid),'SOURCE_UUID_SCOPE_PIN');
        check(R::scopeHashesFor([$op['effective_parent']['uuid']])===[hash('sha256',$uuid)],'NEW_PARENT_LOCATES_ONLY_ITS_REVIEWED_ANNOTATION');
        check(R::scopeHashesFor(['unrelated-invoice'])===[],'UNRELATED_FAMILY_LOADS_NO_ANNOTATION_BODY');
        $effectiveEdge=$op['raw_edge'];$effectiveEdge['UUID_FACTURA_RECTIFICADA']=$op['effective_parent']['uuid'];
        check(in_array($op['effective_parent']['uuid'],R::closureFromEdges([$uuid],[$effectiveEdge]),true),'EFFECTIVE_PARENT_IN_DISPLAY_CLOSURE');
        check(!in_array($op['raw_parent']['uuid'],R::closureFromEdges([$uuid],[$effectiveEdge]),true),'OLD_RAW_PARENT_NOT_FALSE_EFFECTIVE_PARENT');
        R::assertBody($op,$permit->expectedGraph());check(true,'REAL_SOURCE_FULL_BODY_QUALIFIED');
        $changed=$op;$changed['effective_parent']['uuid']=$op['raw_parent']['uuid'];
        rejects(static fn()=>P::assertCompiledOperation($changed),'UNAPPROVED_DESTINATION_DENIED');
        $changed=$op;$changed['actor_type']='HUMAN';
        rejects(static fn()=>P::assertCompiledOperation($changed),'IGNORED_TRACE_METADATA_CANNOT_BYPASS_DIGEST');
        $badBody=$permit->expectedGraph();$badBody[$uuid]['factura'][0]['IDEMPOTENCY_PAYLOAD_HASH']=str_repeat('0',64);
        rejects(static fn()=>R::assertBody($op,$badBody),'HISTORICAL_MATERIAL_HASH_CHANGE_DENIED');
        $pair=['audit'=>[['ACTION'=>P::ACTION,'RESULT'=>'SUCCEEDED','RESOURCE_TYPE'=>'FACTURA','RESOURCE_ID'=>$uuid,
            'CORRELATION_ID'=>P::correlation(),'REQUEST_ID'=>P::correlation(),'ACTOR_TYPE'=>'PROCESS','SOURCE_CHANNEL'=>'MIGRACIO',
            'SOURCE_ENVIRONMENT'=>'TEST','REASON_CODE'=>'APPROVED_LINEAGE_ANNOTATION','BEFORE_HASH'=>R::snapshotHash($before),
            'AFTER_HASH'=>R::snapshotHash($ann),'CHANGESET_JSON'=>encoded($ann)]],
            'operational'=>[['OPERATION_TYPE'=>P::ACTION,'UUID_FACTURA'=>$uuid,'CORRELATION_ID'=>P::correlation(),
                'SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>(string)$op['rectification']['legacy_id'],'UUID_PAYMENT'=>null,
                'FISCAL_IMPACT'=>'NONE','ECONOMIC_IMPACT'=>'NONE','STATUS'=>'COMPLETED','REASON_CODE'=>'APPROVED_LINEAGE_ANNOTATION',
                'ACTOR_TYPE'=>'PROCESS','SOURCE_CHANNEL'=>'MIGRACIO','BEFORE_HASH'=>R::snapshotHash($before),'AFTER_HASH'=>R::snapshotHash($ann),
                'BEFORE_SNAPSHOT_JSON'=>encoded($before),'AFTER_SNAPSHOT_JSON'=>encoded($ann)]]];
        check(R::validatePair($pair,[$op['raw_edge']])===$ann,'PAIRED_ANNOTATION_PURE_CONTRACT');
        check(R::validatePair($pair,[$op['raw_edge']])===$ann,'REPEATED_PURE_VALIDATION_IDENTICAL_NOT_NATIVE_REPLAY');
        $bad=$pair;$bad['audit']=[];rejects(static fn()=>R::validatePair($bad,[$op['raw_edge']]),'MISSING_AUDIT_DENIED');
        $bad=$pair;$bad['audit'][]=$bad['audit'][0];rejects(static fn()=>R::validatePair($bad,[$op['raw_edge']]),'DUPLICATE_AUDIT_DENIED');
        $bad=$pair;$bad['operational'][0]['ECONOMIC_IMPACT']='CHARGE';rejects(static fn()=>R::validatePair($bad,[$op['raw_edge']]),'FINANCIAL_EFFECT_DENIED');
        $bad=$pair;$bad['audit'][0]['ACTOR_TYPE']='HUMAN';rejects(static fn()=>R::validatePair($bad,[$op['raw_edge']]),'FABRICATED_HUMAN_DENIED');
        $bad=$pair;$bad['operational'][0]['SOURCE_ID']='1';rejects(static fn()=>R::validatePair($bad,[$op['raw_edge']]),'WRONG_SOURCE_ID_DENIED');
        $bad=$pair;$bad['audit'][0]['CHANGESET_JSON']='{';rejects(static fn()=>R::validatePair($bad,[$op['raw_edge']]),'INVALID_ANNOTATION_JSON_DENIED');
        $bad=$op['raw_edge'];$bad['DETAILS']='{}';rejects(static fn()=>R::validatePair($pair,[$bad]),'RAW_DETAILS_MUTATION_DENIED');
        $bad=$op['raw_edge'];$bad['UUID_FACTURA_RECTIFICADA']=$op['effective_parent']['uuid'];rejects(static fn()=>R::validatePair($pair,[$bad]),'PHYSICAL_FK_MUTATION_DENIED');
        rejects(static fn()=>R::validatePair($pair,[]),'MISSING_RAW_EDGE_DENIED');
        rejects(static fn()=>R::validatePair($pair,[$op['raw_edge'],$op['raw_edge']]),'DUPLICATE_RAW_DESTINATION_DENIED');
        // Real publisher bytes must survive arbitrary MySQL object-key order.
        // The reviewed operation values/types and list order are unchanged.
        $publishedBefore=Canonical::canonical($before);$publishedAfter=Canonical::canonical($ann);
        $encoding=publisherEncoding($publishedBefore,$publishedAfter);
        check(noFloatingValues($before)&&noFloatingValues($ann),'EXACT_FINITE_SNAPSHOTS_HAVE_NO_FLOATING_AMOUNTS');
        check($encoding['op_before']['hash']===$encoding['audit_before']&&$encoding['op_after']['hash']===$encoding['audit_after'],'ACTUAL_TWO_PUBLISHER_SNAPSHOT_HASHES_AGREE');
        $roundtrip=$pair;
        $roundtrip['audit'][0]['BEFORE_HASH']=$encoding['audit_before'];
        $roundtrip['audit'][0]['AFTER_HASH']=$encoding['audit_after'];
        $roundtrip['operational'][0]['BEFORE_HASH']=$encoding['op_before']['hash'];
        $roundtrip['operational'][0]['AFTER_HASH']=$encoding['op_after']['hash'];
        $roundtrip['audit'][0]['CHANGESET_JSON']=encoded(permutedObjectKeys($publishedAfter));
        $roundtrip['operational'][0]['BEFORE_SNAPSHOT_JSON']=encoded(permutedObjectKeys($publishedBefore));
        $roundtrip['operational'][0]['AFTER_SNAPSHOT_JSON']=encoded(permutedObjectKeys($publishedAfter));
        check(P::hash(R::validatePair($roundtrip,[$op['raw_edge']]))===P::hash($ann),'MYSQL_OBJECT_KEY_PERMUTATION_RETAINS_ALL_PAIRED_CHECKS');
        $drift=$roundtrip;$drift['operational'][0]['AFTER_HASH']=str_repeat('0',64);
        rejects(static fn()=>R::validatePair($drift,[$op['raw_edge']]),'PERMUTED_PAIR_HASH_DRIFT_STILL_REJECTED');
        foreach(['string','float','boolean']as $primitive){
            $typed=$op;$typed['rectification']['legacy_id']=match($primitive){'string'=>(string)$op['rectification']['legacy_id'],'float'=>(float)$op['rectification']['legacy_id'],'boolean'=>true};
            rejects(static fn()=>P::assertCompiledOperation($typed),'SOURCE_PRIMITIVE_TYPE_MUTATION_REJECTED');
        }
        $annotations[]=$ann;
    }
    $mixed=['z'=>['text'=>'0','integer'=>0,'boolean'=>false,'null'=>null,'fraction'=>1.0],'a'=>['first','second']];
    check(R::canonicalSnapshot($mixed)===Canonical::canonical($mixed),'REUSE_EXISTING_CANONICAL_CODEC_WITHOUT_TYPE_COERCION');
    check(R::canonicalSnapshot($mixed)===R::canonicalSnapshot(permutedObjectKeys($mixed)),'OBJECT_KEY_PERMUTATION_ONLY_IS_IGNORED');
    check(R::snapshotHash(['ordered'=>['first','second']])!==R::snapshotHash(['ordered'=>['second','first']]),'LIST_ORDER_CHANGES_HASH');
    check(count(array_unique([R::snapshotHash(['v'=>'0']),R::snapshotHash(['v'=>0]),R::snapshotHash(['v'=>false]),R::snapshotHash(['v'=>null])]))===4,'STRING_INTEGER_BOOLEAN_AND_NULL_REMAIN_DISTINCT');
    check(R::canonicalSnapshot(['v'=>1.0])['v']===1.0,'CANONICAL_CODEC_PRESERVES_FLOAT_VALUE_TYPE');
    check(!str_contains(file_get_contents($candidate.'/sif/src/Service/HistoricalInvoiceLineageCorrectionService.php'),'UPDATE '),'ANNOTATOR_HAS_NO_UPDATE_STATEMENT');
    check(!str_contains(file_get_contents($candidate.'/sif/src/Service/HistoricalInvoiceLineageCorrectionService.php'),'INSERT INTO factura'),'ANNOTATOR_HAS_NO_INVOICE_INSERT');
    echo json_encode(['format'=>'PRISMA_C50_LINEAGE3_REAL_PHP_PURE_TEST_V1','status'=>'PASS','checks'=>$checks,
        'source_reviewed_operations'=>3,'source_bodies'=>9,'paired_record_data_fixtures_not_native_persistence'=>true,
        'no_PDO_or_mysqli'=>true,'database_connections'=>0,'SQL_executed'=>false,'writer_invoked'=>false,
        'native_atomicity_replay_and_reader_SQL_pending'=>true,'artifact_sha256'=>$argv[4],
        'policy_sha256'=>P::POLICY_SHA256,'bindings_sha256'=>P::BINDINGS_SHA256,'raw_edges_or_invoice_material_modified'=>false],JSON_THROW_ON_ERROR),PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,json_encode(['status'=>'FAIL','error_class'=>get_class($e),'error'=>$e->getMessage(),'checks'=>$checks],JSON_THROW_ON_ERROR)."\n");exit(1);}
