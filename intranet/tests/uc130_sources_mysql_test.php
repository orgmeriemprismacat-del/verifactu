<?php
declare(strict_types=1);
/** Explicitly opt-in synthetic-only integration test. No production DSNs. */
require_once __DIR__ . '/../uc130/Domain.php';
require_once __DIR__ . '/../uc130/LegacyCommercialSources.php';
use Prisma\Intranet\Uc130\LegacyCommercialSources;
if (getenv('UC130_SOURCE_MYSQL_TEST') !== '1') {
    fwrite(STDERR,"NO EXECUTAT: set UC130_SOURCE_MYSQL_TEST=1 for isolated synthetic MySQL fixture.\n"); exit(2);
}
$host=getenv('UC130_MYSQL_HOST');
if ($host !== 'uc130-test-mysql') throw new RuntimeException('Synthetic test host required');
$password=getenv('UC130_MYSQL_PASSWORD');
$root=new PDO('mysql:host='.$host.';charset=utf8mb4','root',$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$databases=[];
foreach (['intra','web','sif'] as $channel) {
    $name='uc130_source_'.$channel;
    $root->exec('DROP DATABASE IF EXISTS '.$name);
    $root->exec('CREATE DATABASE '.$name.' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $databases[$channel]=new PDO('mysql:host='.$host.';dbname='.$name.';charset=utf8mb4','root',$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
}
// Exact audited schema CREATE statements, not a simplified fake SQL dialect.
$repo=dirname(__DIR__,2);
$load=static function(PDO $db,string $file,array $tables):void {
    $sql=file_get_contents($file);
    foreach ($tables as $table) {
        if (!preg_match('/CREATE TABLE(?: IF NOT EXISTS)? `?'.preg_quote($table,'/').'`?\s*\([\s\S]*?\) ENGINE=[^;]+;/',$sql,$match)) throw new RuntimeException('DDL missing '.$table);
        $db->exec($match[0]);
    }
};
$load($databases['intra'],$repo.'/intranet/database/schema-next/intra_dev_greenfield_2026-10-10.sql',['entitats']);
$load($databases['web'],$repo.'/web/database/schema-candidates/web_dev_separated_candidate_2026-10-11.sql',['inscripcions','curs','aula','preu','descomptes_grup']);
$load($databases['sif'],$repo.'/sif/database/migrations/2026_06_02_000001_create_sif_core.sql',['factura','factura_linia','payment_transaction','payment_allocation','fact_rels','redsys_notifications']);
$load($databases['sif'],$repo.'/sif/database/migrations/2026_06_19_000002_create_redsys_payment_intent.sql',['redsys_payment_intent']);
$load($databases['sif'],$repo.'/sif/database/migrations/2026_06_19_000003_create_redsys_callback_queue.sql',['redsys_callback_queue']);
$seed=static function(PDO $db,string $table,array $values):void {
    foreach ($db->query('SHOW COLUMNS FROM `'.$table.'`')->fetchAll(PDO::FETCH_ASSOC) as $column) {
        if (array_key_exists($column['Field'],$values) || $column['Null']==='YES' || $column['Default']!==null || str_contains($column['Extra'],'auto_increment')) continue;
        $type=$column['Type'];
        $values[$column['Field']]=preg_match('/int|decimal|float|double/',$type)?0:(preg_match('/timestamp|datetime/',$type)?'2026-01-01 00:00:00':(preg_match('/date/',$type)?'2026-01-01':'x'));
    }
    $fields=array_keys($values);
    $db->prepare('INSERT INTO `'.$table.'` (`'.implode('`,`',$fields).'`) VALUES ('.implode(',',array_fill(0,count($fields),'?')).')')->execute(array_values($values));
};
$i=$databases['intra'];$w=$databases['web'];$s=$databases['sif'];
$seed($i,'entitats',['ID'=>1,'CIF'=>'B00000001','RAO'=>'Empresa Exemple','ID_RESP'=>1]);
$seed($i,'entitats',['ID'=>2,'CIF'=>'B00000002','RAO'=>'Empresa 100%','ID_RESP'=>2]);
foreach ([1=>['B00000001','C1',10],2=>[null,'C1',11],3=>['B00000001','C2',12],4=>['B00000002','C1',13]] as $id=>[$entity,$course,$idpag])
    $seed($w,'inscripcions',['ID'=>$id,'NOM'=>'Alumne '.$id,'COGNOMS'=>'Exemple','ANY'=>2026,'MES'=>'10','CURS'=>$course,'Grup'=>'A','IDPAG'=>$idpag,'ENTITAT'=>$entity,'A_PAGAR'=>'20.00','INSC CURS'=>'1']);
$seed($w,'aula',['ID_AULA'=>1,'AULA'=>'A']);
foreach ([1=>100,2=>120] as $price=>$amount) $seed($w,'preu',['ID'=>$price,'IMPORT'=>$amount]);
foreach ([1,2] as $id) $seed($w,'curs',['ID_CURS'=>'202610C'.$id,'ANY'=>2026,'MES'=>'10','CURS'=>'C'.$id,'ID_AULA'=>1,'NOM_CURS'=>'Curs '.$id,'HORES'=>30,'ID_PREU'=>$id,'ESTAT'=>'1']);
$seed($w,'descomptes_grup',['ID'=>1,'ID_PREU'=>1,'NUM_ALUMN_MIN'=>2,'NUM_ALUMN_MAX'=>0,'MES'=>'TOTS','CURS'=>'TOTS','PREU'=>'80.00']);
$checks=0;$check=static function(bool $ok,string $label)use(&$checks):void{++$checks;if(!$ok)throw new RuntimeException('FAIL '.$label);};
$auth=static function(string $actor,array $company):void { if($actor!=='secretaria')throw new RuntimeException('denied',403); };
$source=new LegacyCommercialSources($i,$w,$s,$auth);
$check(count($source->companies('secretaria','100%'))===1,'LIKE wildcard escaped literally');
$check(count($source->enrollments('secretaria','1',''))===3,'own and unassigned enrollments only');
$quote=$source->quote('secretaria','1',[1,2,3],[]);
$check(array_column($quote['lines'],'candidate_cents')===[8000,8000,12000],'per edition pricing uses separate counts');
$check($quote['lines'][0]['web_amount_cents']===2000 && $quote['lines'][0]['candidate_cents']===8000,'WEB pending not commercial price');
try{$source->quote('secretaria','1',[4],[]);$check(false,'other company rejected');}catch(RuntimeException $e){$check($e->getCode()===422,'other company rejected');}
$check($source->coverage('secretaria','1',[1,2,3],false)['state']==='EDITABLE','actual empty SIF evidence');
$seed($s,'redsys_payment_intent',['UUID_INTENT'=>'00000000-0000-4000-a000-000000000090','DS_ORDER'=>'009900','IDPAG'=>9999,'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'3','EXPECTED_AMOUNT'=>'120.00','SNAPSHOT_JSON'=>'{}','STATUS'=>'PENDING','EXPIRES_AT'=>'2020-01-01 00:00:00']);
$attempt=$source->coverage('secretaria','1',[1,2,3],false);
$check($attempt['state']==='REVIEW' && $attempt['reason']==='PAYMENT_ATTEMPT_PENDING','expired pending historical IDPAG found by exact enrollment source, not paid');
$s->exec("UPDATE redsys_payment_intent SET STATUS='UNRECOGNIZED' WHERE DS_ORDER='009900'");
$check($source->coverage('secretaria','1',[1,2,3],false)['state']==='REVIEW','unrecognized intent status cannot authorize editing');
$s->exec("UPDATE redsys_payment_intent SET STATUS='CANCELLED' WHERE DS_ORDER='009900'");
$check($source->coverage('secretaria','1',[1,2,3],false)['state']==='REVIEW','missing owner retirement ledger fails closed');
$load($s,$repo.'/sif/database/migrations/2026_10_16_000001_add_verified_course_intent_retirement.sql',['redsys_verified_intent_retirement']);
$seed($s,'redsys_verified_intent_retirement',['UUID_INTENT'=>'00000000-0000-4000-a000-000000000090','DS_ORDER'=>'009900','UUID_OPERATION'=>'00000000-0000-4000-a000-000000000091','IDPAG'=>9999,'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'3','SNAPSHOT_SHA256'=>str_repeat('0',64),'BANK_EVIDENCE_SHA256'=>str_repeat('a',64),'BANK_VERIFIED_AT'=>'2026-10-24 00:00:00','BANK_REFERENCE'=>'SYNTHETIC','VERIFIED_BY'=>'fixture']);
$check($source->coverage('secretaria','1',[1,2,3],false)['state']==='REVIEW','retirement with incorrect snapshot hash rejected');
$snapshot=$s->query("SELECT SNAPSHOT_JSON FROM redsys_payment_intent WHERE DS_ORDER='009900'")->fetchColumn();
$s->prepare("UPDATE redsys_verified_intent_retirement SET SNAPSHOT_SHA256=? WHERE DS_ORDER='009900'")->execute([hash('sha256',$snapshot)]);
$check($source->coverage('secretaria','1',[1,2,3],false)['state']==='EDITABLE','exact owner verified retirement permits editing');
$seed($s,'redsys_payment_intent',['UUID_INTENT'=>'00000000-0000-4000-a000-000000000092','DS_ORDER'=>'009901','IDPAG'=>8888,'SOURCE_TYPE'=>'GRUP','SOURCE_ID'=>'8888','EXPECTED_AMOUNT'=>'120.00','SNAPSHOT_JSON'=>'{"items":[{"inscription":{"ID":3}}]}','STATUS'=>'PENDING','EXPIRES_AT'=>'2020-01-01 00:00:00']);
$check($source->coverage('secretaria','1',[3],false)['state']==='REVIEW','historical GRUP pending found by frozen member snapshot across IDPAG');
$seed($s,'factura',['UUID_FACTURA'=>'00000000-0000-4000-a000-000000000001','IDEMPOTENCY_KEY'=>'fixture-invoice','TIPUS_SERIE'=>'A','ANY_FACT'=>2026,'NUM_SEQ'=>1,'NUM_VISIBLE'=>'FIXTURE-1','BILLING_NOM_RAO'=>'Empresa','BILLING_NIF_CIF'=>'B00000001','TOTAL'=>'100.00']);
$seed($s,'fact_rels',['UUID_FACTURA'=>'00000000-0000-4000-a000-000000000001','SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>1]);
$check($source->coverage('secretaria','1',[1,2,3],false)['state']==='REVIEW','invoice alone is not payment');
foreach (['CHARGE','REFUND'] as $index=>$movement) {
    $uuid='00000000-0000-4000-a000-00000000000'.($index+2);
    $seed($s,'payment_transaction',['UUID_PAYMENT'=>$uuid,'IDEMPOTENCY_KEY'=>'fixture-'.$movement,'TIPUS_MOVIMENT'=>$movement,'METODE'=>'MANUAL','SOURCE_CHANNEL'=>'FIXTURE','IMPORT'=>'0.01','DATA_MOVIMENT'=>'2026-10-24 00:00:00','PAYLOAD_HASH'=>str_repeat('a',64),'ESTAT'=>'CONFIRMED','IDPAG'=>10]);
    $seed($s,'payment_allocation',['UUID_PAYMENT'=>$uuid,'UUID_FACTURA'=>'00000000-0000-4000-a000-000000000001','IMPORT_ASSIGNAT'=>'0.01']);
}
$coverage=$source->coverage('secretaria','1',[1,2,3],false);
$check($coverage['state']==='LOCKED','first cent locks even after refund');
$check($coverage['invoices'][0]['allocated_net_cents']===0,'refund display separate from historical lock');
$check(!$coverage['balance_verified'] && $coverage['authoritative_balance_cents']===null,'no manufactured group fiscal total');
$check(count($source->paymentContext('secretaria','1',[1,2,3])['links'])===2,'existing invoiced enrollment payment handoff survives commercial lock');
$seed($w,'aula',['ID_AULA'=>2,'AULA'=>'B']);
$seed($w,'curs',['ID_CURS'=>'202610C1B','ANY'=>2026,'MES'=>'10','CURS'=>'C1','ID_AULA'=>2,'NOM_CURS'=>'Curs 1 aula B','HORES'=>30,'ID_PREU'=>2,'ESTAT'=>'1']);
$seed($w,'inscripcions',['ID'=>5,'NOM'=>'Alumne B','COGNOMS'=>'Exemple','ANY'=>2026,'MES'=>'10','CURS'=>'C1','Grup'=>'B','IDPAG'=>14,'ENTITAT'=>null,'A_PAGAR'=>'20.00','INSC CURS'=>'1']);
$check(array_column($source->quote('secretaria','1',[1,2,5],[])['lines'],'candidate_cents')===[8000,8000,12000],'same year/month/course with different aula uses its own actual edition tariff');
$seed($s,'redsys_payment_intent',['UUID_INTENT'=>'00000000-0000-4000-a000-000000000010','DS_ORDER'=>'001100','IDPAG'=>11,'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'2','EXPECTED_AMOUNT'=>'0.01','SNAPSHOT_JSON'=>'{"inscription":{"ID":2}}']);
$seed($s,'payment_transaction',['UUID_PAYMENT'=>'00000000-0000-4000-a000-000000000011','IDEMPOTENCY_KEY'=>'direct-receipt','TIPUS_MOVIMENT'=>'CHARGE','METODE'=>'REDSYS','SOURCE_CHANNEL'=>'FIXTURE','IMPORT'=>'0.01','DATA_MOVIMENT'=>'2026-10-24 00:00:00','PAYLOAD_HASH'=>str_repeat('a',64),'ESTAT'=>'CONFIRMED','IDPAG'=>11,'DS_ORDER'=>'001100']);
$check($source->coverage('secretaria','1',[2],false)['state']==='LOCKED','confirmed source-attributed receipt before invoice locks');
$seed($s,'payment_transaction',['UUID_PAYMENT'=>'00000000-0000-4000-a000-000000000093','IDEMPOTENCY_KEY'=>'historical-receipt','TIPUS_MOVIMENT'=>'CHARGE','METODE'=>'REDSYS','SOURCE_CHANNEL'=>'FIXTURE','IMPORT'=>'0.01','DATA_MOVIMENT'=>'2026-10-24 00:00:00','PAYLOAD_HASH'=>str_repeat('a',64),'ESTAT'=>'CONFIRMED','IDPAG'=>9999,'DS_ORDER'=>'009900']);
$check($source->coverage('secretaria','1',[3],false)['state']==='LOCKED','confirmed exact-source historical IDPAG receipt locks permanently without invoice');
$w->exec("UPDATE inscripcions SET IDPAG = 0 WHERE ID=3");
$check($source->coverage('secretaria','1',[3],false)['state']==='LOCKED','historic source receipt still locks when current enrollment IDPAG is zero');
$s->exec("UPDATE redsys_payment_intent SET SOURCE_TYPE='CURS_PAYMENT', SOURCE_ID='ID_INSC:3|IDPAG:9999|PAID_BEFORE:0' WHERE DS_ORDER='009900'");
$check($source->coverage('secretaria','1',[3],false)['state']==='LOCKED','literal CURS_PAYMENT source attributed exactly across historical payment identifiers');
foreach ($databases as $db) $db=null;
foreach (['intra','web','sif'] as $channel) $root->exec('DROP DATABASE uc130_source_'.$channel);
echo "UC130 source MySQL: $checks PASS (exact schema fixtures, no live services)\n";
