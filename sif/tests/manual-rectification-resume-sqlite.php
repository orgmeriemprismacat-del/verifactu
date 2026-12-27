<?php
declare(strict_types=1);
// Real production classifier/ledger reads against disposable SQLite.
// Only SQL dialect adaptation (not MySQL locks or concurrency).
require __DIR__.'/manual-specialist-recipient-rectification-no-db.php';

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\FiscalCorrectionDecisionRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\FiscalCorrectionClassifier;
use Prisma\Sif\Service\FiscalCorrectionDecisionGuard;
use Prisma\Sif\Service\ManualRectificationPayloadBuilder;
use Prisma\Sif\Service\RectificationDecisionFingerprint;
use Prisma\Sif\Service\SpecialistRectificationHistory;
use Prisma\Sif\Service\ManualHistoricalRectifiedContext;
use Prisma\Sif\Service\ManualHistoricalReceiptFamily;

final class RectificationFixturePdo extends PDO {
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {
        return parent::prepare(str_replace([' FOR UPDATE','LEFT(f.IDEMPOTENCY_KEY,?)'],['','substr(f.IDEMPOTENCY_KEY,1,?)'],$query),$options);
    }
}
$db=new RectificationFixturePdo('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE factura (ID INTEGER, UUID_FACTURA TEXT PRIMARY KEY, NUM_VISIBLE TEXT, TIPUS_FACTURA TEXT, TIPUS_SERIE TEXT, ANY_FACT INTEGER,
 DATA_EMISSIO TEXT, ESTAT_FACTURA TEXT, ESTAT_COBRAMENT TEXT, ESTAT_AEAT TEXT, IDEMPOTENCY_KEY TEXT, TOTAL TEXT,
 IMPORT_BASE TEXT, BASE_IMPOSABLE TEXT, IVA_REGIM TEXT, IVA_PCT TEXT, IVA_IMPORT TEXT, CAUSA_EXEMPCIO_NO_SUBJECTA TEXT,
 BILLING_NOM_RAO TEXT,BILLING_NIF_CIF TEXT,BILLING_ADRECA TEXT,BILLING_CP TEXT,BILLING_POBLACIO TEXT,BILLING_PROVINCIA TEXT,BILLING_PAIS TEXT,BILLING_EMAIL TEXT);
 CREATE TABLE factura_registres (ID INTEGER PRIMARY KEY,UUID_FACTURA TEXT,FISCAL_ORDER INTEGER,TIPUS_REGISTRE TEXT,HASH_FACT TEXT,HASH_FACT_ANT TEXT,PAYLOAD_JSON TEXT,DATE_CREATED TEXT,ESTAT_AEAT TEXT);
 CREATE TABLE factura_rectificacio (ID INTEGER PRIMARY KEY,UUID_FACTURA_RECTIFICADA TEXT,UUID_FACTURA_RECTIFICATIVA TEXT,MODE_RECTIFICACIO TEXT,MOTIU TEXT);
 CREATE TABLE factura_linia (ID INTEGER PRIMARY KEY, UUID_FACTURA TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,TOTAL TEXT,DESC_IMPORT TEXT);
 CREATE TABLE fact_rels (UUID_FACTURA TEXT, ID_FACTURA_LINIA INTEGER,SOURCE_TYPE TEXT,SOURCE_ID TEXT,RELATION_TYPE TEXT,IDPAG TEXT);
 CREATE TABLE sif_audit_event (ID INTEGER PRIMARY KEY,UUID_EVENT TEXT,REQUEST_ID TEXT,CORRELATION_ID TEXT,CAUSATION_ID TEXT,ACTION TEXT,RESULT TEXT,RESOURCE_TYPE TEXT,RESOURCE_ID TEXT,SOURCE_ENVIRONMENT TEXT,SOURCE_CHANNEL TEXT,ACTOR_TYPE TEXT,ACTOR_ID TEXT,ACTOR_ROLE TEXT,REASON_CODE TEXT,BEFORE_HASH TEXT,AFTER_HASH TEXT,CHANGESET_JSON TEXT,ERROR_CODE TEXT,OCCURRED_AT TEXT,RECORDED_AT TEXT DEFAULT CURRENT_TIMESTAMP);
 CREATE TABLE operational_event (UUID_OPERATIONAL_EVENT TEXT,OPERATION_TYPE TEXT,SOURCE_TYPE TEXT,SOURCE_ID TEXT,UUID_FACTURA TEXT,UUID_PAYMENT TEXT,
 FISCAL_IMPACT TEXT,ECONOMIC_IMPACT TEXT,STATUS TEXT,REASON_CODE TEXT,BEFORE_SNAPSHOT_JSON TEXT,AFTER_SNAPSHOT_JSON TEXT,BEFORE_HASH TEXT,AFTER_HASH TEXT,
 ACTOR_TYPE TEXT,ACTOR_ID TEXT,ACTOR_ROLE TEXT,SOURCE_CHANNEL TEXT,CORRELATION_ID TEXT,OCCURRED_AT TEXT);');
