<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/SifInternalApiClient.php';

function check(bool $valid,string $label):void{
    if(!$valid)throw new RuntimeException('FAIL '.$label);
}
function reject(callable $fn,int $code,string $label):void{
    try{$fn();}catch(RuntimeException $e){check($e->getCode()===$code,$label);return;}
    throw new RuntimeException('FAIL expected rejection: '.$label);
}
$host='https://pay-dev.prisma.cat';
$query='/api/factures/query.php';
$econ='/api/students/economics.php';
$manual='/api/factures/manual-workspace.php';
$rect='/api/factures/rectify.php';
$pay='/api/payments/register.php';
foreach(['SIF_INTERNAL_API_URL','SIF_INTERNAL_QUERY_API_URL','SIF_INTERNAL_API_SIGNED_PATH',
    'SIF_STUDENT_ECONOMIC_API_URL','SIF_INTERNAL_STUDENT_ECONOMICS_SIGNED_PATH',
    'SIF_PAYMENT_API_URL','SIF_INTERNAL_PAYMENT_SIGNED_PATH'] as $name)putenv($name);
putenv('SIF_ENV=development');
putenv('SIF_INTERNAL_API_KEY_ID=qa');
putenv('SIF_INTERNAL_API_SECRET=qa-fixture');
putenv('SIF_COURSE_CHANGE_API_URL=not-configured');
putenv('SIF_ENROLLMENT_CANCELLATION_API_URL=http://wrong.invalid/manage.php');
putenv('SIF_CREDIT_APPLY_API_URL=not-configured');
putenv('SIF_INVOICE_ISSUE_API_URL=not-configured');
try{new SifInternalApiClient();throw new LogicException('Expected generic transport failure');}
catch(RuntimeException $e){check($e->getMessage()==='Invalid SIF internal API URL'||$e->getMessage()==='SIF internal API requires HTTPS','generic transport still validates other routes');}
$client=SifInternalApiClient::forManualInvoiceWorkspace();
$read=static fn(string $p)=> (new ReflectionProperty(SifInternalApiClient::class,$p))->getValue($client);
check($read('url')===$host.$query&&$read('studentEconomicsUrl')===$host.$econ
    &&$read('paymentUrl')===$host.$pay&&$read('timeout')===30,'canonical route defaults');
$guard=new ReflectionMethod(SifInternalApiClient::class,'assertScopedRequest');
$allow=static function(string $path,array $payload)use($guard,$client,$host):void{
    $guard->invoke($client,$host.$path,$path,$payload);
};
foreach(['manual_workspace_search','manual_workspace_view'] as $a)$allow($query,['action'=>$a]);
foreach(['manual_invoice_discovery_access','manual_workspace_family_history','manual_invoice_specialists',
    'manual_invoice_original_pricing','manual_linked_settlement_preview','manual_course_payment_invitation'] as $a)$allow($econ,['action'=>$a]);
foreach(['CHECK_BANK_REFERENCE','LOOKUP_RECEIPT','PREVIEW','ISSUE','STATUS','SEND_OPTIONAL',
    'SPECIALIST_WORKSPACE_PREVIEW','CONFIRM_SPECIALIST_WORKSPACE','SPECIALIST_WORKSPACE_ORDER',
    'SPECIALIST_WORKSPACE_ORDER_ENQUEUE','SPECIALIST_WORKSPACE_STATUS','SPECIALIST_WORKSPACE_RECENT',
    'SPECIALIST_WORKSPACE_RECOVER_PROJECTION','LINKED_INVOICE_MAIL_PREVIEW','LINKED_INVOICE_MAIL_QUEUE',
    'TPV_WORKSPACE_INSPECT','TPV_WORKSPACE_ENQUEUE','HISTORICAL_FISCAL_PREVIEW','CONFIRM_HISTORICAL_FISCAL',
    'HISTORICAL_FISCAL_RECENT','HISTORICAL_FISCAL_STATUS','HISTORICAL_RECEIPT_ASSIGNMENT_PREVIEW',
    'CONFIRM_HISTORICAL_RECEIPT_ASSIGNMENT','HISTORICAL_RECEIPT_ASSIGNMENT_RECENT',
    'HISTORICAL_RECEIPT_ASSIGNMENT_STATUS','SHARED_WORKSPACE_FISCAL_PREVIEW','CONFIRM_SHARED_WORKSPACE_FISCAL',
    'SHARED_WORKSPACE_FISCAL_STATUS','SHARED_WORKSPACE_FISCAL_RECENT','SHARED_WORKSPACE_PREVIEW',
    'CONFIRM_SHARED_WORKSPACE_COLLECTION','SHARED_WORKSPACE_RECOVER_PROJECTION','LINKED_COLLECTION_STATUS',
    'LINKED_COLLECTION_RECENT','UC023_WORKSPACE_STATUS','UC023_WORKSPACE_RECENT',
    'UC023_WORKSPACE_POSTCOMMIT_RECOVERY','UC004_WORKSPACE_STATUS','UC004_WORKSPACE_RECENT',
    'UC004_WORKSPACE_PREVIEW','UC023_LATER_WORKSPACE_PREVIEW','UC023_WORKSPACE_PREVIEW'] as $a)$allow($manual,['action'=>$a]);
