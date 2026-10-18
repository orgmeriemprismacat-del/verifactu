<?php

declare(strict_types=1);

// Real UC-036 signed-download authentication + ID + role/ACL boundary.
// NO MySQL, network, secrets, storage, invoice emission or filesystem mutation.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

require dirname(__DIR__) . '/src/Exception/SifException.php';
require dirname(__DIR__) . '/src/Repository/InternalApiRequestRepository.php';
require dirname(__DIR__) . '/src/Service/InternalApiAuthenticator.php';
require dirname(__DIR__) . '/src/Service/DocumentDownloadId.php';
require dirname(__DIR__) . '/src/Service/InternalInvoiceScopeResolver.php';
require dirname(__DIR__) . '/src/Contract/DocumentAuthorizationPolicyInterface.php';
require dirname(__DIR__) . '/src/Service/ResolvedDocumentAuthorizationPolicy.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\DocumentDownloadId;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\InternalInvoiceScopeResolver;
use Prisma\Sif\Service\ResolvedDocumentAuthorizationPolicy;

final class Uc036SignedDownloadFakePdo extends PDO
{
    /** @var array<string, list<mixed>> */
    public array $claims = [];

    public function __construct() {} // Explicitly no database connection.

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_contains($query, 'INSERT INTO internal_api_request')) {
            throw new LogicException('Unexpected SQL in no-DB UC-036 test');
        }
        return new Uc036SignedDownloadFakeStatement($this);
    }
}

final class Uc036SignedDownloadFakeStatement extends PDOStatement
{
    public function __construct(private Uc036SignedDownloadFakePdo $db) {}

    public function execute(?array $params = null): bool
    {
        if (!is_array($params) || count($params) !== 8) {
            throw new LogicException('Invalid claim parameter count');
        }
        $requestId = (string) $params[0];
        if (isset($this->db->claims[$requestId])) {
            throw new PDOException('Unique request ID constraint', 23000);
        }
        $this->db->claims[$requestId] = $params;
        return true;
    }
}

$pdo = new Uc036SignedDownloadFakePdo();
$keyId = 'test-key-id';
$secret = 'UC036_OFFLINE_TEST_NONPRODUCTION_KEY';
$path = '/api/documents/download.php';
$auth = new InternalApiAuthenticator($pdo, new InternalApiRequestRepository(), $keyId, $secret, 300);
$scopeResolver = new InternalInvoiceScopeResolver(['GESTIO'], ['CONSULTA']);
$policy = new ResolvedDocumentAuthorizationPolicy();
$passed = 0;
$failed = 0;
$counter = 0;

$assert = static function (bool $ok, string $case) use (&$passed, &$failed): void {
    if ($ok) {
        echo '[PASS] ' . $case . PHP_EOL;
        ++$passed;
    } else {
        fwrite(STDERR, '[FAIL] ' . $case . PHP_EOL);
        ++$failed;
    }
};

// Generates the same HMAC canonical string as the actual INTRANET client,
// with a unique RFC4122 v4 request id per test; no real credentials.
$sign = static function (string $body, string $roles = 'GESTIO', ?string $timestamp = null)
    use (&$counter, $keyId, $secret, $path): array {
    ++$counter;
    $timestamp ??= (string) time();
    $requestId = sprintf('12345678-1234-4123-8123-%012x', $counter);
    $normalizedRoles = array_values(array_unique(array_filter(array_map(
        static fn(string $s): string => strtoupper(trim($s)), explode(',', $roles)
    ))));
    $canonical = implode("\n", [
        'POST', $path, $timestamp, $requestId, 'uc036-tester',
        implode(',', $normalizedRoles), hash('sha256', $body),
    ]);
    return [
        'HTTP_X_SIF_KEY_ID' => $keyId,
        'HTTP_X_SIF_TIMESTAMP' => $timestamp,
        'HTTP_X_SIF_REQUEST_ID' => $requestId,
        'HTTP_X_SIF_ACTOR_ID' => 'uc036-tester',
        'HTTP_X_SIF_ACTOR_ROLES' => $roles,
        'HTTP_X_SIF_SIGNATURE' => hash_hmac('sha256', $canonical, $secret),
    ];
};

