<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ConfirmedReceiptInvoiceRoutingPolicy;
use Prisma\Sif\Service\CourseReceiptFiscalRecipientGuard;
use Prisma\Sif\Service\FiscalRecipientIdentificationBoundary;

// DEC-WEB-PAY-BILLING-PER-RECEIPT-2026-12-30-01.
// No connection, real money, invoice, or external service.
final class NoHistoryLookupPdo extends PDO
{
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        throw new RuntimeException('An independent fraction must not read an old recipient');
    }
}
$check = static function (bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo "PASS {$label}\n";
};
$old = ['country'=>'ES', 'nif'=>'12345678Z', 'name'=>'Old fiscal recipient'];
$new = ['country'=>'ES', 'nif'=>'87654321X', 'name'=>'New fiscal recipient'];
$uuid = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
$policy = new ConfirmedReceiptInvoiceRoutingPolicy();
$guard = new CourseReceiptFiscalRecipientGuard();
$db = new NoHistoryLookupPdo();
$plan = $policy->plan('90.00', '50.00', '40.00', [
    ['uuid_factura'=>$uuid, 'issue_order'=>1, 'covered_amount'=>'50.00', 'allocated_before'=>'50.00'],
], 123, 'test-new-fraction');
$check($plan['new_invoice_amount'] === '40.00' && $plan['invoice_allocations'] === [],
    'fully paid earlier invoice does not cover the new fraction');
$guard->assertAllocationsMatch($db, $plan['invoice_allocations'], $new);
$check(true, 'different fiscal recipient does not query past invoice recipients');
$first = $policy->plan('90.00', '0.00', '40.00', [], 123, 'test-first-fraction');
$guard->assertAllocationsMatch($db, $first['invoice_allocations'], $new);
$check($first['new_invoice_amount'] === '40.00', 'first payment also requires no fiscal history lookup');
$preissued = $policy->plan('90.00', '50.00', '40.00', [
    ['uuid_factura'=>$uuid, 'issue_order'=>1, 'covered_amount'=>'90.00', 'allocated_before'=>'50.00'],
], 123, 'test-existing-invoice');
$check($preissued['new_invoice_amount'] === null
    && $preissued['invoice_allocations'] === [['uuid_factura'=>$uuid, 'amount'=>'40.00']],
    'collection on issued invoice is not a new invoice');
CourseReceiptFiscalRecipientGuard::assertSameInvoiceRecipient(
    $old, '12345678Z', FiscalRecipientIdentificationBoundary::toAeatIdentifier($old)
);
$check(true, 'issued invoice keeps original immutable identifier');
try {
    CourseReceiptFiscalRecipientGuard::assertSameInvoiceRecipient(
        $old, '12345678Z', FiscalRecipientIdentificationBoundary::toAeatIdentifier($new)
    );
    throw new RuntimeException('Different recipient must not replace issued invoice');
} catch (SifException $error) {
    $check($error->getCode() === 409, 'allocation preserves the issued invoice recipient');
}
$root = dirname(__DIR__, 2);
foreach ([
    'web/public/pagina_confirmar_facturacio_automatic.php',
    'sif/private/checkout-release/pagina_confirmar_facturacio_automatic.php',
    'sif/src/Service/RedsysCoursePaymentIntentService.php',
    'sif/src/Service/RedsysCourseSettlementHandler.php',
] as $path) {
    $source = file_get_contents($root . '/' . $path);
    $check(is_string($source) && !str_contains($source, 'CourseInstallmentBillingContinuityGuard')
        && !str_contains($source, 'SifCourseBillingContinuityClient'), 'no historical recipient gate in ' . $path);
}
