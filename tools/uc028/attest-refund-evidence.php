<?php

declare(strict_types=1);

namespace Prisma\Tools\Uc028;

// Independent/offline tool. It must never be included in a PAY/Intranet release.
if (PHP_SAPI !== 'cli') { http_response_code(404); return; }
require_once dirname(__DIR__, 2) . '/sif/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RefundRegistrationEvidenceSource as PrivateSource;
use Prisma\Sif\Service\RefundRegistrationEvidenceVerifier as Verifier;

/**
 * Packages facts already verified by an independently authorized attestor.
 * It does not inspect a bank account, execute a return, or establish authority
 * from a browser flag. PAY never receives the private signing key.
 */
final class IndependentRefundAttestor
{
    private const POLICY_VERSION = 'UC028-INDEPENDENT-ATTESTOR-v1';
    private const INPUT_FIELDS = ['external_refund_id', 'provider', 'method', 'reference', 'bank',
        'status', 'amount', 'currency', 'settled_at', 'beneficiary', 'allocations', 'notification'];

    public function attest(string $policyFile, string $payloadFile, string $sourceFile, string $outputFile): array
    {
        [$policy, $config] = $this->policy($policyFile);
        $payload = $this->jsonFile($payloadFile, 131072);
        self::keys($payload, self::INPUT_FIELDS);
        $source = $this->readFile($sourceFile, 4 * 1024 * 1024);
        $this->assertAllowed($payload, $policy, $config);
        $this->outputPath($outputFile);
        if (file_exists($outputFile) || is_link($outputFile)) {
            return $this->reuse($outputFile, $payload, $source, $policy, $config);
        }
        $document = $payload + [
            'version' => Verifier::VERSION, 'key_id' => $policy['key_id'],
            'environment' => $policy['environment'], 'verified_by' => $policy['verified_by'],
            'verified_at' => (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))->format('Y-m-d H:i:s'),
            'source_evidence_sha256' => hash('sha256', $source),
        ];
        $secretText = $this->readFile($policy['private_key_file'], 130);
        $secret = null;
        try {
            if (preg_match('/^[a-f0-9]{128}(?:\r?\n)?$/Di', $secretText) !== 1) {
                throw SifException::validation('Independent attestor requires a private Ed25519 secret-key file');
            }
            $secret = hex2bin(trim($secretText));
            if (!is_string($secret) || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
                throw SifException::validation('Independent attestor signing key is invalid');
            }
            $public = sodium_crypto_sign_publickey_from_secretkey($secret);
            $expected = $config['refund_registration']['evidence_keys'][$policy['key_id']]['public_key_hex'];
            if (!hash_equals(strtolower($expected), bin2hex($public))) {
                throw SifException::conflict('Independent signing key does not match the approved public identity');
            }
            $document['signature'] = base64_encode(sodium_crypto_sign_detached(Verifier::signingMessage($document), $secret));
        } finally {
            if (is_string($secret)) sodium_memzero($secret);
            sodium_memzero($secretText);
        }
        // One canonical verifier validates every amount, allocation, identity,
        // chronology, consent, contact and source hash before anything is emitted.
        $verified = (new Verifier($config))->verify($document, $source);
        $bytes = Verifier::canonicalJson($document) . "\n";
        if (strlen($bytes) > 131072) throw SifException::validation('Independent attestation exceeds its private envelope limit');
        if (!$this->publishOnce($outputFile, $bytes)) {
            // A concurrent publisher may have completed the same original facts.
            return $this->reuse($outputFile, $payload, $source, $policy, $config);
        }
        return ['ok' => true, 'state' => 'ATTESTED_PRIVATE_DOCUMENT', 'evidence_id' => $verified['evidence_id'],
            'output_created' => true, 'idempotency_reused' => false, 'creates_payment' => false];
    }

    /** Verify an existing document without opening or requiring its private key. */
    public function check(string $policyFile, string $documentFile, string $sourceFile): array
    {
        [$policy, $config] = $this->policy($policyFile);
        $document = $this->jsonFile($documentFile, 131072);
        $source = $this->readFile($sourceFile, 4 * 1024 * 1024);
        $verified = $this->verifyBound($document, $source, $policy, $config);
        return ['ok' => true, 'state' => 'VERIFIED_INDEPENDENT_ATTESTATION',
            'evidence_id' => $verified['evidence_id'], 'creates_payment' => false];
    }

    private function policy(string $path): array
    {
        if (!function_exists('sodium_crypto_sign_detached') || !function_exists('sodium_crypto_sign_verify_detached')) {
            throw SifException::unavailable('Independent attestor requires PHP sodium');
        }
        $policy = $this->jsonFile($path, 16384);
        self::keys($policy, ['version', 'environment', 'key_id', 'verified_by', 'authority_ref',
            'trusted_keys_file', 'private_key_file']);
        if ($policy['version'] !== self::POLICY_VERSION
            || !in_array($policy['environment'], ['development', 'test', 'preproduction', 'production'], true)
            || !is_string($policy['key_id']) || preg_match('/^[A-Za-z0-9._-]{1,80}$/D', $policy['key_id']) !== 1
            || !is_string($policy['verified_by']) || preg_match('/^[A-Za-z0-9][A-Za-z0-9@._:-]{0,119}$/D', $policy['verified_by']) !== 1
            || !is_string($policy['authority_ref']) || preg_match('/^[A-Za-z0-9][A-Za-z0-9._:\/|\-]{0,159}$/D', $policy['authority_ref']) !== 1
            || str_contains($policy['authority_ref'], '://') || str_contains($policy['authority_ref'], '..')
            || !is_string($policy['trusted_keys_file']) || !is_string($policy['private_key_file'])) {
            throw SifException::validation('Independent attestor policy is incomplete or invalid');
        }
        $keys = $this->jsonFile($policy['trusted_keys_file'], 65536);
        $key = $keys[$policy['key_id']] ?? null;
        if (!is_array($key)) throw SifException::forbidden('Independent attestor key is not in the approved trust map');
        self::keys($key, ['public_key_hex', 'environment', 'methods', 'providers']);
        if ($key['environment'] !== $policy['environment']
            || !is_string($key['public_key_hex']) || preg_match('/^[a-f0-9]{64}$/Di', $key['public_key_hex']) !== 1
            || !is_array($key['methods']) || !array_is_list($key['methods']) || $key['methods'] === []
            || !is_array($key['providers']) || !array_is_list($key['providers']) || $key['providers'] === []) {
            throw SifException::forbidden('Independent attestor trust scope is invalid');
        }
        foreach ($key['methods'] as $method) {
            if (!in_array($method, ['TRANSFERENCIA', 'MANUAL', 'REDSYS'], true)) {
                throw SifException::forbidden('Independent attestor trust method is unsupported');
            }
        }
        foreach ($key['providers'] as $provider) {
            if (!is_string($provider) || $provider === '' || trim($provider) !== $provider
                || mb_strlen($provider, 'UTF-8') > 80 || preg_match('/[\x00-\x1f\x7f]/u', $provider) !== 0) {
                throw SifException::forbidden('Independent attestor trust provider is invalid');
            }
        }
        // Validate the key's location even in check mode, but never read it there.
        $this->assertIndependentDirectory(dirname($policy['private_key_file']));
        if (basename($policy['private_key_file']) === '' || str_contains($policy['private_key_file'], "\0")) {
            throw SifException::validation('Independent signing-key path is invalid');
        }
        return [$policy, ['env' => $policy['environment'], 'refund_registration' => ['evidence_keys' => $keys]]];
    }

    private function assertAllowed(array $payload, array $policy, array $config): void
    {
        $key = $config['refund_registration']['evidence_keys'][$policy['key_id']];
        if (!in_array($payload['method'] ?? null, $key['methods'], true)
            || !in_array($payload['provider'] ?? null, $key['providers'], true)) {
            throw SifException::forbidden('Independent attestor is not authorized for this method or provider');
        }
    }

    private function verifyBound(array $document, string $source, array $policy, array $config): array
    {
        if (($document['key_id'] ?? null) !== $policy['key_id']
            || ($document['environment'] ?? null) !== $policy['environment']
            || ($document['verified_by'] ?? null) !== $policy['verified_by']) {
            throw SifException::conflict('Attestation does not belong to the configured independent signer');
        }
        return (new Verifier($config))->verify($document, $source);
    }

    private function reuse(string $path, array $payload, string $source, array $policy, array $config): array
    {
        $document = $this->jsonFile($path, 131072);
        $verified = $this->verifyBound($document, $source, $policy, $config);
        $original = array_intersect_key($document, array_flip(self::INPUT_FIELDS));
        if (!hash_equals(Verifier::canonicalJson($original), Verifier::canonicalJson($payload))) {
            throw SifException::conflict('Immutable attestation already belongs to different original facts');
        }
        return ['ok' => true, 'state' => 'ATTESTED_PRIVATE_DOCUMENT', 'evidence_id' => $verified['evidence_id'],
            'output_created' => false, 'idempotency_reused' => true, 'creates_payment' => false];
    }

    private function jsonFile(string $path, int $limit): array
    {
        $bytes = $this->readFile($path, $limit);
        try { $decoded = json_decode($bytes, true, 32, JSON_THROW_ON_ERROR); }
        catch (\Throwable) { throw SifException::validation('Private attestor JSON is invalid'); }
        if (!is_array($decoded) || array_is_list($decoded)) throw SifException::validation('Private attestor JSON object is required');
        return $decoded;
    }

    private function readFile(string $path, int $limit): string
    {
        $this->assertIndependentDirectory(dirname($path));
        $mode = @fileperms($path);
        if ($mode === false || ($mode & 0777) !== 0600) {
            throw SifException::unavailable('Independent attestor files must have private 0600 permissions');
        }
        return PrivateSource::readPrivateFile($path, $limit);
    }

    private function assertIndependentDirectory(string $directory): void
    {
        $real = PrivateSource::assertPrivateDirectory($directory);
        // The reviewed checkout may supply pure validation code, but no PAY or
        // channel directory may custody independent private signing material.
        $repository = dirname(__DIR__, 2);
        foreach (['sif', 'web', 'intranet', 'intranet-alumne', 'intranet-tutor', 'original', 'codi-drive'] as $channel) {
            $root = $repository . '/' . $channel;
            if ($real === $root || str_starts_with($real, $root . '/')) {
                throw SifException::forbidden('Independent signer custody must remain outside PAY and channel trees');
            }
        }
    }

    private function outputPath(string $path): void
    {
        $this->assertIndependentDirectory(dirname($path));
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,119}\.json$/D', basename($path)) !== 1
            || str_contains(basename($path), '..') || str_contains($path, "\0")) {
            throw SifException::validation('Private attestation output must be a JSON filename');
        }
    }

    /** Atomic publication by exclusive hard link; no existing output is replaced. */
    private function publishOnce(string $path, string $bytes): bool
    {
        $temporary = dirname($path) . '/.uc028-attestation-' . bin2hex(random_bytes(16));
        $oldMask = umask(0077);
        try { $handle = @fopen($temporary, 'xb'); }
        finally { umask($oldMask); }
        if ($handle === false) throw SifException::unavailable('Could not stage private attestation');
        try {
            if (!chmod($temporary, 0600)) throw SifException::unavailable('Could not protect private attestation');
            $offset = 0;
            while ($offset < strlen($bytes)) {
                $written = fwrite($handle, substr($bytes, $offset));
                if (!is_int($written) || $written < 1) throw SifException::unavailable('Private attestation write was not acknowledged');
                $offset += $written;
            }
            if (!fflush($handle) || (function_exists('fsync') && !fsync($handle))) {
                throw SifException::unavailable('Private attestation durability was not acknowledged');
            }
            if (@link($temporary, $path)) return true;
            if (file_exists($path) || is_link($path)) return false;
            throw SifException::unavailable('Could not publish immutable private attestation');
        } finally {
            fclose($handle);
            @unlink($temporary);
        }
    }

    private static function keys(array $value, array $expected): void
    {
        $actual = array_keys($value); sort($actual); sort($expected);
        if ($actual !== $expected) throw SifException::validation('Private attestor fields are missing or unsupported');
    }
}

