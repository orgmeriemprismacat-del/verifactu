<?php

declare(strict_types=1);

/**
 * UC-002 WEB notice account isolation: pure contract tests, zero PDO creation.
 * Run without MySQL, credentials, SMTP, HTTP or any database mutation.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\Uc002ManualNoticeWebReader;

$config = [
    'db' => ['dsn' => 'mysql:host=localhost;dbname=sif_dev', 'user' => 'fiscal_writer'],
    'legacy_db' => ['dsn' => 'mysql:host=localhost;dbname=web_dev', 'user' => 'web_writer'],
    'legacy_intranet_db' => ['dsn' => 'mysql:host=localhost;dbname=intra_dev', 'user' => 'intra_writer'],
];
$webDsn = (string) $config['legacy_db']['dsn'];

$assertAllowed = static function (string $dsn, string $username) use ($config): void {
    Uc002ManualNoticeWebReader::assertDedicatedAccount($dsn, $username, $config);
};
$assertDenied = static function (string $dsn, string $username, int $code) use ($config): void {
    try {
        Uc002ManualNoticeWebReader::assertDedicatedAccount($dsn, $username, $config);
    } catch (SifException $exception) {
        if ($exception->getCode() === $code) return;
        throw new RuntimeException('Unexpected account guard error code');
    }
    throw new RuntimeException('Reader account was incorrectly accepted');
};
$cases = [
    'same WEB DSN with dedicated SELECT account is permitted' => static function () use ($assertAllowed, $webDsn): void {
        $assertAllowed($webDsn, 'web_notice_reader');
    },
    'dedicated account can point to another approved MySQL DSN before schema pin' => static function () use ($assertAllowed): void {
        $assertAllowed('mysql:host=127.0.0.1;dbname=web_pre', 'web_pre_notice_reader');
    },
    'fiscal writer account is forbidden even on WEB DSN' => static function () use ($assertDenied, $webDsn): void {
        $assertDenied($webDsn, 'fiscal_writer', 409);
    },
    'generic WEB writer account is forbidden' => static function () use ($assertDenied, $webDsn): void {
        $assertDenied($webDsn, 'web_writer', 409);
    },
    'intranet writer account is forbidden' => static function () use ($assertDenied, $webDsn): void {
        $assertDenied($webDsn, 'intra_writer', 409);
    },
    'case-folded writer identity is also forbidden' => static function () use ($assertDenied, $webDsn): void {
        $assertDenied($webDsn, 'WEB_WRITER', 409);
    },
    'non-MySQL DSN is forbidden' => static function () use ($assertDenied): void {
        $assertDenied('sqlite::memory:', 'notice_reader', 422);
    },
    'blank reader account is forbidden' => static function () use ($assertDenied, $webDsn): void {
        $assertDenied($webDsn, ' ', 422);
    },
    'production environment always refuses even without a PDO connection' => static function () use ($config): void {
        $fake = new class extends PDO { public function __construct() {} };
        try {
            Uc002ManualNoticeWebReader::connect('production', $fake, $config);
        } catch (SifException $error) {
            if ($error->getCode() === 503) return;
            throw $error;
        }
        throw new RuntimeException('Production WEB notice reader was not blocked');
    },
    'missing private reader credentials fail before database access' => static function () use ($config): void {
        $keys = ['SIF_UC002_WEB_NOTICE_READER_DSN', 'SIF_UC002_WEB_NOTICE_READER_USER', 'SIF_UC002_WEB_NOTICE_READER_PASSWORD'];
        $before = [];
        foreach ($keys as $key) {
            $before[$key] = getenv($key);
            putenv($key . '=');
        }
        try {
            $fake = new class extends PDO { public function __construct() {} };
            try {
                Uc002ManualNoticeWebReader::connect('development', $fake, $config);
            } catch (SifException $error) {
                if ($error->getCode() === 503) return;
                throw $error;
            }
            throw new RuntimeException('Missing private account was not blocked');
        } finally {
            foreach ($before as $key => $value) {
                if ($value === false) putenv($key);
                else putenv($key . '=' . $value);
            }
        }
    },
];

$passed = $failed = 0;
foreach ($cases as $name => $case) {
    try {
        $case();
        ++$passed;
        echo '[PASS] ', $name, PHP_EOL;
    } catch (Throwable $exception) {
        ++$failed;
        echo '[FAIL] ', $name, ': ', $exception->getMessage(), PHP_EOL;
    }
}
echo "UC002 WEB reader isolation: {$passed} PASS / {$failed} FAIL", PHP_EOL;
exit($failed === 0 && $passed === count($cases) ? 0 : 1);
