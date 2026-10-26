<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/src/Service/LateDiscountCommercialPayerEvidenceReader.php';
require dirname(__DIR__, 2) . '/src/Exception/SifException.php';
require dirname(__DIR__, 2) . '/src/Service/SharedDeclaredPayerIdentityPolicy.php';
require dirname(__DIR__, 2) . '/src/Service/SharedReceiptCheckoutPayerResolver.php';

use Prisma\Sif\Service\LateDiscountCommercialPayerEvidenceReader;

final class Uc090PayerDb extends PDO
{
    public array $data = [];
    public bool $active = true;
    public bool $failPrepare = false;
    public bool $failExecute = false;
    public array $queries = [];
    public array $executed = [];
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        return $this->failPrepare ? false : new Uc090PayerStmt($this, $query);
    }
}
final class Uc090PayerStmt extends PDOStatement
{
    private string $kind;
    public function __construct(private Uc090PayerDb $db, private string $sql)
    {
        $this->kind = match (true) {
            str_contains($sql, 'FROM payment_transaction') => 'payment',
            str_contains($sql, 'FROM commercial_operation WHERE') => 'operation',
            str_contains($sql, 'FROM commercial_operation_party') => 'parties',
            str_contains($sql, 'FROM payment_link') => 'links',
            str_contains($sql, 'FROM redsys_payment_intent') => 'intent',
            str_contains($sql, 'FROM enrollment_fund_movement') => 'funds',
            default => throw new RuntimeException('Unexpected SQL'),
        };
    }
    public function execute(?array $params = null): bool
    {
        $this->db->executed[] = ['sql'=>$this->sql, 'params'=>$params];
        return $params !== null && !$this->db->failExecute;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->db->data[$this->kind] ?? [];
    }
}
$payment = 'aaaaaaaa-1111-4222-8333-123456789012';
$operation = 'bbbbbbbb-1111-4222-8333-123456789012';
$intent = 'cccccccc-1111-4222-8333-123456789012';
$snapshot = ['operation'=>['uuid'=>$operation], 'payment'=>['idpag'=>441, 'amount'=>'20.00']];
$base = [
    'payment' => [['UUID_PAYMENT'=>$payment, 'TIPUS_MOVIMENT'=>'CHARGE', 'ESTAT'=>'CONFIRMED', 'IMPORT'=>'20.00', 'IDPAG'=>441, 'DS_ORDER'=>'202610251234']],
    'operation' => [['UUID_OPERATION'=>$operation, 'UUID_PAYMENT'=>$payment, 'UUID_INTENT'=>$intent, 'SOURCE_TYPE'=>'GRUP_INVOICE', 'SOURCE_ID'=>'441', 'CURRENCY'=>'EUR']],
    'parties' => [['PARTY_KEY'=>'COMPANY:ABC']],
    'links' => [['PAYER_PARTY_KEY'=>'COMPANY:ABC']],
    'intent' => [['UUID_INTENT'=>$intent, 'DS_ORDER'=>'202610251234', 'IDPAG'=>441, 'SOURCE_TYPE'=>'GRUP',
        'EXPECTED_AMOUNT'=>'20.00', 'CURRENCY'=>'EUR', 'SNAPSHOT_JSON'=>json_encode($snapshot, JSON_THROW_ON_ERROR)]],
];
$db = new Uc090PayerDb(); $db->data=$base;
$reader = new LateDiscountCommercialPayerEvidenceReader();
$n=0;
$ok = static function(bool $value, string $label) use (&$n): void {
    if (!$value) throw new RuntimeException('FAIL: '.$label);
    ++$n;
};
$deny = static function(callable $action, string $label) use ($ok): void {
    try { $action(); }
    catch (DomainException|InvalidArgumentException|LogicException|RuntimeException) {
        $ok(true, $label); return;
    }
    $ok(false, $label);
};
$a=$reader->inspect($db,$payment,$operation);
$ok($a['status']==='DECLARED_PAYER_FOUND_BANK_IDENTITY_UNVERIFIED','commercial payer is declared only');
$ok($a['declared_payer_party_key']==='COMPANY:ABC','commercial payer present');
$ok($a['payer_party_key']===null,'bank payer never inferred');
$ok($a['bank_payer_verified']===false,'bank not verified');
$ok($a['available_surplus_cents']===null,'no candidate balance');
$ok($a['reconciliation_complete']===false,'no money reconciliation');
$ok($a['financial_effect_authorized']===false,'not authorized');
$ok($a['commercial_payer_count']===1 && $a['payment_link_count']===1,'counts');
$ok(strlen($a['snapshot_fingerprint'])===64,'hash');
$ok($a['snapshot_fingerprint']===$reader->inspect($db,$payment,$operation)['snapshot_fingerprint'],'stable fingerprint');
$ok(count(array_filter($db->queries,static fn($s)=>str_contains($s,'FOR UPDATE')))===10,'all five queries locked twice');
$intentQueries=array_values(array_filter($db->executed,static fn($q)=>str_contains($q['sql'],'FROM redsys_payment_intent')));
$ok(count($intentQueries)===2 && $intentQueries[0]['params']===['202610251234']
    && str_contains($intentQueries[0]['sql'],'WHERE DS_ORDER = ?'),'intent selected by confirmed receipt, never primary UUID_INTENT');