@$db->sqliteCreateFunction('JSON_UNQUOTE',static fn($v)=>$v,1);
$insert=static function(string $table,array $row)use($db):void{
    $q=$db->prepare('INSERT INTO '.$table.' ('.implode(',',array_keys($row)).') VALUES ('.implode(',',array_fill(0,count($row),'?')).')');
    $q->execute(array_values($row));
};
$invoice+=['TIPUS_FACTURA'=>'F1','TIPUS_SERIE'=>'A','ANY_FACT'=>2026,'ESTAT_FACTURA'=>'ISSUED','ESTAT_COBRAMENT'=>'PAID','ESTAT_AEAT'=>'PENDING',
    'IDEMPOTENCY_KEY'=>'MANUAL|PACK|fixture','BILLING_ADRECA'=>'Carrer de Prova 1','BILLING_CP'=>'08001','BILLING_POBLACIO'=>'Barcelona','BILLING_PROVINCIA'=>'Barcelona','BILLING_EMAIL'=>'fixture@example.org'];
$uuid=$invoice['UUID_FACTURA'];
$insert('factura',$invoice);
$aeat['record']['CuotaTotal']='0.00';
$billing=['name'=>$invoice['BILLING_NOM_RAO'],'nif'=>$invoice['BILLING_NIF_CIF'],'address'=>$invoice['BILLING_ADRECA'],'cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES','email'=>'fixture@example.org'];
$root=$frozen+['uuid_factura'=>$uuid,'num_visible'=>$invoice['NUM_VISIBLE'],'type'=>'F1','aeat'=>$aeat,'billing'=>$billing,'totals'=>$header];
$root['fiscal_snapshot']['invoice']=['number'=>$root['num_visible']]+array_intersect_key($root,array_flip(['type','billing','totals','lines']));
$save=static function(array $doc,int $order,?string $prev=null)use($insert):string{
    $hash=(new HashCalculator())->calculate($doc,$prev);
    $insert('factura_registres',['ID'=>$order,'UUID_FACTURA'=>$doc['uuid_factura'],'FISCAL_ORDER'=>$order,'TIPUS_REGISTRE'=>'ALTA',
        'HASH_FACT'=>$hash,'HASH_FACT_ANT'=>$prev,'PAYLOAD_JSON'=>json_encode($doc,JSON_THROW_ON_ERROR),'DATE_CREATED'=>'2026-10-'.str_pad((string)$order,2,'0',STR_PAD_LEFT).' 10:00:00','ESTAT_AEAT'=>'PENDING']);
    return $hash;
};
$hash=$save($root,1);
foreach($root['lines'] as $i=>$l)$insert('factura_linia',['ID'=>$i+1,'UUID_FACTURA'=>$uuid,'SOURCE_TYPE'=>$l['source_type'],'SOURCE_ID'=>$l['source_id'],'TOTAL'=>$l['total'],'DESC_IMPORT'=>$l['discount_amount']]);
$insert('fact_rels',['UUID_FACTURA'=>$uuid,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'123','RELATION_TYPE'=>'ORIGIN','IDPAG'=>'555']);
$repo=new ManualPaymentInvoiceRepository();
$classifier=new FiscalCorrectionClassifier($db,new TransactionRunner($db),$repo,new FiscalCorrectionDecisionRepository(),
    new SifAuditEventRepository(new UuidGenerator()),new FiscalCorrectionDecisionGuard(),new ManualRectificationPayloadBuilder(),new RectificationDecisionFingerprint(),'DEV','test-v1');
