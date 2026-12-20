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
             WHERE SOURCE_TYPE=? AND IDPAG=? AND EVENT_CODE IN (?,?)
             ORDER BY ID DESC LIMIT 1", [$source,$idpag,self::ROTATED,self::REVOKED]);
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
        if (($event['EVENT_CODE'] ?? null) !== self::ROTATED
            || (int)($event['ID_INSC'] ?? 0) !== ($contact['id_insc'] ?? null)
            || (string)($event['UUID_AUTHORIZATION'] ?? '') !== ($contact['uuid'] ?? null)
            || !is_string($event['RECIPIENT_SHA256'] ?? null)
            || !is_string($contact['email_hash'] ?? null)
            || !hash_equals($event['RECIPIENT_SHA256'], $contact['email_hash'])) {
            throw new RuntimeException('GROUPED_INVITATION_REVOKED', 403);
        }
    }

    /** Reissued short handoffs must not extend an expired journal generation. */
    public static function assertNotExpired(?array $event): void
    {
        if ($event===null) return;
        $epoch=(int)($event['issued_epoch']??0);
        if ($epoch<1 || $epoch>time()+120) throw new RuntimeException('GROUPED_INVITATION_JOURNAL_INVALID',503);
        CoursePaymentContinuationLink::loadPrivateCodec('inc/GroupedPaymentTokenPolicy.php');
        $expiry=\GroupedPaymentTokenPolicy::expiryFromEnvironment(new \DateTimeImmutable('@'.$epoch));
        if ($expiry->getTimestamp()<=time()) throw new RuntimeException('GROUPED_INVITATION_EXPIRED',403);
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
            || $actor === '' || strlen($actor) > 120 || $sif->inTransaction() || $web->inTransaction()) {
            throw new RuntimeException('GROUPED_INVITATION_COMMAND_INVALID', 403);
        }
        $environment = getenv('SIF_ENV');
        if ($sif->query('SELECT DATABASE()')->fetchColumn() !== ($environment === 'preproduction' ? 'sif_pre' : 'sif_dev')
            || $web->query('SELECT DATABASE()')->fetchColumn() !== ($environment === 'preproduction' ? 'web_pre' : 'web_dev'))
            throw new RuntimeException('GROUPED_INVITATION_DB_MISMATCH', 503);
        self::lockName($source,$idpag);
        return self::withLock($sif,$source,$idpag,function () use($sif,$web,$source,$idpag,$action,$expected,$actor) {
            $event = self::current($sif,$source,$idpag);
            $current = self::version($event);
            if ($action === 'READ') return self::describe($sif,$web,$source,$idpag,$event);
            if ($expected !== $current) throw new RuntimeException('GROUPED_INVITATION_STALE_VERSION', 409);
            // REVOKE must stay possible after cancellation or full payment. Its
            // identity is checked against every academic member, not the debt.
            $q = self::query($web, 'SELECT ID,TIPUS_INSC FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 2001', [$idpag]);
            $rows = $q->fetchAll(PDO::FETCH_ASSOC);
            if ($rows === [] || count($rows)>2000) throw new RuntimeException('GROUPED_INVITATION_SCOPE_INVALID', 409);
            $type = $source === 'PACK' ? 'P' : 'G';
            foreach ($rows as $row) {
                if (($row['TIPUS_INSC'] ?? null) !== $type || (int)($row['ID']??0)<1)
                    throw new RuntimeException('GROUPED_INVITATION_SCOPE_INVALID', 409);
            }
            $anchor = (int)$rows[0]['ID'];
            $contact = null;
            if ($action === 'ROTATE') {
                CoursePaymentContinuationLink::loadPrivateCodec('inc/GroupedPaymentAccessToken.php');
                CoursePaymentContinuationLink::loadPrivateCodec('inc/GroupedPaymentTokenPolicy.php');
                if (!\GroupedPaymentAccessToken::nativeEnabled($source))
                    throw new RuntimeException('GROUPED_INVITATION_UNAVAILABLE', 503);
                // Preflight TTL + secret before committing a rotation.
                $expires = \GroupedPaymentTokenPolicy::expiryFromEnvironment();
                \GroupedPaymentAccessToken::encodeNative($idpag,$source,$expires);
                $contact = GroupedPaymentAccessIdentity::contact($sif,$web,['source'=>$source,'idpag'=>$idpag],false);
                $anchor = $contact['id_insc'];
            }
            if (!$sif->beginTransaction()) throw new RuntimeException('GROUPED_INVITATION_TRANSACTION_UNAVAILABLE',503);
            try {
                self::query($sif, 'INSERT INTO payment_access_audit
                    (EVENT_CODE,SOURCE_TYPE,ID_INSC,IDPAG,UUID_AUTHORIZATION,ACTOR_TYPE,ACTOR_ID,RECIPIENT_SHA256)
                    VALUES (?,?,?,?,?,?,?,?)', [
                        $action==='ROTATE'?self::ROTATED:self::REVOKED,$source,$anchor,$idpag,
                        ($contact['uuid']??'')!==''?$contact['uuid']:null,'SECRETARY',$actor,$contact['email_hash']??null,
                    ]);
                self::query($sif, "UPDATE payment_access_challenge SET STATUS='INVALIDATED',INVALIDATED_AT=UTC_TIMESTAMP(6)
                    WHERE SOURCE_TYPE=? AND IDPAG=? AND STATUS IN ('PREPARING','SENDING','SENT')", [$source,$idpag]);
                $next = self::current($sif,$source,$idpag);
                if (self::version($next) <= $current) throw new RuntimeException('GROUPED_INVITATION_JOURNAL_INVALID',503);
                $sif->commit();
            } catch (\Throwable $e) { if ($sif->inTransaction()) $sif->rollBack(); throw $e; }
            return self::describe($sif,$web,$source,$idpag,$next);
        });
    }

    private static function describe(PDO $sif,PDO $web,string $source,int $idpag,?array $event): array
    {
        $version = self::version($event);
        $out = ['source'=>$source,'idpag'=>$idpag,'version'=>$version,'status'=>$event===null?'INITIAL':
            (($event['EVENT_CODE']??null)===self::ROTATED?'ROTATED':'REVOKED'),'url'=>null];
        if ($out['status'] !== 'ROTATED') return $out;
        try {
            $contact = GroupedPaymentAccessIdentity::contact($sif,$web,['source'=>$source,'idpag'=>$idpag],false);
            self::assertGeneration($event,$version,$contact);
        } catch (RuntimeException $e) {
            if (!in_array($e->getCode(),[403,409],true)) throw $e;
            return array_replace($out,['status'=>'STALE_CONTACT']);
        }
        CoursePaymentContinuationLink::loadPrivateCodec('inc/GroupedPaymentAccessToken.php');
        CoursePaymentContinuationLink::loadPrivateCodec('inc/GroupedPaymentTokenPolicy.php');
        $issued = new \DateTimeImmutable('@'.(int)$event['issued_epoch']);
        $expires = \GroupedPaymentTokenPolicy::expiryFromEnvironment($issued);
        if ($expires->getTimestamp() <= time()) return array_replace($out,['status'=>'EXPIRED']);
        $token = \GroupedPaymentAccessToken::encodeNative($idpag,$source,$expires,$issued,$version);
        $host = getenv('SIF_ENV')==='preproduction'?'pay-pre.prisma.cat':'pay-dev.prisma.cat';
        $out['url'] = 'https://'.$host.'/pagaments/'.$token;
        return $out;
    }
}
