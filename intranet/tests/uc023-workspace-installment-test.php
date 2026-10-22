<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/SifInternalInstallmentClient.php';
require_once dirname(__DIR__, 2) . '/sif/tests/bootstrap.php';

use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Unit\WorkspaceInstallmentPayloadTest;

$transport = new class extends SifInternalApiClient {
    public array $calls = [];
    public mixed $response;
    public function __construct() {}
    public function registerPayment(string $actorId, array $roles, array $payload): array
    {
        $this->calls[] = compact('actorId', 'roles', 'payload');
        if ($this->response instanceof Throwable) throw $this->response;
        return $this->response;
    }
};
$client = new SifInternalInstallmentClient(
    'https://pay-test.prisma.cat/api/payments/installment.php', null, 'test-key', 'synthetic-secret', 'test', $transport
);
$payment = WorkspaceInstallmentPayloadTest::payload();
$uuid = WorkspaceInstallmentPayloadTest::invoice();
$confirmed = ['_http_status' => 200, 'ok' => true, 'uuid_payment' => '33333333-3333-4333-8333-333333333333', 'idempotency_reused' => false];
$passed = 0;
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
$transport->response = $confirmed;
$result = $client->registerWorkspace('adam', ['FACTURACIO'], $uuid, $payment);
Assert::same($confirmed, $result); ++$passed;
$sent = $transport->calls[0]['payload'];
Assert::same('register', $sent['action']); ++$passed;
Assert::same('UC023-WORKSPACE-V1', $sent['contract_version']); ++$passed;
Assert::same($uuid, $sent['uuid_factura']); ++$passed;
Assert::same($payment, $sent['payment_payload']); ++$passed;
Assert::same('adam', $transport->calls[0]['actorId']); ++$passed;

foreach ([
    ['development', 'https://pay.prisma.cat/api/payments/installment.php'],
    ['test', 'https://pay-dev.prisma.cat/api/payments/installment.php'],
    ['test', 'http://pay-test.prisma.cat/api/payments/installment.php'],
    ['test', 'https://pay-test.prisma.cat/api/payments/register.php'],
    ['test', 'https://pay-test.prisma.cat/api/payments/installment.php?q=1'],
    ['test', 'https://user:pass@pay-test.prisma.cat/api/payments/installment.php'],
    ['test', 'https://pay-test.prisma.cat:444/api/payments/installment.php'],
    ['unknown', 'https://pay-test.prisma.cat/api/payments/installment.php'],
] as [$environment, $url]) {
    Assert::throws(RuntimeException::class, fn () => new SifInternalInstallmentClient($url, null, 'test-key', 'synthetic-secret', $environment, $transport), 503); ++$passed;
}
$bad = $payment; $bad['allocations'][0]['allocation_type'] = 'INVOICE_PAYMENT';
Assert::throws(InvalidArgumentException::class, fn () => $client->registerWorkspace('adam', ['FACTURACIO'], $uuid, $bad), 422); ++$passed;
Assert::same(1, count($transport->calls)); ++$passed;
Assert::throws(InvalidArgumentException::class, fn () => $client->registerWorkspace("adam\r\nInjected", ['FACTURACIO'], $uuid, $payment), 422); ++$passed;
Assert::throws(InvalidArgumentException::class, fn () => $client->registerWorkspace('adam', [false], $uuid, $payment), 422); ++$passed;

restore_error_handler();
printf("UC-023 dedicated envelope/config: %d PASS, 0 FAIL (transport double, no HTTP/DB)\n", $passed);
