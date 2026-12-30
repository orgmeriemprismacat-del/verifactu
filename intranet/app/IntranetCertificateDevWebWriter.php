<?php
declare(strict_types=1);

require_once __DIR__.'/IntranetMysqliConnection.php';
require_once __DIR__.'/TransitionalDedicatedWebWriter.php';

/**
 * DEC-INTRA-CERTIFICATE-WEB-REUSE-2026-12-30-01.
 * DEV-only logical CERTIFICATE owner on the existing canonical WEB account.
 * Physical grants may be broader. Do not expose its mysqli connection or a
 * generic SQL method: allow exactly the service's read and native CAS DML.
 */
final class IntranetCertificateDevWebWriter
{
    private array $settings;
    private ?mysqli $db = null;
    private ?int $thread = null;
    private ?string $anchor = null;
    private bool $projectionLocked = false;
    private array $statements = [];
    private const SESSION = 'SELECT DATABASE(),@@autocommit,@@session.transaction_read_only,@@session.sql_mode,CURRENT_USER()';

    public function __construct()
    {
        $this->settings = TransitionalDedicatedWebWriter::certificateDevSettings();
    }

    private static function deny(): never
    {
        throw new RuntimeException('CERTIFICATE_DEV_WEB_SCOPE',503);
    }

    public function connectarBD(): void
    {
        if ($this->settings !== TransitionalDedicatedWebWriter::certificateDevSettings()) {
            throw new RuntimeException('Dedicated WEB configuration changed',503);
        }
        $this->desconectarBD();
        $s=$this->settings;
        $db=IntranetMysqliConnection::open($s['host'],$s['user'],$s['password'],$s['name'],$s['port'],'utf8mb4');
        try {
            // Hosted MySQL/MariaDB may expose the old tx_read_only spelling.
            $sql=self::SESSION;
            try { $row=self::sessionRow($db,$sql); }
            catch (Throwable $e) {
                if ((int)$e->getCode() !== 1193) throw $e;
                $sql=str_replace('transaction_read_only','tx_read_only',self::SESSION);
                $row=self::sessionRow($db,$sql);
            }
            self::assertSession($row,$s['user']);
            // Preserve all existing modes; harden this private session only
            // if the hosting default is not strict. Never set GLOBAL or
            // convert a read-only session to a writer.
            if (!self::strict($row)) {
                if ($db->query("SET SESSION sql_mode=CONCAT_WS(',',NULLIF(@@SESSION.sql_mode,''),'STRICT_TRANS_TABLES')")!==true) self::deny();
                $row=self::sessionRow($db,$sql);
                self::assertSession($row,$s['user']);
                if (!self::strict($row)) self::deny();
            }

            require_once __DIR__.'/IntranetAcademicCertificateService.php';
            $this->anchor=IntranetAcademicIdentityProjection::readable()
                ? IntranetAcademicIdentityProjection::sourceAnchorSql($db) : null;
            $this->statements=[
                'SELECT 1',
                IntranetAcademicCertificateService::journalEnrollmentSql(),
                IntranetAcademicCertificateService::journalUpdateSql('INSCRIT',$this->anchor),
                IntranetAcademicCertificateService::journalUpdateSql('DIGITAL',$this->anchor),
            ];
            // Prove the actual account can read and execute both exact CAS
            // variants. EXPLAIN cannot change MyISAM or issue a certificate.
            foreach (array_slice($this->statements,1) as $sql) {
                $plan=$db->execute_query('EXPLAIN '.$sql,array_fill(0,substr_count($sql,'?'),'0'));
                if (!$plan instanceof mysqli_result) self::deny();
                try { if (!is_array($plan->fetch_row())) self::deny(); }
                finally { $plan->free(); }
            }
            $this->db=$db;
            $this->thread=(int)$db->thread_id;
        } catch (Throwable $e) {
            $db->close();
            $this->anchor=null;
            $this->statements=[];
            throw $e;
        }
    }

    private static function sessionRow(mysqli $db,string $sql): array
    {
        $r=$db->query($sql);
        if (!$r instanceof mysqli_result) throw new RuntimeException('CERTIFICATE_DEV_WEB_SCOPE',(int)$db->errno);
        try { return $r->fetch_row()??[]; } finally { $r->free(); }
    }

