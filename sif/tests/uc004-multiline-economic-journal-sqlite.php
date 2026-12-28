<?php
declare(strict_types=1);
// Reuse the canonical V7 payload and cent-exact tests. Isolated SQL fixture;
// FOR UPDATE stripped only in fixture, no real fiscal or payment operations.
require __DIR__.'/uc004-multiline-no-db.php';
use Prisma\Sif\Repository\Uc004MultilineEconomicJournal;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
final class Uc004JournalFixture extends PDO {
    public function __construct(){parent::__construct('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);}
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        return parent::prepare(str_replace(' FOR UPDATE','',$query),$options);
    }
}
if(!in_array('sqlite',PDO::getAvailableDrivers(),true))exit(77);
$db=new Uc004JournalFixture();
foreach([
'factura(UUID_FACTURA TEXT PRIMARY KEY,IDEMPOTENCY_KEY TEXT,IDEMPOTENCY_PAYLOAD_HASH TEXT,TIPUS_FACTURA TEXT,TIPUS_SERIE TEXT,EMESA_ABANS_COBRAMENT INT,ESTAT_FACTURA TEXT,TOTAL TEXT)',
'billing_profile_history(SUBJECT_TYPE TEXT,SUBJECT_ID TEXT,VERSION_NO INT,SNAPSHOT_HASH TEXT,BILLING_SNAPSHOT_JSON TEXT)',
'sif_audit_event(ID INTEGER PRIMARY KEY,RESOURCE_TYPE TEXT,RESOURCE_ID TEXT,ACTION TEXT,RESULT TEXT,AFTER_HASH TEXT)',
'factura_registres(UUID_FACTURA TEXT,TIPUS_REGISTRE TEXT,PAYLOAD_JSON TEXT)',
'factura_linia(ID INTEGER PRIMARY KEY,UUID_FACTURA TEXT,ORDRE INT,CONCEPTE TEXT,DETALL TEXT,SOURCE_TYPE TEXT,SOURCE_ID INT,IMPORT_BASE TEXT,DESC_IMPORT TEXT,BASE_IMPOSABLE TEXT,IVA_REGIM TEXT,IVA_PCT TEXT,IVA_IMPORT TEXT,TOTAL TEXT)',
'fact_rels(UUID_FACTURA TEXT,SOURCE_TYPE TEXT,SOURCE_ID INT,IDPAG INT,RELATION_TYPE TEXT,ID_FACTURA_LINIA INT)',
'invoice_before_payment_coverage(UUID_FACTURA TEXT,SOURCE_TYPE TEXT,SOURCE_ID INT,IDEMPOTENCY_KEY TEXT)',
'payment_transaction(UUID_PAYMENT TEXT PRIMARY KEY,TIPUS_MOVIMENT TEXT,ESTAT TEXT,IMPORT TEXT,METODE TEXT,PROVIDER_REF TEXT,IDEMPOTENCY_KEY TEXT)',
'payment_allocation(UUID_PAYMENT TEXT,UUID_FACTURA TEXT,IMPORT_ASSIGNAT TEXT,TIPUS_ASSIGNACIO TEXT)',
'enrollment_fund_movement(UUID_MOVEMENT TEXT,MOVEMENT_TYPE TEXT,UUID_PAYMENT TEXT,UUID_FACTURA TEXT,ID_FACTURA_LINIA INT,ID_INSC_ORIGEN INT,ID_INSC_DESTI INT,IMPORT TEXT,UUID_CREDIT TEXT)',
'credit_balance(UUID_CREDIT TEXT PRIMARY KEY,UUID_FACTURA_ORIGEN TEXT,UUID_FACTURA_RECTIFICATIVA TEXT,SOURCE_TYPE TEXT,IMPORT_ORIGINAL TEXT)',
'enrollment_fund_movement_provenance(UUID_MOVEMENT TEXT,UUID_SOURCE_MOVEMENT TEXT,RELATION_TYPE TEXT,IMPORT TEXT)',
'factura_rectificacio(UUID_FACTURA_RECTIFICADA TEXT,UUID_FACTURA_RECTIFICATIVA TEXT,MODE_RECTIFICACIO TEXT)',
'uc004_multiline_economic_event(ID INTEGER PRIMARY KEY,UUID_FACTURA TEXT,EVENT_UUID TEXT,EVENT_KIND TEXT,ORIGINAL_SNAPSHOT_HASH TEXT,EVENT_HASH TEXT,EVENT_JSON TEXT,UNIQUE(UUID_FACTURA,EVENT_UUID))'
] as $table)$db->exec('CREATE TABLE '.$table);
$db->beginTransaction();
$invoice='00000000-0000-0000-0000-000000000099';
$hash=(new PayloadIdempotencyValidator())->calculateHash($p);
$db->prepare("INSERT INTO factura VALUES(?,?,?,'F1','A',1,'ISSUED',?)")->execute([$invoice,$p['idempotency_key'],$hash,$p['totals']['total']]);
$db->prepare("INSERT INTO billing_profile_history VALUES('FACTURA',?,1,?,?)")->execute([$invoice,$hash,json_encode($p)]);
$db->prepare("INSERT INTO sif_audit_event VALUES(1,'FACTURA',?,'CONFIRM_FISCAL_SNAPSHOT','SUCCEEDED',?)")->execute([$invoice,$hash]);
$db->prepare("INSERT INTO factura_registres VALUES(?,'ALTA',?)")->execute([$invoice,json_encode($p)]);
foreach($p['lines'] as $i=>$l)$db->prepare('INSERT INTO factura_linia VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([
    $i+1,$invoice,$i+1,$l['concept'],$l['detail'],$l['source_type']??null,$l['source_id']??null,$l['import_base'],$l['discount_amount'],
    $l['taxable_base'],$l['iva_regim'],$l['iva_pct'],$l['iva_import'],$l['total']]);
