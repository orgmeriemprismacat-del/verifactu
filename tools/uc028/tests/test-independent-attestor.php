<?php

declare(strict_types=1);

require dirname(__DIR__) . '/attest-refund-evidence.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RefundRegistrationEvidenceVerifier as Verifier;
use Prisma\Tools\Uc028\IndependentRefundAttestor;

$passed = 0; $failed = [];
$check = static function (bool $value, string $label) use (&$passed, &$failed): void {
    if ($value) ++$passed; else $failed[] = $label;
};
$reject = static function (callable $work, int $code, string $label) use ($check): void {
    try { $work(); $check(false, $label); }
    catch (SifException $error) { $check($error->getCode() === $code, $label); }
};
$dir = sys_get_temp_dir() . '/uc028-attestor-' . bin2hex(random_bytes(8));
mkdir($dir, 0700);
$write = static function (string $path, mixed $value): void {
    file_put_contents($path, is_array($value) ? json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) : $value);
    chmod($path, 0600); clearstatcache(true, $path);
};
$cli = static function (array $options): array {
    $ini = php_ini_loaded_file();
    $command = [PHP_BINARY, ...(is_string($ini) ? ['-c', $ini] : []),
        dirname(__DIR__) . '/attest-refund-evidence.php', ...$options];
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot execute PHP CLI test');
    fclose($pipes[0]); $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $err = stream_get_contents($pipes[2]); fclose($pipes[2]);
    return [proc_close($process), $out, $err];
};

