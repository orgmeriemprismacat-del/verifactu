<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\PaymentActionGateway;
use Prisma\Sif\Service\PaymentAuditContextFactory;
use Prisma\Sif\Service\RefundRegistrationConfiguration;
use Prisma\Sif\Service\RefundRegistrationEvidenceSource;
use Prisma\Sif\Service\RefundRegistrationEvidenceVerifier;

if (count($argv) !== 4 || !in_array($argv[1], ['--check', '--import'], true)) {
    fwrite(STDERR, "Usage: php import-refund-evidence.php --check|--import /private/attestation.json /private/source-document\n");
    exit(2);
}

try {
    $base = require dirname(__DIR__) . '/config/sif.php';
    $config = RefundRegistrationConfiguration::fromEnvironment($base);
    $read = static function () use ($argv): array {
        foreach ([$argv[2], $argv[3]] as $path) RefundRegistrationEvidenceSource::assertPrivateDirectory(dirname($path));
        try { $document = json_decode(RefundRegistrationEvidenceSource::readPrivateFile($argv[2], 131072), true, 32, JSON_THROW_ON_ERROR); }
        catch (\Throwable) { throw SifException::validation('Private refund attestation is not valid JSON'); }
        if (!is_array($document)) throw SifException::validation('Private refund attestation must be an object');
        return [$document, RefundRegistrationEvidenceSource::readPrivateFile($argv[3], 4 * 1024 * 1024)];
    };
    if ($argv[1] === '--check') {
        [$document, $source] = $read();
        $verified = (new RefundRegistrationEvidenceVerifier($config))->verify($document, $source);
        echo json_encode(['ok' => true, 'evidence_id' => $verified['evidence_id'], 'state' => 'VERIFIED_NOT_IMPORTED',
            'creates_payment' => false], JSON_THROW_ON_ERROR), PHP_EOL;
        exit(0);
    }
    $policy = $config['refund_registration'];
    $actor = $policy['evidence_import_actor'];
    if ($policy['evidence_import_enabled'] !== true || !is_string($actor) || trim($actor) === '') {
        throw SifException::forbidden('Private refund intake actor and enablement must be configured');
    }
    $db = ConnectionFactory::make($config);
    $audit = (new PaymentAuditContextFactory())->forCli($config, $actor, 'RECONCILE', 'UC028_EVIDENCE_INTAKE');
    $result = (new PaymentActionGateway($db, new TransactionRunner($db), new PaymentActionEventRepository(new UuidGenerator())))
        ->run($audit, static function (\PDO $tx) use ($config, $read, $audit): array {
            [$document, $source] = $read();
            $result = (new RefundRegistrationEvidenceSource($config))->import($document, $source);
            (new SifAuditEventRepository())->append($tx, array_replace($audit, [
                'action' => 'REFUND_EVIDENCE_IMPORTED', 'result' => 'SUCCEEDED',
                'resource_type' => 'REFUND_EVIDENCE', 'resource_id' => $result['evidence_id'],
                'changeset' => ['version' => RefundRegistrationEvidenceVerifier::VERSION,
                    'evidence_id' => $result['evidence_id'], 'source_sha256' => hash('sha256', $source),
                    'key_id' => $document['key_id'], 'creates_payment' => false],
            ]));
            return $result;
        });
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
} catch (SifException $error) {
    fwrite(STDERR, json_encode(['ok' => false, 'error' => $error->getMessage(), 'code' => $error->getCode()], JSON_THROW_ON_ERROR) . PHP_EOL);
    exit(1);
} catch (\Throwable) {
    // A file may already be immutable after a failed DB acknowledgement;
    // repeat intake with the same document, never synthesize a new identity.
    fwrite(STDERR, "Refund evidence intake not confirmed; retry the same immutable document. No payment was created.\n");
    exit(1);
}
