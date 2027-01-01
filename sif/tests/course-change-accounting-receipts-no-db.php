<?php
declare(strict_types=1);
// Pure canonical certificate/scope tests. No DB, private store or charge.
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\AccountingReceiptOwnership as Accounting;
use Prisma\Sif\Service\TransitionalCourseChangeApprovedEvidence as Evidence;
use Prisma\Sif\Service\TransitionalCourseChangeApprovedRuntime as Runtime;
use Prisma\Sif\Service\TransitionalCourseChangeEvidenceContext as Context;
use Prisma\Sif\Service\TransitionalCourseChangeReceiptEvidence as Receipt;
use Prisma\Sif\Service\TransitionalEnrollmentCommercialEvidence as Commercial;
function ccEqual(mixed $a,mixed $b):void {if($a!==$b)throw new RuntimeException('Scope differs');}
function ccRefuse(callable $fn):void {try{$fn();}catch(DomainException){return;}throw new RuntimeException('Unsafe accounting proof accepted');}
function ccUuid(int $n):string{return sprintf('00000000-0000-4000-8000-%012d',$n);}
$lot=ccUuid(1);$payment=ccUuid(2);$invoice=ccUuid(3);$destLot=ccUuid(4);$destInvoice=ccUuid(5);
$source=['enrollment_id'=>11,'idpag'=>101];
$root=['root_movement_uuid'=>$lot,'root_enrollment_id'=>11,'uuid_payment'=>$payment,'uuid_factura'=>$invoice,'line_id'=>7,'remaining_cents'=>4000];
$coverage=Accounting::coverage(['UUID_PAYMENT'=>$payment,'METODE'=>'TRANSFERENCIA','SOURCE_CHANNEL'=>'INTRANET',
    'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','DS_ORDER'=>null,'IDPAG'=>101,'IMPORT'=>'40.00',
    'DATA_MOVIMENT'=>'2026-12-30 10:00:00','REFERENCIA_BANCARIA'=>'FIXTURE'],[
    ['UUID_MOVEMENT'=>$lot,'UUID_PAYMENT'=>$payment,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','CURRENCY'=>'EUR',
    'ID_INSC_DESTI'=>11,'UUID_FACTURA'=>$invoice,'ID_FACTURA_LINIA'=>7,'IMPORT'=>'40.00']],11,101);
$record=['uuid_payment'=>$payment,'coverage_sha256'=>hash('sha256',json_encode($coverage,JSON_THROW_ON_ERROR)),
    'status'=>'APPROVED','verified_by'=>'test-accounting','owner_key'=>str_repeat('a',64),'proof_sha256'=>str_repeat('b',64),
    'verified_at'=>'2026-12-30 11:00:00.000000','valid_until'=>'2027-01-02 00:00:00.000000'];
$now='2027-01-01 10:00:00.000000';
$proof=Accounting::attest($coverage,$record,$lot,$root,$source,$now);
$scope=$proof+['accounting_certificate'=>$record,'confirmed_charge_cents'=>4000,'original_lot_cents'=>4000,'original_idpag'=>101];
ccEqual($record['owner_key'],Commercial::verifiedOwner($lot,$root,$source,null,$proof));
$target=['enrollment_id'=>12,'idpag'=>102];
$inherited=$root+['incoming_transfer_uuid'=>$destLot,'current_invoice_uuid'=>$destInvoice];
$bound=Receipt::inheritedScope($scope,$destLot,$inherited,$target,101);
if($bound===null)throw new RuntimeException('Certified inherited receipt missing');
ccEqual($record['owner_key'],$bound['owner_key']);ccEqual(101,$bound['original_idpag']);
ccEqual(102,$bound['current_idpag']);ccEqual($invoice,$bound['uuid_factura']);
ccEqual($destInvoice,$bound['current_invoice_uuid']);ccEqual($payment,$bound['uuid_payment']);
ccEqual(null,Receipt::inheritedScope($scope,$destLot,$inherited,$source,101));
ccEqual(null,Receipt::inheritedScope($scope,$destLot,array_replace($inherited,['remaining_cents'=>3999]),$target,101));
foreach([['status'=>'REVOKED'],['valid_until'=>$now],['coverage_sha256'=>str_repeat('e',64)]] as $patch)
    ccRefuse(fn()=>Accounting::attest($coverage,array_replace($record,$patch),$lot,$root,$source,$now));
ccRefuse(fn()=>Accounting::attest($coverage,$record,$lot,$root,$target,$now));
$approval=['origin'=>12,'baseline'=>[12=>['idpag'=>102]],'parts'=>[$destLot=>4000],'roots'=>[$destLot=>$lot],
    'receipt_scope_sha256'=>[$destLot=>Evidence::fingerprint($bound)]];
ccEqual(true,Evidence::approvesReceipt($approval,$bound));
foreach (['owner_key'=>str_repeat('c',64),'original_idpag'=>103,'current_idpag'=>103,
    'remaining_cents'=>3999,'accounting_certificate'=>array_replace($record,['proof_sha256'=>str_repeat('d',64)])] as $k=>$v)
    ccEqual(false,Evidence::approvesReceipt($approval,array_replace($bound,[$k=>$v])));
$candidate=$bound;unset($candidate['verified']);
$packet=['intent'=>['amounts'=>['paid'=>4000,'reserved_at_origin'=>0,'destination_paid'=>4000]],
    'receipt_candidates'=>[$destLot=>['scope'=>$candidate,'candidate_sha256'=>Evidence::fingerprint($bound)]]];
$h=Runtime::scopeHash($bound);
$hashes=Context::nativeOwnershipHashes($packet);
ccEqual(['receipt_scope_hashes'=>[],'accounting_scope_hashes'=>[$h]],$hashes);
Context::assertNativeOwnership($packet,$hashes);
ccRefuse(fn()=>Context::assertNativeOwnership($packet,['receipt_scope_hashes'=>[$h],'accounting_scope_hashes'=>[]]));
$bad=$packet;$bad['receipt_candidates'][$destLot]['scope']['owner_key']=str_repeat('f',64);
ccRefuse(fn()=>Context::nativeOwnershipHashes($bad));
// A distinct TPV scope stays in its own role.
$tpv=array_replace($scope,['evidence_source'=>'PROVIDER_VERIFIED','evidence_ref'=>'tpv-fixture']);
unset($tpv['accounting_certificate'],$tpv['_private_receipt']);
$tpvCandidate=$tpv;unset($tpvCandidate['verified']);
$packet['intent']['amounts']=['paid'=>8000,'reserved_at_origin'=>0,'destination_paid'=>8000];
$packet['receipt_candidates'][$lot]=['scope'=>$tpvCandidate,'candidate_sha256'=>Evidence::fingerprint($tpv)];
ccEqual(['receipt_scope_hashes'=>[Runtime::scopeHash($tpv)],'accounting_scope_hashes'=>[$h]],Context::nativeOwnershipHashes($packet));
echo "PASS canonical transfer receipt, inherited IDPAG, certificate/owner mutation, revocation and separate signed rails\n";