    private static function assertSession(array $row,string $user): void
    {
        $principal=(string)($row[4]??'');
        $at=strrpos($principal,'@');
        if (getenv('SIF_ENV')!=='development'||($row[0]??null)!=='web_dev'
            ||(string)($row[1]??'')!=='1'||(string)($row[2]??'')!=='0'
            ||$at===false||substr($principal,0,$at)!==$user) self::deny();
    }

    private static function strict(array $row): bool
    {
        return (bool)array_intersect(['STRICT_ALL_TABLES','STRICT_TRANS_TABLES'],explode(',',(string)($row[3]??'')));
    }

    private function session(): mysqli
    {
        if (!$this->db instanceof mysqli || $this->thread!==(int)$this->db->thread_id
            ||getenv('SIF_ENV')!=='development'
            ||IntranetAcademicIdentityProjection::readable()!==($this->anchor!==null)) self::deny();
        return $this->db;
    }

    private function prepare(string $sql): mysqli_stmt
    {
        $db=$this->session();
        if (!in_array($sql,$this->statements,true)
            ||(str_starts_with($sql,'UPDATE ')&&$this->anchor!==null&&!$this->projectionLocked)) self::deny();
        $statement=$db->prepare($sql);
        if (!$statement instanceof mysqli_stmt) self::deny();
        return $statement;
    }

    /** Readiness can exercise only this fixed read, not arbitrary SQL. */
    public function probe(): void
    {
        $stmt=$this->prepare('SELECT 1');
        try { if (!$stmt->execute()) self::deny(); }
        finally { $stmt->close(); }
    }

    /** Return data, never a statement that a caller could re-prepare. */
    public function readEnrollment(int $id,string $dni): array
    {
        $stmt=$this->prepare(IntranetAcademicCertificateService::journalEnrollmentSql());
        try {
            if (!$stmt->bind_param('is',$id,$dni)||!$stmt->execute()) self::deny();
            $result=$stmt->get_result();
            if (!$result instanceof mysqli_result) self::deny();
            try { return $result->fetch_all(MYSQLI_NUM); }
            finally { $result->free(); }
        } finally { $stmt->close(); }
    }

    /** Only the original parameterized CAS is available to the caller. */
    public function appendJournal(string $type,string $after,int $id,string $dni,?string $original,
        string $snapshot,?int $revision,?string $anchor): int
    {
        $this->session();
        if (($revision!==null)!==($this->anchor!==null)
            ||($revision!==null&&($anchor===null||!$this->projectionLocked))
            ||($revision===null&&$anchor!==null)) self::deny();
        $stmt=$this->prepare(IntranetAcademicCertificateService::journalUpdateSql($type,$this->anchor));
        try {
            $bound=$revision!==null
                ?$stmt->bind_param('sisssis',$after,$id,$dni,$original,$snapshot,$revision,$anchor)
                :$stmt->bind_param('sisss',$after,$id,$dni,$original,$snapshot);
            if (!$bound||!$stmt->execute()) self::deny();
            return $stmt->affected_rows;
        } finally { $stmt->close(); }
    }

    public function acquireProjectionLock(): void
    {
        $db=$this->session();
        if ($this->anchor===null || $this->projectionLocked) self::deny();
        $r=$db->query("SELECT GET_LOCK('prisma:academic-identity-projection',3) AS acquired");
        if (!$r instanceof mysqli_result) self::deny();
        try { $value=$r->fetch_assoc(); } finally { $r->free(); }
        if ((int)($value['acquired']??0)!==1) throw new RuntimeException('Hi ha una correcció acadèmica en curs',409);
        $this->projectionLocked=true;
    }

    public function projectionAnchor(): string
    {
        $this->session();
        if ($this->anchor===null||!$this->projectionLocked) self::deny();
        return $this->anchor;
    }

    public function desconectarBD(): void
    {
        $db=$this->db;
        $this->db=null;
        if ($db instanceof mysqli) $db->close(); // releases the connection's named lock
        $this->thread=null;
        $this->anchor=null;
        $this->projectionLocked=false;
        $this->statements=[];
    }
}
