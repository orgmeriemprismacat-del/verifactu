<?php

declare(strict_types=1);

namespace Prisma\Sif\Exception {
    final class SifException extends \RuntimeException {
        public static function unauthorized(string $message): self { return new self($message, 401); }
        public static function conflict(string $message): self { return new self($message, 409); }
    }
}
namespace Prisma\Sif\Repository {
    use Prisma\Sif\Exception\SifException;
    final class InternalApiRequestRepository {
        public array $seen = [];
        public array $claims = [];
        public function claim(\PDO $db, string $requestId, string $key, string $actor,
            array $roles, string $method, string $path, string $hash, \DateTimeImmutable $when): void {
            if (isset($this->seen[$requestId])) throw SifException::conflict('Duplicate request');
            $this->seen[$requestId] = true;
            $this->claims[] = compact('requestId', 'key', 'actor', 'roles', 'method', 'path', 'hash', 'when');
        }
    }
}
namespace {
    use Prisma\Sif\Exception\SifException;
    use Prisma\Sif\Repository\InternalApiRequestRepository;
    use Prisma\Sif\Service\InternalApiAuthenticator;

    // On lightweight CLI installations, the production authenticator's Unicode
    // length check is harmless for the intentionally ASCII-only fixture actor.
    if (!function_exists('mb_strlen')) {
        function mb_strlen(string $str, ?string $encoding = null): int { return strlen($str); }
    }
    require __DIR__ . '/../src/Service/InternalApiAuthenticator.php';
    final class Uc063AuthPdo extends PDO { public function __construct() {} }

