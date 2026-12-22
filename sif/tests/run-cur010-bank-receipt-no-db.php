<?php
declare(strict_types=1);
/** Canonical bank invoice scope, no real DB or transaction. */
require __DIR__.'/bootstrap.php';
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\BankReceiptPaymentService;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\PaymentService;
use Prisma\Sif\Tests\Support\Uc023RecordingPdo;

function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function denied(callable $fn,int $code):bool {try{$fn();}catch(SifException $e){return $e->getCode()===$code;}return false;}
$db=new Uc023RecordingPdo();
$bank=new BankReceiptPaymentService(new ManualPaymentInvoiceRepository(),
    new PaymentService(new TransactionRunner($db),new PaymentPayloadValidator(),new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator())));
$uuid='aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';
$db->invoiceRow=['UUID_FACTURA'=>$uuid,'NUM_VISIBLE'=>'F-1'];
check($bank->invoiceScope($db,['allocations'=>[['num_visible'=>'F-1']]])===[$uuid],
    'visible bank selector resolves native fiscal UUID');
check($bank->invoiceScope($db,['allocations'=>[['uuid_factura'=>$uuid]]])===[$uuid],
    'UUID bank selector resolves native fiscal UUID');
$before=count($db->executions);
check(denied(fn()=>$bank->invoiceScope($db,['allocations'=>[['uuid_factura'=>$uuid,'num_visible'=>'F-1']]]),422)
    &&count($db->executions)===$before,'ambiguous bank selector cannot select an edition');
$receipt=['external_receipt_type'=>'BANK_REFERENCE','external_receipt_id'=>'synthetic-reference',
    'amount'=>'20.00','movement_date'=>'2026-12-22 12:00:00','created_by'=>'synthetic-operator',
    'allocations'=>[['num_visible'=>'F-1','amount'=>'20.00']]];
$db->invoiceRow=['UUID_FACTURA'=>'ffffffff-bbbb-4ccc-8ddd-eeeeeeeeeeee','NUM_VISIBLE'=>'F-1'];
check(denied(fn()=>$bank->register($db,$receipt,[$uuid]),409),'changed visible invoice rejected before money writer');
check(count($db->executions)===$before+1 && str_ends_with($db->executions[$before]['sql'],'FOR UPDATE'),
    'native revalidation uses locked original fiscal selector only');
$source=file_get_contents(dirname(__DIR__).'/public/api/payments/bank-receipt.php');
token_get_all($source,TOKEN_PARSE);
check(str_contains($source,"withInvoiceDebt(\$db,\$global['invoices']")&&str_contains($source,'ManualSharedGlobalInvoiceScopeRepository())->discover'),
    'signed shared writer uses complete original operation invoices');
$write=strpos($source,'(new ManualSharedIntranetReceiptAdapter($service))->register(');
$verify=strpos($source,'$verifyCoverage($txDb);');
check($write!==false&&$verify!==false&&$write<$verify&&str_contains($source,'$gateway->runStarted($attempt'),
    'original transaction rechecks coverage after native writer and before commit');
