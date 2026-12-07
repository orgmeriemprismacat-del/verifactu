<?php

declare(strict_types=1);
namespace Prisma\Sif\Tests\Integration;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Service\CreditCreationWorkflow;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\CreditCreationFixture as Fixture;
use Prisma\Sif\Tests\Support\TestDatabase;

final class CreditCreationHttpConcurrencyTest
{
    private const SECRET = 'UC029-SYNTHETIC-TEST-SECRET-DO-NOT-DEPLOY';
    public function testSignedHttpBoundaryAndLostResponseRecovery(): void
    {
        $db = TestDatabase::fresh(); $input = Fixture::create($db);
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if (!$socket) throw new \RuntimeException('Cannot reserve local test port');
        $address = stream_socket_get_name($socket, false); fclose($socket);
        $env = array_merge(getenv(), ['SIF_INTERNAL_API_KEY_ID'=>'uc029-test', 'SIF_INTERNAL_API_SECRET'=>self::SECRET,
            'SIF_CREDIT_CREATION_ENABLED'=>'1', 'SIF_CREDIT_CREATION_WRITE_ROLES'=>'GESTIO']);
        $server = proc_open([PHP_BINARY, '-S', $address, '-t', dirname(__DIR__,2).'/public'],
            [0=>['pipe','r'], 1=>['file','/dev/null','w'], 2=>['file','/dev/null','w']], $pipes, null, $env);
        if (!is_resource($server)) throw new \RuntimeException('Cannot start local SIF test server');
        try {
            $ready = false;
            for ($i=0; $i<100; ++$i) {
                $probe = @stream_socket_client('tcp://'.$address, $errno, $error, .05);
                if ($probe) { fclose($probe); $ready=true; break; }
                usleep(20000);
            }
            if (!$ready) throw new \RuntimeException('Local SIF test server did not start');
            [$status] = $this->request($address, $input, [], 'GET'); Assert::same(405, $status);
            [$status] = $this->request($address, $input, []); Assert::same(401, $status);
            [$status] = $this->request($address, $input, $this->headers($input, 'LECTURA')); Assert::same(403, $status);
            [$status, $preview] = $this->request($address, $input, $this->headers($input)); Assert::same(200, $status);
            Assert::same('PREVIEWED', $preview['state']);
            $confirm = ['action'=>'confirm_credit', 'case_id'=>$preview['case_id'], 'preview_hash'=>$preview['preview_hash']];
            $headers = $this->headers($confirm);
            [$status, $first] = $this->request($address, $confirm, $headers); Assert::same(200, $status);
            [$status] = $this->request($address, $confirm, $headers); Assert::same(409, $status); // Same transport nonce is not a new business retry.
            [$status, $retry] = $this->request($address, $confirm, $this->headers($confirm)); Assert::same(200, $status);
            Assert::same(true, $retry['idempotency_reused']); Assert::same($first['uuid_credit'], $retry['uuid_credit']);
            $query = ['action'=>'credit_status', 'case_id'=>$preview['case_id']];
            [$status, $found] = $this->request($address, $query, $this->headers($query)); Assert::same(200, $status);
            Assert::same($first['uuid_credit'], $found['uuid_credit']);
            require_once dirname(__DIR__, 3) . '/intranet/CreditCreationClient.php';
            $overrides = ['SIF_INTERNAL_CREDIT_CREATION_API_URL'=>'http://'.$address.'/api/credits/create.php',
                'SIF_INTERNAL_API_KEY_ID'=>'uc029-test', 'SIF_INTERNAL_API_SECRET'=>self::SECRET, 'SIF_INTERNAL_API_ALLOW_HTTP'=>'1'];
            $previous=[];
            foreach ($overrides as $name=>$value) { $previous[$name]=getenv($name); putenv($name.'='.$value); }
            try {
                $transport = (new \CreditCreationClient())->request('secretaria', ['GESTIO'], $query);
                Assert::same(200, $transport['_http_status']); Assert::same($first['uuid_credit'], $transport['uuid_credit']);
                putenv('SIF_INTERNAL_CREDIT_CREATION_API_URL=https://pay.prisma.cat/api/credits/create.php');
                Assert::throws(\RuntimeException::class, fn () => new \CreditCreationClient(), 503);
            } finally {
                foreach ($previous as $name=>$value) putenv($value===false ? $name : $name.'='.$value);
            }

            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM credit_balance')->fetchColumn());
        } finally {
            foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
            proc_terminate($server); proc_close($server);
        }
    }

