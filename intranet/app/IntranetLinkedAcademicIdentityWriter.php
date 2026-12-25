<?php
declare(strict_types=1);

/** #2208. Explicit linked correction on a single DEV MySQL authority.
 * The existing academic journal remains the source. Never rewrite historical
 * WEB identity, fiscal documents, receipt ownership or an appointed payer.
 * A linked correction is atomic or refused; no remote pseudo-transaction. */
final class IntranetLinkedAcademicIdentityWriter
{
    private const RESOURCE='ACADEMIC_IDENTITY_LINKED';
    private const ACTION='LINKED_IDENTITY_COMMITTED';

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
    { $q=$db->prepare($sql);if (!$q||!$q->execute($args)) throw new RuntimeException('Connexió vinculada no disponible',503);return $q; }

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

    private static function samePrimaryMoodle(PDO $db):array
    {
        require_once __DIR__.'/ConnexioMoodle.php';
        require_once __DIR__.'/ConnexioMoodleAntic.php';
        $primary=self::q($db,'SELECT @@server_uuid')->fetchColumn();
        $schemas=[];
        foreach (['CURRENT'=>new ConnexioMoodle(),'OLD'=>new ConnexioMoodleAntic()] as $campus=>$reader) {
            $schema=getenv('INTRA_MOODLE_'.$campus.'_DEV_DATABASE');
            self::check(is_string($schema)&&preg_match('/^[A-Za-z0-9_]+$/D',$schema)===1
                && preg_match('/(?:^|_)dev(?:_|$)/i',$schema)===1 && $reader->nomBD===$schema
                && !in_array($schema,$schemas,true),'Moodle DEV no acreditat.');
            try {
                $reader->connectarBD();
                $r=$reader->connexio->query('SELECT DATABASE() AS db,@@server_uuid AS server_uuid')->fetch_assoc();
                self::check(($r['db']??null)===$schema&&($r['server_uuid']??null)===$primary,
                    'Moodle no comparteix el primari transaccional. Cal el propietari de campus remot.');
            } finally { $reader->desconectarBD(); }
            self::engine($db,$schema,'mdl_user');
            self::engine($db,$schema,'mdl_config');
            $schemas[$campus]=$schema;
        }
        return $schemas;
    }

    public static function accountPlan(array $accounts,array $members,string $dni,string $oldEmail,string $newEmail):?array
    {
        if ($oldEmail===$newEmail) return null;
        self::check(count($accounts)===1&&$members!==[],'El compte Moodle no és inequívoc.');
        $account=$accounts[0];
        self::check(in_array($account['auth']??null,['manual','email'],true)
            && ($account['deleted']??null)==='0'&&($account['suspended']??null)==='0'
            && ($account['mnethostid']??null)===($account['local_host']??null)
            && preg_match('/^[1-9][0-9]{0,18}$/D',(string)($account['id']??''))
            && strlen($newEmail)<=100 && strtolower(trim((string)$account['email']))===strtolower(trim($oldEmail)),
            'El correu o l’autoritat del compte Moodle han canviat.');
        foreach ($members as $row) self::check(($row['DNI']??null)===$dni,
            'El compte Moodle està vinculat a identitats històriques diferents.');
        return $account+['members'=>count($members)];
    }