$ok($a['payment_operation_link_source']==='FROZEN_RECEIPT_INTENT','immutable receipt proves operation link');
$ok($a['uuid_intent']===$intent,'resolved exact receipt intent');
$ok($a['operational_payer']===null && $a['operational_payer_source']===null,'old commercial-only evidence gains no ownership proof');
$db->data=$base;$db->data['operation'][0]['UUID_PAYMENT']=null;
$ok($reader->inspect($db,$payment,$operation)['status']==='DECLARED_PAYER_FOUND_BANK_IDENTITY_UNVERIFIED','receipt binding works before primary pointer is populated');
$db->data=$base;$db->data['operation'][0]['UUID_PAYMENT']='dddddddd-1111-4222-8333-123456789012';
$db->data['operation'][0]['UUID_INTENT']='eeeeeeee-1111-4222-8333-123456789012';
$second=$reader->inspect($db,$payment,$operation);
$ok($second['status']==='DECLARED_PAYER_FOUND_BANK_IDENTITY_UNVERIFIED','second fraction binds despite different primary payment and intent');
$ok($second['snapshot_fingerprint']===$a['snapshot_fingerprint'],'changing primary pointers cannot rewrite old receipt evidence');
$db->data=$base;$db->data['parties']=[];
$ok($reader->inspect($db,$payment,$operation)['status']==='COMMERCIAL_PAYER_REVIEW','missing PAYER role');
$db->data=$base;$db->data['parties'][]=['PARTY_KEY'=>'INDIVIDUAL:XYZ'];
$ok($reader->inspect($db,$payment,$operation)['status']==='COMMERCIAL_PAYER_REVIEW','multiple PAYER role');
$db->data=$base;$db->data['parties'][]=['PARTY_KEY'=>'COMPANY:ABC'];
$deny(fn()=> $reader->inspect($db,$payment,$operation),'duplicate PAYER key');
$db->data=$base;$db->data['links']=[];
$ok($reader->inspect($db,$payment,$operation)['status']==='PAYER_LINK_PROVENANCE_REVIEW','missing link');
$db->data=$base;$db->data['links'][0]['PAYER_PARTY_KEY']='INDIVIDUAL:XYZ';
$ok($reader->inspect($db,$payment,$operation)['status']==='PAYER_LINK_PROVENANCE_REVIEW','link mismatch');
$db->data=$base;$db->data['links'][]=['PAYER_PARTY_KEY'=>null];
$ok($reader->inspect($db,$payment,$operation)['status']==='PAYER_LINK_PROVENANCE_REVIEW','unbound link');
$db->data=$base;$db->data['intent'][0]['IDPAG']=442;
$ok($reader->inspect($db,$payment,$operation)['status']==='INTENT_BINDING_REVIEW','intent IDPAG changed');
$db->data=$base;$db->data['intent'][0]['DS_ORDER']='OTHER';
$ok($reader->inspect($db,$payment,$operation)['status']==='INTENT_BINDING_REVIEW','intent DS_ORDER changed');
$db->data=$base;$db->data['intent']=[];
$ok($reader->inspect($db,$payment,$operation)['status']==='INTENT_BINDING_REVIEW','missing intent');
$db->data=$base;$db->data['operation'][0]['UUID_INTENT']=null;
$ok($reader->inspect($db,$payment,$operation)['status']==='DECLARED_PAYER_FOUND_BANK_IDENTITY_UNVERIFIED','online charge still loads exact DS_ORDER when primary intent absent');
$db->data=$base;$db->data['payment'][0]['DS_ORDER']=null;
$db->data['intent']=[];
$manual=$reader->inspect($db,$payment,$operation);
$ok($manual['status']==='DECLARED_PAYER_FOUND_BANK_IDENTITY_UNVERIFIED'
    && $manual['payment_operation_link_source']==='PRIMARY_PAYMENT_POINTER','manual primary charge keeps narrow commercial link despite old online intent pointer');
