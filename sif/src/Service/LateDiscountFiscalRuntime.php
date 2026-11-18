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
    /**
     * Read-only historical fiscal evidence for the payer-mandate and
     * post-consent settlement paths. Does not create an invoice or allow the
     * external or staff caller to issue a rectification through this instance.
     * Authentication and case grants are enforced by the source under locks.
     */
    public static function historical(
        \PDO $db, array $config, array $actor, array $roles, array $input
    ): LateDiscountFiscalWorkflow {
        if (!in_array(($config['env'] ?? null), ['development', 'preproduction'], true)
            || !is_string($actor['actor_id'] ?? null)
            || !is_array($actor['roles'] ?? null)
            || $roles === [] || !array_is_list($roles)
            || !is_string($input['intake_request_id'] ?? null)
            || !is_string($input['classification_event_uuid'] ?? null)
            || !is_array($input['correction'] ?? null)
            || $input['correction'] === []) {
            throw new \DomainException('UC090 historical fiscal reviewer/context is not configured.');
        }
        $fiscal = $config['fiscal_correction'] ?? [];
        $version = (string)($fiscal['policy_version'] ?? '');
        if ($version === '') {
            throw new \DomainException('UC090 fiscal decision policy version is missing.');
        }
        $resolver = new FiscalCorrectionDecisionResolver(
            new FiscalCorrectionDecisionRepository(),
            new FiscalCorrectionDecisionGuard(), null, $version,
            (string)$config['env'], true
        );
        $source = new LateDiscountRecordedFiscalSource(
            $db, $actor, $roles,
            $input['intake_request_id'], $input['classification_event_uuid'],
            $input['correction'], $resolver, (string)$config['env']
        );
        // A NULL handoff is intentional: this reader may only recover the
        // canonical fiscal ACK, never preview or confirm a new rectification.
        return new LateDiscountFiscalWorkflow($db, $source, null);
    }

    public static function make(\PDO $db, array $config, array $actor, array $roles, array $input): LateDiscountFiscalWorkflow
    {
        $rectification = $config['rectification'] ?? [];
        $fiscal = $config['fiscal_correction'] ?? [];
        if (($rectification['enabled'] ?? null) !== true || ($fiscal['enabled'] ?? null) !== true
            || !in_array(($config['env'] ?? null), ['development', 'preproduction'], true)) {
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