foreach($p['relations'] as $r){
    $db->prepare("INSERT INTO fact_rels VALUES(?,'INSCRIPCIO',?,?,'ORIGIN',1)")->execute([$invoice,$r['source_id'],$r['idpag']]);
    $db->prepare("INSERT INTO invoice_before_payment_coverage VALUES(?,'INSCRIPCIO',?,?)")->execute([$invoice,$r['source_id'],$p['idempotency_key']]);
}
$j=new Uc004MultilineEconomicJournal();
check(array_sum($j->read($db,$invoice)['pending'])===48840,'persisted native original and complete acceptance reconcile');
check(Uc004MultilineEconomicJournal::discover($db,$invoice)===$t,'native discovery preserves signed target topology');
reject(fn()=>\Prisma\Sif\Service\Uc004MultilinePaymentOwner::assertRoute($db,['allocations'=>[['uuid_factura'=>$invoice]]]),'legacy payment writer cannot bypass multiline owner');
$account=$j->account($db,$invoice);
$choices=\Prisma\Sif\Service\Uc004MultilineRectificationOwner::members($account);
$choice=array_values(array_filter($choices,fn($row)=>$row['target']==='E:2'))[0];
$proposal=\Prisma\Sif\Service\Uc004MultilineRectificationOwner::correction($account,[['line_index'=>$choice['line_index'],'final_amount'=>'20.00']],'DIFERENCIES','R1');
check($proposal['uc004_multiline_final_bases']===['E:2'=>'20.00']&&$proposal['fiscal']['total']==='-24.20','free line proposal preserves real VAT and final base');
$scope=['members'=>[],'target_allocations'=>$account['state']['pending'],'pending_cents'=>48840];
foreach($t as $key=>$target)if($target['kind']==='MEMBER')$scope['members'][]=['id_insc'=>$target['id_insc'],'idpag'=>$target['idpag'],'line_id'=>1,'pending_cents'=>$target['total']];
check(\Prisma\Sif\Service\Uc004MultilineInvoiceLinkScope::plan($scope)===$scope['target_allocations'],'signed link includes entity and member amounts exactly');
$scope['target_allocations']['M:11']-=1;$scope['target_allocations']['E:2']+=1;
reject(fn()=>\Prisma\Sif\Service\Uc004MultilineInvoiceLinkScope::plan($scope),'signed link refuses member to entity shift');

$db->prepare("INSERT INTO payment_transaction(UUID_PAYMENT,TIPUS_MOVIMENT,ESTAT,IMPORT) VALUES(?,'CHARGE','CONFIRMED','191.73')")->execute([$root]);
$db->prepare("INSERT INTO payment_allocation VALUES(?,?,'191.73','INVOICE_PAYMENT')")->execute([$root,$invoice]);
$db->prepare("INSERT INTO enrollment_fund_movement(UUID_MOVEMENT,MOVEMENT_TYPE,UUID_PAYMENT,UUID_FACTURA,ID_FACTURA_LINIA,ID_INSC_ORIGEN,ID_INSC_DESTI,IMPORT) VALUES('lot1','EXTERNAL_ALLOCATION',?,?,1,NULL,11,'143.33')")->execute([$root,$invoice]);
reject(fn()=>$j->read($db,$invoice),'native receipt without journal is not assigned implicitly');
check($j->append($db,$invoice,$events[0])['reused']===false,'native receipt and member lots plus independent entity amount journalled');
check($j->append($db,$invoice,$events[0])['reused']===true,'native receipt retry verifies exact prior split');
$changed=$events[0];$changed['allocations']['M:11']-=1;$changed['allocations']['E:2']+=1;
reject(fn()=>$j->append($db,$invoice,$changed),'idempotency does not allow allocation changes');
$db->prepare("INSERT INTO factura VALUES(?,'rect',NULL,'R1','R',0,'ISSUED','-167.53')")->execute([$rect]);
$db->prepare("INSERT INTO factura_rectificacio VALUES(?,?,'DIFERENCIES')")->execute([$invoice,$rect]);
$db->prepare("INSERT INTO factura_registres VALUES(?,'ALTA',?)")->execute([$rect,json_encode(['uc004_multiline_economic_event'=>array_diff_key($events[1],['uuid'=>true])])]);
foreach([[1,'-143.33','0','0','-143.33'],[2,'-20.00','-4.20','21','-24.20']] as [$order,$base,$vat,$rate,$total])
    $db->prepare('INSERT INTO factura_linia(ID,UUID_FACTURA,ORDRE,BASE_IMPOSABLE,IVA_IMPORT,IVA_PCT,TOTAL) VALUES(?,?,?,?,?,?,?)')
        ->execute([20+$order,$rect,$order,$base,$vat,$rate,$total]);
