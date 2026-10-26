<?php

declare(strict_types=1);

// Private CLI only. The external bank/accounting collector must FIRST
// authenticate a REAL source event and sign its canonical receipt envelope.
// Never accept staff form data as evidence, nor sign with a bank private key.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualFirstFractionIndependentReceiptIntake;

try {
    if (count($argv) !== 1) {
        throw SifException::validation('UC023 importer accepts signed JSON from STDIN only');
    }
    if (getenv('SIF_UC023_INDEPENDENT_RECEIPT_IMPORT_ENABLED') !== '1'
        || !in_array((string) (getenv('SIF_ENV') ?: ''), ['development', 'test', 'preproduction'], true)
        || trim((string) (getenv('SIF_UC023_IMPORT_ACTOR') ?: '')) === '') {
        throw SifException::unavailable('UC023 independent collector import is disabled');
    }
    $bytes = stream_get_contents(STDIN, 131073);
    if (!is_string($bytes) || strlen($bytes) > 131072 || trim($bytes) === '') {
        throw SifException::validation('UC023 signed receipt input is absent or oversized');
    }
    $data = json_decode($bytes, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($data)
        || count($data) !== 2
        || !array_key_exists('signed_receipt', $data)
        || !array_key_exists('signature_ed25519_hex', $data)
        || !is_array($data['signed_receipt'])
        || !is_string($data['signature_ed25519_hex'])) {
        throw SifException::validation('UC023 importer needs exactly one signed external receipt');
    }

    // Verify Ed25519 signature before even opening the database.
    $approved = ManualFirstFractionIndependentReceiptIntake::authenticate(
        $data['signed_receipt'],
        $data['signature_ed25519_hex'],
        ManualFirstFractionIndependentReceiptIntake::configuration()
    );
    $config = require dirname(__DIR__) . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    $result = (new \Prisma\Sif\Service\PaymentProcessPhaseAudit())->run(
        $db, $config, (string) $approved['values']['uuid_operation'],
        (string) getenv('SIF_UC023_IMPORT_ACTOR'),
        static fn (\PDO $db): array => (new ManualFirstFractionIndependentReceiptIntake())->persist($db, $approved),
        'IMPORT', 'INDEPENDENT_RECEIPT_INTAKE'
    );
    // No bank account, tax ID, secret or private document in the output.
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(0);
} catch (\Throwable $exception) {
    // Diagnostics are intentionally generic: no signed JSON/secret is emitted.
    fwrite(STDERR, "UC023 independent bank evidence import refused; reconcile using the source event identity.\n");
    exit(1);
}
