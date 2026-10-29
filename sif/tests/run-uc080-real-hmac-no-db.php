<?php

declare(strict_types=1);

// Uses the actual HMAC authenticator and replay repository, with synthetic PDO.
// No MySQL, HTTP listener, production secrets, filesystem writes or side effects.
if (PHP_SAPI !== 'cli') { exit(2); }
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;

final class Uc080HmacPdo extends PDO
{
    public array $claims = [];
    public string $failure = '';
    public bool $activeTransaction = false;
    public function __construct() {}
    public function inTransaction(): bool { return $this->activeTransaction; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_contains($query, 'INSERT INTO internal_api_request')) {
            throw new RuntimeException('Unexpected SQL by authenticator');
        }
        return $this->failure === 'PREPARE' ? false : new Uc080HmacStatement($this);
    }
}

final class Uc080HmacStatement extends PDOStatement
{
    private string $sqlState = '00000';
    public function __construct(private Uc080HmacPdo $db) {}
    public function execute(?array $params = null): bool
    {
        if ($this->db->failure === 'EXECUTE') {
            $this->sqlState = 'HY000';
            return false;
        }
        $requestId = (string) ($params[0] ?? '');
        if (isset($this->db->claims[$requestId])) {
            $this->sqlState = '23000';
            return false;
        }
        $this->db->claims[$requestId] = $params;
        if ($this->db->failure === 'TRANSACTION') {
            $this->db->activeTransaction = true;
        }
        return true;
    }
    public function errorCode(): ?string { return $this->sqlState; }
}

$pdo = new Uc080HmacPdo();
$key = 'uc080-synthetic-key';
$secret = 'UC080-ONLY-SYNTHETIC-NOT-A-REAL-SECRET';
$auth = new InternalApiAuthenticator($pdo, new InternalApiRequestRepository(), $key, $secret);
$body = '{"document_id":17}';
$path = '/api/documents/download.php';
$actor = 'synthetic-operator';
$roles = 'FACTURACIO,SUPORT';
$make = static function (string $body, ?string $id = null, ?int $time = null) use ($key, $secret, $path, $actor, $roles): array {
    $id ??= (new UuidGenerator())->generate();
    $timestamp = (string) ($time ?? time());
    $canonical = implode("\n", ['POST', $path, $timestamp, strtolower($id), $actor, $roles, hash('sha256', $body)]);
    return [
        'HTTP_X_SIF_KEY_ID' => $key,
        'HTTP_X_SIF_TIMESTAMP' => $timestamp,
        'HTTP_X_SIF_REQUEST_ID' => $id,
        'HTTP_X_SIF_ACTOR_ID' => $actor,
        'HTTP_X_SIF_ACTOR_ROLES' => $roles,
        'HTTP_X_SIF_SIGNATURE' => hash_hmac('sha256', $canonical, $secret),
    ];
};
$pass = 0;
$check = static function (bool $ok, string $message) use (&$pass): void {
    if (!$ok) throw new RuntimeException('[FAIL] ' . $message);
    ++$pass;
    echo '[PASS] ' . $message . PHP_EOL;
};
$reject = static function (callable $action, int $status, string $message) use (&$pass, $check, $pdo): void {
    $count = count($pdo->claims);
    try {
        $action();
    } catch (SifException $error) {
        $check($error->getCode() === $status, $message);
        $check(count($pdo->claims) === $count, $message . ' does not claim a new request');
        return;
    }
    throw new RuntimeException('[FAIL] Expected refusal: ' . $message);
};

$headers = $make($body);
$result = $auth->authenticate($headers, $body, 'POST', $path);
$check($result['actor_id'] === $actor && $result['roles'] === ['FACTURACIO', 'SUPORT'], 'valid exact HMAC authenticates a canonical actor');
$check($result['request_id'] === $headers['HTTP_X_SIF_REQUEST_ID'], 'trusted request ID from signed headers');
$row = $pdo->claims[$result['request_id']] ?? null;
$check(is_array($row) && $row[3] === $roles && $row[5] === $path && $row[6] === hash('sha256', $body), 'claim binds roles, endpoint and exact body hash');
$check(count($pdo->claims) === 1, 'exactly one claimed request');
$reject(fn () => $auth->authenticate($headers, $body, 'POST', $path), 409, 'same signed request ID is replay');
$reject(fn () => $auth->authenticate($headers, '{"document_id":18}', 'POST', $path), 401, 'changed body rejected before claim');
$reject(fn () => $auth->authenticate($headers, $body, 'POST', '/api/documents/other.php'), 401, 'wrong signed path rejected');
foreach ([
    'wrong key' => ['HTTP_X_SIF_KEY_ID', 'bad-key'],
    'altered actor' => ['HTTP_X_SIF_ACTOR_ID', 'untrusted-actor'],
    'altered roles' => ['HTTP_X_SIF_ACTOR_ROLES', 'SUPORT'],
    'malformed request UUID' => ['HTTP_X_SIF_REQUEST_ID', 'not-an-uuid'],
    'invalid UTF-8 actor' => ['HTTP_X_SIF_ACTOR_ID', "\xFF"],
    'empty roles' => ['HTTP_X_SIF_ACTOR_ROLES', ''],
    'malformed signature' => ['HTTP_X_SIF_SIGNATURE', 'bad-signature'],
] as $name => [$field, $value]) {
    $bad = $make($body);
    $bad[$field] = $value;
    $reject(fn () => $auth->authenticate($bad, $body, 'POST', $path), 401, $name);
}
$expired = $make($body, null, time() - 1000);
$reject(fn () => $auth->authenticate($expired, $body, 'POST', $path), 401, 'expired but correctly signed request rejected');

foreach (['PREPARE', 'EXECUTE'] as $failure) {
    $pdo->failure = $failure;
    $h = $make($body);
    $reject(fn () => $auth->authenticate($h, $body, 'POST', $path), 503, 'silent PDO claim ' . $failure . ' denied');
}
$pdo->failure = '';
$pdo->activeTransaction = true;
$reject(fn () => $auth->authenticate($make($body), $body, 'POST', $path), 503, 'existing transaction cannot authenticate');
$pdo->activeTransaction = false;
$pdo->failure = 'TRANSACTION';
$before = count($pdo->claims);
try {
    $auth->authenticate($make($body), $body, 'POST', $path);
    throw new RuntimeException('[FAIL] Uncommitted INSERT granted actor');
} catch (SifException $e) {
    $check($e->getCode() === 503, 'implicit transaction after claim blocks authentication');
    $check(count($pdo->claims) === $before + 1, 'synthetic claimed row remains rollbackable');
}
echo "UC-080 real HMAC no-DB: {$pass} PASS, 0 FAIL\n";
