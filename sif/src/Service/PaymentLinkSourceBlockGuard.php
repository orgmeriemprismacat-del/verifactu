<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Checks persisted IDPAG revocations before ANY new course Redsys intent. */
final class PaymentLinkSourceBlockGuard
{
    public function assertSharedLinkUsable(\PDO $db,int $idpag,array $snapshot):void
    {
        if($idpag<1)throw SifException::validation('Invalid shared original checkout');
        if(!in_array(strtolower(trim((string)getenv('SIF_ENV'))),['development','dev','test'],true)
            &&getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED')!=='1')return;
        if(!$db->inTransaction())throw SifException::conflict('Shared link guard requires owning transaction');
        $ids=[];
        foreach($snapshot['items']??[] as $item){
            $row=$item['inscription']??[];$id=(string)($row['ID']??$row['id']??'');
            if(!preg_match('/^[1-9][0-9]{0,9}$/D',$id)||(int)$id>2147483647||(string)($row['IDPAG']??$row['idpag']??'')!==(string)$idpag||isset($ids[(int)$id]))
                throw SifException::conflict('Invalid shared link member scope');
            $ids[(int)$id]=true;
        }
        if($ids===[])throw SifException::conflict('Missing shared link members');
        $ids=array_keys($ids);sort($ids,SORT_NUMERIC);
        SensitiveDiscountPaymentFence::lockAndAssertIds($db,$ids);
        $rows=InvoicePaymentLinkService::rows($db,"SELECT ID FROM payment_link_source_block WHERE SOURCE_TYPE IN ('PACK','GRUP') AND IDPAG=? LIMIT 1 FOR UPDATE",[$idpag]);
        if($rows!==[])throw PaymentLinkRevocationNotice::denied((string)$rows[0]['ID']);
    }

    public function assertCourseLinkUsable(\PDO $db, int $idInsc, int $idpag): void
    {
        if ($idInsc <= 0 || $idpag <= 0) {
            throw SifException::validation('Invalid original course checkout scope');
        }
        // Durable school takeover survives an optional source-block flag switch.
        (new GroupSchoolPayerTakeoverGuard())->assertOriginalIndividualCheckoutAllowed(
            $db, $idInsc, $idpag
        );
        // On DEV/TEST an issued cancellation is ALWAYS enforced, regardless
        // of the former feature toggle. A missing ledger is a deployment
        // failure (fail-closed), never an excuse to reuse a revoked IDPAG.
        //
        // Preserve the historical production cutover while DB migrations are
        // staged separately: this change must not enable new production writes.
        $environment = strtolower(trim((string) getenv('SIF_ENV')));
        if (!in_array($environment, ['dev', 'development', 'test'], true)
            && getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED') !== '1'
        ) {
            return;
        }
        try {
            $stmt = $db->prepare(
                "SELECT ID FROM payment_link_source_block
                 WHERE SOURCE_TYPE IN ('CURS', 'USOC_ALUMNE')
                   AND SOURCE_ID = ? AND IDPAG = ?
                 LIMIT 1"
            );
            if ($stmt === false || $stmt->execute([(string) $idInsc, $idpag]) !== true) {
                throw SifException::unavailable('Course payment source-block lookup unavailable');
            }
            $blockId = $stmt->fetchColumn();
            if ($blockId === false) {
                // An absent revocation is safe only after a successful read.
                // SQLSTATE NULL/unknown is not evidence that the link is usable.
                if (!in_array($stmt->errorCode(), ['00000', '02000'], true)) {
                    throw SifException::unavailable('Course payment source-block lookup unavailable');
                }
                return;
            }
        } catch (\PDOException $exception) {
            throw SifException::unavailable('Course payment source-block lookup unavailable');
        }
        throw PaymentLinkRevocationNotice::denied((string) $blockId);
    }
}
