<?php
declare(strict_types=1);
require_once __DIR__ . '/Uc107ConfirmationTokenV2.php';
require_once __DIR__ . '/PrismaPayUrls.php';
require_once __DIR__ . '/Uc106VerifiedCampusAccess.php';

/** WEB-only V2 issuer. The Moodle and secretary servers NEVER get keyEncriptar. */
final class Uc107ConfirmationRecovery
{
    public const SECRETARY_SQL = <<<'SQL'
SELECT i.ID, i.IDPAG, i.USUARI, i.`INSC CURS`, i.TIPUS_INSC
FROM inscripcions i
WHERE i.ID = ? AND i.`INSC CURS` IN ('0','1')
  AND NOT EXISTS (SELECT 1 FROM inscripcions other
                  WHERE other.IDPAG = i.IDPAG AND other.ID <> i.ID)
LIMIT 2 FOR UPDATE
SQL;

    private const AUDIT_SQL = <<<'SQL'
INSERT INTO uc107_confirmation_reissue_audit
(REQUEST_HASH, CHANNEL, ENROLLMENT_ID, ACTOR_ID, VERIFICATION_REF, TOKEN_SHA256, CREATED_AT)
VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(6))
SQL;

    /**
     * A Moodle username is not WEB.USUARI: the legacy column contains
     * document digits. Require a verified, individual enrollment binding.
     * @param array{origin:string,user_id:string,username:string} $principal
     */
    public static function forStudent(
        mysqli $db, array $principal, mixed $rawId, string $requestHash
    ): string {
        $id=self::positiveId($rawId);
        self::requestHash($requestHash);
        $origin=$principal['origin'] ?? null;
        $moodleId=$principal['user_id'] ?? null;
        if (!is_string($origin) || !is_string($moodleId)) {
            throw new RuntimeException('UC107_RECOVERY_NOT_AUTHORIZED',403);
        }
        $actor='P:'.hash('sha256',json_encode([$origin,$moodleId],JSON_THROW_ON_ERROR));
        return self::issue($db,'PORTAL',$id,$principal,
            $actor,'SELF_SERVICE',$requestHash);
    }

    public static function forSecretary(
        mysqli $db, mixed $rawId, string $actor, array $roles,
        string $reference, bool $verified, string $requestHash
    ): string {
        $id=self::positiveId($rawId);
        self::requestHash($requestHash);
        if (!$verified || !self::staffAuthorized($roles)
            || preg_match('/^[A-Za-z0-9._@-]{1,100}$/D',$actor)!==1
            || preg_match('/^[A-Za-z0-9._:-]{3,100}$/D',$reference)!==1) {
            throw new RuntimeException('UC107_RECOVERY_NOT_AUTHORIZED',403);
        }
        return self::issue($db,'SECRETARIA',$id,null,$actor,$reference,$requestHash);
    }

    public static function staffAuthorized(array $roles): bool
    {
        $raw=getenv('UC107_CONFIRMATION_RECOVERY_STAFF_ROLES');
        if (!is_string($raw) || $raw==='' || strlen($raw)>1024) return false;
        $allowed=[];
        foreach (explode(',',strtoupper($raw)) as $item) {
            $item=trim($item);
            if (preg_match('/^[A-Z0-9_-]{2,50}$/D',$item)!==1) return false;
            $allowed[]=$item;
        }
        foreach ($roles as $role) {
            if (is_string($role) && in_array(strtoupper(trim($role)),$allowed,true)) return true;
        }
        return false;
    }

    private static function issue(
        mysqli $db,string $channel,string $id,?array $principal,
        string $actor,string $reference,string $requestHash
    ): string {
        if (getenv('UC107_CONFIRMATION_RECOVERY_ENABLED')!=='1') {
            throw new RuntimeException('UC107_RECOVERY_UNAVAILABLE',503);
        }
        PrismaPayUrls::base();
        self::assertInnoDb($db,$principal!==null);
        $active=false;
        try {
            if (!$db->begin_transaction()) throw new RuntimeException('UC107_RECOVERY_DB_UNAVAILABLE',503);
            $active=true;
            if ($principal !== null) {
                // Same WEB transaction, both enrollment and verified binding
                // locked before any V2 issuance or durable audit insert.
                Uc106VerifiedCampusAccess::assertBoundEnrollment(
                    $db,$principal,$id,true
                );
            }
            $row=self::readOne($db,self::SECRETARY_SQL,'s',[$id]);
            $url=self::confirmationUrl($row,self::masterKey($db),$id);
            self::recordAudit($db,$requestHash,$channel,$id,$actor,$reference,
                (string)parse_url($url,PHP_URL_FRAGMENT));
            if (!$db->commit()) throw new RuntimeException('UC107_RECOVERY_COMMIT_UNCERTAIN',503);
            $active=false;
            return $url;
        } catch (Throwable $failure) {
            if ($active) { try {$db->rollback();}catch(Throwable $ignored){} }
            throw $failure;
        }
    }

    private static function positiveId(mixed $raw): string
    {
        if (!is_string($raw) || preg_match('/^[1-9][0-9]*$/D',$raw)!==1
            || filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false) {
            throw new RuntimeException('UC107_RECOVERY_NOT_AVAILABLE',409);
        }
        return $raw;
    }

    private static function requestHash(string $hash): void
    {
        if (preg_match('/^[a-f0-9]{64}$/D',$hash)!==1) {
            throw new RuntimeException('UC107_RECOVERY_NOT_AUTHORIZED',403);
        }
    }

    /**
     * A MyISAM campus binding would silently ignore FOR UPDATE. Never
     * issue a PORTAL bearer unless all participating tables are InnoDB.
     * SECRETARIA is independent from campus bindings.
     */
    private static function assertInnoDb(mysqli $db,bool $portal): void
    {
        $required=['inscripcions','uc107_confirmation_reissue_audit'];
        if ($portal) $required[]='uc106_campus_enrollment_binding';
        $quoted="'".implode("','",$required)."'"; // Fixed table names, never input.
        $stmt=$db->prepare(
            "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES " .
            "WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($quoted)"
        );
        if ($stmt===false) throw new RuntimeException('UC107_RECOVERY_AUDIT_UNAVAILABLE',503);
        try {
            if (!$stmt->execute() || !$stmt->store_result()
                || !$stmt->bind_result($name,$engine)) {
                throw new RuntimeException('UC107_RECOVERY_AUDIT_UNAVAILABLE',503);
            }
            $tables=[];
            while (($fetched=$stmt->fetch())===true) {
                if (!is_string($name) || !is_string($engine)) {
                    throw new RuntimeException('UC107_RECOVERY_AUDIT_UNAVAILABLE',503);
                }
                $tables[$name]=strtoupper($engine);
            }
            // mysqli_stmt::fetch() returns NULL at EOF but FALSE on a read
            // error. A failure after the last required metadata row must not
            // be mistaken for successful InnoDB preflight / safe FOR UPDATE.
            if ($fetched!==null) {
                throw new RuntimeException('UC107_RECOVERY_AUDIT_UNAVAILABLE',503);
            }
            foreach ($required as $table) {
                if (($tables[$table]??'')!=='INNODB') {
                    throw new RuntimeException('UC107_RECOVERY_AUDIT_UNAVAILABLE',503);
                }
            }
        } finally {$stmt->close();}
    }

    private static function readOne(mysqli $db,string $sql,string $types,array $args): array
    {
        $stmt=$db->prepare($sql);
        if ($stmt===false) throw new RuntimeException('UC107_RECOVERY_DB_UNAVAILABLE',503);
        try {
            if (!$stmt->bind_param($types,...$args) || !$stmt->execute()
                || !$stmt->store_result()) throw new RuntimeException('UC107_RECOVERY_DB_UNAVAILABLE',503);
            if ($stmt->num_rows!==1 || !$stmt->bind_result($id,$idpag,$owner,$status,$type)
                || $stmt->fetch()!==true) throw new RuntimeException('UC107_RECOVERY_NOT_AVAILABLE',409);
            return ['id'=>(string)$id,'idpag'=>(string)$idpag,'owner'=>(string)$owner,
                'status'=>(string)$status,'type'=>$type];
        } finally {$stmt->close();}
    }

    private static function masterKey(mysqli $db): string
    {
        $stmt=$db->prepare(
            "SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP " .
            "AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2"
        );
        if ($stmt===false) throw new RuntimeException('UC107_RECOVERY_KEY_UNAVAILABLE',503);
        try {
            $kind='keyEncriptar';
            if (!$stmt->bind_param('s',$kind)||!$stmt->execute()
                ||!$stmt->store_result()||$stmt->num_rows!==1
                ||!$stmt->bind_result($value)||$stmt->fetch()!==true
                ||!is_string($value)||$value===''||strlen($value)>4096) {
                throw new RuntimeException('UC107_RECOVERY_KEY_UNAVAILABLE',503);
            }
            return $value;
        } finally {$stmt->close();}
    }

    private static function confirmationUrl(array $row,string $key,string $id): string
    {
        self::positiveId($row['idpag']);
        if ($row['id']!==$id||!in_array($row['status'],['0','1'],true)) {
            throw new RuntimeException('UC107_RECOVERY_NOT_AVAILABLE',409);
        }
        if ($row['type']==='T') {
            $scope='TALLER';$path='/tallers/confirmacio/#';
        } elseif (in_array($row['type'],[null,'','I','R'],true)) {
            $scope='COURSE';$path='/confirmacio/#';
        } else {
            throw new RuntimeException('UC107_RECOVERY_NOT_AVAILABLE',409);
        }
        return PrismaPayUrls::url($path)
            .Uc107ConfirmationTokenV2::issue((int)$id,$key,$scope);
    }

    private static function recordAudit(
        mysqli $db,string $hash,string $channel,string $id,
        string $actor,string $reference,string $bearer
    ): void {
        if ($bearer===''||!str_starts_with($bearer,Uc107ConfirmationTokenV2::PREFIX)) {
            throw new RuntimeException('UC107_RECOVERY_INTEGRITY_REQUIRED',503);
        }
        $stmt=$db->prepare(self::AUDIT_SQL);
        if ($stmt===false) throw new RuntimeException('UC107_RECOVERY_AUDIT_UNAVAILABLE',503);
        try {
            $tokenHash=hash('sha256',$bearer);
            if (!$stmt->bind_param('ssssss',$hash,$channel,$id,$actor,$reference,$tokenHash)
                ||!$stmt->execute()||$stmt->affected_rows!==1) {
                throw new RuntimeException('UC107_RECOVERY_AUDIT_UNAVAILABLE',503);
            }
        } finally {$stmt->close();}
    }
}