$db->data['operation'][0]['UUID_PAYMENT']='dddddddd-1111-4222-8333-123456789012';
$ok($reader->inspect($db,$payment,$operation)['status']==='PAYMENT_OPERATION_LINK_REVIEW','unbound manual fraction is not inferred from IDPAG or fiscal recipient');
$db->data=$base;$db->data['payment'][0]['ESTAT']='PENDING';
$deny(fn()=> $reader->inspect($db,$payment,$operation),'pending charge rejected');
$db->data=$base;$db->data['payment'][0]['TIPUS_MOVIMENT']='REFUND';
$deny(fn()=> $reader->inspect($db,$payment,$operation),'refund is not charge');
$db->data=$base;$db->data['operation'][0]['CURRENCY']='USD';
$deny(fn()=> $reader->inspect($db,$payment,$operation),'invalid operation currency');
$db->data=$base;$db->data['links']=array_fill(0,51,$base['links'][0]);
$deny(fn()=> $reader->inspect($db,$payment,$operation),'bounded links');
$db->data=$base;$db->data['payment']=[];
$deny(fn()=> $reader->inspect($db,$payment,$operation),'missing payment');
$db->data=$base;$db->failPrepare=true;
$deny(fn()=> $reader->inspect($db,$payment,$operation),'PDO prepare false');
$db->failPrepare=false;$db->failExecute=true;
$deny(fn()=> $reader->inspect($db,$payment,$operation),'PDO execute false');
$db->failExecute=false;$db->active=false;
$deny(fn()=> $reader->inspect($db,$payment,$operation),'transaction required');
$db->active=true;
$deny(fn()=> $reader->inspect($db,'not-uuid',$operation),'payment UUID invalid');
$deny(fn()=> $reader->inspect($db,$payment,'not-uuid'),'operation UUID invalid');

// A different receipt or frozen amount cannot borrow the primary operation link.
$changedSnapshot=static function(array $changes) use ($snapshot): string {
    return json_encode(array_replace_recursive($snapshot,$changes),JSON_THROW_ON_ERROR);
};
$db->data=$base;
$db->data['intent'][0]['SNAPSHOT_JSON']=$changedSnapshot(['operation'=>['uuid'=>'ffffffff-1111-4222-8333-123456789012']]);
$foreign=$reader->inspect($db,$payment,$operation);
$ok($foreign['status']==='PAYMENT_OPERATION_LINK_REVIEW' && $foreign['declared_payer_party_key']===null,
    'receipt for a different operation cannot use primary pointer as fallback');
$db->data=$base;$db->data['intent'][0]['EXPECTED_AMOUNT']='21.00';
$ok($reader->inspect($db,$payment,$operation)['status']==='INTENT_BINDING_REVIEW','expected receipt amount differs');
$db->data=$base;$db->data['intent'][0]['SNAPSHOT_JSON']=$changedSnapshot(['payment'=>['amount'=>'21.00']]);
$ok($reader->inspect($db,$payment,$operation)['status']==='INTENT_BINDING_REVIEW','frozen payment amount differs');
$db->data=$base;$db->data['intent'][0]['SNAPSHOT_JSON']=$changedSnapshot(['payment'=>['idpag'=>442]]);
$ok($reader->inspect($db,$payment,$operation)['status']==='INTENT_BINDING_REVIEW','frozen payment IDPAG differs');
$db->data=$base;$db->data['intent'][0]['CURRENCY']='USD';
$ok($reader->inspect($db,$payment,$operation)['status']==='INTENT_BINDING_REVIEW','receipt currency differs');
$db->data=$base;$db->data['payment'][0]['IMPORT']=20.00;
$deny(fn()=> $reader->inspect($db,$payment,$operation),'float charge amount rejected');
$db->data=$base;$db->data['payment'][0]['IMPORT']='0.00';
$deny(fn()=> $reader->inspect($db,$payment,$operation),'zero charge amount rejected');
$db->data=$base;$db->data['intent'][0]['SNAPSHOT_JSON']='invalid-json';
$deny(fn()=> $reader->inspect($db,$payment,$operation),'broken frozen snapshot rejected');
$db->data=$base;$db->data['intent'][]=$base['intent'][0];
$deny(fn()=> $reader->inspect($db,$payment,$operation),'two intents for the same exact receipt rejected');
$db->data=$base;$db->data['payment'][0]['DS_ORDER']='invalid receipt';
$deny(fn()=> $reader->inspect($db,$payment,$operation),'malformed receipt reference rejected');

