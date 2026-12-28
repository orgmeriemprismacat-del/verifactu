<?php
declare(strict_types=1);
require_once __DIR__.'/Cur010WebEditionAdmission.php';

/**
 * #2023 transactional candidate for ordinary, unpaid WEB registrations.
 * Positive independent IDPAG uses the same canonical PAY revision fence.
 * No fiscal/commercial/Moodle relationship is rewritten.
 *
 * One dedicated, non-persistent MySQL connection across the three DEV schemas.
 * Never grant writes on SIF/INTRA or reuse shared legacy writer credentials.
 */
final class IntranetStudentIdentityWriter
{
    public static function enabled(): bool
    {
        return getenv('SIF_ENV') === 'development'
            && getenv('INTRA_ACADEMIC_IDENTITY_PROJECTION_READ_ENABLED') !== '1'
            && getenv('INTRA_ACADEMIC_IDENTITY_PREVIEW_ENABLED') === '1'
            && getenv('INTRA_ACADEMIC_IDENTITY_WRITE_CANDIDATE_ENABLED') === '1'
            && getenv('SIF_PAYMENT_ACADEMIC_REVISION_ENABLED') === '1';
    }

    private static function secret(): string
    {
        $key = getenv('INTRA_ACADEMIC_IDENTITY_AUDIT_KEY');
        if (!is_string($key) || strlen($key) < 32) {
            throw new RuntimeException('Auditoria d’identitat no disponible', 503);
        }
        return $key;
    }

