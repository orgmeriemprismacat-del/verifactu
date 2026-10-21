<?php
declare(strict_types=1);
require dirname(__DIR__) . '/Uc002PaymentSearch.php';
require dirname(__DIR__) . '/Uc002PaymentWebLookup.php';
require dirname(__DIR__) . '/Uc002PaymentAccess.php';
require dirname(__DIR__) . '/Uc002PaymentPageView.php';

$passed = 0;
function searchCheck(string $label, callable $test): void {
    global $passed;
    $test(); ++$passed; echo "PASS $label\n";
}
function searchAssert(bool $value): void { if (!$value) throw new RuntimeException('Assertion failed'); }
function searchReject(callable $fn, int $code): void {
    try { $fn(); } catch (Throwable $e) { searchAssert($e->getCode() === $code); return; }
    throw new RuntimeException('Expected rejection');
}
function response(array $results = [], bool $more = false): array {
    return ['_http_status' => 200, 'ok' => true, 'results' => $results, 'count' => count($results), 'has_more' => $more];
}
$invoice = ['uuid_factura' => '11111111-1111-4111-8111-111111111111', 'num_visible' => 'F-1'];

foreach ([
    ['dni' => 'A', 'codi_regal' => 'B'], [], ['dni' => []], ['dni' => true],
    ['num_fact' => 10], ['codi_regal' => 'A', 'codiRegal' => 'B'],
    ['dni' => str_repeat('A', 33)], ['dni' => "A\nB"], ['codi_regal' => str_repeat('A', 81)],
    ['num_fact' => str_repeat('A', 41)], ['num_fact' => '999999999999999999999999999'],
] as $bad) searchCheck('reject malformed search criteria', function () use ($bad): void {
    $service = new Uc002PaymentSearch(fn () => response(), fn () => [], fn () => []);
    searchReject(fn () => $service->run($bad), 422);
});
searchCheck('document combines billing and authoritative WEB enrollment, deduplicating UUID', function () use ($invoice): void {
    $calls = [];
    $service = new Uc002PaymentSearch(function ($criteria) use (&$calls, $invoice) { $calls[] = $criteria; return response([$invoice]); }, fn ($dni) => $dni === 'ABC' ? [8, 8, 9] : [], fn () => []);
    $r = $service->run(['dni' => ' abc ']);
    searchAssert($r['count'] === 1 && $calls === [['billing_nif' => 'ABC'], ['source_type' => 'INSCRIPCIO', 'source_ids' => [8, 9]]]);
});
searchCheck('gift combines immutable gift source and historical invoice', function () use ($invoice): void {
    $calls = [];
    $service = new Uc002PaymentSearch(function ($c) use (&$calls, $invoice) { $calls[] = $c; return response([$invoice]); }, fn () => [], fn () => ['id' => 5, 'factura_relacionada' => 9]);
    $r = $service->run(['codiRegal' => 'g-1']);
    searchAssert($r['count'] === 1 && $calls === [['source_type' => 'REGAL', 'source_ids' => [5]], ['factura_relacionada' => 9]]);
});
searchCheck('unknown gift is empty without authorizing issuance', function (): void {
    $service = new Uc002PaymentSearch(fn () => throw new RuntimeException('Unexpected SIF query'), fn () => [], fn () => ['id' => null, 'factura_relacionada' => null]);
    $r = $service->run(['codi_regal' => 'missing']);
    searchAssert($r['resolution'] === 'NO_SIF_INVOICE' && $r['invoice_issuance_allowed'] === false);
});
searchCheck('numeric visible invoice preserves leading zeroes and uses safe legacy integer', function (): void {
    $calls = [];
    $service = new Uc002PaymentSearch(function ($c) use (&$calls) { $calls[] = $c; return response(); }, fn () => [], fn () => []);
    $service->run(['num_fact' => '00010']);
    searchAssert($calls === [['num_visible' => '00010'], ['factura_relacionada' => 10]]);
});
searchCheck('truncated results never claim complete absence', function (): void {
    $service = new Uc002PaymentSearch(fn () => response([], true), fn () => [], fn () => []);
    $r = $service->run(['num_fact' => 'F-1']);
    searchAssert($r['resolution'] === 'SEARCH_INCOMPLETE' && !$r['invoice_issuance_allowed']);
});
foreach ([['_http_status' => null], ['_http_status' => '200'], ['_http_status' => 302], ['ok' => false], ['ok' => 1], ['results' => null], ['results' => ['key' => []]], ['count' => '0'], ['count' => 1], ['has_more' => null], ['has_more' => 0], ['results' => [['uuid_factura' => 'bad']], 'count' => 1]] as $change) searchCheck('partial SIF response fails closed', function () use ($change): void {
    searchReject(fn () => Uc002PaymentSearch::merge([array_replace(response(), $change)]), 502);
});
searchCheck('contradictory snapshots for same UUID require fresh search', function () use ($invoice): void {
    searchReject(fn () => Uc002PaymentSearch::merge([response([$invoice]), response([array_replace($invoice, ['num_visible' => 'F-2'])])]), 409);
});
foreach ([fn () => null, fn () => [0], fn () => ['8'], fn () => array_fill(0, 201, 8)] as $lookup) searchCheck('incomplete WEB response blocks the whole search', function () use ($lookup): void {
    $service = new Uc002PaymentSearch(fn () => response(), $lookup, fn () => []);
    searchReject(fn () => $service->run(['dni' => 'A']), 502);
});
searchCheck('WEB outage cannot become zero SIF invoices', function (): void {
    $service = new Uc002PaymentSearch(fn () => response(), fn () => throw new RuntimeException('WEB down', 503), fn () => []);
    searchReject(fn () => $service->run(['dni' => 'A']), 503);
});