// Real canonical PACK/GRUP resolver, immutable PAY proof and stored fund lots.
// The expected hashes below are fixed fixtures, not outputs of the reader.
$sharedSnapshot=$snapshot+[
    'declared_payer'=>['source'=>'PAY_CHECKOUT_DECLARED','name'=>'Recorded Payer','document'=>'12345678Z'],
    'confirmed_billing'=>['name'=>'Fiscal Recipient'],
    'billing_confirmed_at'=>'2026-10-24T09:00:00Z',
    'confirmed_group_scope'=>['idpag'=>441,'amount'=>'20.00','inscription_ids'=>[77,88]],
    'items'=>[['inscription'=>['ID'=>77]],['inscription'=>['ID'=>88]]],
];
$payerRef='DOC-SHA256:1c9f96328944627a83b96f2f7d98c97f32664101ff98a1c2efb65e75a3417300';
$evidenceRef='PAY_CHECKOUT_DECLARED|SHA256:1c88a33963d1fd0ac32aa8fe269808aeb489c01d22d4818a945394d3e87e5217';
$shared=$base;
$shared['intent'][0]['SNAPSHOT_JSON']=json_encode($sharedSnapshot,JSON_THROW_ON_ERROR);
$lot=['UUID_MOVEMENT'=>'11111111-1111-4222-8333-123456789012','UUID_PAYMENT'=>$payment,
    'IMPORT'=>'12.00','CURRENCY'=>'EUR','ID_INSC_DESTI'=>77,'UUID_OPERATION'=>$operation,
    'CORRELATION_ID'=>'REDSYS|202610251234','SOURCE_TYPE'=>'GRUP','PAYER_TYPE'=>'PERSON',
    'PAYER_REF'=>$payerRef,'FUND_OWNER_TYPE'=>'PERSON','FUND_OWNER_REF'=>$payerRef,
    'OWNERSHIP_BASIS'=>'DIRECT','EVIDENCE_REF'=>$evidenceRef];
$shared['funds']=[$lot,array_replace($lot,['UUID_MOVEMENT'=>'22222222-1111-4222-8333-123456789012',
    'ID_INSC_DESTI'=>88,'IMPORT'=>'8.00'])];
$db->data=$shared;$db->queries=[];
$readShared=$reader->inspect($db,$payment,$operation);
$ok($readShared['operational_payer']===['type'=>'PERSON','ref'=>$payerRef],
    'canonical shared resolver reads the frozen PAY payer, not the fiscal recipient');
$ok($readShared['operational_payer_source']==='PAY_CHECKOUT_DECLARED'
    && $readShared['bank_payer_verified']===false && $readShared['financial_effect_authorized']===false,
    'verified snapshot integrity is not bank identity or payout authorization');
$ok(count($db->queries)===6 && count(array_filter($db->queries,static fn($s)=>str_contains($s,'FOR UPDATE')))===6,
    'ownership and all other reads are in the caller locked transaction');
$db->data=$shared;$db->data['operation'][0]['UUID_PAYMENT']='dddddddd-1111-4222-8333-123456789012';
$db->data['operation'][0]['UUID_INTENT']='eeeeeeee-1111-4222-8333-123456789012';
$ok($reader->inspect($db,$payment,$operation)['operational_payer']===$readShared['operational_payer'],
    'shared second fraction retains exact original payer despite primary pointer changes');
