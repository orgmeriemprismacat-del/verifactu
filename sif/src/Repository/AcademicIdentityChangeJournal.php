<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * #2023 candidate. Internal only: no HTTP mutation or WEB writer calls it yet.
 * The durable barrier remains active until a future, independently verified
 * reconciliation step. A lost response must not automatically clear it.
 */
final class AcademicIdentityChangeJournal
{
    public static function enabled(): bool
    {
        return getenv('SIF_PAYMENT_ACADEMIC_CHANGE_JOURNAL_ENABLED') === '1';
    }

    private static function assertConfiguration(PDO $db): void
    {
        if ($db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
            || !self::enabled() || getenv('SIF_ENV') !== 'development'
            || getenv('SIF_PAYMENT_ACADEMIC_REVISION_ENABLED') !== '1'
            || $db->query('SELECT DATABASE()')->fetchColumn() !== 'sif_dev') {
            throw SifException::unavailable('Academic identity change journal unavailable');
        }
    }

    private static function secret(): string
    {
        $secret = (string) getenv('SIF_ACADEMIC_IDENTITY_AUDIT_HMAC_SECRET');
        if (strlen($secret) < 32) throw SifException::unavailable('Academic identity audit unavailable');
        return $secret;
    }

    private static function digest(string $domain, array $values): string
    {
        return hash_hmac('sha256', 'ACADEMIC_CHANGE|' . $domain . '|'
            . json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), self::secret());
    }

    /** Exact, ordered snapshot values; no normalization of old bytes. */
    public static function fingerprint(string $dni, ?string $email, ?string $type, ?string $country): string
    {
        return self::digest('SNAPSHOT', [$dni, $email, $type, $country]);
    }

    public static function revision(string $value): int
    {
        if (preg_match('/^[1-9][0-9]{0,18}$/D', $value) !== 1
            || (string)(int)$value !== $value || (int)$value >= PHP_INT_MAX) {
            throw SifException::conflict('Invalid academic identity revision');
        }
        return (int)$value;
    }

    private static function uuid(string $value): void
    {
        if (preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $value) !== 1) {
            throw SifException::validation('Invalid academic identity operation reference');
        }
    }

    /** Order is fixed: course checkout first, OTP second; no nested acquisition. */
    public static function lockNames(int $id): array
    {
        if ($id <= 0) throw SifException::validation('Invalid academic identity scope');
        return ['sif:uc014:course:' . $id, 'prisma:payment-otp:CURS:' . $id];
    }

    private static function assertLocks(PDO $db, int $id): void
    {
        foreach (self::lockNames($id) as $name) {
            $stmt = $db->prepare('SELECT IS_USED_LOCK(?) = CONNECTION_ID()');
            $stmt->execute([$name]);
            if ((int)$stmt->fetchColumn() !== 1) {
                throw SifException::conflict('Academic identity operation lock required');
            }
        }
    }

    /** Called under the canonical checkout lock or from OTP contact resolution. */
    public static function assertNotBlocked(PDO $db, int $id, int $idpag): void
    {
        if (!self::enabled()) return;
        self::assertConfiguration($db);
        if ($id <= 0 || $idpag <= 0) throw SifException::validation('Invalid academic identity scope');
        try {
            // Search by BOTH independent active keys; an inconsistent binding
            // also blocks rather than authorizing access to a different order.
            $stmt = $db->prepare('SELECT 1 FROM academic_identity_change
                WHERE ACTIVE_ID_INSC=? OR ACTIVE_IDPAG=? LIMIT 1');
            $stmt->execute([$id,$idpag]);
            $blocked = $stmt->fetchColumn();
            if ($blocked === false && !in_array($stmt->errorCode(), ['00000','02000'], true)) {
                throw SifException::unavailable('Academic identity barrier unavailable');
            }
        } catch (\PDOException $error) {
            throw SifException::unavailable('Academic identity barrier unavailable');
        }
        if ($blocked !== false) throw SifException::conflict('Academic identity change awaiting reconciliation');
    }

    private static function event(PDO $db, string $uuid, string $event, ?int $revision): void
    {
        $stmt = $db->prepare('INSERT INTO academic_identity_change_event
            (UUID_CHANGE,EVENT_CODE,OBSERVED_REVISION) VALUES (?,?,?)');
        $stmt->execute([$uuid,$event,$revision]);
    }

    /**
     * Durable intent before ANY WEB write. Trusted caller must derive the
     * exact scope, validated actor, before/after fingerprints and revision
     * from the authoritative WEB snapshot and revalidate all relationships.
     * This repository is NOT that coordinator. No raw DNI/email/reason stored.
     */
    public static function prepare(PDO $db, string $uuid, int $id, int $idpag,
        string $actor, string $scope, string $reason, string $expectedRevision,
        string $before, string $after): string
    {
        self::assertConfiguration($db);
        self::uuid($uuid);
        self::assertLocks($db,$id);
        $revision = self::revision($expectedRevision);
        if ($db->inTransaction() || $idpag <= 0 || !in_array($scope,['general','enrollment'],true)
            || trim($actor)==='' || strlen($actor)>120 || preg_match('/[\x00-\x1f\x7f]/',$actor)===1
            || trim($reason)==='' || strlen($reason)>1020 || preg_match('//u',$reason)!==1
            || preg_match_all('/./us',$reason)>255 || preg_match('/[\x00-\x1f\x7f]/',$reason)===1
            || preg_match('/^[a-f0-9]{64}$/D',$before)!==1 || preg_match('/^[a-f0-9]{64}$/D',$after)!==1
            || hash_equals($before,$after)) {
            throw SifException::validation('Invalid academic identity operation');
        }
        $reasonHash = self::digest('REASON',[$reason]);
        $requestHash = self::digest('REQUEST',[$uuid,$id,$idpag,$actor,$scope,$reasonHash,$expectedRevision,$before,$after]);
        $db->beginTransaction();
        try {
            $read = $db->prepare('SELECT REQUEST_HMAC,STATUS FROM academic_identity_change
                WHERE UUID_CHANGE=? FOR UPDATE');
            $read->execute([$uuid]);
            $existing=$read->fetch(PDO::FETCH_ASSOC);
            if ($existing!==false) {
                if (!hash_equals((string)$existing['REQUEST_HMAC'],$requestHash)) {
                    throw SifException::conflict('Academic identity operation reference already used');
                }
                $db->commit();
                return (string)$existing['STATUS'];
            }
            // Conservative initial candidate: refuse ANY bank intent history
            // in this order/source, not just an unresolved status. This is
            // NOT proof about other channels, legacy payments or callbacks.
            $bank=$db->prepare("SELECT 1 FROM redsys_payment_intent WHERE IDPAG=?
                OR (SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=?) LIMIT 1");
            $bank->execute([$idpag,(string)$id]);
            if ($bank->fetchColumn()!==false) {
                throw SifException::conflict('Bank intent history requires identity reconciliation');
            }
            self::assertNotBlocked($db,$id,$idpag);
            $insert=$db->prepare("INSERT INTO academic_identity_change
                (UUID_CHANGE,ID_INSC,IDPAG,ACTOR_ID,REQUEST_SCOPE,REASON_HMAC,EXPECTED_REVISION,
                 BEFORE_HMAC,AFTER_HMAC,REQUEST_HMAC,STATUS)
                VALUES (?,?,?,?,?,?,?,?,?,?,'PREPARED')");
            $insert->execute([$uuid,$id,$idpag,$actor,$scope,$reasonHash,$revision,$before,$after,$requestHash]);
            self::event($db,$uuid,'PREPARED',null);
            // Invalidate only pending OTP challenges, preserve verified
            // history and payer authorization. Durable barrier blocks grants.
            $invalidate=$db->prepare("UPDATE payment_access_challenge SET STATUS='INVALIDATED',INVALIDATED_AT=UTC_TIMESTAMP(6)
                WHERE SOURCE_TYPE='CURS' AND ID_INSC=? AND IDPAG=? AND STATUS IN ('PREPARING','SENDING','SENT')");
            $invalidate->execute([$id,$idpag]);
            $db->commit();
            return 'PREPARED';
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }

    /** Require the exact persisted preparation before an internal WEB CAS. */
    public static function assertPrepared(PDO $db, string $uuid, int $id, int $idpag,
        string $scope, string $revision, string $before, string $after): void
    {
        self::assertConfiguration($db);
        self::uuid($uuid);
        self::assertLocks($db,$id);
        self::revision($revision);
        if ($db->inTransaction()) throw SifException::conflict('Independent journal boundary required');
        $stmt=$db->prepare("SELECT REQUEST_SCOPE,EXPECTED_REVISION,BEFORE_HMAC,AFTER_HMAC,STATUS
            FROM academic_identity_change WHERE UUID_CHANGE=? AND ID_INSC=? AND IDPAG=?");
        $stmt->execute([$uuid,$id,$idpag]);
        $row=$stmt->fetch(PDO::FETCH_ASSOC);
        if ($row===false || $row['STATUS']!=='PREPARED' || $row['REQUEST_SCOPE']!==$scope
            || (string)$row['EXPECTED_REVISION']!==$revision
            || !hash_equals((string)$row['BEFORE_HMAC'],$before)
            || !hash_equals((string)$row['AFTER_HMAC'],$after)) {
            throw SifException::conflict('Academic identity preparation does not match');
        }
    }

    /**
     * Compare a trusted WEB readback, not a browser success claim.
     * PREPARED + exact new fingerprint + expected revision+1 -> WEB_APPLIED.
     * Any other observation is UNCERTAIN. Never releases the active barrier.
     */
    public static function classifyObservation(int $expected, string $after, ?string $observed, ?string $fingerprint): string
    {
        if ($expected <= 0 || $expected >= PHP_INT_MAX || $observed === null || $fingerprint === null) return 'UNCERTAIN';
        return $observed === (string)($expected+1) && hash_equals($after,$fingerprint)
            ? 'WEB_APPLIED' : 'UNCERTAIN';
    }

    public static function observe(PDO $db, PDO $web, string $uuid, int $id): string
    {
        self::assertConfiguration($db);
        self::uuid($uuid);
        self::assertLocks($db,$id);
        if ($db->inTransaction() || $web->inTransaction()
            || $web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev') {
            throw SifException::unavailable('Academic identity readback unavailable');
        }
        $db->beginTransaction();
        try {
            $read=$db->prepare('SELECT IDPAG,STATUS,EXPECTED_REVISION,AFTER_HMAC,OBSERVED_REVISION
                FROM academic_identity_change WHERE UUID_CHANGE=? AND ID_INSC=? FOR UPDATE');
            $read->execute([$uuid,$id]);
            $operation=$read->fetch(PDO::FETCH_ASSOC);
            if ($operation===false || !in_array($operation['STATUS'],['PREPARED','WEB_APPLIED','UNCERTAIN'],true)) {
                throw SifException::conflict('Academic identity operation not active');
            }
            $revision=null;
            $hash=null;
            try {
                $snapshot=$web->prepare('SELECT DNI,CORREU,TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT,ACADEMIC_IDENTITY_REVISION
                    FROM inscripcions WHERE ID=? AND IDPAG=? LIMIT 2');
                $snapshot->execute([$id,$operation['IDPAG']]);
                $rows=$snapshot->fetchAll(PDO::FETCH_ASSOC);
                if (count($rows)===1 && is_string($rows[0]['DNI'])) {
                    $row=$rows[0];
                    $revision=(string)$row['ACADEMIC_IDENTITY_REVISION'];
                    self::revision($revision);
                    $hash=self::fingerprint($row['DNI'],$row['CORREU'],$row['TIPUS_DOCUMENT'],$row['PAIS_EMISSOR_DOCUMENT']);
                }
            } catch (\Throwable $error) {
                // No details or PII to logs. Durable uncertainty is safer
                // than inferring no write from a lost readback.
                $revision=null; $hash=null;
            }
            $status=self::classifyObservation(self::revision((string)$operation['EXPECTED_REVISION']),
                (string)$operation['AFTER_HMAC'],$revision,$hash);
            if ($status===$operation['STATUS'] && (string)$operation['OBSERVED_REVISION']===(string)$revision) {
                $db->commit();
                return $status;
            }
            $update=$db->prepare('UPDATE academic_identity_change
                SET STATUS=?,OBSERVED_REVISION=?,UPDATED_AT=UTC_TIMESTAMP(6) WHERE UUID_CHANGE=? AND ID_INSC=?');
            $update->execute([$status,$revision,$uuid,$id]);
            self::event($db,$uuid,$status,$revision===null?null:(int)$revision);
            $db->commit();
            return $status;
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
    }
}
