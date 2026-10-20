<?php

declare(strict_types=1);

require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\ManualFirstFractionEvidenceAuditRecorder;

final class Uc023AuditSpyRepository extends SifAuditEventRepository
{
    public array $events = [];
    public function __construct() {}
    public function append(PDO $db, array $event): string
    {
        $this->events[] = $event;
        return 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    }
}
final class Uc023AuditFakePdo extends PDO
{
    public function __construct(private bool $active = true) {}
    public function inTransaction(): bool { return $this->active; }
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
            'authenticated_internal' => true,
        ],
    ];
}
function auditRun(?callable $mutate = null, bool $active = true): array
{
    [$prepared,$issued,$actor] = auditFixture();
    if ($mutate !== null) $mutate($prepared,$issued,$actor);
    $repo = new Uc023AuditSpyRepository();
    $id = (new ManualFirstFractionEvidenceAuditRecorder($repo))->append(
        new Uc023AuditFakePdo($active), $prepared, $issued, $actor, 'test'
    );
    return [$repo->events,$id];
}
function auditReject(callable $fn): void
{
    try { $fn(); } catch (SifException $e) {
        if (in_array($e->getCode(), [403,409], true)) return;
        throw $e;
    }
    throw new RuntimeException('Untrusted first F1 audit was accepted');
}
$passed=$failed=0;
function auditCheck(string $title,callable $fn):void
{
    global $passed,$failed;
    try{$fn();++$passed;echo "PASS $title\n";}
    catch(Throwable $e){++$failed;fwrite(STDERR,"FAIL $title: ".$e->getMessage()."\n");}
}
auditCheck('one canonical fiscal audit event binds signed receipt to payment',static function():void {
    [$events,$id]=auditRun();
    if(count($events)!==1||$id!=='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa')throw new RuntimeException('No durable event');
    $event=$events[0];$c=$event['changeset'];
    if($event['reason_code']!=='UC023_FIRST_MANUAL_F1'
        ||$event['result']!=='SUCCEEDED'
        ||$event['source_environment']!=='TEST'
        ||$event['resource_id']!=='22222222-2222-4222-8222-222222222222'
        ||$c['amount']!=='40.00'||$c['inscription_id']!==10
        ||$c['uuid_operation']!=='33333333-3333-4333-8333-333333333333'
        ||$c['receipt_reference_hash']!==hash('sha256','BANK-UC023-100')
        ||str_contains(json_encode($event),'BANK-UC023-100'))throw new RuntimeException('Audit missing immutable binding or leaks bank reference');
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
auditCheck('production cannot append a first-manual audit',static function():void{
    [$p,$i,$a]=auditFixture();
    $spy=new Uc023AuditSpyRepository();
    auditReject(static fn()=>(new ManualFirstFractionEvidenceAuditRecorder($spy))
        ->append(new Uc023AuditFakePdo(),$p,$i,$a,'production'));
    if($spy->events!==[])throw new RuntimeException('Audit was appended in PROD');
});
printf("UC023 first manual immutable evidence audit: %d PASS / %d FAIL\n",$passed,$failed);
exit($failed===0 && $passed===18 ? 0 : 1);
