<?php
declare(strict_types=1);

// Pure fake PDO, no WEB, SIF SQL, fiscal/monetary service or SMTP.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\Uc047PostcommitInvoiceSummaryRuntime;
final class Uc047SummaryFakeSif extends PDO
{
    public function __construct() {}
    public function inTransaction(): bool { return false; }
}
$visited=false;
$runtime=new Uc047PostcommitInvoiceSummaryRuntime(
    function () use (&$visited):array {
        $visited=true;
        throw new RuntimeException('Writer must stay disabled');
    }
);
$prior=getenv('SIF_UC023_AFTERCOMMIT_SUMMARY_ENABLED');
putenv('SIF_UC023_AFTERCOMMIT_SUMMARY_ENABLED=0');
try {
    foreach ([
        ['status'=>'PENDING','retry_payment'=>false],
        ['status'=>'PROJECTED','retry_payment'=>false],
        ['status'=>'REVIEW_REQUIRED','retry_payment'=>false]
    ] as $family) {
        $row=$runtime->afterCommit(new Uc047SummaryFakeSif(),[],
            '11111111-1111-4111-8111-111111111111',$family);
        if (($row['status']??null)!=='PENDING'
            ||($row['retry_payment']??null)!==false
            ||($row['invoice_issued']??null)!==false
            ||($row['payment_created']??null)!==false
            ||$visited) {
            throw new RuntimeException('Disabled UC047 writer attempted a payment/WEB operation');
        }
    }
} finally {
    $prior===false ? putenv('SIF_UC023_AFTERCOMMIT_SUMMARY_ENABLED')
        : putenv('SIF_UC023_AFTERCOMMIT_SUMMARY_ENABLED='.$prior);
}
echo "UC047 postcommit summary OFF: three pure pending outcomes; no WEB/CHARGE/SMTP\n";
