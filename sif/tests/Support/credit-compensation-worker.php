<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/bootstrap.php';
use Prisma\Sif\Tests\Support\TestDatabase;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Repository\CreditBalanceRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\CreditBalanceService;
use Prisma\Sif\Service\CreditBalancePayloadBuilder;
use Prisma\Sif\Service\PaymentPayloadValidator;
$db=TestDatabase::connect();
$job=json_decode(base64_decode($argv[1]??'',true),true,32,JSON_THROW_ON_ERROR);
echo "READY\n"; flush();
try {
    $s=new CreditBalanceService(new TransactionRunner($db),new CreditBalanceRepository(new UuidGenerator()),new ManualPaymentInvoiceRepository(),new CreditBalancePayloadBuilder(),new PaymentPayloadValidator(),new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator()));
    $result=$s->applyCreditByUuid($job['credit'],$job['invoice'],$job['payment']);
    echo json_encode(['status'=>200,'result'=>$result],JSON_THROW_ON_ERROR);
} catch(Throwable $e) { echo json_encode(['status'=>(int)$e->getCode(),'error'=>$e->getMessage()],JSON_THROW_ON_ERROR); }
