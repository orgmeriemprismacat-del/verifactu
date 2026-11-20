<?php
declare(strict_types=1);

require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Service\ManualWorkspaceIndependentInvoiceBuilder;
use Prisma\Sif\Exception\SifException;

class ManualWorkspaceNoDbPdo extends PDO
{
    public function __construct(){}
}
function assertBoundary(bool $value,string $label):void
{
    if(!$value)throw new RuntimeException('FAIL '.$label);
}
function blocked(callable $call,string $label):void
{
    try {$call();}
    catch(SifException $e){
        assertBoundary(in_array($e->getCode(),[409,422],true),$label.' code');
        return;
    }
    throw new RuntimeException('FAIL not blocked '.$label);
}
$command='11111111-1111-4111-8111-111111111111';
$notice = \Prisma\Sif\Service\ManualIndependentInvoiceNotice::message([
    'uuid_factura'=>'22222222-2222-4222-8222-222222222222',
    'uuid_payment'=>'33333333-3333-4333-8333-333333333333',
],$command,'Formació professional');
assertBoundary($notice['template_code']==='MANUAL_INDEPENDENT_F1_RESGUARD','fixed resguard template');
assertBoundary($notice['recipient_type']==='GESTIO_RESGUARD','no browser-selected resguard');
assertBoundary($notice['recipient_hash']===hash('sha256',\Prisma\Sif\Service\PaymentResguardCopyPolicy::RECIPIENT),'resguard fixed hash');
assertBoundary(!array_key_exists('recipient_email',$notice['payload']),'no recipient PII stored');

$optional=\Prisma\Sif\Service\ManualIndependentInvoiceNotice::optionalMessage([
    'uuid_factura'=>'22222222-2222-4222-8222-222222222222',
    'uuid_payment'=>'33333333-3333-4333-8333-333333333333',
],$command,'Formació professional','CONTACT','facturacio@example.org');
assertBoundary($optional['template_code']==='MANUAL_INDEPENDENT_F1_OPTIONAL','optional template');
assertBoundary($optional['recipient_type']==='FISCAL_CONTACT','confirmed contact only');
assertBoundary($optional['recipient_hash']===hash('sha256','facturacio@example.org'),'frozen recipient hash');
assertBoundary(!array_key_exists('email',$optional['payload']),'no raw optional email in outbox');
assertBoundary($optional['idempotency_key']==='MANUAL_INDEPENDENT_OPTIONAL|'.$command.'|CONTACT','optional idempotency');
assertBoundary($optional['idempotency_key']===
    \Prisma\Sif\Service\ManualIndependentInvoiceNotice::optionalMessage([
        'uuid_factura'=>'22222222-2222-4222-8222-222222222222',
        'uuid_payment'=>'33333333-3333-4333-8333-333333333333',
    ],$command,'Formació professional','CONTACT','facturacio@example.org')['idempotency_key'],
    'optional replay same key');
foreach ([
    ['ARBITRARY','facturacio@example.org'],
    ['GESTIO','arbitrary@example.org'],
    ['CONTACT','gestio@prisma.cat'],
] as [$kind,$address]) {
    try {
        \Prisma\Sif\Service\ManualIndependentInvoiceNotice::optionalMessage([
            'uuid_factura'=>'22222222-2222-4222-8222-222222222222',
            'uuid_payment'=>'33333333-3333-4333-8333-333333333333',
        ],$command,'Formació professional',$kind,$address);
        throw new \RuntimeException('Unsafe manual mail destination not rejected');
    } catch (\InvalidArgumentException) {
        assertBoundary(true,'unsafe destination rejected');
    }
}


$unpaidNotice=\Prisma\Sif\Service\ManualIndependentInvoiceNotice::message([
    'uuid_factura'=>'22222222-2222-4222-8222-222222222222',
    'uuid_payment'=>null,
],$command,'Formació professional');
assertBoundary($unpaidNotice['payload']['payment_uuid']===null
    && $unpaidNotice['uuid_payment']===null,'unpaid F1 never invents payment');
