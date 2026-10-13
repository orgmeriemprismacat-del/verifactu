<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\GroupParticipantChangeFingerprint;
use Prisma\Sif\Tests\Support\Assert;

final class GroupParticipantChangeFingerprintTest
{
    public function testAssociativeKeyOrderingDoesNotChangeFingerprint(): void
    {
        $fingerprint = new GroupParticipantChangeFingerprint();
        $a = ['id_insc' => 751, 'decision' => ['policy' => 'KEEP', 'amount' => '120.00']];
        $b = ['decision' => ['amount' => '120.00', 'policy' => 'KEEP'], 'id_insc' => 751];
        Assert::same($fingerprint->calculate($a), $fingerprint->calculate($b));
    }

    public function testListOrderAndAmountTamperingChangeFingerprint(): void
    {
        $fingerprint = new GroupParticipantChangeFingerprint();
        $original = ['inscriptions' => [751, 752], 'amount' => '120.00'];
        Assert::notSame($fingerprint->calculate($original),
            $fingerprint->calculate(['inscriptions' => [752, 751], 'amount' => '120.00']));
        Assert::notSame($fingerprint->calculate($original),
            $fingerprint->calculate(['inscriptions' => [751, 752], 'amount' => '120.01']));
    }

    public function testSha256HexOutputAndStableReplay(): void
    {
        $fingerprint = new GroupParticipantChangeFingerprint();
        $record = ['actor_id' => 'finance-1', 'id_insc' => 751, 'version' => 1];
        $first = $fingerprint->calculate($record);
        Assert::matchesRegularExpression('/^[a-f0-9]{64}$/D', $first);
        Assert::same($first, $fingerprint->calculate($record));
        Assert::notSame($first, $fingerprint->calculate(['actor_id' => 'finance-2', 'id_insc' => 751, 'version' => 1]));
    }
}