    public function testSimultaneousConfirmationsOnIndependentMysqlConnectionsCreateOneCredit(): void
    {
        $db = TestDatabase::fresh(); $input = Fixture::create($db);
        $preview = (new CreditCreationWorkflow($db, Fixture::config()))->run(Fixture::actor(), $input);
        $confirm = ['action'=>'confirm_credit', 'case_id'=>$preview['case_id'], 'preview_hash'=>$preview['preview_hash']];
        $code = 'require '.var_export(dirname(__DIR__).'/bootstrap.php',true).'; '
            .'$db=\\Prisma\\Sif\\Tests\\Support\\TestDatabase::connect(); '
            .'$f=\\Prisma\\Sif\\Tests\\Support\\CreditCreationFixture::class; '
            .'$w=new \\Prisma\\Sif\\Service\\CreditCreationWorkflow($db,$f::config()); '
            .'echo json_encode($w->run($f::actor(),json_decode($argv[1],true)),JSON_THROW_ON_ERROR);';
        $children = [];
        try {
            for ($i=0; $i<2; ++$i) {
                $process = proc_open([PHP_BINARY, '-r', $code, json_encode($confirm)], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes);
                if (!is_resource($process)) throw new \RuntimeException('Cannot start concurrent credit worker');
                fclose($pipes[0]); $children[] = [$process,$pipes];
            }
            $results=[];
            foreach ($children as [$process,$pipes]) {
                $output=stream_get_contents($pipes[1]); $errors=stream_get_contents($pipes[2]);
                fclose($pipes[1]); fclose($pipes[2]);
                $exit=proc_close($process);
                if ($exit!==0) throw new \RuntimeException('Concurrent credit worker failed: '.$errors);
                $results[]=json_decode($output,true,64,JSON_THROW_ON_ERROR);
            }
            Assert::same($results[0]['uuid_credit'],$results[1]['uuid_credit']);
            $reuse=[$results[0]['idempotency_reused'],$results[1]['idempotency_reused']]; sort($reuse);
            Assert::same([false,true],$reuse);
            Assert::same(1,(int)$db->query('SELECT COUNT(*) FROM credit_balance')->fetchColumn());
            Assert::same(1,(int)$db->query("SELECT COUNT(*) FROM enrollment_fund_movement WHERE MOVEMENT_TYPE='CREDIT_CREATE'")->fetchColumn());
            Assert::same(1,(int)$db->query("SELECT COUNT(*) FROM sif_audit_event WHERE ACTION='CREDIT_CREATION_COMPLETED'")->fetchColumn());
        } finally {
            foreach ($children as [$process,$pipes]) {
                foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
                if (is_resource($process)) { proc_terminate($process); proc_close($process); }
            }
        }
    }

    private function headers(array $body, string $roles='GESTIO'): array
    {
        $json=json_encode($body,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $timestamp=(string)time(); $id=(new UuidGenerator())->generate();
        $signature=hash_hmac('sha256',implode("\n",['POST','/api/credits/create.php',$timestamp,$id,'secretaria',$roles,hash('sha256',$json)]),self::SECRET);
        return ['X-SIF-Key-Id: uc029-test','X-SIF-Timestamp: '.$timestamp,'X-SIF-Request-Id: '.$id,
            'X-SIF-Actor-Id: secretaria','X-SIF-Actor-Roles: '.$roles,'X-SIF-Signature: '.$signature];
    }
    private function request(string $address, array $body, array $headers, string $method='POST'): array
    {
        $context=stream_context_create(['http'=>['method'=>$method,'header'=>implode("\r\n",array_merge(['Content-Type: application/json'],$headers)),
            'content'=>json_encode($body,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'ignore_errors'=>true,'timeout'=>10]]);
        $raw=file_get_contents('http://'.$address.'/api/credits/create.php',false,$context);
        if (!is_string($raw)) throw new \RuntimeException('Local credit request failed');
        preg_match('/\s(\d{3})\s/', $http_response_header[0]??'', $matches);
        return [(int)($matches[1]??0),json_decode($raw,true,64,JSON_THROW_ON_ERROR)];
    }
}
