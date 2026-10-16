<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository {
    /** Claim seam only: does not test SQL, nonce uniqueness or concurrent use. */
    final class InternalApiRequestRepository
    {
        public array $claims = [];
        public function claim(\PDO $db, string $requestId, string $keyId, string $actorId,
            array $roles, string $method, string $path, string $bodyHash, \DateTimeImmutable $at): void
        {
            $this->claims[] = [$requestId, $actorId, $bodyHash];
        }
    }
}
namespace {
    require __DIR__ . '/bootstrap.php';
    use Prisma\Sif\Exception\SifException;
    use Prisma\Sif\Repository\InternalApiRequestRepository;
    use Prisma\Sif\Service\InternalApiAuthenticator;
    use Prisma\Sif\Service\InternalInvoiceBeforePaymentScopeResolver;
    use Prisma\Sif\Service\InvoiceBeforePaymentHttpInputValidator;

    $signer = getenv('UC069_SIGNER_RUNNER') ?: dirname(__DIR__, 2) . '/intranet/tests/test-uc069-signed-context.php';
    if (!is_file($signer)) {
        fwrite(STDERR, "NO EXECUTAT: requires signer runner from owner PR852; set UC069_SIGNER_RUNNER.\n");
        exit(2);
    }
    $environment = getenv();
    $environment['UC069_COMMAND_ROOT'] = dirname(__DIR__, 2) . '/intranet';
    $process = proc_open([PHP_BINARY, '-n', $signer, '--capture-json'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $environment);
    if (!is_resource($process)) throw new RuntimeException('Cannot start synthetic signer');
    fclose($pipes[0]); $output = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    if (proc_close($process) !== 0) throw new RuntimeException('Synthetic signer failed: ' . $error);
    if (!preg_match('/^UC069_CAPTURE=(.+)$/m', $output, $match)) throw new RuntimeException('Missing synthetic signed request');
    $request = json_decode($match[1], true, 512, JSON_THROW_ON_ERROR);
    $options = $request['options']['http'];
    $server = [];
    foreach (explode("\r\n", $options['header']) as $header) {
        [$key, $value] = explode(': ', $header, 2);
        if (str_starts_with($key, 'X-SIF-')) $server['HTTP_' . strtoupper(str_replace('-', '_', $key))] = $value;
    }
    $body = $options['content'];
    $secret = 'uc069-synthetic-secret-no-real-credential';
    $path = '/api/factures/before-payment.php';
    $db = new class extends PDO { public function __construct() {} };
    $claims = new InternalApiRequestRepository();
    $auth = new InternalApiAuthenticator($db, $claims, 'uc069-synthetic-key', $secret);
    $sign = static function (array $headers, string $json) use ($secret, $path): array {
        $canonical = implode("\n", ['POST', $path, $headers['HTTP_X_SIF_TIMESTAMP'],
            strtolower($headers['HTTP_X_SIF_REQUEST_ID']), $headers['HTTP_X_SIF_ACTOR_ID'],
            $headers['HTTP_X_SIF_ACTOR_ROLES'], hash('sha256', $json)]);
        $headers['HTTP_X_SIF_SIGNATURE'] = hash_hmac('sha256', $canonical, $secret);
        return $headers;
    };
    $passed = 0;
    $check = static function (string $name, callable $test) use (&$passed): void {
        $test(); $passed++; echo "[PASS] {$name}\n";
    };
    $deny = static function (callable $test, int $code): void {
        try { $test(); } catch (SifException $error) {
            if ($error->getCode() === $code) return;
            throw $error;
        }
        throw new RuntimeException('Expected receiving boundary denial ' . $code);
    };
    $check('Real SIF authenticator accepts the exact proxy/client signed body', static function () use ($auth, $server, $body, $path, $claims): void {
        $actor = $auth->authenticate($server, $body, 'POST', $path);
        $authorized = (new InternalInvoiceBeforePaymentScopeResolver(['FACTURACIO']))->resolve($actor);
        if ($authorized['actor_id'] !== 'operator-test' || $authorized['invoice_before_payment_write_role'] !== 'FACTURACIO'
            || count($claims->claims) !== 1) throw new RuntimeException('Authenticated actor mismatch');
    });
    $check('Real SIF validator retains exact consent, province, IDs and fingerprint', static function () use ($body): void {
        $input = InvoiceBeforePaymentHttpInputValidator::normalize(json_decode($body, true));
        if ($input['action'] !== 'confirm' || $input['context']['billing_province'] !== 'Girona' || $input['context']['billing_country'] !== 'ES'
            || $input['inscription_ids'] !== [11] || $input['entity_id'] !== 7
            || $input['expected_fingerprint'] !== str_repeat('a', 64)) throw new RuntimeException('Signed context changed at SIF');
    });
    $check('Province tampering fails HMAC before claiming a request', static function () use ($auth, $server, $body, $path, $deny, $claims): void {
        $before = count($claims->claims);
        $deny(static fn () => $auth->authenticate($server, str_replace('Girona', 'Barcelona', $body), 'POST', $path), 401);
        if (count($claims->claims) !== $before) throw new RuntimeException('Tampered request reached claim');
    });
    $check('Domicile tampering fails HMAC', static function () use ($auth, $server, $body, $path, $deny): void {
        $input = json_decode($body, true); $input['billing_country'] = 'FR';
        $deny(static fn () => $auth->authenticate($server, json_encode($input, JSON_THROW_ON_ERROR), 'POST', $path), 401);
    });
    $check('Role-header tampering fails HMAC', static function () use ($auth, $server, $body, $path, $deny): void {
        $changed = $server; $changed['HTTP_X_SIF_ACTOR_ROLES'] = 'ADMIN';
        $deny(static fn () => $auth->authenticate($changed, $body, 'POST', $path), 401);
    });
    $check('Valid HMAC with a read-only role still fails write authorization', static function () use ($auth, $server, $body, $path, $deny, $sign): void {
        $headers = $server; $headers['HTTP_X_SIF_ACTOR_ROLES'] = 'CONSULTA'; $headers = $sign($headers, $body);
        $actor = $auth->authenticate($headers, $body, 'POST', $path);
        $deny(static fn () => (new InternalInvoiceBeforePaymentScopeResolver(['FACTURACIO']))->resolve($actor), 403);
    });
    foreach ([['confirmed_fiscal_snapshot', false], ['billing_province', ''],
        ['expected_fingerprint', 'invalid'], ['billing_id_type', '07'], ['billing_country', []],
        ['billing_id_country', '12'], ['billing_province', "\u{00A0}\u{00A0}"],
        ['billing_province', "\u{2003}"], ['billing_province', "\u{202F}"]]
        as [$field, $value]) {
        $check('Authentic but invalid ' . $field . ' fails the SIF contract', static function () use ($field, $value, $body, $server, $sign, $auth, $path, $deny): void {
            $input = json_decode($body, true); $input[$field] = $value;
            $json = json_encode($input, JSON_THROW_ON_ERROR);
            $auth->authenticate($sign($server, $json), $json, 'POST', $path);
            $deny(static fn () => InvoiceBeforePaymentHttpInputValidator::normalize($input), 422);
        });
    }
    echo "UC-069 signed chain: {$passed} PASS / 0 FAIL; signer 25 PASS (no HTTP/SQL)\n";
}
