<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/src/Service/LateDiscountWebSifEvidenceBridge.php';
use Prisma\Sif\Service\LateDiscountWebSifEvidenceBridge as Bridge;

$n=0;
$check=static function(bool $ok,string $label)use(&$n):void {
    if(!$ok)throw new RuntimeException('FAIL: '.$label);++$n;
};
$reject=static function(array $w,array $s,string $label)use($check):void {
    try { Bridge::bindEvidence($w,$s); }
    catch(DomainException){$check(true,$label);return;}
    $check(false,$label);
};
$web=[
    'status'=>'DOCUMENTARY_APPROVAL_RECORDED',
    'id_insc'=>101,'idpag'=>500,'group_enrollment_ids'=>[101],
    'snapshot_fingerprint'=>str_repeat('a',64),
    'reconciliation_complete'=>false,'payer_party_key'=>null,
    'available_surplus_cents'=>null,'financial_effect_authorized'=>false
];
$sif=[
    'id_insc'=>101,'invoice_count'=>1,'has_shared_invoice'=>false,
    'has_ambiguous_relation'=>false,
    'snapshot_fingerprint'=>str_repeat('b',64),
    'reconciliation_complete'=>false,'payer_party_key'=>null,
    'available_surplus_cents'=>null,'financial_effect_authorized'=>false
];
$o=Bridge::bindEvidence($web,$sif);
$check($o['status']==='PAYER_AND_FISCAL_REVIEW','approved needs fiscal payer review');
$check($o['commercial_approval_recorded']===true,'commercial only');
$check($o['reconciliation_complete']===false,'not a completed reconciliation');
$check($o['financial_effect_authorized']===false,'cannot authorize money');
$check($o['payer_party_key']===null && $o['available_surplus_cents']===null,'no payout inferred');
$check(strlen($o['composite_fingerprint'])===64,'composite hash');
$check(Bridge::bindEvidence($web,$sif)['composite_fingerprint']===$o['composite_fingerprint'],'stable');
$w=$web;$w['status']='REVIEW_REQUIRED';
$check(Bridge::bindEvidence($w,$sif)['status']==='COMMERCIAL_APPROVAL_REVIEW','no commercial proof');
$w=$web;$w['group_enrollment_ids']=[101,102];
$check(Bridge::bindEvidence($w,$sif)['status']==='SHARED_SOURCE_REVIEW','shared IDPAG review');
$s=$sif;$s['has_shared_invoice']=true;
$check(Bridge::bindEvidence($web,$s)['status']==='SHARED_SOURCE_REVIEW','shared invoice review');
$s=$sif;$s['has_ambiguous_relation']=true;
$check(Bridge::bindEvidence($web,$s)['status']==='SHARED_SOURCE_REVIEW','legacy relation ambiguous');
$s=$sif;$s['invoice_count']=0;
$check(Bridge::bindEvidence($web,$s)['status']==='FISCAL_COVERAGE_REVIEW','no SIF invoice');
$s=$sif;$s['id_insc']=102;
$reject($web,$s,'mismatched enrollment');
$w=$web;$w['idpag']=-1;
$reject($w,$sif,'invalid IDPAG');
$w=$web;$w['snapshot_fingerprint']='invalid';
$reject($w,$sif,'invalid WEB fingerprint');
$s=$sif;$s['snapshot_fingerprint']='invalid';
$reject($web,$s,'invalid SIF fingerprint');
$w=$web;$w['reconciliation_complete']=true;
$reject($w,$sif,'premature web reconciliation');
$s=$sif;$s['financial_effect_authorized']=true;
$reject($web,$s,'premature SIF financial authorization');
$w=$web;$w['payer_party_key']='PAYER_001';
$reject($w,$sif,'premature payer identity');
$s=$sif;$s['available_surplus_cents']=2000;
$reject($web,$s,'premature surplus');
$w=$web;unset($w['payer_party_key']);
$reject($w,$sif,'missing explicit payer-neutral state');
$w=$web;$w['group_enrollment_ids']=[102];
$reject($w,$sif,'group excludes enrollment');
$w=$web;$w['group_enrollment_ids']=[101,101];
$reject($w,$sif,'duplicate group member');
echo "UC090 WEB/SIF evidence bridge: {$n} PASS / 0 FAIL\n";