$actor=['actor_id'=>'fixture-operator','request_id'=>'test','fiscal_correction_role'=>'GESTIO','fiscal_correction_scope'=>['approve_rectification'=>true]];
$other=array_replace($actor,['actor_id'=>'other']);
$changed=array_replace($billing,['name'=>'Corrected fiscal recipient']);
$proposal=$classifier->proposeRecipientCorrection($actor,$uuid,$changed,'Documented test correction');
verify($proposal['state']==='PROPOSED','Recipient proposed');
$status=$classifier->proposalStatus($actor,$uuid);
verify($status['state']==='PROPOSED'&&$status['proposal_uuid']===$proposal['proposal_uuid']&&$status['preview']['lines']===$proposal['lines'],'Recipient exact recovery');
verify($classifier->proposalStatus($other,$uuid)['state']==='NONE','Actor isolation');
// Older audit events did not include a preview at all.
$stored=json_decode($db->query('SELECT CHANGESET_JSON FROM sif_audit_event WHERE ID=1')->fetchColumn(),true,64,JSON_THROW_ON_ERROR);
unset($stored['preview']);$db->prepare('UPDATE sif_audit_event SET CHANGESET_JSON=? WHERE ID=1')->execute([json_encode($stored)]);
verify($classifier->proposalStatus($actor,$uuid)['preview']['billing']===$proposal['billing'],'Old recipient event rebuilt');
$db->exec("UPDATE factura SET BILLING_EMAIL='changed@example.org'");
verify($classifier->proposalStatus($actor,$uuid)['state']==='STALE','Changed source must invalidate draft');
$db->exec("UPDATE factura SET BILLING_EMAIL='fixture@example.org'");
$group=$classifier->proposeGroupedCorrection($actor,$uuid,[['line_index'=>1,'final_amount'=>'60.00']],'DIFERENCIES','R1','Documented scoped correction',false);
verify($group['state']==='PROPOSED'&&$group['specialist_line_effect']['before']===['80.00','70.00']
    &&$group['specialist_line_effect']['after']===['60.00','70.00'],'Native specialist effect');
$resume=$classifier->proposalStatus($actor,$uuid);
verify($resume['state']==='PROPOSED'&&$resume['proposal_uuid']===$group['proposal_uuid']
    &&$resume['preview']['specialist_line_effect']===$group['specialist_line_effect'],'Latest precise specialist draft recovered');