check($j->append($db,$invoice,$events[1])['state']['excess']['E:2']===2420,'native rectification requires matching signed scope and VAT lines');
// A genuine credit exit is a member debit, not a cash refund.
$db->exec('SAVEPOINT credit_exit');
$credit='00000000-0000-0000-0000-000000000060';
$comp='00000000-0000-0000-0000-000000000061';
$db->prepare("INSERT INTO credit_balance VALUES(?,?,?,'RECTIFICATION','20.00')")->execute([$credit,$invoice,$rect]);
$db->prepare("INSERT INTO enrollment_fund_movement VALUES('credit-exit','CREDIT_CREATE',NULL,?,NULL,11,NULL,'20.00',?)")->execute([$invoice,$credit]);
$db->exec("INSERT INTO enrollment_fund_movement_provenance VALUES('credit-exit','lot1','CONSUMES','20.00')");
$ce=['kind'=>'CREDIT_CREATE','uuid'=>$credit,'amount'=>2000,'rectification_uuid'=>$rect,'refunds'=>[['target'=>'M:11','charge_uuid'=>$root,'amount'=>2000]]];
check($j->append($db,$invoice,$ce)['state']['excess']['M:11']===12333,'native credit reduces only corrected member excess');
check($j->append($db,$invoice,$ce)['reused']===true,'native credit retry preserves exit');
$db->prepare("INSERT INTO payment_transaction VALUES(?,'COMPENSATION','CONFIRMED','20.00','COMPENSACIO',?,'credit-app')")->execute([$comp,\Prisma\Sif\Domain\CreditCompensationReceiptIdentity::reference($credit,'credit-app')]);
$db->prepare("INSERT INTO payment_allocation VALUES(?,?,'20.00','CREDIT_COMPENSATION')")->execute([$comp,$invoice]);
$db->prepare("INSERT INTO enrollment_fund_movement VALUES('comp-lot','COMPENSATION_ALLOCATION',?,?,1,NULL,22,'20.00',?)")->execute([$comp,$invoice,$credit]);
$co=['kind'=>'COMPENSATION','uuid'=>$comp,'credit_uuid'=>$credit,'amount'=>2000,'allocations'=>['M:22'=>2000]];
check($j->append($db,$invoice,$co)['state']['paid']['M:22']===2000,'native compensation pays only selected member');
check($j->append($db,$invoice,$co)['reused']===true,'native compensation retry');
$db->exec("UPDATE enrollment_fund_movement SET UUID_CREDIT=NULL WHERE UUID_MOVEMENT='comp-lot'");
reject(fn()=>$j->read($db,$invoice),'native compensation credit identity required');
$db->exec('ROLLBACK TO credit_exit');$db->exec('RELEASE credit_exit');

// Isolated mixed receipt test: one actual payment allocation for the original
// fiscal root, only the M part produces a fund exit, exact E case event.
$db->exec('SAVEPOINT mixed_entity_return');
$joint='00000000-0000-0000-0000-000000000057';
$jointCase='00000000-0000-0000-0000-000000000058';
$jointEvent=['kind'=>'REFUND','uuid'=>$joint,'amount'=>16753,'refunds'=>[
    ['target'=>'E:2','charge_uuid'=>$root,'amount'=>2420],
    ['target'=>'M:11','charge_uuid'=>$root,'amount'=>14333],
]];
$db->prepare("INSERT INTO payment_transaction(UUID_PAYMENT,TIPUS_MOVIMENT,ESTAT,IMPORT) VALUES(?,'REFUND','CONFIRMED','167.53')")->execute([$joint]);
$db->prepare("INSERT INTO payment_allocation VALUES(?,?,'167.53','INVOICE_REFUND')")->execute([$joint,$invoice]);
$db->prepare("INSERT INTO enrollment_fund_movement(UUID_MOVEMENT,MOVEMENT_TYPE,UUID_PAYMENT,UUID_FACTURA,ID_FACTURA_LINIA,ID_INSC_ORIGEN,ID_INSC_DESTI,IMPORT) VALUES('joint-exit','REFUND_EXIT',?,?,NULL,11,NULL,'143.33')")->execute([$joint,$invoice]);
$db->exec("INSERT INTO enrollment_fund_movement_provenance VALUES('joint-exit','lot1','CONSUMES','143.33')");
check($j->append($db,$invoice,$jointEvent)['state']['paid']['M:11']===0,'one mixed receipt consumes the exact member lot');
check($j->read($db,$invoice)['excess']['E:2']===0,'same mixed receipt closes only its E excess');
$db->exec('CREATE TABLE pending_refund_event(case_id TEXT,version INTEGER,action_name TEXT,allocation_json TEXT)');
$db->prepare("INSERT INTO pending_refund_event VALUES(?,1,'uc004_entity_review',?)")->execute([$jointCase,json_encode(['root'=>$invoice,'target'=>'E:2'])]);
$jointEvidence=['environment'=>'development','evidence_id'=>str_repeat('a',64),'source_evidence_sha256'=>str_repeat('b',64),
    'amount'=>'167.53','method'=>'TRANSFERENCIA','beneficiary'=>['type'=>'PERSON','ref'=>'NIF:AUTHORIZED-PERSON'],'allocations'=>[
        ['uuid_factura'=>$invoice,'source_enrollment_id'=>11,'amount'=>'143.33'],
        ['uuid_factura'=>$invoice,'source_enrollment_id'=>null,'uc004_entity_line'=>2,'amount'=>'24.20','origin_payment_uuids'=>[$root],
            'owner_type'=>'ENTITY','owner_ref'=>'NIF:'.strtoupper(trim($account['billing']['nif'])),'ownership_basis'=>'ASSIGNMENT',
            'ownership_evidence_ref'=>'fixture-original','consent_evidence_ref'=>'fixture-assignment'],
    ]];
