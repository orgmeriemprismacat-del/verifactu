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

/**
 * The existing UC005 issuer and UC074 resolver, now with one verified
 * per-invoice UC090 family allocation as the source. No second fiscal issuer.
 */
final class LateDiscountFamilyFiscalRuntime
{
    public static function make(\PDO $db,array $config,array $actor,array $roles,
        array $p):LateDiscountFiscalRectificationHandoff
    {
        $rectification=$config['rectification']??[];
        $fiscal=$config['fiscal_correction']??[];
        if (!in_array(($config['env']??null), ['development', 'preproduction'], true)
            || ($rectification['enabled']??null)!==true
            || ($fiscal['enabled']??null)!==true
            || getenv('SIF_UC090_FAMILY_SCOPE_DEV_ENABLED')!=='1'
            || getenv('SIF_UC090_FAMILY_FISCAL_DEV_ENABLED')!=='1'
            || $roles===[] || !array_is_list($roles)) {
            throw new \LogicException('UC090 family fiscal runtime requires independent DEV gates.');
        }
        $resolver=new FiscalCorrectionDecisionResolver(
            new FiscalCorrectionDecisionRepository(),new FiscalCorrectionDecisionGuard(),
            null,(string)($fiscal['policy_version']??''),(string)getenv('SIF_ENV'),true);
        $source=new LateDiscountFamilyRecordedFiscalSource(
            $db,$actor,$roles,$p['intake_request_id'],$p['approval_id'],
            $p['classification_event_uuid'],$p['correction'],$resolver,(string)getenv('SIF_ENV'));
        $invoices=new ManualPaymentInvoiceRepository();
        $fingerprints=new PayloadIdempotencyValidator();
        $issuer=new InvoiceService(
            new TransactionRunner($db),new InvoicePayloadValidator(),
            new FiscalSequenceRepository(),
            new InvoiceRepository(new UuidGenerator(),new HashCalculator()),
            null,null,$fingerprints);
        $manual=new ManualRectificationService(
            $invoices,new RectificationRepository(),
            new ManualRectificationPayloadBuilder(),$issuer);
        $aeat=$config['aeat']??[];
        $identity=$config['issuer']??[];
        $mapper=new AeatRectificationMapper(
            $invoices,(string)($identity['nif']??''),(string)($identity['name']??''),[
                'system_name'=>(string)($aeat['system_name']??''),
                'system_id'=>(string)($aeat['system_id']??''),
                'system_version'=>(string)($aeat['system_version']??''),
                'installation_id'=>(string)($aeat['installation_id']??''),
            ],false);
        $commands=new RectificationCommandService(
            $db,$invoices,new ManualRectificationPayloadBuilder(),$manual,
            new FiscalCorrectionDecisionGuard(),$fingerprints,
            new SifAuditEventRepository(new UuidGenerator()),
            new OperationalEventRepository(new UuidGenerator()),(string)getenv('SIF_ENV'),$mapper,null,'invoice-documents-v1',true);
        return new LateDiscountFiscalRectificationHandoff(
            $commands,
            new InternalRectificationScopeResolver((array)($rectification['write_roles']??[])),
            \Closure::fromCallable($source)
        );
    }
}
