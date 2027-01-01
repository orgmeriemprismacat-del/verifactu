<?php
declare(strict_types=1);
require_once __DIR__.'/InvoiceReadDatabaseConnection.php';
require_once __DIR__.'/IntranetStudentAdminEnvironment.php';

/** One existing INTRA profile; no additional secrets or account are required.
 * Configuration checks return fixed setting identifiers, never values. */
final class IntranetStudentAuditConfiguration
{
    public const PROFILE='SIF_LEGACY_INTRANET_DB';
    private const REQUIRED_KEYS=[
        'SIF_LEGACY_INTRANET_DB_DSN','SIF_LEGACY_INTRANET_DB_USER','SIF_LEGACY_INTRANET_DB_PASSWORD',
    ];

    public static function missingProfileKeys(callable $read): array
    {
        $missing=[];
        foreach (self::REQUIRED_KEYS as $key) {
            $value=(string)$read($key);
            if (trim($value)==='') $missing[]=$key;
        }
        return $missing;
    }

    public static function allowlistedKeys(array $keys): array
    {
        return array_values(array_intersect(self::REQUIRED_KEYS,array_filter($keys,'is_string')));
    }
}

final class IntranetStudentAuditJournalUnavailable extends RuntimeException
{
    private const STAGES=['ENVIRONMENT','CONFIG_MISSING','CONNECTION','SESSION','TABLE_ENGINE','SCHEMA_SELECT','SCHEMA_INSERT','SCHEMA_UPDATE'];
    public readonly string $stage;
    public readonly array $missingSettings;
    public function __construct(string $stage,?Throwable $previous=null,array $missingSettings=[])
    {
        $this->stage=in_array($stage,self::STAGES,true)?$stage:'CONNECTION';
        $this->missingSettings=$this->stage==='CONFIG_MISSING'
            ?IntranetStudentAuditConfiguration::allowlistedKeys($missingSettings):[];
        parent::__construct('Auditoria no disponible',503,$previous);
    }
}

/** One durable INTRA journal. WEB is never the audit owner.
 * Reuse the existing INTRA credentials, not the WEB session: autocommit and
 * the lock live on a new nonpersistent connection. SQL remains journal-only. */
final class IntranetStudentAuditJournal extends InvoiceReadDatabaseConnection
{
    private string $readinessStage='CONNECTION';
    private const INSERT_SQL="INSERT INTO intra_student_edit_audit (audit_kind,request_key,actor,enrollment_id,scope,fields_json,nonce_hex,encrypted_change,change_digest,outcome) VALUES (?,?,?,?,?,?,?,?,?,'UNKNOWN')";
    private const FINISH_SQL="UPDATE intra_student_edit_audit SET outcome=?,finished_at=CURRENT_TIMESTAMP WHERE audit_kind=? AND request_key=? AND outcome='UNKNOWN'";

    protected function configurationPrefix(): string {return IntranetStudentAuditConfiguration::PROFILE;}
    protected function developmentDatabase(): string {return 'intra_dev';}
    protected function testDatabase(): string {return 'sif_test_uc001_identity_intra';}

    public function connectarBD(): void
    {
        if (!IntranetStudentAdminEnvironment::journalAllowed()) throw new IntranetStudentAuditJournalUnavailable('ENVIRONMENT');
        // Validate both prepared profiles before opening any promoted connection.
        IntranetStudentAdminEnvironment::journalSchema();
        parent::connectarBD();
    }

    public static function open(): self
    {
        IntranetRuntimeEnvironment::load();
        if (!IntranetStudentAdminEnvironment::journalAllowed()) throw new IntranetStudentAuditJournalUnavailable('ENVIRONMENT');
        $missing=IntranetStudentAuditConfiguration::missingProfileKeys('getenv');
        if ($missing!==[]) {
            error_log('INTRA_STUDENT_AUDIT_READY stage=CONFIG_MISSING missing_settings='.implode(',',$missing));
            throw new IntranetStudentAuditJournalUnavailable('CONFIG_MISSING',null,$missing);
        }
        $db=new self();
        try {$db->connectarBD();return $db;}
        catch(Throwable $e){
            error_log('INTRA_STUDENT_AUDIT_READY stage='.$db->readinessStage.' class='.get_class($e)
                .($e instanceof mysqli_sql_exception?' mysql_errno='.(int)$e->getCode().' sqlstate='.$e->getSqlState():''));
            $db->desconectarBD();throw new IntranetStudentAuditJournalUnavailable($db->readinessStage,$e);
        }
    }

