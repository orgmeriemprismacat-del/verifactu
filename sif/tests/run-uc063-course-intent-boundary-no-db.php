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
        public static function makeLegacy(array $config): \PDO {
            ++self::$legacyCalls;
            throw new \PDOException('legacy:password=TEST_SECRET_DO_NOT_LEAK');
        }
    }
}
namespace Prisma\Sif\Repository { final class InternalApiRequestRepository {} }
namespace Prisma\Sif\Service {
    final class InternalApiAuthenticator {
        public function __construct(mixed ...$args) {}
        public function authenticate(mixed ...$args): array {
            return match (\getenv('UC063_INTENT_CASE')) {
                'unauthorized' => throw \Prisma\Sif\Exception\SifException::unauthorized('Invalid internal signature'),
                'unexpected-auth' => throw new \RuntimeException('AUTH_SECRET_TEST_SECRET_DO_NOT_LEAK'),
                'forbidden' => ['roles' => ['OTHER']],
                default => ['roles' => ['PAYMENT_CHANNEL']],
            };
        }
    }
}
namespace {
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
            putenv('UC063_INTENT_CASE=' . $name);
            $_SERVER['REQUEST_METHOD'] = $method;
            \Prisma\Sif\Database\ConnectionFactory::$legacyCalls = 0;
            http_response_code(200);
            ob_start();
            try { require $entry; $body = (string) ob_get_clean(); }
            catch (\Throwable $exception) { ob_end_clean(); $body = 'UNCAUGHT:' . $exception->getMessage(); }
            $decoded = json_decode($body, true);
            $okay = http_response_code() === $expectedStatus
                && $decoded === ['ok' => false, 'error' => $expectedError]
                && !str_contains($body, 'TEST_SECRET_DO_NOT_LEAK')
                && !str_contains($body, $root)
                && \Prisma\Sif\Database\ConnectionFactory::$legacyCalls === 0;
            echo ($okay ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
            $okay ? ++$passed : ++$failed;
        }
        $structural = str_contains($source, 'strlen($rawBody) > 65536')
            && str_contains($source, "file_get_contents('php://input', false, null, 0, 65537)")
            && strpos($source, 'ConnectionFactory::makeLegacy($config)') > strpos($source, '->authenticate(')
            && strpos($source, 'ConnectionFactory::makeLegacy($config)') > strpos($source, 'Invalid JSON');
        echo ($structural ? '[PASS] ' : '[FAIL] ') . 'body bound and lazy legacy connection' . PHP_EOL;
        $structural ? ++$passed : ++$failed;
    } finally {
        putenv('UC063_INTENT_CASE');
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
