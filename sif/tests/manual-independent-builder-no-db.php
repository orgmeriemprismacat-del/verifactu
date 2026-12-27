<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\ManualWorkspaceIndependentInvoiceBuilder;
use Prisma\Sif\Exception\SifException;

/** Fake only the two legacy SELECTs used by the canonical builder. */
final class IndependentBuilderFakeStatement extends \PDOStatement
{
    public function __construct(private string $sql) {}
    private array $params=[];
    public function execute(?array $params=null):bool
    {
        if (!str_contains($this->sql,'FROM entitats e LEFT JOIN')
            && !str_contains($this->sql,'FROM entitats_resp')
            && !str_contains($this->sql,'FROM intra_manual_invoice_entity_contact')) {
            throw new RuntimeException('Unexpected query in builder pure test');
        }
        if (($params[0]??null)!==42) {
            throw new RuntimeException('Builder selected an unexpected entity');
        }
        $this->params=$params??[];
        return true;
    }
    public function fetchAll(int $mode=\PDO::FETCH_DEFAULT, mixed ...$args):array
    {
        if ($mode!==\PDO::FETCH_ASSOC)throw new RuntimeException('Unexpected mode');
        if(str_contains($this->sql,'FROM intra_manual_invoice_entity_contact'))return
            $this->params===[42,'other@example.org']?[['NOM'=>'Altra','COGNOMS'=>'Persona','CORREU'=>'other@example.org']]:[];
        if (str_contains($this->sql,'FROM entitats_resp')) {
            return [['NOM'=>'Responsable','COGNOMS'=>'Prova',
                'CORREU'=>'test@example.org']];
        }
        return [[
            'RAO'=>'Escola de prova','CIF'=>'B12345678',
            'ADRECA'=>'Carrer Prova 1','CP'=>'08001','POBLACIO'=>'Barcelona',
            'ID_RESP'=>42,'PROVINCIA'=>'Barcelona','PAIS'=>'ES',
            'IDENT_TIPUS'=>'NIF','IDENT_PAIS'=>'',
        ]];
    }
}
final class IndependentBuilderFakeDb extends \PDO
{
    public function __construct() {}
    public function prepare(string $query,array $options=[]):\PDOStatement|false
    {
        return new IndependentBuilderFakeStatement($query);
    }
}
function proveBuilder(bool $v,string $label):void {
    if (!$v)throw new RuntimeException('FAILED '.$label);
}
function builderBlocked(callable $run,string $label):void {
    try { $run(); }
    catch (SifException $e){
        proveBuilder(in_array($e->getCode(),[403,409,422],true),$label.' code');
        return;
    }
    throw new RuntimeException('FAILED not blocked '.$label);
}

$db=new IndependentBuilderFakeDb();
$builder=new ManualWorkspaceIndependentInvoiceBuilder();
$command='11111111-1111-4111-8111-111111111111';
$line=[
    'concept'=>str_repeat('C',180),'detail'=>'Detall separat',
    'quantity'=>'1.00','unit_price'=>'1.00','tax'=>'EXEMPT_E1',
];
$draft=[
    'billing'=>['name'=>'Escola de prova','nif'=>'B12345678',
        'address'=>'Carrer Prova 1','cp'=>'08001','city'=>'Barcelona',
        'province'=>'Barcelona','country'=>'ES',
        'id_type'=>'NIF','id_country'=>''],
    'contact'=>['name'=>'Responsable','surname'=>'Prova',
        'email'=>'test@example.org'],
    'entity_id'=>42,
    'operation'=>['kind'=>'INDEPENDENT',
        'reference'=>'Servei docent prestat',
        'date'=>'2026-11-15','completed'=>true],
    'lines'=>array_fill(0,30,$line),
    'receipt'=>['mode'=>'NONE','bank'=>'','reference'=>'','date'=>'','amount'=>''],
    'send_preference'=>'ASK_AFTER_READY',
];
$payload=$builder->build($db,$draft,$command);
proveBuilder(($payload['totals']['total']??null)==='30.00',
    '30 lines exact total');
proveBuilder(($payload['operation_description']??null)==='Servei docent prestat',
    'AEAT description is the confirmed reason, not a 30-line concatenation');
proveBuilder(($payload['operation_date']??null)==='2026-11-15',
    'service operation date');
proveBuilder(!array_key_exists('payment',$payload)
    && ($payload['relations']??null)===[],
    'unpaid independent issuer has no CHARGE or academic origin');
