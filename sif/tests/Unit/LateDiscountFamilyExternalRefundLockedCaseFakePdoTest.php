<?php

declare(strict_types=1);

require dirname(__DIR__,2).'/src/autoload.php';

use Prisma\Sif\Service\LateDiscountFamilyData as Family;
use Prisma\Sif\Service\LateDiscountFamilyExternalRefundAttestation as Attestation;

final class FamilyBankRow extends PDOStatement
{
    public function __construct(private FamilyBankFake $db, private string $sql) {}
    public function execute(?array $params=null):bool
    {
        if(!str_contains($this->sql,'FROM uc090_family_refund_attestation')
            ||!str_contains($this->sql,'FOR UPDATE')
            ||$params!==[$this->db->case])throw new RuntimeException('Missing locked bank case selector');
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->db->rows;}
}
final class FamilyBankFake extends PDO
{
    public bool $active=true;
    public array $rows=[];
    public string $case;
    public function __construct(){}
    public function inTransaction():bool{return $this->active;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{return new FamilyBankRow($this,$query);}
}
$case='UC090.FAMILY.'.str_repeat('a',64);
$request='22222222-2222-4222-8222-222222222222';
$values=[
 'version'=>'UC090-FAMILY-EXTERNAL-REFUND-V1','environment'=>'development',
 'evidence_id'=>'11111111-1111-4111-8111-111111111111','case_id'=>$case,
 'settlement_request_id'=>$request,
 'payer_party_key'=>'verified-receipt-'.str_repeat('b',64),
 'plan_hash'=>str_repeat('c',64),'amount'=>'20.00',
 'movement_date'=>'2026-10-27 10:00:00','external_source'=>'BANK_STATEMENT_VERIFIED',
 'external_reference'=>'BANK-REF-20261027-A','bank_name'=>'BANK_QA',
 'payer_account_proof_sha256'=>str_repeat('d',64),
 'bank_receipt_sha256'=>str_repeat('e',64),
 'verified_by'=>'independent-bank-qa','verified_at'=>'2026-10-27 11:00:00',
];
$keypair=sodium_crypto_sign_keypair();
$key=sodium_crypto_sign_secretkey($keypair);
$config=['environment'=>'development','key_id'=>'bank-provider-qa',
 'public_key_hex'=>bin2hex(sodium_crypto_sign_publickey($keypair)),
 'approved_verifiers'=>['independent-bank-qa']];
$json=Family::json($values);$domain="UC090\0FAMILY_EXTERNAL_REFUND\0";
$row=['CASE_ID'=>$case,'SETTLEMENT_REQUEST_ID'=>$request,
 'STATUS'=>'CONFIRMED','ENVIRONMENT'=>'development','KEY_ID'=>$config['key_id'],
 'EVIDENCE_JSON'=>$json,'EVIDENCE_HASH'=>hash('sha256',$domain.$json),
 'EXTERNAL_SIGNATURE'=>bin2hex(sodium_crypto_sign_detached($domain.$json,$key)),
 'EVIDENCE_ID'=>$values['evidence_id'],'EXTERNAL_REFERENCE'=>$values['external_reference']];
$db=new FamilyBankFake();$db->case=$case;$db->rows=[$row];$subject=new Attestation();
$n=0;
$ok=static function(bool $pass,string $label)use(&$n):void{
 if(!$pass)throw new RuntimeException('UC090 family attested case '.$label);++$n;
};
$deny=static function(Closure $call,string $label)use($ok):void{
 try{$call();}catch(DomainException|LogicException|RuntimeException){$ok(true,$label);return;}
 throw new RuntimeException('UC090 expected rejection '.$label);
};
$good=$subject->locked($db,$case,$request,$config);
$ok($good['values']===$values,'original signed case approved');
$ok($good['hash']===$row['EVIDENCE_HASH'],'signed hash bound to selected case');
$ok($subject->locked($db,$case,$request,$config)['hash']===$good['hash'],'same request replay');
$wrong=$row;$wrong['CASE_ID']='UC090.FAMILY.'.str_repeat('f',64);$db->rows=[$wrong];
$deny(fn()=>$subject->locked($db,$case,$request,$config),'foreign stored row case denied');
$wrong=$row;$wrong['SETTLEMENT_REQUEST_ID']='33333333-3333-4333-8333-333333333333';$db->rows=[$wrong];
$deny(fn()=>$subject->locked($db,$case,$request,$config),'foreign settlement request denied');
$wrong=$row;$wrong['EVIDENCE_HASH']=str_repeat('0',64);$db->rows=[$wrong];
$deny(fn()=>$subject->locked($db,$case,$request,$config),'changed original digest denied');
$wrong=$row;$wrong['EXTERNAL_REFERENCE']='DIFFERENT-BANK-REF';$db->rows=[$wrong];
$deny(fn()=>$subject->locked($db,$case,$request,$config),'changed bank ref denied');
$db->rows=[$row,$row];
$deny(fn()=>$subject->locked($db,$case,$request,$config),'ambiguous bank case denied');
$db->rows=[$row];$db->active=false;
$deny(fn()=>$subject->locked($db,$case,$request,$config),'no SIF transaction denied');
echo "$n PASS / 0 FAIL\n";
