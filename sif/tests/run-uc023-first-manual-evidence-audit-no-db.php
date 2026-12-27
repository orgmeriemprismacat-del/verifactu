<?php

declare(strict_types=1);

require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\ManualFirstFractionEvidenceAuditRecorder;

final class Uc023AuditFakePdo extends PDO
{
    public array $events = [];
    public function __construct(private bool $active = true) {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $sql, array $options = []): PDOStatement|false
    {
        if (!str_contains($sql, 'INSERT INTO sif_audit_event')) {
            throw new RuntimeException('Wrong audit writer called');
        }
        return new Uc023AuditFakeStatement($this);
    }
}
final class Uc023AuditFakeStatement extends PDOStatement
{
    public function __construct(private Uc023AuditFakePdo $db) {}
    public function execute(?array $params = null): bool
    {
        if (!is_array($params) || count($params) !== 19) {
            throw new RuntimeException('Invalid canonical SIF audit schema');
        }
        $this->db->events[] = [
            'UUID_EVENT' => $params[0],
            'ACTION' => $params[4],
            'RESULT' => $params[5],
            'RESOURCE_TYPE' => $params[6],
            'RESOURCE_ID' => $params[7],
            'SOURCE_ENVIRONMENT' => $params[8],
            'SOURCE_CHANNEL' => $params[9],
            'ACTOR_TYPE' => $params[10],
            'ACTOR_ID' => $params[11],
            'ACTOR_ROLE' => $params[12],
            'REASON_CODE' => $params[13],
            'CHANGESET_JSON' => $params[16],
        ];
        return true;
    }
}

