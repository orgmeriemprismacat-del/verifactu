<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use RuntimeException;

/**
 * PAY-only generation journal in the existing append-only access audit.
 * A journal event is a capability generation, never a financial operation.
 * Initial gp3/p1/g1 links represent generation 0. No new table or manager mutation.
 */
final class GroupedPaymentInvitationPolicy
{
    private const ROTATED = 'PAY_INVITATION_ROTATED';
    private const REVOKED = 'PAY_INVITATION_REVOKED';
    private const ROTATED_PREFIX = self::ROTATED . ':';
    private const PERMANENT = self::ROTATED_PREFIX . 'PERMANENT';
    private const MAX_TTL = 30 * 86400;

    public static function lockName(string $source, int $idpag): string
    {
        if (!in_array($source, ['PACK','GRUP'], true) || $idpag < 1)
            throw new RuntimeException('GROUPED_INVITATION_SCOPE_INVALID', 403);
        return 'prisma:payment-otp:' . $source . ':' . $idpag;
    }

    private static function query(PDO $db, string $sql, array $args): \PDOStatement
    {
        $q = $db->prepare($sql);
        if (!$q || !$q->execute($args)) throw new RuntimeException('GROUPED_INVITATION_JOURNAL_UNAVAILABLE', 503);
        return $q;
    }

    public static function withLock(PDO $db, string $source, int $idpag, callable $fn): mixed
    {
        $name = self::lockName($source, $idpag);
        $q = self::query($db, 'SELECT GET_LOCK(?,3)', [$name]);
        $owned = (int)$q->fetchColumn() === 1;
        $q->closeCursor();
        if (!$owned) throw new RuntimeException('GROUPED_INVITATION_BUSY', 409);
        try { return $fn(); }
        finally {
            try { self::query($db, 'SELECT RELEASE_LOCK(?)', [$name])->closeCursor(); }
            catch (\Throwable) { error_log('Grouped invitation lock cleanup unavailable'); }
        }
    }

