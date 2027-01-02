<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * #2023: authorization boundary for legacy CURS only. No pricing, payment
 * status, allocation or financial snapshot is changed here.
 */
final class AcademicIdentityCheckoutFence
{
    public static function enabled(): bool
    {
        return getenv('SIF_ENV') === 'development'
            && getenv('SIF_PAYMENT_ACADEMIC_REVISION_ENABLED') === '1';
    }

    /** Server-produced scope, transported only in the signed internal request. */
    public static function proof(int $id, int $idpag, mixed $revision): array
    {
        if ($id < 1 || $idpag < 1 || !is_string($revision)
            || !LinkedAcademicIdentity::validRevision($revision)) {
            throw SifException::conflict('Academic identity verification is stale');
        }
        return ['enrollment_id'=>$id,'idpag'=>$idpag,'revision'=>$revision];
    }

    public static function matches(mixed $proof, int $id, int $idpag, string $revision): bool
    {
        return is_array($proof) && count($proof) === 3
            && ($proof['enrollment_id'] ?? null) === $id
            && ($proof['idpag'] ?? null) === $idpag
            && ($proof['revision'] ?? null) === $revision
            && LinkedAcademicIdentity::validRevision($revision);
    }

    private static function query(\PDO $db, string $sql, array $params = []): \PDOStatement
    {
        $q = $db->prepare($sql);
        $q->execute($params);
        return $q;
    }

    private static function assertAuthority(\PDO $sif, \PDO $web): void
    {
        if ($sif->inTransaction() || $web->inTransaction()
            || $sif->query('SELECT DATABASE()')->fetchColumn() !== 'sif_dev'
            || $web->query('SELECT DATABASE()')->fetchColumn() !== 'web_dev') {
            throw SifException::unavailable('Academic identity authority unavailable');
        }
        // The writer is deliberately one MySQL authority, not a replica or
        // a cross-server pseudo-transaction. Do not silently downgrade.
        $sifServer = $sif->query('SELECT @@server_uuid')->fetchColumn();
        $webServer = $web->query('SELECT @@server_uuid')->fetchColumn();
        if (!is_string($sifServer) || $sifServer === '' || $sifServer !== $webServer) {
            throw SifException::unavailable('Academic identity authority unavailable');
        }
    }

    private static function withLocks(\PDO $sif, array $names, callable $operation): mixed
    {
        $locks=[];
        try {
            foreach ($names as $name) {
                if ((int)self::query($sif,'SELECT GET_LOCK(?,3)',[$name])->fetchColumn() !== 1) {
                    throw SifException::conflict('Academic identity is being reviewed; retry the checkout');
                }
                $locks[]=$name;
            }
            return $operation();
        } finally {
            // Do not turn a successful native commit into a blind retry.
            foreach (array_reverse($locks) as $name) {
                try {
                    if ((int)self::query($sif,'SELECT RELEASE_LOCK(?)',[$name])->fetchColumn() !== 1) {
                        error_log('Academic identity checkout lock cleanup unavailable');
                    }
                } catch (\Throwable) { error_log('Academic identity checkout lock cleanup unavailable'); }
            }
        }
    }

    private static function admission(): string
    {
        return 'uc130:admission:'.substr(hash('sha256','sif_dev'),0,32);
    }

    /**
     * Called AFTER HMAC and PAYMENT_CHANNEL authentication and BEFORE the
     * canonical owner starts. Writer holds the identical admission + OTP
     * locks; an intent from a stale browser cannot race the WEB correction.
     * UC130 may re-enter its own named admission lock on this same PDO.
     */
    public static function withPayProof(\PDO $sif, \PDO $web, int $idpag, mixed $proof, callable $operation): mixed
    {
        if (!self::enabled()) return $operation();
        if (!PaymentAccessOtpService::enabled() || !is_array($proof)
            || !is_int($proof['enrollment_id'] ?? null) || $proof['enrollment_id'] < 1
            || ($proof['idpag'] ?? null) !== $idpag) {
            throw SifException::conflict('Academic identity verification is stale');
        }
        self::assertAuthority($sif,$web);
        $id=$proof['enrollment_id'];
        return self::withLocks($sif,[self::admission(),'prisma:payment-otp:'.$id],static function() use ($sif,$web,$id,$idpag,$proof,$operation) {
            $rows=self::query($web,'SELECT ID,IDPAG,TIPUS_INSC,ACADEMIC_IDENTITY_REVISION
                FROM inscripcions WHERE IDPAG=? AND `INSC CURS` IN (\'0\', \'1\', \'M\') LIMIT 2',[$idpag])->fetchAll(\PDO::FETCH_ASSOC);
            if (count($rows)!==1 || (int)$rows[0]['ID']!==$id
                || in_array($rows[0]['TIPUS_INSC']??null,['P','G','T'],true)
                || !self::matches($proof,$id,$idpag,LinkedAcademicIdentity::resolve($sif,$web,$id,$idpag,(string)($rows[0]['ACADEMIC_IDENTITY_REVISION']??''))['revision'])) {
                throw SifException::conflict('Academic identity verification is stale');
            }
            return $operation();
        });
    }

    /** Trusted server entrypoints read their WEB context inside admission.
     * This is not a browser authorization and never accepts a browser proof. */
    public static function withNativeAdmission(\PDO $sif, \PDO $web, callable $operation): mixed
    {
        if (!self::enabled()) return $operation();
        // UC130 already owns a shared WEB read transaction inside admission.
        // Avoid reacquiring it or introducing a reverse order.
        if ($web->inTransaction()) {
            if ((int)self::query($sif,'SELECT IS_USED_LOCK(?) = CONNECTION_ID()',[self::admission()])->fetchColumn() !== 1) {
                throw SifException::conflict('Academic identity admission is not owned');
            }
            return $operation();
        }
        self::assertAuthority($sif,$web);
        return self::withLocks($sif,[self::admission()],$operation);
    }
}
