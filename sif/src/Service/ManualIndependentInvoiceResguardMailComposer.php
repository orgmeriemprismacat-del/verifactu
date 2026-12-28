<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\StrictMoneyCents;
use Prisma\Sif\Exception\SifException;

/**
 * Rebuilds the internal resguard from committed SIF identities, never from
 * a browser-supplied address, PDF path, invoice total or recipient.
 * The existing worker rechecks the prepared message after SMTP claim.
 */
final class ManualIndependentInvoiceResguardMailComposer
{
    public function prepare(PDO $sif, array $row, string $documentRoot): array
    {
        $isOptional = ($row['TEMPLATE_CODE'] ?? null) === ManualIndependentInvoiceNotice::OPTIONAL_TEMPLATE;
        $code = $isOptional ? ManualIndependentInvoiceNotice::OPTIONAL_TEMPLATE : ManualIndependentInvoiceNotice::TEMPLATE;
        if (($row['TEMPLATE_CODE'] ?? null) !== $code
            || !in_array($row['TEMPLATE_VERSION']??null,$isOptional?[ManualIndependentInvoiceNotice::VERSION,ManualIndependentInvoiceNotice::LEGACY_OPTIONAL_VERSION,ManualIndependentInvoiceNotice::LEGACY_DETAILED_OPTIONAL_VERSION,ManualIndependentInvoiceNotice::OPTIONAL_VERSION]:[ManualIndependentInvoiceNotice::VERSION],true)
            || !in_array($row['RECIPIENT_TYPE'] ?? null,
                $isOptional ? ['FISCAL_CONTACT', 'GESTIO'] : ['GESTIO_RESGUARD'], true)
            || !in_array($row['STATUS'] ?? null, ['PENDING', 'SENDING'], true)) {
            throw SifException::conflict('Untrusted manual invoice mail notice');
        }
        try {
            $payload = json_decode((string) ($row['PAYLOAD_JSON'] ?? ''), true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('Invalid manual invoice resguard payload');
        }
        $required = ['command_id','invoice_uuid','payment_uuid','reason_sha256'];
        if ($isOptional) $required[] = 'destination';
        if (!is_array($payload) || array_is_list($payload)) {
            throw SifException::conflict('Invalid resguard identity object');
        }
        $keys = array_keys($payload);
        sort($keys);
        sort($required);
        $command = $payload['command_id'] ?? null;
        $invoiceId = $payload['invoice_uuid'] ?? null;
        $paymentId = $payload['payment_uuid'] ?? null;
        $pending=$paymentId===null;
        $reasonHash = $payload['reason_sha256'] ?? null;
        $uuid = '/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D';
        if ($keys !== $required
            || !is_string($command) || preg_match($uuid, $command) !== 1
            || !is_string($invoiceId) || preg_match($uuid, $invoiceId) !== 1
            || (!$pending && (!is_string($paymentId) || preg_match($uuid, $paymentId) !== 1))
            || !is_string($reasonHash) || preg_match('/^[a-f0-9]{64}$/D', $reasonHash) !== 1
            || ($row['IDEMPOTENCY_KEY'] ?? null) !== ($isOptional
                ? 'MANUAL_INDEPENDENT_OPTIONAL|' . $command . '|' . ($payload['destination'] ?? '')
                : 'MANUAL_INDEPENDENT_RESGUARD|' . $command)
            || ($row['CORRELATION_ID'] ?? null) !== ($row['IDEMPOTENCY_KEY'] ?? null)
            || ($row['UUID_FACTURA'] ?? null) !== $invoiceId
            || ($row['UUID_PAYMENT'] ?? null) !== $paymentId) {
            throw SifException::conflict('Manual resguard notice does not match committed identity');
        }
        $invoice = $this->one($sif,
            'SELECT UUID_FACTURA, IDEMPOTENCY_KEY, NUM_VISIBLE, TIPUS_SERIE, TIPUS_FACTURA,'
            . ' SOURCE_CHANNEL, CREATED_BY, TOTAL, BILLING_EMAIL, EMESA_ABANS_COBRAMENT,'
            . ' DATA_OPERACIO, ESTAT_FACTURA, ESTAT_COBRAMENT FROM factura WHERE UUID_FACTURA = ? LIMIT 2',
            [$invoiceId]
        );
        if ($invoice === null
            || $invoice['IDEMPOTENCY_KEY'] !== 'INTRANET|INDEPENDENT|' . $command
            || $invoice['TIPUS_SERIE'] !== 'A' || $invoice['TIPUS_FACTURA'] !== 'F1'
            || $invoice['SOURCE_CHANNEL'] !== 'INTRANET') {
            throw SifException::conflict('Resguard requires committed independent F1');
        }
        $email = PaymentResguardCopyPolicy::RECIPIENT;
        if ($isOptional) {
            $destination = $payload['destination'] ?? null;
            if (!in_array($destination, ['CONTACT','GESTIO'], true)
                || ($row['RECIPIENT_TYPE'] ?? null) !==
                    ($destination === 'CONTACT' ? 'FISCAL_CONTACT' : 'GESTIO')) {
                throw SifException::conflict('Invalid manual invoice optional mail scope');
            }
            $email = $destination === 'CONTACT'
                ? strtolower(trim((string)($invoice['BILLING_EMAIL'] ?? '')))
                : 'gestio@prisma.cat';
            if ($destination === 'CONTACT' && $email === 'gestio@prisma.cat') {
                throw SifException::conflict('Duplicate manual invoice optional mail recipient');
            }
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || ($row['RECIPIENT_HASH'] ?? null) !== hash('sha256', $email)) {
            throw SifException::conflict('Manual invoice mail recipient differs from fiscal source');
        }
        if ($isOptional && $destination === 'CONTACT') {
            // Recheck the frozen ALTA and UC069 invoice-specific confirmation
            // immediately before every preclaim and postclaim PDF access.
            (new Uc049FiscalMailRecipientResolver())->revalidate(
                $sif,$invoiceId,$row['RECIPIENT_HASH']
            );
        }
        if (strtoupper((string)($invoice['ESTAT_FACTURA']??''))!=='ISSUED') {
            throw SifException::conflict('Manual invoice is not an active issued F1');
        }
        if ($pending) {
            // No bank movement may be synthesized for a prior F1. This audit
            // proves that the service had completed when the invoice was
            // issued; later payments must be allocated to the SAME F1.
            $review=$this->one($sif,
                'SELECT COMMAND_ID, UUID_FACTURA, OPERATION_REASON, OPERATION_DATE,'
                . ' TOTAL, DRAFT_SHA256, ACTOR_ID'
                . ' FROM manual_invoice_independent_pending_audit'
                . ' WHERE COMMAND_ID = ? LIMIT 2',
                [$command]
            );
            if ($review===null
                || (int)($invoice['EMESA_ABANS_COBRAMENT']??0)!==1
                || $review['UUID_FACTURA']!==$invoiceId
                || ($review['ACTOR_ID']??null)!==($invoice['CREATED_BY']??null)
                || (string)$review['TOTAL']!==(string)$invoice['TOTAL']
                || substr((string)($invoice['DATA_OPERACIO']??''),0,10)
                    !==(string)$review['OPERATION_DATE']
                || hash('sha256',(string)$review['OPERATION_REASON'])!==$reasonHash) {
                throw SifException::conflict('Pending independent F1 audit invalid');
            }
            $bank='';$bankRef='';
        } elseif (($historical=ManualIndependentHistoricalAuthorization::issueProof($sif,$command))!==null||ManualIndependentTpvService::hasIssueIntent($sif,$command)) {
            $review=$historical??ManualIndependentTpvService::issueProof($sif,$command);
            if($review===null || (int)$invoice['EMESA_ABANS_COBRAMENT']!==0
                ||$review['UUID_FACTURA']!==$invoiceId||$review['UUID_PAYMENT']!==$paymentId
                ||$review['ACTOR_ID']!==$invoice['CREATED_BY']||$review['AMOUNT']!==$invoice['TOTAL']
                ||hash('sha256',$review['OPERATION_REASON'])!==$reasonHash)
                throw SifException::conflict('Signed independent TPV mail evidence differs');
            $bank='TPV Redsys';$bankRef=$review['DS_ORDER'].($historical!==null?' (cobrament històric verificat)':'');
        } else {
            if ((int)($invoice['EMESA_ABANS_COBRAMENT']??0)!==0) {
                throw SifException::conflict('Bank-paid manual F1 has an unexpected pending flag');
            }
            $review=$this->one($sif,
                'SELECT COMMAND_ID, BANK_REFERENCE, BANK_NAME, OPERATION_REASON, AMOUNT,'
                . ' UUID_FACTURA, UUID_PAYMENT, ACTOR_ID'
                . ' FROM manual_invoice_independent_bank_audit'
                . ' WHERE COMMAND_ID = ? LIMIT 2',
                [$command]
            );
            if ($review === null || $review['UUID_FACTURA'] !== $invoiceId
                || ($review['ACTOR_ID']??null)!==($invoice['CREATED_BY']??null)
                || $review['UUID_PAYMENT'] !== $paymentId
                || hash('sha256', (string)$review['OPERATION_REASON']) !== $reasonHash
                || (string)$review['AMOUNT'] !== (string)$invoice['TOTAL']) {
                throw SifException::conflict('Manual invoice bank audit was changed');
            }
            $payment = $this->one($sif,
                'SELECT UUID_PAYMENT, TIPUS_MOVIMENT, IMPORT, METODE, SOURCE_CHANNEL,'
                . ' ESTAT, BANK_NAME, REFERENCIA_BANCARIA FROM payment_transaction'
                . ' WHERE UUID_PAYMENT = ? LIMIT 2',
                [$paymentId]
            );
            $allocation = $this->one($sif,
                'SELECT IMPORT_ASSIGNAT FROM payment_allocation'
                . ' WHERE UUID_PAYMENT = ? AND UUID_FACTURA = ? LIMIT 2',
                [$paymentId,$invoiceId]
            );
            if ($payment === null || $payment['TIPUS_MOVIMENT'] !== 'CHARGE'
                || ($payment['METODE']??null)!=='TRANSFERENCIA'
                || ($payment['SOURCE_CHANNEL']??null)!=='INTRANET'
                || ($payment['ESTAT']??null)!=='CONFIRMED'
                || ($payment['BANK_NAME']??null)!==$review['BANK_NAME']
                || ($payment['REFERENCIA_BANCARIA']??null)!==$review['BANK_REFERENCE']
                || (string)$payment['IMPORT'] !== (string)$review['AMOUNT']
                || $allocation === null
                || (string)$allocation['IMPORT_ASSIGNAT'] !== (string)$payment['IMPORT']) {
                throw SifException::conflict('Resguard payment and allocation not reconciled');
            }
            $bank = (string)$review['BANK_NAME'];
            $bankRef = (string)$review['BANK_REFERENCE'];
        }
        $document = $this->one($sif,
            "SELECT STORAGE_REF, PATH_FITXER, HASH_FITXER FROM factura_documents"
            . " WHERE UUID_FACTURA = ? AND TIPUS = 'PDF'"
            . " AND ESTAT IN ('READY', 'ARCHIVED') ORDER BY ID DESC LIMIT 1",
            [$invoiceId]
        );
        if ($document === null) {
            return ['ready'=>false,'reason'=>'WAIT_DOCUMENT'];
        }
        $reference = trim((string)($document['STORAGE_REF'] ?? ''));
        if ($reference === '') $reference = trim((string)($document['PATH_FITXER'] ?? ''));
        $hash = (string)($document['HASH_FITXER'] ?? '');
        if ($reference === '' || preg_match('/^[a-f0-9]{64}$/Di', $hash) !== 1) {
            throw SifException::conflict('Missing immutable fiscal PDF identity');
        }
        $bytes = (new PrivateDocumentStore($documentRoot))->readVerified($reference, $hash);
        $number = (string)$invoice['NUM_VISIBLE'];
        $reason = (string)$review['OPERATION_REASON'];
        $amount = (string)$invoice['TOTAL'];
        $message=self::message($number,$reason,$amount,$pending,$isOptional,$bank,$bankRef);
        $filename='factura-' . $invoiceId . '.pdf';
        if($isOptional&&in_array($row['TEMPLATE_VERSION'],[ManualIndependentInvoiceNotice::LEGACY_OPTIONAL_VERSION,ManualIndependentInvoiceNotice::LEGACY_DETAILED_OPTIONAL_VERSION,ManualIndependentInvoiceNotice::OPTIONAL_VERSION],true)){
            $f=(new \Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository())->loadFrozen($sif,$invoiceId);
            if(($f['payload']['totals']['total']??null)!==$amount)throw SifException::conflict('Independent invoice mail total differs');
            $pendingAmount=null;
            // Do not invite another payment after the balance changed or if
            // reconciliation is uncertain. Only confirmed outstanding debt.
            if($pending&&in_array($invoice['ESTAT_COBRAMENT']??null,['PENDING','PARTIAL','UNPAID'],true)){
                $net=(new ConfirmedInvoicePaymentBalanceReader())->totalForInvoice($sif,$invoiceId);
                $cents=StrictMoneyCents::parse($amount)-StrictMoneyCents::parse($net);
                if($cents>0)$pendingAmount=InvoicePaymentLinkService::money($cents);
            }
            $filename='Factura_'.preg_replace('/[^A-Za-z0-9._-]/','_',$number).'.pdf';
            $url=$pendingAmount!==null?ManualIndependentTpvService::publicInvoiceUrl($sif,$invoiceId):null;
            $message=BeforePaymentInvoiceMailTemplate::formation($f['payload'],$number,$pendingAmount,$url,false,$filename,self::title($f['payload']),'Factura',false,[],false,false,in_array($row['TEMPLATE_VERSION'],[ManualIndependentInvoiceNotice::LEGACY_DETAILED_OPTIONAL_VERSION,ManualIndependentInvoiceNotice::OPTIONAL_VERSION],true),($invoice['ESTAT_COBRAMENT']??null)==='PAID',$row['TEMPLATE_VERSION']===ManualIndependentInvoiceNotice::OPTIONAL_VERSION);
        }
        return [
            'ready'=>true, 'to'=>$email,
            'subject'=>$message['subject'], 'text'=>$message['text'], 'html'=>$message['html'],
            'attachments'=>[['name'=>$filename, 'bytes'=>$bytes]],
            'archive_payment_copy'=>false,
        ];
    }

    /** Preview uses exactly the same message builder as the final delivery.
     * No mail, PDF attachment, fiscal number or outbox reservation is created. */
    public static function draftPreviews(array $payload,string $reason,bool $pending):array
    {
        $message=BeforePaymentInvoiceMailTemplate::formation($payload,'Pendent d’emissió',$pending?(string)$payload['totals']['total']:null,null,true,'Factura.pdf',self::title($payload),'Factura',false,[],false,false,true,false,true);
        $out=['GESTIO'=>['to'=>'gestio@prisma.cat']+$message,'copy'=>'resguard.gestio@formacio.prisma.cat','template_version'=>ManualIndependentInvoiceNotice::OPTIONAL_VERSION];
        $email=(string)($payload['billing']['email']??'');
        if(filter_var($email,FILTER_VALIDATE_EMAIL)!==false&&strtolower($email)!=='gestio@prisma.cat'
            &&strtolower($email)!=='resguard.gestio@formacio.prisma.cat')
            $out['CONTACT']=['to'=>$email]+$message;
        return $out;
    }

    private static function title(array $payload):string
    {
        foreach($payload['lines']??[] as $line)
            if(($line['exemption_reason']??null)==='E1')return 'Factura de formació';
        return 'Factura';
    }

    private static function message(string $number,string $reason,string $amount,bool $pending,bool $isOptional,string $bank,string $bankRef):array
    {
        $subject = ($isOptional ? 'Factura · ' : 'Factura manual emesa · ')
            . $number . ($pending ? ' · Pendent de cobrament' : '') . ' · PrisMa';
        $text = ($isOptional ? "T'adjuntem la factura corresponent.\n" : "Factura manual emesa a PrisMa.\n")
            . "Factura: " . $number . "\n"
            . "Motiu: " . $reason . "\n"
            . "Import: " . $amount . " EUR\n"
            . ($pending ? "Estat en emetre: pendent de cobrament.\n" : '')
            . ($isOptional || $pending ? '' : ($bank==='TPV Redsys'? "TPV Redsys: ".$bankRef : "Transferència: " . $bank . " · " . $bankRef) . "\n")
            . "El document fiscal immutable s'adjunta a aquest missatge.";
        $html = '<!doctype html><html lang="ca"><body>'
            . ($isOptional ? '<p>T’adjuntem la factura corresponent.</p>'
                : '<p>Factura manual emesa a PrisMa.</p>')
            . '<p><strong>Factura:</strong> ' . self::e($number) . '</p>'
            . '<p><strong>Motiu:</strong> ' . self::e($reason) . '</p>'
            . '<p><strong>Import:</strong> ' . self::e($amount) . ' €</p>'
            . ($pending ? '<p><strong>En emetre:</strong> pendent de cobrament</p>' : '')
            . ($isOptional || $pending ? '' : ($bank==='TPV Redsys'?'<p><strong>TPV Redsys:</strong> '.self::e($bankRef):'<p><strong>Transferència:</strong> '
                . self::e($bank) . ' · ' . self::e($bankRef)) . '</p>')
            . '<p>Adjunt: factura fiscal original.</p></body></html>';
        return ['subject'=>$subject,'text'=>$text,'html'=>$html];
    }

    private function one(PDO $db, string $sql, array $args): ?array
    {
        $q = $db->prepare($sql);
        if (!$q instanceof \PDOStatement || !$q->execute($args)) {
            throw SifException::unavailable('Manual resguard source lookup unavailable');
        }
        $rows = $q->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > 1) {
            throw SifException::conflict('Manual resguard fiscal identity ambiguous');
        }
        return $rows[0] ?? null;
    }

    private static function e(string $v): string
    {
        return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
