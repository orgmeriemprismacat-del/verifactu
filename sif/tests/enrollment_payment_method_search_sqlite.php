<?php
declare(strict_types=1);
/**
 * #2005 regression of real reader SQL against three isolated in-memory fixtures.
 * CLI only; requires pdo_sqlite. No credentials, real records, HTTP or MySQL.
 * MySQL 8 syntax/collation, permissions and performance still need DEV QA.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR,"SKIP: pdo_sqlite required\n"); exit(77);
}
require_once dirname(__DIR__).'/src/Repository/EnrollmentPaymentMethodSearch.php';
use Prisma\Sif\Repository\EnrollmentPaymentMethodSearch as Search;
function fixture(): array {
    $sif=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $web=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $sif->exec("CREATE TABLE payment_transaction (UUID_PAYMENT TEXT PRIMARY KEY, METODE TEXT, BANK_NAME TEXT, TIPUS_MOVIMENT TEXT, ESTAT TEXT, IMPORT NUMERIC, IDPAG INTEGER);
        CREATE TABLE payment_allocation (UUID_PAYMENT TEXT,UUID_FACTURA TEXT,IMPORT_ASSIGNAT NUMERIC);
        CREATE TABLE enrollment_fund_movement (UUID_PAYMENT TEXT,UUID_FACTURA TEXT,ID_FACTURA_LINIA INTEGER,ID_INSC_DESTI INTEGER,ID_INSC_ORIGEN INTEGER,MOVEMENT_TYPE TEXT,IMPORT NUMERIC);
        CREATE TABLE factura_linia (ID INTEGER PRIMARY KEY,UUID_FACTURA TEXT,SOURCE_TYPE TEXT,SOURCE_ID INTEGER);
        CREATE TABLE fact_rels (UUID_FACTURA TEXT,SOURCE_TYPE TEXT,SOURCE_ID INTEGER,ID_FACTURA_LINIA INTEGER);
        CREATE TABLE factura (UUID_FACTURA TEXT PRIMARY KEY,TIPUS_SERIE TEXT,ANY_FACT INTEGER,NUM_SEQ INTEGER,ESTAT_FACTURA TEXT,ESTAT_AEAT TEXT);
        CREATE TABLE historical_invoice_legacy_coverage (SOURCE_TYPE TEXT,SOURCE_ID INTEGER,UUID_FACTURA TEXT);");
    $web->exec("CREATE TABLE inscripcions (ID INTEGER PRIMARY KEY,IDPAG INTEGER,FACTURA_RELACIONADA INTEGER);");
    $gestio=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $gestio->exec("CREATE TABLE factures (id INTEGER PRIMARY KEY,tipus TEXT,any INTEGER,ordre INTEGER,num TEXT,entitat TEXT,factura_relacionada INTEGER,forma_pagament TEXT,import NUMERIC,data_pagament TEXT);
        CREATE TABLE legacy_facts_rels_snapshot (TIPUS TEXT,ANY INTEGER,ORDRE INTEGER,ENTITAT TEXT,FACTURA_RELACIONADA INTEGER,ESTAT TEXT);");
    return [$sif,$web,$gestio];
}
function insert(PDO $db,string $table,array $values): void {
    // All identifiers are fixed fixture constants; all values are bound.
    $db->prepare('INSERT INTO '.$table.' VALUES ('.implode(',',array_fill(0,count($values),'?')).')')->execute($values);
}
function receipt(PDO $sif,PDO $web,int $id,string $method='REDSYS',?string $bank=null,string $type='CHARGE',int $amount=100,int $lot=100):void {
    insert($web,'inscripcions',[$id,$id+10000,null]);
    insert($sif,'payment_transaction',['P'.$id,$method,$bank,$type,'CONFIRMED',$amount,$id+10000]);
    insert($sif,'payment_allocation',['P'.$id,'F'.$id,$amount]);
    insert($sif,'factura_linia',[$id,'F'.$id,'INSCRIPCIO',$id]);
    if ($lot>0) insert($sif,'enrollment_fund_movement',['P'.$id,'F'.$id,$id,$id,null,
        $type==='COMPENSATION'?'COMPENSATION_ALLOCATION':'EXTERNAL_ALLOCATION',$lot]);
}
function legacy(PDO $web,PDO $gestio,int $id,string $method='TPV'):void {
    insert($web,'inscripcions',[$id,$id+10000,$id+20000]);
    insert($gestio,'factures',[$id,'A',2026,$id,'A2026/'.$id,'Asso',$id+20000,$method,100,'2026-10-01']);
    insert($gestio,'legacy_facts_rels_snapshot',['A',2026,$id,'Asso',$id+20000,'generada']);
}
function expect(mixed $actual,mixed $expected,string $label):void {
    if ($actual!==$expected) throw new RuntimeException($label.': '.json_encode($actual));
    echo "PASS: $label\n";
}
function conflict(callable $run,string $label):void {
    try { $run(); } catch (DomainException $e) { echo "PASS: $label\n"; return; }
    throw new RuntimeException('Expected reconciliation conflict: '.$label);
}
$reader=new Search();
[$s,$w,$g]=fixture();
receipt($s,$w,1);receipt($s,$w,2,'TRANSFERENCIA',' Caixa ');
receipt($s,$w,3,'MANUAL','BBVA');receipt($s,$w,4,'TRANSFERENCIA',null);
receipt($s,$w,5,'COMPENSACIO',null,'COMPENSATION');
receipt($s,$w,6,'REDSYS',null,'REFUND');legacy($w,$g,7);
expect($reader->read($s,$w,'TPV',0,null,fn()=>$g)['matches'],[1,7],'SIF and legacy union; refund excluded');
expect($reader->read($s,$w,'Caixa',0,null,fn()=>$g)['matches'],[2],'bank explicitly recorded; null bank excluded');
expect($reader->read($s,$w,'BBVA',0,null,fn()=>$g)['matches'],[3],'manual payment with explicit bank');
expect($reader->read($s,$w,'Transferència',0,null,fn()=>$g)['matches'],[2,4],'generic transfer');
expect($reader->read($s,$w,'Compensació',0,null,fn()=>$g)['matches'],[5],'compensation separate');
expect($reader->read($s,$w,'TPV',0,[2,7],fn()=>$g)['matches'],[7],'combined scope retains only matching enrollment');
[$s,$w,$g]=fixture();
receipt($s,$w,1,'REDSYS',null,'CHARGE',100,40);
conflict(fn()=>$reader->read($s,$w,'TPV',0,null,fn()=>$g),'partial invoice lot');
[$s,$w,$g]=fixture();
receipt($s,$w,1);
insert($s,'payment_transaction',['ORPHAN','REDSYS',null,'CHARGE','CONFIRMED',100,null]);
insert($s,'enrollment_fund_movement',['ORPHAN','F1',1,1,null,'EXTERNAL_ALLOCATION',100]);
conflict(fn()=>$reader->read($s,$w,'TPV',0,[1],fn()=>$g),'orphan explicit enrollment lot');
[$s,$w,$g]=fixture();
insert($w,'inscripcions',[10,1000,null]);insert($w,'inscripcions',[11,1000,null]);
insert($s,'payment_transaction',['UNASSIGNED','REDSYS',null,'CHARGE','CONFIRMED',100,1000]);
conflict(fn()=>$reader->read($s,$w,'TPV',0,[10],fn()=>$g),'shared IDPAG detects uncertainty, not positive evidence');
conflict(fn()=>$reader->read($s,$w,'TPV',0,null,fn()=>$g),'standalone finds unassigned commercial group');
expect($reader->read($s,$w,'TPV',0,[999],fn()=>$g)['matches'],[],'unrelated scope not blocked');
[$s,$w,$g]=fixture();
insert($s,'payment_transaction',['OTHER','REDSYS',null,'CHARGE','CONFIRMED',100,555]);
expect($reader->read($s,$w,'TPV',0,null,fn()=>$g)['matches'],[],'other product without enrollment is not attributed');
[$s,$w,$g]=fixture();
legacy($w,$g,20);
insert($w,'inscripcions',[21,10020,20020]);
conflict(fn()=>$reader->read($s,$w,'TPV',0,[20],fn()=>$g),'unmigrated shared legacy receipt not attributed to one enrollment');
conflict(fn()=>$reader->read($s,$w,'TPV',0,null,fn()=>$g),'unmigrated shared legacy receipt not attributed globally');
[$s,$w,$g]=fixture();
insert($w,'inscripcions',[30,3030,null]);
insert($s,'payment_transaction',['COMMERCIAL','REDSYS',null,'CHARGE','CONFIRMED',100,3030]);
insert($s,'payment_allocation',['COMMERCIAL','F30',100]);
insert($s,'fact_rels',['F30','PACK',3030,null]);
conflict(fn()=>$reader->read($s,$w,'TPV',0,[30],fn()=>$g),'commercial-only allocation with WEB IDPAG is not an individual match');
conflict(fn()=>$reader->read($s,$w,'TPV',0,null,fn()=>$g),'standalone commercial-only allocation requires review');
expect($reader->read($s,$w,'TPV',0,[999],fn()=>$g)['matches'],[],'commercial ambiguity unrelated to requested scope');
[$s,$w,$g]=fixture();
insert($w,'inscripcions',[40,4040,null]);
insert($s,'payment_transaction',['WRONG_LINE','REDSYS',null,'CHARGE','CONFIRMED',100,null]);
insert($s,'payment_allocation',['WRONG_LINE','F40',100]);
insert($s,'factura_linia',[40,'F40','PACK',4040]);
insert($s,'enrollment_fund_movement',['WRONG_LINE','F40',40,40,null,'EXTERNAL_ALLOCATION',100]);
conflict(fn()=>$reader->read($s,$w,'TPV',0,[40],fn()=>$g),'invalid destination-specific lot without IDPAG flagged');
conflict(fn()=>$reader->read($s,$w,'TPV',0,null,fn()=>$g),'standalone invalid destination lot flagged');
[$s,$w,$g]=fixture();
legacy($w,$g,12);
insert($s,'factura',['H12','A',2026,12,'HISTORICAL','NO_VERIFACTU']);
insert($s,'historical_invoice_legacy_coverage',['HISTORIC_WEB_FACTURES',12,'H12']);
insert($s,'fact_rels',['H12','INSCRIPCIO',12,null]);
expect($reader->read($s,$w,'TPV',0,null,fn()=>$g)['matches'],[12],'fiscal-only migration preserves original receipt');
insert($w,'inscripcions',[13,10012,20012]);
conflict(fn()=>$reader->read($s,$w,'TPV',0,null,fn()=>$g),'ambiguous migrated group fails closed');
[$s,$w,$g]=fixture();
for ($i=1;$i<=501;$i++) receipt($s,$w,$i);
$page=$reader->read($s,$w,'TPV',0,null,fn()=>$g);
expect(count($page['matches']),500,'500 enrollment page');
expect($page['next_after'],500,'strict keyset cursor');
expect($reader->read($s,$w,'TPV',500,null,fn()=>$g),['matches'=>[501],'next_after'=>null],'final page after 500');
expect(count($reader->read($s,$w,'TPV',0,range(1,300),fn()=>$g)['matches']),300,'300 candidate enrollments');
echo "PAYMENT_METHOD_SEARCH_SQLITE: PASS (synthetic only)\n";

[$s,$w,$g]=fixture();
for($id=1;$id<=501;$id++) insert($w,'inscripcions',[$id,$id+10000,null]);
expect($reader->read($s,$w,'TPV',0,null,fn()=>$g),['matches'=>[],'next_after'=>500],'empty match page advances WEB cursor');
expect($reader->read($s,$w,'TPV',500,null,fn()=>$g),['matches'=>[],'next_after'=>null],'final nonmatching WEB page');

// #2006: a successful query with malformed historical document identifiers
// is a reconciliation case, never masquerades as a transient TPV outage.
[$s,$w,$g]=fixture();
legacy($w,$g,52);
$g->exec("UPDATE factures SET ordre=0 WHERE id=52");
$stage=null;
conflict(fn()=>$reader->read($s,$w,'TPV',0,[52],fn()=>$g),'invalid historic TPV sequence requires reconciliation');
foreach (['legacy_id','invoice_year','seq','group_id'] as $field) {
    $valid=['legacy_id'=>52,'invoice_year'=>2026,'seq'=>52,'group_id'=>20052,'series'=>'A','number'=>'A2026/52','entity'=>'Asso'];
    conflict(fn()=>Search::documentIdentity(array_replace($valid,[$field=>null])),'invalid historical '.$field.' requires reconciliation');
}
expect($reader->read($s,$w,'Manual',0,[52],fn()=>$g),['matches'=>[],'next_after'=>null],'unrelated method remains readable');

// Reproduce a TPV-only technical failure after a successful GESTIO receipt
// lookup. Keep the 503 category and identify the exact source for the owner.
[$s,$w,$g]=fixture();
legacy($w,$g,53);
$s->exec("DROP TABLE historical_invoice_legacy_coverage");
foreach (['Manual','Transferència','Compensació'] as $method)
    expect($reader->read($s,$w,$method,0,[53],fn()=>$g),['matches'=>[],'next_after'=>null],'other selector readable: '.$method);
try {
    $reader->read($s,$w,'TPV',0,[53],fn()=>$g,$stage);
    throw new RuntimeException('Missing claim table should not authorize TPV');
} catch (PDOException $expected) {
    expect($stage,'PAYMENT_METHOD_READ_SIF_HISTORICAL_CLAIM','TPV failure identifies canonical claims');
}
[$s,$w,$g]=fixture();
legacy($w,$g,54);
$g->exec('DROP TABLE legacy_facts_rels_snapshot');
try {
    $reader->read($s,$w,'TPV',0,[54],fn()=>$g,$stage);
    throw new RuntimeException('Missing relation snapshot should not authorize TPV');
} catch (PDOException $expected) {
    expect($stage,'PAYMENT_METHOD_READ_GESTIO_RELATIONS','TPV failure identifies GESTIO relationship source');
}
try {
    $reader->read($s,$w,'TPV',0,[54],fn()=>throw new RuntimeException('Unavailable source'),$stage);
    throw new LogicException('Unavailable source should not authorize TPV');
} catch (RuntimeException $expected) {
    expect($stage,'PAYMENT_METHOD_READ_GESTIO_CONNECTION','TPV failure identifies GESTIO connection');
}
[$s,$w,$g]=fixture();
receipt($s,$w,55);
expect($reader->read($s,$w,'TPV',0,[55],fn()=>throw new RuntimeException('Unused history source'),$stage),
    ['matches'=>[55],'next_after'=>null],'verified SIF receipt does not depend on historical GESTIO');
expect($stage,'PAYMENT_METHOD_READ_COMPLETE','positive TPV read completed');
