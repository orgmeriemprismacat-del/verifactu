<?php
declare(strict_types=1);

/** #2208. Explicit linked correction on a single DEV MySQL authority.
 * The existing academic journal remains the source. Never rewrite historical
 * WEB identity, fiscal documents, receipt ownership or an appointed payer.
 * Local WEB projection and PAY/SIF effects are atomic; campus data is independent. */
final class IntranetLinkedAcademicIdentityWriter
{
    private const RESOURCE='ACADEMIC_IDENTITY_LINKED';
    private const ACTION='LINKED_IDENTITY_COMMITTED';
    private static ?PDO $physicalOwner=null;

    // Explicit aliases are required by MySQL LOCK TABLES. Every table written
    // remains InnoDB; the legacy MyISAM source is only READ locked.
    public static function physicalTables(array $discovery):string
    {
        $tables=['inscripcions READ','sif_dev.sif_audit_event WRITE'];
        if ($discovery['source']!=='NONE') {
            array_push($tables,'sif_dev.payment_access_contact READ','sif_dev.payment_access_challenge WRITE',
                'sif_dev.payment_access_audit WRITE');
            if ($discovery['source']==='CURS') array_push($tables,'sif_dev.course_payer_event READ','sif_dev.course_payer_v2 READ');
        }
        return implode(', ',$tables);
    }

    public static function physicalOwner(?PDO $db):void {self::$physicalOwner=$db;}
    private static function owns(PDO $db):bool {return $db->inTransaction()||self::$physicalOwner===$db;}


    public static function available(): bool
    {
        return getenv('SIF_ENV')==='development'
            && getenv('SIF_PAYMENT_ACADEMIC_REVISION_ENABLED')==='1'
            && getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED')==='1'
            && is_string(getenv('INTRA_ACADEMIC_LINKED_DEV_DSN'))
            && getenv('INTRA_ACADEMIC_LINKED_DEV_DSN')!==''
            && is_string(getenv('INTRA_ACADEMIC_LINKED_DEV_USER'))
            && getenv('INTRA_ACADEMIC_LINKED_DEV_USER')!==''
            && is_string(getenv('INTRA_ACADEMIC_LINKED_DEV_PASSWORD'))
            && getenv('INTRA_ACADEMIC_LINKED_DEV_PASSWORD')!=='';
    }

    private static function check(bool $valid,string $message='Cal conciliar la identitat vinculada abans de desar.'):void
    { if (!$valid) throw new RuntimeException($message,409); }

    private static function q(PDO $db,string $sql,array $args=[]):PDOStatement
    { if(self::$physicalOwner===$db) $sql=preg_replace('/ FOR (?:SHARE|UPDATE)\s*$/D','',$sql); $q=$db->prepare($sql);if (!$q||!$q->execute($args)) throw new RuntimeException('Connexió vinculada no disponible',503);return $q; }

    private static function engine(PDO $db,string $schema,string $table):void
    {
        // Only fixed table names and validated private schema names.
        self::q($db,"SELECT 1 FROM `$schema`.`$table` LIMIT 0");
        self::check(self::q($db,'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME=?',
            [$schema,$table])->fetchColumn()==='InnoDB','La correcció vinculada requereix taules InnoDB.');
    }

    public static function paySource(array $row):string
    {
        $order=$row['IDPAG']??null;
        self::check(is_string($order)&&preg_match('/^(0|[1-9][0-9]{0,9})$/D',$order)===1&&(int)$order<=2147483647);
        if ($order==='0') return 'NONE';
        return match($row['TIPUS_INSC']??null) {
            '','I','R'=>'CURS','P'=>'PACK','G'=>'GRUP',
            default=>throw new RuntimeException('Tipus de pagament vinculat pendent de conciliació.',409)
        };
    }

