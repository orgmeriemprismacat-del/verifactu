<?php

declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\{UuidGenerator,HashCalculator,PaymentStatusCalculator};
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\{UsocLifecycleExecutionRepository,UsocFinancingCaseRepository,ManualPaymentInvoiceRepository,RectificationRepository,FiscalSequenceRepository,InvoiceRepository,PaymentRepository,EnrollmentFundMovementRepository,NotificationOutboxRepository,OperationalEventRepository,FiscalCorrectionDecisionRepository,SifAuditEventRepository,DocumentJobRepository};

final class UsocCourseChangeServiceFactory
{
    public static function create(\PDO $db, array $config, bool $withFiscal): UsocCourseChangeExecutionService
    {
        $uuids = new UuidGenerator(); $keys = new UsocCourseChangeIdempotency();
        $invoices = new ManualPaymentInvoiceRepository();
        $invoiceService = new InvoiceService(new TransactionRunner($db),new InvoicePayloadValidator(),
            new FiscalSequenceRepository(),new InvoiceRepository($uuids,new HashCalculator()),
            new PaymentPayloadValidator(),new PaymentRepository($uuids,new PaymentStatusCalculator()));
        $builder = new ManualRectificationPayloadBuilder();
        $rectifications = new ManualRectificationService($invoices,new RectificationRepository(),$builder,$invoiceService);
        $fiscal = null;
        $exemption = (string)($config['usoc']['aeat_exemption_reason'] ?? '');
        if ($exemption === '') {
            if ($withFiscal) throw SifException::unavailable('USOC destination fiscal qualification is not configured');
            $exemption = 'E1'; // Proposal path never builds or issues a destination invoice.
        }
        if ($withFiscal) {
            $rectification = (array)($config['rectification'] ?? []);
            if (($rectification['enabled'] ?? false) !== true) throw SifException::forbidden('UC-005 fiscal rectification is disabled');
            $scope = new InternalRectificationScopeResolver((array)($rectification['write_roles'] ?? []));
            $issuer = (array)($config['issuer'] ?? []); $aeat = (array)($config['aeat'] ?? []);
            $environment = (string)($config['env'] ?? '');
            $mapper = new AeatRectificationMapper($invoices,(string)($issuer['nif'] ?? ''),(string)($issuer['name'] ?? ''),[
                'system_name'=>(string)($aeat['system_name'] ?? ''),'system_id'=>(string)($aeat['system_id'] ?? ''),
                'system_version'=>(string)($aeat['system_version'] ?? ''),'installation_id'=>(string)($aeat['installation_id'] ?? ''),
            ],in_array(strtoupper($environment),['PROD','PRODUCTION','PREPROD','PREPRODUCTION'],true));
            $commands = new RectificationCommandService($db,$invoices,$builder,$rectifications,new FiscalCorrectionDecisionGuard(),
                new PayloadIdempotencyValidator(),new SifAuditEventRepository($uuids),new OperationalEventRepository($uuids),
                $environment,$mapper,new DocumentJobRepository($uuids),
                (string)($config['documents']['generator_version'] ?? 'invoice-documents-v1'),true);
            $resolver = new FiscalCorrectionDecisionResolver(new FiscalCorrectionDecisionRepository(),new FiscalCorrectionDecisionGuard(),
                null,(string)($config['fiscal_correction']['policy_version'] ?? ''),$environment,true);
            $fiscal = new UsocCourseChangeFiscalService($resolver,$commands,$scope,$keys);
        }
        return new UsocCourseChangeExecutionService(new UsocLifecycleExecutionRepository($uuids),$invoices,$rectifications,
            new UsocCourseChangeInvoicePayloadBuilder($keys,$exemption),$invoiceService,
            new PaymentService(new TransactionRunner($db),new PaymentPayloadValidator(),new PaymentRepository($uuids,new PaymentStatusCalculator())),
            new EnrollmentFundMovementRepository($uuids),new UsocFinancingCaseRepository($uuids),new NotificationOutboxRepository($uuids),
            new OperationalEventRepository($uuids),$keys,$fiscal,(array)($config['usoc'] ?? []));
    }
}