$jointProof=['schema'=>'FAC044_UC004_ENTITY_LINE_V1','uuid_payment'=>$joint,'target'=>'E:2',
    'refunds'=>[$jointEvent['refunds'][0]],'cents'=>2420,'evidence_id'=>$jointEvidence['evidence_id'],'digest'=>$jointEvidence['source_evidence_sha256']];
$db->prepare("INSERT INTO pending_refund_event VALUES(?,3,'uc004_entity_return',?)")->execute([$jointCase,json_encode($jointProof)]);
$jointRecorded=[$jointCase=>['root'=>$invoice,'version'=>3,'event'=>$jointProof]];
\Prisma\Sif\Service\Uc004MultilinePendingRefund::verifyMixed($db,$jointEvidence,$joint,$jointRecorded);
check(true,'mixed refund replay proves exact entity case and journal alongside the enrollment exit');
$wrongOwner=$jointEvidence;$wrongOwner['allocations'][1]['owner_ref']='NIF:FOREIGN';
reject(fn()=>\Prisma\Sif\Service\Uc004MultilinePendingRefund::verifyMixed($db,$wrongOwner,$joint,$jointRecorded),'mixed native receipt cannot change attested fiscal owner');

$forged=$jointRecorded;$forged[$jointCase]['event']['cents']=2419;
reject(fn()=>\Prisma\Sif\Service\Uc004MultilinePendingRefund::verifyMixed($db,$jointEvidence,$joint,$forged),'mixed refund cannot replay against a modified E approval');
reject(fn()=>\Prisma\Sif\Service\Uc004MultilinePendingRefund::verifyMixed($db,$jointEvidence,$joint,[]),'mixed refund cannot omit the authorized entity case');
$db->exec('ROLLBACK TO mixed_entity_return');
$db->exec('RELEASE mixed_entity_return');
$db->prepare("INSERT INTO payment_transaction(UUID_PAYMENT,TIPUS_MOVIMENT,ESTAT,IMPORT) VALUES(?,'REFUND','CONFIRMED','24.20')")->execute([$refund]);
$db->prepare("INSERT INTO payment_allocation VALUES(?,?,'24.20','INVOICE_REFUND')")->execute([$refund,$invoice]);
check($j->append($db,$invoice,$events[2])['state']['excess']['E:2']===0,'native entity refund leaves member lots untouched');
check($j->read($db,$invoice)['excess']['M:11']===14333,'member excess remains independently refundable');
$memberReturn='00000000-0000-0000-0000-000000000004';
$mEvent=['kind'=>'REFUND','uuid'=>$memberReturn,'amount'=>14333,'refunds'=>[['target'=>'M:11','charge_uuid'=>$root,'amount'=>14333]]];
$db->prepare("INSERT INTO payment_transaction(UUID_PAYMENT,TIPUS_MOVIMENT,ESTAT,IMPORT) VALUES(?,'REFUND','CONFIRMED','143.33')")->execute([$memberReturn]);
$db->prepare("INSERT INTO payment_allocation VALUES(?,?,'143.33','INVOICE_REFUND')")->execute([$memberReturn,$invoice]);
$db->prepare("INSERT INTO enrollment_fund_movement(UUID_MOVEMENT,MOVEMENT_TYPE,UUID_PAYMENT,UUID_FACTURA,ID_FACTURA_LINIA,ID_INSC_ORIGEN,ID_INSC_DESTI,IMPORT) VALUES('exit1','REFUND_EXIT',?,?,NULL,11,NULL,'143.33')")->execute([$memberReturn,$invoice]);
reject(fn()=>$j->append($db,$invoice,$mEvent),'native member refund requires concrete source lot provenance');
$db->exec("INSERT INTO enrollment_fund_movement_provenance VALUES('exit1','lot1','CONSUMES','143.33')");
check($j->append($db,$invoice,$mEvent)['state']['excess']['M:11']===0,'native member return exact original fund lot accepted');
$a=$j->account($db,$invoice);
$members=\Prisma\Sif\Service\GroupedUc004Coverage::readAll($db,$invoice,true);
check($members[11]['TOTAL']==='0.00'&&$members[11]['ORIGINAL_TOTAL']==='143.33'&&count($members)===count($account['members']),
    'V7 member adapter retains original discounted capacity and excludes entity lines');
check(\Prisma\Sif\Service\GroupedUc004Coverage::paidByMember($db,$invoice,$members,true)[11]===0,
    'V7 member refund cannot reduce another member or entity');
check(\Prisma\Sif\Service\Uc004MultilineMemberAccount::receiptLot($db,$a,$root,11,14333)['uuid_movement']==='lot1',
    'direct callback replay reuses original member lot after rectification');
reject(fn()=>\Prisma\Sif\Service\Uc004MultilineMemberAccount::receiptLot($db,$a,$root,11,19173),'member replay cannot claim entity allocation');
$db->exec('ALTER TABLE sif_audit_event ADD COLUMN CHANGESET_JSON TEXT');
$db->prepare("INSERT INTO sif_audit_event(ID,RESOURCE_TYPE,RESOURCE_ID,ACTION,RESULT,CHANGESET_JSON) VALUES(2,'FACTURA',?,'RECTIFICATION_CONFIRM','SUCCEEDED',?)")
    ->execute([$rect,json_encode(['classification'=>['correction_fingerprint'=>'test-only'],
        'uc004_multiline_economic_event'=>array_diff_key($events[1],['uuid'=>true])])]);
