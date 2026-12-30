<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Closure;
use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EditionCancellationManifestRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;

/** CUR010 adapter to the existing outbox and lifecycle ledger; no transport,
 * new table, alternative notification worker or publicly registered route.
 * The private edition owner invokes this under its continuous actual lease. */
final class CourseCancellationNoticeOutbox
{
    private const ACTION='CUR010_CANCEL_NOTICE_STAGE';
    private const PREFIX='NOTIFY|CUR010|';
    private const VERSION='cur010-v1';

    private static function sha(mixed $v):bool
    {return is_string($v) && preg_match('/^[a-f0-9]{64}$/D',$v)===1;}

    public static function guarded(array $row):bool
    {
        return str_starts_with((string)($row['IDEMPOTENCY_KEY']??''),self::PREFIX)
            || in_array($row['TEMPLATE_CODE']??null,['CUR010_CANCEL_STUDENT','CUR010_CANCEL_TUTOR','CUR010_CANCEL_PAYER'],true)
            || ($row['TEMPLATE_VERSION']??null)===self::VERSION;
    }

    /** Normalize and verify the complete original audience and dependency
     * graph before staging even one message. No partial plan becomes a seal. */
    public static function plan(array $m,array $intents,?array $audience=null):array
    {
        EditionCancellationManifestRepository::childRequests($m);
        if (!is_array($m['notice_tutors']??null) || !array_is_list($m['notice_tutors']) || !array_is_list($intents))
            throw new \DomainException('CUR010 notice roster unavailable');
        $children=[];$tutors=[];$contacts=[];
        foreach ($m['children'] as $c) $children[$c['child_key']]=[];
        $previous='';
        foreach ($m['notice_tutors'] as $t) {
            if (!is_array($t) || count($t)!==4 || !self::sha($t['id_hash']??null) || !self::sha($t['contact_hash']??null)
                || !self::sha($t['corporate_hash']??null) || !self::sha($t['personal_hash']??null)
                || strcmp($previous,$t['id_hash'])>=0) throw new \DomainException('CUR010 tutor roster malformed');
            $previous=$t['id_hash'];$tutors[$previous]=[];$contacts[$previous]=$t;
        }
        $expectedPayers=[];$payerArchives=[];$omitted=[];
        if ($audience!==null) {
            if (!is_array($audience['payers']??null)||!array_is_list($audience['payers'])
                || !is_array($audience['omitted_personal']??null)||!array_is_list($audience['omitted_personal'])
                || !is_int($audience['payer_review']??null)||$audience['payer_review']<0
                || !is_int($audience['tutor_review']??null)||$audience['tutor_review']!==count($audience['omitted_personal']))
                throw new \DomainException('CUR010 invalid notice audience');
            $recipientHashes=[];
            foreach ($audience['payers'] as $p) {
                if (!isset($children[$p['child_key']??''])||!self::sha($p['recipient_hash']??null)
                    ||isset($recipientHashes[$p['recipient_hash']])) throw new \DomainException('CUR010 payer audience invalid');
                $recipientHashes[$p['recipient_hash']]=true;
                $expectedPayers[$p['child_key'].'|'.$p['recipient_hash']]=true;
                if (isset($payerArchives[$p['child_key']])) throw new \DomainException('CUR010 payer child duplicated');
                $payerArchives[$p['child_key']]=true;
            }
            foreach ($audience['omitted_personal'] as $id) {
                if (!isset($contacts[$id])||isset($omitted[$id])||$contacts[$id]['personal_hash']===hash('sha256',''))
                    throw new \DomainException('CUR010 optional tutor audience invalid');
                $omitted[$id]=true;
            }
        }
        $out=[];$student=[];
        foreach ($intents as $i) {
            if (!is_array($i) || count($i)!==8 || !self::sha($i['key']??null) || isset($out[$i['key']])
                || !self::sha($i['recipient_hash']??null) || !self::sha($i['envelope_hash']??null)
                || !array_key_exists('child_key',$i) || !array_key_exists('tutor_hash',$i)
                || !is_array($i['student_ack_keys']??null) || !array_is_list($i['student_ack_keys']))
                throw new \DomainException('CUR010 malformed notice identity');
            $key=$i['key'];$role=$i['role']??null;$kind=$i['kind']??null;
            if ($kind==='STUDENT') {
                $c=$i['child_key'];
                if (!is_string($c) || !isset($children[$c]) || $i['tutor_hash']!==null || $i['student_ack_keys']!==[]
                    || !in_array($role,['STUDENT','ARCHIVE'],true) || isset($children[$c][$role]))
                    throw new \DomainException('CUR010 student notice outside roster');
                $children[$c][$role]=$key;
                if ($role==='STUDENT') $student[]=$key;
            } elseif ($kind==='PAYER') {
                $c=$i['child_key'];$binding=$c.'|'.$i['recipient_hash'];
                if ($audience===null||!in_array($role,['PAYER','ARCHIVE'],true)||($role==='PAYER'?!isset($expectedPayers[$binding]):!isset($payerArchives[$c]))
                    ||$i['tutor_hash']!==null||$i['student_ack_keys']!==[])
                    throw new \DomainException('CUR010 payer notice outside verified audience');
                if ($role==='PAYER') unset($expectedPayers[$binding]); else unset($payerArchives[$c]);
            } elseif ($kind==='TUTOR') {
                $t=$i['tutor_hash'];
                if (!is_string($t) || !isset($tutors[$t]) || $i['child_key']!==null
                    || !in_array($role,['ARCHIVE','SUPPORT','IT','TUTOR_CORPORATE','TUTOR_PERSONAL'],true) || isset($tutors[$t][$role]))
                    throw new \DomainException('CUR010 tutor notice outside roster');
                if ($role==='TUTOR_CORPORATE' && $i['recipient_hash']!==$contacts[$t]['corporate_hash']
                    || $role==='TUTOR_PERSONAL' && $i['recipient_hash']!==$contacts[$t]['personal_hash'])
                    throw new \DomainException('CUR010 tutor mailbox differs');
                $tutors[$t][$role]=$key;
            } else throw new \DomainException('CUR010 unknown notice kind');
            if ($audience!==null && $role==='ARCHIVE' && $i['recipient_hash']!==hash('sha256','resguard.secretaria@prisma.cat'))
                throw new \DomainException('CUR010 archive mailbox differs');
            if ($audience!==null && in_array($role,['SUPPORT','IT'],true)
                && $i['recipient_hash']!==hash('sha256',$role==='SUPPORT'?'suport@prisma.cat':'suport.informatic@prisma.cat'))
                throw new \DomainException('CUR010 support mailbox differs');
            $deps=$i['student_ack_keys'];sort($deps,SORT_STRING);
            $out[$key]=['key'=>$key,'kind'=>$kind,'role'=>$role,'recipient_hash'=>$i['recipient_hash'],
                'envelope_hash'=>$i['envelope_hash'],'child_key'=>$i['child_key'],'tutor_hash'=>$i['tutor_hash'],'student_ack_keys'=>$deps];
        }
        if ($expectedPayers!==[]||$payerArchives!==[]) throw new \DomainException('CUR010 missing payer notice');
        foreach ($children as $roles) if (count($roles)!==2) throw new \DomainException('CUR010 incomplete student notices');
        foreach ($tutors as $id=>$roles) {
            $required=['ARCHIVE','SUPPORT','IT','TUTOR_CORPORATE'];
            if (!isset($omitted[$id]) && $contacts[$id]['personal_hash']!==hash('sha256','') && $contacts[$id]['corporate_hash']!==$contacts[$id]['personal_hash']) $required[]='TUTOR_PERSONAL';
            if (array_diff($required,array_keys($roles)) || count($roles)!==count($required))
                throw new \DomainException('CUR010 incomplete tutor notices');
        }
        sort($student,SORT_STRING);
        foreach ($out as $i) if ($i['kind']==='TUTOR' && $i['student_ack_keys']!==$student)
            throw new \DomainException('CUR010 tutor dependency differs');
        ksort($out,SORT_STRING);
        return array_values($out);
    }