    protected function initializeReadConnection(mysqli $conn,string $database): void
    {
        $this->readinessStage='SESSION';
        $expected=IntranetStudentAdminEnvironment::journalSchema();
        if ($database!==$expected || !$conn->autocommit(true)
            || $conn->query('SET SESSION TRANSACTION READ WRITE')!==true)
            throw new RuntimeException('Auditoria no disponible',503);
        $r=$conn->query('SELECT DATABASE(),@@SESSION.autocommit');
        try {
            $row=$r?$r->fetch_row():null;
            if (!is_array($row) || ($row[0]??null)!==$expected || !in_array($row[1]??null,[1,'1'],true))
                throw new RuntimeException('Auditoria fora d’entorn',503);
        }
        finally {if ($r) $r->free();}
        // A separate writer session must really be READ WRITE on this
        // connection (MariaDB uses tx_read_only).
        try {$r=$conn->query('SELECT @@SESSION.transaction_read_only,CURRENT_USER()');}
        catch(Throwable $e){
            if ((int)$e->getCode()!==1193) throw $e;
            $r=$conn->query('SELECT @@SESSION.tx_read_only,CURRENT_USER()');
        }
        try {
            $row=$r?$r->fetch_row():null;
            $principal=(string)($row[1]??'');$at=strrpos($principal,'@');
            if (!is_array($row)||!in_array($row[0]??null,[0,'0'],true)||$at===false
                ||substr($principal,0,$at)!==(string)getenv('SIF_LEGACY_INTRANET_DB_USER'))
                throw new RuntimeException('Auditoria fora d’entorn',503);
        } finally {if ($r) $r->free();}
        $this->readinessStage='TABLE_ENGINE';
        $r=$conn->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='intra_student_edit_audit'");
        try {if (!$r || $r->num_rows!==1 || $r->fetch_row()!==['InnoDB']) throw new RuntimeException('Auditoria no disponible',503);}
        finally {if ($r) $r->free();}
        // Verify the exact consolidated schema before even offering the editor.
        $this->readinessStage='SCHEMA_SELECT';
        $stmt=$conn->prepare('SELECT audit_kind,request_key,actor,enrollment_id,scope,fields_json,nonce_hex,encrypted_change,change_digest,outcome,created_at,finished_at FROM intra_student_edit_audit LIMIT 0');
        if (!$stmt) throw new RuntimeException('Auditoria no disponible',503);
        $stmt->close();
        // No journal writes at editor-open time. Validate the very same
        // prepared statements used for the durable intent and its completion.
        foreach (['SCHEMA_INSERT'=>self::INSERT_SQL,'SCHEMA_UPDATE'=>self::FINISH_SQL] as $stage=>$sql) {
            $this->readinessStage=$stage;
            $stmt=$conn->prepare($sql);
            if (!$stmt) throw new RuntimeException('Auditoria no disponible',503);
            $stmt->close();
        }
        $this->readinessStage='READY';
    }

    private function run(string $sql,string $types,array $params): mysqli_stmt
    {
        $s=$this->connexio->prepare($sql);
        if (!$s) throw new RuntimeException('Auditoria no disponible',503);
        try {if (!$s->bind_param($types,...$params) || !$s->execute()) throw new RuntimeException('Auditoria no disponible',503);return $s;}
        catch(Throwable $e){$s->close();throw $e;}
    }

    /** Serialize all our journaled writers per selected enrollment on the INTRA
     * session. Close releases the lock, even on a failed WEB write. UNKNOWN is
     * durable across sessions and blocks a new write until reviewed. */
    public function lock(int $id): void
    {
        if ($id<1) throw new InvalidArgumentException('Matrícula invàlida');
        $s=$this->run('SELECT GET_LOCK(?,3)','s',['intra_student_edit:'.$id]);
        try {if (!$s->bind_result($locked)||$s->fetch()!==true||(int)$locked!==1) throw new RuntimeException('Edició en curs',409);}
        finally {$s->close();}
        $this->assertNoPending($id);
    }