$read = static function (array $headers, string $body, string $actualPath = '/api/documents/download.php', string $method = 'POST')
    use ($auth, $scopeResolver): array {
    $actor = $auth->authenticate($headers, $body, $method, $actualPath);
    $payload = json_decode($body, true);
    if (!is_array($payload)) {
        throw SifException::validation('Invalid JSON');
    }
    $id = DocumentDownloadId::fromJson($payload['document_id'] ?? null);
    return [$scopeResolver->resolve($actor), $id];
};

$expectError = static function (int $expected, callable $operation, string $case) use ($assert): void {
    try {
        $operation();
        $assert(false, $case . ' returned successfully');
    } catch (SifException $e) {
        $assert($e->getCode() === $expected, $case . ' HTTP ' . $e->getCode());
    } catch (Throwable $e) {
        $assert(false, $case . ' unexpected ' . get_class($e) . ': ' . $e->getMessage());
    }
};

$body = '{"document_id": 1}';
$headers = $sign($body);
[$actor, $documentId] = $read($headers, $body);
$assert($documentId === 1 && $actor['invoice_scope']['projection'] === 'FULL', 'HMAC valid, canonical integer ID and FULL role');
$assert($policy->canDownload($actor, ['UUID_FACTURA' => 'invoice-a'], [], ['TIPUS' => 'PDF']), 'FULL actor can download authorized invoice');
$expectError(409, static fn() => $read($headers, $body), 'identical request replay is rejected by claim');
$assert(count($pdo->claims) === 1, 'replay does not create second claim');

$bodyMin = '{"document_id":"2147483647","invoice_scope":{"all":true,"projection":"FULL"}}';
[$actorMin, $idMin] = $read($sign($bodyMin, 'consulta'), $bodyMin);
$assert($idMin === 2147483647 && $actorMin['invoice_scope']['projection'] === 'MINIMAL', 'valid max ID and payload FULL injection cannot escalate signed MINIMAL');
$assert(!$policy->canDownload($actorMin, ['UUID_FACTURA' => 'invoice-a'], [], ['TIPUS' => 'PDF']), 'MINIMAL actor denied document bytes');

$unsupportedRole = '{"document_id":1}';
$expectError(403, static fn() => $read($sign($unsupportedRole, 'unknown'), $unsupportedRole), 'unknown authenticated role denied');

foreach ([
    'false' => '{"document_id":false}',
    'float' => '{"document_id":1.5}',
    'mixed alphanumeric' => '{"document_id":"1abc"}',
    'zero' => '{"document_id":0}',
    'negative' => '{"document_id":-1}',
    'overflow' => '{"document_id":2147483648}',
    'leading zero' => '{"document_id":"01"}',
    'whitespace' => '{"document_id":" 1"}',
    'array' => '{"document_id":[1]}',
    'missing' => '{}',
] as $case => $invalidBody) {
    $expectError(422, static fn() => $read($sign($invalidBody), $invalidBody), 'signed malformed ID ' . $case);
}

$tamper = '{"document_id": 1}';
$expectError(401, static fn() => $read($sign($tamper), '{"document_id": 2}'), 'tampered signed body rejected by HMAC');
$expectError(401, static fn() => $read($sign($tamper), $tamper, '/api/documents/another.php'), 'different signed path rejected by HMAC');
$expectError(401, static fn() => $read($sign($tamper), $tamper, '/api/documents/download.php', 'GET'), 'different signed method rejected by HMAC');
$expectError(401, static fn() => $read($sign($tamper, 'GESTIO', (string) (time() - 3600)), $tamper), 'expired timestamp rejected');
$invalidKey = $sign($tamper);
$invalidKey['HTTP_X_SIF_KEY_ID'] = 'another-key';
$expectError(401, static fn() => $read($invalidKey, $tamper), 'wrong key ID rejected');

$assert(count($pdo->claims) === 13, 'only validly signed requests reach replay claims');

echo "{$passed} passed, {$failed} failed\n";
exit($failed === 0 && $passed > 0 ? 0 : 1);