function auditFixture(): array
{
    $digest = hash('sha256', 'synthetic approved receipt evidence');
    $invoice = '11111111-1111-4111-8111-111111111111';
    $payment = '22222222-2222-4222-8222-222222222222';
    $operation = '33333333-3333-4333-8333-333333333333';
    $evidence = '44444444-4444-4444-8444-444444444444';
    return [
        [
            'status' => 'VALIDATED_FISCAL_PAYLOAD_NOT_ISSUED',
            'requires_atomic_issuer' => true,
            'evidence_id' => $evidence, 'evidence_sha256' => $digest,
            'invoice_payload' => [
                'idempotency_key' => 'SIF|ISSUE|FIRST-MANUAL',
                'type' => 'F1', 'source_channel' => 'INTRANET',
                'uuid_operation' => $operation,
                'totals' => ['total' => '40.00'],
                'relations' => [['source_type' => 'INSCRIPCIO', 'source_id' => 10]],
                'payment' => [
                    'idempotency_key' => 'PAYMENT|SIF|ISSUE|FIRST-MANUAL',
                    'source_channel' => 'INTRANET', 'movement_type' => 'CHARGE',
                    'allocation_type' => 'INSTALLMENT_PAYMENT',
                    'method' => 'TRANSFERENCIA', 'reference' => 'BANK-UC023-100',
                    'amount' => '40.00',
                ],
            ],
        ],
        [
            'ok' => true, 'idempotency_reused' => false,
            'uuid_factura' => $invoice, 'uuid_payment' => $payment,
            'evidence_id' => $evidence, 'evidence_sha256' => $digest,
        ],
        [
            'request_id' => '55555555-5555-4555-8555-555555555555',
            'actor_id' => 'sif-internal-accounting',
            'actor_role' => 'FACTURACIO',
            'roles' => ['FACTURACIO'],
            'authenticated_internal' => true,
        ],
    ];
}
function auditRun(?callable $mutate = null, bool $active = true): array
{
    [$prepared,$issued,$actor] = auditFixture();
    if ($mutate !== null) $mutate($prepared,$issued,$actor);
    $db = new Uc023AuditFakePdo($active);
    $id = (new ManualFirstFractionEvidenceAuditRecorder())->append(
        $db, $prepared, $issued, $actor, 'test'
    );
    return [$db->events,$id];
}
function auditReject(callable $fn,array $expectedCodes=[403,409]): void
{
    try { $fn(); } catch (SifException $e) {
        if (in_array($e->getCode(), $expectedCodes, true)) return;
        throw $e;
    }
    throw new RuntimeException('Untrusted first F1 audit was accepted');
}
$roleKeys=['SIF_INVOICE_ISSUE_WRITE_ROLES','SIF_INSTALLMENT_PAYMENT_WRITE_ROLES'];
$originalRoles=[];
foreach($roleKeys as $key){$originalRoles[$key]=getenv($key);putenv($key.'=FACTURACIO');}
$passed=$failed=0;
function auditCheck(string $title,callable $fn):void
{
    global $passed,$failed;
    try{$fn();++$passed;echo "PASS $title\n";}
    catch(Throwable $e){++$failed;fwrite(STDERR,"FAIL $title: ".$e->getMessage()."\n");}
}
auditCheck('one canonical fiscal audit event binds signed receipt to payment',static function():void {
    [$events,$id]=auditRun();
    if(count($events)!==1||$events[0]['UUID_EVENT']!==$id
        ||preg_match('/^[0-9a-f-]{36}$/D',$id)!==1)throw new RuntimeException('No canonical audit event');
    $event=$events[0];$c=json_decode($event['CHANGESET_JSON'],true,512,JSON_THROW_ON_ERROR);
    if($event['REASON_CODE']!=='UC023_FIRST_MANUAL_F1'
        ||$event['RESULT']!=='SUCCEEDED'
        ||$event['SOURCE_ENVIRONMENT']!=='TEST'
        ||$event['RESOURCE_ID']!=='22222222-2222-4222-8222-222222222222'
        ||$c['amount']!=='40.00'||$c['inscription_id']!==10
        ||$c['uuid_operation']!=='33333333-3333-4333-8333-333333333333'
        ||$c['receipt_reference_hash']!==hash('sha256','BANK-UC023-100')
        ||str_contains(json_encode($event),'BANK-UC023-100'))throw new RuntimeException('Audit missing immutable binding or leaks bank reference');
});
auditCheck('internal actor is verified before opening a fiscal transaction', static function():void {
    [$prepared,$issued,$actor]=auditFixture();
    $meta=(new ManualFirstFractionEvidenceAuditRecorder())->requireAuthorizedActor($actor,'test');
    if ($meta['environment']!=='TEST' || $meta['request_id']!==$actor['request_id']
        || $meta['actor_id']!==$actor['actor_id'] || $meta['actor_role']!=='FACTURACIO') {
        throw new RuntimeException('Actor preauthorization did not preserve exact SIF identity');
    }
});
auditCheck('invalid actor is refused by preflight without any PDO', static function():void {
    [$prepared,$issued,$actor]=auditFixture();$actor['authenticated_internal']=false;
    auditReject(static fn()=>(new ManualFirstFractionEvidenceAuditRecorder())->requireAuthorizedActor($actor,'test'));
});
auditCheck('production is refused by actor preflight before any PDO', static function():void {
    [$prepared,$issued,$actor]=auditFixture();
    auditReject(static fn()=>(new ManualFirstFractionEvidenceAuditRecorder())->requireAuthorizedActor($actor,'production'),[503]);
});
auditCheck('no transaction cannot append audit',static fn()=>auditReject(static fn()=>auditRun(null,false)));
$mutations=[
    'unverified actor'=>static function(&$p,&$i,&$a){$a['authenticated_internal']=false;},
    'unknown actor'=>static function(&$p,&$i,&$a){$a['actor_id']='';},
    'untrusted role'=>static function(&$p,&$i,&$a){$a['actor_role']="ROLE\nBAD";},
    'invalid request correlation'=>static function(&$p,&$i,&$a){$a['request_id']='not-a-uuid';},
    'unapproved prepared status'=>static function(&$p,&$i,&$a){$p['status']='PREPARED';},
    'unsigned evidence'=>static function(&$p,&$i,&$a){unset($p['evidence_sha256']);},
    'changed issued evidence'=>static function(&$p,&$i,&$a){$i['evidence_sha256']=str_repeat('f',64);},
    'changed fiscal invoice'=>static function(&$p,&$i,&$a){$i['uuid_factura']='not-a-uuid';},
    'idempotent replay'=>static function(&$p,&$i,&$a){$i['idempotency_reused']=true;},
    'wrong installment amount'=>static function(&$p,&$i,&$a){$p['invoice_payload']['payment']['amount']='40.01';},
    'wrong economic identity'=>static function(&$p,&$i,&$a){$p['invoice_payload']['payment']['idempotency_key']='OTHER';},
    'fiscal DS_ORDER forged'=>static function(&$p,&$i,&$a){$p['invoice_payload']['payment']['ds_order']='FAKE';},
    'Redsys channel'=>static function(&$p,&$i,&$a){$p['invoice_payload']['payment']['method']='REDSYS';},
    'foreign source type'=>static function(&$p,&$i,&$a){$p['invoice_payload']['source_channel']='REDSYS';},
    'changed installment assignment'=>static function(&$p,&$i,&$a){$p['invoice_payload']['payment']['allocation_type']='INVOICE_PAYMENT';},
];
foreach($mutations as $title=>$change){
    auditCheck('reject '.$title,static function()use($change):void{
        auditReject(static fn()=>auditRun($change));
    });
}
auditCheck('role admitted in both configured write permissions may issue',static function():void{
    [$p,$i,$actor]=auditFixture();
    $actor['roles']=['FACTURACIO','LECTURA'];
    $result=(new ManualFirstFractionEvidenceAuditRecorder())->requireAuthorizedActor($actor,'test');
    if($result['actor_role']!=='FACTURACIO')throw new RuntimeException('Wrong write role');
});
auditCheck('read-only role cannot issue even with authenticated_internal',static function():void{
    [$p,$i,$actor]=auditFixture();
    $actor['actor_role']='CONSULTA';
    auditReject(static fn()=>(new ManualFirstFractionEvidenceAuditRecorder())->requireAuthorizedActor($actor,'test'));
});
auditCheck('empty invoice write list blocks manual F1 before PDO',static function():void{
    putenv('SIF_INVOICE_ISSUE_WRITE_ROLES');
    try{[$p,$i,$actor]=auditFixture();
        auditReject(static fn()=>(new ManualFirstFractionEvidenceAuditRecorder())->requireAuthorizedActor($actor,'test'));
    }finally{putenv('SIF_INVOICE_ISSUE_WRITE_ROLES=FACTURACIO');}
});
auditCheck('empty installment write list blocks manual F1 before PDO',static function():void{
    putenv('SIF_INSTALLMENT_PAYMENT_WRITE_ROLES');
    try{[$p,$i,$actor]=auditFixture();
        auditReject(static fn()=>(new ManualFirstFractionEvidenceAuditRecorder())->requireAuthorizedActor($actor,'test'));
    }finally{putenv('SIF_INSTALLMENT_PAYMENT_WRITE_ROLES=FACTURACIO');}
});
auditCheck('actor authorized only for issuing invoices cannot register CHARGE',static function():void{
    putenv('SIF_INSTALLMENT_PAYMENT_WRITE_ROLES=ALTRE');
    try{[$p,$i,$actor]=auditFixture();
        auditReject(static fn()=>(new ManualFirstFractionEvidenceAuditRecorder())->requireAuthorizedActor($actor,'test'));
    }finally{putenv('SIF_INSTALLMENT_PAYMENT_WRITE_ROLES=FACTURACIO');}
});
auditCheck('missing signed role list cannot authorize manual F1',static function():void{
    [$p,$i,$actor]=auditFixture();
    unset($actor['roles']);
    auditReject(static fn()=>(new ManualFirstFractionEvidenceAuditRecorder())->requireAuthorizedActor($actor,'test'));
});
auditCheck('roles envelope cannot contradict selected write role',static function():void{
    [$p,$i,$actor]=auditFixture();
    $actor['roles']=['CONSULTA'];
    auditReject(static fn()=>(new ManualFirstFractionEvidenceAuditRecorder())->requireAuthorizedActor($actor,'test'));
});
auditCheck('malformed roles envelope cannot authorize fiscal writer',static function():void{
    [$p,$i,$actor]=auditFixture();
    $actor['roles']='FACTURACIO';
    auditReject(static fn()=>(new ManualFirstFractionEvidenceAuditRecorder())->requireAuthorizedActor($actor,'test'));
});
auditCheck('noncanonical lowercase selected role is not accepted',static function():void{
    [$p,$i,$actor]=auditFixture();$actor['actor_role']='facturacio';
    auditReject(static fn()=>(new ManualFirstFractionEvidenceAuditRecorder())->requireAuthorizedActor($actor,'test'));
});
auditCheck('configured comma-separated roles are trimmed and normalized',static function():void{
    putenv('SIF_INVOICE_ISSUE_WRITE_ROLES=ADMIN, FACTURACIO');
    putenv('SIF_INSTALLMENT_PAYMENT_WRITE_ROLES=FACTURACIO, CONTROL');
    try{[$p,$i,$actor]=auditFixture();
        $res=(new ManualFirstFractionEvidenceAuditRecorder())->requireAuthorizedActor($actor,'test');
        if($res['actor_role']!=='FACTURACIO')throw new RuntimeException('Configured roles ignored');
    }finally{
        putenv('SIF_INVOICE_ISSUE_WRITE_ROLES=FACTURACIO');
        putenv('SIF_INSTALLMENT_PAYMENT_WRITE_ROLES=FACTURACIO');
    }
});
auditCheck('production cannot append a first-manual audit',static function():void{
    [$p,$i,$a]=auditFixture();
    $db=new Uc023AuditFakePdo();
    auditReject(static fn()=>(new ManualFirstFractionEvidenceAuditRecorder())
        ->append($db,$p,$i,$a,'production'),[503]);
    if($db->events!==[])throw new RuntimeException('Audit was appended in PROD');
});
printf("UC023 first manual immutable evidence audit: %d PASS / %d FAIL\n",$passed,$failed);
foreach($originalRoles as $key=>$value) {
    if($value===false)putenv($key);
    else putenv($key.'='.$value);
}
exit($failed===0 && $passed===31 ? 0 : 1);