    // Advisory snapshot check. The save still repeats it under GET_LOCK.
    public function assertNoPending(int $id): void
    {
        if ($id<1) throw new InvalidArgumentException('Matrícula invàlida');
        $s=$this->run("SELECT request_key FROM intra_student_edit_audit WHERE enrollment_id=? AND outcome='UNKNOWN' LIMIT 1",'i',[$id]);
        try {if (!$s->store_result()) throw new RuntimeException('Auditoria no disponible',503);
            if ($s->num_rows!==0) throw new RuntimeException('Hi ha una edició anterior sense confirmar. Cal revisar l’auditoria abans de continuar.',409);}
        finally {$s->close();}
    }

    public static function validKind(string $kind,string $scope): bool
    {
        return match($kind) {'GENERAL_V1'=>$scope==='general','MODAL_V1'=>$scope==='enrollment','PAYMENT_NOTE_V1'=>$scope==='payment',default=>false};
    }

    public function insert(string $kind,string $request,string $actor,int $id,string $scope,string $fields,?string $nonce,?string $cipher,?string $digest): void
    {
        if (!self::validKind($kind,$scope) || !preg_match('/^[a-f0-9]{32}$/D',$request) || trim($actor)==='' || strlen($actor)>255 || $id<1)
            throw new RuntimeException('Auditoria no disponible',503);
        $lease=$this->run('SELECT IS_USED_LOCK(?)','s',['intra_student_edit:'.$id]);
        try {
            if (!$lease->bind_result($owner)||$lease->fetch()!==true
                ||(int)$owner!==(int)$this->connexio->thread_id)
                throw new RuntimeException('Auditoria sense lock verificat',503);
        } finally {$lease->close();}
        if ($kind==='PAYMENT_NOTE_V1') {
            if ($nonce!==null || $cipher!==null || !is_string($digest) || !preg_match('/^[a-f0-9]{64}$/D',$digest)) throw new RuntimeException('Auditoria no disponible',503);
        } elseif ($digest!==null || !is_string($nonce) || !preg_match('/^[a-f0-9]{48}$/D',$nonce) || !is_string($cipher) || base64_decode($cipher,true)===false) {
            throw new RuntimeException('Auditoria no disponible',503);
        }
        $s=$this->run(self::INSERT_SQL,
            'sssisssss',[$kind,$request,$actor,$id,$scope,$fields,$nonce,$cipher,$digest]);
        try {if ($s->affected_rows!==1) throw new RuntimeException('Auditoria no disponible',503);}
        finally {$s->close();}
    }

    public function finish(string $kind,string $request,string $outcome): void
    {
        if (!in_array($kind,['GENERAL_V1','MODAL_V1','PAYMENT_NOTE_V1'],true)||!in_array($outcome,['APPLIED','CONFLICT'],true))
            throw new LogicException('Resultat d’auditoria invàlid');
        $s=$this->run(self::FINISH_SQL,
            'sss',[$outcome,$kind,$request]);
        try {if ($s->affected_rows!==1) throw new RuntimeException('Resultat d’auditoria no verificat',503);}
        finally {$s->close();}
    }

    public function readModal(string $request): array
    {
        if (PHP_SAPI!=='cli') throw new RuntimeException('Operació no admesa',403);
        $s=$this->run("SELECT actor,enrollment_id,fields_json,nonce_hex,encrypted_change,outcome FROM intra_student_edit_audit WHERE audit_kind='MODAL_V1' AND request_key=? LIMIT 2",'s',[$request]);
        try {
            if (!$s->store_result()||$s->num_rows!==1||!$s->bind_result($actor,$id,$fields,$nonce,$cipher,$outcome)||$s->fetch()!==true)
                throw new RuntimeException('Auditoria no disponible',503);
            return [$actor,(int)$id,$fields,$nonce,$cipher,$outcome];
        } finally {$s->close();}
    }
}
