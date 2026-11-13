<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Mail body for staff/resguard/buyer legacy CURS events.
 * No invoice PDF attachment: the single fiscal attachment is sent ONLY by
 * the canonical COURSE_PAYMENT_CONFIRMED mail to the frozen billing contact.
 */
final class CourseLegacyNoticeComposer
{
    /** @return array{ready:bool,to:string,subject:string,text:string,html:string,attachments:array} */
    public function prepare(\PDO $sif, array $row): array
    {
        if (($row['STATUS'] ?? null) !== 'PENDING' && ($row['STATUS'] ?? null) !== 'SENDING') {
            throw SifException::conflict('Legacy internal notice is not pending/sending');
        }
        // Even a late recovery must not resend the historic notices the
        // original WEB callback may already have dispatched before rollout.
        $cutoff=(string)(getenv('SIF_COURSE_LEGACY_NOTICES_START_AT') ?: '');
        if (!CourseLegacyNoticePolicy::validCutoff($cutoff)) {
            throw SifException::forbidden('Original course email cutoff not configured');
        }
        $code=(string)($row['TEMPLATE_CODE']??'');
        $event=CourseLegacyNoticePolicy::eventFor($code);
        $payload=json_decode((string)($row['PAYLOAD_JSON']??''),true);
        if (!is_array($payload) || array_is_list($payload)
            || ($row['TEMPLATE_VERSION']??null)!=='v1'
            || ($payload['source']??null)!=='SIGNED_REDSYS_SIF'
            || ($payload['event']??null)!==$event
            || ($row['CORRELATION_ID']??null)!=='REDSYS|'.($payload['ds_order']??'')
            || ($row['IDEMPOTENCY_KEY']??null)!==CourseLegacyNoticePolicy::key($code,(string)($payload['ds_order']??''))
            || ($payload['recipient_role']??null)!==($row['RECIPIENT_TYPE']??null)) {
            throw SifException::conflict('Course legacy notice identity differs');
        }
        $order=(string)$payload['ds_order'];
        if ($event==='ACCEPTED') {
            $info=$this->accepted($sif,$row,$payload,$order,$cutoff);
        } else {
            $info=$this->denied($sif,$row,$payload,$order,$cutoff);
        }
        $recipient=CourseLegacyNoticePolicy::recipient($code,$info['snapshot']);
        if (!hash_equals((string)$row['RECIPIENT_HASH'],hash('sha256',$recipient['email']))
            || ($row['RECIPIENT_TYPE']??null)!==$recipient['type']) {
            throw SifException::conflict('Course legacy notice recipient changed');
        }

        $title=trim((string)($info['course_title']??''));
        if ($title==='' || strlen($title)>250 || strpbrk($title,"\r\n\0")!==false) {
            throw SifException::conflict('Frozen course title cannot be used in notice');
        }
        $amount=(string)$info['amount'];
        $role=(string)$recipient['type'];
        $subject=$event==='ACCEPTED'
            ? 'Pagament TPV · '.$role.' · PrisMa · '.$order
            : 'Pagament denegat · '.$role.' · PrisMa · '.$order;
        if (str_starts_with($code,'COURSE_TPV_DENEGAT_')) {
            $text="Avís: {$role}.\nHem rebut un resultat de pagament denegat per al curs «{$title}».\n"
                ."Comanda: {$order}\nImport intentat: {$amount} €\n"
                ."No consta cap cobrament confirmat d'aquest intent. "
                ."Per continuar, revisa el teu mitjà de pagament o contacta amb Secretaria.\n\nPrisMa";
        } else {
            $number=(string)$info['invoice'];
            if ($number==='' || strlen($number)>80 || strpbrk($number,"\r\n\0")!==false) {
                throw SifException::conflict('Fiscal receipt number invalid');
            }
            $summary=$info['payment_status']==='PAID' ? 'Pagament complet'
                : 'Pagament parcial';
            $text="Avís intern: {$role}.\nPagament TPV confirmat a PrisMa.\nComanda: {$order}\n"
                ."Curs: {$title}\nImport cobrat: {$amount} €\n"
                ."Factura: {$number}\nEstat després del cobrament: {$summary}\n";
            if ($code==='COURSE_TPV_MOROSITAT') {
                $text.="L'import pendent d'aquesta inscripció ha quedat liquidat.\n";
            }
            $text.="\nAquest avís és informatiu. La factura fiscal amb PDF correspon "
                ."al circuit únic del destinatari de facturació. No repetir cobraments.\n\nPrisMa";
        }
        $html='<p>'.nl2br(htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'),false).'</p>';
        if ($event === 'ACCEPTED' && $code === 'COURSE_TPV_RESGUARD') {
            // The original sent the same payment confirmation to Resguard.
            // Match the corporate format without sharing the fiscal PDF.
            $notes = [
                'Còpia interna per al Departament de Gestió de PrisMa.',
                $info['payment_status'] === 'PAID'
                    ? 'Després d’aquest cobrament, el curs constava pagat en la seva totalitat.'
                    : 'Aquest pagament és parcial; pot quedar una quantitat pendent.',
                'La factura fiscal en PDF es comunica únicament al destinatari fiscal autoritzat.',
            ];
            $rendered = PrismaPaymentEmailTemplate::compose(
                '',
                'Hem rebut correctament el pagament de la matrícula del curs ',
                $title,
                '.',
                [
                    'N. de comanda' => $order,
                    'Concepte' => $title,
                    'Import' => PrismaPaymentEmailTemplate::euros($amount),
                    'Resultat' => 'Acceptat',
                    'Factura' => $number,
                ],
                $notes,
                false
            );
            $text = $rendered['text'];
            $html = $rendered['html'];
            $subject = PrismaPaymentEmailTemplate::courseSubject($title, $order) . ' | Resguard';
        }
        return [
            'ready'=>true, 'to'=>$recipient['email'],'subject'=>$subject,
            'text'=>$text,'html'=>$html,'attachments'=>[],
        ];
    }

    /** @return array<string,mixed> */
    private function accepted(\PDO $sif,array $row,array $payload,string $order,string $cutoff): array
    {
        $src=$this->one($sif,
            "SELECT UUID_NOTIFICATION, IDEMPOTENCY_KEY, TEMPLATE_CODE, STATUS,
                    CREATED_AT, PAYLOAD_JSON, RECIPIENT_HASH, UUID_FACTURA, UUID_PAYMENT
             FROM notification_outbox WHERE UUID_NOTIFICATION = ?",
            [$payload['source_notification_uuid']??null]);
        $bank=$this->one($sif,
            "SELECT i.IDPAG, i.SOURCE_TYPE, i.SOURCE_ID, i.SNAPSHOT_JSON,
                    i.CREATED_AT AS INTENT_CREATED_AT, i.EXPECTED_AMOUNT, n.STATUS AS BANK_STATUS,
                    n.SIGNATURE_VALID, n.RESPONSE_CODE, n.IMPORT AS BANK_AMOUNT,
                    l.UUID_FACTURA AS LINK_INVOICE, l.UUID_PAYMENT AS LINK_PAYMENT,
                    p.ESTAT AS CHARGE_STATUS, p.TIPUS_MOVIMENT, p.IMPORT AS CHARGE_AMOUNT,
                    p.DS_ORDER AS CHARGE_ORDER, p.IDPAG AS CHARGE_IDPAG,
                    f.ESTAT_FACTURA, f.NUM_VISIBLE
             FROM redsys_payment_intent i
             JOIN redsys_notifications n ON n.DS_ORDER = i.DS_ORDER
                 AND BINARY n.DS_ORDER = BINARY i.DS_ORDER
             JOIN course_payment_fiscal_link l ON l.DS_ORDER = i.DS_ORDER
                 AND BINARY l.DS_ORDER = BINARY i.DS_ORDER
             JOIN payment_transaction p ON p.UUID_PAYMENT = l.UUID_PAYMENT
             JOIN factura f ON f.UUID_FACTURA = l.UUID_FACTURA
             WHERE i.DS_ORDER = ? AND BINARY i.DS_ORDER = BINARY ?",
            [$order,$order]);
        $original=is_array($src)?json_decode((string)($src['PAYLOAD_JSON']??''),true):null;
        $snapshot=is_array($bank)?json_decode((string)($bank['SNAPSHOT_JSON']??''),true):null;
        if (!is_array($original) || !is_array($snapshot)
            || !CourseLegacyNoticePolicy::createdAfterCutoff($src['CREATED_AT']??null,$cutoff)
            || !CourseLegacyNoticePolicy::createdAfterCutoff($bank['INTENT_CREATED_AT']??null,$cutoff)
            || ($src['TEMPLATE_CODE']??null)!=='COURSE_PAYMENT_CONFIRMED'
            || !in_array(($src['STATUS']??null),['PENDING','SENDING','SENT','FAILED'],true)
            || ($src['IDEMPOTENCY_KEY']??null)!=='NOTIFY|COURSE_PAYMENT_CONFIRMED|ORDER:'.$order
            || !in_array(($original['source_type']??null),['CURS','USOC_ALUMNE'],true)
            || ($original['ds_order']??null)!==$order
            || ($bank['SOURCE_TYPE']??null)!=='CURS'
            || ($bank['BANK_STATUS']??null)!=='VALIDATED'
            || (int)($bank['SIGNATURE_VALID']??0)!==1
            || !ctype_digit((string)($bank['RESPONSE_CODE']??''))
            || (int)$bank['RESPONSE_CODE']>99
            || ($bank['CHARGE_STATUS']??null)!=='CONFIRMED'
            || ($bank['TIPUS_MOVIMENT']??null)!=='CHARGE'
            || ($bank['CHARGE_ORDER']??null)!==$order
            || (string)($bank['CHARGE_IDPAG']??'')!==(string)($bank['IDPAG']??'')
            || ($bank['ESTAT_FACTURA']??null)!=='ISSUED'
            || ($src['UUID_FACTURA']??null)!==($row['UUID_FACTURA']??null)
            || ($src['UUID_PAYMENT']??null)!==($row['UUID_PAYMENT']??null)
            || ($src['UUID_FACTURA']??null)!==($bank['LINK_INVOICE']??null)
            || ($src['UUID_PAYMENT']??null)!==($bank['LINK_PAYMENT']??null)
            || ($original['num_visible']??null)!==($bank['NUM_VISIBLE']??null)
            || (string)($original['idpag']??'')!==(string)($bank['IDPAG']??'')
            || (string)($original['inscription_id']??'')!==(string)($bank['SOURCE_ID']??'')
            || (string)($bank['SOURCE_ID']??'')!==(string)($snapshot['inscription']['ID']??'')
            || (string)($bank['IDPAG']??'')!==(string)($snapshot['payment']['idpag']??'')
            || CourseLegacyNoticePolicy::cents($original['payment_amount']??null)
                !==CourseLegacyNoticePolicy::cents($bank['CHARGE_AMOUNT']??null)
            || CourseLegacyNoticePolicy::cents($original['payment_amount']??null)
                !==CourseLegacyNoticePolicy::cents($bank['BANK_AMOUNT']??null)
            || CourseLegacyNoticePolicy::cents($bank['EXPECTED_AMOUNT']??null) <= 0
            || CourseLegacyNoticePolicy::cents($bank['EXPECTED_AMOUNT']??null)
                !==CourseLegacyNoticePolicy::cents($bank['BANK_AMOUNT']??null)
        ) {
            throw SifException::conflict('Original committed course receipt cannot authorize internal email');
        }
        CoursePaymentBillingRecipient::resolveFromSif(
            $sif,$original,(string)$src['RECIPIENT_HASH']
        );
        if (!$this->one($sif,
            'SELECT UUID_FACTURA FROM payment_allocation
             WHERE UUID_FACTURA = ? AND UUID_PAYMENT = ? LIMIT 1',
            [(string)$row['UUID_FACTURA'],(string)$row['UUID_PAYMENT']])) {
            throw SifException::conflict('Course internal notice original allocation missing');
        }
        if (($row['TEMPLATE_CODE']??null)==='COURSE_TPV_MOROSITAT'
            && !CourseLegacyNoticePolicy::debtPaid($snapshot,$original)) {
            throw SifException::conflict('Morosity mail without frozen final debt evidence');
        }
        return [
            'snapshot'=>$snapshot,
            'course_title'=>$original['course_title']??null,
            'amount'=>$original['payment_amount']??null,
            'invoice'=>$bank['NUM_VISIBLE']??null,
            'payment_status'=>$original['payment_status']??null,
        ];
    }

    /** @return array<string,mixed> */
    private function denied(\PDO $sif,array $row,array $payload,string $order,string $cutoff): array
    {
        if (($row['UUID_FACTURA']??null)!==null
            || ($row['UUID_PAYMENT']??null)!==null
            || !is_int($payload['source_bank_id']??null)) {
            throw SifException::conflict('Denied attempt must not own fiscal invoice/payment');
        }
        $bank=$this->one($sif,
            "SELECT n.ID, n.STATUS, n.SIGNATURE_VALID, n.RESPONSE_CODE,
                    n.IMPORT, i.IDPAG, i.SOURCE_TYPE, i.SOURCE_ID,
                    i.EXPECTED_AMOUNT, i.SNAPSHOT_JSON,
                    i.CREATED_AT AS INTENT_CREATED_AT,
                    (SELECT COUNT(*) FROM payment_transaction p
                     WHERE p.DS_ORDER = n.DS_ORDER) AS PAYMENTS,
                    (SELECT COUNT(*) FROM course_payment_fiscal_link l
                     WHERE l.DS_ORDER = n.DS_ORDER) AS LINKS
             FROM redsys_notifications n
             JOIN redsys_payment_intent i ON i.DS_ORDER = n.DS_ORDER
                 AND BINARY i.DS_ORDER = BINARY n.DS_ORDER
             WHERE n.DS_ORDER = ? AND BINARY n.DS_ORDER = BINARY ?",
            [$order,$order]);
        $snapshot=is_array($bank)?json_decode((string)($bank['SNAPSHOT_JSON']??''),true):null;
        $response=(string)($bank['RESPONSE_CODE']??'');
        if (!is_array($snapshot)
            || !CourseLegacyNoticePolicy::createdAfterCutoff($bank['INTENT_CREATED_AT']??null,$cutoff)
            || (int)($bank['ID']??0)!==$payload['source_bank_id']
            || ($bank['STATUS']??null)!=='ERROR'
            || (int)($bank['SIGNATURE_VALID']??0)!==1
            || !ctype_digit($response) || (int)$response<100 || (int)$response>9999
            || (int)($bank['PAYMENTS']??-1)!==0
            || (int)($bank['LINKS']??-1)!==0
            || ($bank['SOURCE_TYPE']??null)!=='CURS'
            || (string)($bank['SOURCE_ID']??'')!==(string)($snapshot['inscription']['ID']??'')
            || (string)($bank['IDPAG']??'')!==(string)($snapshot['payment']['idpag']??'')
            || CourseLegacyNoticePolicy::cents($bank['EXPECTED_AMOUNT']??null) <= 0
            || CourseLegacyNoticePolicy::cents($bank['EXPECTED_AMOUNT']??null)
                !==CourseLegacyNoticePolicy::cents($bank['IMPORT']??null)
            || CourseLegacyNoticePolicy::cents($bank['EXPECTED_AMOUNT']??null)
                !==CourseLegacyNoticePolicy::cents($snapshot['payment']['amount']??null)) {
            throw SifException::conflict('Signed declined course attempt changed before SMTP');
        }
        return [
            'snapshot'=>$snapshot,
            'course_title'=>$snapshot['course']['NOM_CURS']??null,
            'amount'=>$snapshot['payment']['amount']??null,
        ];
    }

    /** @return array<string,mixed>|null */
    private function one(\PDO $db,string $sql,array $args): ?array
    {
        $stmt=$db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || !$stmt->execute($args)) {
            throw SifException::unavailable('Legacy course notice source unavailable');
        }
        $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || !in_array($stmt->errorCode(),['00000','02000'],true)
            || count($rows)>1) {
            throw SifException::conflict('Legacy course notice source ambiguous');
        }
        return $rows[0]??null;
    }
}
