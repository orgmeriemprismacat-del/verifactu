<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/** Read-only proof of the student leg; an entity receipt never proves this notice. */
final class UsocStudentPaymentNoticeVerifier
{
    public function assertMatches(\PDO $db, array $row, array $payload): void
    {
        self::assertPayload($payload);
        $order = $payload['ds_order'] ?? null;
        $id = $payload['inscription_id'] ?? null;
        $idpag = $payload['idpag'] ?? null;
        if (!is_string($order) || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || !is_int($id) || $id < 1 || !is_int($idpag) || $idpag < 1) {
            throw SifException::conflict('USOC notice lacks canonical source identity');
        }
        $stmt = $db->prepare('SELECT * FROM redsys_payment_intent WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ?');
        $stmt->execute([$order, $order]);
        $intent = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$intent || $intent['SOURCE_TYPE'] !== 'USOC_ALUMNE'
            || (string) $intent['SOURCE_ID'] !== (string) $id
            || (string) $intent['IDPAG'] !== (string) $idpag
            || $intent['CURRENCY'] !== 'EUR' || $intent['STATUS'] !== 'PENDING'
            || $intent['EXPECTED_AMOUNT']!==$payload['payment_amount']) {
            throw SifException::conflict('USOC notice does not match its bank intent');
        }
        $snapshot = json_decode((string) $intent['SNAPSHOT_JSON'], true);
        if (!is_array($snapshot)) throw SifException::conflict('USOC notice intent snapshot is invalid');
        (new UsocIntentSnapshotValidator())->validateFrozenForEmission($snapshot);
        if ((string) $snapshot['inscription']['ID'] !== (string) $id
            || (string) $snapshot['payment']['idpag'] !== (string) $idpag
            || trim((string) $snapshot['inscription']['CURS']) !== ($payload['course_code'] ?? null)
            || trim((string) $snapshot['course']['NOM_CURS']) !== ($payload['course_title'] ?? null)
            || !hash_equals(
                hash('sha256', CoursePaymentBillingRecipient::fromSnapshot($snapshot)['email']),
                strtolower((string) ($row['RECIPIENT_HASH'] ?? ''))
            )) {
            throw SifException::conflict('USOC notice differs from frozen enrollment');
        }
        $uuid = $row['UUID_FACTURA'] ?? '';
        if(isset($snapshot['payment']['uc004_student_collection'])){
            $p=$snapshot['payment'];$paid=DecimalAmount::cents($p['paid_before'])+DecimalAmount::cents($p['amount']);
            if(($payload['student_installment_version']??null)!=='UC004_V7'||$p['before_payment_invoice_uuid']!==$uuid
                ||DecimalAmount::cents($payload['projected_payment'])!==$paid)
                throw SifException::conflict('UC004 USOC notice differs from original student collection');
            $account=\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::snapshot($db,$uuid);
            Uc004MultilineUsocQuota::assertCardBinding($db,$account,$id,$snapshot);
            Uc004MultilineMemberAccount::receiptLot($db,$account,$row['UUID_PAYMENT']??'',$id,DecimalAmount::cents($p['amount']));
            $invoice=InvoicePaymentLinkService::one($db,'SELECT NUM_VISIBLE FROM factura WHERE UUID_FACTURA=?',[$uuid]);
            if(($invoice['NUM_VISIBLE']??null)!==($payload['num_visible']??null))
                throw SifException::conflict('UC004 USOC notice fiscal identity changed');
            return;
        }
        if(array_key_exists('student_installment',$snapshot)){
            $marker=$snapshot['student_installment'];
            $paid=$marker['before_cents']+DecimalAmount::cents($snapshot['payment']['amount']);
            if(($payload['student_installment_version']??null)!=='UC019A_V1'
                ||DecimalAmount::cents($payload['projected_payment'])!==$paid)
                throw SifException::conflict('USOC notice must use original installment balance');
            $ledger=ManualUsocStudentInstallment::ledger($db,$id,$idpag,'10.00',false,true);
            $index=array_search($uuid,$ledger['invoices'],true);
            $stmt=$db->prepare('SELECT IDEMPOTENCY_KEY,NUM_VISIBLE,TOTAL FROM factura WHERE UUID_FACTURA=?');
            $stmt->execute([$uuid]);$invoice=$stmt->fetch(\PDO::FETCH_ASSOC);
            if($index===false||$ledger['payments'][$index]!==($row['UUID_PAYMENT']??null)||!$invoice
                ||$invoice['IDEMPOTENCY_KEY']!==ManualUsocStudentInstallment::cardKey($idpag,$marker['before_cents'],$order)
                ||$invoice['NUM_VISIBLE']!==($payload['num_visible']??null)||$invoice['TOTAL']!==$payload['payment_amount'])
                throw SifException::conflict('USOC notice is not attributed to the original installment');
            return;
        }
        if(array_key_exists('student_installment_version',$payload))throw SifException::conflict('USOC notice installment marker without original intent');
        $stmt = $db->prepare('SELECT c.STUDENT_AMOUNT, c.ENTITY_AMOUNT, c.STATUS, f.TOTAL, f.NUM_VISIBLE, f.IDEMPOTENCY_KEY
            FROM usoc_financing_case c JOIN factura f ON f.UUID_FACTURA=c.UUID_STUDENT_INVOICE
            WHERE c.ID_INSC=? AND c.IDPAG=? AND c.UUID_STUDENT_INVOICE=?');
        $stmt->execute([$id, $idpag, $uuid]);
        $cases = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($cases) !== 1 || !self::ten($cases[0]['STUDENT_AMOUNT']) || !self::ten($cases[0]['TOTAL'])
            || !in_array($cases[0]['STATUS'], ['PENDING_ENTITY_INVOICE','ENTITY_INVOICED','ENTITY_PARTIAL','FINANCING_RECONCILED'], true)
            || $cases[0]['ENTITY_AMOUNT'] !== $snapshot['usoc']['entity_amount']
            || $cases[0]['NUM_VISIBLE'] !== ($payload['num_visible'] ?? null)
            || $cases[0]['IDEMPOTENCY_KEY'] !== 'REDSYS|USOC_ALUMNE|IDPAG:' . $idpag . '|ORDER:' . $order) {
            throw SifException::conflict('USOC notice is not attributed to its student invoice');
        }
        (new \Prisma\Sif\Repository\UsocStudentInvoiceLinkRepository())->assertMatches($db, $uuid, $id, $idpag, '10.00');
        $stmt = $db->prepare('SELECT UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=?');
        $stmt->execute([$row['UUID_PAYMENT'] ?? '']);
        $allocations = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($allocations) !== 1 || $allocations[0]['UUID_FACTURA'] !== $uuid
            || !self::ten($allocations[0]['IMPORT_ASSIGNAT'])
            || !in_array($allocations[0]['TIPUS_ASSIGNACIO'], ['PAYMENT','INVOICE_PAYMENT'], true)) {
            throw SifException::conflict('USOC notice does not own the confirmed student allocation');
        }
        // The common COURSE worker checks CHARGE/CONFIRMED/REDSYS, exact order,
        // amount, IDPAG and outbox correlation before entering this branch.
    }

    public static function assertPayload(array $payload): void
    {
        if (($payload['source_type'] ?? null) !== 'USOC_ALUMNE'
            || ($payload['recipient_resolution'] ?? null) !== CoursePaymentBillingRecipient::RESOLUTION
            || !in_array($payload['payment_status']??null,['PAID','PARTIALLY_PAID'],true)) {
            throw SifException::conflict('USOC notice must describe the paid student share');
        }
        if(array_key_exists('student_installment_version',$payload)){
            if(!in_array($payload['student_installment_version'],['UC019A_V1','UC004_V7'],true)||($payload['contract_total']??null)!=='10.00')
                throw SifException::conflict('Invalid USOC student notice installment version');
            $amount=DecimalAmount::cents($payload['payment_amount']??null);
            $paid=DecimalAmount::cents($payload['projected_payment']??null);
            $remaining=DecimalAmount::cents($payload['remaining_after']??null);
            if($amount<=0||$paid<$amount||$paid>1000||$remaining!==1000-$paid
                ||$payload['payment_amount']!==($payload['confirmed_amount']??null)
                ||($paid===1000?'PAID':'PARTIALLY_PAID')!==$payload['payment_status'])
                throw SifException::conflict('USOC notice does not conserve student balance');
            return;
        }
        if($payload['payment_status']!=='PAID'||($payload['remaining_after']??null)!=='0.00')
            throw SifException::conflict('Original student share notice must be paid in full');
        foreach (['payment_amount','confirmed_amount','projected_payment','contract_total'] as $field) {
            if (($payload[$field] ?? null) !== '10.00') {
                throw SifException::conflict('USOC notice cannot describe an entity or whole-course balance');
            }
        }
    }

    private static function ten(mixed $value): bool
    {
        if (!is_string($value) && !is_int($value)) return false;
        try { return DecimalAmount::cents($value) === 1000; }
        catch (\InvalidArgumentException) { return false; }
    }
}

