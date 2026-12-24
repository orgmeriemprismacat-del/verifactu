<?php
declare(strict_types=1);

if (!is_file(dirname(__DIR__) . '/SifInternalInstallmentClient.php')) { fwrite(STDERR, "Requires UC-023 module from PR #929\n"); exit(2); }
require_once dirname(__DIR__) . '/SifInternalInstallmentClient.php';
require_once dirname(__DIR__) . '/SifPaymentCommandResult.php';
require_once dirname(__DIR__) . '/SifPaymentWorkspace.php';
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
$context = SifPaymentWorkspace::projectInvoiceView([
    'invoice' => ['uuid_factura' => $uuid, 'totals' => ['total' => '120.00'], 'emesa_abans_cobrament' => 1],
    'payments' => [],
    'lines' => [['SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => 77]],
    'relations' => [['UUID_FACTURA' => $uuid, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => '77', 'RELATION_TYPE' => 'ORIGIN']],
]);
$prepared = SifPaymentWorkspace::buildPaymentPayload($context, [
    'command_id' => '22222222-2222-4222-8222-222222222222', 'is_installment' => true,
    'inscription_id' => 77, 'amount' => '40.00', 'movement_date' => '2026-06-12',
    'method' => 'TRANSFERENCIA', 'reference' => 'BANK-001', 'bank' => 'CAIXA',
], 'adam');
$validated = (new \Prisma\Sif\Service\ManualInstallmentPaymentPayloadBuilder())->forWorkspacePayment($uuid, $prepared);
Assert::same($prepared, $validated); ++$passed;
Assert::same($payment, $prepared); ++$passed;
Assert::same('INTRANET|PAGAMENT|COMMAND:22222222-2222-4222-8222-222222222222', $prepared['idempotency_key']); ++$passed;
Assert::same((new \Prisma\Sif\Service\PayloadIdempotencyValidator())->calculateHash($prepared), (new \Prisma\Sif\Service\PayloadIdempotencyValidator())->calculateHash($validated)); ++$passed;
$result = SifPaymentCommandResult::execute(fn () => $client->registerWorkspace('adam', ['FACTURACIO'], $uuid, $payment), fn () => throw new RuntimeException('read unavailable'));
Assert::same(true, $result['command_confirmed']); ++$passed;
Assert::same($confirmed['uuid_payment'], $result['uuid_payment']); ++$passed;
Assert::same(true, $result['workspace_refresh_required']); ++$passed;
$transport->response = $confirmed;
$transport->response['idempotency_reused'] = true;
$result = SifPaymentCommandResult::execute(fn () => $client->registerWorkspace('adam', ['FACTURACIO'], $uuid, $payment));
Assert::same(false, $result['mutation_performed']); ++$passed;
Assert::same($payment, $transport->calls[1]['payload']['payment_payload']); ++$passed;
$transport->response = new RuntimeException('timeout');
$result = SifPaymentCommandResult::execute(fn () => $client->registerWorkspace('adam', ['FACTURACIO'], $uuid, $payment));
Assert::same(null, $result['mutation_performed']); ++$passed;
Assert::same(true, $result['recovery_required']); ++$passed;

$source = file_get_contents(dirname(__DIR__) . '/app/ajax/alumnes/efectuarPagament.php');
Assert::stringContainsString('$installmentClient->registerWorkspace(', $source); ++$passed;
Assert::stringContainsString('$client->registerPayment(', $source); ++$passed;
ob_start(); include dirname(__DIR__) . '/app/ajax/alumnes/efectuarPagament.php'; $body = ob_get_clean();
Assert::same(503, http_response_code()); ++$passed;
Assert::same(false, json_decode($body, true, 512, JSON_THROW_ON_ERROR)['ok']); ++$passed;
restore_error_handler();
printf("UC-023 owner dispatch/result: %d PASS, 0 FAIL (source binding/CLI guard, no HTTP/DB)\n", $passed);
