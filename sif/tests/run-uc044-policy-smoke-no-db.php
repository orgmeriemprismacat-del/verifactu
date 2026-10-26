<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\FactRelationMaintenancePolicy as Policy;

// In-process, read-only PHP policy regression. No PDO, secrets or HTTP.
const UC044_UUID = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
const UC044_ORIGINAL = 'bbbbbbbb-bbbb-cccc-dddd-eeeeeeeeeeee';

function uc044PolicyFixture(): array {
    return [
        'invoice'=>['UUID_FACTURA'=>UC044_UUID,'TIPUS_FACTURA'=>'F1','ESTAT_FACTURA'=>'ISSUED',
            'ESTAT_AEAT'=>'PENDING','SOURCE_CHANNEL'=>'INTRANET'],
        'relations'=>[['ID'=>'1','UUID_FACTURA'=>UC044_UUID,'SOURCE_TYPE'=>'INSCRIPCIO',
            'SOURCE_ID'=>'101','FACTURA_RELACIONADA'=>'700','ID_FACTURA_LINIA'=>'9',
            'RELATION_TYPE'=>'ORIGIN']],
        'lines'=>[['ID'=>'9','UUID_FACTURA'=>UC044_UUID,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'101']],
        'enrollments'=>[['ID'=>'101','FACTURA_RELACIONADA'=>'700','ANY'=>'2026','ENTITAT'=>null]],
        'links'=>[['ID'=>'1','FACTURA_RELACIONADA'=>'999','SIF_UUID_FACTURA'=>UC044_UUID,
            'TIPUS_DOCUMENT'=>'INVOICE','SYNC_STATE'=>'REVIEW_REQUIRED','IDEMPOTENCY_KEY'=>'historic']],
    ];
}
function uc044Rectification(array &$fixture,bool $linked): void {
    $fixture['invoice']['TIPUS_FACTURA']='R4';
    $fixture['links'][0]['TIPUS_DOCUMENT']='RECTIFICATIVA';
    $fixture['relations'][0]['UUID_FACTURA']=UC044_ORIGINAL;
    $fixture['lines'][0]['UUID_FACTURA']=UC044_ORIGINAL;
    if ($linked) $fixture['relations'][]=[
        'ID'=>'2','UUID_FACTURA'=>UC044_UUID,'SOURCE_TYPE'=>'RECTIFICATIVA',
        'SOURCE_ID'=>null,'FACTURA_RELACIONADA'=>null,'ID_FACTURA_LINIA'=>null,
        'RELATION_TYPE'=>'RECTIFIES',
    ];
}
function uc044Assert(bool $ok,string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
function uc044ExpectReason(callable $run,string $reason): void {
    try { $run(); } catch (Throwable $error) {
        uc044Assert($error->getCode()===409 && $error->getMessage()===$reason,
            'Incorrect rejection: '.$error->getMessage());
        return;
    }
    throw new RuntimeException('Expected fail-closed rejection: '.$reason);
}

$tests=[];
$tests['normal_invoice_repair']=static function():void {
    $f=uc044PolicyFixture();$plan=(new Policy())->plan($f,1,'REPAIR_GROUP',700);
    uc044Assert($plan['after']['FACTURA_RELACIONADA']===700
        && $plan['after']['SYNC_STATE']==='VERIFIED','wrong final mapping');
};
$tests['rectification_without_direct_link_denied']=static function():void {
    $f=uc044PolicyFixture();uc044Rectification($f,false);
    uc044ExpectReason(static fn()=>(new Policy())->plan($f,1,'REPAIR_GROUP',700),
        'UC044_RECTIFICATION_SOURCE_LINK_MISSING');
};
$tests['rectification_with_direct_link_allowed']=static function():void {
    $f=uc044PolicyFixture();uc044Rectification($f,true);
    $plan=(new Policy())->plan($f,1,'REPAIR_GROUP',700);
    uc044Assert($plan['after']['SYNC_STATE']==='VERIFIED','rectification not verified');
};
$tests['different_document_rectification_link_rejected']=static function():void {
    $f=uc044PolicyFixture();uc044Rectification($f,true);
    $f['relations'][1]['UUID_FACTURA']=UC044_ORIGINAL;
    uc044ExpectReason(static fn()=>(new Policy())->plan($f,1,'VERIFY_LINK',null),
        'UC044_RECTIFICATION_SOURCE_LINK_MISSING');
};
$tests['unsafe_rectification_can_mark_review']=static function():void {
    $f=uc044PolicyFixture();uc044Rectification($f,false);$f['links'][0]['SYNC_STATE']='VERIFIED';
    $plan=(new Policy())->plan($f,1,'MARK_REVIEW',null);
    uc044Assert($plan['after']['SYNC_STATE']==='REVIEW_REQUIRED'
        && $plan['fiscal_mutation_authorized']===false,'quarantine failed');
};
$tests['foreign_fiscal_line_denied']=static function():void {
    $f=uc044PolicyFixture();$f['lines'][0]['SOURCE_ID']='999';
    uc044ExpectReason(static fn()=>(new Policy())->plan($f,1,'REPAIR_GROUP',700),
        'UC044_ORIGIN_LINE_CONFLICT');
};
$tests['group_reused_across_years_denied']=static function():void {
    $f=uc044PolicyFixture();$f['enrollments'][]=[
        'ID'=>'102','FACTURA_RELACIONADA'=>'700','ANY'=>'2025','ENTITAT'=>null];
    uc044ExpectReason(static fn()=>(new Policy())->plan($f,1,'REPAIR_GROUP',700),
        'UC044_ORIGIN_SCOPE_CONFLICT');
};
$tests['preview_fingerprint_binds_v2_before_and_after']=static function():void {
    $f=uc044PolicyFixture();$plan=(new Policy())->plan($f,1,'REPAIR_GROUP',700);
    uc044Assert(Policy::VERSION==='UC044-WEB-MAPPING-V2','policy version not advanced');
    $expected=Policy::hash([
        'policy'=>Policy::VERSION,'snapshot'=>$f,'link_id'=>1,
        'operation'=>'REPAIR_GROUP','target_group'=>700,
        'before'=>$plan['before'],'after'=>$plan['after'],
    ]);
    uc044Assert(hash_equals($expected,$plan['fingerprint']),
        'preview hash does not bind the approved before/after change');
    $former=Policy::hash([
        'policy'=>Policy::VERSION,'snapshot'=>$f,'link_id'=>1,
        'operation'=>'REPAIR_GROUP','target_group'=>700,
    ]);
    uc044Assert(!hash_equals($former,$plan['fingerprint']),
        'a V1 input-only fingerprint was accepted');
};
$tests['no_fiscal_or_payment_permission']=static function():void {
    $f=uc044PolicyFixture();$plan=(new Policy())->plan($f,1,'REPAIR_GROUP',700);
    uc044Assert($plan['fiscal_mutation_authorized']===false
        && $plan['payment_authorized']===false
        && $plan['individual_invoice_access_authorized']===false,
        'permission regression');
};
$tests['uppercase_legacy_sif_document_can_be_quarantined']=static function():void {
    $f=uc044PolicyFixture();
    $f['invoice']['UUID_FACTURA']=strtoupper(UC044_UUID);
    $f['relations'][0]['UUID_FACTURA']=strtoupper(UC044_UUID);
    $f['lines'][0]['UUID_FACTURA']=strtoupper(UC044_UUID);
    $f['links'][0]['SIF_UUID_FACTURA']=strtoupper(UC044_UUID);
    $f['links'][0]['SYNC_STATE']='VERIFIED';
    $plan=(new Policy())->plan($f,1,'MARK_REVIEW',null);
    uc044Assert($plan['after']['SYNC_STATE']==='REVIEW_REQUIRED'
        && $plan['fiscal_mutation_authorized']===false,
        'legacy uppercase invoice could not be quarantined');
};
$tests['uppercase_rectification_direct_link_is_recognized']=static function():void {
    $f=uc044PolicyFixture();uc044Rectification($f,true);
    $f['invoice']['UUID_FACTURA']=strtoupper(UC044_UUID);
    $f['links'][0]['SIF_UUID_FACTURA']=strtoupper(UC044_UUID);
    $f['relations'][1]['UUID_FACTURA']=strtoupper(UC044_UUID);
    $plan=(new Policy())->plan($f,1,'REPAIR_GROUP',700);
    uc044Assert($plan['after']['SYNC_STATE']==='VERIFIED'
        && $plan['after']['FACTURA_RELACIONADA']===700,
        'uppercase rectification link was not recognized');
};
$passed=0;$failed=0;
foreach ($tests as $name=>$run) {
    try { $run();$passed++;echo '[PASS] '.$name.PHP_EOL; }
    catch (Throwable $error) {$failed++;echo '[FAIL] '.$name.': '.$error->getMessage().PHP_EOL;}
}
echo json_encode(['suite'=>'UC044_POLICY_SMOKE_NO_DB','passed'=>$passed,
    'failed'=>$failed,'mysql_executed'=>false,'http_executed'=>false],JSON_THROW_ON_ERROR),PHP_EOL;
exit($failed===0?0:1);
