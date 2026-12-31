<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\HistoricalClosedCourseCoverage as H;
use Prisma\Sif\Service\ConfirmedReceiptInvoiceRoutingPolicy as R;
use Prisma\Sif\Service\CourseReceiptCoveragePlanner as P;

final class HistoricalFixtureStatement extends PDOStatement {
    public function __construct(private array $rows) {}
    public function execute(?array $params=null):bool { return true; }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array { return $this->rows; }
    public function fetchColumn(int $column=0):mixed { return isset($this->rows[0]) ? array_values($this->rows[0])[$column] : false; }
    public function closeCursor():bool { return true; }
    public function errorCode():?string { return '00000'; }
}
final class HistoricalFixtureDb extends PDO {
    public string $database='sif_dev';
    public array $fixture;
    public function __construct(public string $uuid, public string $payment){
        $this->fixture=[
            'invoice'=>[['ESTAT_FACTURA'=>'HISTORICAL','ESTAT_AEAT'=>'NO_VERIFACTU','SOURCE_CHANNEL'=>'MIGRACIO',
                'TIPUS_SERIE'=>'A','TIPUS_FACTURA'=>'F1','ESTAT_COBRAMENT'=>'PAID','EMESA_ABANS_COBRAMENT'=>0,
                'IDEMPOTENCY_PAYLOAD_HASH'=>str_repeat('a',64),'TOTAL'=>'30.00',
                'BILLING_NOM_RAO'=>'Persona de prova','BILLING_NIF_CIF'=>'12345678Z','BILLING_ADRECA'=>'Carrer de prova 1',
                'BILLING_CP'=>'08911','BILLING_POBLACIO'=>'Badalona','BILLING_PROVINCIA'=>'Barcelona','BILLING_PAIS'=>'ES']],
            'planner'=>[['UUID_FACTURA'=>$uuid,'ESTAT_FACTURA'=>'HISTORICAL']],
            'detached'=>[], 'unique_legacy'=>[['UUID_FACTURA'=>$uuid]], 'unique_order'=>[['UUID_PAYMENT'=>$payment]],
            'regs'=>[],'rectifications'=>[],
            'relations'=>[['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'101','RELATION_TYPE'=>'ORIGIN','IDPAG'=>'501'],
                ['SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>'123','RELATION_TYPE'=>'HISTORIC_LINK','IDPAG'=>null]],
            'legacy_claim'=>[['SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>'123','UUID_FACTURA'=>$uuid]],
            'lines'=>[['ID'=>42,'SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>'123','TOTAL'=>'30.00']],
            'payments'=>[['UUID_PAYMENT'=>$payment,'IMPORT'=>'30.00',
                'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','SOURCE_CHANNEL'=>'MIGRATION','IDPAG'=>'501','METODE'=>'REDSYS','DS_ORDER'=>'000000000123','REFERENCIA_BANCARIA'=>null]],
            'allocation'=>[['ID'=>1,'UUID_FACTURA'=>$uuid,'IMPORT_ASSIGNAT'=>'30.00','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT']],
            'lots'=>[['UUID_MOVEMENT'=>'root-1','UUID_FACTURA'=>$uuid,'ID_FACTURA_LINIA'=>42,'ID_INSC_ORIGEN'=>null,'ID_INSC_DESTI'=>101,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','IMPORT'=>'30.00','CURRENCY'=>'EUR']],
            'receipt_claim'=>[['UUID_PAYMENT'=>$payment]],'intent'=>[],
            'normalized_orders'=>[['UUID_PAYMENT'=>$payment]],'normalized_claims'=>[],
            'notifications'=>[],'callback_evidence'=>[],'canonical_roots'=>null,'lot_reversals'=>[],
        ];
    }
    public function inTransaction():bool { return true; }
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false {
        if ($query==='SELECT DATABASE()') return new HistoricalFixtureStatement([[$this->database]]);
        throw new LogicException('Unexpected fixture query: '.$query);
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        $key=match(true){
            str_contains($query,'JOIN fact_rels rel ON')=>'planner',
            str_contains($query,'SELECT m.UUID_FACTURA FROM enrollment_fund_movement m')=>'detached',
            str_contains($query,"SELECT UUID_FACTURA FROM fact_rels WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES'")=>'unique_legacy',
            str_contains($query,'SELECT UUID_PAYMENT FROM payment_transaction WHERE DS_ORDER=')=>'unique_order',
            str_contains($query,'SELECT UUID_PAYMENT FROM payment_transaction WHERE DS_ORDER REGEXP')=>'normalized_orders',
            str_contains($query,'FROM factura WHERE')=>'invoice',
            str_contains($query,'FROM factura_registres')=>'regs',
            str_contains($query,'FROM factura_rectificacio')=>'rectifications',
            str_contains($query,'FROM fact_rels')=>'relations',
            str_contains($query,'FROM historical_invoice_legacy_coverage')=>'legacy_claim',
            str_contains($query,'FROM factura_linia')=>'lines',
            str_contains($query,'FROM payment_transaction p WHERE EXISTS')=>'payments',
            str_contains($query,'FROM payment_allocation WHERE')=>'allocation',
            str_contains($query,'FROM enrollment_fund_movement WHERE ID_FACTURA_LINIA=')=>'canonical_roots',
            str_contains($query,'FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=')=>'lot_reversals',
            str_contains($query,'FROM enrollment_fund_movement')=>'lots',
            str_contains($query,'FROM payment_external_receipt_claim WHERE UUID_PAYMENT=')=>'normalized_claims',
            str_contains($query,'FROM payment_external_receipt_claim')=>'receipt_claim',
            str_contains($query,'FROM redsys_notifications')=>'notifications',
            str_contains($query,'FROM redsys_signed_callback_evidence')=>'callback_evidence',
            str_contains($query,'FROM redsys_payment_intent')=>'intent',
            default=>throw new LogicException('Unexpected fixture SQL: '.$query),
        };
        if($key==='canonical_roots' && $this->fixture[$key]===null){
            return new HistoricalFixtureStatement(array_map(fn($l)=>$l+['UUID_PAYMENT'=>$this->payment],$this->fixture['lots']));
        }
        return new HistoricalFixtureStatement($this->fixture[$key]);
    }
}
final class HistoricalSourceFixtureDb extends PDO {
    public string $database='gestio_dev';
    public array $source=[['legacy_id'=>'123','ds_order'=>'123','movement_date'=>'2022-01-01 10:00:00','amount'=>'30.00']];
    public function __construct(){}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false {
        if($query==='SELECT DATABASE()') return new HistoricalFixtureStatement([[$this->database]]);
        throw new LogicException('Unexpected history query');
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        if(!str_contains($query,'FROM gestio_dev.factures g')||!str_contains($query,'NOT EXISTS')) throw new LogicException('Unexpected history SQL');
        return new HistoricalFixtureStatement($this->source);
    }
}
foreach (['SIF_ENV=development','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=1',
    'SIF_REDSYS_COURSE_CUTOVER_ENABLED=1','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1',
    'SIF_AEAT_ENABLED=0','SIF_FISCAL_QR_ENABLED=0'] as $setting) putenv($setting);
$uuid='10000000-0000-4000-8000-000000000001';$payment='10000000-0000-4000-8000-000000000002';
$new='10000000-0000-4000-8000-000000000003';
$make=static fn()=>new HistoricalFixtureDb($uuid,$payment);
$checks=0;
$check=static function(bool $ok,string $name)use(&$checks){if(!$ok)throw new RuntimeException($name);++$checks;};
$deny=static function(callable $run,string $label)use($check){try{$run();}catch(SifException){$check(true,$label);return;}throw new RuntimeException('Unexpected admission: '.$label);};
$db=$make();$history=H::read($db,$uuid,101,501);
$check($history['total']===3000&&$history['receipts']===[$payment=>3000],'closed historic receipt conserved');
// A separately invoiced receipt can use different fiscal details; old F1 is not allocated.
$current=['name'=>'Nou receptor','nif'=>'00000000T','address'=>'Adreça nova','cp'=>'17001','city'=>'Girona','province'=>'Girona','country'=>'ES','email'=>'new@example.invalid'];
$plan=(new P())->selectReceiptPlan($db,101,501,'next-order',2500,9000,3000,$current);
$check($plan['new_invoice_amount']==='25.00' && $plan['invoice_allocations']===[], 'planner permits a new recipient on a distinct fraction');
$atomic=file_get_contents(dirname(__DIR__).'/src/Repository/CommercialCourseInvoiceCoverageRepository.php');
$check(is_string($atomic) && !str_contains($atomic,'CourseInstallmentBillingContinuityGuard') && str_contains($atomic,'assertAllocationsMatch('),'atomic issuer retains current allocation guard without removed continuity class');
H::assertMigratedRedsys($db,$db->fixture['payments'][0]+['SOURCE_TYPE'=>null,'SOURCE_ID'=>null],101,501);
$check(true,'migrated Redsys exact bank claim without intent');
$db=$make();$db->fixture['payments'][0]['SOURCE_CHANNEL']='MIGRACIO';
$check(H::read($db,$uuid,101,501)['total']===3000,'legacy Catalan migration receipt channel');
H::assertMigratedRedsys($db,$db->fixture['payments'][0]+['SOURCE_TYPE'=>null,'SOURCE_ID'=>null],101,501);
$check(true,'legacy migration channel passes balance proof');
$db->fixture['receipt_claim']=[];
$deny(fn()=>H::read($db,$uuid,101,501),'legacy migration channel cannot waive missing bank claim');
$db=$make();
$opening=['opening_legacy_paid'=>'30.00','paid_before'=>'30.00','sif_confirmed_before'=>'0.00'];
$prior=$db->fixture['payments'][0]+['SOURCE_TYPE'=>null,'SOURCE_ID'=>null,'DATA_MOVIMENT'=>'2026-10-01 11:15:00'];
$check(H::provesFrozenOpening($db,101,501,3000,3000,3000,$opening,'2026-10-03 12:00:00',[$prior]),'reconciled initial historic opening counted once');
$db->fixture['payments'][0]['SOURCE_CHANNEL']='MIGRACIO';
$check(H::provesFrozenOpening($db,101,501,3000,3000,3000,$opening,'2026-10-03 12:00:00',[array_replace($prior,['SOURCE_CHANNEL'=>'MIGRACIO'])]),'legacy migration opening counted once');
$db->fixture['payments'][0]['SOURCE_CHANNEL']='MIGRATION';
$check(!H::provesFrozenOpening($db,101,501,3000,3000,3000,$opening,'2026-10-01 12:00:00',[$prior]),'same day not sufficient proof');
$check(!H::provesFrozenOpening($db,101,501,3000,3000,2999,$opening,'2026-10-03 12:00:00',[$prior]),'projection mismatch remains review');
$check(!H::provesFrozenOpening($db,101,501,3000,3000,3000,array_replace($opening,['sif_confirmed_before'=>'10.00']),'2026-10-03 12:00:00',[$prior]),'mixed opening remains review');
$check(!H::provesFrozenOpening($db,101,501,3000,3000,3000,$opening,'2026-10-03 12:00:00',[$prior,$prior]),'duplicate opening receipt is never counted');
$check(!H::provesFrozenOpening($db,101,501,3000,3000,3000,$opening,'2026-10-03 12:00:00',[]),'no opening proof remains review');
$db->fixture['receipt_claim']=[];
$deny(fn()=>H::provesFrozenOpening($db,101,501,3000,3000,3000,$opening,'2026-10-03 12:00:00',[$prior]),'unclaimed opening remains review');
$db=$make();
$db=$make();$db->fixture['invoice'][0]['BILLING_PROVINCIA']=null;
$db->fixture['invoice'][0]['BILLING_CP']='00000';
$db->fixture['invoice'][0]['BILLING_PAIS']='FR';
$hist=H::read($db,$uuid,101,501);
$check($hist['billing']['province']===null && $hist['total']===3000,'fully settled historical invoice does not need new-checkout billing normalization');
$plan=(new P())->selectReceiptPlan($db,101,501,'next-order',2500,9000,3000,$current);
$check($plan['new_invoice_amount']==='25.00' && $plan['invoice_allocations']===[],'historical address or country does not block distinct fraction');
$db=$make();$db->fixture['lines'][0]['TOTAL']='20.00';
$db->fixture['lines'][]=['ID'=>43,'SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>'123','TOTAL'=>'10.00'];
$db->fixture['lots'][0]['IMPORT']='20.00';
$db->fixture['lots'][]=array_replace($db->fixture['lots'][0],['UUID_MOVEMENT'=>'root-2','ID_FACTURA_LINIA'=>43,'IMPORT'=>'10.00']);
$check(H::read($db,$uuid,101,501)['total']===3000,'multiple historical lines for one exact enrollment');
$db=$make();
$db->fixture['allocation'][0]['IMPORT_ASSIGNAT']='10.00';
$db->fixture['allocation'][]=['ID'=>2,'UUID_FACTURA'=>$uuid,'IMPORT_ASSIGNAT'=>'20.00','TIPUS_ASSIGNACIO'=>'INSTALLMENT_PAYMENT'];
$split=H::read($db,$uuid,101,501);
$check($split['total']===3000 && $split['receipts']===[$payment=>3000],'one historic CHARGE split over two append-only allocations counted once');
H::assertMigratedRedsys($db,$db->fixture['payments'][0]+['SOURCE_TYPE'=>null,'SOURCE_ID'=>null],101,501);
$check(true,'split migrated receipt accepted by checkout balance guard');
$db->fixture['allocation'][1]['IMPORT_ASSIGNAT']='20.01';
$deny(fn()=>H::read($db,$uuid,101,501),'overallocated historic CHARGE');
$db->fixture['allocation'][1]['IMPORT_ASSIGNAT']='19.99';
$deny(fn()=>H::read($db,$uuid,101,501),'underallocated historic CHARGE');
$db->fixture['allocation'][1]['IMPORT_ASSIGNAT']='20.00';
$db->fixture['allocation'][1]['ID']=1;
$deny(fn()=>H::read($db,$uuid,101,501),'duplicate allocation identity');
$db->fixture['allocation'][1]['ID']=2;
$db->fixture['allocation'][1]['UUID_FACTURA']=$new;
$deny(fn()=>H::read($db,$uuid,101,501),'allocation to another invoice still requires review');
$db->fixture['allocation'][1]['UUID_FACTURA']=$uuid;
$db->fixture['allocation'][1]['TIPUS_ASSIGNACIO']='REFUND';
$deny(fn()=>H::read($db,$uuid,101,501),'negative/foreign allocation type not accepted');
$db=$make();$db->fixture['lines'][0]['TOTAL']='20.00';
$db->fixture['lines'][]=['ID'=>43,'SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>'123','TOTAL'=>'10.00'];
$db->fixture['lots'][0]['IMPORT']='20.00';
$db->fixture['lots'][]=array_replace($db->fixture['lots'][0],['UUID_MOVEMENT'=>'root-2','ID_FACTURA_LINIA'=>43,'IMPORT'=>'10.00']);

$db->fixture['lots'][0]['IMPORT']='21.00';$db->fixture['lots'][1]['IMPORT']='9.00';
$deny(fn()=>H::read($db,$uuid,101,501),'individual historical line overfunded despite correct aggregate');
$db->fixture['lots'][0]['IMPORT']='20.00';$db->fixture['lots'][1]['IMPORT']='10.00';$db->fixture['lots'][1]['UUID_MOVEMENT']='root-1';
$deny(fn()=>H::read($db,$uuid,101,501),'same lot twice');
$db->fixture['lots'][1]['UUID_MOVEMENT']='root-2';$db->fixture['lines'][1]['SOURCE_ID']='124';
$deny(fn()=>H::read($db,$uuid,101,501),'line belongs to another original invoice');
$db=$make();
$plan=(new R())->plan('90.00','30.00','25.00',[],501,'new-order','ON_RECEIPT',3000);
$check($plan['new_invoice_amount']==='25.00'&&$plan['invoice_allocations']===[]&&$plan['pending_payment_after']==='35.00','second installment');
$plan=(new R())->plan('90.00','55.00','35.00',[['uuid_factura'=>$new,'issue_order'=>1,'covered_amount'=>'25.00','allocated_before'=>'25.00']],501,'last-order','ON_RECEIPT',3000);
$check($plan['new_invoice_amount']==='35.00'&&$plan['pending_payment_after']==='0.00','third installment');
$deny(fn()=>(new R())->plan('90.00','30.00','25.00',[],501,'unreconciled'),'unmigrated money never accepted');
$deny(fn()=>(new R())->plan('90.00','30.00','25.00',[],501,'overstated','ON_RECEIPT',3100),'historic cap');
$deny(fn()=>(new R())->plan('90.00','30.00','61.00',[],501,'overcharge','ON_RECEIPT',3000),'overcharge');
foreach ([
 ['invoice','ESTAT_FACTURA','ISSUED'],['invoice','EMESA_ABANS_COBRAMENT',1],['invoice','ESTAT_COBRAMENT','PARTIALLY_PAID'],
 ['invoice','ESTAT_AEAT','PENDING'],['relations','IDPAG','999'],
 ['payments','SOURCE_CHANNEL','REDSYS'],['payments','SOURCE_CHANNEL','MIGRATED'],['payments','ESTAT','ERROR'],['allocation','IMPORT_ASSIGNAT','29.99'],
 ['lots','IMPORT','29.99'],['lots','ID_INSC_DESTI',999],['lots','ID_FACTURA_LINIA',99],['receipt_claim','UUID_PAYMENT',$new]
] as [$key,$field,$value]){
 $db=$make();$db->fixture[$key][0][$field]=$value;
 $deny(fn()=>H::read($db,$uuid,101,501),$key.'.'.$field);
}
$db=$make();array_shift($db->fixture['relations']);
$deny(fn()=>H::read($db,$uuid,101,501),'missing canonical enrollment origin without exact import evidence remains review');
foreach (['legacy_claim','lines','payments','lots','receipt_claim'] as $key){
 $db=$make();$db->fixture[$key]=[];
 $deny(fn()=>H::read($db,$uuid,101,501),'missing '.$key);
}
foreach (['regs','rectifications','intent'] as $key){
 $db=$make();$db->fixture[$key]=[['ID'=>1]];
 $deny(fn()=>H::read($db,$uuid,101,501),'unexpected '.$key);
}
// The only admitted alternative to a canonical ORIGIN is an exact,
 // already persisted, single direct lot and its original import keys.
$detached=static function(string $channel)use($make,$uuid,$payment):HistoricalFixtureDb{
    $db=$make();array_shift($db->fixture['relations']);$db->fixture['planner']=[];
    $db->fixture['detached']=[['UUID_FACTURA'=>$uuid]];
    $db->fixture['invoice'][0]['IDEMPOTENCY_KEY']='HISTORIC|LEGACY:ASSO:123';
    $db->fixture['legacy_claim'][0]['IDEMPOTENCY_KEY']='HISTORIC|LEGACY:ASSO:123';
    $db->fixture['payments'][0]['SOURCE_CHANNEL']=$channel;
    $db->fixture['payments'][0]['PAYLOAD_HASH']=str_repeat('b',64);
    $order=$db->fixture['payments'][0]['DS_ORDER'];
    if($channel==='MIGRACIO'){
        $db->fixture['payments'][0]['IDEMPOTENCY_KEY']='HISTORIC_TPV|DS_ORDER:'.$order;
        $db->fixture['lots'][0]['IDEMPOTENCY_KEY']='FUND|HISTORIC|PAY:'.$payment.'|LINE:42|INSC:101';
    }else{
        $db->fixture['payments'][0]['IDEMPOTENCY_KEY']='C51|HIST_BOOK|GESTIO:123|ORDER:'.$order;
        $db->fixture['lots'][0]['IDEMPOTENCY_KEY']='C51|HIST_BOOK_FUND|GESTIO:123|ORDER:'.$order;
    }
    return $db;
};
foreach(['MIGRACIO','MIGRATION'] as $channel){
    $db=$detached($channel);
    $check(H::read($db,$uuid,101,501)['total']===3000,'detached exact original import '.$channel);
    H::assertMigratedRedsys($db,$db->fixture['payments'][0]+['SOURCE_TYPE'=>null,'SOURCE_ID'=>null],101,501);
    $check(true,'detached exact receipt authoritative balance '.$channel);
    $check(array_keys(H::readDetachedForEnrollment($db,101,501))===[$uuid],'detached discovered '.$channel);
    $plan=(new P())->selectReceiptPlan($db,101,501,'next-order',2500,9000,3000,$current);
    $check($plan['new_invoice_amount']==='25.00' && $plan['invoice_allocations']===[], 'detached coverage counted once in checkout '.$channel);
    foreach([
        ['lots','IDEMPOTENCY_KEY','wrong'],['lots','ID_INSC_DESTI',999],
        ['payments','IDEMPOTENCY_KEY','wrong'],['payments','PAYLOAD_HASH','wrong'],
        ['payments','IDPAG','999'],['payments','SOURCE_CHANNEL','REDSYS'],
        ['invoice','IDEMPOTENCY_KEY','wrong'],['legacy_claim','IDEMPOTENCY_KEY','wrong'],
        ['receipt_claim','UUID_PAYMENT',$new],['unique_legacy','UUID_FACTURA',$new],
        ['unique_order','UUID_PAYMENT',$new],['relations','IDPAG','999'],
    ] as [$key,$field,$value]){
        $bad=$detached($channel);$bad->fixture[$key][0][$field]=$value;
        $deny(fn()=>H::read($bad,$uuid,101,501),'detached rejects '.$channel.' '.$key.'.'.$field);
    }
    $db=$detached($channel);$db->fixture['receipt_claim']=[];
    $deny(fn()=>H::read($db,$uuid,101,501),'detached missing bank claim '.$channel);
    $db=$detached($channel);$db->fixture['unique_order'][]=['UUID_PAYMENT'=>$new];
    $deny(fn()=>H::read($db,$uuid,101,501),'detached duplicate DS_ORDER '.$channel);
    $db=$detached($channel);$db->fixture['unique_legacy'][]=['UUID_FACTURA'=>$new];
    $deny(fn()=>H::read($db,$uuid,101,501),'detached duplicate legacy relation '.$channel);
    $db=$detached($channel);$db->fixture['relations'][]=['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'999','RELATION_TYPE'=>'ORIGIN','IDPAG'=>'501'];
    $deny(fn()=>H::read($db,$uuid,101,501),'detached contradictory origin '.$channel);
    $db=$detached($channel);$db->fixture['detached'][]=['UUID_FACTURA'=>$uuid];
    $deny(fn()=>H::readDetachedForEnrollment($db,101,501),'detached duplicate lot discovery '.$channel);
    $db=$detached($channel);$db->fixture['allocation'][0]['IMPORT_ASSIGNAT']='10.00';
    $db->fixture['allocation'][]=['ID'=>2,'UUID_FACTURA'=>$uuid,'IMPORT_ASSIGNAT'=>'20.00','TIPUS_ASSIGNACIO'=>'INSTALLMENT_PAYMENT'];
    $deny(fn()=>H::read($db,$uuid,101,501),'detached multi allocation not proven '.$channel);
}
$db=$detached('MIGRACIO');$db->fixture['planner']=[['UUID_FACTURA'=>$uuid,'ESTAT_FACTURA'=>'HISTORICAL']];
$deny(fn()=>(new P())->selectReceiptPlan($db,101,501,'duplicate-order',2500,9000,3000,$current),'detached discovery cannot double prior invoice');
$check(str_contains($atomic,'HistoricalClosedCourseCoverage::readDetachedForEnrollment') && str_contains($atomic,'isset($covered[$uuid]) || isset($seenActual[$uuid])'),'atomic issuer also proves detached coverage and prevents duplicate');
$claimCandidate=static function()use($detached):HistoricalFixtureDb {
    $db=$detached('MIGRACIO');
    array_unshift($db->fixture['relations'],['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'101','RELATION_TYPE'=>'ORIGIN','IDPAG'=>'501']);
    $db->fixture['payments'][0]['DATA_MOVIMENT']='2022-01-01 00:00:00';
    $db->fixture['receipt_claim']=[];
    return $db;
};
$db=$claimCandidate();$historyDb=new HistoricalSourceFixtureDb();
$preview=H::previewMissingRedsysClaim($db,$historyDb,$uuid,101,501);
$check($preview['legacy_id']===123 && $preview['amount_cents']===3000 && $preview['uuid_payment']===$payment && strlen($preview['sha256'])===64,'exact missing claim preview, no new receipt');
$check(H::previewMissingRedsysClaim($db,$historyDb,$uuid,101,501)===$preview,'stable evidence approval digest');
$traceStage=null;$traceFacts=[];
$trace=static function(string $stage,array $facts=[])use(&$traceStage,&$traceFacts):void{$traceStage=$stage;$traceFacts=$facts;};
$check(H::previewMissingRedsysClaim($db,$historyDb,$uuid,101,501,$trace)===$preview && $traceStage==='REPAIR_PROOF_VERIFIED','private trace does not change approval digest');
$micro=$claimCandidate();$micro->fixture['payments'][0]['DATA_MOVIMENT']='2022-01-01 11:15:00.123456';
$check(H::previewMissingRedsysClaim($micro,$historyDb,$uuid,101,501,$trace)===$preview,'valid fractional-second receipt datetime');
foreach(['2022-01-01 24:00:00','2022-01-01 00:60:00','2022-01-01 00:00:60','2022-02-30 00:00:00','2022-01-01 00:00:00.1234567','2022-01-01 00:00:00x1'] as $date){
    $bad=$claimCandidate();$bad->fixture['payments'][0]['DATA_MOVIMENT']=$date;
    $deny(fn()=>H::previewMissingRedsysClaim($bad,$historyDb,$uuid,101,501,$trace),'invalid receipt datetime rejected');
    $check($traceStage==='GESTIO_DATE_MATCH' && $traceFacts===['source_date_valid'=>true,'payment_date_valid'=>false],'private date failure facts contain only booleans');
}
$bad=$claimCandidate();$bad->fixture['lots'][0]['IDEMPOTENCY_KEY']='wrong';
$deny(fn()=>H::previewMissingRedsysClaim($bad,$historyDb,$uuid,101,501,$trace),'mismatching import key remains blocked');
$check($traceStage==='IMPORT_EXACT_KEYS' && $traceFacts['old_channel']===true && $traceFacts['old_receipt_key_exact']===true && $traceFacts['old_lot_key_exact']===false && count(array_filter($traceFacts,'is_bool'))===count($traceFacts),'exact import diagnostic without original keys');
foreach([
    'FUND|PAYMENT:'.$payment.'|INV:'.$uuid.'|INSC:101',
    'FUND|CURS|ORDER:000000000123|INSC:101',
    'FUND|INSTALLMENT|PAYMENT:'.$payment.'|INSC:101'
] as $lotKey) {
    $candidate=$claimCandidate();$candidate->fixture['lots'][0]['IDEMPOTENCY_KEY']=$lotKey;
    $canonical=H::previewMissingRedsysClaim($candidate,$historyDb,$uuid,101,501);
    $check($canonical['amount_cents']===3000 && $canonical['sha256']!==$preview['sha256'],'exact central writer key accepted only on canonical repair, new bound proof');
    $candidate->fixture['receipt_claim']=[['UUID_PAYMENT'=>$payment]];
    $check(H::read($candidate,$uuid,101,501)['total']===3000,'ordinary claimed canonical history reads original lot');
    array_shift($candidate->fixture['relations']);
    $deny(fn()=>H::read($candidate,$uuid,101,501),'central key does not qualify detached history');
}
foreach([
    'FUND|PAYMENT:'.$payment.'|INV:'.$new.'|INSC:101',
    'FUND|CURS|ORDER:000000000124|INSC:101',
    'FUND|INSTALLMENT|PAYMENT:'.$payment.'|INSC:999',
    'FUND|HISTORIC|PAY:'.$payment.'|LINE:43|INSC:101'
] as $lotKey) {
    $candidate=$claimCandidate();$candidate->fixture['lots'][0]['IDEMPOTENCY_KEY']=$lotKey;
    $deny(fn()=>H::previewMissingRedsysClaim($candidate,$historyDb,$uuid,101,501),'contradictory lot key still denied');
}
foreach(['other_root','duplicate_root','reversal'] as $problem) {
    $candidate=$claimCandidate();
    $lot=$candidate->fixture['lots'][0]+['UUID_PAYMENT'=>$payment];
    if($problem==='other_root')$candidate->fixture['canonical_roots']=[array_replace($lot,['UUID_PAYMENT'=>$new])];
    if($problem==='duplicate_root')$candidate->fixture['canonical_roots']=[$lot,array_replace($lot,['UUID_MOVEMENT'=>'root-2'])];
    if($problem==='reversal')$candidate->fixture['lot_reversals']=[['UUID_MOVEMENT'=>'root-3']];
    $deny(fn()=>H::previewMissingRedsysClaim($candidate,$historyDb,$uuid,101,501),'canonical root proof rejects '.$problem);
}
$candidate=$claimCandidate();$candidate->fixture['lots'][0]['UUID_MOVEMENT']='root-replaced';
$changed=H::previewMissingRedsysClaim($candidate,$historyDb,$uuid,101,501);
$check($changed['sha256']!==$preview['sha256'],'manifest binds physical lot identity');
$candidate=$claimCandidate();$candidate->fixture['lots'][0]['IDEMPOTENCY_KEY']='FUND|PAYMENT:'.$payment.'|INV:'.$uuid.'|INSC:101';
$candidate->fixture['payments'][0]['IDEMPOTENCY_KEY']='wrong';
$deny(fn()=>H::previewMissingRedsysClaim($candidate,$historyDb,$uuid,101,501),'central lot does not replace exact historical receipt key');
$candidate=$claimCandidate();
$candidate->fixture['payments'][0]['SOURCE_CHANNEL']='MIGRATION';
$candidate->fixture['payments'][0]['IDEMPOTENCY_KEY']='C51|HIST_BOOK|GESTIO:123|ORDER:000000000123';
$candidate->fixture['lots'][0]['IDEMPOTENCY_KEY']='FUND|PAYMENT:'.$payment.'|INV:'.$uuid.'|INSC:101';
$check(H::previewMissingRedsysClaim($candidate,$historyDb,$uuid,101,501)['amount_cents']===3000,'central writer lot does not require C51 to use detached key with canonical origin');
// Original DEV lot shape, with synthetic UUIDs/amount for the isolated fixture.
$candidate=$claimCandidate();
$candidate->fixture['lots'][0]['IDEMPOTENCY_KEY']='HIST_FUND_ROOT|'.$payment;
$historic=H::previewMissingRedsysClaim($candidate,$historyDb,$uuid,101,501,$trace);
$check($historic['amount_cents']===3000 && $historic['sha256']!==$preview['sha256'] && $traceStage==='REPAIR_PROOF_VERIFIED','exact observed historic root passes canonical repair preview');
$check(H::previewMissingRedsysClaim($candidate,$historyDb,$uuid,101,501)===$historic,'historic root proof stable');
$deny(fn()=>H::read($candidate,$uuid,101,501),'historic root alone does not permit live checkout without claim');
$candidate->fixture['receipt_claim']=[['UUID_PAYMENT'=>$payment]];
$check(H::read($candidate,$uuid,101,501)['total']===3000,'canonical historic root reads existing claimed receipt');
array_shift($candidate->fixture['relations']);
$deny(fn()=>H::read($candidate,$uuid,101,501),'historic root does not encode detached attribution');
foreach(['HIST_FUND_ROOT|'.$new,'HIST_FUND_ROOT|'.$payment.'|EXTRA','HIST_FUND_ROOT|','hist_fund_root|'.$payment] as $wrong) {
    $candidate=$claimCandidate();$candidate->fixture['lots'][0]['IDEMPOTENCY_KEY']=$wrong;
    $deny(fn()=>H::previewMissingRedsysClaim($candidate,$historyDb,$uuid,101,501,$trace),'unknown/mismatched root remains blocked');
    $check($traceStage==='IMPORT_EXACT_KEYS' && $traceFacts['canonical_historic_root_lot_exact']===false,'root rejection diagnostic boolean');
}
$candidate=$claimCandidate();$candidate->fixture['lots'][0]['IDEMPOTENCY_KEY']='HIST_FUND_ROOT|'.$payment;
$candidate->fixture['payments'][0]['SOURCE_CHANNEL']='MIGRATION';
$candidate->fixture['payments'][0]['IDEMPOTENCY_KEY']='C51|HIST_BOOK|GESTIO:123|ORDER:000000000123';
$deny(fn()=>H::previewMissingRedsysClaim($candidate,$historyDb,$uuid,101,501),'observed MIGRACIO root does not qualify C51 import');
$candidate=$claimCandidate();$candidate->fixture['lots'][0]['IDEMPOTENCY_KEY']='HIST_FUND_ROOT|'.$payment;
$candidate->fixture['payments'][0]['IDEMPOTENCY_KEY']='wrong';
$deny(fn()=>H::previewMissingRedsysClaim($candidate,$historyDb,$uuid,101,501),'historic root is not substitute for receipt identity');
foreach(['other_member','other_line','duplicate_root','reversal','other_root_payment','missing_gestio'] as $problem) {
    $candidate=$claimCandidate();$candidate->fixture['lots'][0]['IDEMPOTENCY_KEY']='HIST_FUND_ROOT|'.$payment;
    $source=new HistoricalSourceFixtureDb();
    $lot=$candidate->fixture['lots'][0]+['UUID_PAYMENT'=>$payment];
    if($problem==='other_member')$candidate->fixture['lots'][0]['ID_INSC_DESTI']=102;
    if($problem==='other_line')$candidate->fixture['lots'][0]['ID_FACTURA_LINIA']=43;
    if($problem==='duplicate_root')$candidate->fixture['canonical_roots']=[$lot,array_replace($lot,['UUID_MOVEMENT'=>'root-2'])];
    if($problem==='reversal')$candidate->fixture['lot_reversals']=[['UUID_MOVEMENT'=>'root-3']];
    if($problem==='other_root_payment')$candidate->fixture['canonical_roots']=[array_replace($lot,['UUID_PAYMENT'=>$new])];
    if($problem==='missing_gestio')$source->source=[];
    $deny(fn()=>H::previewMissingRedsysClaim($candidate,$source,$uuid,101,501),'historic root refuses '.$problem);
}




$deny(fn()=>H::read($db,$uuid,101,501),'live reader never accepts the preview as a claim');
$db->fixture['receipt_claim']=[['UUID_PAYMENT'=>$payment]];
$check(H::previewMissingRedsysClaim($db,$historyDb,$uuid,101,501)===null,'already claimed no repair');
foreach(['amount'=>'29.99','ds_order'=>'124','movement_date'=>'2022-01-02 00:00:00','legacy_id'=>'124'] as $field=>$bad){
    $db=$claimCandidate();$hist=new HistoricalSourceFixtureDb();$hist->source[0][$field]=$bad;
    $deny(fn()=>H::previewMissingRedsysClaim($db,$hist,$uuid,101,501),'GESTIO mismatch '.$field);
}
foreach(['normalized_orders','normalized_claims','notifications','callback_evidence','intent','unique_legacy'] as $field){
    $db=$claimCandidate();$db->fixture[$field][]=['UUID_PAYMENT'=>$new,'UUID_FACTURA'=>$new,'DS_ORDER'=>'000123'];
    $deny(fn()=>H::previewMissingRedsysClaim($db,new HistoricalSourceFixtureDb(),$uuid,101,501),'conflicting actual evidence '.$field);
}
$db=$claimCandidate();$hist=new HistoricalSourceFixtureDb();$hist->source=[];
$deny(fn()=>H::previewMissingRedsysClaim($db,$hist,$uuid,101,501),'original missing');
$hist=new HistoricalSourceFixtureDb();$hist->source[]=$hist->source[0];
$deny(fn()=>H::previewMissingRedsysClaim($db,$hist,$uuid,101,501),'original duplicate');
$hist=new HistoricalSourceFixtureDb();$hist->database='gestio';
$deny(fn()=>H::previewMissingRedsysClaim($db,$hist,$uuid,101,501),'historical repair refuses non-DEV source');
$db=$detached('MIGRACIO');$db->fixture['receipt_claim']=[];
$deny(fn()=>H::previewMissingRedsysClaim($db,new HistoricalSourceFixtureDb(),$uuid,101,501),'repair requires canonical origin');
$script=file_get_contents(dirname(__DIR__).'/scripts/repair-historical-course-receipt-claim-dev.php');
$check(is_string($script) && str_contains($script,'claimVerifiedExternalReceipts') && !str_contains($script,'->registerPayment(') && str_contains($script,'PREVIEW_CHANGED_UNDER_LOCK'),'repair is an index-only explicit maintenance owner');
$db=$make();$db->database='factures';
$deny(fn()=>H::read($db,$uuid,101,501),'wrong schema');
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=0');
$deny(fn()=>H::read($make(),$uuid,101,501),'unqualified mode');
$deny(fn()=>H::previewMissingRedsysClaim($claimCandidate(),$historyDb,$uuid,101,501,$trace),'private preview retains unqualified mode refusal');
$check($traceStage==='RUNTIME_FENCE' && $traceFacts['projection_fence_requested']===false && $traceFacts['transitional_fiscal_pause']===true,'runtime fence diagnosis exposes only qualification booleans');
putenv('SIF_ENV=production');
$deny(fn()=>H::read($make(),$uuid,101,501),'production excluded');
echo "PASS $checks historical CURS assertions (fixture only, no MySQL or Redsys)\n";

