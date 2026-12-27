<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\StrictMoneyCents;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

/** FAC-028 read-only adapter for original shared checkout.
 * No contact change, invitation rotation, receipt, allocation or fiscal write.
 * A school takeover has its own payable scope and is never bypassed here. */
final class DebtClaimDefaulterSharedScope
{
    private static function query(PDO $pdo,string $sql,array $args): \PDOStatement
    {
        $q=$pdo->prepare($sql);
        if (!$q || !$q->execute($args)) throw new \DomainException('Shared defaulter scope unavailable');
        return $q;
    }

    public static function source(string $type): ?string
    {
        return match($type) {'G'=>'GRUP','P'=>'PACK',default=>null};
    }

    /** Must be acquired before per-enrollment OTP/CURS locks, then WEB rows. */
    public static function lockNames(PDO $web,int $id): array
    {
        $r=self::query($web,'SELECT TIPUS_INSC,IDPAG FROM inscripcions WHERE ID=? LIMIT 2',[$id])->fetchAll(PDO::FETCH_ASSOC);
        if (count($r)!==1) throw new \DomainException('Shared defaulter source unavailable');
        $source=self::source((string)$r[0]['TIPUS_INSC']);
        $order=(int)$r[0]['IDPAG'];
        return [$source,$order,$source===null?[]:[GroupedPaymentInvitationPolicy::lockName($source,$order)]];
    }

    /** Bound to the current enrollment and payment order, not to an email.
     * Existing individual/entity claims retain their original canonical hash.
     * A changed claim payer needs review rather than silently migrating it. */
    public static function identity(int $id,int $order,string $type,string $entity): array
    {
        if (trim($entity)!=='') return ['ENTITY',hash('sha256','ENTITY|'.strtoupper(trim($entity)))];
        $source=self::source($type);
        return $source===null?['INDIVIDUAL',hash('sha256','INSC|'.$id)]
            :[$source==='GRUP'?'GROUP':'PACK',hash('sha256',$source.'|'.$order)];
    }

    /** Obtain the existing INTRA reader only for an entity; keep its shared
     * row locks until the enclosing preview/notice transaction finishes. */
    public static function openEntityMandate(?PDO &$intra,?\Closure $open): PDO
    {
        if ($intra!==null) return $intra;
        if ($open===null) throw new \DomainException('Shared entity mandate unavailable');
        $pdo=$open();
        if (!$pdo instanceof PDO || $pdo->inTransaction() || !$pdo->getAttribute(PDO::ATTR_AUTOCOMMIT)
            || self::query($pdo,'SELECT DATABASE()',[])->fetchColumn()!=='intra_dev' || !$pdo->beginTransaction())
            throw new \DomainException('Shared entity mandate unavailable');
        return $intra=$pdo;
    }

    /** Pure binding used only after the two current authority reads. */
    public static function validateEntityMandate(string $entity,string $source,array $contact,array $mandate): array
    {
        $mail=strtolower(trim((string)($mandate['CORREU']??'')));
        $name=trim((string)($mandate['NOM']??'').' '.(string)($mandate['COGNOMS']??''));
        if ($entity==='' || !in_array($source,['GRUP','PACK'],true)
            || ($source==='PACK' && trim((string)($contact['uuid']??''))==='')
            || strtoupper(trim((string)($mandate['CIF']??'')))!==$entity
            || trim((string)($mandate['ID_RESP']??''))==='' || !is_string($mandate['DATAI']??null)
            || !filter_var($mail,FILTER_VALIDATE_EMAIL) || $name===''
            || !is_string($contact['email_hash']??null) || !is_string($contact['scope_hash']??null)
            || !hash_equals($contact['email_hash'],hash('sha256',$mail)))
            throw new \DomainException('Shared entity recipient differs from authorized invitation');
        $contact['name']=$name;
        $contact['greeting']=trim((string)($mandate['NOM']??''));
        $scopeHash=hash('sha256',json_encode([$contact['scope_hash'],$entity,(string)$mandate['ID_RESP'],
            $mandate['DATAI'],$mandate['DATAF']??null,hash('sha256',$name)],JSON_THROW_ON_ERROR));
        // Scope hash is intentionally state-sensitive for reminders/OTP.
        // FINAL suspends 1 -> M without changing the commercial authority.
        // Freeze the same mandate and generation separately from that state.
        $authorityHash=hash('sha256',json_encode([$entity,$source,$contact['id_insc']??null,
            $contact['uuid']??null,$contact['version']??null,hash('sha256',(string)($contact['document']??'')),
            $contact['email_hash'],(string)$mandate['ID_RESP'],$mandate['DATAI'],$mandate['DATAF']??null,
            hash('sha256',$name),hash('sha256',$contact['greeting'])],JSON_THROW_ON_ERROR));
        return [$contact,$scopeHash,$authorityHash];
    }

