<?php

declare(strict_types=1);

require dirname(__DIR__,2).'/src/autoload.php';

use Prisma\Sif\Service\LateDiscountExternalRefundAttestation as Attestation;

final class Uc090BankProofFakeDb extends PDO
{
    public bool $locked = true;
    public array $rows = [];
    public int $selects = 0;
    public function __construct() {}
    public function inTransaction(): bool {return $this->locked;}
    public function prepare(string $query, array $options=[]): PDOStatement|false
    {
        if (!str_contains($query,'FROM uc090_refund_attested_confirmation')
            || !str_contains($query,'FOR UPDATE')) throw new LogicException('Must read immutable bank proof FOR UPDATE.');
        ++$this->selects;
        return new Uc090BankProofFakeStmt($this);
    }
}
final class Uc090BankProofFakeStmt extends PDOStatement
{
    public function __construct(private Uc090BankProofFakeDb $db) {}
    public function execute(?array $params=null): bool
    {
        if ($params!==['UC090-CAS-12345']) throw new LogicException('Wrong case bank proof query.');
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->db->rows;
    }
}

$case='UC090-CAS-12345';
$request='22222222-2222-4222-8222-222222222222';
$keypair=sodium_crypto_sign_keypair();
$private=sodium_crypto_sign_secretkey($keypair);
$settings=['environment'=>'development','key_id'=>'KEY-UC090-1',
    'public_key_hex'=>bin2hex(sodium_crypto_sign_publickey($keypair)),
    'approved_verifiers'=>['VERIFY-BANK-1']];
$values=[
    'version'=>'UC090-EXTERNAL-REFUND-V1',
    'environment'=>'development',
    'evidence_id'=>'11111111-1111-4111-8111-111111111111',
    'case_id'=>$case,
    'settlement_request_id'=>$request,
    'payer_party_key'=>'verified-receipt-'.str_repeat('a',64),
    'source_fingerprint'=>str_repeat('b',64),
    'choice_payload_hash'=>str_repeat('c',64),
    'invoice_uuid'=>'33333333-3333-4333-8333-333333333333',
    'source_enrollment_id'=>17,
    'external_source'=>'BANK_STATEMENT_VERIFIED',
    'external_reference'=>'BBVA-UC090-BANK-1',
    'amount'=>'20.00',
    'movement_date'=>'2026-10-20 13:45:00',
    'bank_name'=>'BBVA',
    'payer_account_proof_sha256'=>str_repeat('d',64),
    'bank_receipt_sha256'=>str_repeat('e',64),
    'verified_by'=>'VERIFY-BANK-1',
    'verified_at'=>'2026-10-20 14:00:00',
];
$canonical=json_encode($values,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
$domain="UC090\0EXTERNAL_REFUND\0";
$hash=hash('sha256',$domain.$canonical);
$signature=bin2hex(sodium_crypto_sign_detached($domain.$canonical,$private));
$row=[
    'EVIDENCE_ID'=>$values['evidence_id'],
    'CASE_ID'=>$case,
    'SETTLEMENT_REQUEST_ID'=>$request,
    'EXTERNAL_REFERENCE'=>$values['external_reference'],
    'ENVIRONMENT'=>'development','KEY_ID'=>'KEY-UC090-1',
    'STATUS'=>'CONFIRMED','EVIDENCE_JSON'=>$canonical,
    'EVIDENCE_HASH'=>$hash,'EXTERNAL_SIGNATURE'=>$signature,
    'BANK_RECEIPT_SHA256'=>$values['bank_receipt_sha256'],
    'PAYER_ACCOUNT_PROOF_SHA256'=>$values['payer_account_proof_sha256'],
];
$db=new Uc090BankProofFakeDb();$db->rows=[$row];
$service=new Attestation();$n=0;
$ok=static function(bool $success,string $why)use(&$n):void{
    if(!$success)throw new RuntimeException('UC090 locked signed bank source: '.$why);
    ++$n;
};
$deny=static function(callable $attempt,string $why)use($ok):void{
    try{$attempt();}catch(DomainException|LogicException|InvalidArgumentException|JsonException $ex){
        $ok(true,$why);return;
    }
    throw new RuntimeException('UC090 expected denial: '.$why);
};
$proof=$service->locked($db,$case,$request,$settings);
$ok($proof['hash']===$hash,'correct signed evidence hash');
$ok($proof['signature']===$signature,'correct external signature');
$ok($proof['values']===$values,'full signed bank evidence immutable');
$ok($db->selects===1,'exactly one locked source');
$db->locked=false;
$deny(fn()=>$service->locked($db,$case,$request,$settings),'caller transaction missing');
$db->locked=true;
$test=static function(array $mutated,string $why)use($db,$row,$service,$case,$request,$settings,$deny):void{
    $db->rows=[array_replace($row,$mutated)];
    $deny(fn()=>$service->locked($db,$case,$request,$settings),$why);
};
$test(['CASE_ID'=>'UC090-OTHER-CASE'],'wrong case');
$test(['SETTLEMENT_REQUEST_ID'=>'44444444-4444-4444-8444-444444444444'],'wrong business request');
$test(['KEY_ID'=>'ANOTHER-KEY'],'signer rotation without attested key');
$test(['STATUS'=>'PENDING'],'unconfirmed external transfer');
$test(['ENVIRONMENT'=>'production'],'cross-environment transfer');
$test(['EVIDENCE_JSON'=>'{}'],'tampered bank facts');
$test(['EVIDENCE_HASH'=>str_repeat('0',64)],'altered receipt digest');
$test(['EXTERNAL_SIGNATURE'=>str_repeat('0',128)],'invalid external signature');
$test(['EXTERNAL_REFERENCE'=>'BBVA-FOREIGN'],'different bank reference');
$test(['BANK_RECEIPT_SHA256'=>str_repeat('0',64)],'bank custody mismatch');
$test(['PAYER_ACCOUNT_PROOF_SHA256'=>str_repeat('0',64)],'refund beneficiary evidence mismatch');
$test(['EVIDENCE_ID'=>'44444444-4444-4444-8444-444444444444'],'attested evidence identity mismatch');
$db->rows=[];
$deny(fn()=>$service->locked($db,$case,$request,$settings),'missing confirmed evidence');
$db->rows=[$row,$row];
$deny(fn()=>$service->locked($db,$case,$request,$settings),'ambiguous multiple external confirmations');
$db->rows=[$row];
$deny(fn()=>$service->locked($db,'UC090-OTHER-CASE',$request,$settings),'foreign caller case');
$deny(fn()=>$service->locked($db,$case,'44444444-4444-4444-8444-444444444444',$settings),'foreign caller request');
$ok($service->locked($db,$case,$request,$settings)['hash']===$hash,'valid snapshot remains immutable');
echo "$n PASS / 0 FAIL\n";
