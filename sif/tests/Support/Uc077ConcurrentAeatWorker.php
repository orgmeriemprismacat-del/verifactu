<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use Prisma\Sif\Aeat\SerialWorker;
use Prisma\Sif\Contract\AeatTransport;
use Prisma\Sif\Tests\Support\TestDatabase;

if (PHP_SAPI !== 'cli' || count($argv) !== 2 || !is_dir($argv[1])) {
    exit(1);
}
try {
    $directory = $argv[1];
    $db = TestDatabase::connect(); // Refuses non-test environments and databases.
    $transport = new class($directory) implements AeatTransport {
        public function __construct(private string $directory) {}
        public function send(array $payload): array
        {
            // Exclusive creation detects a second submission even if it races.
            $marker = fopen($this->directory . '/transport-started', 'x');
            if ($marker === false) {
                throw new RuntimeException('Duplicate synthetic AEAT submission');
            }
            fclose($marker);
            $deadline = microtime(true) + 15;
            while (!is_file($this->directory . '/release-transport')) {
                if (microtime(true) > $deadline) {
                    throw new RuntimeException('Synthetic transport barrier expired');
                }
                usleep(20000);
            }
            return ['status' => 'ACCEPTED', 'request_xml' => '<synthetic-concurrent-request/>', 'response' => [
                'csv' => 'UC077-CONCURRENT-TEST',
                'evidence_id' => $payload['_sif_submission_attempt']['evidence_id'],
                'response_sha256' => hash('sha256', 'synthetic-concurrent-response'),
                'evidence_http_status' => 200,
            ]];
        }
    };
    echo json_encode((new SerialWorker($db, $transport))->runOnce(), JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
