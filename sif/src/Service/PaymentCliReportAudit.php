<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\PaymentActionEventRepository;

/** CLI JSON output barrier: persist audit before releasing a privileged report. */
final class PaymentCliReportAudit
{
    public static function start(\PDO $db, array $config, string $scope, string $action = 'EXPORT'): void
    {
        if (PHP_SAPI !== 'cli') { throw new \LogicException('CLI audit is private'); }
        $context = (new PaymentAuditContextFactory())->forCli($config, $scope, $action, 'UC086_CLI_REPORT');
        $context['changeset'] = ['scope' => $scope, 'execution_boundary' => 'INDEPENDENT_COMMITS'];
        $gateway = new PaymentActionGateway($db, new TransactionRunner($db), new PaymentActionEventRepository(new UuidGenerator()));
        $attempt = null;
        ob_start();
        $level = ob_get_level();
        register_shutdown_function(static function () use ($db, $gateway, &$attempt, $level): void {
            $output = '';
            while (ob_get_level() >= $level) { $output = (string) ob_get_clean() . $output; }
            try {
                if ($attempt === null) { throw new \RuntimeException('CLI request audit unavailable'); }
                $fatal = error_get_last();
                if ($fatal !== null && in_array($fatal['type'], [E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR], true)) {
                    throw new \RuntimeException('CLI process did not complete');
                }
                $report = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
                if (!is_array($report)) { throw new \UnexpectedValueException('CLI report is not an object'); }
                $paymentUuid = $report['uuid_payment'] ?? null;
                if (!is_string($paymentUuid) || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/iD', $paymentUuid) !== 1) { $paymentUuid = null; }
                $gateway->runStarted($attempt, static fn (): array => [
                    'uuid_payment' => $paymentUuid,
                    'payment_audit_result' => isset($report['error']) ? 'FAILED'
                        : (($report['ok'] ?? true) === false ? 'PARTIAL'
                        : (($report['idempotency_reused'] ?? false) === true ? 'REUSED' : 'SUCCEEDED')),
                ]);
                echo $output;
            } catch (\Throwable $error) {
                $attempt?->fail($error);
                fwrite(STDERR, "Payment audit/report unavailable.\n");
                exit(1);
            }
        });
        $attempt = $gateway->begin($context);
        $attempt->startIndependentWork($db);
    }
}
