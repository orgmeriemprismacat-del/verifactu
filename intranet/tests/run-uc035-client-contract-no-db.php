<?php

declare(strict_types=1);

// Execute the complete new wrapper with a doubled existing HMAC transport.
// The fixture is isolated: it cannot instantiate curl or open a connection.
$root = dirname(__DIR__);
$directory = sys_get_temp_dir() . '/uc035-client-' . bin2hex(random_bytes(8));
if (!mkdir($directory, 0700)) throw new RuntimeException('Cannot prepare client fixture');
try {
    foreach (['SifFiscalAuditClient.php', 'SifFiscalAuditRuntimeGate.php', 'SifFiscalAuditGrantSession.php'] as $file) {
        if (!copy($root . '/' . $file, $directory . '/' . $file)) throw new RuntimeException('Cannot copy client source');
    }
    file_put_contents($directory . '/SifInternalAeatClient.php', <<<'PHP'
<?php
final class SifInternalAeatClient
{
    public static array $constructor = [];
    public static array $calls = [];
    public static array $response = [];
    public function __construct(...$arguments) { self::$constructor = $arguments; }
    public function request(string $actor, array $roles, array $payload): array
    {
        self::$calls[] = [$actor, $roles, $payload];
        return self::$response;
    }
}
PHP
    );
    file_put_contents($directory . '/invoke.php', <<<'PHP'
<?php
declare(strict_types=1);
putenv('SIF_ENV=test'); putenv('SIF_UC035_READ_ENABLED=1');
putenv('SIF_UC035_GRANTS_ENABLED=1');
putenv('SIF_INTERNAL_FISCAL_AUDIT_URL=http://127.0.0.1:12345/api/fiscal-records/query.php');
require __DIR__ . '/SifFiscalAuditClient.php';
$passed = 0;
$check = static function (bool $ok, string $message) use (&$passed): void {
    if (!$ok) throw new RuntimeException($message); ++$passed;
};
$uuid = 'a1111111-b222-4333-8444-e55555555555';
$client = new SifFiscalAuditClient();
$check(SifInternalAeatClient::$constructor[0] === getenv('SIF_INTERNAL_FISCAL_AUDIT_URL'), 'Uses its dedicated configured target');
$check(SifInternalAeatClient::$constructor[1] === '/api/fiscal-records/query.php', 'Signed path must stay fixed');
$good = ['_http_status' => 200, 'ok' => true, 'data' => [
    'contract_version' => 'uc035.v1', 'invoice' => ['UUID_FACTURA' => $uuid],
    'records' => [], 'chain' => ['status' => 'NOT_APPLICABLE'], 'warnings' => [],
]];
SifInternalAeatClient::$response = $good;
$reply = $client->query('server-actor', ['SERVER_READ_ROLE'], strtoupper($uuid));
$check(SifInternalAeatClient::$calls === [['server-actor', ['SERVER_READ_ROLE'], ['uuid_factura' => $uuid]]], 'Only UUID payload; actor/roles from validated context');
$check($reply === ['ok' => true, 'data' => $good['data']], 'Only the query response envelope is returned');
try { $client->query('server-actor', ['SERVER_READ_ROLE'], 'invalid'); throw new RuntimeException('Invalid UUID accepted'); }
catch (InvalidArgumentException $error) { $check($error->getCode() === 422 && count(SifInternalAeatClient::$calls) === 1, 'Invalid UUID rejected before transport'); }
$cases = [];
foreach ([401 => 502, 403 => 403, 404 => 404, 422 => 422, 500 => 502, 503 => 503] as $status => $expected) {
    $cases[] = [['ok' => false, '_http_status' => $status, 'error' => 'PRIVATE_UPSTREAM_DETAILS'], $expected];
}
$wrong = $good; $wrong['data']['invoice']['UUID_FACTURA'] = 'ffffffff-ffff-4fff-8fff-ffffffffffff'; $cases[] = [$wrong, 502];
$wrong = $good; $wrong['ok'] = false; $cases[] = [$wrong, 502];
$wrong = $good; $wrong['data']['contract_version'] = 'unknown'; $cases[] = [$wrong, 502];
$wrong = $good; $wrong['data']['records'] = null; $cases[] = [$wrong, 502];
$wrong = $good; $wrong['data']['warnings'] = 'not-an-array'; $cases[] = [$wrong, 502];
foreach ($cases as [$response, $expected]) {
    SifInternalAeatClient::$response = $response;
    try { $client->query('server-actor', ['SERVER_READ_ROLE'], $uuid); throw new LogicException('Invalid upstream result accepted'); }
    catch (RuntimeException $error) {
        $check($error->getCode() === $expected && !str_contains($error->getMessage(), 'PRIVATE_UPSTREAM_DETAILS'), 'Wrong identity, malformed response or upstream error must fail closed');
    }
}
if (isset($argv[1])) {
    $fixtures = json_decode(file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR);
    foreach ($fixtures as $name => $data) {
        $input = match ($data['operation']) {
            'search' => ['action'=>'search','filters'=>$data['criteria'],'limit'=>$data['page']['limit']],
            'history' => ['action'=>'history','uuid_factura'=>$data['invoice']['UUID_FACTURA'],'limit'=>$data['page']['limit']],
            'record' => ['action'=>'record','record_id'=>$data['record']['ID'],'limit'=>$data['queues']['limit']],
            'chain' => ['action'=>'chain'],
            'export' => ['action'=>'export','query'=>$data['export']['criteria'],'reason'=>$data['export']['reason']],
        };
        if ($name === 'search_next') $input['cursor'] = $fixtures['search']['page']['next_cursor'];
        SifInternalAeatClient::$response = ['_http_status'=>200,'ok'=>true,'data'=>$data];
        $actor = $data['export']['actor_id'] ?? 'Synthetic auditor';
        $role = $data['export']['authorization_role'] ?? 'AUDITOR_FISCAL';
        $temporary = ($data['scope']['kind'] ?? null) === 'AUDITOR_GRANT';
        if ($temporary) $role = $data['scope']['role'];
        $access = $temporary ? ['grant_id'=>$data['scope']['grant_id'], 'token'=>str_repeat('A',43)] : null;
        $reply = $client->request($actor, [$role], $input, $access);
        $check($reply['data'] === $data, 'Actual SIF v2 DTO accepted with exact identity/evidence: ' . $name);
    }
}
echo "UC-035 query client contract: {$passed} PASS / 0 FAIL; transport doubled, no network\n";
PHP
    );
    $command = [PHP_BINARY, $directory . '/invoke.php'];
    if (isset($argv[1])) $command[] = $argv[1];
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot execute client fixture');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $error = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $exit = proc_close($process);
    if ($exit !== 0 || $error !== '') throw new RuntimeException('Client fixture failed: ' . $output . $error);
    echo $output;
} finally {
    foreach (glob($directory . '/*.php') ?: [] as $file) unlink($file);
    rmdir($directory);
}