$closed=\Prisma\Sif\Service\Uc004MultilineWebProjection::closedMemberRoot($db,$invoice,11);
check($closed!==null&&$closed['line_id']===1,'closed overlapping fiscal root has zero due and zero paid with confirmed correction');
check(\Prisma\Sif\Service\Uc004MultilineWebProjection::closedMemberRoot($db,$invoice,22)===null,'active overlapping origin cannot be discarded');
$effect=\Prisma\Sif\Service\GroupedUc004Coverage::cancellationEffect($db,$invoice,11,$rect);
check($effect['reduction']===14333&&$effect['net']==='0.00','cancellation consumes only the verified member reduction');
reject(fn()=>\Prisma\Sif\Service\GroupedUc004Coverage::cancellationEffect($db,$invoice,12,$rect),'correction of a different member cannot authorize cancellation');
$mixed='00000000-0000-0000-0000-000000000005';
$other='00000000-0000-0000-0000-000000000098';
$secondRows=[$rows[0]];$secondRows[0]['ID']=99;$secondRows[0]['IDPAG']=199;$secondRows[0]['A_PAGAR']='20.00';
$second=$builder->build((new \Prisma\Sif\Service\InvoiceBeforePaymentServerPayloadAssembler())->buildInput($secondRows,$b,
    ['fiscal_year'=>2026,'additional_detail'=>'','multiline'=>['course_discount'=>'0','free_lines'=>[]]]));
$secondHash=(new PayloadIdempotencyValidator())->calculateHash($second);
$db->prepare("INSERT INTO factura VALUES(?,?,?,'F1','A',1,'ISSUED',?)")->execute([$other,$second['idempotency_key'],$secondHash,$second['totals']['total']]);
$db->prepare("INSERT INTO billing_profile_history VALUES('FACTURA',?,1,?,?)")->execute([$other,$secondHash,json_encode($second)]);
$db->prepare("INSERT INTO sif_audit_event(ID,RESOURCE_TYPE,RESOURCE_ID,ACTION,RESULT,AFTER_HASH) VALUES(3,'FACTURA',?,'CONFIRM_FISCAL_SNAPSHOT','SUCCEEDED',?)")->execute([$other,$secondHash]);
$db->prepare("INSERT INTO factura_registres VALUES(?,'ALTA',?)")->execute([$other,json_encode($second)]);
$l=$second['lines'][0];
$db->prepare('INSERT INTO factura_linia VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([
    99,$other,1,$l['concept'],$l['detail'],$l['source_type']??null,$l['source_id']??null,$l['import_base'],$l['discount_amount'],
    $l['taxable_base'],$l['iva_regim'],$l['iva_pct'],$l['iva_import'],$l['total']]);
