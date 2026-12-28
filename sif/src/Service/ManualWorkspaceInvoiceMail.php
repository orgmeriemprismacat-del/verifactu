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
    // Legacy compile-time release remains OFF; explicit environment admission is in ManualLinkedRuntime.
    public const TERMINAL_RELEASED=false;
    public const PRIMARY='MANUAL_LINKED_INVOICE_PRIMARY';
    public const COPY='MANUAL_LINKED_INVOICE_COPY';
    public const DIRECT_PRIMARY='UC004_DIRECT_INVOICE_PRIMARY';
    public const DIRECT_COPY='UC004_DIRECT_INVOICE_COPY';
    public const GESTIO='gestio@prisma.cat';
    public const ARCHIVE='resguard.gestio@formacio.prisma.cat';

    public static function enabled():bool
    {return (self::TERMINAL_RELEASED||ManualLinkedRuntime::writeEnabled('MAIL'))&&getenv('SIF_MANUAL_LINKED_INVOICE_MAIL_ENABLED')==='1';}
    // Separate DEV release: do not open the manual workspace terminal.
    public static function directEnabled():bool
    {
        return getenv('SIF_ENV')==='development'
            && getenv('SIF_UC004_TRANSITIONAL_DEV_ENABLED')==='1'
            && getenv('SIF_AEAT_ENABLED')==='0'
            && getenv('SIF_MANUAL_LINKED_INVOICE_MAIL_ENABLED')==='1';
    }

    /** Mail consumption is distinct from authorization to issue or reserve a new invoice. */
    public static function directDeliveryEnabled():bool
    {
        return getenv('SIF_ENV')==='development' ? self::directEnabled()
            : TransitionalCronEnvironment::mailReady('MANUAL') && getenv('SIF_MANUAL_LINKED_INVOICE_MAIL_ENABLED')==='1';
    }

    public static function directDrafts(array $prepared):array
    {
        $p=$prepared['payload'];
        $drafts=self::draftPreviews($p['billing'],$p['lines'],$p['totals']['total'],'Factura','v4');
        $out=[];
        foreach (['CONTACT','GESTIO'] as $destination) {
            if(!isset($drafts[$destination]))continue;
            $d=$drafts[$destination];
            $out[$destination]=['to'=>$d['to'],'subject'=>$d['subject'],'text'=>$d['text'],'html'=>$d['html'],
                'attachment'=>'factura.pdf','copy'=>$drafts['copy'],'fingerprint'=>$d['fingerprint']];
        }
        $out['NONE']=['fingerprint'=>hash('sha256','UC004_NO_MAIL|'.$prepared['fingerprint'])];
        return $out;
    }

    public static function directSelection(array $prepared,mixed $choice):array
    {
        if(!is_array($choice)||array_keys($choice)!==['destination','fingerprint']
            ||!in_array($choice['destination'],['CONTACT','GESTIO','NONE'],true)
            ||!is_string($choice['fingerprint'])||!preg_match('/^[a-f0-9]{64}$/D',$choice['fingerprint']))
            throw SifException::validation('Choose the invoice mail destination before issue');
        if($choice['destination']==='NONE'){
            if(!hash_equals(hash('sha256','UC004_NO_MAIL|'.$prepared['fingerprint']),$choice['fingerprint']))
                throw SifException::conflict('No-mail decision preview changed');
            return $choice;
        }
        if(!self::directEnabled())throw SifException::unavailable('UC004 mail delivery disabled; choose no mail to issue only');
        $p=$prepared['payload'];
        return self::confirmDirectSelection($p,$choice);
    }

    /** Recover previously reviewed v1 choices without changing their durable digest. */
    private static function confirmDirectSelection(array $p,array $choice):array
    {
        $preview=['billing'=>$p['billing'],'lines'=>$p['lines'],'total'=>$p['totals']['total']];
        foreach(['v4','v3','v2','v1'] as $version){
            $drafts=self::draftPreviews($p['billing'],$p['lines'],$p['totals']['total'],'Factura',$version);
            if(hash_equals($drafts[$choice['destination']]['fingerprint']??'', $choice['fingerprint']))
                return self::confirmSelection($preview,$choice,'Factura',$version);
        }
        throw SifException::conflict('Original invoice mail preview changed');
    }

    private static function directVersion(array $p,array $choice):string
    {
        foreach(['v4','v3','v2','v1'] as $v){
            $drafts=self::draftPreviews($p['billing'],$p['lines'],$p['totals']['total'],'Factura',$v);
            if(hash_equals($drafts[$choice['destination']]['fingerprint']??'', $choice['fingerprint']))return $v;
        }
        throw SifException::conflict('Original direct invoice template not found');
    }

    /** In the issuer's transaction, after fiscal acceptance and ALTA. SMTP
     * is never attempted here; both durable notices or neither commit. */
    public static function reserveDirectUc004(PDO $db,array $invoice,array $confirmation,array $choice):array
    {
        if(!$db->inTransaction()||getenv('SIF_ENV')!=='development'
            ||getenv('SIF_UC004_TRANSITIONAL_DEV_ENABLED')!=='1'||getenv('SIF_AEAT_ENABLED')!=='0'
            ||$db->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev'
            ||!self::uuid($invoice['uuid_factura']??null))
            throw SifException::unavailable('UC004 mail reservation outside fiscal transaction');
        $uuid=$invoice['uuid_factura'];$mode='UC004_DIRECT';$destination=$choice['destination'];
        $repo=new NotificationOutboxRepository(new UuidGenerator());
        $query=$db->prepare("SELECT CHANGESET_JSON FROM sif_audit_event
            WHERE RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=? AND ACTION='UC004_DIRECT_MAIL_DECISION'
                AND RESULT='SUCCEEDED' AND SOURCE_CHANNEL='INTRANET' AND SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."' LIMIT 2 FOR UPDATE");
        $query->execute([$uuid]);$rows=$query->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)>1)throw SifException::conflict('Ambiguous UC004 delivery decision');
        if(($invoice['idempotency_reused']??null)===true){
            $prior=count($rows)===1?json_decode($rows[0]['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR):null;
            if(!is_array($prior)||!self::sameSelection($prior['choice']??null,$choice))
                throw SifException::conflict('Original UC004 delivery decision differs or is missing');
            if($destination==='NONE')return ['status'=>'NOT_REQUESTED','destination'=>'NONE'];
            $a=$repo->findByIdempotencyKey($db,'MANUAL_LINKED_MAIL|'.$uuid.'|PRIMARY');
            $b=$repo->findByIdempotencyKey($db,'MANUAL_LINKED_MAIL|'.$uuid.'|COPY');
            if(!$a||!$b||($a['UUID_NOTIFICATION']??null)!==($prior['primary']??null)
                ||($b['UUID_NOTIFICATION']??null)!==($prior['copy']??null)
                ||($a['TEMPLATE_CODE']??null)!==self::DIRECT_PRIMARY||($b['TEMPLATE_CODE']??null)!==self::DIRECT_COPY)
                throw SifException::conflict('Original UC004 delivery reservation missing');
            return ['status'=>'QUEUED','destination'=>$destination,'primary_status'=>$a['STATUS'],'copy_status'=>$b['STATUS']];
        }
        if($rows!==[])throw SifException::conflict('Existing UC004 mail decision');
        $primary=null;$copy=null;
        if($destination!=='NONE'){
            if(!self::directEnabled())throw SifException::unavailable('UC004 mail delivery disabled');
            $f=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$uuid);
            $payload=$f['payload'];
            $verified=self::confirmDirectSelection($payload,['destination'=>$destination,'fingerprint'=>$choice['fingerprint']]);
            if(!self::sameSelection($verified,$choice))throw SifException::conflict('UC004 frozen mail preview changed');
            $version=self::directVersion($payload,$choice);
            $primary=$repo->enqueue($db,self::identity($f,self::render($f,$destination,$version),$destination,$uuid,$mode,$version));
            $copy=$repo->enqueue($db,self::identity($f,self::render($f,'COPY',$version),'COPY',$uuid,$mode,$version));
            if(($primary['idempotency_reused']??null)!==false||($copy['idempotency_reused']??null)!==false)
                throw SifException::conflict('Existing fiscal delivery reservation');
        }
        $base=['request_id'=>$confirmation['request_id'],'correlation_id'=>$uuid,'result'=>'SUCCEEDED',
            'resource_type'=>'FACTURA','resource_id'=>$uuid,'source_environment'=>ManualLinkedRuntime::auditEnvironment(),
            'source_channel'=>'INTRANET','actor_type'=>'HUMAN','actor_id'=>$confirmation['actor_id']];
        $evidence=['mode'=>$mode,'destination'=>$destination,'choice'=>$choice,
            'primary'=>$primary['uuid_notification']??null,'copy'=>$copy['uuid_notification']??null];
        $audit=new SifAuditEventRepository();
        $audit->append($db,$base+['action'=>'UC004_DIRECT_MAIL_DECISION','reason_code'=>'EXPLICIT_PREVIEW','changeset'=>$evidence]);
        if($destination!=='NONE'){
            $audit->append($db,$base+['action'=>'MANUAL_LINKED_INVOICE_MAIL','reason_code'=>'PRIMARY_AND_ARCHIVE','changeset'=>$evidence]);
        }
        return $destination==='NONE'?['status'=>'NOT_REQUESTED','destination'=>'NONE']:
            ['status'=>'QUEUED','destination'=>$destination,'primary_status'=>'PENDING','copy_status'=>'PENDING'];
    }

    private static function uuid(mixed $v):bool
    {return is_string($v)&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$v)===1;}
    private static function authorize(PDO $db,array $cfg,array $actor,string $mode,string $command,string $invoice):void
    {
        if(!((($cfg['env']??null)==='development'&&getenv('SIF_ENV')==='development')||ManualLinkedRuntime::active())
            ||$db->query('SELECT DATABASE()')->fetchColumn()!==ManualLinkedRuntime::schema('sif')||!self::uuid($command)||!self::uuid($invoice))
            throw SifException::unavailable('Manual linked invoice mail requires DEV identity');
        (new InternalInvoiceIssueScopeResolver((array)($cfg['invoice_issue']['write_roles']??[])))->resolve($actor);
        if($mode==='RECTIFICATION'){
            (new InternalRectificationScopeResolver((array)($cfg['rectification']['write_roles']??[])))->resolve($actor);
            $q=$db->prepare("SELECT UUID_EVENT FROM sif_audit_event
                WHERE ACTION='RECTIFICATION_CONFIRM' AND RESULT IN ('SUCCEEDED','REUSED') AND RESOURCE_TYPE='FACTURA'
                AND RESOURCE_ID=? AND BINARY ACTOR_ID=BINARY ? AND SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."'
                AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.classification.decision_event_uuid'))=? LIMIT 1");
            $q->execute([$invoice,$actor['actor_id'],$command]);
            if($q->fetchColumn()===false)throw SifException::forbidden('Rectification command result not verified');
            return;
        }
        if($mode==='UC004')$r=(new ManualWorkspaceUc004Command())->status($db,$cfg,$actor,$command);
        elseif($mode==='HISTORICAL_FISCAL')$r=(new ManualWorkspaceHistoricalFiscalCommand())->status($db,$cfg,$actor,$command);
        elseif($mode==='SHARED_FISCAL')$r=(new ManualWorkspaceSharedFiscalCommand())->status($db,$cfg,$actor,$command);
        elseif($mode==='UC023')$r=(new ManualWorkspaceUc023Command())->status($db,$cfg,$actor,$command);
        elseif($mode==='SPECIALIST'){
            $r=(new ManualWorkspaceSpecialistCommand())->status($db,$cfg,$actor,$command);
            if(($r['operation']??null)!=='ISSUE')throw SifException::forbidden('Specialist payment does not authorize fiscal mail');
        }elseif($mode==='COLLECTION'){
            $r=(new ManualLinkedCollectionCommand())->status($db,$cfg,$actor,$command);
            if(($r['status']??null)==='OUTCOME_UNCERTAIN')$r=(new ManualWorkspaceSharedCollection())->status($db,$cfg,$actor,$command);
        }else throw SifException::validation('Unsupported original invoice delivery owner');
        $expected=match($mode){'UC004'=>'UC004_COMMITTED','UC023'=>'UC023_COMMITTED','SHARED_FISCAL'=>'SHARED_FISCAL_COMMITTED','HISTORICAL_FISCAL'=>'HISTORICAL_FISCAL_COMMITTED','SPECIALIST'=>'SPECIALIST_COMMITTED',default=>'COLLECTION_COMMITTED'};
        if(($r['status']??null)!==$expected||($r['command_id']??null)!==$command
            ||($r['can_repeat']??null)!==false
            ||(!(($r['uuid_factura']??null)===$invoice)&&!in_array($invoice,array_column($r['invoices']??[],'uuid_factura'),true)))
            throw SifException::forbidden('Committed workspace invoice not verified');
    }

    /** Same exact template for preview and SMTP; no payment fact asserted. */
    public static function render(array $frozen,string $destination,string $version='v1'):array
    {
        $invoice=$frozen['invoice'];$payload=$frozen['payload'];
        if(($invoice['invoice_status']??null)!=='ISSUED'||!self::uuid($invoice['uuid_factura']??null)
            ||!is_string($invoice['num_visible']??null)||!preg_match('~^[A-Za-z0-9._/-]{1,40}$~D',$invoice['num_visible'])
            ||!is_string($frozen['record']['hash']??null)||!preg_match('/^[a-f0-9]{64}$/D',$frozen['record']['hash']))
            throw SifException::conflict('Immutable issued invoice is required');
        $type=str_starts_with((string)$invoice['type'],'R')?'Factura rectificativa':'Factura';
        return self::compose($payload,$type,$invoice['num_visible'],$destination,$version);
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
    public static function draftPreviews(array $billing,array $lines,string $total,string $type='Factura',string $version='v1'):array
    {
        if(!in_array($type,['Factura','Factura rectificativa'],true))throw SifException::validation('Invalid draft mail type');
        $p=['billing'=>$billing,'lines'=>$lines,'totals'=>['total'=>$total]];
        $gestio=self::compose($p,$type,'Pendent d’emissió','GESTIO',$version);
        $out=['GESTIO'=>$gestio+['fingerprint'=>self::messageHash($gestio)],'copy'=>self::ARCHIVE];
        if($gestio['contact_available']){
            $contact=self::compose($p,$type,'Pendent d’emissió','CONTACT',$version);
            $out['CONTACT']=$contact+['fingerprint'=>self::messageHash($contact)];
        }
        return $out;
    }

    /** Match the exact previously displayed template (including recipient and
     * dates). Only a destination enum and digest cross the browser boundary. */
    public static function confirmSelection(array $preview,mixed $choice,string $type='Factura',string $version='v1'):array
    {
        if(!is_array($choice)||array_keys($choice)!==['destination','fingerprint']
            ||!in_array($choice['destination'],['GESTIO','CONTACT'],true)
            ||!is_string($choice['fingerprint'])||!preg_match('/^[a-f0-9]{64}$/D',$choice['fingerprint']))
            throw SifException::validation('Choose the invoice mail destination before issue');
        $drafts=self::draftPreviews($preview['billing'],self::previewLines($preview['lines'],$preview['product']??[]),$preview['total'],$type,$version);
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
                AND SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."'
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
        if(!in_array($mode,['UC004','UC023','SHARED_FISCAL','HISTORICAL_FISCAL','SPECIALIST'],true))return null;
        $type=match($mode){'SHARED_FISCAL'=>'MANUAL_SHARED_FISCAL_COMMAND','HISTORICAL_FISCAL'=>ManualWorkspaceHistoricalFiscalCommand::RESOURCE,'SPECIALIST'=>ManualWorkspaceSpecialistCommand::RESOURCE,default=>$mode.'_WORKSPACE_COMMAND'};
        $q=$db->prepare("SELECT CHANGESET_JSON FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND REQUEST_ID=?
            AND BINARY ACTOR_ID=BINARY ? AND ACTION='DISPATCH' AND RESULT='REQUESTED'
            AND SOURCE_ENVIRONMENT='".ManualLinkedRuntime::auditEnvironment()."' AND SOURCE_CHANNEL='INTRANET' LIMIT 2".($locked?' FOR UPDATE':''));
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

    private static function compose(array $payload,string $type,string $number,string $destination,string $version='v1'):array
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
        if($version==='v4'){
            if($type!=='Factura')throw SifException::conflict('Before-payment template requires ordinary invoice');
            return ['to'=>$to,'contact_available'=>$contact,'contact_email'=>$contact?$email:null]
                +BeforePaymentInvoiceMailTemplate::formation($payload,$number,$total,null,$number==='Pendent d’emissió');
        }
        if(in_array($version,['v2','v3'],true)){
            if($type!=='Factura')throw SifException::conflict('Before-payment template requires ordinary invoice');
            return BeforePaymentInvoiceMailTemplate::compose($payload,$number,$to,$contact,$email,$version==='v3');
        }
        if($version!=='v1')throw SifException::conflict('Unknown invoice mail template');
        $text.="Adjunt: factura.pdf\nPrisMa";
        $html='<p>'.nl2br(htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')).'</p>';
        return ['to'=>$to,'subject'=>$subject,'text'=>$text,'html'=>$html,'contact_available'=>$contact,'contact_email'=>$contact?$email:null];
    }
    private static function identity(array $frozen,array $rendered,string $destination,string $command,string $mode,string $version='v1'):array
    {
        $invoice=$frozen['invoice']['uuid_factura'];$copy=$destination==='COPY';$key='MANUAL_LINKED_MAIL|'.$invoice.'|'.($copy?'COPY':'PRIMARY');
        return ['idempotency_key'=>$key,'template_code'=>$mode==='UC004_DIRECT'?($copy?self::DIRECT_COPY:self::DIRECT_PRIMARY):($copy?self::COPY:self::PRIMARY),'template_version'=>$version,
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
                    'source_environment'=>ManualLinkedRuntime::auditEnvironment(),'source_channel'=>'INTRANET','actor_type'=>'HUMAN','actor_id'=>$actor['actor_id'],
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
        $direct=in_array($row['TEMPLATE_CODE']??null,[self::DIRECT_PRIMARY,self::DIRECT_COPY],true);
        if(!($direct?self::directDeliveryEnabled():(ManualLinkedRuntime::suffix()!==null?TransitionalCronEnvironment::mailReady('MANUAL'):self::enabled()))||!in_array($row['TEMPLATE_CODE']??null,[self::PRIMARY,self::COPY,self::DIRECT_PRIMARY,self::DIRECT_COPY],true)
            ||!in_array($row['TEMPLATE_VERSION']??null,$direct?['v1','v2','v3','v4']:['v1'],true)||!in_array($row['STATUS']??null,['PENDING','SENDING'],true))
            throw SifException::conflict('Linked invoice delivery is disabled or not trusted');
        $p=json_decode((string)($row['PAYLOAD_JSON']??''),true,32,JSON_THROW_ON_ERROR);
        if(!is_array($p)||!self::uuid($p['invoice_uuid']??null)||!self::uuid($p['command_id']??null))
            throw SifException::conflict('Invalid linked invoice notice identity');
        if($direct!== (($p['mode']??null)==='UC004_DIRECT') || ($direct && $p['command_id']!==$p['invoice_uuid']))
            throw SifException::conflict('UC004 delivery mode mismatch');
        $f=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$p['invoice_uuid']);
        if(getenv('SIF_ENV')!=='development' && (($f['payload']['fiscal_qr_enabled']??null)!==false
            || ($f['payload']['aeat_send_enabled_at_issue']??null)!==false))
            throw SifException::conflict('Original direct invoice is not transitional');
        $r=self::render($f,$p['destination'],$row['TEMPLATE_VERSION']);
        $m=self::identity($f,$r,$p['destination'],$p['command_id'],$p['mode'],$row['TEMPLATE_VERSION']);
        foreach(['idempotency_key','template_code','template_version','recipient_type','recipient_hash','uuid_factura','uuid_payment','correlation_id'] as $k)
            if(($row[strtoupper($k)]??null)!==$m[$k])throw SifException::conflict('Linked invoice delivery identity differs');
        $expected=$m['payload'];ksort($expected);ksort($p);
        if($expected!==$p)throw SifException::conflict('Linked invoice message changed');
        $field=$p['destination']==='COPY'?'copy':'primary';
        $audit=$db->prepare("SELECT UUID_EVENT FROM sif_audit_event WHERE ACTION='MANUAL_LINKED_INVOICE_MAIL'
            AND RESULT='SUCCEEDED' AND RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=? AND CORRELATION_ID=?
            AND SOURCE_ENVIRONMENT=? AND REASON_CODE='PRIMARY_AND_ARCHIVE'
            AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,?))=? LIMIT 1");
        $audit->execute([$p['invoice_uuid'],$p['command_id'],strtoupper((string)getenv('SIF_ENV')),'$.'.$field,$row['UUID_NOTIFICATION']]);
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