verify((int)$db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn()===2,'Recovery does not produce audit proposals');
$stored=json_decode($db->query('SELECT CHANGESET_JSON FROM sif_audit_event WHERE ID=2')->fetchColumn(),true,64,JSON_THROW_ON_ERROR);
$stored['expires_at']=time()-1;$db->prepare('UPDATE sif_audit_event SET CHANGESET_JSON=? WHERE ID=2')->execute([json_encode($stored)]);
verify($classifier->proposalStatus($actor,$uuid)['state']==='EXPIRED','Expired proposal not restorable');
reject(fn()=>$classifier->approveProposal($actor,$uuid,$group['proposal_uuid']));
$stored['expires_at']=time()+900;$db->prepare('UPDATE sif_audit_event SET CHANGESET_JSON=? WHERE ID=2')->execute([json_encode($stored)]);
$approved=$classifier->approveProposal($actor,$uuid,$group['proposal_uuid']);
$approvedStatus=$classifier->proposalStatus($actor,$uuid);
verify($approvedStatus['state']==='APPROVED'&&$approvedStatus['decision_event_uuid']===$approved['decision_event_uuid'],'Exact actor approval recovered');
verify($classifier->approveProposal($actor,$uuid,$group['proposal_uuid'])['decision_event_uuid']===$approved['decision_event_uuid']
    &&(int)$db->query('SELECT COUNT(*) FROM operational_event')->fetchColumn()===1,'Approval replay does not classify twice');
verify($db->query('SELECT ECONOMIC_IMPACT FROM operational_event')->fetchColumn()==='NONE','Classification has no economic impact');


// Materialize fixture records from the actual fiscal builder, mapper and
// approval. This exercises the production read/replay, not invoice issuance.
$materialize=static function(array $approval,int $order,string $prev)use($db,$insert,$save,$invoice,$aeat,$root,$repo,$actor):array{
    $current=$repo->findByUuid($db,$invoice['UUID_FACTURA']);
    $p=(new ManualRectificationPayloadBuilder())->forOriginalInvoice($current,$approval['correction']+['type'=>$approval['classification']['invoice_type']],$aeat);
    $p=SpecialistRectificationHistory::prepare($db,$current,$p,$approval['correction'],false);
    $p=(new \Prisma\Sif\Service\InvoicePayloadValidator())->validate($p);
    $id=sprintf('12345678-1234-4234-8234-%012d',100+$order);
    $date='2026-10-'.str_pad((string)$order,2,'0',STR_PAD_LEFT);
    $number='R2026/'.$order;
    $snapshot=['version'=>1,'issuer'=>['name'=>'Fixture issuer','nif'=>'G12345678'],
        'system'=>['producer_name'=>'Fixture producer','producer_nif'=>'G12345678','name'=>'Fixture','id'=>'01','version'=>'1.0','installation_id'=>'TEST'],
        'invoice'=>['number'=>$number,'issued_at'=>$date.'T10:00:00+02:00']+array_intersect_key($p,array_flip(['type','operation_date','operation_description','billing','totals','lines','rectification']))];
    $mapped=(new \Prisma\Sif\Aeat\FiscalMapper())->map($snapshot);
    $doc=$p+['uuid_factura'=>$id,'num_visible'=>$number,'fiscal_snapshot'=>$snapshot,'aeat'=>['type'=>'RegistroAlta','record'=>$mapped['aeat_fields']]];
    $insert('factura',array_replace($current,['ID'=>100+$order,'UUID_FACTURA'=>$id,'NUM_VISIBLE'=>$number,'DATA_EMISSIO'=>$date,
        'TIPUS_FACTURA'=>$p['type'],'TIPUS_SERIE'=>'R','TOTAL'=>$p['totals']['total'],'IDEMPOTENCY_KEY'=>$p['idempotency_key']]));
    foreach($p['rectification']['invoices'] as $ref){
        $q=$db->prepare('SELECT UUID_FACTURA FROM factura WHERE NUM_VISIBLE=?');$q->execute([$ref['number']]);
        $insert('factura_rectificacio',['UUID_FACTURA_RECTIFICADA'=>$q->fetchColumn(),'UUID_FACTURA_RECTIFICATIVA'=>$id,'MODE_RECTIFICACIO'=>$p['rectification']['mode'],'MOTIU'=>$p['rectification']['reason']]);
    }
    $h=$save($doc,$order,$prev);
    (new SifAuditEventRepository(new UuidGenerator()))->append($db,[
        'request_id'=>'test-commit','correlation_id'=>'test-commit','action'=>'RECTIFICATION_CONFIRM','result'=>'SUCCEEDED',
        'resource_type'=>'FACTURA','resource_id'=>$id,'source_environment'=>'DEV','source_channel'=>'INTERNAL_API','actor_type'=>'HUMAN','actor_id'=>$actor['actor_id'],
        'changeset'=>['classification'=>$approval['classification']+array_intersect_key($approval,array_flip(['decision_event_uuid','source_fingerprint','correction_fingerprint'])),
            'specialist_line_correction'=>$p['specialist_line_correction']]]);
    SpecialistRectificationHistory::assertCommitted($db,$p,['uuid_factura'=>$id]);
    return ['id'=>$id,'payload'=>$p,'hash'=>$h];
};
$i1=$materialize($approved,2,$hash);
verify($classifier->proposalStatus($actor,$uuid)['execution']['uuid_factura_rectificativa']===$i1['id'],'Exact issued rectification recovered');
$next=$classifier->proposeGroupedCorrection($actor,$uuid,[['line_index'=>2,'final_amount'=>'50.00']],'DIFERENCIES','R1','Second documented correction',false);
verify($next['specialist_line_effect']['before']===['60.00','70.00']&&$next['totals']['total']==='-20.00','Second difference uses current balance');
$i2=$materialize($classifier->approveProposal($actor,$uuid,$next['proposal_uuid']),3,$i1['hash']);
$last=$classifier->proposeGroupedCorrection($actor,$uuid,[['line_index'=>1,'final_amount'=>'45.00']],'SUBSTITUCIO','R1','Final documented substitution',false);
verify($last['totals']['total']==='95.00'&&$last['specialist_line_effect']['before']===['60.00','50.00'],'Substitution uses net remaining lines');
$terminal=$materialize($classifier->approveProposal($actor,$uuid,$last['proposal_uuid']),4,$i2['hash']);
verify(count($terminal['payload']['rectification']['invoices'])===3
    &&$terminal['payload']['rectification']['original_amounts']['taxable_base']==='110.00','Substitution replaces the original and both differences');