$db->prepare("INSERT INTO fact_rels VALUES(?,'INSCRIPCIO',99,199,'ORIGIN',99)")->execute([$other]);
$db->prepare("INSERT INTO invoice_before_payment_coverage VALUES(?,'INSCRIPCIO',99,?)")->execute([$other,$second['idempotency_key']]);
$db->prepare("INSERT INTO payment_transaction(UUID_PAYMENT,TIPUS_MOVIMENT,ESTAT,IMPORT) VALUES(?,'CHARGE','CONFIRMED','30.00')")->execute([$mixed]);
$db->prepare("INSERT INTO payment_allocation VALUES(?,?,'10.00','INSTALLMENT_PAYMENT')")->execute([$mixed,$invoice]);
$db->prepare("INSERT INTO payment_allocation VALUES(?,?,'20.00','INVOICE_PAYMENT')")->execute([$mixed,$other]);
$member=array_key_first(array_filter($t,fn($r)=>$r['kind']==='MEMBER'&&$r['id_insc']!==11));$id=$t[$member]['id_insc'];
$db->prepare("INSERT INTO enrollment_fund_movement(UUID_MOVEMENT,MOVEMENT_TYPE,UUID_PAYMENT,UUID_FACTURA,ID_FACTURA_LINIA,ID_INSC_ORIGEN,ID_INSC_DESTI,IMPORT) VALUES('mixed-own','EXTERNAL_ALLOCATION',?,?,1,NULL,?,'10.00')")->execute([$mixed,$invoice,$id]);
$db->prepare("INSERT INTO enrollment_fund_movement(UUID_MOVEMENT,MOVEMENT_TYPE,UUID_PAYMENT,UUID_FACTURA,ID_FACTURA_LINIA,ID_INSC_ORIGEN,ID_INSC_DESTI,IMPORT) VALUES('mixed-other','EXTERNAL_ALLOCATION',?,?,99,NULL,99,'20.00')")->execute([$mixed,$other]);
$event=['kind'=>'CHARGE','uuid'=>$mixed,'amount'=>1000,'allocations'=>[$member=>1000]];
check($j->append($db,$invoice,$event)['state']['paid'][$member]===1000,'native mixed receipt journals only own exact installment portion');
$secondEvent=['kind'=>'CHARGE','uuid'=>$mixed,'amount'=>2000,'allocations'=>['M:99'=>2000]];
check($j->append($db,$other,$secondEvent)['state']['paid']['M:99']===2000,'same real receipt UUID can journal two fiscal origins');
check($j->append($db,$other,$secondEvent)['reused']&&$j->append($db,$invoice,$event)['reused'],'multi-origin receipt replay is exact for each root');
$case=['ID_INSC'=>99,'IDPAG'=>199,'UUID_STUDENT_INVOICE'=>$other,'UUID_ENTITY_INVOICE'=>null,'STUDENT_AMOUNT'=>'20.00','ENTITY_AMOUNT'=>'70.00'];
$quota=\Prisma\Sif\Service\Uc004MultilineUsocQuota::state($j->account($db,$other),$case);
check($quota['status']==='PAID'&&$quota['paid_cents']===2000&&$quota['unchanged'],'USOC financing separates the verified member quota from the entity');
reject(fn()=>\Prisma\Sif\Service\Uc004MultilineUsocQuota::state($j->account($db,$other),array_replace($case,['UUID_ENTITY_INVOICE'=>$other])),'USOC entity quota cannot be the student fiscal root');
reject(fn()=>\Prisma\Sif\Service\Uc004MultilineUsocQuota::state($j->account($db,$other),array_replace($case,['STUDENT_AMOUNT'=>'90.00'])),'USOC cannot fold the entity quota into the member quota');
$db->exec('CREATE TABLE commercial_operation(UUID_OPERATION TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,NET_AMOUNT TEXT)');
$db->exec('CREATE TABLE commercial_operation_line(UUID_LINE TEXT,UUID_OPERATION TEXT,ORDRE INT,SNAPSHOT_JSON TEXT,NET_AMOUNT TEXT,PRODUCT_CODE TEXT,PRODUCT_EDITION TEXT,LINE_TYPE TEXT,TAX_REGIME TEXT,EXEMPTION_OR_NON_SUBJECT_REASON TEXT)');
$db->exec('CREATE TABLE operation_line_invoice_link(UUID_LINE TEXT,FACTURA_LINE_ID INT,LINK_TYPE TEXT,LINKED_AMOUNT TEXT)');
$db->exec("INSERT INTO commercial_operation VALUES('shared-op','GRUP_INVOICE','IDPAG:199','20.00')");
$db->prepare("INSERT INTO commercial_operation_line VALUES('shared-line','shared-op',1,?,'20.00','TEL','2027/01','PRODUCT','EXEMPT','E1')")->execute([json_encode(['source_type'=>'INSCRIPCIO','source_id'=>99,'idpag'=>199])]);
$db->exec("INSERT INTO operation_line_invoice_link VALUES('shared-line',99,'MATERIALISED_AS','20.00')");
check(isset(\Prisma\Sif\Service\Uc004MultilineCommercialBinding::assertLinked($db,$j->account($db,$other),'shared-op','GRUP',199)[99]),'exact commercial link binds signed member and price');
$db->exec("UPDATE operation_line_invoice_link SET LINKED_AMOUNT='19.99'");
reject(fn()=>\Prisma\Sif\Service\Uc004MultilineCommercialBinding::assertLinked($db,$j->account($db,$other),'shared-op','GRUP',199),'commercial link cannot change one accepted cent');
$db->exec("UPDATE operation_line_invoice_link SET LINKED_AMOUNT='20.00'");
// An existing active historical F1 is a second fiscal slice, not a second
// commercial obligation. Only a complete materialized partition is admitted.
$historic='00000000-0000-0000-0000-000000000097';
$db->prepare("INSERT INTO factura VALUES(?,'historic',NULL,'F1','A',0,'ISSUED','15.00')")->execute([$historic]);
$db->prepare("INSERT INTO factura_registres VALUES(?,'ALTA','{}')")->execute([$historic]);
$db->prepare("INSERT INTO factura_linia(ID,UUID_FACTURA,ORDRE,SOURCE_TYPE,SOURCE_ID,TOTAL) VALUES(97,?,1,'INSCRIPCIO',99,'15.00')")->execute([$historic]);
$db->exec("UPDATE commercial_operation_line SET NET_AMOUNT='35.00'");
$db->exec("UPDATE commercial_operation SET NET_AMOUNT='35.00'");
$db->exec("INSERT INTO operation_line_invoice_link VALUES('shared-line',97,'MATERIALISED_AS','15.00')");
$partition=\Prisma\Sif\Service\Uc004MultilineCommercialBinding::existingPartition($db,'shared-line',99,3500);
check($partition[$other]['effective']===2000&&$partition[$historic]['effective']===1500,'active PACK/GRUP partition preserves native and historical slices');
check(isset(\Prisma\Sif\Service\Uc004MultilineCommercialBinding::assertLinked($db,$j->account($db,$other),'shared-op','GRUP',199)[99]),'materialized overlapping active family accepted');
reject(fn()=>\Prisma\Sif\Service\Uc004MultilineCommercialBinding::existingPartition($db,'shared-line',99,3499),'overlapping roots cannot exceed one commercial cent');
$db->exec("UPDATE factura_linia SET SOURCE_ID=98 WHERE ID=97");
reject(fn()=>\Prisma\Sif\Service\Uc004MultilineCommercialBinding::existingPartition($db,'shared-line',99,3500),'historical fiscal slice of another member rejected');
// Two legacy materialized F1s without a native root may exactly
// partition an existing commercial product. No duplicate obligation.
$db->exec('SAVEPOINT legacy_only_partition');
$db->exec('UPDATE factura_linia SET SOURCE_ID=99 WHERE ID=97');
$historic2='00000000-0000-0000-0000-000000000096';
$db->prepare("INSERT INTO factura VALUES(?,'historic2',NULL,'F1','A',0,'ISSUED','20.00')")->execute([$historic2]);
$db->prepare("INSERT INTO factura_registres VALUES(?,'ALTA','{}')")->execute([$historic2]);
$db->prepare("INSERT INTO factura_linia(ID,UUID_FACTURA,ORDRE,SOURCE_TYPE,SOURCE_ID,TOTAL) VALUES(96,?,1,'INSCRIPCIO',99,'20.00')")->execute([$historic2]);
$db->exec("UPDATE operation_line_invoice_link SET FACTURA_LINE_ID=96 WHERE FACTURA_LINE_ID=99");
$legacyPartition=\Prisma\Sif\Service\Uc004MultilineCommercialBinding::existingPartition($db,'shared-line',99,3500);
check($legacyPartition[$historic]['effective']===1500&&$legacyPartition[$historic2]['effective']===2000,'exact historical-only PACK/GRUP roots conserve one product');
reject(fn()=>\Prisma\Sif\Service\Uc004MultilineCommercialBinding::existingPartition($db,'shared-line',99,3499),'historical-only roots cannot duplicate capacity');
$db->exec('ROLLBACK TO legacy_only_partition');$db->exec('RELEASE legacy_only_partition');
$db->exec("DELETE FROM operation_line_invoice_link WHERE FACTURA_LINE_ID=97");
$db->exec("DELETE FROM factura_linia WHERE ID=97");
$db->exec("DELETE FROM factura_registres WHERE UUID_FACTURA='$historic'");
$db->exec("DELETE FROM factura WHERE UUID_FACTURA='$historic'");
$db->exec("UPDATE commercial_operation_line SET NET_AMOUNT='20.00'");
$db->exec("UPDATE commercial_operation SET NET_AMOUNT='20.00'");


