<?php

declare(strict_types=1);

/** Exact invoice number resolution through the existing query contract, no DB/HTTP. */
require dirname(__DIR__) . '/Uc075CancellationConfig.php';
require dirname(__DIR__) . '/Uc075CancellationWorkflow.php';
$config = ['enabled' => true, 'approval_roles' => ['A'], 'execution_roles' => ['E'], 'reason_codes' => ['TEST']];
$actor = ['actor_id' => 'actor', 'roles' => ['A'], 'can_approve' => true, 'can_execute' => false];
$request = ['action' => 'prepare', 'invoice_number' => 'test/75', 'reason' => 'TEST', 'cancellation_mode' => 'NORMAL',
    'legal_basis' => 'Synthetic legal basis', 'business_facts' => 'Synthetic business facts'];
$uuid = '00000000-0000-4000-8000-000000000075';
$search = ['_http_status' => 200, 'ok' => true, 'count' => 1, 'has_more' => false,
    'results' => [['uuid_factura' => $uuid, 'num_visible' => 'TEST/75']]];
$view = ['_http_status' => 200, 'ok' => true, 'invoice' => ['uuid_factura' => $uuid, 'num_visible' => 'TEST/75',
    'tipus_factura' => 'F1', 'data_emissio' => '2026-10-26', 'estat_factura' => 'ISSUED', 'estat_aeat_registre' => 'ACCEPTED']];
$run = static function (array $query, array $invoice, ?array $command = null) use ($config, $actor, $request): array {
    $session = [];
    return (new Uc075CancellationWorkflow($session, $config))->handle($command ?? $request, $actor,
        static function ($id, $roles, array $payload) use ($query, $invoice): array {
            if ($payload['action'] === 'search_invoice') {
                if ($payload['num_visible'] !== 'TEST/75') throw new RuntimeException('Noncanonical number');
                return $query;
            }
            if ($payload['action'] !== 'view_invoice') throw new RuntimeException('Unexpected fiscal mutation');
            return $invoice;
        });
};
$passed = 0;
$check = static function (bool $value, string $label) use (&$passed): void {
    if (!$value) throw new RuntimeException('FAIL ' . $label); ++$passed; echo '[PASS] ' . $label . PHP_EOL;
};
$reject = static function (callable $fn, int $code, string $label) use ($check): void {
    try { $fn(); } catch (RuntimeException $e) { $check($e->getCode() === $code, $label); return; }
    throw new RuntimeException('FAIL accepted ' . $label);
};
$result = $run($search, $view);
$check($result['workspace']['uuid_factura'] === $uuid && $result['workspace']['invoice_summary']['num_visible'] === 'TEST/75', 'exact unique number resolves authoritative invoice UUID');
foreach ([
    ['count' => 2, 'results' => [$search['results'][0], $search['results'][0]]],
    ['has_more' => true], ['count' => '1'], ['results' => []],
    ['results' => [['uuid_factura' => $uuid, 'num_visible' => 'OTHER/75']]],
] as $delta) {
    $reject(fn () => $run(array_replace($search, $delta), $view), 409, 'ambiguous/incomplete/nonexact search fails closed ' . $passed);
}
$bad = $view; $bad['invoice']['uuid_factura'] = '00000000-0000-4000-8000-000000000076';
$reject(fn () => $run($search, $bad), 503, 'view cannot switch to a different UUID');
$bad = $view; $bad['invoice']['num_visible'] = 'OTHER/75';
$reject(fn () => $run($search, $bad), 409, 'view must retain exact searched number');
foreach ([['estat_factura' => 'HISTORICAL'], ['estat_aeat_registre' => 'NO_VERIFACTU'],
    ['estat_aeat_registre' => 'REJECTED'], ['estat_factura' => 'CANCELLED']] as $delta) {
    $bad = $view; $bad['invoice'] = array_replace($view['invoice'], $delta);
    $reject(fn () => $run($search, $bad), 409, 'inadmissible invoice/mode state rejected ' . $passed);
}
$bad = $view; unset($bad['invoice']['estat_aeat_registre']);
$reject(fn () => $run($search, $bad), 503, 'partial invoice projection cannot be presented as reviewed');
$both = $request + ['uuid_factura' => $uuid];
$reject(fn () => $run($search, $view, $both), 422, 'ambiguous client invoice selectors rejected');
echo "UC-075 invoice selection: {$passed} PASS / 0 FAIL (query/view transport doubles)\n";
