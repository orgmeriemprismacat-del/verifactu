<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/** Source-only fallback when the optional transfer command owner is absent.
 * Reuses existing canonical signed receipt and accounting custody. It never
 * creates approval, consent, a retention decision or a commercial quote. */
final class NativeStudentWalletEvidence
{
    public static function providers():array
    {
        return [
            'protection'=>self::activeObligation(...),
            'ownership_receipt_approval'=>self::managedReceiptCurrent(...),
            'ownership_accounting_receipt_approval'=>AccountingReceiptOwnership::privateApprovalCurrent(...),
        ];
    }

    /** Called only by the canonical receipt readers AFTER they have checked the
     * independent signed source, journal, expiry and revocation. */
    public static function managedReceiptCurrent(PDO $sif,PDO $web,array $scope):bool
    {
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        $managed=$scope['managed_approval']??null;
        $payment=$scope['uuid_payment']??null;$member=$scope['root_enrollment_id']??null;
        return is_array($managed)&&CourseReceiptOwnershipJournal::uuid($payment)
            &&is_int($member)&&$member>0&&$member<=2147483647
            &&CourseReceiptOwnershipJournal::sha($managed['proof_reference_hash']??null)
            &&CourseReceiptOwnershipJournal::sha($managed['proof_hash']??null)
            &&CourseReceiptOwnershipJournal::date($managed['valid_until']??null)
            &&hash_equals($managed['proof_reference_hash'],hash('sha256',CourseReceiptOwnershipSource::reference($payment,$member)));
    }

    /** Active ordinary enrollment only: a full contractual price frozen by
     * the existing CURS_PAYMENT producer, linked to a confirmed charge.
     * WEB price alone is never evidence. All matching confirmed operations
     * must agree; family, retention and missing quotes remain REVIEW. */
    public static function activeObligation(PDO $sif,PDO $web,array $source):array
    {
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        if (!in_array($source['state']??null,['0','1','M'],true)||!is_int($source['price_cents']??null)
            ||$source['price_cents']<=0) return [];
        try {
            if (TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$source['enrollment_id'])!==$source) return [];
        } catch (\DomainException) {return [];}
        $edition=InvoicePaymentLinkService::one($web,'SELECT CURS,`ANY`,MES FROM inscripcions WHERE ID=? FOR UPDATE',[$source['enrollment_id']]);
        if (!is_array($edition)||!preg_match('/^[0-9]{4}$/D',(string)$edition['ANY'])
            ||!preg_match('/^(?:0?[1-9]|1[0-2])$/D',(string)$edition['MES'])) return [];
        $q=$sif->prepare("SELECT o.*,p.IDPAG AS CHARGE_IDPAG,p.IMPORT AS CHARGE_AMOUNT
            FROM commercial_operation o JOIN payment_transaction p ON p.UUID_PAYMENT=o.UUID_PAYMENT
            WHERE o.SOURCE_TYPE='CURS_PAYMENT' AND o.SOURCE_ID LIKE CONCAT(?,CHAR(37))
            AND p.TIPUS_MOVIMENT='CHARGE' AND p.ESTAT='CONFIRMED' ORDER BY o.UUID_OPERATION LIMIT 201 FOR UPDATE");
        if (!$q||!$q->execute(['ID_INSC:'.$source['enrollment_id'].'|IDPAG:'])) throw new \RuntimeException('Wallet contract unavailable');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        return self::verifiedActiveQuote($source,$edition,$rows);
    }

    public static function verifiedActiveQuote(array $source,array $edition,array $rows):array
    {
        if ($rows===[]||count($rows)>200||!in_array($source['state']??null,['0','1','M'],true)
            ||!is_int($source['price_cents']??null)||$source['price_cents']<=0) return [];
        $anchors=[];$expectedEdition=sprintf('%s/%02d',$edition['ANY'],(int)$edition['MES']);
        try {
            foreach ($rows as $row) {
                if (!CourseReceiptOwnershipJournal::uuid($row['UUID_OPERATION']??null)
                    ||!CourseReceiptOwnershipJournal::uuid($row['UUID_PAYMENT']??null)
                    ||($row['OPERATION_TYPE']??null)!=='COURSE_PAYMENT'
                    ||($row['SOURCE_CHANNEL']??null)!=='WEB'||($row['PRODUCT_TYPE']??null)!=='CURS'
                    ||($row['PRODUCT_CODE']??null)!==$edition['CURS']||($row['PRODUCT_EDITION']??null)!==$expectedEdition
                    ||(string)($row['CHARGE_IDPAG']??'')!==(string)$source['idpag']
                    ||!is_string($row['CHARGE_AMOUNT']??null)||($row['SOURCE_TYPE']??null)!=='CURS_PAYMENT'
                    ||isset($anchors[$row['UUID_OPERATION']])) return [];
                $contract=(new CourseCommercialReceiptScope())->resolve($row,$source['enrollment_id'],$source['idpag'],$row['CHARGE_AMOUNT']);
                if (DecimalAmount::cents($contract['contract_total'])!==$source['price_cents']) return [];
                $anchors[$row['UUID_OPERATION']]=$row['UUID_PAYMENT'];
            }
        } catch (SifException|\InvalidArgumentException|\DomainException) {return [];}
        ksort($anchors,SORT_STRING);
        return ['enrollment_id'=>$source['enrollment_id'],'idpag'=>$source['idpag'],'state'=>$source['state'],
            'approved'=>true,'basis'=>'VERIFIED_ACTIVE_OBLIGATION','protected_cents'=>$source['price_cents'],
            'evidence_ref'=>'CURS_PAYMENT:'.hash('sha256',json_encode($anchors,JSON_THROW_ON_ERROR))];
    }
}
