<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** Fiscal invoice delivery, never the existing payment receipt. Primary and
 * mandatory archive are durable sibling notices, keyed by immutable invoice. */
final class ManualWorkspaceInvoiceMail
{
    public const TERMINAL_RELEASED=false;
    public const PRIMARY='MANUAL_LINKED_INVOICE_PRIMARY';
    public const COPY='MANUAL_LINKED_INVOICE_COPY';
    public const GESTIO='gestio@prisma.cat';
    public const ARCHIVE='resguard.gestio@formacio.prisma.cat';

    public static function enabled():bool
    {return self::TERMINAL_RELEASED&&getenv('SIF_ENV')==='development'&&getenv('SIF_MANUAL_LINKED_INVOICE_MAIL_ENABLED')==='1';}
    private static function uuid(mixed $v):bool
    {return is_string($v)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$v)===1;}
    private static function authorize(PDO $db,array $cfg,array $actor,string $mode,string $command,string $invoice):void
    {
        if(($cfg['env']??null)!=='development'||getenv('SIF_ENV')!=='development'
            ||$db->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev'||!self::uuid($command)||!self::uuid($invoice))
            throw SifException::unavailable('Manual linked invoice mail requires DEV identity');
        (new InternalInvoiceIssueScopeResolver((array)($cfg['invoice_issue']['write_roles']??[])))->resolve($actor);
        if($mode==='RECTIFICATION'){
            (new InternalRectificationScopeResolver((array)($cfg['rectification']['write_roles']??[])))->resolve($actor);
            $q=$db->prepare("SELECT UUID_EVENT FROM sif_audit_event
                WHERE ACTION='RECTIFICATION_CONFIRM' AND RESULT IN ('SUCCEEDED','REUSED') AND RESOURCE_TYPE='FACTURA'
                AND RESOURCE_ID=? AND BINARY ACTOR_ID=BINARY ? AND SOURCE_ENVIRONMENT='DEVELOPMENT'
                AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.classification.decision_event_uuid'))=? LIMIT 1");
            $q->execute([$invoice,$actor['actor_id'],$command]);
            if($q->fetchColumn()===false)throw SifException::forbidden('Rectification command result not verified');
            return;
        }
        if($mode==='UC004')$r=(new ManualWorkspaceUc004Command())->status($db,$cfg,$actor,$command);
        elseif($mode==='UC023')$r=(new ManualWorkspaceUc023Command())->status($db,$cfg,$actor,$command);
        elseif($mode==='COLLECTION'){
            $r=(new ManualLinkedCollectionCommand())->status($db,$cfg,$actor,$command);
            if(($r['status']??null)==='OUTCOME_UNCERTAIN')$r=(new ManualWorkspaceSharedCollection())->status($db,$cfg,$actor,$command);
        }else throw SifException::validation('Unsupported original invoice delivery owner');
        $expected=match($mode){'UC004'=>'UC004_COMMITTED','UC023'=>'UC023_COMMITTED',default=>'COLLECTION_COMMITTED'};
        if(($r['status']??null)!==$expected||($r['command_id']??null)!==$command
            ||($r['can_repeat']??null)!==false
            ||(!(($r['uuid_factura']??null)===$invoice)&&!in_array($invoice,array_column($r['invoices']??[],'uuid_factura'),true)))
            throw SifException::forbidden('Committed workspace invoice not verified');
    }

    /** Same exact template for preview and SMTP; no payment fact asserted. */
    public static function render(array $frozen,string $destination):array
    {
        $invoice=$frozen['invoice'];$payload=$frozen['payload'];
        if(($invoice['invoice_status']??null)!=='ISSUED'||!self::uuid($invoice['uuid_factura']??null)
            ||!is_string($invoice['num_visible']??null)||!preg_match('~^[A-Za-z0-9._/-]{1,40}$~D',$invoice['num_visible'])
            ||!is_string($frozen['record']['hash']??null)||!preg_match('/^[a-f0-9]{64}$/D',$frozen['record']['hash']))
            throw SifException::conflict('Immutable issued invoice is required');
        $type=str_starts_with((string)$invoice['type'],'R')?'Factura rectificativa':'Factura';
        return self::compose($payload,$type,$invoice['num_visible'],$destination);
    }

    /** Preview the same template before a fiscal number exists. No notice
     * is reserved and no invented number can be sent by this method. */
    public static function draftPreviews(array $billing,array $lines,string $total):array
    {
        $p=['billing'=>$billing,'lines'=>$lines,'totals'=>['total'=>$total]];
        $gestio=self::compose($p,'Factura','Pendent d’emissió','GESTIO');
        $out=['GESTIO'=>$gestio,'copy'=>self::ARCHIVE];
        if($gestio['contact_available'])$out['CONTACT']=self::compose($p,'Factura','Pendent d’emissió','CONTACT');
        return $out;
    }

    private static function compose(array $payload,string $type,string $number,string $destination):array
    {
        $rawEmail=(string)($payload['billing']['email']??'');$email=strtolower(trim($rawEmail));
        $contact=!strpbrk($rawEmail,"\r\n\0")&&filter_var($email,FILTER_VALIDATE_EMAIL)!==false&&strlen($email)<=180&&!strpbrk($email,"\r\n\0")
            &&!in_array($email,[self::GESTIO,self::ARCHIVE],true);
        $to=match($destination){'GESTIO'=>self::GESTIO,'COPY'=>self::ARCHIVE,'CONTACT'=>$contact?$email:throw SifException::conflict('No verified fiscal contact'),default=>throw SifException::validation('Invalid mail destination')};
        $total=$payload['totals']['total']??null;
        if(!is_string($total)||!preg_match('/^-?(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$total))
            throw SifException::conflict('Invalid frozen invoice total');
        $subject=$type.' · '.$number.' · PrisMa';
        $text="T’adjuntem la ".mb_strtolower($type,'UTF-8')." corresponent.\nNúmero: ".$number."\nImport: ".$total." €\n";
        foreach($payload['lines']??[] as $line){
            if(!is_string($line['concept']??null)||!is_string($line['total']??null)
                ||preg_match('/[\x00-\x1f\x7f]/',$line['concept'])||!preg_match('/^-?(0|[1-9][0-9]{0,9})\.[0-9]{2}$/D',$line['total']))
                throw SifException::conflict('Invalid frozen invoice line for notification');
            $text.=$line['concept'].' · '.$line['total']." €\n";
        }
        $text.="Adjunt: factura.pdf\nPrisMa";
        $html='<p>'.nl2br(htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')).'</p>';
        return ['to'=>$to,'subject'=>$subject,'text'=>$text,'html'=>$html,'contact_available'=>$contact,'contact_email'=>$contact?$email:null];
    }
    private static function identity(array $frozen,array $rendered,string $destination,string $command,string $mode):array
    {
        $invoice=$frozen['invoice']['uuid_factura'];$copy=$destination==='COPY';$key='MANUAL_LINKED_MAIL|'.$invoice.'|'.($copy?'COPY':'PRIMARY');
        return ['idempotency_key'=>$key,'template_code'=>$copy?self::COPY:self::PRIMARY,'template_version'=>'v1',
            'recipient_type'=>$copy?'GESTIO_RESGUARD':($destination==='GESTIO'?'GESTIO':'FISCAL_CONTACT'),
            'recipient_hash'=>hash('sha256',$rendered['to']),
            'payload'=>['invoice_uuid'=>$invoice,'command_id'=>$command,'mode'=>$mode,'destination'=>$destination,
                'fiscal_hash'=>$frozen['record']['hash'],'message_sha256'=>self::messageHash($rendered)],
            'uuid_factura'=>$invoice,'uuid_payment'=>null,'correlation_id'=>$key];
    }
    private static function messageHash(array $r):string
    {return hash('sha256',json_encode([$r['to'],$r['subject'],$r['text'],$r['html']],JSON_THROW_ON_ERROR));}
    public function preview(PDO $db,array $cfg,array $actor,string $mode,string $command,string $invoice,string $destination):array
    {
        self::authorize($db,$cfg,$actor,$mode,$command,$invoice);
        if(!in_array($destination,['CONTACT','GESTIO'],true))throw SifException::validation('Choose invoice recipient');
        $f=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$invoice);
        $r=self::render($f,$destination);$repo=new NotificationOutboxRepository(new UuidGenerator());
        $p=$repo->findByIdempotencyKey($db,'MANUAL_LINKED_MAIL|'.$invoice.'|PRIMARY');
        $c=$repo->findByIdempotencyKey($db,'MANUAL_LINKED_MAIL|'.$invoice.'|COPY');
        $chosen=$p===null?null:(json_decode($p['PAYLOAD_JSON'],true)['destination']??null);
        return ['ok'=>true,'status'=>'LINKED_INVOICE_MAIL_PREVIEW','to'=>$r['to'],'copy'=>self::ARCHIVE,'subject'=>$r['subject'],'text'=>$r['text'],
            'contact_email'=>$r['contact_email'],'primary_status'=>$p['STATUS']??null,'copy_status'=>$c['STATUS']??null,'chosen_destination'=>$chosen,
            'execution_available'=>self::enabled()&&($chosen===null||$chosen===$destination),'fingerprint'=>self::messageHash($r)];
    }
    public function queue(PDO $db,array $cfg,array $actor,string $mode,string $command,string $invoice,string $destination,string $fingerprint):array
    {
        if(!self::enabled())throw SifException::unavailable('Linked invoice delivery disabled');
        if(!in_array($destination,['CONTACT','GESTIO'],true)||!preg_match('/^[a-f0-9]{64}$/D',$fingerprint))throw SifException::validation('Invalid mail confirmation');
        self::authorize($db,$cfg,$actor,$mode,$command,$invoice);
        if(!$db->beginTransaction())throw SifException::unavailable('Mail reservation unavailable');
        try{
            $q=$db->prepare('SELECT UUID_FACTURA FROM factura WHERE UUID_FACTURA=? FOR UPDATE');$q->execute([$invoice]);
            if($q->fetchColumn()!==$invoice)throw SifException::conflict('Invoice disappeared');
            $f=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$invoice);$r=self::render($f,$destination);
            if(!hash_equals($fingerprint,self::messageHash($r)))throw SifException::conflict('Mail preview changed');
            $repo=new NotificationOutboxRepository(new UuidGenerator());
            $primary=$repo->enqueue($db,self::identity($f,$r,$destination,$command,$mode));
            $copy=$repo->enqueue($db,self::identity($f,self::render($f,'COPY'),'COPY',$command,$mode));
            if(($primary['idempotency_reused']??null)===false){
                (new SifAuditEventRepository())->append($db,['request_id'=>$actor['request_id'],'correlation_id'=>$command,
                    'action'=>'MANUAL_LINKED_INVOICE_MAIL','result'=>'SUCCEEDED','resource_type'=>'FACTURA','resource_id'=>$invoice,
                    'source_environment'=>'DEVELOPMENT','source_channel'=>'INTRANET','actor_type'=>'HUMAN','actor_id'=>$actor['actor_id'],
                    'reason_code'=>'PRIMARY_AND_ARCHIVE','changeset'=>['primary'=>$primary['uuid_notification'],'copy'=>$copy['uuid_notification'],'mode'=>$mode,'destination'=>$destination]]);
            }
            if(!$db->commit())throw SifException::unavailable('Mail ACK uncertain; recheck outbox status');
        }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
        return $this->preview($db,$cfg,$actor,$mode,$command,$invoice,$destination);
    }

    /** Private worker: re-verify the frozen ALTA, intended mailbox and PDF.
     * Delivery worker re-runs this after its exclusive SMTP claim. */
    public function prepare(PDO $db,array $row,string $root):array
    {
        if(!self::enabled()||!in_array($row['TEMPLATE_CODE']??null,[self::PRIMARY,self::COPY],true)
            ||($row['TEMPLATE_VERSION']??null)!=='v1'||!in_array($row['STATUS']??null,['PENDING','SENDING'],true))
            throw SifException::conflict('Linked invoice delivery is disabled or not trusted');
        $p=json_decode((string)($row['PAYLOAD_JSON']??''),true,32,JSON_THROW_ON_ERROR);
        if(!is_array($p)||!self::uuid($p['invoice_uuid']??null)||!self::uuid($p['command_id']??null))
            throw SifException::conflict('Invalid linked invoice notice identity');
        $f=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$p['invoice_uuid']);$r=self::render($f,$p['destination']);
        $m=self::identity($f,$r,$p['destination'],$p['command_id'],$p['mode']);
        foreach(['idempotency_key','template_code','template_version','recipient_type','recipient_hash','uuid_factura','uuid_payment','correlation_id'] as $k)
            if(($row[strtoupper($k)]??null)!==$m[$k])throw SifException::conflict('Linked invoice delivery identity differs');
        $expected=$m['payload'];ksort($expected);ksort($p);
        if($expected!==$p)throw SifException::conflict('Linked invoice message changed');
        $field=$p['destination']==='COPY'?'copy':'primary';
        $audit=$db->prepare("SELECT UUID_EVENT FROM sif_audit_event WHERE ACTION='MANUAL_LINKED_INVOICE_MAIL'
            AND RESULT='SUCCEEDED' AND RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=? AND CORRELATION_ID=?
            AND SOURCE_ENVIRONMENT='DEVELOPMENT' AND REASON_CODE='PRIMARY_AND_ARCHIVE'
            AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,?))=? LIMIT 1");
        $audit->execute([$p['invoice_uuid'],$p['command_id'],'$.'.$field,$row['UUID_NOTIFICATION']]);
        if($audit->fetchColumn()===false)throw SifException::conflict('Original linked delivery reservation unavailable');
        $q=$db->prepare("SELECT STORAGE_REF,PATH_FITXER,HASH_FITXER FROM factura_documents WHERE UUID_FACTURA=? AND TIPUS='PDF' AND ESTAT IN ('READY','ARCHIVED') ORDER BY ID DESC LIMIT 1");
        $q->execute([$p['invoice_uuid']]);$doc=$q->fetch(PDO::FETCH_ASSOC);
        if(!is_array($doc))return ['ready'=>false,'reason'=>'WAIT_DOCUMENT'];
        $path=trim((string)($doc['STORAGE_REF']??''));if($path==='')$path=(string)$doc['PATH_FITXER'];
        $bytes=(new PrivateDocumentStore($root))->readVerified($path,(string)$doc['HASH_FITXER']);
        return ['ready'=>true,'to'=>$r['to'],'subject'=>$r['subject'],'text'=>$r['text'],'html'=>$r['html'],
            'attachments'=>[['name'=>'factura.pdf','bytes'=>$bytes]],'archive_payment_copy'=>false];
    }
}
