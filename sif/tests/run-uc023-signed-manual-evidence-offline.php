<?php

declare(strict_types=1);

// Pure attestation format and locked reader tests. No MySQL, HTTP, SMTP or signing API.
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualFirstFractionSignedEvidenceSource;

final class Uc023LockedEvidencePdo extends PDO {
    public function __construct(private bool $active = true) {}
    public function inTransaction(): bool { return $this->active; }
}

const UC023_SIGNED_KEY_ID = 'uc023-offline-fixture-v1';
const UC023_SIGNED_KEY = '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';
function uc023SignedFixture(): array {
    return [
        'version' => 'UC023-MANUAL-RECEIPT-v1',
        'key_id' => UC023_SIGNED_KEY_ID,
        'environment' => 'test',
        'status' => 'CONFIRMED',
        'provenance' => 'BANK_RECONCILIATION',
        'uuid_operation' => '11111111-1111-4111-8111-111111111111',
        'inscription_id' => 10, 'idpag' => 15,
        'reference' => 'BANK-RECEIPT-0001', 'method' => 'TRANSFERENCIA',
        'source_channel' => 'INTRANET', 'amount' => '40.00',
        'movement_date' => '2026-10-19', 'bank' => 'BANC',
        'evidence_id' => '22222222-2222-4222-8222-222222222222',
        'evidence_sha256' => hash('sha256', 'isolated bank evidence fixture'),
        'verified_by' => 'external-bank-reconciliation',
        'verified_at' => '2026-10-19 10:01:02',
    ];
}
function uc023SignEvidence(array $row): array {
    $row['mac'] = hash_hmac('sha256', ManualFirstFractionSignedEvidenceSource::canonicalMessage($row), hex2bin(UC023_SIGNED_KEY));
    return $row;
}
function uc023SignedRead(array $row, bool $active = true, int $id = 10, string $reference = 'BANK-RECEIPT-0001'): array {
    $reader = static function(PDO $db, int $insc, string $ref) use ($row): array {
        if (!$db->inTransaction() || $insc < 1 || $ref === '') throw new RuntimeException('Reader is not locked');
        return $row;
    };
    $service = new ManualFirstFractionSignedEvidenceSource($reader, UC023_SIGNED_KEY_ID, UC023_SIGNED_KEY,
        '11111111-1111-4111-8111-111111111111', 'test');
    return $service->asLoader()(new Uc023LockedEvidencePdo($active), $id, $reference);
}
function uc023MustReject(callable $fn): void {
    try { $fn(); } catch (SifException $e) { if ($e->getCode() === 409 || $e->getCode() === 503) return; throw $e; }
    throw new RuntimeException('Expected fail-closed signed evidence refusal');
}
$passed = $failed = 0;
function uc023CheckEvidence(string $name, callable $fn): void {
    global $passed,$failed;
    try {$fn();++$passed;echo "PASS $name\n";}
    catch(Throwable $e){++$failed;fwrite(STDERR,"FAIL $name: {$e->getMessage()}\n");}
}
uc023CheckEvidence('signed BANK_RECONCILIATION binds operation and source', static function():void {
    $r=uc023SignedRead(uc023SignEvidence(uc023SignedFixture()));
    if ($r['uuid_operation'] !== '11111111-1111-4111-8111-111111111111' || $r['idpag'] !== 15 || $r['bank'] !== 'BANC') throw new RuntimeException('Wrong bound evidence');
    if (isset($r['mac']) || isset($r['verified_by']) || isset($r['key_id'])) throw new RuntimeException('Leaked attestation metadata');
});
uc023CheckEvidence('signed accounting source and manual method without bank', static function():void {
    $x=uc023SignedFixture();$x['provenance']='ACCOUNTING_RECEIPT_VERIFIED';$x['method']='MANUAL';$x['bank']=null;
    if(uc023SignedRead(uc023SignEvidence($x))['method']!=='MANUAL')throw new RuntimeException('No valid manual scope');
});
uc023CheckEvidence('signature is deterministic across source field order', static function():void {
    $a=uc023SignedFixture();$b=array_reverse($a,true);
    if(ManualFirstFractionSignedEvidenceSource::canonicalMessage($a)!==ManualFirstFractionSignedEvidenceSource::canonicalMessage($b))throw new RuntimeException('Canonical order changed');
});
uc023CheckEvidence('source reader must be inside existing SIF transaction', static fn()=>uc023MustReject(static fn()=>uc023SignedRead(uc023SignEvidence(uc023SignedFixture()),false)));
uc023CheckEvidence('locked source cannot prove a different matrícula', static fn()=>uc023MustReject(static fn()=>uc023SignedRead(uc023SignEvidence(uc023SignedFixture()),true,11)));
uc023CheckEvidence('locked source cannot prove another receipt reference', static fn()=>uc023MustReject(static fn()=>uc023SignedRead(uc023SignEvidence(uc023SignedFixture()),true,10,'OTHER')));
uc023CheckEvidence('tampering after attestation cannot pass MAC', static function():void {$x=uc023SignEvidence(uc023SignedFixture());$x['amount']='41.00';uc023MustReject(static fn()=>uc023SignedRead($x));});
uc023CheckEvidence('wrong MAC cannot pass', static function():void {$x=uc023SignEvidence(uc023SignedFixture());$x['mac']=str_repeat('a',64);uc023MustReject(static fn()=>uc023SignedRead($x));});
uc023CheckEvidence('missing MAC cannot pass', static function():void {$x=uc023SignedFixture();uc023MustReject(static fn()=>uc023SignedRead($x));});
$changes = [
    'unconfirmed' => ['status','PENDING'],
    'browser provenance' => ['provenance','BROWSER'],
    'foreign operation' => ['uuid_operation','33333333-3333-4333-8333-333333333333'],
    'malformed operation UUID' => ['uuid_operation','bad'],
    'zero IDPAG' => ['idpag',0],
    'float IDPAG' => ['idpag',15.0],
    'foreign reference control character' => ['reference',"BANK\nBcc:example"],
    'redsys method' => ['method','REDSYS'],
    'foreign source channel' => ['source_channel','WEB'],
    'negative amount' => ['amount','-40.00'],
    'subcent amount' => ['amount','40.001'],
    'zero receipt' => ['amount','0.00'],
    'invalid calendar date' => ['movement_date','2026-02-31'],
    'missing transfer bank' => ['bank',null],
    'bank header injection' => ['bank',"BANC\r\nBcc:"],
    'source digest nonhex' => ['evidence_sha256','NOT_A_SHA'],
    'unknown evidence UUID' => ['evidence_id','invalid'],
    'missing verification authority' => ['verified_by',''],
    'impossible verifier date' => ['verified_at','2026-13-32 01:02:03'],
    'wrong key rotation ID' => ['key_id','another-key'],
    'different signed environment' => ['environment','preproduction'],
    'wrong attestation version' => ['version','UC023-v0'],
];
foreach($changes as $name=>[$field,$value]){
    uc023CheckEvidence('reject '.$name,static function() use($field,$value):void{
        $row=uc023SignedFixture();$row[$field]=$value;
        uc023MustReject(static fn()=>uc023SignedRead(uc023SignEvidence($row)));
    });
}
uc023CheckEvidence('source SQL failure is sanitized and cannot authorize F1',static function():void {
    $service=new ManualFirstFractionSignedEvidenceSource(
        static function(): array { throw new RuntimeException('private SQL and bank details'); },
        UC023_SIGNED_KEY_ID, UC023_SIGNED_KEY,
        '11111111-1111-4111-8111-111111111111', 'test'
    );
    try { $service->loadLocked(new Uc023LockedEvidencePdo(),10,'BANK-RECEIPT-0001'); }
    catch(SifException $e) {
        if ($e->getCode()===503 && !str_contains($e->getMessage(),'private SQL')) return;
        throw $e;
    }
    throw new RuntimeException('Unsafe source error escape');
});
uc023CheckEvidence('bad verification key configuration never falls back',static function():void {
    try{new ManualFirstFractionSignedEvidenceSource(static fn()=>[],UC023_SIGNED_KEY_ID,'weak','11111111-1111-4111-8111-111111111111','test');throw new RuntimeException('accepted weak key');}
    catch(InvalidArgumentException){}
});
uc023CheckEvidence('environment factory remains OFF without opt-in',static function():void {
    $before=getenv('SIF_UC023_MANUAL_ATTESTATION_READER_ENABLED');
    putenv('SIF_UC023_MANUAL_ATTESTATION_READER_ENABLED');
    try {
        uc023MustReject(static fn()=>ManualFirstFractionSignedEvidenceSource::fromEnvironment(static fn()=>[], '11111111-1111-4111-8111-111111111111'));
    } finally {
        if($before===false)putenv('SIF_UC023_MANUAL_ATTESTATION_READER_ENABLED');
        else putenv('SIF_UC023_MANUAL_ATTESTATION_READER_ENABLED='.$before);
    }
});
printf("UC023 signed attestation source: %d PASS / %d FAIL\n",$passed,$failed);
exit($failed===0 && $passed===34 ? 0 : 1);
