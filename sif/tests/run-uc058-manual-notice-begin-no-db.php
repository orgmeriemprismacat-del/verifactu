<?php

declare(strict_types=1);

/**
 * UC-058 manual notice BEGIN-acknowledgement boundary, synthetic PDO only.
 * No MySQL, WEB writes, CHARGE, F1 or SMTP. Prepared for later PHP execution.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\ManualCourseReceiptNoticeService;

final class Uc058BeginFakePdo extends PDO
{
    public int $beginCalls = 0;
    public int $rollbackCalls = 0;
    public int $commitCalls = 0;
    public int $prepareCalls = 0;
    private bool $transaction;

    public function __construct(private string $mode, bool $alreadyOpen = false)
    {
        $this->transaction = $alreadyOpen;
    }

    public function inTransaction(): bool
    {
        return $this->transaction;
    }

    public function beginTransaction(): bool
    {
        ++$this->beginCalls;
        if ($this->mode === 'false-open' || $this->mode === 'throw-open'
            || $this->mode === 'rollback-fails') {
            $this->transaction = true;
        }
        if ($this->mode === 'throw-open') {
            throw new RuntimeException('Synthetic BEGIN transport failure');
        }
        return false;
    }

    public function rollBack(): bool
    {
        ++$this->rollbackCalls;
        if ($this->mode === 'rollback-fails') {
            throw new RuntimeException('Synthetic rollback transport failure');
        }
        $this->transaction = false;
        return true;
    }

    public function commit(): bool
    {
        ++$this->commitCalls;
        throw new RuntimeException('Unexpected COMMIT after uncertain BEGIN');
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->prepareCalls;
        throw new RuntimeException('Unexpected SQL after uncertain BEGIN');
    }
}

$checks = 0;
$assert = static function (bool $condition, string $case) use (&$checks): void {
    ++$checks;
    if (!$condition) {
        throw new RuntimeException('UC058_BEGIN_GUARD_FAILED: ' . $case);
    }
};
$service = new ManualCourseReceiptNoticeService(
    new NotificationOutboxRepository(new UuidGenerator())
);
$web = new Uc058BeginFakePdo('false-closed');
$uuid = 'c1d5a221-5b46-49da-a513-08917ef0af01';

foreach ([
    ['false-closed', 0, false],
    ['false-open', 1, false],
    ['throw-open', 1, false],
    ['rollback-fails', 1, true],
] as [$mode, $expectedRollbacks, $remainsUncertain]) {
    $db = new Uc058BeginFakePdo($mode);
    $blocked = false;
    try {
        $service->queue($db, $web, $uuid);
    } catch (SifException $error) {
        $blocked = true;
    }
    $assert($blocked, $mode . ': ambiguous BEGIN is blocked');
    $assert($db->beginCalls === 1, $mode . ': exactly one BEGIN attempt');
    $assert($db->rollbackCalls === $expectedRollbacks, $mode . ': rollback policy');
    $assert($db->inTransaction() === $remainsUncertain, $mode . ': connection state');
    $assert($db->prepareCalls === 0 && $db->commitCalls === 0,
        $mode . ': no SQL or COMMIT after uncertain BEGIN');
}

$external = new Uc058BeginFakePdo('false-open', true);
$notOwned = false;
try {
    $service->queue($external, $web, $uuid);
} catch (LogicException $error) {
    $notOwned = true;
}
$assert($notOwned, 'caller transaction remains exclusively owned');
$assert($external->beginCalls === 0 && $external->rollbackCalls === 0
    && $external->inTransaction(), 'caller transaction is not modified');
$assert($web->prepareCalls === 0 && $web->commitCalls === 0,
    'WEB reader never consulted on uncertain BEGIN');

echo 'UC-058 manual notice uncertain BEGIN: ' . $checks
    . " PASS / 0 FAIL (synthetic PDO, no DB/SMTP)\n";