function main(array $arguments): int
{
    $usage = "Usage:\n"
        . "  php tools/uc028/attest-refund-evidence.php --attest --config=/private/policy.json --payload=/private/facts.json --source=/private/source-document --output=/private/attestation.json\n"
        . "  php tools/uc028/attest-refund-evidence.php --check --config=/private/policy.json --document=/private/attestation.json --source=/private/source-document\n";
    if (count($arguments) === 2 && $arguments[1] === '--help') { fwrite(STDOUT, $usage); return 0; }
    try {
        $mode = $arguments[1] ?? '';
        if (!in_array($mode, ['--attest', '--check'], true)) throw new \InvalidArgumentException('mode');
        $expected = $mode === '--attest' ? ['config','payload','source','output'] : ['config','document','source'];
        $options = [];
        foreach (array_slice($arguments, 2) as $argument) {
            if (!is_string($argument) || preg_match('/^--([a-z]+)=(.+)$/D', $argument, $match) !== 1
                || !in_array($match[1], $expected, true) || isset($options[$match[1]])) throw new \InvalidArgumentException('option');
            $options[$match[1]] = $match[2];
        }
        if (count($options) !== count($expected)) throw new \InvalidArgumentException('missing option');
    } catch (\InvalidArgumentException) {
        fwrite(STDERR, $usage); return 2;
    }
    try {
        $service = new IndependentRefundAttestor();
        $result = $mode === '--attest'
            ? $service->attest($options['config'], $options['payload'], $options['source'], $options['output'])
            : $service->check($options['config'], $options['document'], $options['source']);
        fwrite(STDOUT, json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . PHP_EOL);
        return 0;
    } catch (SifException $error) {
        fwrite(STDERR, json_encode(['ok' => false, 'error' => $error->getMessage(), 'code' => $error->getCode(),
            'creates_payment' => false], JSON_THROW_ON_ERROR) . PHP_EOL);
        return 1;
    } catch (\Throwable) {
        fwrite(STDERR, "Independent attestation could not be confirmed. No private material was returned; retry the same output.\n");
        return 1;
    }
}

if (isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    exit(main($argv));
}