    $secret = 'UC063_OFFLINE_SYNTHETIC_HMAC_SECRET_NOT_FOR_HOSTING';
    $key = 'local-uc063';
    $repo = new InternalApiRequestRepository();
    $auth = new InternalApiAuthenticator(new Uc063AuthPdo(), $repo, $key, $secret);
    $passed = $failed = 0;
    $assert = static function (string $name, bool $ok) use (&$passed, &$failed): void {
        echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
        $ok ? ++$passed : ++$failed;
    };
    $n = 0;
    $sign = static function (string $body, string $method = 'POST',
        string $path = '/api/redsys/course-intent.php', string $actor = 'pay-prisma-cat',
        string $roles = 'PAYMENT_CHANNEL', ?int $timestamp = null,
        ?string $requestId = null) use ($key, $secret, &$n): array {
        $n++;
        $at = (string) ($timestamp ?? time());
        $id = $requestId ?? sprintf('00000000-0000-4000-8000-%012d', $n);
        $canonical = implode("\n", [$method, $path, $at, $id, $actor,
            $roles, hash('sha256', $body)]);
        return ['HTTP_X_SIF_KEY_ID' => $key, 'HTTP_X_SIF_TIMESTAMP' => $at,
            'HTTP_X_SIF_REQUEST_ID' => $id, 'HTTP_X_SIF_ACTOR_ID' => $actor,
            'HTTP_X_SIF_ACTOR_ROLES' => $roles,
            'HTTP_X_SIF_SIGNATURE' => hash_hmac('sha256', $canonical, $secret)];
    };
    $body = '{"idpag":42,"requested_amount":"37.50","terminal":"001"}';
    $denied = static function (callable $run, int $code): bool {
        try { $run(); return false; }
        catch (SifException $e) { return $e->getCode() === $code; }
        catch (Throwable) { return false; }
    };
    $headers = $sign($body);
    $actor = $auth->authenticate($headers, $body, 'POST', '/api/redsys/course-intent.php');
    $assert('real HMAC accepts exact signed course intent', $actor['actor_id'] === 'pay-prisma-cat'
        && $actor['roles'] === ['PAYMENT_CHANNEL'] && count($repo->claims) === 1);
    $assert('exact request identity and body hash persisted by claim',
        $repo->claims[0]['hash'] === hash('sha256', $body)
        && $repo->claims[0]['path'] === '/api/redsys/course-intent.php');
    $status = '/api/redsys/course-status.php';
    $headers = $sign($body, path: $status);
    $actor = $auth->authenticate($headers, $body, 'POST', $status);
    $assert('same real signer authenticates status endpoint path', $actor['source_channel'] === 'INTERNAL_API');
    $headers = $sign($body);
    $headers['HTTP_X_SIF_KEY_ID'] = 'invalid-key';
    $assert('wrong key rejected', $denied(fn() => $auth->authenticate($headers, $body, 'POST', '/api/redsys/course-intent.php'), 401));
    $headers = $sign($body);
    $assert('body tamper rejected', $denied(fn() => $auth->authenticate($headers, $body . ' ', 'POST', '/api/redsys/course-intent.php'), 401));
    $headers = $sign($body);
    $assert('path tamper rejected', $denied(fn() => $auth->authenticate($headers, $body, 'POST', $status), 401));
    $headers = $sign($body);
    $assert('method tamper rejected', $denied(fn() => $auth->authenticate($headers, $body, 'GET', '/api/redsys/course-intent.php'), 401));
    $headers = $sign($body);
    $headers['HTTP_X_SIF_ACTOR_ID'] = 'spoofed-actor';
    $assert('actor tamper rejected', $denied(fn() => $auth->authenticate($headers, $body, 'POST', '/api/redsys/course-intent.php'), 401));
    $headers = $sign($body);
    $headers['HTTP_X_SIF_ACTOR_ROLES'] = 'ADMIN';
    $assert('roles tamper rejected', $denied(fn() => $auth->authenticate($headers, $body, 'POST', '/api/redsys/course-intent.php'), 401));
    $headers = $sign($body);
    $headers['HTTP_X_SIF_ACTOR_ROLES'] = '';
    $assert('empty roles rejected', $denied(fn() => $auth->authenticate($headers, $body, 'POST', '/api/redsys/course-intent.php'), 401));
    $headers = $sign($body, timestamp: time() - 3600);
    $assert('expired timestamp rejected', $denied(fn() => $auth->authenticate($headers, $body, 'POST', '/api/redsys/course-intent.php'), 401));
    $headers = $sign($body);
    $headers['HTTP_X_SIF_REQUEST_ID'] = 'not-a-uuid';
    $assert('malformed request UUID rejected', $denied(fn() => $auth->authenticate($headers, $body, 'POST', '/api/redsys/course-intent.php'), 401));
    $headers = $sign($body);
    $headers['HTTP_X_SIF_SIGNATURE'] = str_repeat('a', 64);
    $assert('tampered MAC rejected', $denied(fn() => $auth->authenticate($headers, $body, 'POST', '/api/redsys/course-intent.php'), 401));
    $headers = $sign($body);
    $auth->authenticate($headers, $body, 'POST', '/api/redsys/course-intent.php');
    $assert('replay rejected by request-claim boundary', $denied(fn() => $auth->authenticate($headers, $body, 'POST', '/api/redsys/course-intent.php'), 409));
    $headers = $sign($body, roles: 'ADMIN');
    $roleResult = $auth->authenticate($headers, $body, 'POST', '/api/redsys/course-intent.php');
    $assert('authenticated but unauthorized roles remain distinguishable', $roleResult['roles'] === ['ADMIN']
        && !in_array('PAYMENT_CHANNEL', $roleResult['roles'], true));
    // UC020b staff roles in intra_dev are numeric IDs; HMAC must return them as
    // strings even though PHP casts numeric associative-array keys to int.
    $numericRoles = '1,2,78,INTRANET_DISCOUNTS_READ_GRANTED,INTRANET_DISCOUNTS_WRITE_GRANTED';
    $numericHeaders = $sign($body, roles: $numericRoles);
    $numericResult = $auth->authenticate($numericHeaders, $body, 'POST', '/api/redsys/course-intent.php');
    $assert('HMAC numeric Intranet role IDs remain strings',
        $numericResult['roles'] === ['1', '2', '78',
            'INTRANET_DISCOUNTS_READ_GRANTED', 'INTRANET_DISCOUNTS_WRITE_GRANTED']);
    $assert('HMAC request claim preserves numeric roles as strings',
        ($repo->claims[array_key_last($repo->claims)]['roles'] ?? null) === $numericResult['roles']);
    $zeroHeaders = $sign($body, roles: '0,INTRANET_DISCOUNTS_READ_GRANTED');
    $zeroResult = $auth->authenticate($zeroHeaders, $body, 'POST', '/api/redsys/course-intent.php');
    $assert('numeric role zero is preserved, not inferred as a staff grant',
        $zeroResult['roles'] === ['0', 'INTRANET_DISCOUNTS_READ_GRANTED']);
    $tamperedNumericHeaders = $sign($body, roles: $numericRoles);
    $tamperedNumericHeaders['HTTP_X_SIF_ACTOR_ROLES'] =
        '1,2,79,INTRANET_DISCOUNTS_READ_GRANTED,INTRANET_DISCOUNTS_WRITE_GRANTED';
    $assert('tampering with numeric staff roles still breaks HMAC',
        $denied(fn() => $auth->authenticate(
            $tamperedNumericHeaders, $body, 'POST', '/api/redsys/course-intent.php'
        ), 401));
    $assert('empty verifier secret is rejected before use', (static function () use ($repo, $key): bool {
        try { new InternalApiAuthenticator(new Uc063AuthPdo(), $repo, $key, ''); return false; }
        catch (RuntimeException) { return true; }
    })());
    echo $passed . ' passed, ' . $failed . ' failed' . PHP_EOL;
    exit($failed === 0 && $passed === 20 ? 0 : 1);
}
