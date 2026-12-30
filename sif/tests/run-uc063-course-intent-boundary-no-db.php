<?php

declare(strict_types=1);

namespace Prisma\Sif\Exception {
    final class SifException extends \RuntimeException {
        public static function unauthorized(string $message): self { return new self($message, 401); }
        public static function forbidden(string $message): self { return new self($message, 403); }
        public static function validation(string $message): self { return new self($message, 422); }
    }
}
namespace Prisma\Sif\Http {
    final class JsonResponse {
        public static function send(array $payload, int $status = 200): void {
            \http_response_code($status);
            echo \json_encode($payload, JSON_THROW_ON_ERROR);
        }
        public static function fromThrowable(\Throwable $exception): void {
            self::send(['ok' => false, 'error' => $exception->getMessage()], (int) $exception->getCode());
        }
    }
}
namespace Prisma\Sif\Database {
    final class TestPdo extends \PDO { public function __construct() {} }
    final class ConnectionFactory {
        public static int $legacyCalls = 0;
        public static function make(array $config): \PDO {
            if (\getenv('UC063_INTENT_CASE') === 'pdo-error') {
                throw new \PDOException('mysql:host=private;password=TEST_SECRET_DO_NOT_LEAK');
            }
            if (\getenv('UC063_INTENT_CASE') === 'unavailable') {
                throw new \Prisma\Sif\Exception\SifException('INTERNAL_SECRET_NOT_FOR_CLIENT', 503);
            }
            return new TestPdo();
        }
        public static function makePayCheckoutWebReader(array $config, array $actor, string $source, string $action): \PDO {
            if (($actor['roles'] ?? []) !== ['PAYMENT_CHANNEL'] || $source !== 'CURS' || $action !== 'intent') {
                throw new \LogicException('Unqualified checkout reader fixture');
            }
            ++self::$legacyCalls;
            if (in_array(\getenv('UC063_INTENT_CASE'), ['valid-course', 'valid-maxbody'], true)) return new TestPdo();
            throw new \PDOException('legacy:password=TEST_SECRET_DO_NOT_LEAK');
        }
    }
}
namespace Prisma\Sif\Repository { 
    final class InternalApiRequestRepository {}
    final class RedsysPaymentIntentRepository { public function __construct(mixed ...$args) {} }
    final class LegacyCourseSnapshotRepository { public function __construct(mixed ...$args) {} }
    final class LegacyPrismaStudentHistoryRepository { public function __construct(mixed ...$args) {} }
}
namespace Prisma\Sif\Domain {
    final class UuidGenerator { public function __construct(mixed ...$args) {} }
    final class PrismaStudentDiscountPolicy { public function __construct(mixed ...$args) {} }
}