    /** Discovery only. Acquire before the WEB row transaction and reread it. */
    public static function lockPlan(PDO $db,int $id):array
    {
        self::check(self::available(),'La verificació PAY vinculada no està disponible.');
        $row=self::q($db,'SELECT ID,IDPAG,TIPUS_INSC FROM inscripcions WHERE ID=?',[$id])->fetch(PDO::FETCH_ASSOC);
        self::check(is_array($row));
        $type=self::paySource($row);
        if (in_array($type,['PACK','GRUP'],true))
            self::check(getenv('SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED')==='1','La verificació PAY de grup no està disponible.');
        $locks=['uc130:admission:'.substr(hash('sha256','sif_dev'),0,32)];
        if ($type==='CURS') $locks[]='prisma:payment-otp:'.$id;
        elseif ($type!=='NONE') $locks[]='prisma:payment-otp:'.$type.':'.$row['IDPAG'];
        $locks[]='sif:uc014:course:'.$id;
        return ['row'=>$row,'source'=>$type,'locks'=>$locks];
    }

    /** Only the actual academic default recipient of CURS can change here.
     * PACK/GRUP and Secretary-authorized/revoked contacts are independent. */
    public static function changesPayRecipient(string $source,string $contact,?string $old,?string $new):bool
    {
        if ($source!=='CURS'||$contact!=='ACADEMIC') return false;
        $before=strtolower(trim((string)$old));$after=strtolower(trim((string)$new));
        if ($before===$after) return false;
        self::check(filter_var($after,FILTER_VALIDATE_EMAIL)!==false&&strlen($after)<=254,
            'Cal un correu vàlid per al contacte acadèmic que autentica PAY.');
        return true;
    }

    /** Stable authorization basis across audit-only linked revisions.
     * Old seals had implicit SELF; never revive a previously invalidated proof. */
    public static function nextPayBasis(?array $previous,bool $changed):mixed
    {
        if ($changed) return 'SELF';
        return $previous['pay_revision_basis']??null;
    }

    private static function priorPayBasis(array $manifest,array $event):mixed
    {
        $basis=array_key_exists('pay_revision_basis',$manifest)?$manifest['pay_revision_basis']:'SELF';
        if (array_key_exists('pay_revision_basis',$manifest)) self::check(is_bool($manifest['pay_recipient_changes']??null)&&($basis==='SELF')===$manifest['pay_recipient_changes']);
        if ($basis==='SELF') return ['uuid'=>$event['UUID_EVENT'],'sha256'=>$event['AFTER_HASH']];
        self::check($basis===null||(is_array($basis)&&count($basis)===2
            &&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',(string)($basis['uuid']??''))===1
            &&preg_match('/^[a-f0-9]{64}$/D',(string)($basis['sha256']??''))===1));
        return $basis;
    }

