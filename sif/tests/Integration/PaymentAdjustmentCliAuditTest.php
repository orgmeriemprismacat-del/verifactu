<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Service\CourseEnrollmentFundAllocationService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class PaymentAdjustmentCliAuditTest
{
    public function testCreditCompensationTransferReversalAndRefundCliUseAtomicActionServices(): void
    {
        $db = TestDatabase::fresh();
        $origin = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC086-ADJUSTMENT-ORIGIN',
            'relations' => [['source_type' => 'INSCRIPCIO', 'source_id' => 10, 'idpag' => 990, 'ds_order' => '910000000090', 'visible_alumne' => 1]],
            'lines' => [['source_type' => 'INSCRIPCIO', 'source_id' => 10]],
            'payment' => ['idempotency_key' => 'UC086-ADJUSTMENT-CHARGE', 'movement_type' => 'CHARGE',
                'method' => 'REDSYS', 'source_channel' => 'REDSYS', 'amount' => '120.00',
                'movement_date' => '2026-10-26', 'ds_order' => '910000000090', 'idpag' => 990],
        ]));
        (new CourseEnrollmentFundAllocationService(new EnrollmentFundMovementRepository(new UuidGenerator())))->allocate(
            $db, '910000000090', ['inscription' => ['ID' => 10, 'A_PAGAR' => '120.00'], 'payment' => ['amount' => '120.00']], $origin);
        $target = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC086-ADJUSTMENT-TARGET', 'emesa_abans_cobrament' => 1,
            'relations' => [['source_type' => 'INSCRIPCIO', 'source_id' => 20]],
            'lines' => [['source_type' => 'INSCRIPCIO', 'source_id' => 20]],
        ]));
        $creditArgs = ['--amount=80.00', '--idempotency-key=UC086-CREDIT', '--holder-type=STUDENT',
            '--holder-id=10', '--holder-nif-cif=12345678Z', '--holder-name=Client Exemple', '--source-type=BAIXA',
            '--source-id=10', '--source-enrollment-id=10', '--uuid-factura-origen=' . $origin['uuid_factura']];
        $credit = $this->twice('process-credit-balance.php', $creditArgs);
        $transfer = $this->twice('process-enrollment-fund-transfer.php', [
            '--amount=30.00', '--idempotency-key=UC086-TRANSFER', '--source-enrollment-id=10', '--target-enrollment-id=20']);
        $this->twice('process-credit-compensation.php', [
            '--uuid-credit=' . $credit['uuid_credit'], '--uuid-factura=' . $target['uuid_factura'],
            '30.00', '2026-10-26', '--idempotency-key=UC086-COMPENSATION', '--target-enrollment-id=20']);
        $this->twice('process-enrollment-fund-transfer-reversal.php', ['--movement-uuid=' . $transfer['uuid_movement']]);
        $this->twice('process-manual-refund.php', ['--uuid-factura=' . $origin['uuid_factura'], '10.00', '2026-10-26',
            '--source-enrollment-id=10', '--reference=UC086-REFUND', '--bank=SYNTHETIC']);
        $rows = $db->query('SELECT ACTION, RESULT FROM payment_action_event ORDER BY ID')->fetchAll(\PDO::FETCH_ASSOC);
        Assert::same(20, count($rows));
        $expectedActions = ['CREATE', 'REALLOCATE', 'LINK_COMPENSATION', 'UNALLOCATE', 'LINK_REFUND'];
        foreach ($expectedActions as $index => $action) {
            $events = array_slice($rows, $index * 4, 4);
            Assert::same([$action, $action, $action, $action], array_column($events, 'ACTION'));
            Assert::same(['REQUESTED', 'SUCCEEDED', 'REQUESTED', 'REUSED'], array_column($events, 'RESULT'));
        }
        Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM payment_transaction WHERE TIPUS_MOVIMENT = 'CHARGE'")->fetchColumn());
        Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM payment_transaction WHERE TIPUS_MOVIMENT = 'REFUND'")->fetchColumn());
        Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM payment_transaction WHERE TIPUS_MOVIMENT = 'COMPENSATION'")->fetchColumn());
        Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM enrollment_fund_movement WHERE MOVEMENT_TYPE = 'REFUND_EXIT'")->fetchColumn());
    }

    private function twice(string $script, array $arguments): array
    {
        $first = $this->invoke($script, $arguments);
        Assert::same(false, $first['idempotency_reused']);
        $second = $this->invoke($script, $arguments);
        Assert::same(true, $second['idempotency_reused']);
        return $first;
    }

    private function invoke(string $script, array $arguments): array
    {
        $process = proc_open(array_merge([PHP_BINARY, dirname(__DIR__, 2) . '/scripts/' . $script], $arguments),
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) { throw new \RuntimeException('CLI launch failed'); }
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $code = proc_close($process);
        if ($code !== 0) { throw new \RuntimeException($script . ' failed on synthetic fixture: ' . $output); }
        Assert::same('', $error);
        $result = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        if (in_array($script, ['process-enrollment-fund-transfer.php', 'process-enrollment-fund-transfer-reversal.php'], true)) {
            Assert::same(true, is_string($result['uuid_movement'] ?? null));
        } else {
            Assert::same(true, $result['ok']);
        }
        return $result;
    }
}
