<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/SifInternalApiClient.php';
require_once dirname(__DIR__) . '/SifAuthenticatedActor.php';
require_once dirname(__DIR__) . '/SifLegacyInvoiceMutationGuard.php';

final class Uc001BoundaryClient extends SifInternalApiClient
{
    public array $lastCall = [];

    public function __construct(private array $reply) {}

    public function searchInvoices(string $actorId, array $roles, array $criteria, int $limit = 50): array
    {
        $this->lastCall = compact('actorId', 'roles', 'criteria', 'limit');
        return $this->reply;
    }
}

final class Uc001BoundaryUser
{
    public function __construct(private mixed $id = 'staff-01', private mixed $roles = ['ADMIN']) {}
    public function getUsuari(): mixed { return $this->id; }
    public function getRols(): mixed { return $this->roles; }
}

$cases = 0;
$failures = [];
function check(string $name, callable $run, ?int $expectedError = null): void
{
    global $cases, $failures;
    try {
        $run();
        if ($expectedError !== null) {
            $failures[] = $name . ' allowed but expected ' . $expectedError;
            return;
        }
        ++$cases;
    } catch (Throwable $ex) {
        if ($expectedError !== null && $ex->getCode() === $expectedError) {
            ++$cases;
            return;
        }
        $failures[] = $name . ': ' . $ex::class . ' (' . $ex->getCode() . ') ' . $ex->getMessage();
    }
}
function reply(array $override = []): array
{
    return array_replace(['_http_status' => 200, 'ok' => true, 'results' => [], 'count' => 0, 'has_more' => false], $override);
}
function relation(array $response, mixed $id = 700, ?object $user = null): void
{
    (new SifLegacyInvoiceMutationGuard(new Uc001BoundaryClient($response)))
        ->assertLegacyRelationAllowed($user ?? new Uc001BoundaryUser(), $id);
}