    private static function db(): PDO
    {
        if (!self::enabled()) throw new RuntimeException('Desament d’identitat no disponible', 503);
        self::secret();
        $dsn = getenv('INTRA_ACADEMIC_IDENTITY_DEV_DSN');
        $user = getenv('INTRA_ACADEMIC_IDENTITY_DEV_USER');
        $pass = getenv('INTRA_ACADEMIC_IDENTITY_DEV_PASSWORD');
        if (!is_string($dsn) || !str_starts_with($dsn, 'mysql:')
            || !is_string($user) || $user === '' || !is_string($pass) || $pass === '') {
            throw new RuntimeException('Connexió dedicada d’identitat no disponible', 503);
        }
        $db = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_PERSISTENT => false,
            PDO::ATTR_TIMEOUT => 3,
            PDO::ATTR_STRINGIFY_FETCHES => true,
        ]);
        if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'web_dev') {
            throw new RuntimeException('Esquema d’identitat no disponible', 503);
        }
        self::assertConfiguredAuthority($db);
        $db->exec('SET NAMES utf8mb4');
        $db->exec('SET SESSION innodb_lock_wait_timeout=3');
        $db->exec('SET SESSION lock_wait_timeout=3');
        return $db;
    }

    /** A DSN named web_dev is not sufficient: the dedicated writer must
     * point at the same primary as the existing WEB reader and INTRA ACL. */
    public static function assertConfiguredAuthority(PDO $db): void
    {
        $primary = $db->query('SELECT @@server_uuid AS server_uuid, @@GLOBAL.read_only AS read_only,
            @@GLOBAL.super_read_only AS super_read_only')->fetch(PDO::FETCH_ASSOC);
        $uuid = $primary['server_uuid'] ?? null;
        if (!is_string($uuid) || preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD',$uuid)!==1
            || (string)($primary['read_only']??'1')!=='0' || (string)($primary['super_read_only']??'1')!=='0') {
            throw new RuntimeException('Autoritat d’identitat no disponible',503);
        }
        require_once __DIR__.'/LegacyConnexioWeb.php';
        require_once __DIR__.'/ConnexioIntranet.php';
        require_once __DIR__.'/ConnexioWeb.php';
        // The prepared WEB reader also owns the notes identity lock; every
        // identity writer must prove that it shares that exact primary.
        foreach ([[new LegacyConnexioWeb(),'web_dev'],[new ConnexioWeb(),'web_dev'],[new ConnexioIntranet(),'intra_dev']] as [$reader,$schema]) {
            try {
                $reader->connectarBD();
                if (!$reader->connexio instanceof mysqli) throw new RuntimeException('Autoritat de lectura no disponible',503);
                $result=$reader->connexio->query('SELECT DATABASE() AS db, @@server_uuid AS server_uuid');
                if (!$result instanceof mysqli_result) throw new RuntimeException('Autoritat de lectura no disponible',503);
                try { $actual=$result->fetch_assoc(); } finally { $result->free(); }
                if (($actual['db']??null)!==$schema || ($actual['server_uuid']??null)!==$uuid) {
                    throw new RuntimeException('Les connexions d’identitat no comparteixen autoritat',503);
                }
            } finally {
                if ($reader->connexio instanceof mysqli) $reader->desconectarBD();
            }
        }
    }

    private static function query(PDO $db, string $sql, array $params = []): PDOStatement
    {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /** Exact zero, including usual DECIMAL representation; NULL is unknown. */
    private static function zero(mixed $value): bool
    {
        return is_string($value) && preg_match('/^0(?:[.]0{1,2})?$/D', $value) === 1;
    }

    private static function blank(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }

    /** Server-side precondition only; never recompute a course price. */
    public static function eligible(array $row, bool $positiveAllowed = false): bool
    {
        $idpag=$row['IDPAG']??null;
        $amount=$row['A_PAGAR']??null;
        if (!is_string($idpag) || !preg_match('/^(?:0|[1-9][0-9]{0,9})$/D',$idpag)
            || (int)$idpag>2147483647 || !is_string($amount)
            || preg_match('/^[0-9]{1,10}(?:[.]\d{1,2})?$/D',$amount)!==1
            || ($idpag==='0' ? !self::zero($amount) : !$positiveAllowed)) return false;
        // A PAY invitation/registration confirmation can already have been
        // sent. Its historical notification flag is preserved; OTP is
        // required anew, not assumed from the old URL or fresh capability.
        if (!in_array($row['enviat_correu_confirmacio']??null,
            $idpag==='0'?['0']:['0','1'],true)) return false;
        foreach (['PAGAMENT','usuari','TIPUS_DESC','GENERAT',
            'FRACCIONAT','INSC_MAILING','correu_pendent_inici',
            'correu_pendent_inici_gen','correu_curs_superat','correu_info_certificat'] as $column) {
            if (!self::zero($row[$column] ?? null)) return false;
        }
        foreach (['DATA PAG','DATA_BAIXA','data_reclamacio'] as $column) {
            if (!array_key_exists($column, $row) || $row[$column] !== null) return false;
        }
        foreach (['CERTIFICAT','OBS CERT','OBSERVACIONS','COMENTARIS','FRACCIO',
            'pag_observacions','reclamat','forma_pagament','MOTIU_BAIXA','QUI_BAIXA'] as $column) {
            if (!array_key_exists($column, $row) || !self::blank($row[$column])) return false;
        }
        return ($row['TIPUS_INSC'] ?? null) === 'I' && in_array($row['INSC CURS']??null,$idpag==='0'?['0']:['0','1'],true)
            && ($row['PERENNE'] ?? null) === 'X'
            && array_key_exists('FACTURA_RELACIONADA', $row)
            && ($row['FACTURA_RELACIONADA'] === null || self::zero($row['FACTURA_RELACIONADA']));
    }

    private static function revision(array $row): string
    {
        $value = $row['ACADEMIC_IDENTITY_REVISION'] ?? null;
        if (!is_string($value) || preg_match('/^[1-9][0-9]{0,19}$/D', $value) !== 1) {
            throw new RuntimeException('Revisió d’identitat no disponible', 503);
        }
        return $value;
    }

    private static function assertInnoDb(PDO $db, string $schema, string $table): void
    {
        // Constants only. Retain metadata locks for the current transaction.
        $db->query("SELECT 1 FROM `$schema`.`$table` LIMIT 0");
        $engine = self::query($db, 'SELECT ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=? AND TABLE_NAME=?', [$schema,$table])->fetchColumn();
        if ($engine !== 'InnoDB') throw new RuntimeException('Autoritat transaccional d’identitat no disponible', 503);
    }

    /** Check known reference families on the same connection/transaction.
     * Unknown physical schema is an error, never a successful empty read. */
    private static function positiveEnabled(): bool
    {
        return getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED')==='1'
            && filter_var(getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED')?:'0',FILTER_VALIDATE_BOOLEAN)
            && filter_var(getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED')?:'0',FILTER_VALIDATE_BOOLEAN);
    }

    private static function assertNoReferences(PDO $db, int $id, array $row, array $change): array
    {
        $docs = [$row['DNI'], $change['dni']];
        $emails = [$row['CORREU'], $change['correu']];
        $idpag=(string)$row['IDPAG'];
        $documentChange=$row['DNI']!==$change['dni'];
        $checks = [
            // An email-only edit never moves or merges the rest of the
            // academic history. Other rows of THIS document remain intact.
            ['web_dev','inscripcions',$documentChange
                ? 'ID<>? AND (DNI IN (?,?) OR (CORREU<>\'\' AND CORREU IN (?,?)))'
                : 'ID<>? AND DNI<>? AND CORREU<>\'\' AND CORREU IN (?,?)',
                $documentChange?[$id,...$docs,...$emails]:[$id,$row['DNI'],...$emails]],
            ['web_dev','inscripcions_reptes','DNI IN (?,?) OR CORREU IN (?,?)',[...$docs,...$emails]],
            ['web_dev','respGrups','DNI IN (?,?) OR CORREU IN (?,?)',[...$docs,...$emails]],
            ['web_dev','regal','USAT=? OR NIFC IN (?,?) OR MAILC IN (?,?)',[$id,...$docs,...$emails]],
            ['web_dev','recent_titulat','ID_INSC=?',[$id]],
            ['web_dev','intra_course_terms','enrollment_id=?',[$id]],
            ['sif_dev','enrollment_fund_movement','ID_INSC_ORIGEN=? OR ID_INSC_DESTI=?',[$id,$id]],
            ['sif_dev','credit_balance','(HOLDER_TYPE IN (\'INSCRIPCIO\',\'ENROLLMENT\') AND HOLDER_ID=?)
                OR (SOURCE_TYPE IN (\'INSCRIPCIO\',\'ENROLLMENT\') AND SOURCE_ID=?)',[(string)$id,(string)$id]],
            ['sif_dev','payment_link_source_block','SOURCE_TYPE IN (\'CURS\',\'TALLER\') AND SOURCE_ID=?',[(string)$id]],
            ['sif_dev','redsys_payment_intent','SOURCE_TYPE IN (\'CURS\',\'TALLER\') AND SOURCE_ID=?',[(string)$id]],
            ['sif_dev','fact_rels','SOURCE_TYPE IN (\'INSCRIPCIO\',\'ENROLLMENT\') AND SOURCE_ID=?',[(string)$id]],
            ['sif_dev','factura_linia','SOURCE_TYPE IN (\'INSCRIPCIO\',\'ENROLLMENT\') AND SOURCE_ID=?',[(string)$id]],
            ['sif_dev','commercial_operation','SOURCE_ID=?',[(string)$id]],
            ['sif_dev','course_change_event','SOURCE_ENROLLMENT_ID=? OR TARGET_ENROLLMENT_ID=?',[$id,$id]],
            ['sif_dev','enrollment_cancellation_case','ENROLLMENT_ID=?',[$id]],
            ['sif_dev','pending_refund_lot','enrollment_id=?',[$id]],
            ['intra_dev','uc130_membership','source_system=\'WEB\' AND enrollment_id=?',[$id]],
        ];
        if ($documentChange) {
            // The same WEB identity lock also protects the DEV GESTIO notes writer.
            // A GESTIO read error fails closed; do not treat it as an empty journal.
            require_once __DIR__.'/IntranetStudentNotesReader.php';
            if (IntranetStudentNotesReader::hasHistoricalReferences($docs[0],$docs[1])) {
                throw new RuntimeException('La identitat té observacions històriques; cal una projecció acadèmica.',409);
            }
            $checks[]=['web_dev','promocions','DNI IN (?,?)',$docs];
            $checks[]=['web_dev','factures','cif IN (?,?)',$docs];
            $checks[]=['sif_dev','credit_balance','HOLDER_NIF_CIF IN (?,?)',$docs];
        }
        if ($idpag!=='0') {
            // A single canonical IDPAG, not a PACK/GRUP or another enrollment.
            $checks[]=['web_dev','inscripcions','IDPAG=? AND ID<>?',[$idpag,$id]];
            $checks[]=['web_dev','respGrups','IDPAG=?',[$idpag]];
            $checks[]=['sif_dev','redsys_payment_intent','IDPAG=?',[$idpag]];
            $checks[]=['sif_dev','payment_transaction','IDPAG=?',[$idpag]];
            $checks[]=['sif_dev','payment_link_source_block','IDPAG=?',[$idpag]];
            // Prior OTP and separately appointed contacts are not financial
            // allocations. Keep them intact, admit only exact CURS scope.
            // Any cross-source/orphan identity history is a conflict.
            foreach (['payment_access_contact','payment_access_challenge','payment_access_audit',
                'payment_confirmation_session_redeem'] as $table) {
                $checks[]=['sif_dev',$table,
                    '(ID_INSC=? OR IDPAG=?) AND NOT (SOURCE_TYPE <=> \'CURS\' AND ID_INSC <=> ? AND IDPAG <=> ?)',
                    [$id,$idpag,$id,$idpag]];
            }
        } else {
            foreach (['payment_access_contact','payment_access_challenge','payment_access_audit',
                'payment_confirmation_session_redeem'] as $table) {
                $checks[]=['sif_dev',$table,'ID_INSC=?',[$id]];
            }
        }
        // A coordination row is a persistent sentinel, NOT evidence of a
        // payment. Take a shared locking read of the canonical PK (or gap)
        // so an owner acquiring it FOR UPDATE must wait. Never insert it or
        // consider its presence proof of a historical financial operation.
        self::assertInnoDb($db,'sif_dev','enrollment_payment_flow_lock');
        self::query($db,"SELECT SOURCE_ID FROM sif_dev.enrollment_payment_flow_lock
            WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? FOR SHARE",[(string)$id])->fetchAll(PDO::FETCH_COLUMN);
        foreach ($checks as [$schema,$table,$where,$args]) {
            self::assertInnoDb($db,$schema,$table);
            if (self::query($db,"SELECT 1 FROM `$schema`.`$table` WHERE $where LIMIT 1 FOR SHARE",$args)->fetchColumn() !== false) {
                throw new RuntimeException('Hi ha relacions d’identitat, de pagament o històriques que requereixen conciliació.',409);
            }
        }
        // Preserve the academic / authorized payer split. Read and lock
        // journals in the same RR transaction as the enrollment. No V2 job
        // is resumed or edited; every applicable result is bound into the
        // preview ticket so a payer change between review and save conflicts.
        foreach (['course_payer_event','course_payer_v2','payment_access_contact'] as $table) {
            self::assertInnoDb($db,'sif_dev',$table);
        }
        $where=$idpag==='0'?'enrollment_id=?':'(enrollment_id=? OR idpag=?)';
        $args=$idpag==='0'?[$id]:[$id,$idpag];
        $events=self::query($db,"SELECT seq,enrollment_id,idpag,kind,operation,authorization_uuid,request_key,entity_json,evidence_ref,pending_cents,actor,reason
            FROM sif_dev.course_payer_event WHERE $where ORDER BY seq LIMIT 101 FOR SHARE",$args)->fetchAll(PDO::FETCH_ASSOC);
        $jobs=self::query($db,"SELECT enrollment_id,idpag,authorization_uuid,request_key,profile_json,debt_cents,mail_state,directory_state,
            digest,pending_cents,SHA2(CAST(mail_json AS BINARY),256) AS mail_fingerprint
            FROM sif_dev.course_payer_v2 WHERE $where ORDER BY request_key LIMIT 101 FOR SHARE",$args)->fetchAll(PDO::FETCH_ASSOC);
        $contacts=$idpag==='0'?[]:self::query($db,"SELECT SOURCE_TYPE,ID_INSC,IDPAG,UUID_AUTHORIZATION,STATUS,PAYER_EMAIL,EMAIL_SHA256,
            PAYER_NAME,AUTHORIZED_BY,CREATED_AT,REVOKED_AT,REVOKED_BY
            FROM sif_dev.payment_access_contact WHERE ID_INSC=? OR IDPAG=? ORDER BY UUID_AUTHORIZATION LIMIT 101 FOR SHARE",
            [$id,$idpag])->fetchAll(PDO::FETCH_ASSOC);
        return self::reviewPayerScope($id,$idpag,$documentChange,$contacts,$events,$jobs);
    }

    /** Explicit access-only profile, not a financial ownership decision.
     * For DNI changes no V2 or LINK history is admitted. For academic email
     * only, terminal V2 access and an independently authorized, unchanged
     * recipient can coexist with the correction. Pending/unknown work,
     * an assumption, fiscal proposal or inconsistent history is a conflict. */
    public static function reviewPayerScope(int $id,string $idpag,bool $documentChange,array $contacts,array $events,array $jobs): array
    {
        $reject=static function(): never {
            throw new RuntimeException('El pagador, l’enllaç o una gestió PAY requereixen conciliació abans de corregir la identitat.',409);
        };
        if (count($contacts)>100||count($events)>100||count($jobs)>100
            || ($idpag==='0'&&($contacts!==[]||$events!==[]||$jobs!==[]))) $reject();
        $active=null;$known=[];$jobMap=[];
        foreach ($contacts as $c) {
            $uuid=$c['UUID_AUTHORIZATION']??null;$email=$c['PAYER_EMAIL']??null;
            if (($c['SOURCE_TYPE']??null)!=='CURS'||(string)($c['ID_INSC']??'')!==(string)$id
                || (string)($c['IDPAG']??'')!==$idpag||!is_string($uuid)
                || preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$uuid)!==1
                || isset($known[$uuid])||!is_string($email)||!filter_var($email,FILTER_VALIDATE_EMAIL)
                || ($c['EMAIL_SHA256']??null)!==hash('sha256',strtolower(trim($email)))
                || !in_array($c['STATUS']??null,['ACTIVE','REVOKED'],true)) $reject();
            $known[$uuid]=$c;
            if ($c['STATUS']==='ACTIVE') { if ($active!==null) $reject(); $active=$uuid; }
        }
        if (($events!==[]||$jobs!==[])&&($documentChange||$active===null)) $reject();
        foreach ($jobs as $j) {
            $uuid=$j['authorization_uuid']??null;$key=$j['request_key']??null;
            $profile=is_string($j['profile_json']??null)?json_decode($j['profile_json'],true,8):null;
            if ((string)($j['enrollment_id']??'')!==(string)$id||(string)($j['idpag']??'')!==$idpag
                || !is_string($uuid)||!isset($known[$uuid])||!is_string($key)||isset($jobMap[$key])
                || preg_match('/^[a-f0-9]{32}$/D',$key)!==1
                || !array_key_exists('debt_cents',$j)||$j['debt_cents']!==null
                || !in_array($j['mail_state']??null,['NONE','SENT'],true)
                || !in_array($j['directory_state']??null,['NONE','DONE'],true)
                || !is_array($profile)||($profile['debt']??null)!==false||($profile['invoice']??null)!==false
                || ($profile['release']??false)!==false||!is_string($profile['email']??null)
                || !is_bool($profile['send']??null)||!is_bool($profile['sync']??null)||!is_bool($profile['rotate']??null)
                || $j['mail_state']!==($profile['send']?'SENT':'NONE')
                || $j['directory_state']!==($profile['sync']?'DONE':'NONE')
                || hash('sha256',strtolower(trim($profile['email'])))!==$known[$uuid]['EMAIL_SHA256']) $reject();
            $j['_rotate']=$profile['rotate'];$jobMap[$key]=$j;
        }
        $last=null;$rotated=[];
        foreach ($events as $e) {
            $uuid=$e['authorization_uuid']??null;$key=$e['request_key']??null;
            if ((string)($e['enrollment_id']??'')!==(string)$id||(string)($e['idpag']??'')!==$idpag
                || ($e['kind']??null)!=='LINK'||!in_array($e['operation']??null,['ROTATE','REVOKE'],true)
                || !is_string($uuid)||!isset($known[$uuid])||!array_key_exists('entity_json',$e)||$e['entity_json']!==null
                || !array_key_exists('evidence_ref',$e)||$e['evidence_ref']!==null) $reject();
            if ($e['operation']==='ROTATE') {
                if (!is_string($key)||!isset($jobMap[$key])||isset($rotated[$key])
                    || $jobMap[$key]['authorization_uuid']!==$uuid||$jobMap[$key]['_rotate']!==true) $reject();
                $rotated[$key]=true;
            }
            $last=$e;
        }
        foreach ($jobMap as $key=>$j) if ($j['_rotate']!==isset($rotated[$key])) $reject();
        if ($last!==null&&($last['operation']!=='ROTATE'||$last['authorization_uuid']!==$active)) $reject();
        if ($jobs!==[]&&!in_array($active,array_column($jobs,'authorization_uuid'),true)) $reject();
        $mode=$idpag==='0'?'NONE':($active!==null?'AUTHORIZED':($contacts===[]?'ACADEMIC':'REVOKED'));
        return ['mode'=>$mode,'fingerprint'=>hash('sha256',json_encode([$contacts,$events,$jobs],JSON_THROW_ON_ERROR))];
    }

    /** Actor and reason are bound to the reviewed, normalized values and
     * exact expected revision. No PII is carried in the opaque ticket itself. */
    private static function digest(string $domain, array $values): string
    {
        return hash_hmac('sha256', $domain.'|'.json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), self::secret());
    }

    private static function ticket(string $revision, int $expires, array $command): string
    {
        return $revision.':'.$expires.':'.self::digest('academic-identity-preview-v1', [$revision,$expires,$command]);
    }

    public static function ticketMatches(string $ticket, string $revision, array $command, int $now): bool
    {
        if (preg_match('/^([1-9][0-9]{0,19}):([1-9][0-9]{9}):[a-f0-9]{64}$/D', $ticket, $parts) !== 1
            || $parts[1] !== $revision || (int)$parts[2] < $now || (int)$parts[2] > $now+300) return false;
        return hash_equals(self::ticket($revision,(int)$parts[2],$command),$ticket);
    }

    /** Preview and write repeat the same locked server checks. No external
     * operation or economic engine is called inside this transaction. */
    public static function run(string $scope, int $id, string $dni, array $expected, array $proposed,
        string $reason, string $actor, ?string $ticket = null): array
    {
        IntranetStudentIdentityEditor::assertReason($reason);
        if (!in_array($scope,['general','enrollment'],true) || $id<1 || $actor==='' || strlen($actor)>150) {
            throw new RuntimeException('Àmbit o actor d’identitat invàlid',422);
        }
        $db = self::db();
        $locks = [];
        try {
            // Canonical order: UC130 admission, OTP, course; never wait on
            // these locks holding a WEB row lock or a SIF transaction.
            foreach (['prisma:academic-identity-projection','uc130:admission:'.substr(hash('sha256','sif_dev'),0,32),
                'prisma:payment-otp:'.$id, 'sif:uc014:course:'.$id] as $lock) {
                if ((int)self::query($db,'SELECT GET_LOCK(?,3)',[$lock])->fetchColumn() !== 1) {
                    throw new RuntimeException('Hi ha una operació en curs. Torna a revisar la fitxa.',409);
                }
                $locks[] = $lock;
            }
            $editionLease=Cur010WebEditionAdmission::acquireEnrollmentEdition($db,$id);
            if ($editionLease!==null) $locks[]=$editionLease;
            $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $db->beginTransaction();
            self::assertInnoDb($db,'web_dev','inscripcions');
            self::assertInnoDb($db,'web_dev','academic_identity_correction_audit');
            $rows = self::query($db,'SELECT * FROM inscripcions WHERE ID=? FOR UPDATE',[$id])->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows)!==1 || $rows[0]['DNI']!==$dni || !self::eligible($rows[0],self::positiveEnabled())) {
                throw new RuntimeException('Aquesta matrícula requereix conciliació d’identitat o PAY.',409);
            }
            $row = $rows[0];
            Cur010WebEditionAdmission::assertEnrollmentWrite($db,$row,$editionLease);
            $revision = self::revision($row);
            if ($scope==='general') {
                // Use a current locking read, not a RR snapshot, because an
                // email-only correction may coexist with earlier enrollments.
                // Keep the latest matching document range until COMMIT.
                $latest=self::query($db,'SELECT ID FROM inscripcions WHERE DNI=?
                    ORDER BY DATA_INSC DESC,ID DESC LIMIT 1 FOR SHARE',[$dni])->fetchColumn();
                if ((string)$latest!==(string)$id) throw new RuntimeException('La fitxa general ha canviat.',409);
            }
            $anchor = self::query($db,IntranetStudentIdentityEditor::snapshotSql($scope),[$id,$dni])->fetchAll(PDO::FETCH_ASSOC);
            if (count($anchor)!==1) throw new RuntimeException('La fitxa general ha canviat.',409);
            $columns = self::query($db,"SELECT COLUMN_NAME, CHARACTER_MAXIMUM_LENGTH
                FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'
                AND COLUMN_NAME IN ('DNI','CORREU','TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT')")->fetchAll(PDO::FETCH_ASSOC);
            $caps = [];
            foreach ($columns as $col) $caps[$col['COLUMN_NAME']] = (int)$col['CHARACTER_MAXIMUM_LENGTH'];
            if (count($caps)!==4 || $caps['DNI']<1 || $caps['CORREU']<1) {
                throw new RuntimeException('Esquema documental pendent de validació',503);
            }
            $change = IntranetStudentIdentityEditor::validate($row,$expected,$proposed,$caps);
            $payer=self::assertNoReferences($db,$id,$row,$change);
            $command = [$scope,$id,$row['IDPAG'],$actor,$expected['dni'],$expected['correu'],
                $change['dni'],$change['correu'],$reason,$payer['mode'],$payer['fingerprint']];
            if ($ticket===null) {
                $issued = self::ticket($revision,time()+300,$command);
                $db->rollBack(); // a preview never creates a durable change
                return ['can_save'=>true,'ticket'=>$issued,'proposed'=>$change,'blockers'=>[],
                    'requires_pay_otp'=>in_array($payer['mode'],['ACADEMIC','AUTHORIZED'],true),
                    'pay_contact'=>$payer['mode']];
            }
            if (!self::ticketMatches($ticket,$revision,$command,time())) {
                throw new RuntimeException('La proposta ha caducat o les dades han canviat. Torna-la a revisar.',409);
            }
            // Only identity columns. The reviewed WEB trigger increments the
            // revision; a missing/incorrect trigger causes full rollback.
            $updated = self::query($db,'UPDATE inscripcions SET DNI=?, CORREU=?
                WHERE ID=? AND BINARY DNI=BINARY ? AND (BINARY CORREU <=> BINARY ?)
                AND ACADEMIC_IDENTITY_REVISION=? AND IDPAG=?',
                [$change['dni'],$change['correu'],$id,$expected['dni'],$expected['correu'],$revision,$row['IDPAG']]);
            if ($updated->rowCount()!==1) throw new RuntimeException('La matrícula ha canviat.',409);
            $after = self::query($db,'SELECT i.*,
                ACADEMIC_IDENTITY_REVISION = CAST(? AS UNSIGNED)+1 AS REVISION_OK
                FROM inscripcions i WHERE ID=? FOR UPDATE',[$revision,$id])->fetch(PDO::FETCH_ASSOC);
            if (!is_array($after) || $after['DNI']!==$change['dni'] || $after['CORREU']!==$change['correu']
                || $after['IDPAG']!==$row['IDPAG'] || (int)$after['REVISION_OK']!==1) {
                throw new RuntimeException('No es pot verificar el canvi d’identitat.',503);
            }
            // Detect any unexpected side effect of a WEB trigger on fields,
            // including economic, academic and fiscal metadata. Only the two
            // identity columns, monotonic revision and auto-timestamp may differ.
            foreach ($row as $column=>$beforeValue) {
                if (in_array(strtoupper($column),['DNI','CORREU','ACADEMIC_IDENTITY_REVISION','ANTIBUG'],true)) continue;
                if (!array_key_exists($column,$after) || $after[$column]!==$beforeValue) {
                    throw new RuntimeException('S’han detectat altres canvis en la matrícula.',503);
                }
            }
            $newRevision = self::revision($after);
            self::query($db,'INSERT INTO academic_identity_correction_audit
                (ENROLLMENT_ID, SCOPE_NAME, ACTOR_ID, REVISION_BEFORE, REVISION_AFTER,
                 BEFORE_HMAC, AFTER_HMAC, CHANGE_REASON)
                VALUES (?,?,?,?,?,?,?,?)',
                [$id,$scope,$actor,$revision,$newRevision,
                    self::digest('academic-before-v1',[$id,$revision,$expected['dni'],$expected['correu']]),
                    self::digest('academic-after-v1',[$id,$newRevision,$change['dni'],$change['correu']]),$reason]);
            if (!$db->commit()) throw new RuntimeException('Resultat d’identitat no confirmat.',503);
            return ['saved'=>true,'id'=>(string)$id,'scope'=>$scope,'current'=>$change];
        } finally {
            if ($db->inTransaction()) $db->rollBack();
            foreach (array_reverse($locks) as $lock) {
                try { self::query($db,'SELECT RELEASE_LOCK(?)',[$lock]); }
                catch (Throwable $ignored) { /* non-persistent connection is closed */ }
            }
        }
    }
}
