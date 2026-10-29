<?php
declare(strict_types=1);

// Offline PDO subclass + reflection only. No real DB, SMTP, worker or payment.
if (PHP_SAPI !== 'cli' || count($argv) !== 1) exit(2);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\NotificationOutboxDeliveryService;
use Prisma\Sif\Exception\SifException;

final class Uc058TransactionAckFakePdo extends PDO
{
    public bool $begun = false;
    public int $rollbacks = 0;
    public int $begins = 0;
    public int $commits = 0;
    public function __construct(public string $mode) {}
    public function inTransaction(): bool {return $this->begun;}
    public function beginTransaction(): bool
    {
        ++$this->begins;
        if ($this->mode === 'begin_throw') throw new RuntimeException('BEGIN no ACK');
        if ($this->mode === 'begin_false') return false;
        $this->begun = true;
        return true;
    }
    public function commit(): bool
    {
        ++$this->commits;
        if ($this->mode === 'commit_throw') throw new RuntimeException('COMMIT ambiguous');
        if ($this->mode === 'commit_false') return false;
        $this->begun = false;
        return true;
    }
    public function rollBack(): bool
    {
        ++$this->rollbacks;
        $this->begun = false;
        return true;
    }
}
function uc058Invoke(string $method, Uc058TransactionAckFakePdo $pdo): void
{
    (new ReflectionMethod(NotificationOutboxDeliveryService::class, $method))
        ->invoke(null, $pdo);
}
$good = new Uc058TransactionAckFakePdo('ok');
uc058Invoke('beginConfirmed', $good);
if (!$good->begun || $good->begins !== 1) throw new RuntimeException('BEGIN ACK lost');
uc058Invoke('commitConfirmed', $good);
if ($good->begun || $good->commits !== 1) throw new RuntimeException('COMMIT ACK lost');

$failed=0;
foreach (['begin_false','begin_throw'] as $mode) {
    $db=new Uc058TransactionAckFakePdo($mode);
    try {
        uc058Invoke('beginConfirmed', $db);
        throw new RuntimeException('Unacknowledged BEGIN accepted');
    } catch (SifException $error) {
        if ($error->getCode() !== 503) throw $error;
        ++$failed;
    }
}
foreach (['commit_false','commit_throw'] as $mode) {
    $db=new Uc058TransactionAckFakePdo($mode);
    $db->begun=true;
    try {
        uc058Invoke('commitConfirmed', $db);
        throw new RuntimeException('Unacknowledged COMMIT accepted');
    } catch (SifException $error) {
        if ($error->getCode() !== 503 || !str_contains($error->getMessage(),'no automatic SMTP retry')) {
            throw $error;
        }
        ++$failed;
    }
}
$source=(string)file_get_contents(dirname(__DIR__).'/src/Service/NotificationOutboxDeliveryService.php');
if (substr_count($source,'self::beginConfirmed($db);') !== 3
    || substr_count($source,'self::commitConfirmed($db);') !== 13
    || str_contains($source,'$db->commit();')
    || str_contains($source,'$db->beginTransaction();')) {
    throw new RuntimeException('A notification outbox transaction escaped the ACK guard');
}
echo "UC058 notification transaction ACK pure: 1 valid, {$failed} rejected, all paths guarded. No DB/SMTP\n";