    /** The SIF seal contains hashes only. Read the actual prior WEB revision
     * so a later local-only correction cannot be confused with a linked one. */
    private static function previous(PDO $db,int $id,array $source,string $paySource):?array
    {
        $rows=self::q($db,"SELECT UUID_EVENT,RESULT,AFTER_HASH,CHANGESET_JSON FROM sif_dev.sif_audit_event
            WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND ACTION=? ORDER BY ID DESC LIMIT 1 FOR UPDATE",
            [self::RESOURCE,(string)$id,self::ACTION])->fetchAll(PDO::FETCH_ASSOC);
        if ($rows===[]) return null;
        $event=$rows[0];$json=json_decode($event['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR);
        $canonical=$json['canonical_json']??null;
        self::check($event['RESULT']==='SUCCESS'&&is_string($canonical)&&hash('sha256',$canonical)===$event['AFTER_HASH']);
        $manifest=json_decode($canonical,true,16,JSON_THROW_ON_ERROR);
        self::check(($manifest['schema']??null)==='LINKED_ACADEMIC_IDENTITY_V1'
            && ($manifest['enrollment_id']??null)===$id&&($manifest['anchor_sha256']??null)===$source['ANCHOR_SHA256']
            && ($manifest['idpag']??null)===(int)$source['IDPAG']&&($manifest['source']??null)===$paySource&&is_int($manifest['projection_revision']??null));
        $row=self::q($db,'SELECT ACADEMIC_EMAIL,ACADEMIC_DNI,DOCUMENT_TYPE,ISSUER_COUNTRY FROM academic_identity_projection_history
            WHERE ENROLLMENT_ID=? AND REVISION=? AND ANCHOR_SHA256=? FOR SHARE',
            [$id,$manifest['projection_revision'],$source['ANCHOR_SHA256']])->fetch(PDO::FETCH_ASSOC);
        self::check(is_array($row)&&self::identityHash($row['ACADEMIC_DNI'],$row['ACADEMIC_EMAIL'],$row['DOCUMENT_TYPE'],$row['ISSUER_COUNTRY'])===$manifest['identity_sha256']);
        return ['event'=>$event['UUID_EVENT'],'revision'=>$manifest['projection_revision'],'email'=>$row['ACADEMIC_EMAIL'],'moodle'=>$manifest['moodle']??null];
    }

    public static function identityHash(string $dni,?string $email,?string $type,?string $country):string
    { return hash('sha256',json_encode([$dni,$email,$type,$country],JSON_THROW_ON_ERROR)); }

    /** Must be in the projection owner's transaction with the named locks. */
    public static function prepare(PDO $db,int $id,array $source,array $change,int $revision,array $discovery):array
    {
        self::check($db->inTransaction()&&self::available());
        $raw=self::q($db,'SELECT ID,IDPAG,TIPUS_INSC,usuari,DNI,CORREU FROM inscripcions WHERE ID=? FOR SHARE',[$id])->fetch(PDO::FETCH_ASSOC);
        self::check(is_array($raw)&&array_intersect_key($raw,$discovery['row'])===$discovery['row']
            && $raw['DNI']===$source['DNI']&&$raw['CORREU']===$source['CORREU']&&$raw['IDPAG']===$source['IDPAG']);
        self::engine($db,'sif_dev','sif_audit_event');
        $previous=self::previous($db,$id,$source,$discovery['source']);
        self::check($previous===null||$previous['revision']<$revision+1);
        $oldEmail=$previous['email']??$source['CORREU'];
        $newEmail=$change['correu'];
        $type=$discovery['source'];$order=(int)$raw['IDPAG'];
        $payContact='NONE';$challenges=[];$membersPay=[];$contacts=[];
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
            $challenges=self::q($db,"SELECT UUID_CHALLENGE,ID_INSC,STATUS FROM sif_dev.payment_access_challenge
                WHERE SOURCE_TYPE=? AND IDPAG=? AND STATUS IN ('PREPARING','SENDING','SENT','VERIFIED')
                ORDER BY UUID_CHALLENGE LIMIT 1001 FOR UPDATE",[$type,$order])->fetchAll(PDO::FETCH_ASSOC);
            self::check(count($challenges)<=1000);
            foreach ($challenges as $challenge) self::check(in_array((int)$challenge['ID_INSC'],$memberIds,true));
        }
        $account=null;$user=(string)($raw['usuari']??'');
        if (($previous['moodle']??null)!==null&&($user===''||$user==='0')&&$oldEmail!==$newEmail) self::check(false);
        if ($user!==''&&$user!=='0'&&$oldEmail!==$newEmail) {
            self::check(is_string($oldEmail)&&is_string($newEmail)&&filter_var($newEmail,FILTER_VALIDATE_EMAIL)!==false
                && strlen($user)<=100);
            $schemas=self::samePrimaryMoodle($db);$accounts=[];
            foreach ($schemas as $campus=>$schema) {
                $local=self::q($db,"SELECT value FROM `$schema`.mdl_config WHERE name='mnet_localhost_id' LIMIT 2 FOR SHARE")->fetchAll(PDO::FETCH_COLUMN);
                self::check(count($local)===1&&preg_match('/^[1-9][0-9]*$/D',$local[0])===1,'Autoritat Moodle local no acreditada.');
                $rows=self::q($db,"SELECT id,username,email,auth,deleted,suspended,mnethostid,timemodified,idnumber
                    FROM `$schema`.mdl_user WHERE username=? LIMIT 2 FOR UPDATE",[$user])->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $r) {
                    self::check($r['username']===$user);
                    $accounts[]=$r+['schema'=>$schema,'campus'=>$campus,'local_host'=>$local[0]];
                }
            }
            $members=self::q($db,'SELECT ID,DNI,usuari FROM inscripcions WHERE usuari=? ORDER BY ID LIMIT 2001 FOR SHARE',[$user])->fetchAll(PDO::FETCH_ASSOC);
            self::check(count($members)<=2000&&in_array($id,array_map('intval',array_column($members,'ID')),true));
            foreach ($members as $member) self::check($member['usuari']===$user);
            $account=self::accountPlan($accounts,$members,$source['DNI'],$oldEmail,$newEmail);
            if (($previous['moodle']??null)!==null) self::check($previous['moodle']['campus']===$account['campus']&&$previous['moodle']['account_id']===$account['id']);
            foreach ($schemas as $schema) {
                $rows=self::q($db,"SELECT id FROM `$schema`.mdl_user WHERE email=? AND deleted=0 LIMIT 2 FOR UPDATE",[$newEmail])->fetchAll(PDO::FETCH_COLUMN);
                foreach ($rows as $other) self::check($schema===$account['schema']&&$other===$account['id'],
                    'El correu ja està vinculat a un altre compte Moodle.');
            }
        }
        // OTP challenges can expire/create between preview and confirm:
        // bind identity, account and payer, not a transient challenge count.
        $binding=['source'=>$type,'idpag'=>$order,'previous'=>$previous,'pay_contact'=>$payContact,
            'contacts'=>$contacts,'payer_fingerprint'=>$payerFingerprint??null,'members'=>$membersPay,'moodle'=>$account];
        // Do not leak account IDs, hashes or other enrollment identities to UI.
        return ['binding'=>$binding,'challenges'=>$challenges,'account'=>$account,'pay_contact'=>$payContact,
            'moodle_accounts'=>$account===null?0:1,'moodle_members'=>$account['members']??0];
    }

    /** Actual transactional Moodle, PAY and SIF writes. Only called after
     * insertion and readback of the new academic projection. */
    public static function commit(PDO $db,int $id,array $source,array $change,int $newRevision,string $actor,array $plan):void
    {
        self::check($db->inTransaction()&&strlen($actor)<=120);
        $binding=$plan['binding'];$type=$binding['source'];$order=$binding['idpag'];$account=$plan['account'];
        if ($account!==null) {
            $schema=$account['schema'];self::check(preg_match('/^[A-Za-z0-9_]+$/D',$schema)===1);
            $affected=self::q($db,"UPDATE `$schema`.mdl_user SET email=?,timemodified=?
                WHERE id=? AND BINARY username=BINARY ? AND BINARY email=BINARY ? AND timemodified=? AND deleted=0 AND suspended=0",
                [$change['correu'],time(),$account['id'],$account['username'],$account['email'],$account['timemodified']])->rowCount();
            self::check($affected===1,'No s’ha pogut verificar el canvi de correu Moodle.');
            $after=self::q($db,"SELECT id,username,email,auth,deleted,suspended,mnethostid,timemodified,idnumber
                FROM `$schema`.mdl_user WHERE id=? FOR UPDATE",[$account['id']])->fetch(PDO::FETCH_ASSOC);
            self::check(is_array($after)&&$after['email']===$change['correu']);
            foreach (['id','username','auth','deleted','suspended','mnethostid','idnumber'] as $field)
                self::check($after[$field]===$account[$field]);
        }
        if ($type!=='NONE') {
            foreach ($plan['challenges'] as $challenge) {
                $updated=self::q($db,"UPDATE sif_dev.payment_access_challenge SET STATUS='INVALIDATED',INVALIDATED_AT=UTC_TIMESTAMP(6)
                    WHERE UUID_CHALLENGE=? AND SOURCE_TYPE=? AND IDPAG=? AND ID_INSC=? AND STATUS=?",
                    [$challenge['UUID_CHALLENGE'],$type,$order,$challenge['ID_INSC'],$challenge['STATUS']]);
                self::check($updated->rowCount()===1,'No s’ha pogut revocar la verificació PAY anterior.');
            }
            self::check(self::q($db,"SELECT 1 FROM sif_dev.payment_access_challenge WHERE SOURCE_TYPE=? AND IDPAG=?
                AND STATUS IN ('PREPARING','SENDING','SENT','VERIFIED') LIMIT 1 FOR UPDATE",[$type,$order])->fetchColumn()===false);
            self::q($db,'INSERT INTO sif_dev.payment_access_audit(EVENT_CODE,SOURCE_TYPE,ID_INSC,IDPAG,ACTOR_TYPE,ACTOR_ID)
                VALUES (?,?,?,?,?,?)',['ACADEMIC_IDENTITY_LINKED',$type,$id,$order,'SECRETARY',$actor]);
        }
        $body=['schema'=>'LINKED_ACADEMIC_IDENTITY_V1','enrollment_id'=>$id,'idpag'=>$order,'source'=>$type,
            'projection_revision'=>$newRevision,'anchor_sha256'=>$source['ANCHOR_SHA256'],
            'identity_sha256'=>self::identityHash($change['dni'],$change['correu'],$change['document_type'],$change['issuer_country']),
            'moodle'=>$account===null?($binding['previous']['moodle']??null):['campus'=>$account['campus'],'account_id'=>$account['id'],'members'=>$account['members']]];
        $canonical=json_encode($body,JSON_THROW_ON_ERROR);$hash=hash('sha256',$canonical);
        $uuid=bin2hex(random_bytes(16));$uuid=substr($uuid,0,8).'-'.substr($uuid,8,4).'-4'.substr($uuid,13,3).'-a'.substr($uuid,17,3).'-'.substr($uuid,20,12);
        $insert=self::q($db,'INSERT INTO sif_dev.sif_audit_event(UUID_EVENT,REQUEST_ID,CORRELATION_ID,CAUSATION_ID,ACTION,RESULT,RESOURCE_TYPE,RESOURCE_ID,
            SOURCE_ENVIRONMENT,SOURCE_CHANNEL,ACTOR_TYPE,ACTOR_ID,REASON_CODE,BEFORE_HASH,AFTER_HASH,CHANGESET_JSON,OCCURRED_AT)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP(6))',[$uuid,$uuid,$uuid,$binding['previous']['event']??null,
            self::ACTION,'SUCCESS',self::RESOURCE,(string)$id,'DEVELOPMENT','INTRANET','HUMAN',$actor,'ACADEMIC_IDENTITY_LINKED',null,$hash,
            json_encode(['canonical_json'=>$canonical],JSON_THROW_ON_ERROR)]);
        self::check($insert->rowCount()===1);
        $stored=self::q($db,'SELECT AFTER_HASH,CHANGESET_JSON FROM sif_dev.sif_audit_event WHERE UUID_EVENT=? FOR UPDATE',[$uuid])->fetch(PDO::FETCH_ASSOC);
        self::check(is_array($stored)&&$stored['AFTER_HASH']===$hash
            && (json_decode($stored['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR)['canonical_json']??null)===$canonical);
    }
}