    /** Shared original entity mandate reader used under the caller's INTRA
     * transaction and grouped checkout locks. No payer or invitation writes. */
    public static function readEntityMandate(PDO $db,PDO $web,?PDO $intra,string $entity,string $source,array $contact): array
    {
        if ($intra===null || $intra===$db || $intra===$web || !$intra->inTransaction()
            || self::query($intra,'SELECT DATABASE()',[])->fetchColumn()!=='intra_dev'
            || ($source==='PACK' && $contact['uuid']===''))
            throw new \DomainException('Shared entity mandate unavailable');
        $mandates=self::query($intra,'SELECT e.CIF,e.ID_RESP,r.NOM,r.COGNOMS,r.CORREU,r.DATAI,r.DATAF
            FROM entitats AS e INNER JOIN entitats_resp AS r ON r.ID_RESP=e.ID_RESP
            WHERE e.CIF=? AND r.DATAI<=CURRENT_TIMESTAMP AND (r.DATAF>=CURRENT_TIMESTAMP OR r.DATAF IS NULL)
            LIMIT 2 FOR SHARE',[$entity])->fetchAll(PDO::FETCH_ASSOC);
        if (count($mandates)!==1) throw new \DomainException('Shared entity mandate ambiguous');
        return self::validateEntityMandate($entity,$source,$contact,$mandates[0]);
    }

    /** The caller owns the group invitation lock and WEB transaction.
     * Validate all members, not just the selected debtor, and require the
     * canonical proof of paid amounts if there are any shared receipts. */
    public static function read(PDO $db,PDO $web,int $id,int $order,string $source,?PDO $intra=null): array
    {
        HistoricalPaymentAccess::assertCanonicalGates($source,true);
        if (!$web->inTransaction() || $db->inTransaction() || $order<=0)
            throw new \DomainException('Shared scope locks unavailable');
        $members=self::query($web,'SELECT ID,TIPUS_INSC,ENTITAT,`INSC CURS`,A_PAGAR,PAGAMENT
            FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 2001 FOR UPDATE',[$order])->fetchAll(PDO::FETCH_ASSOC);
        $scope=HistoricalPaymentAccess::scope($members,'pagaments');
        if ($scope['source']!==$source) throw new \DomainException('Shared source changed');
        $targets=[];$found=false;$entity=null;
        foreach ($members as $m) {
            $memberEntity=strtoupper(trim((string)$m['ENTITAT']));
            $entity??=$memberEntity;
            if ($entity!==$memberEntity || !in_array((string)$m['INSC CURS'],['0','1','M'],true))
                throw new \DomainException('Mixed entity or historical shared members require review');
            $member=(int)$m['ID'];
            $found=$found||$member===$id;
            $cap=StrictMoneyCents::parse((string)$m['A_PAGAR']);
            $paid=StrictMoneyCents::parse((string)$m['PAGAMENT']);
            if ($cap<=0||$paid<0||$paid>$cap) throw new \DomainException('Invalid shared WEB balance');
            $targets[$member]=['cap'=>$cap,'paid'=>$paid];
        }
        if (!$found) throw new \DomainException('Shared enrollment left scope');
        // Current generation only. No implicit rotation/reissue, never bypass
        // revocation or the group school payer takeover guard.
        $event=GroupedPaymentInvitationPolicy::current($db,$source,$order);
        $version=GroupedPaymentInvitationPolicy::version($event);
        if ($version===0) throw new \DomainException('Shared invitation has not been explicitly issued');
        $contact=GroupedPaymentAccessIdentity::contact($db,$web,['source'=>$source,'idpag'=>$order,'version'=>$version]);
        $url=GroupedPaymentInvitationPolicy::currentNoticeUrl($db,$web,$source,$order,$event);
        $scopeHash=$contact['scope_hash'];
        if ($entity!==null && $entity!=='') {
            // The original entity recipient comes from the current CIF
            // responsibility interval, not from any student in the family.
            // Retain the canonical invitation and require the SAME contact.
            // An entity PACK must have an explicit Secretary authorization.
            [$contact,$scopeHash]=self::readEntityMandate($db,$web,$intra,$entity,$source,$contact);
        }
        if (!$db->beginTransaction()) throw new \DomainException('Shared ledger review unavailable');
        try {
            $relations=[];
            foreach (array_keys($targets) as $member) $relations[]=['source_type'=>'INSCRIPCIO','source_id'=>$member];
            (new EnrollmentPaymentFlowLockRepository())->lockRelations($db,$relations);
            if ((new RedsysPaymentIntentRepository())->findUnnotifiedByIdpag($db,$source,$order,true,true)!==[])
                throw new \DomainException('Shared receipt pending');
            $receipts=self::query($db,"SELECT UUID_PAYMENT FROM payment_transaction
                WHERE IDPAG=? AND ESTAT='CONFIRMED' ORDER BY UUID_PAYMENT LIMIT 1001 FOR UPDATE",[$order])->fetchAll(PDO::FETCH_COLUMN);
            if (count($receipts)>1000) throw new \DomainException('Shared receipt scope too large');
            if ($receipts===[]) {
                foreach ($targets as $member=>$target) {
                    if ($target['paid']!==0 || self::query($db,'SELECT COUNT(*) FROM enrollment_fund_movement WHERE ID_INSC_DESTI=? OR ID_INSC_ORIGEN=?',[$member,$member])->fetchColumn()>0)
                        throw new \DomainException('Shared paid amount lacks ledger');
                }
            } else {
                // All receipts must belong to one canonical operation and
                // the existing projection must verify every allocation/lot.
                $operations=self::query($db,"SELECT DISTINCT fm.UUID_OPERATION FROM enrollment_fund_movement fm
                    JOIN payment_transaction p ON p.UUID_PAYMENT=fm.UUID_PAYMENT
                    WHERE p.IDPAG=? AND p.ESTAT='CONFIRMED' LIMIT 2",[$order])->fetchAll(PDO::FETCH_COLUMN);
                if (count($operations)!==1 || !is_string($operations[0])) throw new \DomainException('Shared receipt family ambiguous');
                $verified=(new SharedReceiptLegacyProjectionService())->readDebtFamily($db,$operations[0],$receipts[0],$source,$order);
                ksort($verified,SORT_NUMERIC); ksort($targets,SORT_NUMERIC);
                if ($verified!==$targets) throw new \DomainException('Shared WEB and SIF amounts differ');
                foreach ($receipts as $receipt) {
                    if (!(int)self::query($db,'SELECT COUNT(*) FROM enrollment_fund_movement WHERE UUID_OPERATION=? AND UUID_PAYMENT=?',[$operations[0],$receipt])->fetchColumn())
                        throw new \DomainException('Shared receipt missing allocation');
                }
            }
        } finally { if ($db->inTransaction()) $db->rollBack(); }
        return ['contact'=>$contact,'url'=>$url,'scope_hash'=>$scopeHash,'source'=>$source,'order'=>$order];
    }
    /** Reconcile an existing receipt AFTER the canonical shared payment
     * projection has succeeded. No new charge, nor second WEB payment writer. */
    public static function reconcile(PDO $db,PDO $web,DebtClaimLifecycleService $lifecycle,array $actor,
        int $id,string $reference,string $amount): array
    {
        $lifecycle->assertReminderDeliveryAccess($actor);
        if (getenv('SIF_ENV')!=='development' || $db===$web || $db->inTransaction() || $web->inTransaction()
            || self::query($db,'SELECT DATABASE()',[])->fetchColumn()!=='sif_dev'
            || self::query($web,'SELECT DATABASE()',[])->fetchColumn()!=='web_dev')
            throw new \DomainException('Shared reconciliation unavailable');
        [$source,$order,$locks]=self::lockNames($web,$id);
        if ($source===null) throw new \DomainException('Not a shared receipt');
        $owned=[];
        try {
            foreach ($locks as $lock) {
                if ((int)self::query($db,'SELECT GET_LOCK(?,3)',[$lock])->fetchColumn()!==1)
                    throw new \DomainException('Shared reconciliation busy');
                $owned[]=$lock;
            }
            if (!$web->beginTransaction() || !$db->beginTransaction()) throw new \DomainException('Shared reconciliation transaction unavailable');
            $members=self::query($web,'SELECT ID,TIPUS_INSC,`INSC CURS`,A_PAGAR,PAGAMENT
                FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 2001 FOR UPDATE',[$order])->fetchAll(PDO::FETCH_ASSOC);
            if (HistoricalPaymentAccess::scope($members,'pagaments')['source']!==$source)
                throw new \DomainException('Shared scope changed');
            $targets=[];$relations=[];
            foreach ($members as $m) {
                if (!in_array((string)$m['INSC CURS'],['0','1','M'],true))
                    throw new \DomainException('Historical shared member requires review');
                $member=(int)$m['ID'];
                $targets[$member]=['cap'=>StrictMoneyCents::parse((string)$m['A_PAGAR']),'paid'=>StrictMoneyCents::parse((string)$m['PAGAMENT'])];
                $relations[]=['source_type'=>'INSCRIPCIO','source_id'=>$member];
            }
            if (!isset($targets[$id])) throw new \DomainException('Selected member left shared scope');
            (new EnrollmentPaymentFlowLockRepository())->lockRelations($db,$relations);
            $receipt=(new \Prisma\Sif\Repository\ClaimPaymentExternalReceiptRepository())->findUnique($db,'BANK_REFERENCE',$reference,true);
            if (!$receipt || $receipt['ESTAT']!=='CONFIRMED' || $receipt['TIPUS_MOVIMENT']!=='CHARGE'
                || (int)$receipt['IDPAG']!==$order || StrictMoneyCents::parse((string)$receipt['IMPORT'])!==StrictMoneyCents::parse($amount))
                throw new \DomainException('Shared confirmed receipt not found');
            $uuid=$receipt['UUID_PAYMENT'];
            $lots=self::query($db,"SELECT DISTINCT UUID_OPERATION,UUID_FACTURA FROM enrollment_fund_movement
                WHERE UUID_PAYMENT=? AND ID_INSC_DESTI=? AND MOVEMENT_TYPE='EXTERNAL_ALLOCATION' LIMIT 2 FOR UPDATE",[$uuid,$id])->fetchAll(PDO::FETCH_ASSOC);
            if (count($lots)!==1 || !$lots[0]['UUID_OPERATION'] || !$lots[0]['UUID_FACTURA'])
                throw new \DomainException('Shared enrollment allocation is ambiguous or missing');
            $verified=(new SharedReceiptLegacyProjectionService())->readDebtFamily($db,$lots[0]['UUID_OPERATION'],$uuid,$source,$order);
            ksort($targets,SORT_NUMERIC); ksort($verified,SORT_NUMERIC);
            if ($verified!==$targets) throw new \DomainException('Shared WEB payment projection must be reconciled in its original circuit first');
            $cents=$verified[$id]['cap']-$verified[$id]['paid'];
            $result=$lifecycle->resolveVerifiedSharedPayment($actor,$id,$uuid,$lots[0]['UUID_FACTURA'],intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT));
            if (!$db->commit()) throw new \DomainException('Shared claim reconciliation commit uncertain');
            return $result+['status'=>'RECONCILED','payment_id'=>$uuid];
        } finally {
            try { if ($db->inTransaction()) $db->rollBack(); }
            finally {
                try { if ($web->inTransaction()) $web->rollBack(); }
                finally { foreach (array_reverse($owned) as $lock) self::query($db,'SELECT RELEASE_LOCK(?)',[$lock]); }
            }
        }
    }

}