verify($classifier->groupedMembers($actor,$uuid)['modes']===[],'Terminal substitution closes scope');
reject(fn()=>$classifier->proposeGroupedCorrection($actor,$uuid,[['line_index'=>1,'final_amount'=>'40.00']],'DIFERENCIES','R1','No duplicate scope allowed',false));
$graph=ManualHistoricalReceiptFamily::rectificationContext($db,[$uuid],false);
verify(count($graph['roots'][$uuid])===3&&isset($graph['documents'][$terminal['id']]),'Successive correction DAG recovered from F1 only');
$reader=new \Prisma\Sif\Repository\ManualLinkedSettlementReader();
$match=new ReflectionMethod($reader,'receiptInvoiceMatches');
$cache=null;$scope=['kind'=>'CURS','idpag'=>555,'member_ids'=>[123]];
verify($match->invokeArgs($reader,[$db,$terminal['id'],[$uuid],$scope,null,true,&$cache]),'Historical reader finds positive S not directly discovered');
verify(!$match->invokeArgs($reader,[$db,$i1['id'],[$uuid],$scope,null,true,&$cache]),'No receipt capacity from a negative R');
verify(!$match->invokeArgs($reader,[$db,$terminal['id'],[$uuid],$scope,null,false,&$cache]),'Ordinary collection cannot select an R');
echo "Specialist SQL: two successive I, S over exact net, exact recovery and closed DAG PASS\n";