foreach ([
    'PAYER_REF'=>'DOC-SHA256:other',
    'FUND_OWNER_REF'=>'DOC-SHA256:other',
    'OWNERSHIP_BASIS'=>'ASSIGNMENT',
    'CORRELATION_ID'=>'REDSYS|different',
    'EVIDENCE_REF'=>'PAY_CHECKOUT_DECLARED|SHA256:changed',
    'SOURCE_TYPE'=>'PACK',
    'UUID_OPERATION'=>'ffffffff-1111-4222-8333-123456789012',
] as $key=>$bad) {
    $db->data=$shared;$db->data['funds'][1][$key]=$bad;
    $deny(fn()=> $reader->inspect($db,$payment,$operation),'shared frozen provenance mismatch '.$key);
}
$db->data=$shared;$db->data['funds']=[];
$deny(fn()=> $reader->inspect($db,$payment,$operation),'missing shared ownership lots not invented');
$db->data=$shared;$db->data['funds'][1]['IMPORT']='7.00';
$deny(fn()=> $reader->inspect($db,$payment,$operation),'missing one euro of original attribution rejected');
$db->data=$shared;$db->data['funds'][1]['IMPORT']='9.00';
$deny(fn()=> $reader->inspect($db,$payment,$operation),'ownership lots cannot exceed original receipt');
$db->data=$shared;$db->data['funds'][1]['UUID_MOVEMENT']=$db->data['funds'][0]['UUID_MOVEMENT'];
$deny(fn()=> $reader->inspect($db,$payment,$operation),'duplicated joined lot rejected');
$db->data=$shared;$db->data['funds'][1]['UUID_PAYMENT']='dddddddd-1111-4222-8333-123456789012';
$deny(fn()=> $reader->inspect($db,$payment,$operation),'foreign payment lot rejected');
$db->data=$shared;$db->data['funds'][1]['ID_INSC_DESTI']=99;
$deny(fn()=> $reader->inspect($db,$payment,$operation),'foreign enrollment lot rejected by canonical resolver');
$db->data=$shared;$db->data['funds'][1]['CURRENCY']='USD';
$deny(fn()=> $reader->inspect($db,$payment,$operation),'foreign lot currency rejected');
$db->data=$base;
$db->data['intent'][0]['SNAPSHOT_JSON']=$changedSnapshot(['declared_payer'=>$sharedSnapshot['declared_payer']]);
$db->data['funds']=$shared['funds'];
$deny(fn()=> $reader->inspect($db,$payment,$operation),'partial checkout proof never falls back to commercial primary pointer');
$db->data=$shared;$db->data['funds']=array_fill(0,2001,$lot);
$deny(fn()=> $reader->inspect($db,$payment,$operation),'bounded shared fund lineage');
$packSnapshot=$sharedSnapshot;
unset($packSnapshot['confirmed_group_scope']);
$packSnapshot['confirmed_pack_scope']=['idpag'=>441,'amount'=>'20.00','inscription_ids'=>[77,88],'pack_id'=>7];
$packSnapshot['pack']=['ID_PACK'=>7];
$db->data=$shared;$db->data['intent'][0]['SOURCE_TYPE']='PACK';
$db->data['intent'][0]['SNAPSHOT_JSON']=json_encode($packSnapshot,JSON_THROW_ON_ERROR);
foreach($db->data['funds'] as &$row){$row['SOURCE_TYPE']='PACK';}unset($row);
$ok($reader->inspect($db,$payment,$operation)['operational_payer']===['type'=>'PERSON','ref'=>$payerRef],
    'PACK uses its canonical frozen scope through the same owner resolver');
$packSnapshot['confirmed_pack_scope']['pack_id']=8;
$db->data['intent'][0]['SNAPSHOT_JSON']=json_encode($packSnapshot,JSON_THROW_ON_ERROR);
$deny(fn()=> $reader->inspect($db,$payment,$operation),'PACK identity mismatch rejected by canonical resolver');
$companySnapshot=$sharedSnapshot;
$companySnapshot['declared_payer']=['source'=>'PAY_CHECKOUT_DECLARED','name'=>'Recorded Company','document'=>'B12345678'];
$companyRef='DOC-SHA256:c3b8c0f4d4d822ab152c2cc994fc216873ae852dc81fde8af5c7a9a23a8b7dae';
$companyEvidence='PAY_CHECKOUT_DECLARED|SHA256:0927302ded97b9e872382e3bdfec59fb2a5cbc4244db7128cef7459b9f1c05bd';
$db->data=$shared;$db->data['intent'][0]['SNAPSHOT_JSON']=json_encode($companySnapshot,JSON_THROW_ON_ERROR);
foreach($db->data['funds'] as &$row){
    $row['PAYER_TYPE']=$row['FUND_OWNER_TYPE']='ENTITY';
    $row['PAYER_REF']=$row['FUND_OWNER_REF']=$companyRef;
    $row['EVIDENCE_REF']=$companyEvidence;
}unset($row);
$company=$reader->inspect($db,$payment,$operation);
$ok($company['operational_payer']===['type'=>'ENTITY','ref'=>$companyRef]
    && $company['payer_party_key']===null && $company['financial_effect_authorized']===false,
    'company declared payer remains distinct from beneficiaries and does not prove representative consent');
echo "UC090 commercial payer evidence: {$n} PASS / 0 FAIL\n";