namespace Prisma\Sif\Service {
    final class AcademicIdentityCheckoutFence {
        public static function withPayProof(\PDO $sif, \PDO $web, int $idpag, mixed $proof, callable $operation): mixed {
            return $operation();
        }
    }
    final class PaymentAccessOtpService {
        public static function enabled(): bool { return false; }
    }
    final class RedsysPaymentIntentService { public function __construct(mixed ...$args) {} }
    final class RedsysDsOrderGenerator { public function __construct(mixed ...$args) {} }
    final class PrismaStudentCourseCheckoutService { public function __construct(mixed ...$args) {} }
    final class LegacyPrismaStudentPriceSnapshotResolver { public function __construct(mixed ...$args) {} }
    final class LegacyUsocPriceSnapshotResolver { public function __construct(mixed ...$args) {} }
    final class LegacyUsocInvoicePayloadBuilder { public function __construct(mixed ...$args) {} }
    final class UsocCommercialStager { public function __construct(mixed ...$args) {} }
    final class RedsysCoursePaymentIntentService {
        public static array $lastInput = [];
        public static int $lastTtl = 0;
        public function __construct(mixed ...$args) {}
        public function createForPayCheckout(\PDO $sifDb, \PDO $legacyDb, array $input, int $ttl): array {
            self::$lastInput = $input; self::$lastTtl = $ttl;
            return ['ds_order' => '2026PAY123', 'idpag' => 42,
                'expected_amount' => (string) ($input['requested_amount'] ?? ''), 'status' => 'PENDING'];
        }
    }
    final class InternalApiAuthenticator {
        public static int $calls = 0;
        public function __construct(mixed ...$args) {}
        public function authenticate(mixed ...$args): array {
            ++self::$calls;
            return match (\getenv('UC063_INTENT_CASE')) {
                'unauthorized' => throw \Prisma\Sif\Exception\SifException::unauthorized('Invalid internal signature'),
                'unexpected-auth' => throw new \RuntimeException('AUTH_SECRET_TEST_SECRET_DO_NOT_LEAK'),
                'forbidden' => ['roles' => ['OTHER']],
                default => ['roles' => ['PAYMENT_CHANNEL'], 'actor_id' => 'signed-operator'],
            };
        }
    }
}
namespace {
    // Use the full canonical status class for the shared IDPAG parser.
    require __DIR__ . '/../src/Service/RedsysCoursePaymentStatusService.php';
    /** Simulate PHP input stream in CLI without a network server or real database. */
    final class Uc063SignedInputStream {
        public static string $payload = '';
        public static int $read = 0;
        private int $cursor = 0;
        public function stream_open(string $path, string $mode, int $options, ?string &$opened_path): bool {
            $this->cursor = 0;
            return $path === 'php://input';
        }
        public function stream_read(int $length): string {
            $chunk = substr(self::$payload, $this->cursor, $length);
            $this->cursor += strlen($chunk);
            self::$read += strlen($chunk);
            return $chunk;
        }
        public function stream_eof(): bool { return $this->cursor >= strlen(self::$payload); }
        public function stream_tell(): int { return $this->cursor; }
        public function stream_seek(int $offset, int $whence = SEEK_SET): bool {
            if ($whence !== SEEK_SET) return false;
            $this->cursor = $offset;
            return true;
        }
        public function stream_stat(): array { return ['size' => strlen(self::$payload)]; }
    }
    if (!stream_wrapper_unregister('php') || !stream_wrapper_register('php', Uc063SignedInputStream::class)) {
        fwrite(STDERR, '[FAIL] Cannot provide in-memory signed input stream' . PHP_EOL);
        exit(2);
    }
    if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
    $original = __DIR__ . '/../public/api/redsys/course-intent.php';
    $source = file_get_contents($original);
    if (!is_string($source) || !str_contains($source, 'REDSYS_COURSE_INTENT_UNAVAILABLE')) {
        fwrite(STDERR, '[FAIL] Canonical course-intent API is not hardened' . PHP_EOL);
        exit(1);
    }
    $root = sys_get_temp_dir() . '/uc063-intent-api-' . bin2hex(random_bytes(8));
    $pay = $root . '/sif/public/api/redsys';
    $src = $root . '/sif/src';
    $configDir = $root . '/sif/config';
    foreach ([$pay, $src, $configDir] as $dir) {
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create isolated test fixture');
        }
    }
    $entry = $pay . '/course-intent.php';
    $autoload = $src . '/autoload.php';
    $fixtureConfigFile = $configDir . '/sif.php';
    file_put_contents($entry, $source);
    $restore = static function () use ($autoload, $fixtureConfigFile): void {
        file_put_contents($autoload, '<?php // classes are synthetic CLI stubs');
        file_put_contents($fixtureConfigFile, '<?php return ["internal_api" => ["secret" => "TEST_SECRET_DO_NOT_LEAK"]];');
    };
    $cases = [
        ['missing-autoload', 'POST', 500, 'REDSYS_COURSE_INTENT_UNAVAILABLE'],
        ['missing-config', 'POST', 500, 'REDSYS_COURSE_INTENT_UNAVAILABLE'],
        ['autoload-exception', 'POST', 500, 'REDSYS_COURSE_INTENT_UNAVAILABLE'],
        ['invalid-config', 'POST', 500, 'REDSYS_COURSE_INTENT_UNAVAILABLE'],
        ['pdo-error', 'POST', 500, 'REDSYS_COURSE_INTENT_UNAVAILABLE'],
        ['unavailable', 'POST', 503, 'REDSYS_COURSE_INTENT_UNAVAILABLE'],
        ['wrong-method', 'GET', 405, 'Method not allowed'],
        ['unauthorized', 'POST', 401, 'Invalid internal signature'],
        ['forbidden', 'POST', 403, 'PAYMENT_CHANNEL role is required'],
        ['invalid-json', 'POST', 422, 'Invalid JSON'],
        ['unexpected-auth', 'POST', 500, 'REDSYS_COURSE_INTENT_UNAVAILABLE'],
        ['over-limit', 'POST', 400, 'Invalid request body'],
        ['invalid-idpag-bool', 'POST', 422, 'Invalid IDPAG'],
        ['invalid-idpag-float', 'POST', 422, 'Invalid IDPAG'],
        ['invalid-idpag-zero-prefix', 'POST', 422, 'Invalid IDPAG'],
        ['invalid-idpag-spaces', 'POST', 422, 'Invalid IDPAG'],
        ['invalid-idpag-overflow', 'POST', 422, 'Invalid IDPAG'],
        ['valid-course', 'POST', 200, ''],
        ['valid-maxbody', 'POST', 200, ''],
    ];
    $passed = $failed = 0;
    ob_start();
    try {
        foreach ($cases as [$name, $method, $expectedStatus, $expectedError]) {
            $restore();
            if ($name === 'missing-autoload') unlink($autoload);
            if ($name === 'missing-config') unlink($fixtureConfigFile);
            if ($name === 'autoload-exception') {
                file_put_contents($autoload, '<?php throw new \RuntimeException("BOOTSTRAP_TEST_SECRET_DO_NOT_LEAK");');
            }
            if ($name === 'invalid-config') file_put_contents($fixtureConfigFile, '<?php return "bad config";');
            $input = ['idpag' => 42, 'requested_amount' => '37.50', 'terminal' => '001',
                'billing_confirmation' => ['payer' => ['name' => 'Example'], 'consent' => true]];
            if (str_starts_with($name, 'invalid-idpag-')) {
                $input['idpag'] = match ($name) {
                    'invalid-idpag-bool' => true,
                    'invalid-idpag-float' => 42.0,
                    'invalid-idpag-zero-prefix' => '042',
                    'invalid-idpag-spaces' => ' 42 ',
                    'invalid-idpag-overflow' => '9223372036854775808',
                };
            }
            if ($name === 'valid-maxbody') {
                $prefix = json_encode($input, JSON_THROW_ON_ERROR);
                $input['padding'] = str_repeat('z', 65536 - strlen($prefix) - strlen(',"padding":""'));
            }
            Uc063SignedInputStream::$payload = match ($name) {
                'valid-course', 'valid-maxbody' => json_encode($input, JSON_THROW_ON_ERROR),
                'invalid-idpag-bool', 'invalid-idpag-float',
                'invalid-idpag-zero-prefix', 'invalid-idpag-spaces',
                'invalid-idpag-overflow' => json_encode($input, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
                'over-limit' => str_repeat('x', 65538),
                default => '',
            };
            Uc063SignedInputStream::$read = 0;
            putenv('UC063_INTENT_CASE=' . $name);
            $_SERVER['REQUEST_METHOD'] = $method;
            \Prisma\Sif\Database\ConnectionFactory::$legacyCalls = 0;
            \Prisma\Sif\Service\InternalApiAuthenticator::$calls = 0;
            \Prisma\Sif\Service\RedsysCoursePaymentIntentService::$lastInput = [];
            http_response_code(200);
            ob_start();
            try { require $entry; $body = (string) ob_get_clean(); }
            catch (\Throwable $exception) { ob_end_clean(); $body = 'UNCAUGHT:' . $exception->getMessage(); }
            $decoded = json_decode($body, true);
            $positive = in_array($name, ['valid-course', 'valid-maxbody'], true);
            $expectedPayload = $positive
                ? ['ok' => true, 'intent' => ['ds_order' => '2026PAY123', 'idpag' => 42,
                    'expected_amount' => '37.50', 'status' => 'PENDING']]
                : ['ok' => false, 'error' => $expectedError];
            $okay = http_response_code() === $expectedStatus
                && $decoded === $expectedPayload
                && !str_contains($body, 'TEST_SECRET_DO_NOT_LEAK')
                && !str_contains($body, $root)
                && ($positive
                    ? (\Prisma\Sif\Database\ConnectionFactory::$legacyCalls === 1
                        && (\Prisma\Sif\Service\RedsysCoursePaymentIntentService::$lastInput['created_by'] ?? null) === 'signed-operator'
                        && (\Prisma\Sif\Service\RedsysCoursePaymentIntentService::$lastInput['requested_amount'] ?? null) === '37.50'
                        && (\Prisma\Sif\Service\RedsysCoursePaymentIntentService::$lastInput['idpag'] ?? null) === 42
                        && \Prisma\Sif\Service\RedsysCoursePaymentIntentService::$lastTtl === 1800
                        && Uc063SignedInputStream::$read === strlen(Uc063SignedInputStream::$payload))
                    : \Prisma\Sif\Database\ConnectionFactory::$legacyCalls === 0)
                && (!str_starts_with($name, 'invalid-idpag-')
                    || \Prisma\Sif\Service\InternalApiAuthenticator::$calls === 1)
                && ($name !== 'over-limit' || (Uc063SignedInputStream::$read >= 65537
                    && \Prisma\Sif\Service\InternalApiAuthenticator::$calls === 0));
            echo ($okay ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
            $okay ? ++$passed : ++$failed;
        }
        $structural = str_contains($source, 'strlen($rawBody) > 65536')
            && str_contains($source, "file_get_contents('php://input', false, null, 0, 65537)")
            && strpos($source, 'ConnectionFactory::makePayCheckoutWebReader(') > strpos($source, '->authenticate(')
            && strpos($source, 'ConnectionFactory::makePayCheckoutWebReader(') > strpos($source, 'Invalid JSON');
        echo ($structural ? '[PASS] ' : '[FAIL] ') . 'body bound and lazy legacy connection' . PHP_EOL;
        $structural ? ++$passed : ++$failed;
    } finally {
        putenv('UC063_INTENT_CASE');
        stream_wrapper_restore('php');
        foreach ([$entry, $autoload, $fixtureConfigFile] as $file) if (is_file($file)) unlink($file);
        foreach ([$pay, dirname($pay), dirname(dirname($pay)), $src, $configDir, $root . '/sif', $root] as $dir) {
            if (is_dir($dir)) rmdir($dir);
        }
    }
    $log = ob_get_clean();
    echo $log;
    echo $passed . ' passed, ' . $failed . ' failed' . PHP_EOL;
    exit($failed === 0 && $passed === count($cases) + 1 ? 0 : 1);
}
