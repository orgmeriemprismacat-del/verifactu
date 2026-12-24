<?php
declare(strict_types=1);

/**
 * Comvive DEV-only native-PHP pure QA, no test directory needed in PAY.
 * No DB connection, DDL, fiscal number, payment, AEAT, PDF or SMTP.
 * Each closure exercises classes shipped in the normal PAY manifest.
 *
 * This only checks PHP/pure guards. A green result NEVER authorizes GO.
 */
if (PHP_SAPI !== 'cli' || (($cliArgv = $argv ?? ($_SERVER['argv'] ?? null)) !== null
    && (!is_array($cliArgv) || count($cliArgv) !== 1))) {
    if (PHP_SAPI !== 'cli') http_response_code(404);
    else fwrite(STDERR, "MANUAL_PURE_QA_CLI_NO_ARGS_ONLY\n");
    exit(1);
}
$root=dirname(__DIR__,3);
require_once $root.'/src/Service/PostPaymentCronResultRecorder.php';
$recorder=\Prisma\Sif\Service\PostPaymentCronResultRecorder::class;
$role='MANUAL_INVOICE_PURE_QA';
// Comvive CLI need not inherit the PHP-FPM environment. Resolve the same
// private runtime as other workers before checking DEV. No DB/config factory.
try {
    $loader=$root.'/config/load-runtime-secrets.php';
    if (!is_file($loader) || !is_readable($loader) || is_link($loader)) {
        throw new RuntimeException('Runtime loader unavailable');
    }
    @require_once $loader;
    if (!defined('PRISMA_SIF_RUNTIME_CONFIGURATION_INITIALIZED')) {
        throw new RuntimeException('Runtime configuration not initialized');
    }
} catch (Throwable) {
    $recorder::blocked($root,$role,'PURE_QA_RUNTIME_CONFIG_UNAVAILABLE');
    exit(1);
}
if (getenv('SIF_ENV')!=='development') {
    $recorder::blocked($root,$role,'PURE_QA_DEV_ONLY');
    exit(1);
}
if (!is_file($root.'/src/autoload.php') || is_link($root.'/src/autoload.php')) {
    $recorder::blocked($root,$role,'PURE_QA_AUTOLOAD_MISSING');
    exit(1);
}
require_once $root.'/src/autoload.php';
if (!$recorder::arm($root,$role)) {
    fwrite(STDERR,"MANUAL_PURE_QA_PRIVATE_REPORT_UNAVAILABLE\n");
    exit(1);
}

