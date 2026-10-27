<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\FiscalCorrectionDecisionRepository;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\RectificationRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** Dependency composition only. Does not duplicate fiscal or monetary rules. */
final class LateDiscountFiscalRuntime
{
    public static function make(\PDO $db, array $config, array $actor, array $roles, array $input): LateDiscountFiscalWorkflow
    {
        $rectification = $config['rectification'] ?? [];
        $fiscal = $config['fiscal_correction'] ?? [];
        if (($rectification['enabled'] ?? null) !== true || ($fiscal['enabled'] ?? null) !== true
            || ($config['env'] ?? null) !== 'development') {
            throw new \RuntimeException('UC090 canonical fiscal runtime is not explicitly enabled in DEV.');
        }
        $resolver = new FiscalCorrectionDecisionResolver(new FiscalCorrectionDecisionRepository(),
            new FiscalCorrectionDecisionGuard(), null, (string)($fiscal['policy_version'] ?? ''),
            (string)$config['env'], true);
        $source = new LateDiscountRecordedFiscalSource($db, $actor, $roles,
            $input['intake_request_id'], $input['classification_event_uuid'], $input['correction'],
            $resolver, $config['env']);
        $invoices = new ManualPaymentInvoiceRepository();
        $fingerprints = new PayloadIdempotencyValidator();
        $issuer = new InvoiceService(new TransactionRunner($db), new InvoicePayloadValidator(),
            new FiscalSequenceRepository(), new InvoiceRepository(new UuidGenerator(), new HashCalculator()),
            null, null, $fingerprints);
        $manual = new ManualRectificationService($invoices, new RectificationRepository(),
            new ManualRectificationPayloadBuilder(), $issuer);
        $aeat = $config['aeat'] ?? [];
        $identity = $config['issuer'] ?? [];
        $mapper = new AeatRectificationMapper($invoices, (string)($identity['nif'] ?? ''),
            (string)($identity['name'] ?? ''), [
                'system_name'=>(string)($aeat['system_name'] ?? ''),
                'system_id'=>(string)($aeat['system_id'] ?? ''),
                'system_version'=>(string)($aeat['system_version'] ?? ''),
                'installation_id'=>(string)($aeat['installation_id'] ?? ''),
            ], false);
        $commands = new RectificationCommandService($db, $invoices,
            new ManualRectificationPayloadBuilder(), $manual, new FiscalCorrectionDecisionGuard(),
            $fingerprints, new SifAuditEventRepository(new UuidGenerator()),
            new OperationalEventRepository(new UuidGenerator()), $config['env'], $mapper,
            null, 'invoice-documents-v1', true);
        // PDF jobs remain the responsibility of the canonical InvoiceService.
        // Do not enqueue a second generator or unsupported XML/QR jobs here.
        $handoff = new LateDiscountFiscalRectificationHandoff($commands,
            new InternalRectificationScopeResolver((array)($rectification['write_roles'] ?? [])),
            \Closure::fromCallable($source));
        return new LateDiscountFiscalWorkflow($db, $source, $handoff);
    }
}
