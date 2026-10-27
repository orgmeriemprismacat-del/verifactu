<?php

declare(strict_types=1);

/** Real status/cancel entrypoints and role resolvers; no SQL, SMTP or real HMAC. */
if (PHP_SAPI !== 'cli' || !function_exists('proc_open')) exit(2);
$driver = <<<'PHP'
$_SERVER['REQUEST_METHOD'] = getenv('UC049_TEST_METHOD');
$_SERVER['CONTENT_TYPE'] = getenv('UC049_TEST_MEDIA');
$GLOBALS['uc049_test_reads'] = $GLOBALS['uc049_test_cancels'] = 0;
$GLOBALS['uc049_test_signed_path'] = null;
final class Uc049ScopeTestInput {
    public $context;
    public static string $data = '';
    private int $offset = 0;
    public function stream_open(string $path, string $mode, int $options, ?string &$opened): bool {
        return $path === 'php://input';
    }
    public function stream_read(int $count): string {
        $bytes = substr(self::$data, $this->offset, $count);
        $this->offset += strlen($bytes);
        return $bytes;
    }
    public function stream_eof(): bool { return $this->offset >= strlen(self::$data); }
    public function stream_seek(int $offset, int $whence = SEEK_SET): bool {
        if ($whence !== SEEK_SET || $offset < 0) return false;
        $this->offset = $offset;
        return true;
    }
    public function stream_tell(): int { return $this->offset; }
    public function stream_stat(): array { return []; }
}
Uc049ScopeTestInput::$data = base64_decode((string) getenv('UC049_TEST_INPUT'), true) ?: '';
if (!stream_wrapper_unregister('php') || !stream_wrapper_register('php', Uc049ScopeTestInput::class)) exit(3);
ob_start();
require getenv('UC049_TEST_ENDPOINT');
$body = ob_get_clean();
echo json_encode(['http' => http_response_code(), 'body' => $body,
    'reads' => $GLOBALS['uc049_test_reads'], 'cancels' => $GLOBALS['uc049_test_cancels'],
    'signed_path' => $GLOBALS['uc049_test_signed_path']], JSON_THROW_ON_ERROR);
PHP;
$command = '12345678-1234-4234-8234-123456789012';
$cases = [];
foreach (['status', 'cancel'] as $operation) {
    foreach (['dev', 'fiscal'] as $suffix) {
        $file = 'uc049-' . $operation . '-' . $suffix . '.php';
        foreach (['development', 'test', 'preproduction', 'production', 'unknown'] as $env) {
            $allowed = $suffix === 'dev' ? $env === 'development' : $env !== 'unknown';
            $cases[] = [$file, $env, 'GET', 'application/json', '{}', $allowed ? 405 : 503,
                $file . ' environment ' . $env];
        }
        $env = $suffix === 'dev' ? 'development' : 'production';
        $cases[] = [$file, $env, 'POST', 'text/plain', '{}', 415, $file . ' media type'];
        $cases[] = [$file, $env, 'POST', 'application/json', str_repeat('x', 8193), 413, $file . ' bounded body'];
        $cases[] = [$file, $env, 'POST', 'application/json', '{', 422, $file . ' malformed JSON'];
        $cases[] = [$file, $env, 'POST', 'application/json', '{}', 422, $file . ' missing command'];
        $cases[] = [$file, $env, 'POST', 'application/json', '[]', 422, $file . ' list rejected'];
        $body = ['command_id' => $command];
        if ($operation === 'cancel') {
            // Each route refuses the other route's otherwise-valid confirmation.
            $body['confirmation'] = $suffix === 'dev'
                ? 'CANCEL_UNSENT_FISCAL_INVOICE' : 'CANCEL_UNSENT_DEV_QA';
            $cases[] = [$file, $env, 'POST', 'application/json', json_encode($body), 422,
                $file . ' confirmation cannot cross scopes'];
            $body['confirmation'] = $suffix === 'dev'
                ? 'CANCEL_UNSENT_DEV_QA' : 'CANCEL_UNSENT_FISCAL_INVOICE';
        }
        $body['scope'] = $suffix === 'dev' ? 'CONFIRMED_FISCAL_CONTACT' : 'DEV_QA_REDIRECT_ONLY';
        $cases[] = [$file, $env, 'POST', 'application/json', json_encode($body), 422,
            $file . ' browser cannot select scope'];
    }
}
$passed = 0;
$failed = 0;
foreach ($cases as [$file, $env, $method, $media, $input, $expected, $label]) {
    $endpoint = dirname(__DIR__) . '/public/api/notifications/' . $file;
    $pipes = [];
    $process = proc_open([PHP_BINARY, '-r', $driver],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, [
            'SIF_ENV' => $env,
            'SIF_NOTIFICATION_SMTP_ENABLED' => '0',
            'SIF_NOTIFICATION_ALLOW_PRODUCTION' => '0',
            'SIF_RUNTIME_SECRETS_FILE' => sys_get_temp_dir() . '/uc049-absent-config-' . bin2hex(random_bytes(12)),
            'UC049_TEST_ENDPOINT' => $endpoint,
            'UC049_TEST_METHOD' => $method,
            'UC049_TEST_MEDIA' => $media,
            'UC049_TEST_INPUT' => base64_encode($input),
        ]);
    if (!is_resource($process)) exit(2);
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $exit = proc_close($process);
    $result = json_decode((string) $stdout, true);
    $body = is_array($result) ? json_decode((string) ($result['body'] ?? ''), true) : null;
    $ok = $exit === 0 && $stderr === '' && is_array($body)
        && ($result['http'] ?? null) === $expected && ($body['ok'] ?? null) === false
        && !array_key_exists('email', $body)
        && !array_key_exists('document', $body)
        && !array_key_exists('uuid_notification', $body);
    if ($ok) { ++$passed; echo "PASS $label\n"; }
    else { ++$failed; fwrite(STDERR, "FAIL $label (exit=$exit, expected=$expected)\n"); }
}

