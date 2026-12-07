<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\PaymentActionEventWriter;

/** Audit existing privileged CLI evidence exports before releasing their report. */
final class PaymentEvidenceExportAudit
{
    public function __construct(private ?PaymentActionEventWriter $events = null) {}

    public function run(\PDO $db, array $config, callable $read): array
    {
        $context = (new PaymentAuditContextFactory())->build(
            $config, ['request_id' => (new UuidGenerator())->generate(),
                'actor_id' => 'payment-evidence-cli', 'roles' => ['SYSTEM']],
            [], 'EXPORT', 'CLI', 'UC086_EVIDENCE_EXPORT'
        );
        $result = (new PaymentActionGateway($db, new TransactionRunner($db),
            $this->events ?? new PaymentActionEventRepository(new UuidGenerator())))
            ->run($context, static function (\PDO $db) use ($read): array {
                $report = $read($db);
                if (!is_array($report) || !is_string($report['payment']['uuid_payment'] ?? null)) {
                    throw new \UnexpectedValueException('Payment evidence report has no payment identity');
                }
                // Evidence content, receipt values and audit history stay in the
                // existing privileged report, never recursively copied to audit.
                return ['report' => $report, 'uuid_payment' => $report['payment']['uuid_payment'],
                    'payment_audit_changeset' => ['scope' => 'PAYMENT_EVIDENCE_EXPORT']];
            });
        return $result['report'];
    }
}
