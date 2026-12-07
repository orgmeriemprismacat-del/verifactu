<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
require __DIR__.'/support/Uc111FaultPdo.php';
require_once dirname(__DIR__).'/private/checkout-release/inc/Uc111JasomCommercialPriceSnapshot.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\NoviceSecretaryOperationResolver;

$saved=getenv('SIF_PAY_WEB_ROOT');putenv('SIF_PAY_WEB_ROOT='.dirname(__DIR__).'/private/checkout-release');
$passed=0;
$check=static function(bool $ok,string $reason)use(&$passed):void{if(!$ok)throw new RuntimeException($reason);++$passed;};
$source=['authority'=>'WEB_COURSE_PRICE_GUARD_V1','course'=>'JASOM','edition'=>'11','price_id'=>7,'hours'=>'30',
    'valid_from'=>'2026-01-01 00:00:00','valid_until'=>null,'base_amount'=>'80.00','net_amount'=>'80.00','discount_type'=>0,
    'base_tariff_sha256'=>CourseRegistrationPriceGuard::baseTariffProof(7,'80.00','2026-01-01 00:00:00',null)];
$json=Uc111JasomCommercialPriceSnapshot::freeze(['base'=>'80.00','net'=>'80.00','discount_type'=>0,'quote_source'=>$source],
    77,707,2026,'11',Uc111JasomFiscalPolicy::currentOrNull());
$legacy=['ID'=>77,'IDPAG'=>707,'DNI'=>'12345678Z','CURS'=>'JASOM','VALIDAT'=>0,'NOM'=>'Joana','COGNOMS'=>'Prova',
    'CORREU'=>'student@example.test','ANY'=>2026,'MES'=>'11','A_PAGAR'=>'80.00'];
$receipt=$legacy+['INSC CURS'=>'1','CHANNEL'=>'CURS','STATUS'=>'COMMITTED','RECEIPT_IDPAG'=>707,
    'TIPUS_DOCUMENT'=>'DNI','PAIS_EMISSOR_DOCUMENT'=>'ES'];
$price=['SOURCE_ID'=>'77','SNAPSHOT_SHA256'=>hash('sha256','uc111:stage-intent:v1|77|707'),'SOURCE_SNAPSHOT_JSON'=>$json,
    'IDPAG'=>707,'CURS'=>'JASOM','A_PAGAR'=>'80.00','TIPUS_DESC'=>0,'ANY'=>2026,'MES'=>'11'];
$webPlans=[['sql'=>'FROM inscripcions i','rows'=>[$legacy]],['sql'=>'JOIN uc107_enrollment_receipt','rows'=>[$receipt]],
    ['sql'=>'FROM web_sif_integration_outbox','rows'=>[$price]],['sql'=>'FROM inscripcions i','rows'=>[$legacy]]];
$sifPlans=[['sql'=>'SELECT op.*','rows'=>[]],['sql'=>'WHERE IDEMPOTENCY_KEY','rows'=>[]],
    ['sql'=>'FROM commercial_operation','rows'=>[]],['sql'=>'INSERT INTO commercial_operation','capture'=>'operation'],
    ['sql'=>'INSERT INTO commercial_operation_party','capture'=>'party'],['sql'=>'FROM discount_validation','rows'=>[]],
    ['sql'=>'INSERT INTO discount_validation','capture'=>'validation']];
$resolver=new NoviceSecretaryOperationResolver(new UuidGenerator());
try{
    $sif=new Uc111FaultPdo($sifPlans);$web=new Uc111FaultPdo($webPlans);
    $result=$resolver->resolve($sif,$web,77,'synthetic-secretary');
    $check($result['course_code']==='JASOM'&&$result['promotion_eligible']&&$result['legacy_status']===0,
        'existing approved origin recovers the missing pending coordinator');
    $check($sif->captured['operation'][2]==='ENROLLMENT'&&$sif->captured['operation'][11]==='PENDING_VALIDATION',
        'canonical stager keeps decision pending, without any grant');
    $check($sif->captured['operation'][15]==='80.00'&&$sif->captured['party'][1]==='legacy-dni-sha256:'.hash('sha256','12345678Z'),
        'original quote and canonical full-document identity are reused');
    $frozen=json_decode($sif->captured['operation'][16],true,32,JSON_THROW_ON_ERROR);
    $check($frozen['price_rule_version']==='UC111_WEB_FROZEN_QUOTE_V1'
        &&$frozen['price_source_ref']==='WEB:JASOM:77:'.hash('sha256',$json),'staged fiscal quote preserves actual source provenance');
    $check($sif->commits===1&&$sif->rollbacks===1&&$web->commits===1&&$web->plans===[]&&$sif->plans===[],
        'source read closes before independently committed SIF staging');
    $check(!array_filter($web->queries,static fn($q)=>preg_match('/FROM\s+(?:preu|descomptes)\b/i',$q)),
        'recovery never queries a current tariff');
    foreach(['missing_receipt','untyped_person','uncommitted_receipt','missing_quote','quote_hash','price_changed','fiscal_missing','sql_failure'] as $fault){
        $plans=$webPlans;$code=409;
        if($fault==='missing_receipt')$plans[1]['rows']=[];
        if($fault==='untyped_person')$plans[1]['rows'][0]['TIPUS_DOCUMENT']=null;
        if($fault==='uncommitted_receipt')$plans[1]['rows'][0]['STATUS']='PENDING';
        if($fault==='missing_quote')$plans[2]['rows']=[];
        if($fault==='quote_hash')$plans[2]['rows'][0]['SNAPSHOT_SHA256']=str_repeat('0',64);
        if($fault==='price_changed')$plans[2]['rows'][0]['A_PAGAR']='100.00';
        if($fault==='fiscal_missing')$plans[2]['rows'][0]['SOURCE_SNAPSHOT_JSON']=Uc111JasomCommercialPriceSnapshot::freeze(
            ['base'=>'80.00','net'=>'80.00','discount_type'=>0,'quote_source'=>$source],77,707,2026,'11',null);
        if($fault==='sql_failure'){$plans[2]['sql_state']='HY000';$code=503;}
        $sif=new Uc111FaultPdo($sifPlans);$web=new Uc111FaultPdo($plans);$refused=false;
        try{$resolver->resolve($sif,$web,77,'synthetic-secretary');}
        catch(SifException $error){$refused=$error->getCode()===$code&&str_starts_with($error->getMessage(),'UC111_JASOM_');}
        $check($refused,$fault.' provides a precise safe diagnostic');
        $check($sif->captured===[]&&$sif->commits===0&&!$sif->active&&!$web->active,$fault.' cannot manufacture a staged origin');
    }
    putenv('SIF_PAY_WEB_ROOT=/unavailable/private-runtime');
    $sif=new Uc111FaultPdo($sifPlans);$web=new Uc111FaultPdo($webPlans);$refused=false;
    try{$resolver->resolve($sif,$web,77,'synthetic-secretary');}
    catch(SifException $error){$refused=$error->getCode()===503&&$error->getMessage()==='UC111_JASOM_CANONICAL_PRIVATE_RUNTIME_UNAVAILABLE';}
    $check($refused&&$sif->captured===[],'missing canonical private sources are explicit, never replaced');
    echo "UC111 real JASOM approved-origin recovery: {$passed} PASS / 0 FAIL (canonical pure validators/stager, synthetic PDO).\n";
}finally{putenv($saved===false?'SIF_PAY_WEB_ROOT':'SIF_PAY_WEB_ROOT='.$saved);}