    /** The SIF seal contains hashes only. Read the actual prior WEB revision
     * so a later local-only correction cannot be confused with a linked one. */
    private static function previous(PDO $db,int $id,array $source,string $paySource):?array
    {
        $rows=self::q($db,"SELECT UUID_EVENT,ACTION,RESULT,AFTER_HASH,CHANGESET_JSON FROM sif_dev.sif_audit_event
            WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND ACTION IN ('LINKED_IDENTITY_PENDING','LINKED_IDENTITY_COMMITTED') ORDER BY ID DESC LIMIT 1 FOR UPDATE",
            [self::RESOURCE,(string)$id])->fetchAll(PDO::FETCH_ASSOC);
        if ($rows===[]) return null;
        $event=$rows[0];$json=json_decode($event['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR);
        $canonical=$json['canonical_json']??null;
        self::check(is_string($canonical)&&hash('sha256',$canonical)===$event['AFTER_HASH']
            &&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$event['UUID_EVENT'])===1);
        $manifest=json_decode($canonical,true,16,JSON_THROW_ON_ERROR);
        self::check(($event['ACTION']===self::ACTION&&$event['RESULT']==='SUCCESS')
            ||($event['ACTION']==='LINKED_IDENTITY_PENDING'&&$event['RESULT']==='PENDING'
                &&is_array($manifest['moodle']??null)&&!array_key_exists('pay_revision_basis',$manifest)));
        self::check(($manifest['schema']??null)==='LINKED_ACADEMIC_IDENTITY_V1'
            && ($manifest['enrollment_id']??null)===$id&&($manifest['anchor_sha256']??null)===$source['ANCHOR_SHA256']
            && ($manifest['idpag']??null)===(int)$source['IDPAG']&&($manifest['source']??null)===$paySource&&is_int($manifest['projection_revision']??null)&&$manifest['projection_revision']>0);
        $row=self::q($db,'SELECT ACADEMIC_EMAIL,ACADEMIC_DNI,DOCUMENT_TYPE,ISSUER_COUNTRY FROM academic_identity_projection_history
            WHERE ENROLLMENT_ID=? AND REVISION=? AND ANCHOR_SHA256=? FOR SHARE',
            [$id,$manifest['projection_revision'],$source['ANCHOR_SHA256']])->fetch(PDO::FETCH_ASSOC);
        self::check(is_array($row)&&self::identityHash($row['ACADEMIC_DNI'],$row['ACADEMIC_EMAIL'],$row['DOCUMENT_TYPE'],$row['ISSUER_COUNTRY'])===$manifest['identity_sha256']);
        return ['event'=>$event['UUID_EVENT'],'revision'=>$manifest['projection_revision'],'email'=>$row['ACADEMIC_EMAIL'],'pay_revision_basis'=>self::priorPayBasis($manifest,$event)];
    }

    public static function identityHash(string $dni,?string $email,?string $type,?string $country):string
    { return hash('sha256',json_encode([$dni,$email,$type,$country],JSON_THROW_ON_ERROR)); }

    /** Must be in the projection owner's transaction with the named locks. */
    public static function prepare(PDO $db,int $id,array $source,array $change,int $revision,array $discovery):array
    {
        self::check(self::owns($db)&&self::available());
        $raw=self::q($db,'SELECT ID,IDPAG,TIPUS_INSC,DNI,CORREU FROM inscripcions WHERE ID=? FOR SHARE',[$id])->fetch(PDO::FETCH_ASSOC);
        self::check(is_array($raw)&&array_intersect_key($raw,$discovery['row'])===$discovery['row']
            && $raw['DNI']===$source['DNI']&&$raw['CORREU']===$source['CORREU']&&$raw['IDPAG']===$source['IDPAG']);
        self::engine($db,'sif_dev','sif_audit_event');
        $previous=self::previous($db,$id,$source,$discovery['source']);
        self::check($previous===null||$previous['revision']<$revision+1);
        $oldEmail=$previous===null?$source['CORREU']:$previous['email'];
        $newEmail=$change['correu'];
        $type=$discovery['source'];$order=(int)$raw['IDPAG'];
        $payContact='NONE';$challenges=[];$membersPay=[];$contacts=[];$changesRecipient=false;
        if ($type!=='NONE') {
            foreach (['payment_access_contact','payment_access_challenge','payment_access_audit'] as $table) self::engine($db,'sif_dev',$table);
            $members=self::q($db,'SELECT ID,TIPUS_INSC FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 2001 FOR SHARE',[$order])->fetchAll(PDO::FETCH_ASSOC);
            self::check(count($members)>0&&count($members)<=2000);
            $membersPay=$members;
            if ($type==='CURS') self::check(count($members)===1&&(int)$members[0]['ID']===$id);
            else foreach ($members as $member) self::check($member['TIPUS_INSC']===($type==='PACK'?'P':'G'));
            $contacts=self::q($db,'SELECT SOURCE_TYPE,ID_INSC,IDPAG,UUID_AUTHORIZATION,STATUS,PAYER_EMAIL,EMAIL_SHA256,PAYER_NAME,AUTHORIZED_BY,CREATED_AT,REVOKED_AT,REVOKED_BY FROM sif_dev.payment_access_contact
                WHERE IDPAG=? OR ID_INSC=? ORDER BY UUID_AUTHORIZATION LIMIT 101 FOR SHARE',[$order,$id])->fetchAll(PDO::FETCH_ASSOC);
            self::check(count($contacts)<=100);
            $active=array_filter($contacts,static fn($r)=>$r['STATUS']==='ACTIVE');
            self::check(count($active)<=1);
            $memberIds=array_map('intval',array_column($members,'ID'));
            foreach ($contacts as $c) self::check($c['SOURCE_TYPE']===$type&&(int)$c['IDPAG']===$order
                && in_array((int)$c['ID_INSC'],$memberIds,true)&&in_array($c['STATUS'],['ACTIVE','REVOKED'],true)
                && filter_var($c['PAYER_EMAIL'],FILTER_VALIDATE_EMAIL)!==false
                && hash('sha256',strtolower(trim($c['PAYER_EMAIL'])))===$c['EMAIL_SHA256']);
            $payerFingerprint=null;
            if ($type==='CURS') {
                foreach (['course_payer_event','course_payer_v2'] as $table) self::engine($db,'sif_dev',$table);
                $events=self::q($db,"SELECT seq,enrollment_id,idpag,kind,operation,authorization_uuid,request_key,entity_json,evidence_ref,pending_cents,actor,reason
                    FROM sif_dev.course_payer_event WHERE enrollment_id=? OR idpag=? ORDER BY seq LIMIT 101 FOR SHARE",[$id,$order])->fetchAll(PDO::FETCH_ASSOC);
                $jobs=self::q($db,"SELECT enrollment_id,idpag,authorization_uuid,request_key,profile_json,debt_cents,mail_state,directory_state,
                    digest,pending_cents,SHA2(CAST(mail_json AS BINARY),256) AS mail_fingerprint
                    FROM sif_dev.course_payer_v2 WHERE enrollment_id=? OR idpag=? ORDER BY request_key LIMIT 101 FOR SHARE",[$id,$order])->fetchAll(PDO::FETCH_ASSOC);
                $review=IntranetStudentIdentityWriter::reviewPayerScope($id,(string)$order,false,$contacts,$events,$jobs);
                $payerFingerprint=$review['fingerprint'];
            }
            $payContact=$active!==[]?'AUTHORIZED':($contacts!==[]?'REVOKED':($type==='CURS'?'ACADEMIC':'SHARED'));
            $changesRecipient=self::changesPayRecipient($type,$payContact,$oldEmail,$newEmail);
            if ($changesRecipient) {
                $challenges=self::q($db,"SELECT UUID_CHALLENGE,ID_INSC,STATUS FROM sif_dev.payment_access_challenge
                WHERE SOURCE_TYPE=? AND IDPAG=? AND STATUS IN ('PREPARING','SENDING','SENT','VERIFIED')
                ORDER BY UUID_CHALLENGE LIMIT 1001 FOR UPDATE",[$type,$order])->fetchAll(PDO::FETCH_ASSOC);
                self::check(count($challenges)<=1000);
                foreach ($challenges as $challenge) self::check(in_array((int)$challenge['ID_INSC'],$memberIds,true));
            }
        }
        // Bind the actual payer scope, not a campus account or transient OTP count.
        $binding=['source'=>$type,'idpag'=>$order,'previous'=>$previous,'pay_contact'=>$payContact,
            'contacts'=>$contacts,'payer_fingerprint'=>$payerFingerprint??null,'members'=>$membersPay,
            'pay_recipient_changes'=>$changesRecipient,'pay_revision_basis'=>self::nextPayBasis($previous,$changesRecipient)];
        return ['binding'=>$binding,'challenges'=>$challenges,'pay_contact'=>$payContact,
            'pay_recipient_changes'=>$changesRecipient];
    }

    /** Actual transactional PAY/SIF writes. Only called after
     * insertion and readback of the new academic projection. */
    public static function commit(PDO $db,int $id,array $source,array $change,int $newRevision,string $actor,array $plan):bool
    {
        self::check(self::owns($db)&&strlen($actor)<=120);
        $binding=$plan['binding'];$type=$binding['source'];$order=$binding['idpag'];
        if ($type!=='NONE') {
            if ($binding['pay_recipient_changes']) {
                foreach ($plan['challenges'] as $challenge) {
                $updated=self::q($db,"UPDATE sif_dev.payment_access_challenge SET STATUS='INVALIDATED',INVALIDATED_AT=UTC_TIMESTAMP(6)
                    WHERE UUID_CHALLENGE=? AND SOURCE_TYPE=? AND IDPAG=? AND ID_INSC=? AND STATUS=?",
                    [$challenge['UUID_CHALLENGE'],$type,$order,$challenge['ID_INSC'],$challenge['STATUS']]);
                self::check($updated->rowCount()===1,'No s’ha pogut revocar la verificació PAY anterior.');
            }
            self::check(self::q($db,"SELECT 1 FROM sif_dev.payment_access_challenge WHERE SOURCE_TYPE=? AND IDPAG=?
                AND STATUS IN ('PREPARING','SENDING','SENT','VERIFIED') LIMIT 1 FOR UPDATE",[$type,$order])->fetchColumn()===false);
            }
            self::q($db,'INSERT INTO sif_dev.payment_access_audit(EVENT_CODE,SOURCE_TYPE,ID_INSC,IDPAG,ACTOR_TYPE,ACTOR_ID)
                VALUES (?,?,?,?,?,?)',['ACADEMIC_IDENTITY_LINKED',$type,$id,$order,'SECRETARY',$actor]);
        }
        $body=['schema'=>'LINKED_ACADEMIC_IDENTITY_V1','enrollment_id'=>$id,'idpag'=>$order,'source'=>$type,
            'projection_revision'=>$newRevision,'anchor_sha256'=>$source['ANCHOR_SHA256'],
            'identity_sha256'=>self::identityHash($change['dni'],$change['correu'],$change['document_type'],$change['issuer_country']),
            'pay_revision_basis'=>$binding['pay_revision_basis'],
            'pay_recipient_changes'=>$binding['pay_recipient_changes']];
        self::append($db,$id,$actor,$body,$binding['previous']['event']??null);
        return true;
    }

    private static function append(PDO $db,int $id,string $actor,array $body,?string $cause):void
    {
        $canonical=json_encode($body,JSON_THROW_ON_ERROR);$hash=hash('sha256',$canonical);
        $uuid=bin2hex(random_bytes(16));$uuid=substr($uuid,0,8).'-'.substr($uuid,8,4).'-4'.substr($uuid,13,3).'-a'.substr($uuid,17,3).'-'.substr($uuid,20,12);
        $action=self::ACTION;
        $result='SUCCESS';
        $insert=self::q($db,'INSERT INTO sif_dev.sif_audit_event(UUID_EVENT,REQUEST_ID,CORRELATION_ID,CAUSATION_ID,ACTION,RESULT,RESOURCE_TYPE,RESOURCE_ID,
            SOURCE_ENVIRONMENT,SOURCE_CHANNEL,ACTOR_TYPE,ACTOR_ID,REASON_CODE,BEFORE_HASH,AFTER_HASH,CHANGESET_JSON,OCCURRED_AT)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP(6))',[$uuid,$uuid,$uuid,$cause,
            $action,$result,self::RESOURCE,(string)$id,'DEVELOPMENT','INTRANET','HUMAN',$actor,'ACADEMIC_IDENTITY_LINKED',null,$hash,
            json_encode(['canonical_json'=>$canonical],JSON_THROW_ON_ERROR)]);
        self::check($insert->rowCount()===1);
        $stored=self::q($db,'SELECT AFTER_HASH,CHANGESET_JSON FROM sif_dev.sif_audit_event WHERE UUID_EVENT=? FOR UPDATE',[$uuid])->fetch(PDO::FETCH_ASSOC);
        self::check(is_array($stored)&&$stored['AFTER_HASH']===$hash
            && (json_decode($stored['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR)['canonical_json']??null)===$canonical);
    }

}
