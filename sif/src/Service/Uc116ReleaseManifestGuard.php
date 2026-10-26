<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

/** Read-only UC116 release coverage check. It never replaces the deployment manifest. */
final class Uc116ReleaseManifestGuard
{
    public const REQUIRED = ['config/discount-evidence.php','database/migrations/2026_10_16_000116_add_discount_evidence_review_work.sql','public/api/discount-evidence/acceptance-check.php','public/api/discount-evidence/enrollment.php','public/api/discount-evidence/manage.php','public/api/discount-evidence/queue.php','scripts/grant-discount-evidence.php','scripts/inspect-discount-evidence.php','scripts/inspect-uc116-checkout-wiring.cjs','scripts/inspect-uc116-release-bundle.php','scripts/process-discount-evidence-notices.php','scripts/project-discount-evidence.php','scripts/purge-discount-evidence.php','scripts/queue-discount-evidence-notices.php','src/Service/DiscountEvidenceAcceptancePreflight.php','src/Service/DiscountEvidenceCaseAccess.php','src/Service/DiscountEvidenceCommercialProjectionPolicy.php','src/Service/DiscountEvidenceCommercialProjectionService.php','src/Service/DiscountEvidenceCheckoutProvenanceGuard.php','src/Service/DiscountEvidenceCheckoutProvenancePolicy.php','src/Service/DiscountEvidenceCheckoutProvenanceReader.php','src/Service/DiscountEvidenceContentService.php','src/Service/DiscountEvidenceDenialAcceptancePolicy.php','src/Service/DiscountEvidenceEnrollmentPolicy.php','src/Service/DiscountEvidenceEnrollmentStager.php','src/Service/DiscountEvidenceEnrollmentWebConnection.php','src/Service/DiscountEvidenceGrantAdminService.php','src/Service/DiscountEvidenceIntegrityInspector.php','src/Service/DiscountEvidenceNoticeContent.php','src/Service/DiscountEvidenceNoticeDeliverySource.php','src/Service/DiscountEvidenceNoticePlan.php','src/Service/DiscountEvidenceNoticeQueueService.php','src/Service/DiscountEvidencePrivateStorage.php','src/Service/DiscountEvidencePurgeService.php','src/Service/DiscountEvidenceResolutionService.php','src/Service/DiscountEvidenceRetentionGate.php','src/Service/DiscountEvidenceReviewGate.php','src/Service/DiscountEvidenceServices.php','src/Service/DiscountEvidenceSubmissionService.php','src/Service/DiscountEvidenceWebWriterConnection.php','src/Service/Uc116ReleaseManifestGuard.php','src/Service/SensitiveDiscountCheckoutProvenanceReader.php','src/Service/DiscountEvidenceReviewedCustody.php','src/Service/SensitiveDiscountPendingReceiptIntegrity.php','src/Service/SensitiveDiscountProjectionPayload.php','src/Service/SensitiveDiscountWebReceipt.php','src/Service/DocumentaryPrismaStudentDecisionPolicy.php','src/Service/SensitiveDiscountEconomicEffectGuard.php','src/Service/SensitiveDiscountPublicLineFactory.php','src/Service/SensitiveDiscountProjectionBackend.php','src/Service/SensitiveDiscountPaymentFence.php','src/Service/SensitiveDiscountNoticeDeliverySource.php'];
    /** @param callable(string):bool $onDisk Exact case-sensitive sif/ path lookup. */
    public static function inspect(array $manifest, callable $onDisk): array
    {
        $paths = $manifest['sifFiles'] ?? null;
        if (!is_array($paths) || !array_is_list($paths)
            || count(array_filter($paths,'is_string')) !== count($paths)
            || count(array_unique($paths)) !== count($paths)) {
            throw new \InvalidArgumentException('UC116_RELEASE_MANIFEST_INVALID');
        }
        $listed=array_fill_keys($paths,true);
        $missingManifest=[]; $missingSources=[];
        foreach(self::REQUIRED as $path){
            if(!isset($listed[$path]))$missingManifest[]=$path;
            if($onDisk($path)!==true)$missingSources[]=$path;
        }
        return ['ok'=>$missingManifest===[]&&$missingSources===[],
            'required_count'=>count(self::REQUIRED),
            'missing_manifest'=>$missingManifest,
            'missing_sources'=>$missingSources];
    }
}
