<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Exception\SifException;

/** Authorized delivery of the exact private bytes; no public URL or filename. */
final class DiscountEvidenceContentService
{
    public function __construct(private DiscountEvidenceReviewGate $gate, private DiscountEvidencePrivateStorage $storage) {}

    public function read(\PDO $db, string $actor, array $roles, string $validation, string $operation, string $subject): array
    {
        if ($db->inTransaction()) throw new \LogicException('UC116 delivery owns its transaction.');
        $db->beginTransaction();
        try {
            $proof=$this->gate->readForDelivery($db,$actor,$roles,$validation,$operation,$subject);
            $s=$db->prepare('SELECT STORAGE_REF FROM discount_evidence WHERE UUID_EVIDENCE=? AND UUID_VALIDATION=? FOR UPDATE');
            $s->execute([$proof['uuid_evidence'],$validation]);
            $ref=$s->fetchColumn();
            if(!is_string($ref))throw SifException::conflict('UC116 delivery binding is unavailable.');
            $content=$this->storage->readVerified($ref,$proof['content_hash'],$proof['size_bytes']);
            if($content['mime_type']!==$proof['mime_type'])throw SifException::conflict('UC116 delivery MIME changed.');
            $db->commit();
            return $content;
        } catch(\Throwable $e) {if($db->inTransaction())$db->rollBack();throw $e;}
    }
}