final class ManualInvoiceQaFakeStatement extends \PDOStatement
{
    private array $result=[];
    private array $list=[];
    public function __construct(
        private ManualInvoiceQaFakeDb $db,
        private string $sql
    ) {}
    public function execute(?array $params=null):bool
    {
        if (str_contains($this->sql,'FROM entitats e LEFT JOIN')) {
            if (($params[0]??null)!==42)throw new \RuntimeException('QA entity mismatch');
            $this->list=[[
                'RAO'=>'Centre de prova','CIF'=>'B12345678',
                'ADRECA'=>'Carrer de prova, 1','CP'=>'08001',
                'POBLACIO'=>'Barcelona','ID_RESP'=>42,
                'PROVINCIA'=>'Barcelona','PAIS'=>'ES',
                'IDENT_TIPUS'=>'NIF','IDENT_PAIS'=>'',
            ]];
            return true;
        }
        if (str_contains($this->sql,'FROM entitats_resp')) {
            if (($params[0]??null)!==42)throw new \RuntimeException('QA contact mismatch');
            $this->list=[[
                'NOM'=>'Responsable','COGNOMS'=>'Prova',
                'CORREU'=>'test@example.org',
            ]];
            return true;
        }
        if (!str_contains($this->sql,'FROM factura WHERE UUID_FACTURA=? FOR UPDATE')) {
            throw new \RuntimeException('Unexpected SQL for no-db QA');
        }
        $this->db->reads++;
        $this->result=$this->db->invoices[(string)($params[0]??'')]??[];
        return true;
    }
    public function fetchAll(int $mode=\PDO::FETCH_DEFAULT,mixed ...$args):array
    {
        if ($mode!==\PDO::FETCH_ASSOC)throw new \RuntimeException('QA unsupported fetch mode');
        return $this->list;
    }
    public function fetch(
        int $mode=\PDO::FETCH_DEFAULT,
        int $cursorOrientation=\PDO::FETCH_ORI_NEXT,
        int $cursorOffset=0
    ):mixed {
        return $mode===\PDO::FETCH_ASSOC
            ? ($this->result===[] ? false : $this->result) : false;
    }
}
final class ManualInvoiceQaFakeDb extends \PDO
{
    public int $reads=0;
    public function __construct(public array $invoices) {}
    public function inTransaction():bool { return true; }
    public function prepare(string $query,array $options=[]):\PDOStatement|false
    {
        return new ManualInvoiceQaFakeStatement($this,$query);
    }
}
$check=static function(bool $ok):void {
    if (!$ok) throw new \RuntimeException('Pure QA assertion failed');
};
$expectRejected=static function(callable $call) use($check):void {
    try { $call(); }
    catch(\Prisma\Sif\Exception\SifException $ex) {
        $check(in_array($ex->getCode(),[403,409,422],true));
        return;
    }
    throw new \RuntimeException('Pure QA expected refusal');
};
$command='11111111-1111-4111-8111-111111111111';
$invoiceUuid='22222222-2222-4222-8222-222222222222';
$invoice=['SOURCE_CHANNEL'=>'INTRANET','TIPUS_SERIE'=>'A',
    'TIPUS_FACTURA'=>'F1','EMESA_ABANS_COBRAMENT'=>1,
    'IDEMPOTENCY_KEY'=>'INTRANET|INDEPENDENT|'.$command,
];
// Syntax-parse the deployed PHP itself (not the local test checkout).
// TOKEN_PARSE invokes the native PHP parser, with no include/eval/side
// effects. This catches syntax errors in the files that Comvive will run.
$parsePaths=[
    'src/Service/ManualWorkspaceIndependentInvoiceBuilder.php',
    'src/Service/ManualWorkspaceIndependentIssueService.php',
    'src/Service/InvoiceService.php',
    'src/Service/PaymentPayloadValidator.php',
    'src/Service/ManualIndependentPendingInvoiceIssuePolicy.php',
    'src/Service/ManualIndependentPendingPaymentScope.php',
    'src/Service/ManualIndependentInvoiceNotice.php',
    'src/Service/ManualIndependentInvoiceResguardMailComposer.php',
    'src/Service/Uc002ManualInvoiceScopeGuard.php',
    'public/api/factures/manual-workspace.php',
    'public/api/payments/register.php',
    'scripts/cron/proves/factures-manuals-preflight.php',
    'scripts/cron/proves/factures-manuals-qa-pura.php',
];
$syntaxCheck=static function() use($root,$parsePaths,$check):void {
    foreach($parsePaths as $relative){
        $file=$root.'/'.$relative;
        if (!is_file($file) || is_link($file) || !is_readable($file)) {
            throw new \RuntimeException('QA PHP source missing');
        }
        $source=file_get_contents($file);
        if (!is_string($source) || $source==='' || strlen($source)>300000
            || !str_starts_with(ltrim($source),"<?php")) {
            throw new \RuntimeException('QA PHP source unavailable');
        }
        // On PHP 8.4 this raises ParseError for malformed syntax.
        $tokens=token_get_all($source,TOKEN_PARSE);
        $check(is_array($tokens) && count($tokens)>1);
    }
};
$checks=[
    $syntaxCheck,
    static function() use($check,$command,$invoiceUuid):void {
        $notice=\Prisma\Sif\Service\ManualIndependentInvoiceNotice::message(
            ['uuid_factura'=>$invoiceUuid,'uuid_payment'=>null],
            $command,'Servei realitzat'
        );
        $check($notice['uuid_payment']===null
            && $notice['payload']['payment_uuid']===null
            && $notice['recipient_hash']===hash('sha256',
                \Prisma\Sif\Service\PaymentResguardCopyPolicy::RECIPIENT)
            && $notice['template_code']==='MANUAL_INDEPENDENT_F1_RESGUARD');
    },
    static function() use($check,$expectRejected,$command,$invoiceUuid):void {
        $message=\Prisma\Sif\Service\ManualIndependentInvoiceNotice::optionalMessage(
            ['uuid_factura'=>$invoiceUuid,'uuid_payment'=>null],
            $command,'Servei realitzat','GESTIO','gestio@prisma.cat'
        );
        $check($message['template_code']==='MANUAL_INDEPENDENT_F1_OPTIONAL'
            && $message['recipient_type']==='GESTIO'
            && $message['uuid_payment']===null);
        try {
            \Prisma\Sif\Service\ManualIndependentInvoiceNotice::optionalMessage(
                ['uuid_factura'=>$invoiceUuid,'uuid_payment'=>null],
                $command,'Servei realitzat','GESTIO','attacker@example.org'
            );
            throw new \RuntimeException('Unauthorized recipient accepted');
        } catch (\InvalidArgumentException) { $check(true); }
        // One fiscal F1 may have only one optional destination, regardless
        // of two distinct idempotency keys arriving concurrently.
        $row=['IDEMPOTENCY_KEY'=>'MANUAL_INDEPENDENT_OPTIONAL|'.$command.'|GESTIO',
            'UUID_FACTURA'=>$invoiceUuid,
            'TEMPLATE_CODE'=>'MANUAL_INDEPENDENT_F1_OPTIONAL',
            'RECIPIENT_TYPE'=>'GESTIO'];
        $choice=\Prisma\Sif\Service\ManualIndependentInvoiceNotice::class;
        $choice::assertSingleOptionalDestination([], $command,'GESTIO',$invoiceUuid);
        $choice::assertSingleOptionalDestination([$row],$command,'GESTIO',$invoiceUuid);
        $check($choice::optionalDeliveryOutcome('PENDING')==='QUEUED_OR_REUSED');
        $check($choice::optionalDeliveryOutcome('SENDING')==='DELIVERY_UNCERTAIN');
        $check($choice::optionalDeliveryOutcome('SENT')==='ACCEPTED_BY_SMTP');
        $check($choice::optionalDeliveryOutcome('FAILED')==='DELIVERY_REQUIRES_REVIEW');
        $check($choice::optionalDeliveryOutcome('CANCELLED')==='DELIVERY_REQUIRES_REVIEW');
        $expectRejected(static fn()=> $choice::assertSingleOptionalDestination(
            [$row],$command,'CONTACT',$invoiceUuid
        ));
        $expectRejected(static fn()=> $choice::assertSingleOptionalDestination(
            [$row,$row],$command,'GESTIO',$invoiceUuid
        ));
    },
    static function() use($check,$expectRejected,$command):void {
        $data=['idempotency_key'=>'INTRANET|INDEPENDENT|'.$command,
            'series'=>'A','type'=>'F1','source_channel'=>'INTRANET',
            'source_type'=>'MANUAL','billing'=>['name'=>'QA','nif'=>'B12345678'],
            'totals'=>['total'=>'80.00'],
            'lines'=>[['concept'=>'Servei realitzat','quantity'=>'1.00',
                'unit_price'=>'80.00','base'=>'80.00','total'=>'80.00']],
            'relations'=>[],'operation_date'=>'2000-01-01',
            'operation_description'=>'Servei realitzat'];
        $actor=['actor_id'=>'qa-operator','request_id'=>$command,
            'roles'=>['ADMIN'],'invoice_issue_role'=>'ADMIN',
            'invoice_issue_scope'=>['issue'=>true],
            'invoice_issue_scope_source'=>'INTERNAL_ROLE'];
        $op=['kind'=>'INDEPENDENT','reference'=>'Servei realitzat',
            'date'=>'2000-01-01','completed'=>true];
        $policy=new \Prisma\Sif\Service\ManualIndependentPendingInvoiceIssuePolicy();
        $actual=$policy->prepare($data,$actor,$op);
        $check(($actual['emesa_abans_cobrament']??null)===1
            && !array_key_exists('payment',$actual)
            && ($actual['created_by']??null)==='qa-operator');
        $expectRejected(static fn()=> $policy->prepare(
            $data+['payment'=>['amount'=>'80.00']],$actor,$op
        ));
        $expectRejected(static fn()=> $policy->prepare(
            $data,array_replace($actor,['invoice_issue_scope'=>['issue'=>false]]),$op
        ));
        $expectRejected(static fn()=> $policy->prepare(
            array_replace($data,['operation_description'=>'Motiu alterat']),$actor,$op
        ));
    },
    static function() use($check,$invoice):void {
        $cls=\Prisma\Sif\Service\ManualIndependentPendingPaymentScope::class;
        $check($cls::isCandidate($invoice));
        $check(!$cls::isCandidate(array_replace($invoice,
            ['TIPUS_SERIE'=>'R'])));
        $check(!$cls::isCandidate(array_replace($invoice,
            ['EMESA_ABANS_COBRAMENT'=>0])));
    },
    static function() use($check,$expectRejected,$command):void {
        $db=new ManualInvoiceQaFakeDb([]);
        $line=['concept'=>str_repeat('C',180),'detail'=>'Detall separat',
            'quantity'=>'1.00','unit_price'=>'1.00','tax'=>'EXEMPT_E1'];
        $draft=[
            'billing'=>['name'=>'Centre de prova','nif'=>'B12345678',
                'address'=>'Carrer de prova, 1','cp'=>'08001','city'=>'Barcelona',
                'province'=>'Barcelona','country'=>'ES',
                'id_type'=>'NIF','id_country'=>''],
            'contact'=>['name'=>'Responsable','surname'=>'Prova',
                'email'=>'test@example.org'],
            'entity_id'=>42,
            'operation'=>['kind'=>'INDEPENDENT',
                'reference'=>'Servei docent realitzat',
                'date'=>'2026-11-15','completed'=>true],
            'lines'=>array_fill(0,30,$line),
            'receipt'=>['mode'=>'NONE','bank'=>'','reference'=>'',
                'date'=>'','amount'=>''],
            'send_preference'=>'ASK_AFTER_READY',
        ];
        $builder=new \Prisma\Sif\Service\ManualWorkspaceIndependentInvoiceBuilder();
        $invoice=$builder->build($db,$draft,$command);
        $check(($invoice['operation_description']??null)==='Servei docent realitzat'
            && ($invoice['totals']['total']??null)==='30.00'
            && !array_key_exists('payment',$invoice)
            && count($invoice['lines']??[])===30
            && ($invoice['lines'][0]['detail']??null)==='Detall separat');
        $draft['lines'][0]['concept']=str_repeat('C',181);
        $expectRejected(static fn()=> $builder->build($db,$draft,$command));
    },
    static function() use($check,$command,$invoiceUuid):void {
        // Native PHP, no DB: prove a long BBVA/Caixa transfer reference is
        // claimed only as BANK_REFERENCE and retains BANK_NAME in the
        // central InvoiceService -> PaymentPayloadValidator handoff.
        $db=new ManualInvoiceQaFakeDb([]);
        $draft=[
            'billing'=>['name'=>'Centre de prova','nif'=>'B12345678',
                'address'=>'Carrer de prova, 1','cp'=>'08001','city'=>'Barcelona',
                'province'=>'Barcelona','country'=>'ES','id_type'=>'NIF','id_country'=>''],
            'contact'=>['name'=>'Responsable','surname'=>'Prova',
                'email'=>'test@example.org'],
            'entity_id'=>42,
            'operation'=>['kind'=>'INDEPENDENT',
                'reference'=>'Servei docent realitzat',
                'date'=>'2026-11-15','completed'=>true],
            'lines'=>[['concept'=>'Servei','detail'=>'',
                'quantity'=>'1.00','unit_price'=>'30.00','tax'=>'EXEMPT_E1']],
            'receipt'=>['mode'=>'BANK_DECLARED','bank'=>'BBVA',
                'reference'=>str_repeat('R',120),'date'=>'2026-11-15',
                'amount'=>'30.00'],
            'send_preference'=>'NO_OPTIONAL_SEND',
        ];
        $invoice=(new \Prisma\Sif\Service\ManualWorkspaceIndependentInvoiceBuilder())
            ->build($db,$draft,$command);
        $check(!array_key_exists('provider_ref',$invoice['payment'])
            && $invoice['payment']['reference']===str_repeat('R',120));
        $class=\Prisma\Sif\Service\InvoiceService::class;
        $issuer=(new \ReflectionClass($class))->newInstanceWithoutConstructor();
        $initial=(new \ReflectionMethod($class,'buildInitialPaymentPayload'))
            ->invoke($issuer,$invoice,$invoiceUuid);
        $normalized=(new \Prisma\Sif\Service\PaymentPayloadValidator())
            ->validate($initial);
        $check(($normalized['bank']??null)==='BBVA'
            && ($normalized['reference']??null)===str_repeat('R',120)
            && ($normalized['provider_ref']??null)===null);
    },
    static function() use($check,$expectRejected,$invoice,$invoiceUuid):void {
        $db=new ManualInvoiceQaFakeDb([$invoiceUuid=>$invoice]);
        $payload=['source_channel'=>'INTRANET','method'=>'TRANSFERENCIA',
            'movement_type'=>'CHARGE','allocations'=>[
                ['uuid_factura'=>$invoiceUuid,
                 'amount'=>'80.00','allocation_type'=>'INVOICE_PAYMENT'],
            ]];
        $guard=new \Prisma\Sif\Service\ManualIndependentPendingPaymentScope();
        $expectRejected(static fn()=> $guard->assertNoBypass(
            $db,$payload,false,false
        ));
        $expectRejected(static fn()=> $guard->assertNoBypass(
            $db,array_replace($payload,['source_channel'=>'SIF_API']),true,true
        ));
        $guard->assertNoBypass($db,$payload,true,true);
        $associative=$payload;
        $associative['allocations']=['forged'=>$payload['allocations'][0]];
        $expectRejected(static fn()=> $guard->assertNoBypass(
            $db,$associative,false,false
        ));
        $expectRejected(static fn()=> $guard->assertNoBypass(
            $db,$associative,true,true
        ));
        $check($db->reads===5);
    },
];
$done=0;$fail=0;$firstFailed=null;
$names=[
    'QA_PHP_SYNTAX','QA_RESGUARD','QA_OPTIONAL_MAIL',
    'QA_PENDING_POLICY','QA_PENDING_CLASSIFICATION',
    'QA_FISCAL_BUILDER','QA_INITIAL_BANK_PAYMENT','QA_PAYMENT_SCOPE',
];
if (count($checks)!==count($names)) {
    throw new \LogicException('Pure QA case roster changed without stable error codes');
}
$level=ob_get_level();
foreach($checks as $i=>$test){
    ob_start();
    try { $test(); ++$done; }
    catch(\Throwable) {
        ++$fail;
        $firstFailed ??= $names[$i];
    } finally { while(ob_get_level()>$level) ob_end_clean(); }
}
echo json_encode([
    'ok'=>$fail===0,
    'status'=>$fail===0?'BATCH_COMPLETED':'BATCH_REVIEW',
    'selected'=>count($checks),
    'processed'=>$done,
    'failed'=>$fail,
    // Stable non-sensitive code, available in the private Cron recorder.
    'error_stage'=>$firstFailed,
    'not_sent'=>0,
    'safe_to_deploy'=>false,
    'no_database'=>true,
    'no_smtp'=>true,
],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES),PHP_EOL;
exit($fail===0?0:1);