$closure=['action'=>'CLOSE_ISSUE','command_id'=>'11111111-1111-4111-8111-111111111111'];
$allow($manual,$closure);
foreach([['action'=>'CLOSE_ISSUE'],array_replace($closure,['command_id'=>'other']),$closure+['force'=>true]] as $bad)
    reject(fn()=>$allow($manual,$bad),403,'closure requires exact existing command identity');
reject(fn()=>$allow($query,$closure),403,'closure not allowed via query');
foreach(['proposal_status','approved_rectification_context','preview','confirm','grouped_members',
    'propose_grouped_correction','propose_recipient_correction','approve_proposal'] as $a)$allow($rect,['action'=>$a,'manual_workspace'=>true]);
$allow('/api/factures/before-payment.php',['action'=>'CONFIRM_WORKSPACE_UC004','confirmed'=>true]);
foreach(['CONFIRM_WORKSPACE_FIRST_MANUAL','CONFIRM_WORKSPACE_LATER_MANUAL'] as $a)
    $allow('/api/payments/uc023-first-manual-settlement.php',['action'=>$a,'confirmed'=>true]);
$allow($pay,['manual_linked_scope'=>['fixture'=>true]]);
foreach([
    [$query,['action'=>'issue']],[$query,['action'=>'search']],[$econ,['action'=>'enrollment_family_history']],[$econ,['action'=>'direct_charge_methods']],[$manual,['action'=>'UNKNOWN']],
    [$rect,['action'=>'confirm']],[$pay,[]],['/api/factures/before-payment.php',['action'=>'confirm']],
    ['/api/credits/apply.php',['action'=>'apply']],['/api/course-changes/manage.php',['action'=>'confirm']],
] as [$path,$payload])reject(fn()=>$allow($path,$payload),403,'out of scope '.$path);
foreach(['https://pay.prisma.cat','https://pay-pre.prisma.cat','http://pay-dev.prisma.cat',
    'https://pay-dev.prisma.cat:444','https://attacker@pay-dev.prisma.cat'] as $origin)
    reject(fn()=>$guard->invoke($client,$origin.$manual,$manual,['action'=>'STATUS']),403,'wrong origin');
reject(fn()=>$guard->invoke($client,$host.$manual.'?x=1',$manual,['action'=>'STATUS']),403,'query string rejected');
putenv('SIF_STUDENT_ECONOMIC_API_URL=https://pay-pre.prisma.cat'.$econ);
putenv('SIF_PAYMENT_API_URL=https://pay.prisma.cat'.$pay);
$isolated=SifInternalApiClient::forManualInvoiceWorkspace();
$guard->invoke($isolated,$host.$manual,$manual,['action'=>'CHECK_BANK_REFERENCE']);
reject(fn()=>$isolated->authorizeManualInvoiceDiscovery('qa',['1']),503,'wrong economics URL rejected on use');
require dirname(__DIR__).'/app/TransitionalBusinessRuntime.php';
putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=0');
reject(fn()=>$isolated->registerManualLinkedCollection('qa',['1'],['manual_linked_scope'=>[]]),503,'collection gate unchanged');
reject(fn()=>$isolated->settleWorkspaceUc004('qa',['1'],['action'=>'CONFIRM_WORKSPACE_UC004','confirmed'=>true]),503,'UC004 gate unchanged');
reject(fn()=>$isolated->settleWorkspaceUc023('qa',['1'],['action'=>'CONFIRM_WORKSPACE_FIRST_MANUAL','confirmed'=>true]),503,'UC023 gate unchanged');
putenv('SIF_INTERNAL_API_URL=https://pay-pre.prisma.cat'.$query);
reject(fn()=>SifInternalApiClient::forManualInvoiceWorkspace(),503,'wrong base rejected');
putenv('SIF_INTERNAL_API_URL');putenv('SIF_INTERNAL_QUERY_API_URL=https://other.invalid'.$query);
reject(fn()=>SifInternalApiClient::forManualInvoiceWorkspace(),503,'wrong alias rejected');
putenv('SIF_INTERNAL_QUERY_API_URL');putenv('SIF_INTERNAL_API_SECRET');
reject(fn()=>SifInternalApiClient::forManualInvoiceWorkspace(),503,'missing HMAC rejected');
putenv('SIF_ENV=preproduction');
reject(fn()=>$allow($manual,['action'=>'STATUS']),403,'DEV client cannot be reused in PRE');
reject(fn()=>$allow($manual,$closure),403,'closure not allowed outside DEV');
$controller=file_get_contents(dirname(__DIR__).'/app/ajax/facturacio/facturaManual.php');
check(!str_contains($controller,'new SifInternalApiClient(')&&substr_count($controller,'SifInternalApiClient::forManualInvoiceWorkspace()')>=25,'all controller call sites use scoped transport');
echo "Manual invoice scoped DEV transport: PASS\n";