// The HTTP gate must distinguish an invoice operator from a full fiscal
// reader. Execute the exact routes with the real scope resolvers, while
// replacing only identity authentication, storage and mutation services.
$root = dirname(__DIR__);
$fixture = sys_get_temp_dir() . '/uc049-api-roles-' . bin2hex(random_bytes(12));
foreach (['public/api/notifications', 'src/Service', 'src/Exception', 'config'] as $directory) {
    if (!mkdir($fixture . '/' . $directory, 0700, true)) {
        throw new RuntimeException('Cannot create isolated role fixture');
    }
}
foreach (['status-dev', 'status-fiscal', 'cancel-dev', 'cancel-fiscal'] as $suffix) {
    $file = '/public/api/notifications/uc049-' . $suffix . '.php';
    if (!copy($root . $file, $fixture . $file)) throw new RuntimeException('Cannot copy exact endpoint');
}
foreach (['Uc049InvoiceMailScope', 'InternalInvoiceScopeResolver', 'InternalInvoiceIssueScopeResolver'] as $class) {
    $file = '/src/Service/' . $class . '.php';
    if (!copy($root . $file, $fixture . $file)) throw new RuntimeException('Cannot copy real role policy');
}
copy($root . '/src/Exception/SifException.php', $fixture . '/src/Exception/SifException.php');
file_put_contents($fixture . '/config/load-runtime-secrets.php', '<?php');
file_put_contents($fixture . '/config/sif.php', <<<'CONFIG'
<?php
return ['env'=>getenv('SIF_ENV'),'invoice_query'=>['full_read_roles'=>['FACTURACIO','AUDITOR']],
    'invoice_issue'=>['write_roles'=>['FACTURACIO']],'internal_api'=>[]];
CONFIG);
file_put_contents($fixture . '/src/autoload.php', <<<'AUTOLOAD'
<?php
namespace Prisma\Sif\Database {
    class ConnectionFactory {public static function make(array $config):object{return new \stdClass();}}
}
namespace Prisma\Sif\Domain {class UuidGenerator {}}
namespace Prisma\Sif\Http {
    class JsonResponse {public static function send(array $body,int $http):void{
        http_response_code($http);echo json_encode($body,JSON_THROW_ON_ERROR);
    }}
}
namespace Prisma\Sif\Repository {
    class InternalApiRequestRepository {}
    class NotificationOutboxRepository {public function __construct(...$args){}}
    class SifAuditEventRepository {public function __construct(...$args){}}
}
namespace Prisma\Sif\Service {
    class InternalApiAuthenticator {
        public function __construct(...$args){}
        public function authenticate(array $server,string $raw,string $method,string $path):array{
            $GLOBALS['uc049_test_signed_path']=$path;
            if($method!=='POST'||$raw!==base64_decode((string)getenv('UC049_TEST_INPUT'),true)){
                throw new \RuntimeException('Signed request changed');
            }
            return ['actor_id'=>'role-fixture','roles'=>[getenv('UC049_TEST_ROLE')]];
        }
    }
    class NotificationOutboxDeliveryService {public function __construct(...$args){}}
    class Uc049QaDeliveryStatusService {
        public function __construct($repo=null,private string $scope='DEV_QA_REDIRECT_ONLY'){}
        public function read($db,array $actor,string $command):array{
            if(($actor['invoice_scope']['projection']??null)!=='FULL'){
                throw new \RuntimeException('Status did not receive full read scope');
            }
            ++$GLOBALS['uc049_test_reads'];
            return ['ok'=>true,'status'=>'PENDING','smtp_accepted'=>false,
                'uuid_notification'=>'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
                'recipient_scope'=>$this->scope,'real_recipient_authorized'=>$this->scope==='CONFIRMED_FISCAL_CONTACT'];
        }
    }
    class Uc049QaCancellationService {
        public function __construct($reader,$delivery,$audit,private string $scope='DEV_QA_REDIRECT_ONLY'){}
        public function cancel($db,array $actor,string $command):array{
            Uc049InvoiceMailScope::assertOperator($actor);
            if(($actor['invoice_scope']['projection']??null)!=='FULL'){
                throw new \RuntimeException('Cancellation did not receive full read scope');
            }
            ++$GLOBALS['uc049_test_cancels'];
            return ['ok'=>true,'status'=>'CANCELLED','smtp_accepted'=>false,
                'uuid_notification'=>'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
                'recipient_scope'=>$this->scope,'real_recipient_authorized'=>$this->scope==='CONFIRMED_FISCAL_CONTACT'];
        }
    }
}
namespace {
    spl_autoload_register(static function(string $class):void{
        $prefix='Prisma\\Sif\\';
        if(str_starts_with($class,$prefix)){
            $path=__DIR__.'/'.str_replace('\\','/',substr($class,strlen($prefix))).'.php';
            if(is_file($path))require $path;
        }
    });
}
AUTOLOAD);
try {
    foreach (['status', 'cancel'] as $operation) {
        foreach (['dev', 'fiscal'] as $suffix) {
            foreach (['FACTURACIO', 'AUDITOR', 'NO_FISCAL_ROLE'] as $role) {
                $file = 'uc049-' . $operation . '-' . $suffix . '.php';
                $label = $file . ' role ' . $role;
                $input = ['command_id' => $command];
                if ($operation === 'cancel') {
                    $input['confirmation'] = $suffix === 'dev'
                        ? 'CANCEL_UNSENT_DEV_QA' : 'CANCEL_UNSENT_FISCAL_INVOICE';
                }
                $allowed = $role === 'FACTURACIO' || ($operation === 'status' && $role === 'AUDITOR');
                $expected = $allowed ? 200 : 403;
                $pipes = [];
                $process = proc_open([PHP_BINARY, '-n', '-r', $driver],
                    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, [
                        'SIF_ENV' => $suffix === 'dev' ? 'development' : 'production',
                        'SIF_NOTIFICATION_SMTP_ENABLED' => '0', 'SIF_NOTIFICATION_ALLOW_PRODUCTION' => '0',
                        'UC049_TEST_ENDPOINT' => $fixture . '/public/api/notifications/' . $file,
                        'UC049_TEST_METHOD' => 'POST', 'UC049_TEST_MEDIA' => 'application/json',
                        'UC049_TEST_ROLE' => $role,
                        'UC049_TEST_INPUT' => base64_encode(json_encode($input, JSON_THROW_ON_ERROR)),
                    ]);
                if (!is_resource($process)) throw new RuntimeException('Cannot execute role fixture');
                fclose($pipes[0]);
                $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
                $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
                $exit = proc_close($process);
                $result = json_decode((string) $stdout, true);
                $body = is_array($result) ? json_decode((string) ($result['body'] ?? ''), true) : null;
                $ok = $exit === 0 && $stderr === '' && is_array($body)
                    && ($result['http'] ?? null) === $expected && ($body['ok'] ?? null) === $allowed
                    && ($result['signed_path'] ?? null) === '/api/notifications/' . $file
                    && ($result['reads'] ?? null) === ($allowed && $operation === 'status' ? 1 : 0)
                    && ($result['cancels'] ?? null) === ($allowed && $operation === 'cancel' ? 1 : 0);
                if ($allowed) {
                    $ok = $ok && ($body['status'] ?? null) === ($operation === 'status' ? 'PENDING' : 'CANCELLED')
                        && ($body['recipient_scope'] ?? null) === ($suffix === 'dev' ? 'DEV_QA_REDIRECT_ONLY' : 'CONFIRMED_FISCAL_CONTACT')
                        && ($body['real_recipient_authorized'] ?? null) === ($suffix === 'fiscal');
                }
                if ($ok) { ++$passed; echo "PASS $label\n"; }
                else { ++$failed; fwrite(STDERR, "FAIL $label (exit=$exit expected=$expected) $stdout $stderr\n"); }
            }
        }
    }
} finally {
    $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture,
        FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($entries as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($fixture);
}
echo "UC049 scoped status/cancel API: $passed PASS / $failed FAIL (real role resolvers; no SQL, HMAC replay or SMTP)\n";
exit($failed === 0 ? 0 : 1);
