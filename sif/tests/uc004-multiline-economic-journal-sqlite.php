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
'payment_transaction(UUID_PAYMENT TEXT PRIMARY KEY,TIPUS_MOVIMENT TEXT,ESTAT TEXT,IMPORT TEXT)',
'payment_allocation(UUID_PAYMENT TEXT,UUID_FACTURA TEXT,IMPORT_ASSIGNAT TEXT,TIPUS_ASSIGNACIO TEXT)',
'enrollment_fund_movement(UUID_MOVEMENT TEXT,MOVEMENT_TYPE TEXT,UUID_PAYMENT TEXT,UUID_FACTURA TEXT,ID_FACTURA_LINIA INT,ID_INSC_ORIGEN INT,ID_INSC_DESTI INT,IMPORT TEXT)',
'enrollment_fund_movement_provenance(UUID_MOVEMENT TEXT,UUID_SOURCE_MOVEMENT TEXT,RELATION_TYPE TEXT,IMPORT TEXT)',
'factura_rectificacio(UUID_FACTURA_RECTIFICADA TEXT,UUID_FACTURA_RECTIFICATIVA TEXT,MODE_RECTIFICACIO TEXT)',
'uc004_multiline_economic_event(ID INTEGER PRIMARY KEY,UUID_FACTURA TEXT,EVENT_UUID TEXT UNIQUE,EVENT_KIND TEXT,ORIGINAL_SNAPSHOT_HASH TEXT,EVENT_HASH TEXT,EVENT_JSON TEXT)'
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

$db->prepare("INSERT INTO payment_transaction VALUES(?,'CHARGE','CONFIRMED','191.73')")->execute([$root]);
$db->prepare("INSERT INTO payment_allocation VALUES(?,?,'191.73','INVOICE_PAYMENT')")->execute([$root,$invoice]);
$db->prepare("INSERT INTO enrollment_fund_movement VALUES('lot1','EXTERNAL_ALLOCATION',?,?,1,NULL,11,'143.33')")->execute([$root,$invoice]);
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
$db->prepare("INSERT INTO payment_transaction VALUES(?,'REFUND','CONFIRMED','24.20')")->execute([$refund]);
$db->prepare("INSERT INTO payment_allocation VALUES(?,?,'24.20','INVOICE_REFUND')")->execute([$refund,$invoice]);
check($j->append($db,$invoice,$events[2])['state']['excess']['E:2']===0,'native entity refund leaves member lots untouched');
check($j->read($db,$invoice)['excess']['M:11']===14333,'member excess remains independently refundable');
$memberReturn='00000000-0000-0000-0000-000000000004';
$mEvent=['kind'=>'REFUND','uuid'=>$memberReturn,'amount'=>14333,'refunds'=>[['target'=>'M:11','charge_uuid'=>$root,'amount'=>14333]]];
$db->prepare("INSERT INTO payment_transaction VALUES(?,'REFUND','CONFIRMED','143.33')")->execute([$memberReturn]);
$db->prepare("INSERT INTO payment_allocation VALUES(?,?,'143.33','INVOICE_REFUND')")->execute([$memberReturn,$invoice]);
$db->prepare("INSERT INTO enrollment_fund_movement VALUES('exit1','REFUND_EXIT',?,?,NULL,11,NULL,'143.33')")->execute([$memberReturn,$invoice]);
reject(fn()=>$j->append($db,$invoice,$mEvent),'native member refund requires concrete source lot provenance');
$db->exec("INSERT INTO enrollment_fund_movement_provenance VALUES('exit1','lot1','CONSUMES','143.33')");
check($j->append($db,$invoice,$mEvent)['state']['excess']['M:11']===0,'native member return exact original fund lot accepted');
$db->exec("UPDATE factura_linia SET TOTAL='-24.21' WHERE ID=22");
reject(fn()=>$j->read($db,$invoice),'tampered native rectification amount fails closed');
$db->rollBack();
check((int)$db->query('SELECT COUNT(*) FROM uc004_multiline_economic_event')->fetchColumn()===0,'journal rolls back with native transaction');
reject(fn()=>$j->read($db,$invoice),'journal cannot read changing scope outside transaction');