try {
    $pair = sodium_crypto_sign_keypair();
    $secret = sodium_crypto_sign_secretkey($pair);
    $secretHex = bin2hex($secret);
    $publicHex = bin2hex(sodium_crypto_sign_publickey($pair));
    $source = 'SYNTHETIC independent bank statement: settled external return. No real data.';
    $keys = ['fixture-key' => ['public_key_hex' => $publicHex, 'environment' => 'test',
        'methods' => ['TRANSFERENCIA'], 'providers' => ['SYNTHETIC-BANK']]];
    $policy = ['version' => 'UC028-INDEPENDENT-ATTESTOR-v1', 'environment' => 'test',
        'key_id' => 'fixture-key', 'verified_by' => 'independent-fixture-operator', 'authority_ref' => 'TEST-AUTHORITY:28',
        'trusted_keys_file' => $dir . '/trust.json', 'private_key_file' => $dir . '/secret.hex'];
    $payload = ['external_refund_id' => 'SYNTHETIC-RETURN-28', 'provider' => 'SYNTHETIC-BANK',
        'method' => 'TRANSFERENCIA', 'reference' => 'SYNTHETIC-BANK-REFERENCE-28', 'bank' => 'SYNTHETIC-BANK',
        'status' => 'SETTLED', 'amount' => '40.00', 'currency' => 'EUR',
        'settled_at' => (new DateTimeImmutable('-1 hour', new DateTimeZone('Europe/Madrid')))->format('Y-m-d H:i:s'),
        'beneficiary' => ['type' => 'PERSON', 'ref' => 'SYNTHETIC-OWNER', 'name' => 'Synthetic person',
            'destination_sha256' => hash('sha256', 'synthetic-destination-proof')],
        'allocations' => [['uuid_factura' => '11111111-1111-4111-8111-111111111111', 'source_enrollment_id' => 28,
            'amount' => '40.00', 'origin_payment_uuids' => ['22222222-2222-4222-8222-222222222222'],
            'owner_type' => 'PERSON', 'owner_ref' => 'SYNTHETIC-OWNER', 'ownership_basis' => 'DIRECT',
            'ownership_evidence_ref' => 'TEST-OWNERSHIP:28', 'consent_evidence_ref' => null, 'uuid_credit' => null]],
        'notification' => null];
    $write($dir . '/trust.json', $keys); $write($dir . '/policy.json', $policy);
    $write($dir . '/secret.hex', $secretHex . "\n"); $write($dir . '/facts.json', $payload); $write($dir . '/source.txt', $source);
    $service = new IndependentRefundAttestor();
    $attest = static fn (string $name = 'output.json') => $service->attest($dir . '/policy.json', $dir . '/facts.json', $dir . '/source.txt', $dir . '/' . $name);
    $result = $attest();
    $check($result['ok'] === true && $result['output_created'] === true && $result['creates_payment'] === false, 'native independent producer creates only a private envelope');
    $bytes = file_get_contents($dir . '/output.json'); $document = json_decode($bytes, true, 32, JSON_THROW_ON_ERROR);
    $check((fileperms($dir . '/output.json') & 0777) === 0600, 'published envelope is 0600');
    $check($document['verified_by'] === $policy['verified_by'] && $document['key_id'] === $policy['key_id']
        && $document['environment'] === 'test', 'signer identity/environment/key are bound to private policy');
    $check($document['source_evidence_sha256'] === hash('sha256', $source), 'source digest is derived from exact private bytes');
    $verified = (new Verifier(['env' => 'test', 'refund_registration' => ['evidence_keys' => $keys]]))->verify($document, $source);
    $check($verified['evidence_id'] === $result['evidence_id'], 'produced envelope is accepted by real PAY verifier');
    $again = $attest();
    $check($again['idempotency_reused'] === true && $again['output_created'] === false
        && file_get_contents($dir . '/output.json') === $bytes, 'retry preserves original signature and verified timestamp');
    $check($service->check($dir . '/policy.json', $dir . '/output.json', $dir . '/source.txt')['evidence_id'] === $result['evidence_id'], 'native read-only check');
    $write($dir . '/facts.json', $payload + ['verified_by' => 'browser-actor']);
    $reject(static fn () => $attest('spoof.json'), 422, 'facts cannot override signer identity');
    $check(!file_exists($dir . '/spoof.json'), 'invalid facts publish no document');
    $write($dir . '/facts.json', array_replace($payload, ['reference' => 'DIFFERENT-FACTS']));
    $reject(static fn () => $attest(), 409, 'existing output cannot be replaced by changed facts');
    $check(file_get_contents($dir . '/output.json') === $bytes, 'immutable output remains byte-identical after conflict');
    $write($dir . '/facts.json', array_replace($payload, ['amount' => 40]));
    $reject(static fn () => $attest('float-money.json'), 422, 'shared verifier rejects floating/numeric money before publication');
    $check(!file_exists($dir . '/float-money.json'), 'invalid monetary input cannot leave an envelope');
    $write($dir . '/facts.json', array_replace($payload, ['method' => 'REDSYS']));
    $reject(static fn () => $attest('redsys.json'), 403, 'transfer signer cannot attest Redsys');
    $write($dir . '/facts.json', array_replace($payload, ['provider' => 'UNAPPROVED-PROVIDER']));
    $reject(static fn () => $attest('provider.json'), 403, 'provider allowlist is enforced');
    $write($dir . '/facts.json', $payload);
    $write($dir . '/policy.json', array_replace($policy, ['environment' => 'production']));
    $reject(static fn () => $attest('environment.json'), 403, 'environment is bound to approved trust scope');
    $write($dir . '/policy.json', array_replace($policy, ['key_id' => 'unapproved-key']));
    $reject(static fn () => $attest('key-id.json'), 403, 'unapproved signer key denied');
    $write($dir . '/policy.json', $policy);
    $other = sodium_crypto_sign_keypair();
    $write($dir . '/secret.hex', bin2hex(sodium_crypto_sign_secretkey($other)));
    $reject(static fn () => $attest('wrong-key.json'), 409, 'private key must match approved public identity');
    $write($dir . '/secret.hex', $secretHex . "\n");
    chmod($dir . '/secret.hex', 0644); clearstatcache(true, $dir . '/secret.hex');
    $reject(static fn () => $attest('public-keyfile.json'), 503, 'world-readable secret key rejected');
    chmod($dir . '/secret.hex', 0600); clearstatcache(true, $dir . '/secret.hex');
    symlink($dir . '/secret.hex', $dir . '/secret-link.hex');
    $write($dir . '/policy.json', array_replace($policy, ['private_key_file' => $dir . '/secret-link.hex']));
    $reject(static fn () => $attest('symlink-key.json'), 503, 'symlink key rejected');
    $write($dir . '/policy.json', array_replace($policy, ['private_key_file' => dirname(__DIR__, 3) . '/sif/config/sif.php']));
    $reject(static fn () => $attest('pay-custody.json'), 403, 'signing key cannot be custodied in PAY tree');
    $write($dir . '/policy.json', $policy);
    mkdir($dir . '/public', 0700);
    $reject(static fn () => $service->attest($dir . '/policy.json', $dir . '/facts.json', $dir . '/source.txt', $dir . '/public/envelope.json'), 503, 'public output directory rejected');
    $write($dir . '/source.txt', $source . 'changed');
    $reject(static fn () => $service->check($dir . '/policy.json', $dir . '/output.json', $dir . '/source.txt'), 409, 'check detects changed source bytes');
    $write($dir . '/source.txt', $source);
    $altered = $document; $altered['verified_by'] = 'another-operator';
    $unsigned = $altered; unset($unsigned['signature']);
    $altered['signature'] = base64_encode(sodium_crypto_sign_detached(Verifier::signingMessage($unsigned), $secret));
    $write($dir . '/foreign-operator.json', $altered);
    $reject(static fn () => $service->check($dir . '/policy.json', $dir . '/foreign-operator.json', $dir . '/source.txt'), 409, 'even valid signature cannot override configured attestor identity');

    $base = ['--config=' . $dir . '/policy.json', '--source=' . $dir . '/source.txt'];
    [$status, $out, $err] = $cli(['--attest', ...$base, '--payload=' . $dir . '/facts.json', '--output=' . $dir . '/cli.json']);
    if ($status !== 0) throw new RuntimeException('Synthetic CLI fixture failed: ' . $status . ' ' . $err);
    $reply = json_decode($out, true, 32, JSON_THROW_ON_ERROR);
    $check($status === 0 && $err === '' && $reply['output_created'] === true, 'real CLI attests valid independently configured facts');
    $check(!str_contains($out . $err, $secretHex) && !str_contains($out . $err, $source)
        && !str_contains($out . $err, $document['signature']) && !str_contains($out . $err, 'SYNTHETIC-OWNER'), 'CLI returns neither private key, envelope, source nor beneficiary');
    [$status, $out, $err] = $cli(['--attest', ...$base, '--payload=' . $dir . '/facts.json', '--output=' . $dir . '/cli.json']);
    $check($status === 0 && json_decode($out, true)['idempotency_reused'] === true, 'real CLI retry is immutable');
    rename($dir . '/secret.hex', $dir . '/secret-held-offline.hex');
    [$status, $out, $err] = $cli(['--check', ...$base, '--document=' . $dir . '/cli.json']);
    $check($status === 0 && $err === '' && json_decode($out, true)['state'] === 'VERIFIED_INDEPENDENT_ATTESTATION', 'real CLI check succeeds with private key physically absent');
    [$status, $out, $err] = $cli(['--attest', ...$base, '--payload=' . $dir . '/facts.json', '--output=' . $dir . '/missing-key.json']);
    $check($status === 1 && $out === '' && !file_exists($dir . '/missing-key.json'), 'fresh CLI signing fails without private key');
    rename($dir . '/secret-held-offline.hex', $dir . '/secret.hex');
    $creditFacts = $payload;
    $creditRights = ['uuid_credit' => '55555555-5555-4555-8555-555555555555',
        'owner_type' => 'PERSON', 'owner_ref' => 'SYNTHETIC-OWNER', 'ownership_basis' => 'DIRECT',
        'ownership_evidence_ref' => 'TEST-RIGHT-OVER-EXACT-INTERMEDIATE-CREDIT', 'consent_evidence_ref' => null];
    $creditFacts['allocations'][0]['credit_ownership_bindings'] = [$creditRights];
    $write($dir . '/facts.json', $creditFacts);
    [$status, $out, $err] = $cli(['--attest', ...$base, '--payload=' . $dir . '/facts.json', '--output=' . $dir . '/credit-rights.json']);
    $creditDocument = $status === 0 ? json_decode(file_get_contents($dir . '/credit-rights.json'), true, 32, JSON_THROW_ON_ERROR) : [];
    $creditVerified = $status === 0 ? (new Verifier(['env' => 'test', 'refund_registration' => ['evidence_keys' => $keys]]))->verify($creditDocument, $source) : [];
    $check($status === 0 && $err === '' && Verifier::canonicalJson($creditVerified['allocations'][0]['credit_ownership_bindings'] ?? []) === Verifier::canonicalJson([$creditRights]),
        'real CLI preserves and signs exact intermediate-credit rights accepted by PAY');
    unset($creditFacts['allocations'][0]['credit_ownership_bindings'][0]['ownership_evidence_ref']);
    $write($dir . '/facts.json', $creditFacts);
    [$status, $out, $err] = $cli(['--attest', ...$base, '--payload=' . $dir . '/facts.json', '--output=' . $dir . '/unproved-credit.json']);
    $check($status === 1 && $out === '' && !file_exists($dir . '/unproved-credit.json'),
        'real CLI refuses an intermediate-credit identity without its exact right evidence');
    $write($dir . '/facts.json', $payload + ['bank_verified' => true]);
    [$status, $out, $err] = $cli(['--attest', ...$base, '--payload=' . $dir . '/facts.json', '--output=' . $dir . '/boolean.json']);
    $check($status === 1 && $out === '' && !file_exists($dir . '/boolean.json'), 'CLI cannot turn a human browser boolean into a signed contract');
    $write($dir . '/facts.json', $payload);
    foreach ([['--attest', ...$base, '--key=' . $secretHex], ['--check', ...$base, '--document=' . $dir . '/cli.json', '--config=' . $dir . '/policy.json'], ['--unknown'], ['--check']] as $args) {
        [$status, $out, $err] = $cli($args);
        $check($status === 2 && !str_contains($out . $err, $secretHex), 'invalid CLI options cannot accept/echo literal signing secrets');
    }
    $check(glob($dir . '/.uc028-attestation-*') === [], 'no staging envelope remains after completed publication');
} finally {
    foreach (glob($dir . '/*') ?: [] as $file) {
        if (is_file($file) || is_link($file)) unlink($file);
        elseif (is_dir($file)) rmdir($file);
    }
    foreach (glob($dir . '/.uc028-attestation-*') ?: [] as $file) unlink($file);
    rmdir($dir);
    if (isset($secret) && is_string($secret)) sodium_memzero($secret);
    if (isset($secretHex) && is_string($secretHex)) sodium_memzero($secretHex);
}
foreach ($failed as $failure) fwrite(STDERR, 'FAIL ' . $failure . "\n");
echo 'UC028 independent attestor: ' . $passed . ' PASS / ' . count($failed) . " FAIL (native PHP/CLI, synthetic private evidence, no DB/network)\n";
exit($failed === [] ? 0 : 1);