proveBuilder(count($payload['lines'])===30
    && $payload['lines'][0]['concept']===str_repeat('C',180)
    && ($payload['lines'][0]['detail']??null)==='Detall separat',
    'stored fiscal concept/details respect DB columns');

$changed=$draft;
$changed['lines'][0]['concept']=str_repeat('C',181);
builderBlocked(static fn()=> $builder->build($db,$changed,$command),
    'reject concept beyond VARCHAR(180)');
$changed=$draft;
$changed['lines'][]=$line;
builderBlocked(static fn()=> $builder->build($db,$changed,$command),
    'reject more than 30 concepts');
$changed=$draft;
$changed['contact']['email']='attacker@example.org';
builderBlocked(static fn()=> $builder->build($db,$changed,$command),
    'email must match active trusted responsible');
$changed=$draft;
$changed['operation']['completed']=false;
builderBlocked(static fn()=> $builder->build($db,$changed,$command),
    'reject pending invoice without performed service');

$discounted=$draft;
$discounted['lines']=[
    ['concept'=>'Formació A','detail'=>"Primera línia\r\nSegona línia",'quantity'=>'1.00','unit_price'=>'120.00','tax'=>'EXEMPT_E1','kind'=>'CONCEPT'],
    ['concept'=>'Formació B','detail'=>'','quantity'=>'1.00','unit_price'=>'100.00','tax'=>'EXEMPT_E1','kind'=>'CONCEPT'],
    ['concept'=>'Descompte','detail'=>'','quantity'=>'1.00','unit_price'=>'20.00','tax'=>'EXEMPT_E1','kind'=>'DISCOUNT'],
];
$discountPayload=$builder->build($db,$discounted,$command);
proveBuilder($discountPayload['totals']['import_base']==='220.00'
    && $discountPayload['totals']['discount']==='20.00'
    && $discountPayload['totals']['total']==='200.00','canonical discounted header');
proveBuilder($discountPayload['lines'][2]['import_base']==='0.00'
    && $discountPayload['lines'][2]['discount_amount']==='20.00'
    && $discountPayload['lines'][2]['total']==='-20.00','canonical signed discount line');
proveBuilder($discountPayload['lines'][0]['detail']==="Primera línia\nSegona línia",'multiline detail preserved');
foreach (['unit_price'=>'220.00','quantity'=>'2.00','tax'=>'IVA_21','kind'=>null] as $key=>$value) {
    $bad=$discounted;$bad['lines'][2][$key]=$value;
    builderBlocked(static fn()=> $builder->build($db,$bad,$command),'reject discount '.$key);
}
$bad=$discounted;$bad['lines'][2]['unit_price']='-20.00';
builderBlocked(static fn()=> $builder->build($db,$bad,$command),'reject negative entered amount');
$bad=$discounted;$bad['lines'][0]['detail']="Malformed\x00detail";
builderBlocked(static fn()=> $builder->build($db,$bad,$command),'reject detail controls');

$advance=$draft;
$advance['operation']['date']='';
$advance['operation']['completed']=false;
$advance['receipt']=[
    'mode'=>'BANK_DECLARED','bank'=>'BBVA','reference'=>'BANK-ADV-001',
    'date'=>'2026-11-15','amount'=>'30.00',
];
$advancePayload=$builder->build($db,$advance,$command);
proveBuilder(($advancePayload['operation_date']??null)==='2026-11-15'
    && ($advancePayload['payment']['amount']??null)==='30.00'
    && ($advancePayload['payment']['reference']??null)==='BANK-ADV-001',
    'bank advance date and CHARGE values only prepared, never inserted');
$changed=$advance;
$changed['receipt']['amount']='29.99';
builderBlocked(static fn()=> $builder->build($db,$changed,$command),
    'bank amount differs from exact invoice total');

// Long bank transfer references remain valid (max 120), without being
// misclassified as the 80-character PSP provider_ref.
$longBank=$advance;
$longBank['receipt']['reference']=str_repeat('R',120);
$longPayload=$builder->build($db,$longBank,$command);
proveBuilder(($longPayload['payment']['reference']??null)===str_repeat('R',120)
    && !array_key_exists('provider_ref',$longPayload['payment']),
    '120-character bank reference does not create a provider alias');