    public static function current(PDO $db, string $source, int $idpag): ?array
    {
        self::lockName($source, $idpag);
        $q = self::query($db, "SELECT ID, EVENT_CODE, ID_INSC, UUID_AUTHORIZATION, RECIPIENT_SHA256,
                  UNIX_TIMESTAMP(CREATED_AT) AS issued_epoch
             FROM payment_access_audit
             WHERE SOURCE_TYPE=? AND IDPAG=? AND (EVENT_CODE IN (?,?) OR LEFT(EVENT_CODE,?)=?)
             ORDER BY ID DESC LIMIT 1", [$source,$idpag,self::ROTATED,self::REVOKED,strlen(self::ROTATED_PREFIX),self::ROTATED_PREFIX]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        $q->closeCursor();
        return is_array($row) ? $row : null;
    }

    public static function version(?array $event): int
    {
        if ($event === null) return 0;
        $raw = (string)($event['ID'] ?? '');
        if ((int)$raw <= 0 || (string)(int)$raw !== $raw)
            throw new RuntimeException('GROUPED_INVITATION_JOURNAL_INVALID', 503);
        return (int)$raw;
    }

    /** Old generation zero cannot inherit an explicit new payer authorization. */
    public static function assertGeneration(?array $event, int $version, array $contact): void
    {
        if ($version < 0 || self::version($event) !== $version)
            throw new RuntimeException('GROUPED_INVITATION_SUPERSEDED', 403);
        if ($event === null) {
            if (($contact['uuid'] ?? null) !== '')
                throw new RuntimeException('GROUPED_INVITATION_REISSUE_REQUIRED', 403);
            return;
        }
        if (!self::isRotation($event)
            || (int)($event['ID_INSC'] ?? 0) !== ($contact['id_insc'] ?? null)
            || (string)($event['UUID_AUTHORIZATION'] ?? '') !== ($contact['uuid'] ?? null)
            || !is_string($event['RECIPIENT_SHA256'] ?? null)
            || !is_string($contact['email_hash'] ?? null)
            || !hash_equals($event['RECIPIENT_SHA256'], $contact['email_hash'])) {
            throw new RuntimeException('GROUPED_INVITATION_REVOKED', 403);
        }
    }

    private static function isRotation(array $event): bool
    {
        $code=$event['EVENT_CODE']??null;
        return is_string($code) && ($code===self::ROTATED || str_starts_with($code,self::ROTATED_PREFIX));
    }

    /** Freeze expiry when issuing, never reinterpret an old generation using a new TTL. */
    public static function rotationCode(int $issued, int $expiry): string
    {
        if ($issued<1 || $expiry-$issued<300 || $expiry-$issued>self::MAX_TTL)
            throw new RuntimeException('GROUPED_INVITATION_EXPIRY_INVALID',503);
        return self::ROTATED_PREFIX.$expiry;
    }

    public static function expiry(array $event): ?int
    {
        // Bare candidate journal entries have no frozen expiration: require reissue.
        $code=$event['EVENT_CODE']??null;
        if ($code===self::ROTATED || $code===self::PERMANENT) return null;
        if (!is_string($code) || !preg_match('/^PAY_INVITATION_ROTATED:([1-9][0-9]{0,17})$/D',$code,$m))
            throw new RuntimeException('GROUPED_INVITATION_JOURNAL_INVALID',503);
        $issued=(int)($event['issued_epoch']??0);
        $expiry=(int)$m[1];
        if ((string)$expiry!==$m[1] || $issued>time()+120 || self::rotationCode($issued,$expiry)!==$code)
            throw new RuntimeException('GROUPED_INVITATION_JOURNAL_INVALID',503);
        return $expiry;
    }

    public static function assertNotExpired(?array $event): void
    {
        if ($event===null || ($event['EVENT_CODE']??null)===self::PERMANENT) return;
        $expiry=self::expiry($event);
        if ($expiry===null || $expiry<=time()) throw new RuntimeException('GROUPED_INVITATION_EXPIRED',403);
    }

    /**
     * Read-only invitation for an academic notice. Same generation mutex,
     * payer identity, TTL and codec as the canonical PAY checkout.
     * Generation zero is valid only when there is no explicit payer override
     * or generation history. Never rotate or append an audit event here.
     */
    public static function noticeInvitation(PDO $sif, PDO $web, string $source, int $idpag,
        string $recipientHash): string
    {
        if (getenv('SIF_ENV')!=='development' || $sif->inTransaction() || $web->inTransaction()
            || !preg_match('/^[a-f0-9]{64}$/D',$recipientHash)
            || $sif->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev'
            || $web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev')
            throw new RuntimeException('GROUPED_INVITATION_SCOPE_INVALID',403);
        HistoricalPaymentAccess::assertCanonicalGates($source);
        return self::withLock($sif,$source,$idpag,function() use($sif,$web,$source,$idpag,$recipientHash):string {
            $event=self::current($sif,$source,$idpag);
            $version=self::version($event);
            $contact=GroupedPaymentAccessIdentity::contact($sif,$web,['source'=>$source,'idpag'=>$idpag],false);
            if (!hash_equals($recipientHash,$contact['email_hash']))
                throw new RuntimeException('GROUPED_INVITATION_RECIPIENT_CHANGED',409);
            self::assertGeneration($event,$version,$contact);
            self::assertNotExpired($event);
            CoursePaymentContinuationLink::loadPrivateCodec('inc/GroupedPaymentAccessToken.php');
            if (!\GroupedPaymentAccessToken::nativeEnabled($source))
                throw new RuntimeException('GROUPED_INVITATION_UNAVAILABLE',503);
            $prefix='https://pay-dev.prisma.cat/pagaments/';
            if ($version===0) {
                $token=\GroupedPaymentAccessToken::issuePermanent($idpag,$source);
            } else {
                // Use the canonical existing generation/expiry, no new TTL.
                $current=self::describe($sif,$web,$source,$idpag,$event);
                $raw=$current['url']??null;
                if (($current['status']??null)!=='ROTATED' || ($current['version']??null)!==$version
                    || !is_string($raw) || !str_starts_with($raw,$prefix))
                    throw new RuntimeException('GROUPED_INVITATION_UNAVAILABLE',409);
                $token=substr($raw,strlen($prefix));
            }
            $decoded=\GroupedPaymentAccessToken::decodeNative($token);
            if (($decoded['idpag']??null)!==$idpag || ($decoded['source']??null)!==$source
                || ($decoded['version']??0)!==$version
                || self::current($sif,$source,$idpag)!==$event
                || GroupedPaymentAccessIdentity::contact($sif,$web,['source'=>$source,'idpag'=>$idpag],false)!==$contact)
                throw new RuntimeException('GROUPED_INVITATION_SCOPE_CHANGED',409);
            return $prefix.'#'.$token;
        });
    }

    /**
     * Authorized backoffice command: optimistic version fence under OTP mutex.
     * Replaying a stale expected version never writes again; READ recovers the
     * current state after an uncertain HTTP response. Existing audit IDs are the
     * versions. No OTP, token or plaintext destination is stored in this journal.
     */
    public static function command(PDO $sif, PDO $web, string $source, int $idpag,
        string $action, ?int $expected, string $actor): array
    {
        if (!GroupedPaymentAccessOtpService::enabled() || getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED') !== '1'
            || !in_array($action, ['READ','ROTATE','REVOKE'], true)
            || ($action !== 'READ' && ($expected === null || $expected < 0))
            || ($action === 'READ' && $expected !== null)
            || $actor === '' || strlen($actor) > 120 || $sif->inTransaction() || $web->inTransaction()) {
            throw new RuntimeException('GROUPED_INVITATION_COMMAND_INVALID', 403);
        }
        $environment = getenv('SIF_ENV');
        if ($sif->query('SELECT DATABASE()')->fetchColumn() !== ($environment === 'preproduction' ? 'sif_pre' : 'sif_dev')
            || $web->query('SELECT DATABASE()')->fetchColumn() !== ($environment === 'preproduction' ? 'web_pre' : 'web_dev'))
            throw new RuntimeException('GROUPED_INVITATION_DB_MISMATCH', 503);
        self::lockName($source,$idpag);
        return self::withLock($sif,$source,$idpag,function () use($sif,$web,$source,$idpag,$action,$expected,$actor) {
            // READ and mutations check every member before exposing any version.
            // REVOKE remains possible after cancellation or full payment.
            $q = self::query($web, 'SELECT ID,TIPUS_INSC,`INSC CURS` FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 2001', [$idpag]);
            $rows = $q->fetchAll(PDO::FETCH_ASSOC);
            if ($rows === [] || count($rows)>2000) throw new RuntimeException('GROUPED_INVITATION_SCOPE_INVALID', 409);
            $type = $source === 'PACK' ? 'P' : 'G';
            // Preserve revocation of a fully historical invitation, but a
            // course-change row must not invalidate the current product.
            $currentRows = array_values(array_filter($rows, static fn(array $row): bool => ($row['INSC CURS'] ?? null) !== 'C'));
            if ($currentRows !== []) $rows = $currentRows;
            foreach ($rows as $row) {
                if (($row['TIPUS_INSC'] ?? null) !== $type || (int)($row['ID']??0)<1)
                    throw new RuntimeException('GROUPED_INVITATION_SCOPE_INVALID', 409);
            }
            $event = self::current($sif,$source,$idpag);
            $current = self::version($event);
            if ($action==='READ') return self::describe($sif,$web,$source,$idpag,$event);
            if ($expected!==$current) throw new RuntimeException('GROUPED_INVITATION_STALE_VERSION',409);
            if ($action==='REVOKE' && ($event['EVENT_CODE']??null)===self::REVOKED)
                return self::describe($sif,$web,$source,$idpag,$event);
            $anchor = (int)$rows[0]['ID'];
            $contact = null;
            $issued = new \DateTimeImmutable('@'.time());
            $eventCode = self::REVOKED;
            if ($action === 'ROTATE') {
                CoursePaymentContinuationLink::loadPrivateCodec('inc/GroupedPaymentAccessToken.php');
                CoursePaymentContinuationLink::loadPrivateCodec('inc/GroupedPaymentTokenPolicy.php');
                if (!\GroupedPaymentAccessToken::nativeEnabled($source))
                    throw new RuntimeException('GROUPED_INVITATION_UNAVAILABLE', 503);
                // Existing events retain their expiry. New rotations use a distinct journal code.
                $eventCode = self::PERMANENT;
                \GroupedPaymentAccessToken::issuePermanent($idpag,$source);
                try {
                    $contact = GroupedPaymentAccessIdentity::contact($sif,$web,['source'=>$source,'idpag'=>$idpag],false);
                } catch (RuntimeException $e) {
                    if (in_array($e->getMessage(),['HISTORICAL_NO_PENDING_AMOUNT','HISTORICAL_BALANCE_INVALID'],true))
                        throw new RuntimeException('GROUPED_INVITATION_NOT_PAYABLE',409,$e);
                    throw $e;
                }
                $anchor = $contact['id_insc'];
            }
            if (!$sif->beginTransaction()) throw new RuntimeException('GROUPED_INVITATION_TRANSACTION_UNAVAILABLE',503);
            try {
                self::query($sif, 'INSERT INTO payment_access_audit
                    (EVENT_CODE,SOURCE_TYPE,ID_INSC,IDPAG,UUID_AUTHORIZATION,ACTOR_TYPE,ACTOR_ID,RECIPIENT_SHA256,CREATED_AT)
                    VALUES (?,?,?,?,?,?,?,?,FROM_UNIXTIME(?))', [
                        $eventCode,$source,$anchor,$idpag,
                        ($contact['uuid']??'')!==''?$contact['uuid']:null,'SECRETARY',$actor,$contact['email_hash']??null,
                        $issued->getTimestamp(),
                    ]);
                self::query($sif, "UPDATE payment_access_challenge SET STATUS='INVALIDATED',INVALIDATED_AT=UTC_TIMESTAMP(6)
                    WHERE SOURCE_TYPE=? AND IDPAG=? AND STATUS IN ('PREPARING','SENDING','SENT')", [$source,$idpag]);
                $next = self::current($sif,$source,$idpag);
                if (self::version($next) <= $current) throw new RuntimeException('GROUPED_INVITATION_JOURNAL_INVALID',503);
                if (!$sif->commit()) throw new RuntimeException('GROUPED_INVITATION_COMMIT_UNCERTAIN',503);
            } catch (\Throwable $e) { if ($sif->inTransaction()) $sif->rollBack(); throw $e; }
            return self::describe($sif,$web,$source,$idpag,$next);
        });
    }

    /** Read only an already-authorized invitation from a caller that owns
     * the same group mutex. Never rotate or recover an expired bearer. */
    public static function readLocked(PDO $sif,PDO $web,string $source,int $idpag): array
    {
        $environment=getenv('SIF_ENV');
        if(!GroupedPaymentAccessOtpService::enabled()||getenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED')!=='1'
            ||$environment!=='development'||!$sif->inTransaction()||!$web->inTransaction()
            ||$sif->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev'
            ||$web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev'
            ||(int)self::query($sif,'SELECT IS_USED_LOCK(?) = CONNECTION_ID()',[self::lockName($source,$idpag)])->fetchColumn()!==1)
            throw new RuntimeException('GROUPED_INVITATION_COMMAND_INVALID',403);
        return self::describe($sif,$web,$source,$idpag,self::current($sif,$source,$idpag));
    }

    /** Read-only use of a previously issued current invitation under the
     * caller's grouped OTP lock. No journal mutation or TTL extension. */
    public static function currentNoticeUrl(PDO $sif,PDO $web,string $source,int $idpag,?array $event): string
    {
        if ($event===null || self::version($event)!==self::version(self::current($sif,$source,$idpag)))
            throw new RuntimeException('GROUPED_INVITATION_REISSUE_REQUIRED',409);
        $view=self::describe($sif,$web,$source,$idpag,$event);
        if ($view['status']!=='ROTATED' || !is_string($view['url']) || $view['url']==='')
            throw new RuntimeException('GROUPED_INVITATION_UNAVAILABLE',409);
        return $view['url'];
    }

    private static function describe(PDO $sif,PDO $web,string $source,int $idpag,?array $event): array
    {
        $version = self::version($event);
        $status=$event===null?'INITIAL':(self::isRotation($event)?'ROTATED':'REVOKED');
        $out=['source'=>$source,'idpag'=>$idpag,'version'=>$version,'status'=>$status,
            'url'=>null,'expires_at'=>null,'can_rotate'=>false,'can_revoke'=>$status!=='REVOKED'];
        // Current scope, not the journal alone, decides whether a new invitation is payable.
        try {
            $contact=GroupedPaymentAccessIdentity::contact($sif,$web,['source'=>$source,'idpag'=>$idpag],false);
        } catch (RuntimeException $e) {
            if (!in_array($e->getCode(),[403,409],true)
                && !in_array($e->getMessage(),['HISTORICAL_NO_PENDING_AMOUNT','HISTORICAL_BALANCE_INVALID'],true)) throw $e;
            return $status==='REVOKED'?$out:array_replace($out,['status'=>'UNAVAILABLE']);
        }
        CoursePaymentContinuationLink::loadPrivateCodec('inc/GroupedPaymentAccessToken.php');
        $out['can_rotate']=\GroupedPaymentAccessToken::nativeEnabled($source);
        if ($status!=='ROTATED') return $out;
        try { self::assertGeneration($event,$version,$contact); }
        catch (RuntimeException $e) {
            if ($e->getCode()!==403) throw $e;
            return array_replace($out,['status'=>'STALE_CONTACT']);
        }
        if (($event['EVENT_CODE']??null)===self::PERMANENT) {
            if (!$out['can_rotate']) return array_replace($out,['status'=>'UNAVAILABLE']);
            $host=getenv('SIF_ENV')==='preproduction'?'pay-pre.prisma.cat':'pay-dev.prisma.cat';
            $out['url']='https://'.$host.'/pagaments/'.\GroupedPaymentAccessToken::issuePermanent($idpag,$source,$version);
            return $out;
        }
        $epoch=self::expiry($event);
        if ($epoch===null || $epoch<=time()) return array_replace($out,['status'=>'EXPIRED']);
        if (!$out['can_rotate']) return array_replace($out,['status'=>'UNAVAILABLE']);
        $issued=new \DateTimeImmutable('@'.(int)$event['issued_epoch']);
        $expires=new \DateTimeImmutable('@'.$epoch);
        $token=\GroupedPaymentAccessToken::encodeNative($idpag,$source,$expires,$issued,$version);
        $host=getenv('SIF_ENV')==='preproduction'?'pay-pre.prisma.cat':'pay-dev.prisma.cat';
        $out['url']='https://'.$host.'/pagaments/'.$token;
        $out['expires_at']=$expires->format(DATE_ATOM);
        return $out;
    }
}