class SearchTestStatement {
    public int $num_rows;
    private array $refs = [];
    public function __construct(private array $rows, private bool $storeOk = true) { $this->num_rows = count($rows); }
    public function bind_param($types, &...$values): bool { return true; }
    public function execute(): bool { return true; }
    public function store_result(): bool { return $this->storeOk; }
    public function bind_result(&...$values): bool { $this->refs = &$values; return true; }
    public function fetch(): ?bool {
        if ($this->rows === []) return null;
        $row = array_shift($this->rows);
        foreach ($row as $i => $v) $this->refs[$i] = $v;
        return true;
    }
}
class SearchTestConnection {
    public bool $closed = false;
    public string $sql = '';
    public function __construct(private array $rows, private bool $storeOk = true) {}
    public function connectarBD(): void {}
    public function prepare(string $sql): SearchTestStatement { $this->sql = $sql; return new SearchTestStatement($this->rows, $this->storeOk); }
    public function desconectarBD(): void { $this->closed = true; }
}
searchCheck('WEB enrollments use bounded parameterized SELECT and close resource', function (): void {
    $db = new SearchTestConnection([['8'], ['9']]);
    $r = (new Uc002PaymentWebLookup(fn () => $db))->enrollments('A');
    searchAssert($r === [8, 9] && $db->closed && str_contains($db->sql, 'DNI = ?') && str_contains($db->sql, 'LIMIT 201'));
});
searchCheck('too many enrollments cannot silently truncate', function (): void {
    $db = new SearchTestConnection(array_fill(0, 201, ['8']));
    searchReject(fn () => (new Uc002PaymentWebLookup(fn () => $db))->enrollments('A'), 422);
    searchAssert($db->closed);
});
searchCheck('gift lookup preserves unrelated-invoice null', function (): void {
    $db = new SearchTestConnection([['4', '0']]);
    searchAssert((new Uc002PaymentWebLookup(fn () => $db))->gift('G') === ['id' => 4, 'factura_relacionada' => null] && $db->closed);
});
foreach (['enrollments', 'gift'] as $method) {
    searchCheck('failed WEB store_result cannot become an empty ' . $method, function () use ($method): void {
        $db = new SearchTestConnection([], false);
        searchReject(fn () => (new Uc002PaymentWebLookup(fn () => $db))->$method('X'), 502);
        searchAssert($db->closed);
    });
}
searchCheck('duplicate gift code is a conflict, never first-match guess', function (): void {
    $db = new SearchTestConnection([[4, 9], [5, 10]]);
    searchReject(fn () => (new Uc002PaymentWebLookup(fn () => $db))->gift('G'), 409);
    searchAssert($db->closed);
});
$user = new class { public function tePermisVisualitzacio(string $roles): bool { return $roles === 'allowed'; } };
searchCheck('read access does not require edit access', fn () => Uc002PaymentAccess::assertPermissions($user, 'allowed', 'denied', false));
foreach ([['denied', 'allowed', false], ['allowed', 'denied', true], ['', 'allowed', false], ['allowed', null, true]] as [$read, $edit, $write]) searchCheck('current ACL denies unauthorized read/write', fn () => searchReject(fn () => Uc002PaymentAccess::assertPermissions($user, $read, $edit, $write), 403));
searchCheck('editor requires both current read and edit permission', fn () => Uc002PaymentAccess::assertPermissions($user, 'allowed', 'allowed', true));
foreach ([['[]', 'application/json', 400], ['null', 'application/json', 400], ['{', 'application/json', 400], ['{}', 'application/json-invalid', 415], [str_repeat('a', 16385), 'application/json', 413]] as [$raw, $type, $code]) searchCheck('bounded strict JSON request parsing', fn () => searchReject(fn () => Uc002PaymentAccess::readJson($raw, $type), $code));
searchCheck('JSON object with charset accepted', fn () => searchAssert(Uc002PaymentAccess::readJson('{"dni":"A"}', 'application/json; charset=utf-8') === ['dni' => 'A']));
searchCheck('standalone page has all actual JS search targets', function (): void {
    $html = Uc002PaymentPageView::render();
    foreach (['pagaments', 'dni', 'codi-regal', 'num-fact', 'cercar-pagament', 'resultats-cerca', 'sif-payment-status'] as $id) searchAssert(str_contains($html, 'id="' . $id . '"'));
    searchAssert(!str_contains($html, 'mostrarMain') && !str_contains($html, 'Intranet::'));
});
echo "UC002 search/channel: $passed passed, 0 failed\n";
