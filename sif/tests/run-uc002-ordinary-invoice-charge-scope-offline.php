<?php
declare(strict_types=1);
namespace Prisma\Sif\Exception {
    final class SifException extends \RuntimeException {
        public static function conflict(string $message): self { return new self($message, 409); }
    }
}
namespace {
    require dirname(__DIR__) . '/src/Service/Uc002OrdinaryInvoiceChargeScope.php';
    use Prisma\Sif\Service\Uc002OrdinaryInvoiceChargeScope as Guard;
    use Prisma\Sif\Exception\SifException;

    $base = [
        'TIPUS_MOVIMENT' => 'CHARGE',
        'TIPUS_ASSIGNACIO' => 'INVOICE_PAYMENT',
        'PAYMENT_ALLOCATION_COUNT' => '1',
    ];
    $cases = [
        'one exact confirmed ordinary CHARGE' => [[], 8000, 8000, true],
        'integer count from PDO driver' => [['PAYMENT_ALLOCATION_COUNT' => 1], 8000, 8000, true],
        'another ordinary full CHARGE' => [[], 100, 100, true],
        'one cent exact' => [[], 1, 1, true],
        'installment CHARGE in same invoice' => [['TIPUS_ASSIGNACIO' => 'INSTALLMENT_PAYMENT'], 8000, 8000, false],
        'missing allocation type' => [['TIPUS_ASSIGNACIO' => null], 8000, 8000, false],
        'nonordinary shared receipt' => [['TIPUS_ASSIGNACIO' => 'INVOICE_PAYMENT','PAYMENT_ALLOCATION_COUNT'=>'2'],8000,8000,false],
        'zero allocation count' => [['PAYMENT_ALLOCATION_COUNT'=>'0'],8000,8000,false],
        'missing allocation count' => [['PAYMENT_ALLOCATION_COUNT'=>null],8000,8000,false],
        'malformed allocation count' => [['PAYMENT_ALLOCATION_COUNT'=>'01'],8000,8000,false],
        'unverified partial allocation' => [[], 7999, 8000, false],
        'allocation exceeds charge' => [[], 8001, 8000, false],
        'zero allocated value' => [[], 0, 8000, false],
        'zero charge value' => [[], 8000, 0, false],
        'negative charge value' => [[], 8000, -1, false],
        'refund remains under existing refund logic' => [['TIPUS_MOVIMENT'=>'REFUND'], 100, 900, true],
        'compensation retains independent treatment' => [['TIPUS_MOVIMENT'=>'COMPENSATION'], 100, 900, true],
    ];
    $passed = 0;
    foreach ($cases as $name => [$delta, $allocated, $total, $shouldPass]) {
        $row = array_replace($base, $delta);
        try { Guard::assert($row, $allocated, $total); $accepted = true; }
        catch (SifException $e) {
            if ($e->getCode() !== 409) throw $e;
            $accepted = false;
        }
        if ($accepted !== $shouldPass) { echo "FAIL $name\n"; exit(1); }
        ++$passed;
        echo "PASS $name\n";
    }
    echo "UC002 ordinary invoice CHARGE scope: $passed/" . count($cases) . " PASS\n";
}
