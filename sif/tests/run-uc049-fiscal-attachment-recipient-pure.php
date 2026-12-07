<?php

declare(strict_types=1);

namespace Prisma\Sif\Exception {
    final class SifException extends \RuntimeException {
        public static function conflict(string $s): self { return new self($s,409); }
        public static function validation(string $s): self { return new self($s,422); }
        public static function unavailable(string $s): self { return new self($s,503); }
    }
}
namespace {
    require dirname(__DIR__) . '/src/Service/Uc049FiscalContactEvidenceReader.php';
    require dirname(__DIR__) . '/src/Service/Uc049FiscalAttachmentRecipientGuard.php';
    use Prisma\Sif\Service\Uc049FiscalAttachmentRecipientGuard as Guard;
    use Prisma\Sif\Exception\SifException;
    $uuid='11111111-2222-4333-8444-555555555555';
    $email='billing@example.test';
    $billing=['name'=>'Rao Social','nif'=>'B12345678','email'=>$email];
    $row=['UUID_FACTURA'=>$uuid,'ESTAT_FACTURA'=>'ISSUED','BILLING_EMAIL'=>$email,
        'BILLING_NOM_RAO'=>'Rao Social','BILLING_NIF_CIF'=>'B12345678'];
    $frozen=['invoice'=>['uuid_factura'=>$uuid,'invoice_status'=>'ISSUED'],
        'record'=>['record_type'=>'ALTA','hash'=>str_repeat('a',64)],
        'payload'=>['billing'=>$billing]];
    $passed=0;$failed=0;
    $accept=static function(array $r,array $f,string $u,string $to,string $name)use(&$passed,&$failed):void{
        try{Guard::assertMatches($r,$f,$u,$to);++$passed;echo "PASS $name\n";}
        catch(\Throwable $e){++$failed;echo "FAIL $name: ".$e->getMessage()."\n";}
    };
    $reject=static function(array $r,array $f,string $u,string $to,string $name)use(&$passed,&$failed):void{
        try{Guard::assertMatches($r,$f,$u,$to);++$failed;echo "FAIL $name: allowed\n";}
        catch(SifException $e){if($e->getCode()===409){++$passed;echo "PASS $name\n";}else{++$failed;echo "FAIL $name: wrong code\n";}}
        catch(\Throwable $e){++$failed;echo "FAIL $name: unexpected ".$e::class."\n";}
    };
    $accept($row,$frozen,$uuid,$email,'exact fiscal recipient');
    $accept($row,$frozen,$uuid,'BILLING@example.test','case-folded fiscal email');
    $reject($row,$frozen,$uuid,'payer@example.test','commercial payer != fiscal contact');
    $reject($row,$frozen,$uuid,'victim@example.test','other student != fiscal contact');
    $reject(array_replace($row,['BILLING_EMAIL'=>'other@example.test']),$frozen,$uuid,$email,'mutable invoice email drift');
    $reject($row,array_replace_recursive($frozen,['payload'=>['billing'=>['email'=>'other@example.test']]]),$uuid,$email,'immutable ALTA email drift');
    $reject(array_replace($row,['BILLING_NOM_RAO'=>'Other Company']),$frozen,$uuid,$email,'mutable fiscal name drift');
    $reject(array_replace($row,['BILLING_NIF_CIF'=>'B99999999']),$frozen,$uuid,$email,'mutable fiscal NIF drift');
    $reject($row,array_replace_recursive($frozen,['payload'=>['billing'=>['nif'=>'B99999999']]]),$uuid,$email,'frozen fiscal NIF drift');
    $reject(array_replace($row,['ESTAT_FACTURA'=>'DRAFT']),$frozen,$uuid,$email,'unissued current invoice');
    $reject($row,array_replace_recursive($frozen,['invoice'=>['invoice_status'=>'DRAFT']]),$uuid,$email,'unissued frozen invoice');
    $reject($row,array_replace_recursive($frozen,['record'=>['record_type'=>'ANULACIO']]),$uuid,$email,'no ALTA');
    $reject($row,array_replace_recursive($frozen,['record'=>['hash'=>'invalid']]),$uuid,$email,'no fiscal hash');
    $reject($row,$frozen,'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',$email,'different invoice uuid');
    $reject($row,$frozen,$uuid,"bad\r\n@example.test",'header injection');
    $reject($row,$frozen,$uuid,'','missing target');
    $reject(array_replace($row,['BILLING_EMAIL'=>['array']]),$frozen,$uuid,$email,'malformed current email');
    $reject($row,array_replace_recursive($frozen,['payload'=>['billing'=>['email'=>null]]]),$uuid,$email,'missing frozen email');
    $reject($row,array_replace_recursive($frozen,['payload'=>['billing'=>['name'=>null]]]),$uuid,$email,'missing fiscal name');
    echo "UC049 fiscal attachment recipient: $passed PASS / $failed FAIL (no DB/SMTP)\n";
    exit($failed?1:0);
}
