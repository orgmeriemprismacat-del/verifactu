<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Immutable source inventory for UC-002's private PAY release candidates.
 * Presence in the repository or a generated candidate is not deployment GO.
 * Keep all private scripts outside the public HTTP document root.
 */
final class Uc002PayRuntimeInventory
{
    public const PATHS = [
        'public/api/payments/manual-notice.php',
        'scripts/process-uc002-manual-receipt-notice.php',
        'scripts/queue-uc002-manual-receipt-notice.php',
        'scripts/recover-uc002-web-payment.php',
        'src/Domain/EnrollmentInvoiceNetCapacity.php',
        'src/Service/ManualCourseReceiptDeliveryWorker.php',
        'src/Service/ManualCourseReceiptMailComposer.php',
        'src/Service/ManualCourseReceiptNoticePlan.php',
        'src/Service/ManualCourseReceiptNoticeService.php',
        'src/Service/Uc002ManualInvoiceScopeGuard.php',
        'src/Service/OrderedEnrollmentPaymentPlan.php',
        'src/Service/OrdinaryEnrollmentPaymentProjection.php',
        'src/Service/Uc002ManualNoticeWebReader.php',
        'src/Service/Uc002WebPaymentProjectionRuntime.php',
        'src/Service/Uc002PostcommitAckGuard.php',
        'src/Service/Uc002PostcommitReceiptSourceGuard.php',
        'src/Service/Uc002OrdinaryInvoiceChargeScope.php',
        'src/Service/Uc002PayRuntimeInventory.php',
        'src/Service/Uc002WebPaymentDatePostcondition.php',
        'src/Service/Uc002ManualReceiptReplayIdentity.php',
        'src/Service/Uc002ManualReceiptAliasConsistency.php',
    ];
}
