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
        $presentation=Uc004InvoicePresentation::from($p);
        $drafts=self::draftPreviews($p['billing'],$p['lines'],$p['totals']['total'],'Factura',$presentation!==null?(($presentation['version']??1)===2?'v8':'v7'):'v5',$presentation);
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
        $presentation=Uc004InvoicePresentation::from($p);
        $preview=['billing'=>$p['billing'],'lines'=>$p['lines'],'total'=>$p['totals']['total'],'presentation'=>$presentation];
        foreach($presentation!==null?(($presentation['version']??1)===2?['v8']:['v7']):['v5','v4','v3','v2','v1'] as $version){
            $drafts=self::draftPreviews($p['billing'],$p['lines'],$p['totals']['total'],'Factura',$version,$presentation);
            if(hash_equals($drafts[$choice['destination']]['fingerprint']??'', $choice['fingerprint']))
                return self::confirmSelection($preview,$choice,'Factura',$version);
        }
        throw SifException::conflict('Original invoice mail preview changed');
    }

    private static function directVersion(array $p,array $choice):string
    {
        $presentation=Uc004InvoicePresentation::from($p);
        foreach($presentation!==null?(($presentation['version']??1)===2?['v8']:['v7']):['v5','v4','v3','v2','v1'] as $v){
            $drafts=self::draftPreviews($p['billing'],$p['lines'],$p['totals']['total'],'Factura',$v,$presentation);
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
            return ['status'=>'QUEUED','destination'=>$destination,'primary_status'=>$a['STATUS'],'copy_status'=>$b['STATUS'],'template_version'=>$a['TEMPLATE_VERSION']];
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
            ['status'=>'QUEUED','destination'=>$destination,'primary_status'=>'PENDING','copy_status'=>'PENDING','template_version'=>$version];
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
    public static function draftPreviews(array $billing,array $lines,string $total,string $type='Factura',string $version='v9',?array $presentation=null):array
    {
        if(!in_array($type,['Factura','Factura rectificativa'],true))throw SifException::validation('Invalid draft mail type');
        $p=['billing'=>$billing,'lines'=>$lines,'totals'=>['total'=>$total]];
        if($presentation!==null)$p['uc004_presentation']=$presentation;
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
    public static function confirmSelection(array $preview,mixed $choice,string $type='Factura',string $version='linked'):array
    {
        if(!is_array($choice)||array_keys($choice)!==['destination','fingerprint']
            ||!in_array($choice['destination'],['GESTIO','CONTACT'],true)
            ||!is_string($choice['fingerprint'])||!preg_match('/^[a-f0-9]{64}$/D',$choice['fingerprint']))
            throw SifException::validation('Choose the invoice mail destination before issue');
        [$matched,$selected]=self::matchDraft($preview,$choice,$type,$version);
        return $choice+['recipient_hash'=>hash('sha256',$selected['to'])];
    }

    /** Existing confirmed hashes stay valid; only new drafts use the new versions.
     * 'before' is selected exclusively by the original unpaid issue owner. */
    private static function matchDraft(array $preview,array $choice,string $type,string $version):array
    {
        $versions=match($version){'linked'=>['v9','v6','v1'],'before'=>['v10','v5','v1'],'specialist'=>['v10','v9','v5','v6','v1'],default=>[$version]};
        foreach($versions as $v){
            $drafts=self::draftPreviews($preview['billing'],self::previewLines($preview['lines'],$preview['product']??[]),$preview['total'],$type,$v,$preview['presentation']??null);
            $selected=$drafts[$choice['destination']]??null;
            if(is_array($selected)&&hash_equals($selected['fingerprint'],$choice['fingerprint']))return [$v,$selected];
        }
        throw SifException::conflict('Original invoice mail preview changed');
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

    private static function preferenceVersion(array $frozen,?array $choice,string $destination,string $mode):string
    {
        if($choice===null)return $mode==='UC004'?'v5':'v6';
        $p=$frozen['payload'];
        $type=str_starts_with((string)$frozen['invoice']['type'],'R')?'Factura rectificativa':'Factura';
        [$version,$selected]=self::matchDraft(['billing'=>$p['billing'],'lines'=>$p['lines'],'total'=>$p['totals']['total']],
            $choice,$type,match($mode){'UC004'=>'before','SPECIALIST'=>'specialist',default=>'linked'});
        if($destination!==$choice['destination']||!hash_equals($choice['recipient_hash'],hash('sha256',$selected['to'])))
            throw SifException::conflict('Already confirmed invoice delivery destination differs');
        return $version;
    }

    /** Postcommit only. A failed outbox reservation cannot turn a committed
     * fiscal operation into a retryable invoice. The journal supports recovery. */
    public static function continueCommitted(PDO $db,array $cfg,array $actor,string $mode,string $command,string $invoice):string
    {
        if(!self::enabled())return 'PENDING_DISABLED';
        try{
            $self=new self();$choice=self::preference($db,$actor,$mode,$command,false,$invoice);
            if($choice===null)return 'NOT_REQUESTED';
            $p=$self->preview($db,$cfg,$actor,$mode,$command,$invoice,$choice['destination']);
            $q=$self->queue($db,$cfg,$actor,$mode,$command,$invoice,$choice['destination'],$p['fingerprint']);
            // Reservation is not SMTP delivery. Both original identities were
            // checked by queue(), even on idempotent reuse.
            return is_string($q['primary_status']??null)&&is_string($q['copy_status']??null)
                ?'RESERVED':'PENDING_RECOVERY';
        }catch(\Throwable){error_log('MANUAL_LINKED_MAIL_RESERVATION_REQUIRES_RECOVERY');return 'PENDING_RECOVERY';}
    }

    /** Recover delivery only from the committed, proof-bound external TPV
     * custody row. Reserve both notices once per actual invoice, never email
     * another partition or send an SMTP message in the fiscal transaction. */
    /** New receipt plans pin the template; committed legacy plans keep their
     * original outbox identity (and must never enqueue a second notification). */
    public const EXTERNAL_TPV_TEMPLATE = 'v9';
    public static function externalTpvTemplateVersion(array $choice):string
    {
        $version=array_key_exists('template_version',$choice)?$choice['template_version']:'v6';
        if(!in_array($version,['v6',self::EXTERNAL_TPV_TEMPLATE],true))
            throw SifException::conflict('Invalid external receipt mail template');
        return $version;
    }

    public static function continueExternalTpv(PDO $db,array $data):array
    {
        if(($data['plan']['mail']??[])===[])return ['status'=>'NOT_REQUESTED'];
        if(!self::enabled())return ['status'=>'PENDING_DISABLED'];
        try{
            return (new \Prisma\Sif\Database\TransactionRunner($db))->run(static function(PDO $tx)use($data):array{
                $d=ManualExternalTpvInvoiceReceipt::verified($tx,$data['row']['UUID_PAYMENT']);
                if($d['row']['UUID_AUTHORIZATION']!==$data['row']['UUID_AUTHORIZATION']||!isset($d['plan']['first_issue']))
                    throw SifException::conflict('Original external invoice delivery custody differs');
                $repo=new NotificationOutboxRepository(new UuidGenerator());$audit=new SifAuditEventRepository();
                $command=$d['row']['UUID_AUTHORIZATION'];$actor=$d['row']['AUTHORIZED_BY'];$out=[];
                foreach($d['plan']['mail'] as $invoice=>$choice){
                    if(!in_array($invoice,array_column($d['plan']['allocations'],'uuid_factura'),true)
                        ||!in_array($choice['destination'],['CONTACT','GESTIO'],true))
                        throw SifException::conflict('External delivery does not belong to original receipt');
                    $f=(new InvoiceDocumentSnapshotRepository())->loadFrozen($tx,$invoice);
                    $version=self::externalTpvTemplateVersion($choice);
                    $r=self::render($f,$choice['destination'],$version);
                    if($choice['fiscal_hash']!==$f['record']['hash']||!hash_equals($choice['recipient_hash'],hash('sha256',$r['to'])))
                        throw SifException::conflict('External invoice mail recipient has changed');
                    $primary=$repo->enqueue($tx,self::identity($f,$r,$choice['destination'],$command,'EXTERNAL_TPV_FIRST',$version));
                    $copy=$repo->enqueue($tx,self::identity($f,self::render($f,'COPY',$version),'COPY',$command,'EXTERNAL_TPV_FIRST',$version));
                    if(($primary['idempotency_reused']??null)===false){
                        $audit->append($tx,['request_id'=>$command,'correlation_id'=>$command,'action'=>'MANUAL_LINKED_INVOICE_MAIL','result'=>'SUCCEEDED',
                            'resource_type'=>'FACTURA','resource_id'=>$invoice,'source_environment'=>ManualLinkedRuntime::auditEnvironment(),
                            'source_channel'=>'INTRANET','actor_type'=>'HUMAN','actor_id'=>$actor,'reason_code'=>'PRIMARY_AND_ARCHIVE',
                            'changeset'=>['primary'=>$primary['uuid_notification'],'copy'=>$copy['uuid_notification'],'mode'=>'EXTERNAL_TPV_FIRST','destination'=>$choice['destination']]]);
                    }
                    $out[$invoice]=['primary'=>$primary['uuid_notification'],'copy'=>$copy['uuid_notification']];
                }
                return ['status'=>'RESERVED','invoices'=>$out];
            });
        }catch(\Throwable $e){
            error_log('MANUAL_EXTERNAL_TPV_MAIL_RESERVATION_REQUIRES_RECOVERY '.get_class($e));
            return ['status'=>'PENDING_RECOVERY'];
        }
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
        if(in_array($version,['v7','v8'],true)){
            if($type!=='Factura'||Uc004InvoicePresentation::from($payload)===null)throw SifException::conflict('UC004 v7 presentation missing');
            return ['to'=>$to,'contact_available'=>$contact,'contact_email'=>$contact?$email:null]
                +BeforePaymentInvoiceMailTemplate::formation($payload,$number,$destination==='COPY'?null:$total,null,$number==='Pendent d’emissió',
                    $number==='Pendent d’emissió'?'factura.pdf':self::filename($number),'Factura de formació',$type,true,[],true,$version==='v8');
        }
        if(in_array($version,['v9','v10'],true)){
            if($version==='v10'&&$type!=='Factura')throw SifException::conflict('Before-payment template requires ordinary invoice');
            $pending=$version==='v10'&&$destination!=='COPY'?$total:null;
            $name=$number==='Pendent d’emissió'?'factura.pdf':self::filename($number);
            return ['to'=>$to,'contact_available'=>$contact,'contact_email'=>$contact?$email:null]
                +BeforePaymentInvoiceMailTemplate::formation($payload,$number,$pending,null,$number==='Pendent d’emissió',$name,
                    $type==='Factura rectificativa'?$type:'Factura de formació',$type,true,[],false,false,true);
        }
        if(in_array($version,['v5','v6'],true)){
            if($version==='v5'&&$type!=='Factura')throw SifException::conflict('Before-payment template requires ordinary invoice');
            // No bearer in a preview or the immutable outbox identity. A copy
            // is an archive of the fiscal document, not a payment invitation.
            $pending=$version==='v5'&&$destination!=='COPY'?$total:null;
            $name=$number==='Pendent d’emissió'?'factura.pdf':self::filename($number);
            return ['to'=>$to,'contact_available'=>$contact,'contact_email'=>$contact?$email:null]
                +BeforePaymentInvoiceMailTemplate::formation($payload,$number,$pending,null,$number==='Pendent d’emissió',$name,
                    $type==='Factura rectificativa'?$type:'Factura de formació',$type,true);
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
        $version=self::preferenceVersion($f,$preferred,$destination,$mode);
        $repo=new NotificationOutboxRepository(new UuidGenerator());
        $p=$repo->findByIdempotencyKey($db,'MANUAL_LINKED_MAIL|'.$invoice.'|PRIMARY');
        $c=$repo->findByIdempotencyKey($db,'MANUAL_LINKED_MAIL|'.$invoice.'|COPY');
        $chosen=$p===null?($preferred['destination']??null):(json_decode($p['PAYLOAD_JSON'],true)['destination']??null);
        if($p!==null){
            $version=$p['TEMPLATE_VERSION'];
            if($chosen!==null)$destination=$chosen;
        }
        $r=self::render($f,$destination,$version);
        // Keep the reservation fingerprint stable, even if a customer pays
        // after the draft. The staff preview never contains an active bearer.
        $display=in_array($version,['v5','v7','v8','v9','v10'],true)&&($f['invoice']['payment_status']??null)!=='PENDING'
            ?self::deliveryRender($f,$r,null,null,in_array($version,['v7','v8'],true),$version==='v8',in_array($version,['v9','v10'],true)):$r;
        return ['ok'=>true,'status'=>'LINKED_INVOICE_MAIL_PREVIEW','to'=>$r['to'],'copy'=>self::ARCHIVE,'subject'=>$display['subject'],'text'=>$display['text'],'html'=>$display['html'],
            'payment_options_verified_at_delivery'=>in_array($version,['v5','v6','v7','v8','v9','v10'],true),
            'contact_email'=>$r['contact_email'],'destination'=>$destination,'selection_locked'=>$preferred!==null||$p!==null,'primary_status'=>$p['STATUS']??null,'copy_status'=>$c['STATUS']??null,'chosen_destination'=>$chosen,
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
            $f=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$invoice);
            $version=self::preferenceVersion($f,self::preference($db,$actor,$mode,$command,true,$invoice),$destination,$mode);
            $repo=new NotificationOutboxRepository(new UuidGenerator());
            $existing=$repo->findByIdempotencyKey($db,'MANUAL_LINKED_MAIL|'.$invoice.'|PRIMARY');
            if($existing!==null)$version=$existing['TEMPLATE_VERSION'];
            $r=self::render($f,$destination,$version);
            if(!hash_equals($fingerprint,self::messageHash($r)))throw SifException::conflict('Mail preview changed');
            $primary=$repo->enqueue($db,self::identity($f,$r,$destination,$command,$mode,$version));
            $copy=$repo->enqueue($db,self::identity($f,self::render($f,'COPY',$version),'COPY',$command,$mode,$version));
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
    public function prepare(PDO $db,array $row,string $root,?PDO $web=null,bool $allowPublish=false,?\Closure $linkWeb=null,?\Closure $directUc004Collection=null):array
    {
        $direct=in_array($row['TEMPLATE_CODE']??null,[self::DIRECT_PRIMARY,self::DIRECT_COPY],true);
        if(!($direct?self::directDeliveryEnabled():(ManualLinkedRuntime::suffix()!==null?TransitionalCronEnvironment::mailReady('MANUAL'):self::enabled()))||!in_array($row['TEMPLATE_CODE']??null,[self::PRIMARY,self::COPY,self::DIRECT_PRIMARY,self::DIRECT_COPY],true)
            ||!in_array($row['TEMPLATE_VERSION']??null,$direct?['v1','v2','v3','v4','v5','v7','v8']:['v1','v5','v6','v9','v10'],true)||!in_array($row['STATUS']??null,['PENDING','SENDING'],true))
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
        $audit=$db->prepare("SELECT ACTOR_ID FROM sif_audit_event WHERE ACTION='MANUAL_LINKED_INVOICE_MAIL'
            AND RESULT='SUCCEEDED' AND RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=? AND CORRELATION_ID=?
            AND SOURCE_ENVIRONMENT=? AND REASON_CODE='PRIMARY_AND_ARCHIVE'
            AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,?))=? LIMIT 1");
        $audit->execute([$p['invoice_uuid'],$p['command_id'],strtoupper((string)getenv('SIF_ENV')),'$.'.$field,$row['UUID_NOTIFICATION']]);
        $actor=$audit->fetchColumn();
        if(!is_string($actor)||$actor==='')throw SifException::conflict('Original linked delivery reservation unavailable');
        $q=$db->prepare("SELECT STORAGE_REF,PATH_FITXER,HASH_FITXER FROM factura_documents WHERE UUID_FACTURA=? AND TIPUS='PDF' AND ESTAT IN ('READY','ARCHIVED') ORDER BY ID DESC LIMIT 1");
        $q->execute([$p['invoice_uuid']]);$doc=$q->fetch(PDO::FETCH_ASSOC);
        if(!is_array($doc))return ['ready'=>false,'reason'=>'WAIT_DOCUMENT'];
        $path=trim((string)($doc['STORAGE_REF']??''));if($path==='')$path=(string)$doc['PATH_FITXER'];
        $bytes=(new PrivateDocumentStore($root))->readVerified($path,(string)$doc['HASH_FITXER']);
        $name='factura.pdf';
        if(in_array($row['TEMPLATE_VERSION'],['v5','v6','v7','v8','v9','v10'],true)){
            $name=self::filename($f['invoice']['num_visible']);
            if($p['destination']!=='COPY'&&$f['invoice']['type']==='F1'
                &&in_array($f['invoice']['payment_status'],['PENDING','PARTIAL'],true)){
                $paymentDb=$db;$paymentWeb=$web;$resolveWeb=$linkWeb;
                if($direct&&$directUc004Collection!==null&&InvoicePaymentLinkRuntime::enabled()){
                    // The notice, frozen F1, original audit and PDF have all
                    // been verified above. Do not use the SMTP read-only
                    // session or grant a generic shared owner to other mail.
                    try{[$paymentDb,$paymentWeb]=$directUc004Collection();}
                    catch(\Throwable $e){
                        return self::waitForLink(InvoicePaymentLinkService::logFailure('MAIL_OWNER',$e));
                    }
                    $resolveWeb=null;
                }
                $presentation=self::paymentPresentation($paymentDb,$paymentWeb,$f,$p['mode'],$actor,in_array($row['TEMPLATE_VERSION'],['v5','v7','v8','v10'],true),$allowPublish,$resolveWeb);
                if(!$presentation['ready'])return $presentation;
                $r=self::deliveryRender($f,$r,$presentation['pending'],$presentation['url'],in_array($row['TEMPLATE_VERSION'],['v7','v8'],true),$row['TEMPLATE_VERSION']==='v8',in_array($row['TEMPLATE_VERSION'],['v9','v10'],true));
            }elseif(in_array($row['TEMPLATE_VERSION'],['v9','v10'],true)||(in_array($row['TEMPLATE_VERSION'],['v5','v7','v8'],true)&&$p['destination']!=='COPY')){
                $r=self::deliveryRender($f,$r,null,null,in_array($row['TEMPLATE_VERSION'],['v7','v8'],true),$row['TEMPLATE_VERSION']==='v8',in_array($row['TEMPLATE_VERSION'],['v9','v10'],true));
            }
        }
        return ['ready'=>true,'to'=>$r['to'],'subject'=>$r['subject'],'text'=>$r['text'],'html'=>$r['html'],
            'attachments'=>[['name'=>$name,'bytes'=>$bytes]],'archive_payment_copy'=>false];
    }

    private static function filename(string $number):string
    {return 'Factura_'.preg_replace('/[^A-Za-z0-9._-]/','_',$number).'.pdf';}

    /** Stable reservation hash covers the frozen fiscal body; only the
     * authorized, revalidated presentation is injected at dispatch. The
     * worker compares the entire result again after its exclusive claim. */
    public static function deliveryRender(array $f,array $base,?string $pending,?string $url,bool $modern=false,bool $minimal=false,bool $detailed=false):array
    {
        if(($f['invoice']['type']??null)!=='F1'||!in_array($f['invoice']['payment_status']??null,['PENDING','PARTIAL'],true)){
            $pending=null;$url=null;
        }
        if($pending!==null&&ManualLinkedSettlementPolicy::cents($pending)<=0)$pending=null;
        if($pending===null)$url=null;
        $type=$detailed&&str_starts_with((string)($f['invoice']['type']??''),'R')?'Factura rectificativa':'Factura';
        return array_replace($base,BeforePaymentInvoiceMailTemplate::formation($f['payload'],$f['invoice']['num_visible'],
            $pending,$url,false,self::filename($f['invoice']['num_visible']),'Factura de formació',$type,true,[],$modern,$minimal,$detailed,($f['invoice']['payment_status']??null)==='PAID'));
    }

    /** Reuse the native custody owner, never mint a token or a payment
     * intention here. A real preclaim invocation can recover publication
     * after the original fiscal commit; dry run and postclaim only read.
     * No shared/mismatched fiscal document or uncertain amount is payable. */
    private static function paymentPresentation(PDO $db,?PDO $web,array $f,string $mode,string $actor,bool $mayPublish,bool $allowPublish,?\Closure $linkWeb=null):array
    {
        $neutral=['ready'=>true,'pending'=>null,'url'=>null];
        if(($f['invoice']['type']??null)!=='F1'||!in_array($f['invoice']['payment_status']??null,['PENDING','PARTIAL'],true))return $neutral;
        if(!in_array($mode,['UC004','UC004_DIRECT','SPECIALIST','UC023','SHARED_FISCAL','HISTORICAL_FISCAL','COLLECTION','EXTERNAL_TPV_FIRST'],true)
            ||($mayPublish&&!in_array($mode,['UC004','UC004_DIRECT','SPECIALIST'],true)))throw SifException::conflict('Invalid integrated payment mail owner');
        $invoice=$f['invoice']['uuid_factura'];
        $publicationFailure=null;
        try{
            // Exact confirmed balance, no inferred bank payments. Do not send
            // collection instructions across later corrections or live orders.
            if($db->inTransaction()||!$db->beginTransaction())throw SifException::unavailable('Invoice mail balance unavailable');
            try{
                InvoicePaymentReservationGuard::assertAvailable($db,$invoice);
                $state=InvoicePaymentLinkService::one($db,'SELECT ESTAT_COBRAMENT FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
                if(($state['ESTAT_COBRAMENT']??null)!==$f['invoice']['payment_status']||
                    InvoicePaymentLinkService::one($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1',[$invoice]))return $neutral;
                $total=ManualLinkedSettlementPolicy::cents($f['payload']['totals']['total']);
                $paid=ManualLinkedSettlementPolicy::cents((new ConfirmedInvoicePaymentBalanceReader())->totalForInvoice($db,$invoice));
                $pending=$total-$paid;
                // Direct allocations are enough for a bank-only presentation
                // only when they reconcile with the fiscal payment state. The
                // native link scope can represent richer multi-line economics.
                $bank=$pending>0&&(($paid===0)===($state['ESTAT_COBRAMENT']==='PENDING'))
                    ?['ready'=>true,'pending'=>ManualLinkedSettlementPolicy::money($pending),'url'=>null]:$neutral;
            }finally{if($db->inTransaction())$db->rollBack();}
            if(!InvoicePaymentLinkRuntime::enabled())return $bank;
            if($linkWeb!==null)$web=$linkWeb();
            if($web===null)throw SifException::unavailable('Payment link source unavailable');
            $service=new InvoicePaymentLinkService();
            $link=$service->manage($db,$web,$invoice,'READ',0,'MAIL_WORKER');
            $directRecovery=$mode==='UC004_DIRECT'&&$mayPublish;
            if($mayPublish&&($link['state']??null)==='NOT_CREATED'
                &&(($link['eligible']??false)===true||$directRecovery)){
                if(!$allowPublish)return self::waitForLink(InvoicePaymentLinkDiagnostic::waiting('READ_ONLY'));
                // READ can report REVIEW while the V7 projection still needs
                // its canonical postcommit recovery. PUBLISH first runs that
                // owner, then revalidates the full live scope and bank fence.
                // Never rotate an existing token or publish a foreign root
                // through the direct single-invoice notice.
                if(!$directRecovery||InvoicePaymentLinkService::collectionRoot($db,$invoice)===$invoice){
                    try{$service->publishAfterIssue($db,$web,$invoice,$actor);}
                    catch(SifException $e){
                        $publicationFailure=InvoicePaymentLinkService::logFailure('MAIL_PUBLISH',$e);
                        if($e->getCode()!==409)throw $e;
                    }
                    $link=$service->manage($db,$web,$invoice,'READ',0,'MAIL_WORKER');
                }elseif($directRecovery){
                    return self::waitForLink(InvoicePaymentLinkDiagnostic::waiting('FOREIGN_ROOT'));
                }
                if(($link['state']??null)==='NOT_CREATED'&&($link['eligible']??false)===true)
                    return self::waitForLink($publicationFailure??InvoicePaymentLinkDiagnostic::waiting(self::safeLinkState($link)));
            }
            $live=self::verifiedLinkPresentation($link,$invoice,$total);
            if($live!==null)return $live;
            // Direct UC004 requested an integrated invitation. If card
            // collection is enabled but cannot be verified, leave its
            // original primary reservation pending rather than deliver a
            // misleading email without the agreed payment link. The archive
            // is independent, and disabled gates retain the bank-only path.
            if($directRecovery){
                error_log('SIF_UC004_LINK_MAIL_WAIT state='.self::safeLinkState($link));
                return self::waitForLink($publicationFailure??InvoicePaymentLinkDiagnostic::waiting(self::safeLinkState($link)));
            }
            // Ineligible, expired, revoked or ambiguous links do not get
            // a clickable button. For uncertain custody, omit ALL payment
            // instructions instead of asking the customer to pay twice.
            if(($link['state']??null)==='NOT_CREATED'&&empty($link['review_required']))return $bank;
            return $neutral;
        }catch(SifException $e){
            if(in_array($e->getCode(),[404,409],true)){
                if($mode==='UC004_DIRECT'&&$mayPublish&&InvoicePaymentLinkRuntime::enabled()){
                    return self::waitForLink($publicationFailure??InvoicePaymentLinkService::logFailure('MAIL_PREFLIGHT',$e));
                }
                return $neutral;
            }
            // Payment options on ordinary settled/collection modalities
            // are optional; a disabled or unavailable native link must not
            // block delivery of their independently proven fiscal PDF.
            if(!$mayPublish&&$e->getCode()===503)return $neutral;
            throw $e;
        }
    }

    private static function waitForLink(array $diagnostic):array
    {
        $out=['ready'=>false,'reason'=>'WAIT_SETTLEMENT'];
        $safe=InvoicePaymentLinkDiagnostic::normalize($diagnostic);
        return $safe===null?$out:$out+['link_wait'=>$safe];
    }

    private static function safeLinkState(array $link):string
    {
        $state=$link['state']??null;
        return in_array($state,['NOT_CREATED','ACTIVE','PENDING','SETTLED','REVOKED','EXPIRED'],true)
            ?$state.(!empty($link['review_required'])?'_REVIEW':''):'UNKNOWN';
    }

    /** Only the owner-verified exact single fiscal document is eligible for
     * inclusion in its own PDF mail. Shared multi-invoice invitations need
     * their dedicated explicit resend with all documents. */
    public static function verifiedLinkPresentation(array $link,string $invoice,int $total):?array
    {
        $pending=$link['pending_cents']??null;
        if(($link['state']??null)!=='ACTIVE'||($link['eligible']??null)!==true||!empty($link['review_required'])
            ||($link['uuid_factura']??null)!==$invoice||($link['fiscal_document']??null)!==$invoice
            ||!in_array($link['shared_invoice_count']??null,[0,1],true)
            ||(($link['shared_invoice_count']??null)===1&&!in_array($link['kind']??null,['PACK','GRUP'],true))
            ||!empty($link['partial_coverage'])||!is_int($pending)||$pending<=0||$pending>$total
            ||!is_string($link['url']??null))return null;
        return ['ready'=>true,'pending'=>ManualLinkedSettlementPolicy::money($pending),'url'=>$link['url']];
    }
}
