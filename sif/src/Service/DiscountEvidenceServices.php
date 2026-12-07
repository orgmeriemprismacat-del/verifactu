<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Domain\UuidGenerator;

/** One composition shared by the internal HTTP endpoint and CLI worker. */
final class DiscountEvidenceServices
{

    /** A missing document can be denied even when no private file needs opening. */
    public static function administrativeGate(\PDO $db,array $policy,array $trustedRoles,?DiscountSectionIntranetAcl $verifiedStaff=null):DiscountEvidenceReviewGate
    {
        $access=new DiscountEvidenceCaseAccess($db,$policy['roles_by_action'],$verifiedStaff);
        return new DiscountEvidenceReviewGate(
            array_intersect_key($policy['roles_by_action'],array_flip([DiscountEvidenceReviewGate::READ,DiscountEvidenceReviewGate::DECIDE])),
            $policy['discount_types'],$policy['retention_code'],
            static fn($a,$v,$o,$s,$action)=>$access->allowed($a,$v,$o,$s,$action,$trustedRoles),
            static fn($ref,$hash,$size)=>(new DiscountEvidencePrivateStorage($policy['private_root'],$policy['document_root'],$policy['max_bytes'],$policy['mime_types']))->verifyPrivate($ref,$hash,$size)
        );
    }
    public readonly DiscountEvidencePrivateStorage $storage;
    public readonly DiscountEvidenceCaseAccess $access;
    public readonly DiscountEvidenceReviewGate $gate;
    public readonly DiscountEvidenceSubmissionService $submission;
    public readonly DiscountEvidenceContentService $content;
    public readonly DiscountEvidenceResolutionService $resolution;
    public readonly DiscountEvidencePurgeService $purge;
    public function __construct(\PDO $db,array $policy,array $trustedRoles,?DiscountSectionIntranetAcl $verifiedStaff=null)
    {
        $this->storage=new DiscountEvidencePrivateStorage($policy['private_root'],$policy['document_root'],$policy['max_bytes'],$policy['mime_types']);
        $this->access=new DiscountEvidenceCaseAccess($db,$policy['roles_by_action'],$verifiedStaff);
        $this->gate=new DiscountEvidenceReviewGate(
            array_intersect_key($policy['roles_by_action'],array_flip([DiscountEvidenceReviewGate::READ,DiscountEvidenceReviewGate::DECIDE])),
            $policy['discount_types'],$policy['retention_code'],
            fn($a,$v,$o,$s,$action)=>$this->access->allowed($a,$v,$o,$s,$action,$trustedRoles),
            fn($ref,$hash,$size)=>$this->storage->verifyPrivate($ref,$hash,$size)
        );
        $this->submission=new DiscountEvidenceSubmissionService(new UuidGenerator(),$this->storage,$policy['discount_types'],$policy['retention_code']);
        $this->content=new DiscountEvidenceContentService($this->gate,$this->storage);
        $this->resolution=new DiscountEvidenceResolutionService($this->gate);
        $this->purge=new DiscountEvidencePurgeService($this->storage,new DiscountEvidenceRetentionGate($policy['retention_code'],['APPROVED','REJECTED']),$this->access);
    }
}