assertBoundary(
    \Prisma\Sif\Service\ManualIndependentInvoiceNotice::optionalMessage([
        'uuid_factura'=>'22222222-2222-4222-8222-222222222222',
        'uuid_payment'=>null,
    ],$command,'Formació professional','GESTIO','gestio@prisma.cat')['uuid_payment']===null,
    'optional notice for unpaid F1 has no payment identity'
);
$draft=[
    'billing'=>['name'=>'Escola prova','nif'=>'B12345678'],
    'contact'=>['name'=>'Responsable','email'=>'test@example.org'],
    'entity_id'=>123,
    'operation'=>['kind'=>'CURS','reference'=>'IDPAG-17','date'=>'','completed'=>false],
    'lines'=>[],
    'receipt'=>['mode'=>'BANK_DECLARED','bank'=>'BBVA',
        'reference'=>'BANK-001','date'=>'2026-11-15','amount'=>'20.00'],
    'send_preference'=>'ASK_AFTER_READY'
];
$builder=new ManualWorkspaceIndependentInvoiceBuilder();
$db=new ManualWorkspaceNoDbPdo();
blocked(static fn()=> $builder->build($db,$draft,$command),'reject CURS generic F1');
foreach(['PACK','GRUP'] as $family){
    $data=$draft;$data['operation']['kind']=$family;
    blocked(static fn()=> $builder->build($db,$data,$command),'reject '.$family.' generic F1');
}
$data=$draft;$data['operation']['kind']='INDEPENDENT';
$data['operation']['reference']='';
blocked(static fn()=> $builder->build($db,$data,$command),'reject independent invoice without reason');
$data['operation']['reference']='Motiu verificat';
$data['receipt']['mode']='NONE';
blocked(static fn()=> $builder->build($db,$data,$command),'unpaid without completed service rejected');
$unpaid=$data;
$unpaid['receipt']=['mode'=>'NONE','bank'=>'','reference'=>'','date'=>'','amount'=>''];
$unpaid['operation']['date']='2026-11-15';
$unpaid['operation']['completed']=false;
blocked(static fn()=> $builder->build($db,$unpaid,$command),'no unperformed service invoiced as pending');
$unpaid['operation']['completed']=true;
$unpaid['operation']['date']='2099-01-01';
blocked(static fn()=> $builder->build($db,$unpaid,$command),'future service date blocked SIF');
$unpaid['operation']['date']='2026-11-15';
$unpaid['receipt']['bank']='BBVA';
blocked(static fn()=> $builder->build($db,$unpaid,$command),'no stale bank data for unpaid F1');
$data['receipt']['mode']='SIF_EXISTING';
blocked(static fn()=> $builder->build($db,$data,$command),'no double payment');
$data['receipt']['mode']='BANK_DECLARED';
$data['receipt']['bank']='TPV';
blocked(static fn()=> $builder->build($db,$data,$command),'no fake TPV payment');
$currentSmtpFlag=getenv('SIF_MANUAL_INVOICE_MAIL_SMTP_DEV_ENABLED');
putenv('SIF_MANUAL_INVOICE_MAIL_SMTP_DEV_ENABLED=0');
try {
    $worker=new \Prisma\Sif\Service\PrivatePaymentNotificationWorker(
        new \Prisma\Sif\Service\NotificationOutboxDeliveryService(
            new \Prisma\Sif\Domain\UuidGenerator()
        ),
        new \Prisma\Sif\Service\NotificationMailComposer(),
        null,
        \Prisma\Sif\Service\PrivatePaymentNotificationWorker::MANUAL_INVOICE_CODES
    );
    try {
        $worker->runBatch($db,$db,'',1,true);
        throw new RuntimeException('Manual real SMTP was allowed without flag');
    } catch (\LogicException) {
        assertBoundary(true,'manual SMTP blocked before SQL');
    }
    try {
        $worker->processOne(
            $db,$db,'22222222-2222-4222-8222-222222222222','',true
        );
        throw new RuntimeException('Manual single-mail SMTP allowed without flag');
    } catch (\LogicException) {
        assertBoundary(true,'manual single SMTP blocked before SQL');
    }
} finally {
    if ($currentSmtpFlag===false) putenv('SIF_MANUAL_INVOICE_MAIL_SMTP_DEV_ENABLED');
    else putenv('SIF_MANUAL_INVOICE_MAIL_SMTP_DEV_ENABLED='.$currentSmtpFlag);
}
$fiscalIssuer=new \Prisma\Sif\Service\ManualWorkspaceIndependentIssueService();
$method=new \ReflectionMethod($fiscalIssuer,'fiscalConfirmation');
$confirmation=$method->invoke(
    $fiscalIssuer,
    [
        'billing'=>['name'=>'Centre sintètic','nif'=>'B12345678','email'=>'test@example.org'],
        'lines'=>[['concept'=>'Formació','total'=>'80.00']],
        'totals'=>['total'=>'80.00'],
        'idempotency_key'=>'INTRANET|INDEPENDENT|'.$command,
    ],
    ['actor_id'=>'actor-prova','invoice_issue_role'=>'1'],
    $command,hash('sha256','fiscal-preview-v1'),'Formació professional',123
);
assertBoundary(
    $confirmation['snapshot']['billing']['email']==='test@example.org',
    'UC069 confirmation includes the trusted fiscal email'
);
assertBoundary(
    $confirmation['snapshot']['operation_kind']==='INDEPENDENT'
    && $confirmation['entity_id']===123
    && $confirmation['inscription_ids']===[],
    'UC069 independent confirmation does not invent enrollment origins'
);
assertBoundary(
    $confirmation['snapshot_hash']===
    (new \Prisma\Sif\Service\PayloadIdempotencyValidator())
        ->calculateHash($confirmation['snapshot']),
    'UC069 immutable snapshot hash recomputes'
);
echo "Manual workspace SIF source isolation: PASS\n";
