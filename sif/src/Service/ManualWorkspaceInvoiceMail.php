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
        elseif($mode==='HISTORICAL_FISCAL')$r=(new ManualWorkspaceHistoricalFiscalCommand())->status($db,$cfg,$actor,$command);
        elseif($mode==='SHARED_FISCAL')$r=(new ManualWorkspaceSharedFiscalCommand())->status($db,$cfg,$actor,$command);
        elseif($mode==='UC023')$r=(new ManualWorkspaceUc023Command())->status($db,$cfg,$actor,$command);
        elseif($mode==='COLLECTION'){
            $r=(new ManualLinkedCollectionCommand())->status($db,$cfg,$actor,$command);
            if(($r['status']??null)==='OUTCOME_UNCERTAIN')$r=(new ManualWorkspaceSharedCollection())->status($db,$cfg,$actor,$command);
        }else throw SifException::validation('Unsupported original invoice delivery owner');
        $expected=match($mode){'UC004'=>'UC004_COMMITTED','UC023'=>'UC023_COMMITTED','SHARED_FISCAL'=>'SHARED_FISCAL_COMMITTED','HISTORICAL_FISCAL'=>'HISTORICAL_FISCAL_COMMITTED',default=>'COLLECTION_COMMITTED'};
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

    /** Dates are descriptive, not the fiscal operation date. Freeze only
     * complete valid course periods from the server-owned course snapshot. */
    public static function withCoursePeriod(string $detail,mixed $start,mixed $end):string
    {
        $day=static function(mixed $v):?string{
            if(!is_string($v)||!preg_match('/^([0-9]{4}-[0-9]{2}-[0-9]{2})(?: [0-9]{2}:[0-9]{2}:[0-9]{2})?$/D',$v,$m))return null;
            $d=\DateTimeImmutable::createFromFormat('!Y-m-d',$m[1],new \DateTimeZone('Europe/Madrid'));
            return $d&&$d->format('Y-m-d')===$m[1]?$m[1]:null;
        };
        $from=$day($start);$to=$day($end);
        if($from===null||$to===null||$from>$to)return $detail;
        return rtrim($detail).' Període del curs: '.$from.' a '.$to.'.';
    }

    /** UC023 math draft has no concept/detail; obtain them from the
     * separately verified fiscal product and discount provenance. No
     * customer-supplied descriptions enter the delivery template. */
    public static function previewLines(array $lines,array $product=[]):array
    {
        foreach($lines as &$line){
            if(!isset($line['concept'])){
                if(($line['source_type']??null)==='INSCRIPCIO'){
                    $line['concept']=$product['concept']??null;
                    $line['detail']=$product['detail']??null;
                }else $line['concept']=$line['discount_text']??null;
            }
        }
        unset($line);
        return $lines;
    }

    /** Preview the same template before a fiscal number exists. No notice
     * is reserved and no invented number can be sent by this method. */
    public static function draftPreviews(array $billing,array $lines,string $total,string $type='Factura'):array
    {
        if(!in_array($type,['Factura','Factura rectificativa'],true))throw SifException::validation('Invalid draft mail type');
        $p=['billing'=>$billing,'lines'=>$lines,'totals'=>['total'=>$total]];
        $gestio=self::compose($p,$type,'Pendent d’emissió','GESTIO');
        $out=['GESTIO'=>$gestio+['fingerprint'=>self::messageHash($gestio)],'copy'=>self::ARCHIVE];
        if($gestio['contact_available']){
            $contact=self::compose($p,$type,'Pendent d’emissió','CONTACT');
            $out['CONTACT']=$contact+['fingerprint'=>self::messageHash($contact)];
        }
        return $out;
    }

    /** Match the exact previously displayed template (including recipient and
     * dates). Only a destination enum and digest cross the browser boundary. */
    public static function confirmSelection(array $preview,mixed $choice,string $type='Factura'):array
    {
        if(!is_array($choice)||array_keys($choice)!==['destination','fingerprint']
            ||!in_array($choice['destination'],['GESTIO','CONTACT'],true)
            ||!is_string($choice['fingerprint'])||!preg_match('/^[a-f0-9]{64}$/D',$choice['fingerprint']))
            throw SifException::validation('Choose the invoice mail destination before issue');
        $drafts=self::draftPreviews($preview['billing'],self::previewLines($preview['lines'],$preview['product']??[]),$preview['total'],$type);
        $selected=$drafts[$choice['destination']]??null;
        if(!is_array($selected)||!hash_equals($selected['fingerprint'],$choice['fingerprint']))
            throw SifException::conflict('Original invoice mail preview changed');
        return $choice+['recipient_hash'=>hash('sha256',$selected['to'])];
    }

    /** Do not silently use the previous recipient's mailbox after fiscal
     * recipient correction. Only an explicit corrected contact is eligible. */
    public static function rectificationMailPreview(array $payload,array $correction):array
    {
        $billing=$payload['billing'];
        if(isset($correction['billing'])){
            $email=$correction['billing']['email']??null;
            if(!is_string($email)||trim($email)===''||strtolower(trim($email))!==strtolower(trim((string)($billing['email']??''))))
                unset($billing['email']);
        }
        return ['billing'=>$billing,'lines'=>$payload['lines'],'total'=>$payload['totals']['total']];
    }

    public static function sameSelection(mixed $stored,array $verified):bool
    {
        if(!is_array($stored))return false;
        $hash=new PayloadIdempotencyValidator();
        return hash_equals($hash->calculateHash($stored),$hash->calculateHash($verified));
    }

    /** Dispatch is already durable when fiscal issuance begins. Old
     * commands without a preference retain the post-issue choice path. */
    private static function preference(PDO $db,array $actor,string $mode,string $command,bool $locked=false,?string $invoice=null):?array
    {
        if($mode==='RECTIFICATION'){
            if(!self::uuid($invoice))throw SifException::validation('Missing rectification delivery invoice');
            $q=$db->prepare("SELECT CHANGESET_JSON FROM sif_audit_event WHERE RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=?
                AND BINARY ACTOR_ID=BINARY ? AND ACTION='RECTIFICATION_CONFIRM' AND RESULT IN ('SUCCEEDED','REUSED')
                AND SOURCE_ENVIRONMENT='DEVELOPMENT'
                AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.classification.decision_event_uuid'))=? ORDER BY ID LIMIT 101".($locked?' FOR UPDATE':''));
            $q->execute([$invoice,$actor['actor_id'],$command]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
            if(count($rows)>100)throw SifException::conflict('Rectification delivery history requires review');
            $choice=null;
            foreach($rows as $row){
                $j=json_decode($row['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
                $selection=$j['manual_workspace_delivery']??null;
                if($selection===null)continue;
                if($choice!==null&&!self::sameSelection($choice,$selection))throw SifException::conflict('Conflicting rectification delivery decisions');
                $choice=$selection;
            }
            return $choice;
        }
        if(!in_array($mode,['UC004','UC023','SHARED_FISCAL','HISTORICAL_FISCAL'],true))return null;
        $type=match($mode){'SHARED_FISCAL'=>'MANUAL_SHARED_FISCAL_COMMAND','HISTORICAL_FISCAL'=>ManualWorkspaceHistoricalFiscalCommand::RESOURCE,default=>$mode.'_WORKSPACE_COMMAND'};
        $q=$db->prepare("SELECT CHANGESET_JSON FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND REQUEST_ID=?
            AND BINARY ACTOR_ID=BINARY ? AND ACTION='DISPATCH' AND RESULT='REQUESTED'
            AND SOURCE_ENVIRONMENT='DEVELOPMENT' AND SOURCE_CHANNEL='INTRANET' LIMIT 2".($locked?' FOR UPDATE':''));
        if(!$q||!$q->execute([$type,$command,$command,$actor['actor_id']]))
            throw SifException::unavailable('Original mail preference cannot be read');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)!==1)throw SifException::conflict('Original mail dispatch is ambiguous');
        $j=json_decode($rows[0]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        $choice=$j['delivery']??null;
        if($choice===null)return null;
        if(!is_array($choice)||!in_array($choice['destination']??null,['GESTIO','CONTACT'],true)
            ||!is_string($choice['fingerprint']??null)||!preg_match('/^[a-f0-9]{64}$/D',$choice['fingerprint'])
            ||!is_string($choice['recipient_hash']??null)||!preg_match('/^[a-f0-9]{64}$/D',$choice['recipient_hash']))
            throw SifException::conflict('Invalid original mail preference');
        return $choice;
    }

    private static function assertPreference(array $frozen,?array $choice,string $destination):void
    {
        if($choice===null)return;
        $p=$frozen['payload'];
        $verified=self::confirmSelection(['billing'=>$p['billing'],'lines'=>$p['lines'],'total'=>$p['totals']['total']],
            ['destination'=>$choice['destination'],'fingerprint'=>$choice['fingerprint']],
            str_starts_with((string)$frozen['invoice']['type'],'R')?'Factura rectificativa':'Factura');
        if($destination!==$choice['destination']||!hash_equals($choice['recipient_hash'],$verified['recipient_hash']))
            throw SifException::conflict('Already confirmed invoice delivery destination differs');
    }

    /** Postcommit only. A failed outbox reservation cannot turn a committed
     * fiscal operation into a retryable invoice. The journal supports recovery. */
    public static function continueCommitted(PDO $db,array $cfg,array $actor,string $mode,string $command,string $invoice):void
    {
        if(!self::enabled())return;
        try{
            $self=new self();$choice=self::preference($db,$actor,$mode,$command,false,$invoice);
            if($choice===null)return;
            $p=$self->preview($db,$cfg,$actor,$mode,$command,$invoice,$choice['destination']);
            $self->queue($db,$cfg,$actor,$mode,$command,$invoice,$choice['destination'],$p['fingerprint']);
        }catch(\Throwable){error_log('MANUAL_LINKED_MAIL_RESERVATION_REQUIRES_RECOVERY');}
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
            if(is_string($line['detail']??null)&&preg_match('/Període del curs: ([0-9]{4}-[0-9]{2}-[0-9]{2}) a ([0-9]{4}-[0-9]{2}-[0-9]{2})\.$/D',$line['detail'],$period)
                &&self::withCoursePeriod('',$period[1],$period[2])!==''){
                $format=static fn(string $d)=>substr($d,8,2).'/'.substr($d,5,2).'/'.substr($d,0,4);
                $text.='Dates del curs: '.$format($period[1]).' – '.$format($period[2])."\n";
            }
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
        $preferred=self::preference($db,$actor,$mode,$command,false,$invoice);
        if($preferred!==null)$destination=$preferred['destination'];
        self::assertPreference($f,$preferred,$destination);
        $r=self::render($f,$destination);$repo=new NotificationOutboxRepository(new UuidGenerator());
        $p=$repo->findByIdempotencyKey($db,'MANUAL_LINKED_MAIL|'.$invoice.'|PRIMARY');
        $c=$repo->findByIdempotencyKey($db,'MANUAL_LINKED_MAIL|'.$invoice.'|COPY');
        $chosen=$p===null?($preferred['destination']??null):(json_decode($p['PAYLOAD_JSON'],true)['destination']??null);
        return ['ok'=>true,'status'=>'LINKED_INVOICE_MAIL_PREVIEW','to'=>$r['to'],'copy'=>self::ARCHIVE,'subject'=>$r['subject'],'text'=>$r['text'],
            'contact_email'=>$r['contact_email'],'destination'=>$destination,'selection_locked'=>$preferred!==null,'primary_status'=>$p['STATUS']??null,'copy_status'=>$c['STATUS']??null,'chosen_destination'=>$chosen,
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
            self::assertPreference($f,self::preference($db,$actor,$mode,$command,true,$invoice),$destination);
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