    private static function root(PDO $db,array $m,bool $lock):array
    {
        $q=$db->prepare('SELECT * FROM edition_lifecycle_event WHERE UUID_EDITION_EVENT=? AND ACTION=?'.($lock?' FOR UPDATE':''));
        $q->execute([$m['event_uuid'],'CUR010_CANCEL_PREPARE']);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1 || EditionCancellationManifestRepository::decode($rows[0])['manifest']!==$m)
            throw new \DomainException('CUR010 notice root differs');
        return EditionCancellationManifestRepository::decode($rows[0]);
    }

    private static function scope(PDO $db,array $m,Closure $assertEdition):void
    {
        if (getenv('SIF_ENV')!=='development' || $db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || $db->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev' || $assertEdition($db,$m)!==true)
            throw new \DomainException('CUR010 committed edition or lease unavailable');
    }

    /** Atomically enqueue hash-only records AND seal exact UUIDs in the
     * existing lifecycle ledger. Re-entry returns the original seal only. */
    public function stage(PDO $db,array $m,array $intents,Closure $assertEdition,?array $audience=null):array
    {
        if ($db->inTransaction()) throw new \LogicException('CUR010 staging owns transaction');
        self::scope($db,$m,$assertEdition);
        if (!$db->beginTransaction()) throw new \RuntimeException('CUR010 staging transaction unavailable');
        try {
            $root=self::root($db,$m,true);
            self::scope($db,$m,$assertEdition);
            $existing=$this->seal($db,$m);
            if ($existing!==null) {
                if ($intents!==[] && self::plan($m,$intents,$existing['audience']??null)!==$existing['plan'])
                    throw new \DomainException('CUR010 staged notice plan differs');
                $this->verifyRows($db,$m,$existing);
                if (!$db->commit()) throw new \RuntimeException('CUR010 staging replay unknown');
                return $existing;
            }
            $plan=self::plan($m,$intents,$audience);
            if ($this->outboxKeys($db,$m)!==[]) throw new \DomainException('CUR010 unsealed outbox requires reconciliation');
            $repo=new EditionCancellationManifestRepository();
            foreach ($root['baixa_requests'] as $id=>$request) {
                $child=$repo->child($db,$m['event_uuid'],$m['edition_id'],$id,$m['actor']);
                $ack=$repo->childAck($db,$child);
                if ($ack===null) throw new \DomainException('CUR010 missing committed child ACK');
                if (isset($ack['proof']['specialist_owner'])) {
                    $q=$db->prepare("SELECT METADATA_JSON FROM academic_economic_state_event WHERE UUID_EVENT=? AND ENROLLMENT_KEY=?
                        AND ACTION='CANCELLATION_APPLIED' AND RESULT='SUCCEEDED' AND ACTOR_ID=? AND CORRELATION_ID=? FOR UPDATE");
                    $q->execute([$ack['proof']['uuid_academic_event'],(string)$id,$m['actor'],'CANCELLATION|'.$request]);
                    $rows=$q->fetchAll(PDO::FETCH_COLUMN);$meta=count($rows)===1?json_decode($rows[0],true,64,JSON_THROW_ON_ERROR):null;
                    $academic=$meta['academic']??null;
                    if (($meta['binding']['child_key']??null)!==$child['child_key']
                        ||($meta['binding']['manifest_digest']??null)!==$m['digest']
                        ||($meta['decision_hash']??null)!==$ack['proof']['baixa_decision_hash']
                        ||!self::sha($academic['recipient_hash']??null)
                        ||(new NotificationOutboxRepository(new UuidGenerator()))->findByIdempotencyKey(
                            $db,'NOTIFY|ENROLLMENT_CANCELLATION|'.$request)!==null)
                        throw new \DomainException('CUR010 native student recipient not verified');
                } else {
                $q=$db->prepare('SELECT ENROLLMENT_ID,ACTOR_ID,STATE,RESULT_JSON FROM enrollment_cancellation_case WHERE REQUEST_ID=? FOR UPDATE');
                $q->execute([$request]);$cases=$q->fetchAll(PDO::FETCH_ASSOC);
                if (count($cases)!==1 || (int)$cases[0]['ENROLLMENT_ID']!==$id || $cases[0]['ACTOR_ID']!==$m['actor']
                    || $cases[0]['STATE']!=='COMPLETED') throw new \DomainException('CUR010 original cancellation not completed');
                $result=json_decode($cases[0]['RESULT_JSON'],true,64,JSON_THROW_ON_ERROR);
                $academic=$result['academic']??[];
                if (($academic['uuid_academic_event']??null)!==$ack['proof']['uuid_academic_event']
                    || ($result['communication']['status']??null)!=='SUPPRESSED' || !self::sha($academic['recipient_hash']??null))
                    throw new \DomainException('CUR010 original student recipient not verified');
                }
                foreach ($plan as $i) if ($i['child_key']===$child['child_key'] && $i['role']==='STUDENT'
                    && $i['recipient_hash']!==$academic['recipient_hash']) throw new \DomainException('CUR010 student mailbox differs');
            }
            $outbox=new NotificationOutboxRepository(new UuidGenerator());$ids=[];
            foreach ($plan as $i) {
                $r=$outbox->enqueue($db,self::message($m,$i));
                if ($r['status']!=='PENDING') throw new \DomainException('CUR010 unexpected prior outbox history');
                $ids[$i['key']]=$r['uuid_notification'];
            }
            $uuid=(new UuidGenerator())->generate();
            $proof=['event_uuid'=>$m['event_uuid'],'manifest_digest'=>$m['digest'],'plan'=>$plan,'uuids'=>$ids];
            if ($audience!==null) $proof['audience']=$audience;
            $json=json_encode($proof,JSON_THROW_ON_ERROR);
            $q=$db->prepare('INSERT INTO edition_lifecycle_event
                (UUID_EDITION_EVENT,PRODUCT_TYPE,PRODUCT_CODE,PRODUCT_EDITION,ACTION,RESULT,
                 STATUS_BEFORE,STATUS_AFTER,EFFECTIVE_AT,REASON_CODE,AFFECTED_OPERATION_COUNT,
                 AFFECTED_RESERVATION_COUNT,ACTOR_ID,CORRELATION_ID,SNAPSHOT_BEFORE_HASH,
                 SNAPSHOT_AFTER_HASH,METADATA_JSON,OCCURRED_AT)
                 VALUES (?,?,?,?,?,?,?,?,UTC_TIMESTAMP(),?,?,0,?,?,?,?,?,UTC_TIMESTAMP())');
            $q->execute([$uuid,'CURS',$m['course_code'],$m['edition_id'],self::ACTION,'COMMITTED',
                'ANUL·LAT','ANUL·LAT','CUR010_COURSE_CANCELLED',0,$m['actor'],$m['operation_id'],
                $m['digest'],hash('sha256',$json),json_encode(['proof_json'=>$json],JSON_THROW_ON_ERROR)]);
            self::scope($db,$m,$assertEdition);
            if (!$db->commit()) throw new \RuntimeException('CUR010 staging commit unknown');
        } catch (\Throwable $e) {if ($db->inTransaction()) $db->rollBack();throw $e;}
        $saved=$this->seal($db,$m);
        if ($saved===null || $saved['uuid']!==$uuid) throw new \DomainException('CUR010 staging commit unavailable');
        $this->verifyRows($db,$m,$saved);
        return $saved;
    }

    private static function message(array $m,array $i):array
    {
        return ['idempotency_key'=>self::PREFIX.$m['event_uuid'].'|'.$i['key'],
            'template_code'=>'CUR010_CANCEL_'.$i['kind'],'template_version'=>self::VERSION,
            'recipient_type'=>'EMAIL','recipient_hash'=>$i['recipient_hash'],
            'correlation_id'=>'CUR010|'.$m['event_uuid'],
            'payload'=>['event_uuid'=>$m['event_uuid'],'manifest_digest'=>$m['digest'],'intent'=>$i]];
    }

    private function seal(PDO $db,array $m):?array
    {
        $q=$db->prepare('SELECT * FROM edition_lifecycle_event WHERE ACTION=? AND CORRELATION_ID=?');
        $q->execute([self::ACTION,$m['operation_id']]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if ($rows===[]) return null;
        if (count($rows)!==1) throw new \DomainException('CUR010 ambiguous notice seal');
        $r=$rows[0];$data=json_decode($r['METADATA_JSON'],true,64,JSON_THROW_ON_ERROR);
        $json=$data['proof_json']??'';$p=json_decode($json,true,64,JSON_THROW_ON_ERROR);
        if (($p['event_uuid']??null)!==$m['event_uuid'] || ($p['manifest_digest']??null)!==$m['digest']
            || self::plan($m,$p['plan']??[],$p['audience']??null)!==($p['plan']??null) || !is_array($p['uuids']??null)
            || array_keys($p['uuids'])!==array_column($p['plan'],'key') || count(array_unique($p['uuids']))!==count($p['uuids'])
            || ($r['RESULT']??null)!=='COMMITTED' || ($r['PRODUCT_TYPE']??null)!=='CURS'
            || ($r['PRODUCT_CODE']??null)!==$m['course_code'] || ($r['PRODUCT_EDITION']??null)!==$m['edition_id']
            || ($r['ACTOR_ID']??null)!==$m['actor'] || ($r['STATUS_BEFORE']??null)!=='ANUL·LAT'
            || ($r['STATUS_AFTER']??null)!=='ANUL·LAT' || ($r['SNAPSHOT_BEFORE_HASH']??null)!==$m['digest']
            || ($r['SNAPSHOT_AFTER_HASH']??null)!==hash('sha256',$json)
            || !NotificationOutboxStatusInspector::validUuid($r['UUID_EDITION_EVENT']??''))
            throw new \DomainException('CUR010 invalid durable notice seal');
        foreach ($p['uuids'] as $id) if (!is_string($id) || !NotificationOutboxStatusInspector::validUuid($id))
            throw new \DomainException('CUR010 invalid outbox UUID');
        return ['uuid'=>$r['UUID_EDITION_EVENT'],'plan'=>$p['plan'],'uuids'=>$p['uuids']]+(isset($p['audience'])?['audience'=>$p['audience']]:[]);
    }

    private static function canonical(array $a):array
    {foreach ($a as &$v) if (is_array($v)) $v=self::canonical($v);unset($v);if(!array_is_list($a))ksort($a);return $a;}

    private function outboxKeys(PDO $db,array $m):array
    {
        $q=$db->prepare('SELECT IDEMPOTENCY_KEY FROM notification_outbox WHERE CORRELATION_ID = ? ORDER BY IDEMPOTENCY_KEY');
        $q->execute(['CUR010|'.$m['event_uuid']]);
        return $q->fetchAll(PDO::FETCH_COLUMN);
    }

    private function verifyRows(PDO $db,array $m,array $seal):array
    {
        $keys=array_map(fn($i)=>self::message($m,$i)['idempotency_key'],$seal['plan']);
        if ($this->outboxKeys($db,$m)!==$keys) throw new \DomainException('CUR010 extra or missing outbox rows');
        $outbox=new NotificationOutboxRepository(new UuidGenerator());$rows=[];
        foreach ($seal['plan'] as $i) {
            $msg=self::message($m,$i);$row=$outbox->findByIdempotencyKey($db,$msg['idempotency_key']);
            if ($row===null || ($row['UUID_NOTIFICATION']??null)!==$seal['uuids'][$i['key']]
                || ($row['TEMPLATE_CODE']??null)!==$msg['template_code'] || ($row['TEMPLATE_VERSION']??null)!==self::VERSION
                || ($row['RECIPIENT_TYPE']??null)!=='EMAIL' || ($row['RECIPIENT_HASH']??null)!==$i['recipient_hash']
                || ($row['CORRELATION_ID']??null)!==$msg['correlation_id']
                || self::canonical(json_decode($row['PAYLOAD_JSON'],true,64,JSON_THROW_ON_ERROR))!==self::canonical($msg['payload']))
                throw new \DomainException('CUR010 outbox identity differs');
            $rows[$i['key']]=$row;
        }
        return $rows;
    }

    /** No transport result can set ACK. Read exact durable rows/attempts.
     * Every tutor copy depends on all natural student SMTP acceptances.
     * Generic delivery is blocked below until the private delivery owner is
     * provided. QA is never counted as natural acceptance. */
    public function facts(PDO $db,array $m,Closure $assertEdition):array
    {
        self::scope($db,$m,$assertEdition);self::root($db,$m,false);
        $seal=$this->seal($db,$m);
        if ($seal===null) return ['notifications'=>'NOT_STARTED'];
        $rows=$this->verifyRows($db,$m,$seal);$accepted=[];$status=[];
        foreach ($rows as $key=>$row) {
            $r=(new NotificationOutboxStatusInspector())->inspect($db,$row['UUID_NOTIFICATION']);
            $ok=($row['STATUS']??null)==='SENT' && self::accepted($r);
            if ($ok) $accepted[$key]=$r['recent_attempts'][0];
            $status[$key]=$ok?'ACCEPTED':(self::acceptedQa($r)?'QA':(($row['STATUS']??null)==='PENDING'?'PENDING':'REVIEW'));
        }
        foreach ($seal['plan'] as $i) if ($i['kind']==='TUTOR' && isset($accepted[$i['key']]))
            foreach ($i['student_ack_keys'] as $key) if (!isset($accepted[$key])
                || !is_string($accepted[$i['key']]['started_at']??null)
                || $accepted[$i['key']]['started_at'] < $accepted[$key]['finished_at'])
                throw new \DomainException('CUR010 tutor accepted without student ACK');
        self::scope($db,$m,$assertEdition);
        $groups=CourseCancellationOperationSummary::noticeGroups($seal['plan'],$status);
        $review=0;
        if (isset($seal['audience'])) {
            $groups['payers']??=array_fill_keys(['accepted','qa','pending','review'],0);
            $groups['payers']['review']+=$seal['audience']['payer_review'];
            $groups['tutors']['optional_omitted']=$seal['audience']['tutor_review'];
            $review=$seal['audience']['payer_review'];
        }
        $complete=count($accepted)===count($rows)&&$review===0;
        return ['notifications'=>$complete?'ACKNOWLEDGED':'STAGED',
            'notification_ack_ref'=>$complete?$seal['uuid']:null,
            'notice_stage_ref'=>$seal['uuid'],'messages'=>$status,
            'notice_groups'=>$groups];
    }

    /** Read-only recovery from the original seal. Return at most one
     * currently PENDING intent, never a SENDING/FAILED/unknown attempt or
     * tutor whose natural student ACKs are not yet durable. No claim/send. */
    public function nextPending(PDO $db,array $m,Closure $assertEdition,bool $qa=false):?array
    {
        $facts=$this->facts($db,$m,$assertEdition);
        if (($facts['notifications']??null)!=='STAGED') return null;
        $seal=$this->seal($db,$m);
        if ($seal===null || $seal['uuid']!==($facts['notice_stage_ref']??null))
            throw new \DomainException('CUR010 notice seal changed');
        foreach (['STUDENT','PAYER','TUTOR'] as $kind) foreach ($seal['plan'] as $i) {
            if ($i['kind']!==$kind || ($facts['messages'][$i['key']]??null)!=='PENDING') continue;
            $ready=true;
            foreach ($i['student_ack_keys'] as $dep) if (($facts['messages'][$dep]??null)!==($qa?'QA':'ACCEPTED')) $ready=false;
            if (!$ready) continue;
            $this->deliveryScope($db,$m,$i['key'],$i['recipient_hash'],$i['envelope_hash'],$assertEdition,$qa);
            return ['seal'=>$seal,'facts'=>$facts,'intent'=>$i];
        }
        return null;
    }

    /** Private delivery port. The owner provides the *re-resolved* actual
     * envelope digest and mailbox hash, never browser fields. The native
     * delivery service owns locking, attempt allocation and uncertain-state
     * recovery. No worker/API is registered here and no send is performed. */
    public function claimNatural(PDO $db,array $m,string $key,string $recipientHash,string $envelopeHash,Closure $assertEdition):array
    {
        $scope=$this->deliveryScope($db,$m,$key,$recipientHash,$envelopeHash,$assertEdition);
        $guard=function(PDO $locked,array $row)use($m,$key,$recipientHash,$envelopeHash,$assertEdition,$scope):bool {
            return $this->deliveryScope($locked,$m,$key,$recipientHash,$envelopeHash,$assertEdition)===$scope
                && ($row['UUID_NOTIFICATION']??null)===$scope['uuid'] && ($row['RECIPIENT_HASH']??null)===$recipientHash;
        };
        $claim=(new NotificationOutboxDeliveryService(new UuidGenerator()))->claim($db,$scope['uuid'],'SMTP',
            $recipientHash,$scope['template_code'],$guard);
        // If the lease is lost after claim, do not return a send permission;
        // the native SENDING attempt remains for manual reconciliation.
        self::scope($db,$m,$assertEdition);
        return $claim;
    }

    /** Only after the original transport positively acknowledges natural SMTP
     * acceptance (provider reference), or definitively fails. An ambiguous
     * response must leave SENDING; no automatic replay and no QA ACK. */
    public function completeNatural(PDO $db,array $m,string $key,string $recipientHash,string $envelopeHash,string $attempt,
        bool $accepted,?string $providerRef,?string $errorCode,Closure $assertEdition):array
    {
        if (!NotificationOutboxStatusInspector::validUuid($attempt)
            || ($accepted && (!is_string($providerRef) || trim($providerRef)===''))
            || (!$accepted && (!is_string($errorCode) || trim($errorCode)==='')))
            throw new \DomainException('CUR010 unverified delivery outcome');
        $scope=$this->deliveryScope($db,$m,$key,$recipientHash,$envelopeHash,$assertEdition);
        $guard=function(PDO $locked,array $row)use($m,$key,$recipientHash,$envelopeHash,$assertEdition,$scope):bool {
            return $this->deliveryScope($locked,$m,$key,$recipientHash,$envelopeHash,$assertEdition)===$scope
                && ($row['UUID_NOTIFICATION']??null)===$scope['uuid'] && ($row['RECIPIENT_HASH']??null)===$recipientHash;
        };
        $result=(new NotificationOutboxDeliveryService(new UuidGenerator()))->complete($db,$scope['uuid'],$attempt,$accepted,$providerRef,$errorCode,$guard);
        self::scope($db,$m,$assertEdition);
        return $result;
    }

    public function deliveryScope(PDO $db,array $m,string $key,string $recipientHash,string $envelopeHash,Closure $assertEdition,bool $qa=false):array
    {
        self::scope($db,$m,$assertEdition);self::root($db,$m,false);
        $seal=$this->seal($db,$m);
        if ($seal===null) throw new \DomainException('CUR010 notice not staged');
        $rows=$this->verifyRows($db,$m,$seal);$intent=null;
        foreach ($seal['plan'] as $i) if ($i['key']===$key) $intent=$i;
        if ($intent===null || !hash_equals($intent['recipient_hash'],$recipientHash)
            || !hash_equals($intent['envelope_hash'],$envelopeHash))
            throw new \DomainException('CUR010 stored envelope or recipient differs');
        // Check real student ACK at the exact claim boundary, not just
        // after sending the tutor. Pending, QA and uncertain are not ACK.
        foreach ($intent['student_ack_keys'] as $dep) {
            $r=$rows[$dep]??null;
            if (($r['STATUS']??null)!=='SENT' || !($qa?self::acceptedQa((new NotificationOutboxStatusInspector())->inspect($db,$r['UUID_NOTIFICATION'])):self::accepted((new NotificationOutboxStatusInspector())->inspect($db,$r['UUID_NOTIFICATION']))))
                throw new \DomainException('CUR010 student acceptance pending');
        }
        self::scope($db,$m,$assertEdition);
        return ['uuid'=>$rows[$key]['UUID_NOTIFICATION'],'template_code'=>$rows[$key]['TEMPLATE_CODE']];
    }

    /** QA is a separate attempt channel, never a natural student ACK. */
    public function claimQa(PDO $db,array $m,string $key,string $recipientHash,string $envelopeHash,Closure $assertEdition):array
    {
        if (getenv('SIF_ENV')!=='development') throw new \DomainException('CUR010 QA DEV only');
        $scope=$this->deliveryScope($db,$m,$key,$recipientHash,$envelopeHash,$assertEdition,true);
        $guard=fn(PDO $locked,array $row):bool=>$this->deliveryScope($locked,$m,$key,$recipientHash,$envelopeHash,$assertEdition,true)===$scope
            && ($row['UUID_NOTIFICATION']??null)===$scope['uuid'] && ($row['RECIPIENT_HASH']??null)===$recipientHash;
        $claim=(new NotificationOutboxDeliveryService(new UuidGenerator()))->claim($db,$scope['uuid'],'QA',
            $recipientHash,$scope['template_code'],$guard);
        self::scope($db,$m,$assertEdition);
        return $claim;
    }

    /** Positive QA acceptance only; uncertain attempts remain SENDING. */
    public function completeQa(PDO $db,array $m,string $key,string $recipientHash,string $envelopeHash,string $attempt,Closure $assertEdition):array
    {
        if (getenv('SIF_ENV')!=='development' || !NotificationOutboxStatusInspector::validUuid($attempt))
            throw new \DomainException('CUR010 QA outcome unavailable');
        $scope=$this->deliveryScope($db,$m,$key,$recipientHash,$envelopeHash,$assertEdition,true);
        $guard=fn(PDO $locked,array $row):bool=>$this->deliveryScope($locked,$m,$key,$recipientHash,$envelopeHash,$assertEdition,true)===$scope
            && ($row['UUID_NOTIFICATION']??null)===$scope['uuid'] && ($row['RECIPIENT_HASH']??null)===$recipientHash;
        $r=(new NotificationOutboxDeliveryService(new UuidGenerator()))->complete($db,$scope['uuid'],$attempt,true,null,null,$guard);
        self::scope($db,$m,$assertEdition);
        return $r;
    }

    private static function acceptedQa(?array $r):bool
    {
        $a=$r['recent_attempts'][0]??null;
        return ($r['status']??null)==='SENT' && !empty($r['sent_at']) && is_array($a)
            && ($a['status']??null)==='SENT' && ($a['channel']??null)==='QA' && !empty($a['finished_at']) && ($a['provider_reference_present']??null)===false;
    }

    public static function accepted(?array $r):bool
    {
        if (($r['status']??null)!=='SENT' || empty($r['sent_at']) || !is_array($r['recent_attempts']??null)) return false;
        // Exact latest native SMTP attempt; QA channel, FAILED/SENDING and
        // merely queued rows cannot certify that students were informed.
        $a=$r['recent_attempts'][0]??null;
        return is_array($a) && ($a['status']??null)==='SENT' && ($a['channel']??null)==='SMTP'
            && !empty($a['finished_at']) && ($a['provider_reference_present']??null)===true;
    }
}
