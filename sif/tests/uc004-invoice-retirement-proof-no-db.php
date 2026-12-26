<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\SignedDeniedCourseIntentProof as Proof;
use Prisma\Sif\Exception\SifException;
final class ReadOnlyStatement extends PDOStatement
{
    public function __construct(private array $rows){}
    public function execute(?array $params=null):bool{return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function errorCode():?string{return '00000';}
}
final class RefusalRows extends PDO
{
    public function __construct(public array $notification,public array $signed,public bool $money=false){}
    public function inTransaction():bool{return true;}
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {
        if(str_contains($query,'redsys_notifications'))return new ReadOnlyStatement($this->notification);
        if(str_contains($query,'redsys_signed_callback_evidence'))return new ReadOnlyStatement($this->signed);
        if(str_contains($query,'payment_transaction'))return new ReadOnlyStatement($this->money?[[1]]:[]);
        if(str_contains($query,'payment_external_receipt_claim')||str_contains($query,'redsys_callback_queue')||str_contains($query,'course_payment_fiscal_link'))return new ReadOnlyStatement([]);
        throw new RuntimeException('Unexpected proof read');
    }
}
function check(bool $c):void{if(!$c)throw new RuntimeException('check failed');}
function reject(callable $fn):void{try{$fn();}catch(SifException $e){return;}throw new RuntimeException('Expected rejection');}
$order='123456789012';$hash=str_repeat('a',64);
$intent=['SOURCE_TYPE'=>'INVOICE_COLLECTION','SOURCE_ID'=>'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee','STATUS'=>'PENDING','DS_ORDER'=>$order,'UUID_INTENT'=>'bbbbbbbb-bbbb-cccc-dddd-eeeeeeeeeeee','IDPAG'=>null,'CURRENCY'=>'EUR','TERMINAL'=>'1','EXPECTED_AMOUNT'=>'90.00'];
$bank=['ID'=>1,'DS_ORDER'=>$order,'IDPAG'=>null,'STATUS'=>'ERROR','SIGNATURE_VALID'=>1,'RESPONSE_CODE'=>'0101','IMPORT'=>'90.00','CURRENCY_CODE'=>'978','TERMINAL'=>'1','PAYLOAD_HASH'=>$hash];
$journal=['DS_ORDER'=>$order,'PAYLOAD_HASH'=>$hash,'STATUS'=>'CAPTURED','RESPONSE_CODE'=>'0101','IMPORT'=>'90.00'];
$p=new Proof();
check($p->verifyInvoice(new RefusalRows([$bank],[$journal]),$intent)['bank_hash']===$hash);
reject(fn()=>$p->verifyInvoice(new RefusalRows([],[$journal]),$intent));
reject(fn()=>$p->verifyInvoice(new RefusalRows([$bank],[$journal,$journal]),$intent));
reject(fn()=>$p->verifyInvoice(new RefusalRows([$bank],[$journal],true),$intent));
reject(fn()=>$p->verifyInvoice(new RefusalRows([array_replace($bank,['RESPONSE_CODE'=>'0000'])],[$journal]),$intent));
reject(fn()=>$p->verifyInvoice(new RefusalRows([array_replace($bank,['IDPAG'=>101])],[$journal]),$intent));
reject(fn()=>$p->verifyInvoice(new RefusalRows([$bank],[$journal]),array_replace($intent,['SOURCE_TYPE'=>'CURS'])));
echo "Invoice refusal proof contract (offline fixture): PASS\n";
