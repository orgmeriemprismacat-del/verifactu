<?php
declare(strict_types=1);

/** Whole endpoint + real JsonResponse, synthetic bootstrap/config/collaborators. */
$root = dirname(__DIR__);
$files = [
    'public/api/redsys/callback.php' => file_get_contents($root . '/public/api/redsys/callback.php'),
    'src/response.php' => file_get_contents($root . '/src/Http/JsonResponse.php'),
    'src/exception.php' => file_get_contents($root . '/src/Exception/SifException.php'),
    'src/autoload.php' => <<<'SRC'
<?php
if (getenv('UC051_STAGE') === 'bootstrap') throw new RuntimeException('PRIVATE_PASSWORD_MUST_NOT_LEAK');
require_once __DIR__ . '/exception.php';
if (!in_array(getenv('UC051_STAGE'), ['response', 'signature-no-response'], true)) require_once __DIR__ . '/response.php';
require_once __DIR__ . '/mocks.php';
SRC,
    'config/sif.php' => <<<'SRC'
<?php
if (getenv('UC051_STAGE') === 'config') throw new RuntimeException('PRIVATE_PASSWORD_MUST_NOT_LEAK');
return ['redsys' => ['merchant_code' => 'synthetic', 'merchant_key' => 'synthetic']];
SRC,
    'src/mocks.php' => <<<'SRC'
<?php
namespace Prisma\Sif\Database {
    final class ConnectionFactory {
        public static function make($config) {
            if (getenv('UC051_STAGE') === 'connection') throw new \PDOException('PRIVATE_PASSWORD_MUST_NOT_LEAK');
            return new \stdClass();
        }
    }
}
namespace Prisma\Sif\Domain { final class UuidGenerator {} }
namespace Prisma\Sif\Repository {
    final class IncidentRepository {}
    final class RedsysPaymentIntentRepository {}
    final class RedsysNotificationRepository {}
    final class RedsysCallbackQueueRepository { public function __construct(...$args) {} }
    final class RedsysSignedCallbackEvidenceRepository {
        public function archiveVerified(...$args) {
            if (getenv('UC051_STAGE') === 'journal') throw new \RuntimeException('PRIVATE_PASSWORD_MUST_NOT_LEAK');
            return ['ds_order' => '051000000001', 'payload_hash' => str_repeat('a',64), 'review_required' => false, 'duplicate' => false];
        }
        public function markReview(...$args) {}
    }
}
namespace Prisma\Sif\Service {
    final class RedsysSignatureValidator {
        public function __construct(...$args) {}
        public function decodeAndVerify(...$args) {
            if (in_array(getenv('UC051_STAGE'), ['signature', 'signature-no-response'], true)) throw \Prisma\Sif\Exception\SifException::validation('Invalid Redsys signature');
            return ['ds_order' => '051000000001'];
        }
    }
    final class RedsysOrderCriticalSection {
        public static function acquire(...$args) {
            if (getenv('UC051_STAGE') === 'lock') throw new \RuntimeException('PRIVATE_PASSWORD_MUST_NOT_LEAK');
            return 'synthetic-lock';
        }
        public static function release(...$args) {
            $GLOBALS['released']++;
            if (getenv('UC051_STAGE') === 'release') throw new \RuntimeException('PRIVATE_PASSWORD_MUST_NOT_LEAK');
        }
    }
    final class RedsysCallbackService {
        public function __construct(...$args) {}
        public function receiveCallback(...$args) {
            $GLOBALS['service_calls']++;
            if (getenv('UC051_STAGE') === 'service') throw new \RuntimeException('PRIVATE_PASSWORD_MUST_NOT_LEAK');
            if (getenv('UC051_STAGE') === 'validation') throw \Prisma\Sif\Exception\SifException::validation('Missing Redsys field amount');
            return ['ok' => true, 'status' => 'VALIDATED'];
        }
    }
}
SRC,
    'harness.php' => <<<'SRC'
<?php
$GLOBALS['released'] = $GLOBALS['service_calls'] = 0;
// Shutdown capture also observes return/exit, and exposes only synthetic data.
ob_start();
register_shutdown_function(static function (): void {
    $body = ob_get_clean();
    echo json_encode(['status' => http_response_code(), 'body' => $body,
        'released' => $GLOBALS['released'], 'service_calls' => $GLOBALS['service_calls']]);
});
http_response_code(200);
$_SERVER['REQUEST_METHOD'] = getenv('UC051_STAGE') === 'method' ? 'GET' : 'POST';
$_POST = [];
$malformedField = match (getenv('UC051_STAGE')) {
    'signature-array' => 'Ds_Signature',
    'parameters-array' => 'Ds_MerchantParameters',
    'version-array' => 'Ds_SignatureVersion',
    default => null,
};
if ($malformedField !== null) $_POST[$malformedField] = ['synthetic'];
if (getenv('UC051_STAGE') === 'oversize-parameters') {
    $_POST['Ds_MerchantParameters'] = str_repeat('A', 16385);
}
if (getenv('UC051_STAGE') === 'oversize-signature') {
    $_POST['Ds_Signature'] = str_repeat('B', 257);
}
if (getenv('UC051_STAGE') === 'missing-bootstrap') unlink(__DIR__ . '/src/autoload.php');
if (getenv('UC051_STAGE') === 'missing-config') unlink(__DIR__ . '/config/sif.php');
require __DIR__ . '/public/api/redsys/callback.php';
SRC,
];
foreach ($files as $source) if (!is_string($source)) throw new RuntimeException('Missing source');
$tmp = sys_get_temp_dir() . '/uc051-boundary-' . bin2hex(random_bytes(12));
$cases = [
    ['bootstrap', 500, 0, 0], ['config', 500, 0, 0], ['connection', 500, 0, 0],
    ['missing-bootstrap', 500, 0, 0], ['missing-config', 500, 0, 0],
    ['lock', 500, 0, 0], ['journal', 500, 1, 0], ['service', 500, 1, 1],
    ['release', 500, 1, 1], ['signature', 422, 0, 0],
    ['signature-array', 422, 0, 0], ['parameters-array', 422, 0, 0],
    ['version-array', 422, 0, 0],
    ['oversize-parameters', 422, 0, 0], ['oversize-signature', 422, 0, 0],
    ['validation', 422, 1, 1],
    ['method', 405, 0, 0], ['success', 200, 1, 1],
    ['response', 500, 1, 1], ['signature-no-response', 422, 0, 0],
];
$passed = $failed = 0;
try {
    foreach ($cases as [$stage, $status, $released, $calls]) {
        foreach ($files as $path => $content) {
            if (!is_dir(dirname($tmp . '/' . $path))) mkdir(dirname($tmp . '/' . $path), 0700, true);
            if (file_put_contents($tmp . '/' . $path, $content) !== strlen($content)) throw new RuntimeException('Fixture write failed');
        }
        $display = (str_ends_with($stage, '-array') || str_starts_with($stage, 'oversize-')) ? '1' : '0';
        $process = proc_open([PHP_BINARY, '-d', 'display_errors=' . $display, $tmp . '/harness.php'],
            [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']], $pipes, $tmp,
            ['UC051_STAGE' => $stage]);
        if (!is_resource($process)) throw new RuntimeException('Cannot start fixture');
        fclose($pipes[0]); $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]); $exit = proc_close($process);
        $result = json_decode($out, true);
        $body = is_array($result) ? json_decode($result['body'], true) : null;
        $bodyOk = match ($status) {
            500 => $body === ['ok' => false, 'error' => 'REDSYS_CALLBACK_FAILED'],
            422 => $body === ['ok' => false, 'error' => match ($stage) {
                'signature', 'signature-no-response' => 'Invalid Redsys signature',
                'signature-array', 'parameters-array', 'version-array' => 'Invalid Redsys signature envelope',
                'oversize-parameters' => 'Invalid Redsys merchant parameters',
                'oversize-signature' => 'Invalid Redsys signature',
                default => 'Missing Redsys field amount',
            }],
            405 => is_array($result) && $result['body'] === '',
            200 => $body === ['ok' => true, 'status' => 'VALIDATED'],
        };
        $ok = $exit === 0 && $err === '' && is_array($result)
            && $result['status'] === $status && $result['released'] === $released
            && $result['service_calls'] === $calls && $bodyOk
            && !str_contains($out, 'PRIVATE_PASSWORD_MUST_NOT_LEAK');
        if ($ok) $passed++; else $failed++;
        // Do not echo captured internal exception messages on failure.
        echo $ok ? 'PASS ' : 'FAIL ', $stage, PHP_EOL;
    }
} finally {
    if (is_dir($tmp)) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        rmdir($tmp);
    }
}
echo "UC-051 boundary fixture: {$passed} passed, {$failed} failed (real JsonResponse, fake infrastructure)\n";
exit($failed === 0 && $passed === count($cases) ? 0 : 1);