$db->prepare("UPDATE payment_allocation SET IMPORT_ASSIGNAT='19.99' WHERE UUID_PAYMENT=? AND UUID_FACTURA=?")->execute([$mixed,$other]);
reject(fn()=>$j->read($db,$invoice),'mixed receipt must conserve full native charge');
$db->prepare("UPDATE payment_allocation SET IMPORT_ASSIGNAT='20.00' WHERE UUID_PAYMENT=? AND UUID_FACTURA=?")->execute([$mixed,$other]);
// Two approved corrections, one externally confirmed return distributed to the exact original charge.
foreach([[$invoice,$member,'00000000-0000-0000-0000-000000000006',30,$id],[$other,'M:99','00000000-0000-0000-0000-000000000007',40,99]] as [$origin,$target,$rUuid,$lineId,$memberId]){
    $before=$j->account($db,$origin);
    $net=$before['state']['balances'][$target]['total'];
    $money=\Prisma\Sif\Service\GroupedUc004Coverage::money($net);
    $correction=['kind'=>'CORRECTION','uuid'=>$rUuid,'mode'=>'DIFERENCIES','total'=>-$net,'final_bases'=>[$target=>0]];
    $db->prepare("INSERT INTO factura VALUES(?,'rect',NULL,'R1','R',0,'ISSUED',?)")->execute([$rUuid,'-'.$money]);
    $db->prepare("INSERT INTO factura_rectificacio VALUES(?,?,'DIFERENCIES')")->execute([$origin,$rUuid]);
    $db->prepare("INSERT INTO factura_registres VALUES(?,'ALTA',?)")->execute([$rUuid,json_encode(['uc004_multiline_economic_event'=>array_diff_key($correction,['uuid'=>true])])]);
    $db->prepare('INSERT INTO factura_linia(ID,UUID_FACTURA,ORDRE,BASE_IMPOSABLE,IVA_IMPORT,IVA_PCT,TOTAL) VALUES(?,?,1,?,0,0,?)')->execute([$lineId,$rUuid,'-'.$money,'-'.$money]);
    $j->append($db,$origin,$correction);
}
$returnBoth='00000000-0000-0000-0000-000000000008';
$db->prepare("INSERT INTO payment_transaction(UUID_PAYMENT,TIPUS_MOVIMENT,ESTAT,IMPORT) VALUES(?,'REFUND','CONFIRMED','30.00')")->execute([$returnBoth]);
foreach([[$invoice,$member,$id,'mixed-own','10.00',1000],[$other,'M:99',99,'mixed-other','20.00',2000]] as [$origin,$target,$memberId,$lot,$money,$cents]){
    $exit='exit-'.$memberId;
    $db->prepare("INSERT INTO payment_allocation VALUES(?,?,?,'INVOICE_REFUND')")->execute([$returnBoth,$origin,$money]);
    $db->prepare("INSERT INTO enrollment_fund_movement(UUID_MOVEMENT,MOVEMENT_TYPE,UUID_PAYMENT,UUID_FACTURA,ID_FACTURA_LINIA,ID_INSC_ORIGEN,ID_INSC_DESTI,IMPORT) VALUES(?,'REFUND_EXIT',?,?,NULL,?,NULL,?)")->execute([$exit,$returnBoth,$origin,$memberId,$money]);
    $db->prepare("INSERT INTO enrollment_fund_movement_provenance VALUES(?,?,'CONSUMES',?)")->execute([$exit,$lot,$money]);
}
foreach([[$invoice,$member,1000],[$other,'M:99',2000]] as [$origin,$target,$cents]){
    $returnEvent=['kind'=>'REFUND','uuid'=>$returnBoth,'amount'=>$cents,'refunds'=>[['target'=>$target,'charge_uuid'=>$mixed,'amount'=>$cents]]];
    check($j->append($db,$origin,$returnEvent)['state']['excess'][$target]===0,'one confirmed return reconciles its own corrected fiscal origin');
}
$db->exec("UPDATE factura_linia SET TOTAL='-24.21' WHERE ID=22");
reject(fn()=>$j->read($db,$invoice),'tampered native rectification amount fails closed');
// A pre-native UC029 approval is authoritative only with the original
// signed proposal, accounting actor, consent and exact physical receipt set.
$oldCredit=['UUID_CREDIT'=>'00000000-0000-0000-0000-000000000083','UUID_FACTURA_ORIGEN'=>$historic,
    'UUID_FACTURA_RECTIFICATIVA'=>'00000000-0000-0000-0000-000000000084','HOLDER_TYPE'=>'PERSON',
    'HOLDER_NIF_CIF'=>'TEST-OWNER','HOLDER_NOM_RAO'=>'Fixture owner','IMPORT_ORIGINAL'=>'15.00',
    'IDEMPOTENCY_KEY'=>'UC029|RIGHT|'.str_repeat('a',64)];
