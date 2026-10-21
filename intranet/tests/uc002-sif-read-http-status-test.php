<?php
declare(strict_types=1);

/** Pure UC-002 SIF response contract + static staged endpoint checks. No HTTP/SQL/writes. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/Uc002PaymentSearch.php';
require_once dirname(__DIR__) . '/Uc002LegacyPaymentModalReadModel.php';

$passed = $failed = 0;
function uc002ReadStatusCheck(string $name, callable $fn): void {
    global $passed, $failed;
    try { $fn(); ++$passed; echo "PASS $name\n"; }
    catch (Throwable $e) { ++$failed; echo "FAIL $name: {$e->getMessage()}\n"; }
}
function uc002ReadStatusReject(callable $fn): void {
    try { $fn(); }
    catch (RuntimeException $e) {
        if ($e->getCode() === 502) return;
        throw $e;
    }
    throw new RuntimeException('Incomplete read was accepted as definitive');
}
function uc002ReadStatusSearch(mixed $status): array {
    return ['_http_status' => $status, 'ok' => true, 'results' => [], 'count' => 0, 'has_more' => false];
}
$uuid = '11111111-1111-4111-8111-111111111111';
foreach ([201, 202, 204, 206, 299, '200', 302, 503, null] as $status) {
    $label = var_export($status, true);
    uc002ReadStatusCheck('generic search rejects non-200 HTTP ' . $label, static function () use ($status): void {
        uc002ReadStatusReject(fn () => Uc002PaymentSearch::merge([uc002ReadStatusSearch($status)]));
    });
    uc002ReadStatusCheck('legacy modal rejects non-200 search HTTP ' . $label, static function () use ($status): void {
        $model = new Uc002LegacyPaymentModalReadModel(
            static fn (array $criteria): array => uc002ReadStatusSearch($status),
            static fn (string $uuid): array => throw new RuntimeException('No view expected')
        );
        uc002ReadStatusReject(fn () => $model->forEnrollment(10));
    });
    uc002ReadStatusCheck('legacy modal rejects non-200 invoice view HTTP ' . $label, static function () use ($status, $uuid): void {
        $model = new Uc002LegacyPaymentModalReadModel(
            static fn (array $criteria): array => [
                '_http_status' => 200, 'ok' => true, 'results' => [['uuid_factura' => $uuid]],
                'count' => 1, 'has_more' => false,
            ],
            static fn (string $readUuid): array => [
                '_http_status' => $status, 'ok' => true,
                'invoice' => ['uuid_factura' => $readUuid], 'relations' => [], 'lines' => [], 'payments' => [],
            ]
        );
        uc002ReadStatusReject(fn () => $model->forEnrollment(10));
    });
}
uc002ReadStatusCheck('definitive 200 generic search returns typed empty, never invoice issuance', static function (): void {
    $result = Uc002PaymentSearch::merge([uc002ReadStatusSearch(200)]);
    if ($result['ok'] !== true || $result['count'] !== 0 || $result['has_more'] !== false) {
        throw new RuntimeException('Complete empty search changed');
    }
});
uc002ReadStatusCheck('definitive 200 empty modal read is still read-only', static function (): void {
    $model = new Uc002LegacyPaymentModalReadModel(
        static fn (array $criteria): array => uc002ReadStatusSearch(200),
        static fn (string $uuid): array => throw new RuntimeException('Unexpected view')
    );
    $result = $model->forEnrollment(10);
    if ($result['resolution'] !== 'NO_SIF_INVOICE' || $result['mutation_allowed'] !== false
        || $result['invoice_issuance_allowed'] !== false) {
        throw new RuntimeException('Read-only no-invoice response changed');
    }
});
$root = dirname(__DIR__);
foreach (['mostrarModalInfoPag.php', 'efectuarPagament.php'] as $endpoint) {
    uc002ReadStatusCheck('staged economic endpoint only accepts authoritative 200: ' . $endpoint, static function () use ($root, $endpoint): void {
        $code = file_get_contents($root . '/ajax/alumnes/' . $endpoint);
        if (!is_string($code) || !str_contains($code, 'http_response_code(503);')
            || !str_contains($code, 'return;')
            || !str_contains($code, '$status !== 200')
                && !str_contains($code, '$viewStatus !== 200')) {
            throw new RuntimeException('Missing 503 gate or strict 200 contract');
        }
        if ($endpoint === 'mostrarModalInfoPag.php'
            && str_contains($code, "(int) (\$response['_http_status'] ?? 0)")) {
            throw new RuntimeException('String HTTP status is coerced into success');
        }
    });
}
echo "UC002 SIF read HTTP response contract: $passed PASS / $failed FAIL\n";
exit($failed === 0 ? 0 : 1);