$oldGuard = getenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS');
$oldQuery = getenv('SIF_UC007_QUERY_ENABLED');
try {
    putenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=0');
    putenv('SIF_UC007_QUERY_ENABLED=0');
    check('disabled flag blocks relation even without actor', fn() => relation(reply(['_http_status' => 503]), 700, new stdClass()), 503);
    check('disabled flag blocks invoice', function (): void {
        (new SifLegacyInvoiceMutationGuard(new Uc001BoundaryClient(reply())))
            ->assertLegacyMutationAllowed(new Uc001BoundaryUser(), 12);
    }, 503);
    check('disabled flag blocks enrollment', function (): void {
        (new SifLegacyInvoiceMutationGuard(new Uc001BoundaryClient(reply())))
            ->assertLegacyEnrollmentAllowed(new Uc001BoundaryUser(), 19);
    }, 503);
    putenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS');
    check('missing flag fails closed', fn() => relation(reply()), 503);
    putenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=');
    check('empty flag fails closed', fn() => relation(reply()), 503);
    putenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=typo');
    check('invalid flag fails closed', fn() => relation(reply()), 503);

    check('actor trimmed', function (): void {
        [$id, $roles] = SifAuthenticatedActor::fromUser(new Uc001BoundaryUser(' staff-01 ', ['ADMIN']));
        if ($id !== 'staff-01' || $roles !== ['ADMIN']) throw new LogicException('Wrong identity');
    });
    check('actor object value', function (): void {
        $user = new Uc001BoundaryUser(new class { public function get(): string { return ' staff-02 '; } }, ['FINANCE']);
        [$id, $roles] = SifAuthenticatedActor::fromUser($user);
        if ($id !== 'staff-02' || $roles !== ['FINANCE']) throw new LogicException('Wrong object actor');
    });
    check('actor missing methods', fn() => SifAuthenticatedActor::fromUser(new stdClass()), 401);
    check('actor blank', fn() => SifAuthenticatedActor::fromUser(new Uc001BoundaryUser(' ', ['ADMIN'])), 401);
    check('actor missing roles', fn() => SifAuthenticatedActor::fromUser(new Uc001BoundaryUser('a', [])), 401);
    check('actor wrong roles type', fn() => SifAuthenticatedActor::fromUser(new Uc001BoundaryUser('a', 'ADMIN')), 401);

    putenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=1');
    check('query flag off must fail closed', fn() => relation(reply()), 503);
    putenv('SIF_UC007_QUERY_ENABLED=1');

    check('valid empty answer', fn() => relation(reply()));
    check('covered relation blocked', fn() => relation(reply(['results' => [['uuid_factura' => 'u']], 'count' => 1])), 409);
    check('status 503 blocked', fn() => relation(reply(['_http_status' => 503])), 503);
    check('missing status blocked', fn() => relation(['ok' => true, 'results' => []]), 503);
    check('ok false blocked', fn() => relation(reply(['ok' => false])), 503);
    check('ok missing blocked', fn() => relation(['_http_status' => 200, 'results' => []]), 503);
    check('results missing blocked', fn() => relation(['_http_status' => 200, 'ok' => true]), 503);
    check('results associative blocked', fn() => relation(reply(['results' => ['key' => 'value']])), 503);
    check('results scalar blocked', fn() => relation(reply(['results' => 'missing'])), 503);
    check('empty paginated results blocked', fn() => relation(reply(['has_more' => true])), 503);
    check('missing count blocked', function (): void {
        $response = reply();
        unset($response['count']);
        relation($response);
    }, 503);
    check('count string blocked', fn() => relation(reply(['count' => '0'])), 503);
    check('count null blocked', fn() => relation(reply(['count' => null])), 503);
    check('count negative blocked', fn() => relation(reply(['count' => -1])), 503);
    check('count mismatch nonempty blocked', fn() => relation(reply([
        'results' => [['uuid_factura' => 'u']], 'count' => 0,
    ])), 503);
    check('missing has_more blocked', function (): void {
        $response = reply();
        unset($response['has_more']);
        relation($response);
    }, 503);
    check('has_more string false blocked', fn() => relation(reply(['has_more' => 'false'])), 503);
    check('has_more numeric zero blocked', fn() => relation(reply(['has_more' => 0])), 503);
    check('has_more null blocked', fn() => relation(reply(['has_more' => null])), 503);
    check('valid nonempty with more still covered', fn() => relation(reply([
        'results' => [['uuid_factura' => 'u']], 'count' => 1, 'has_more' => true,
    ])), 409);

    check('invalid relation id', fn() => relation(reply(), 'not-an-id'), 422);
    check('user without identity', fn() => relation(reply(), 700, new stdClass()), 401);
    check('criteria and actor', function (): void {
        $client = new Uc001BoundaryClient(reply());
        (new SifLegacyInvoiceMutationGuard($client))->assertLegacyRelationAllowed(new Uc001BoundaryUser(), 712);
        if ($client->lastCall !== [
            'actorId' => 'staff-01', 'roles' => ['ADMIN'],
            'criteria' => ['factura_relacionada' => 712], 'limit' => 5,
        ]) throw new LogicException('Wrong query arguments');
    });
    check('historic invoice covered before DB', function (): void {
        $client = new Uc001BoundaryClient(reply(['results' => [['uuid_factura' => 'u']], 'count' => 1]));
        try {
            (new SifLegacyInvoiceMutationGuard($client))->assertLegacyMutationAllowed(new Uc001BoundaryUser(), 12);
        } catch (Throwable $e) {
            if ($e->getCode() !== 409 || $client->lastCall['criteria'] !== [
                'source_type' => 'HISTORIC_WEB_FACTURES', 'source_ids' => [12]
            ]) throw new LogicException('Wrong legacy invoice coverage');
            throw $e;
        }
    }, 409);
    check('enrollment covered before DB', function (): void {
        $client = new Uc001BoundaryClient(reply(['results' => [['uuid_factura' => 'u']], 'count' => 1]));
        try {
            (new SifLegacyInvoiceMutationGuard($client))->assertLegacyEnrollmentAllowed(new Uc001BoundaryUser(), 19);
        } catch (Throwable $e) {
            if ($e->getCode() !== 409 || $client->lastCall['criteria'] !== [
                'source_type' => 'INSCRIPCIO', 'source_ids' => [19]
            ]) throw new LogicException('Wrong enrollment coverage');
            throw $e;
        }
    }, 409);
} finally {
    if ($oldGuard === false) putenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS');
    else putenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=' . $oldGuard);
    if ($oldQuery === false) putenv('SIF_UC007_QUERY_ENABLED');
    else putenv('SIF_UC007_QUERY_ENABLED=' . $oldQuery);
}
foreach ($failures as $error) fwrite(STDERR, $error . "\n");
echo "UC-001 SIF boundary: $cases passed, " . count($failures) . " failed\n";
exit($failures === [] ? 0 : 1);