$db->exec('CREATE TABLE operation_line_invoice_link (FACTURA_LINE_ID INTEGER,LINKED_AMOUNT TEXT);
 CREATE TABLE payment_transaction (UUID_PAYMENT TEXT,TIPUS_MOVIMENT TEXT,ESTAT TEXT,PAYLOAD_HASH TEXT);
 CREATE TABLE payment_allocation (ID INTEGER PRIMARY KEY,UUID_PAYMENT TEXT,UUID_FACTURA TEXT,IMPORT_ASSIGNAT TEXT,TIPUS_ASSIGNACIO TEXT);
 CREATE TABLE enrollment_fund_movement (UUID_MOVEMENT TEXT,UUID_PAYMENT TEXT,UUID_FACTURA TEXT,ID_FACTURA_LINIA INTEGER,MOVEMENT_TYPE TEXT,IMPORT TEXT,
 ID_INSC_DESTI INTEGER,ID_INSC_ORIGEN INTEGER,CURRENCY TEXT,REVERSES_UUID_MOVEMENT TEXT,UUID_CREDIT TEXT,CREATED_AT TEXT,SOURCE_UUID_FACTURA TEXT,DESTINATION_UUID_FACTURA TEXT);');
$receipt='12345678-1234-4234-8234-123456789100';
$insert('payment_transaction',['UUID_PAYMENT'=>$receipt,'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','PAYLOAD_HASH'=>str_repeat('c',64)]);
$insert('enrollment_fund_movement',['UUID_MOVEMENT'=>'12345678-1234-4234-8234-123456789101','UUID_PAYMENT'=>$receipt,'UUID_FACTURA'=>$uuid,
    'ID_FACTURA_LINIA'=>1,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','IMPORT'=>'40.00','ID_INSC_DESTI'=>123,'CURRENCY'=>'EUR','CREATED_AT'=>'2026-10-01 11:00:00']);
$insert('payment_allocation',['UUID_PAYMENT'=>$receipt,'UUID_FACTURA'=>$uuid,'IMPORT_ASSIGNAT'=>'15.00','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT']);
ManualHistoricalRectifiedContext::assertOriginalAllocation($db,$uuid,$receipt,2500,false);
reject(fn()=>ManualHistoricalRectifiedContext::assertOriginalAllocation($db,$uuid,$receipt,2501,false));
$db->exec("UPDATE enrollment_fund_movement SET CREATED_AT='2026-10-02 10:00:00'");
reject(fn()=>ManualHistoricalRectifiedContext::assertOriginalAllocation($db,$uuid,$receipt,2500,false));
$db->exec("UPDATE enrollment_fund_movement SET CREATED_AT='2026-10-01 11:00:00',SOURCE_UUID_FACTURA=UUID_FACTURA");
reject(fn()=>ManualHistoricalRectifiedContext::assertOriginalAllocation($db,$uuid,$receipt,2500,false));
$db->exec('UPDATE enrollment_fund_movement SET SOURCE_UUID_FACTURA=NULL');
$db->exec("UPDATE factura_registres SET TIPUS_REGISTRE='ANULACIO' WHERE FISCAL_ORDER=2");
reject(fn()=>ManualHistoricalRectifiedContext::assertOriginalAllocation($db,$uuid,$receipt,2500,false));
$db->exec("UPDATE factura_registres SET TIPUS_REGISTRE='ALTA' WHERE FISCAL_ORDER=2");
ManualHistoricalRectifiedContext::assertOriginalAllocation($db,$uuid,$receipt,2500,false);
echo "Historical original allocation SQL: exact missing delta, physical pointer, all child ALTA and time boundary PASS\n";

// An earlier unscoped R can never reopen the original gross as a new
// unscoped correction. Only its exact idempotent key or scoped history.
$r='12345678-1234-4234-8234-123456789013';
$ri=array_replace($invoice,['ID'=>43,'UUID_FACTURA'=>$r,'NUM_VISIBLE'=>'R2026/43','TIPUS_FACTURA'=>'R4','TIPUS_SERIE'=>'R','TOTAL'=>'150.00','IDEMPOTENCY_KEY'=>$payload['idempotency_key']]);
$insert('factura',$ri);
$insert('factura_rectificacio',['UUID_FACTURA_RECTIFICADA'=>$uuid,'UUID_FACTURA_RECTIFICATIVA'=>$r,'MODE_RECTIFICACIO'=>'SUBSTITUCIO','MOTIU'=>'RECIPIENT_CORRECTION']);
verify(SpecialistRectificationHistory::prepare($db,$invoice,$payload,$input,true)===$payload,'Exact old replay');
reject(fn()=>SpecialistRectificationHistory::prepare($db,$invoice,array_replace($payload,['idempotency_key'=>'ANOTHER']),$input,true));
echo "UC074 SQL: exact recipient and specialist recovery, stale source, expiry, actor and old-history fence PASS\n";

// Positive rectified historical lot with a unique, immutable member link.
// This only proves the existing line; it never creates collection capacity.
$direct=[['source_type'=>'RECTIFICATIVA','source_id'=>42,'total'=>'150.00']];
$doc=['lines'=>$direct,'relations'=>[['source_type'=>'INSCRIPCIO','source_id'=>123]]];
$insert('factura_linia',['ID'=>11,'UUID_FACTURA'=>$r,'SOURCE_TYPE'=>'RECTIFICATIVA','SOURCE_ID'=>42,'TOTAL'=>'150.00','DESC_IMPORT'=>'0.00']);
$insert('fact_rels',['UUID_FACTURA'=>$r,'ID_FACTURA_LINIA'=>11,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>123,'RELATION_TYPE'=>'ORIGIN']);
verify(ManualHistoricalRectifiedContext::lines($db,$r,$doc,false)[11]['id_insc']===123,'Unique historical relation');
$doc['relations'][]=['source_type'=>'INSCRIPCIO','source_id'=>124];
verify(ManualHistoricalRectifiedContext::lines($db,$r,$doc,false)===[],'Ambiguous member relation rejected');
$db->exec("UPDATE factura_linia SET TOTAL='149.99' WHERE ID=11");
reject(fn()=>ManualHistoricalRectifiedContext::lines($db,$r,$doc,false));
echo "Historical SQL: immutable member/line relation verified; ambiguous or changed relation rejected PASS\n";

// Two exact positive lines in the same R may belong to one member.
// They are immutable context only, never an ambiguous new route.
$m1=['UUID_MOVEMENT'=>'12345678-1234-4234-8234-123456789111','UUID_PAYMENT'=>$receipt,'ID_INSC_DESTI'=>123,
    'UUID_FACTURA'=>$r,'ID_FACTURA_LINIA'=>11,'IMPORT'=>'20.00','ID_INSC_ORIGEN'=>null,'REVERSES_UUID_MOVEMENT'=>null,
    'UUID_CREDIT'=>null,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','CURRENCY'=>'EUR'];
$m2=array_replace($m1,['UUID_MOVEMENT'=>'12345678-1234-4234-8234-123456789112','ID_FACTURA_LINIA'=>12,'IMPORT'=>'30.00']);
$lc=[11=>['uuid_factura'=>$r,'id_insc'=>123,'net_cents'=>2000],12=>['uuid_factura'=>$r,'id_insc'=>123,'net_cents'=>3000]];
$ic=[$r=>['context_only'=>true,'net_cents'=>5000,'issue_order'=>2]];
$rc=ManualHistoricalReceiptFamily::reconcile([$receipt=>['IMPORT'=>'50.00']],[$m1,$m2],
    [$receipt=>[['UUID_FACTURA'=>$r,'IMPORT_ASSIGNAT'=>'50.00','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT']]],[123=>'50.00'],$lc,$ic);
verify(ManualHistoricalReceiptFamily::route($receipt,$rc,$lc)['prior_delta']===[],'Closed multiple lines have no new delta');
$rc['coverage'][0]['closed_to_new_lots']=false;
reject(fn()=>ManualHistoricalReceiptFamily::route($receipt,$rc,$lc));
echo "Historical R context: several exact lines for a member, no new allocation PASS\n";