$approvalCase=['case_id'=>str_repeat('a',64),'actor_id'=>'fixture','state'=>'PREVIEWED',
    'input'=>['uuid_factura_origen'=>$historic,'uuid_factura_rectificativa'=>$oldCredit['UUID_FACTURA_RECTIFICATIVA'],
        'holder_type'=>'PERSON','holder_nif_cif'=>'TEST-OWNER','holder_name'=>'Fixture owner','amount'=>'15.00',
        'ownership_confirmed'=>true,'consent_confirmed'=>true,'ownership_basis'=>'DIRECT',
        'ownership_evidence_ref'=>'OWN:1','consent_evidence_ref'=>'CONSENT:1'],
    'ownership_approval'=>['evidence_source'=>'ACCOUNTING_APPROVED','verified_by'=>'fixture',
        'source_payment_uuids'=>[$mixed],'evidence_ref'=>'OWN:1','consent_ref'=>'CONSENT:1']];
$approvalCase['preview_hash']=(new PayloadIdempotencyValidator())->calculateHash($approvalCase);
$approvalCase['state']='COMPLETED';$approvalCase['completed_by']='fixture';$approvalCase['result']=['uuid_credit'=>$oldCredit['UUID_CREDIT']];
$db->prepare("INSERT INTO sif_audit_event(RESOURCE_TYPE,RESOURCE_ID,ACTION,RESULT,CHANGESET_JSON) VALUES('CREDIT_CREATION_CASE',?,'CREDIT_CREATION_COMPLETED','SUCCEEDED',?)")
    ->execute([$approvalCase['case_id'],json_encode(['case'=>$approvalCase])]);
check(\Prisma\Sif\Service\Uc004MultilineCreditOwner::approvedCreditOwner($db,$oldCredit,[$mixed])!==null,
    'historical UC029 approved credit accepted without a native projection marker');
check(\Prisma\Sif\Service\Uc004MultilineCreditOwner::approvedCreditOwner($db,$oldCredit,[$mixed,$historic])===null,
    'historical credit cannot acquire an unapproved physical receipt');
check(\Prisma\Sif\Service\Uc004MultilineCreditOwner::approvedCreditOwner($db,array_replace($oldCredit,['HOLDER_NIF_CIF'=>'OTHER']),[$mixed])===null,
    'historical credit cannot change the approved holder');
// USOC compensation is admitted only by frozen student binding and
// complete accounting ownership, never via entity credit by shared IDPAG.
$db->exec('CREATE TABLE uc004_multiline_usoc_binding(ID_INSC INT,UUID_FACTURA TEXT,SNAPSHOT_HASH TEXT,QUOTE_HASH TEXT,QUOTE_JSON TEXT)');
$quotaAccount=['uuid'=>$other,'hash'=>str_repeat('c',64),'billing'=>['nif'=>'TEST-OWNER'],
    'targets'=>['M:99'=>['idpag'=>199,'total'=>1000]],'state'=>['balances'=>['M:99'=>['total'=>1000]]]];
$binding=['id'=>99,'idpag'=>199,'quote'=>['student_amount'=>'10.00','entity_amount'=>'70.00']];
$db->prepare('INSERT INTO uc004_multiline_usoc_binding VALUES(?,?,?,?,?)')->execute([99,$other,$quotaAccount['hash'],(new PayloadIdempotencyValidator())->calculateHash($binding),json_encode($binding)]);
$creditProof=['original_receipts'=>[$mixed]];
\Prisma\Sif\Service\Uc004MultilineUsocQuota::assertCompensation($db,$quotaAccount,99,$oldCredit,$creditProof);
check(true,'USOC student quota accepts only verified own monetary compensation');
reject(fn()=>\Prisma\Sif\Service\Uc004MultilineUsocQuota::assertCompensation($db,$quotaAccount,99,array_replace($oldCredit,['HOLDER_TYPE'=>'ENTITY']),$creditProof),'USOC entity credit cannot pay student quota');
reject(fn()=>\Prisma\Sif\Service\Uc004MultilineUsocQuota::assertCompensation($db,$quotaAccount,99,$oldCredit,['original_receipts'=>[$historic]]),'USOC compensation rejects changed original receipt owner proof');
$changedQuota=$quotaAccount;$changedQuota['state']['balances']['M:99']['total']=999;
reject(fn()=>\Prisma\Sif\Service\Uc004MultilineUsocQuota::assertCompensation($db,$changedQuota,99,$oldCredit,$creditProof),'USOC corrected student quota requires renewed approval');
$db->rollBack();
check((int)$db->query('SELECT COUNT(*) FROM uc004_multiline_economic_event')->fetchColumn()===0,'journal rolls back with native transaction');
reject(fn()=>$j->read($db,$invoice),'journal cannot read changing scope outside transaction');