// Exercise the canonical issuer's private *pure* payment payload mapping
// without constructor/DB: it must retain BANK_NAME for this new family.
$reflector=new ReflectionClass(\Prisma\Sif\Service\InvoiceService::class);
$issuer=$reflector->newInstanceWithoutConstructor();
$initial=(new ReflectionMethod(\Prisma\Sif\Service\InvoiceService::class,
    'buildInitialPaymentPayload'))->invoke(
    $issuer,$longPayload,'22222222-2222-4222-8222-222222222222'
);
$validated=(new \Prisma\Sif\Service\PaymentPayloadValidator())->validate($initial);
proveBuilder(($validated['bank']??null)==='BBVA'
    && ($validated['reference']??null)===str_repeat('R',120)
    && ($validated['provider_ref']??null)===null,
    'initial independent CHARGE preserves bank name and 120-char reference');
$course=$longPayload;
$course['idempotency_key']='INTRANET|CURS|TEST';
$courseInitial=(new ReflectionMethod(\Prisma\Sif\Service\InvoiceService::class,
    'buildInitialPaymentPayload'))->invoke(
    $issuer,$course,'22222222-2222-4222-8222-222222222222'
);
proveBuilder(!array_key_exists('bank',$courseInitial),
    'other invoice families preserve their existing payment payload hash');

$extra=$advance;
$extra['contact']=['name'=>'Altra','surname'=>'Persona','email'=>'other@example.org'];
$extra['receipt']['notes']="Observació interna\r\nSegona línia";
$extraPayload=$builder->build($db,$extra,$command);
proveBuilder($extraPayload['billing']['email']==='other@example.org','entity-scoped additional responsible');
proveBuilder($extraPayload['payment']['notes']==="Observació interna\nSegona línia",'notes canonical');
$mapped=(new ReflectionMethod(\Prisma\Sif\Service\InvoiceService::class,'buildInitialPaymentPayload'))
    ->invoke($issuer,$extraPayload,'22222222-2222-4222-8222-222222222222');
proveBuilder($mapped['notes']===$extraPayload['payment']['notes'],'canonical CHARGE notes passed');
$bad=$extra;$bad['contact']['name']='Impostor';
builderBlocked(static fn()=> $builder->build($db,$bad,$command),'reject altered additional contact');
$bad=$extra;$bad['receipt']['notes']=str_repeat('x',501);
builderBlocked(static fn()=> $builder->build($db,$bad,$command),'reject excessive notes');
$bad=$draft;$bad['receipt']['notes']='No receipt';
builderBlocked(static fn()=> $builder->build($db,$bad,$command),'reject notes on unpaid invoice');
// The native terminal can validate the fiscal snapshot before bank confirmation,
 // but it never accepts a supplied order, amount or receipt date.
$tpv=$discounted;$tpv['receipt']['mode']='TPV_INTENT';
$tpv['operation']['date']='';$tpv['operation']['completed']=false;
$tpvPayload=$builder->build($db,$tpv,$command,true);
proveBuilder($tpvPayload['totals']['total']==='200.00'&&!isset($tpvPayload['payment'])
    &&!isset($tpvPayload['operation_date'])&&$tpvPayload['relations']===[],'TPV preview reserves no money or date');
builderBlocked(static fn()=> $builder->build($db,$tpv,$command),'generic builder cannot admit TPV');
$bad=$tpv;$bad['receipt']['reference']='123456789012';
builderBlocked(static fn()=> $builder->build($db,$bad,$command,true),'no operator-supplied DS_ORDER');
$bad=$tpv;$bad['receipt']['amount']='200.00';
builderBlocked(static fn()=> $builder->build($db,$bad,$command,true),'no operator-supplied payment amount');
$bad=$tpv;$bad['operation']['kind']='CURS';
builderBlocked(static fn()=> $builder->build($db,$bad,$command,true),'commercial owner cannot be bypassed');
proveBuilder(!\Prisma\Sif\Service\ManualIndependentTpvService::isNativeIssue($tpvPayload+['payment'=>['method'=>'REDSYS','source_channel'=>'REDSYS','ds_order'=>'123456789012']]),'no native worker capability from browser payload');
require_once dirname(__DIR__,2).'/intranet/app/ManualInvoiceDraftPreview.php';
$local=ManualInvoiceDraftPreview::build(['action'=>'PREVIEW','draft'=>$tpv]);
proveBuilder($local['totals']['total']==='200.00'&&$local['receipt']['verified_by_sif']===false,'local TPV preview remains unverified');
echo "Independent F1 builder with fake recipient SQL: PASS\n";
