<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Domain\UuidGenerator;
final class InvoicePaymentLinkMail
{
    public const CODE='UC004_INVOICE_PAYMENT_LINK';
    public static function enabled():bool{return InvoicePaymentLinkRuntime::enabled()&&ManualWorkspaceInvoiceMail::directDeliveryEnabled();}
    public function queue(PDO $db,array $link,string $command):array
    {
        if(!self::enabled()||!$db->inTransaction()||$link['STATE']!=='ACTIVE'||!preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$command))throw SifException::unavailable('Invoice payment mail disabled or invalid');
        $invoice=$link['UUID_FACTURA'];$scope=json_decode($link['SCOPE_JSON'],true,32,JSON_THROW_ON_ERROR);
        $document=InvoicePaymentLinkService::documentForScope($db,$scope);
        $f=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$document);
        $to=ManualWorkspaceInvoiceMail::render($f,'CONTACT')['to'];
        $key='UC004_LINK_MAIL|'.$invoice.'|'.$link['VERSION_NO'].'|'.$command;
        return (new NotificationOutboxRepository(new UuidGenerator()))->enqueue($db,['idempotency_key'=>$key,'template_code'=>self::CODE,'template_version'=>'v1',
            'recipient_type'=>'FISCAL_CONTACT','recipient_hash'=>hash('sha256',$to),'payload'=>['invoice_uuid'=>$invoice,'version'=>(int)$link['VERSION_NO'],'command'=>$command,'fiscal_hash'=>$f['record']['hash']]+($document!==$invoice?['fiscal_document'=>$document]:[]),
            'uuid_factura'=>$invoice,'uuid_payment'=>null,'correlation_id'=>$key]);
    }
    public function prepare(PDO $db,PDO $web,array $row):array
    {
        if(!self::enabled()||$row['TEMPLATE_CODE']!==self::CODE||$row['TEMPLATE_VERSION']!=='v1'||!in_array($row['STATUS'],['PENDING','SENDING'],true))throw SifException::conflict('Invoice payment mail unavailable');
        $p=json_decode($row['PAYLOAD_JSON'],true,32,JSON_THROW_ON_ERROR);
        if(!is_array($p)||!is_string($p['invoice_uuid']??null)||!is_int($p['version']??null)||!is_string($p['command']??null))throw SifException::conflict('Invalid invoice link mail identity');
        $invoice=$p['invoice_uuid'];$key='UC004_LINK_MAIL|'.$invoice.'|'.$p['version'].'|'.$p['command'];
        $document=$p['fiscal_document']??$invoice;
        $f=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$document);$to=ManualWorkspaceInvoiceMail::render($f,'CONTACT')['to'];
        if($row['UUID_FACTURA']!==$invoice||$row['UUID_PAYMENT']!==null||$row['IDEMPOTENCY_KEY']!==$key||$row['CORRELATION_ID']!==$key||$row['RECIPIENT_TYPE']!=='FISCAL_CONTACT'||!hash_equals($row['RECIPIENT_HASH'],hash('sha256',$to))||$p['fiscal_hash']!==$f['record']['hash'])throw SifException::conflict('Invoice link mail differs from fiscal contact');
        $link=(new InvoicePaymentLinkService())->manage($db,$web,$invoice,'READ',0,'MAIL_WORKER');
        if(($link['fiscal_document']??$invoice)!==$document||$link['version']!==$p['version']||$link['state']!=='ACTIVE'||!is_string($link['url']??null))throw SifException::conflict('Invoice payment invitation no longer active');
        $number=$f['invoice']['num_visible'];$url=$link['url'];
        $text="Bon dia,\n\nPots pagar amb targeta l’import pendent de la factura $number mitjançant aquest enllaç segur:\n$url\n\nSi ja has fet una transferència, contacta amb Gestió abans de pagar de nou.\n\n".OriginalPaymentMailTemplate::corporateSignatureText();
        $esc=static fn(string $s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $html='<p>Bon dia,</p><p>Pots pagar amb targeta l’import pendent de la factura <strong>'.$esc($number).'</strong>.</p><p><a style="display:inline-block;background:#496baa;color:white;padding:13px 20px;border-radius:6px;text-decoration:none" href="'.$esc($url).'">Pagar factura amb targeta</a></p><p>Si ja has fet una transferència, contacta amb Gestió abans de pagar de nou.</p>'.OriginalPaymentMailTemplate::corporateSignatureHtml();
        return ['ready'=>true,'to'=>$to,'subject'=>'Enllaç de pagament · Factura '.$number.' · PrisMa','text'=>$text,'html'=>$html,'attachments'=>[],'archive_payment_copy'=>false];
    }
}
