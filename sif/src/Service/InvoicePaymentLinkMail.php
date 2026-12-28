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
        self::assertSharedContact($db,$scope,$to);
        $key='UC004_LINK_MAIL|'.$invoice.'|'.$link['VERSION_NO'].'|'.$command;
        $repo=new NotificationOutboxRepository(new UuidGenerator());
        $existing=$repo->findByIdempotencyKey($db,$key);
        $version=$existing['TEMPLATE_VERSION']??'v3';
        return $repo->enqueue($db,['idempotency_key'=>$key,'template_code'=>self::CODE,'template_version'=>$version,
            'recipient_type'=>'FISCAL_CONTACT','recipient_hash'=>hash('sha256',$to),'payload'=>['invoice_uuid'=>$invoice,'version'=>(int)$link['VERSION_NO'],'command'=>$command,'fiscal_hash'=>$f['record']['hash']]+($document!==$invoice?['fiscal_document'=>$document]:[]),
            'uuid_factura'=>$invoice,'uuid_payment'=>null,'correlation_id'=>$key]);
    }
    public function prepare(PDO $db,PDO $web,array $row,?string $documentRoot=null,?\Closure $linkWeb=null):array
    {
        if(!self::enabled()||$row['TEMPLATE_CODE']!==self::CODE||!in_array($row['TEMPLATE_VERSION'],['v1','v2','v3'],true)||!in_array($row['STATUS'],['PENDING','SENDING'],true))throw SifException::conflict('Invoice payment mail unavailable');
        $p=json_decode($row['PAYLOAD_JSON'],true,32,JSON_THROW_ON_ERROR);
        if(!is_array($p)||!is_string($p['invoice_uuid']??null)||!is_int($p['version']??null)||!is_string($p['command']??null))throw SifException::conflict('Invalid invoice link mail identity');
        $invoice=$p['invoice_uuid'];$key='UC004_LINK_MAIL|'.$invoice.'|'.$p['version'].'|'.$p['command'];
        $document=$p['fiscal_document']??$invoice;
        $f=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$document);$to=ManualWorkspaceInvoiceMail::render($f,'CONTACT')['to'];
        if($row['UUID_FACTURA']!==$invoice||$row['UUID_PAYMENT']!==null||$row['IDEMPOTENCY_KEY']!==$key||$row['CORRELATION_ID']!==$key||$row['RECIPIENT_TYPE']!=='FISCAL_CONTACT'||!hash_equals($row['RECIPIENT_HASH'],hash('sha256',$to))||$p['fiscal_hash']!==$f['record']['hash'])throw SifException::conflict('Invoice link mail differs from fiscal contact');
        if($linkWeb!==null)$web=$linkWeb();
        $link=(new InvoicePaymentLinkService())->manage($db,$web,$invoice,'READ',0,'MAIL_WORKER');
        if(($link['fiscal_document']??$invoice)!==$document||$link['version']!==$p['version']||$link['state']!=='ACTIVE'||!is_string($link['url']??null))throw SifException::conflict('Invoice payment invitation no longer active');
        $number=$f['invoice']['num_visible'];$url=$link['url'];
        $custody=InvoicePaymentLinkService::one($db,'SELECT SCOPE_JSON,STATE,VERSION_NO FROM invoice_payment_link WHERE UUID_FACTURA=?',[$invoice]);
        if(!$custody||$custody['STATE']!=='ACTIVE'||(int)$custody['VERSION_NO']!==$p['version'])throw SifException::conflict('Payment invitation changed');
        $scope=json_decode($custody['SCOPE_JSON'],true,32,JSON_THROW_ON_ERROR);
        self::assertSharedContact($db,$scope,$to);
        $numbers=InvoicePaymentLinkService::payableNumbers($db,$scope,$number);
        if($row['TEMPLATE_VERSION']==='v3'){
            if(!is_int($scope['pending_cents']??null)||$scope['pending_cents']<=0
                ||($link['pending_cents']??null)!==$scope['pending_cents']||$documentRoot===null)
                throw SifException::conflict('Payment invoice mail requires verified outstanding coverage');
            // Every payable document in a shared link must be attached; do
            // not attach the root alone or expose another recipient's PDF.
            $documents=isset($scope['shared_invoices'])?array_column(array_values(array_filter($scope['shared_invoices'],
                static fn(array $entry):bool=>$entry['covered_amount']!==$entry['allocated_before'])),'uuid_factura'):[$document];
            $payload=['lines'=>[],'totals'=>['total'=>InvoicePaymentLinkService::money($scope['pending_cents'])]];
            $attachments=[];$actualNumbers=[];
            foreach($documents as $id){
                $other=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$id);
                if(ManualWorkspaceInvoiceMail::render($other,'CONTACT')['to']!==$to)
                    throw SifException::conflict('Payment mail fiscal recipient changed');
                $actualNumbers[]=$other['invoice']['num_visible'];
                array_push($payload['lines'],...$other['payload']['lines']);
                $pdf=InvoicePaymentLinkService::one($db,"SELECT STORAGE_REF,PATH_FITXER,HASH_FITXER FROM factura_documents WHERE UUID_FACTURA=? AND TIPUS='PDF' AND ESTAT IN ('READY','ARCHIVED') ORDER BY ID DESC LIMIT 1",[$id]);
                if($pdf===null)return ['ready'=>false,'reason'=>'WAIT_DOCUMENT'];
                $path=trim((string)($pdf['STORAGE_REF']??''));if($path==='')$path=(string)$pdf['PATH_FITXER'];
                $name='Factura_'.preg_replace('/[^A-Za-z0-9._-]/','_',$other['invoice']['num_visible']).'.pdf';
                if(in_array($name,array_column($attachments,'name'),true))throw SifException::conflict('Payment mail PDF identity ambiguous');
                $attachments[]=['name'=>$name,'bytes'=>(new PrivateDocumentStore($documentRoot))->readVerified($path,(string)$pdf['HASH_FITXER'])];
            }
            if($actualNumbers!==$numbers)throw SifException::conflict('Payment mail document set changed');
            $multiple=count($numbers)>1;$type=$multiple?'Factures':'Factura';
            $title=$multiple?'Factures de formació':(($scope['kind']??'ORDINARY')==='ORDINARY'?'Factura de formació':'Factura');
            $message=BeforePaymentInvoiceMailTemplate::formation($payload,implode(', ',$numbers),
                InvoicePaymentLinkService::money($scope['pending_cents']),$url,false,'factura.pdf',$title,$type,true,array_column($attachments,'name'));
            return ['ready'=>true,'to'=>$to,'attachments'=>$attachments,'archive_payment_copy'=>false]+$message;
        }
        if($row['TEMPLATE_VERSION']==='v2'){
            if(($f['invoice']['type']??null)!=='F1'||count($numbers)!==1||isset($scope['shared_invoices'])||($scope['kind']??'ORDINARY')!=='ORDINARY'
                ||!is_int($scope['pending_cents']??null)||$scope['pending_cents']<=0||$documentRoot===null)
                throw SifException::conflict('Payment invoice mail requires exact single invoice coverage');
            $pdf=InvoicePaymentLinkService::one($db,"SELECT STORAGE_REF,PATH_FITXER,HASH_FITXER FROM factura_documents WHERE UUID_FACTURA=? AND TIPUS='PDF' AND ESTAT IN ('READY','ARCHIVED') ORDER BY ID DESC LIMIT 1",[$document]);
            if($pdf===null)return ['ready'=>false,'reason'=>'WAIT_DOCUMENT'];
            $path=trim((string)($pdf['STORAGE_REF']??''));if($path==='')$path=(string)$pdf['PATH_FITXER'];
            $bytes=(new PrivateDocumentStore($documentRoot))->readVerified($path,(string)$pdf['HASH_FITXER']);
            $name='Factura_'.preg_replace('/[^A-Za-z0-9._-]/','_',$number).'.pdf';
            $message=BeforePaymentInvoiceMailTemplate::formation($f['payload'],$number,InvoicePaymentLinkService::money($scope['pending_cents']),$url,false,$name);
            return ['ready'=>true,'to'=>$to,'attachments'=>[['name'=>$name,'bytes'=>$bytes]],'archive_payment_copy'=>false]+$message;
        }
        $number=implode(', ',$numbers);$label=count($numbers)>1?'les factures':'la factura';
        $text="Bon dia,\n\nPots pagar amb targeta l’import pendent de $label $number mitjançant aquest enllaç segur:\n$url\n\nSi ja has fet una transferència, contacta amb Gestió abans de pagar de nou.\n\n".OriginalPaymentMailTemplate::corporateSignatureText();
        $esc=static fn(string $s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $html='<p>Bon dia,</p><p>Pots pagar amb targeta l’import pendent de '.$label.' <strong>'.$esc($number).'</strong>.</p><p><a style="display:inline-block;background:#496baa;color:white;padding:13px 20px;border-radius:6px;text-decoration:none" href="'.$esc($url).'">Pagar factura amb targeta</a></p><p>Si ja has fet una transferència, contacta amb Gestió abans de pagar de nou.</p>'.OriginalPaymentMailTemplate::corporateSignatureHtml();
        return ['ready'=>true,'to'=>$to,'subject'=>'Enllaç de pagament · '.(count($numbers)>1?'Factures ':'Factura ').$number.' · PrisMa','text'=>$text,'html'=>$html,'attachments'=>[],'archive_payment_copy'=>false];
    }

    private static function assertSharedContact(PDO $db,array $scope,string $to):void
    {
        if(!isset($scope['shared_invoices']))return;
        foreach($scope['shared_invoices'] as $entry){
            if($entry['covered_amount']===$entry['allocated_before'])continue;
            $other=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$entry['uuid_factura']);
            if(ManualWorkspaceInvoiceMail::render($other,'CONTACT')['to']!==$to)
                throw SifException::conflict('Shared payment mail requires the same confirmed fiscal contact');
        }
    }
}
