<?php
declare(strict_types=1);

// Capture the canonical transport through a process-local stream wrapper.
// No socket, TLS, HTTP or external service is involved.
require_once dirname(__DIR__) . '/SifInternalInstallmentClient.php';
require_once dirname(__DIR__, 2) . '/sif/tests/bootstrap.php';
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Unit\WorkspaceInstallmentPayloadTest;

if (function_exists('curl_init')) {
    fwrite(STDERR, "This isolated signer probe requires PHP without curl; use php -n with required runtime extensions.\n");
    exit(2);
}
final class Uc023SignatureStream
{
    public $context;
    public static array $options = [];
    public static string $url = '';
    private int $offset = 0;
    private string $body = '{"ok":false,"error":"synthetic capture only"}';
    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        self::$url = $path;
        self::$options = stream_context_get_options($this->context);
        return true;
    }
    public function stream_read(int $count): string
    {
        $out = substr($this->body, $this->offset, $count); $this->offset += strlen($out); return $out;
    }
    public function stream_eof(): bool { return $this->offset >= strlen($this->body); }
    public function stream_stat(): array { return []; }
}

Assert::same(true, stream_wrapper_unregister('https'));
try {
    Assert::same(true, stream_wrapper_register('https', Uc023SignatureStream::class));
    $secret = 'synthetic-only-uc023-secret';
    $client = new SifInternalInstallmentClient('https://pay-test.prisma.cat/api/payments/installment.php', null, 'synthetic-key', $secret, 'test');
    $client->registerWorkspace('adam', ['FACTURACIO'], WorkspaceInstallmentPayloadTest::invoice(), WorkspaceInstallmentPayloadTest::payload());
    $request = Uc023SignatureStream::$options['http'];
    $headers = [];
    foreach (explode("\r\n", $request['header']) as $line) {
        [$name, $value] = array_pad(explode(':', $line, 2), 2, ''); $headers[$name] = trim($value);
    }
    $body = json_decode($request['content'], true, 512, JSON_THROW_ON_ERROR);
    Assert::same(WorkspaceInstallmentPayloadTest::payload(), $body['payment_payload']);
    Assert::same('UC023-WORKSPACE-V1', $body['contract_version']);
    Assert::same('POST', $request['method']);
    Assert::same('https://pay-test.prisma.cat/api/payments/installment.php', Uc023SignatureStream::$url);
    Assert::same('synthetic-key', $headers['X-SIF-Key-Id']);
    Assert::same('adam', $headers['X-SIF-Actor-Id']);
    Assert::same('FACTURACIO', $headers['X-SIF-Actor-Roles']);
    Assert::same(0, $request['follow_location']);
    Assert::same(0, $request['max_redirects']);
    $canonical = implode("\n", ['POST', '/api/payments/installment.php', $headers['X-SIF-Timestamp'],
        $headers['X-SIF-Request-Id'], 'adam', 'FACTURACIO', hash('sha256', $request['content'])]);
    Assert::same(hash_hmac('sha256', $canonical, $secret), $headers['X-SIF-Signature']);
    echo "UC-023 canonical transport/signature: 10 PASS, 0 FAIL (process-local stream capture, no HTTP/TLS)\n";
} finally {
    stream_wrapper_restore('https');
}
