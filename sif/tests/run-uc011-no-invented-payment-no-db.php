<?php

declare(strict_types=1);

// UC-011 never infers settlement from historical metadata.
// Exercises actual repository before its first SQL, no MySQL or network.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

final class Uc011NoInventedPaymentPdo extends \PDO
{
    public int $prepares = 0;
    public function __construct() {}
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->prepares++;
        throw new \RuntimeException('UNVERIFIED_PAYMENT_REACHED_SQL');
    }
}

$repository = new HistoricalInvoiceMigrationRepository(new UuidGenerator());
$passed = 0; $failed = [];
foreach (['PAID','PENDING','PARTIAL','OVERPAID','PARTIALLY_REFUNDED','REFUNDED',null] as $status) {
    $db = new Uc011NoInventedPaymentPdo();
    try {
        $repository->importHistoricalInvoice($db, [
            'series' => 'A',
            'idempotency_key' => 'HISTORIC|SYNTHETIC-ONLY',
            'payment_status' => $status,
            'payment_date' => '2024-04-18 12:30:00',
        ]);
        $failed[] = 'ACCEPTED_'.($status ?? 'MISSING');
    } catch (SifException $error) {
        if ($error->getCode() === 422 && $db->prepares === 0) {
            $passed++;
            echo "[PASS] ".($status ?? 'MISSING')."\n";
        } else {
            $failed[] = 'BAD_ERROR_OR_PREPARE_'.($status ?? 'MISSING');
        }
    } catch (\Throwable $error) {
        $failed[] = 'UNEXPECTED_'.($status ?? 'MISSING').'_'.get_class($error);
    }
}
foreach ([
    'invoice_status' => 'ISSUED',
    'aeat_status' => 'PENDING',
    'source_channel' => 'REDSYS',
    'source_type' => 'INSCRIPCIO',
] as $field => $badValue) {
    $db = new Uc011NoInventedPaymentPdo();
    $payload = [
        'series' => 'A',
        'idempotency_key' => 'HISTORIC|SYNTHETIC-ONLY',
        'payment_status' => 'UNKNOWN',
        'invoice_status' => 'HISTORICAL',
        'aeat_status' => 'NO_VERIFACTU',
        'source_channel' => 'MIGRACIO',
        'source_type' => 'HISTORIC_WEB_FACTURES',
    ];
    $payload[$field] = $badValue;
    try {
        $repository->importHistoricalInvoice($db, $payload);
        $failed[] = 'ACCEPTED_INVALID_'.$field;
    } catch (SifException $error) {
        if ($error->getCode() === 422 && $db->prepares === 0) {
            $passed++;
            echo "[PASS] invalid-".$field."\n";
        } else {
            $failed[] = 'BAD_FISCAL_ERROR_'.$field;
        }
    } catch (\Throwable $error) {
        $failed[] = 'UNEXPECTED_FISCAL_ERROR_'.$field;
    }
}
echo json_encode([
    'suite'=>'uc011-no-invented-payment',
    'passed'=>$passed,'failed'=>count($failed),'failure_codes'=>$failed,
    'pdo_real'=>false, 'created_charges'=>0,
], JSON_THROW_ON_ERROR), "\n";
exit($passed===11 && $failed===[] ? 0 : 1);
