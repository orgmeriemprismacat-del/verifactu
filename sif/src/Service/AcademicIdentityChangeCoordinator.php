<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\AcademicIdentityChangeJournal as Journal;

/**
 * #2023 internal candidate orchestration; not an HTTP endpoint.
 * Only a trusted, authenticated future adapter may construct these arguments.
 * The current branch cannot establish all UC130 and historic identity
 * relationships. Therefore no terminal release or public writer is provided.
 */
final class AcademicIdentityChangeCoordinator
{
    private static function assertEnvironment(PDO $sif, PDO $web): void
    {
        if (getenv('SIF_ENV') !== 'development'
            || getenv('SIF_ACADEMIC_IDENTITY_WRITE_CANDIDATE_ENABLED') !== '1'
            || getenv('SIF_PAYMENT_ACADEMIC_REVISION_ENABLED') !== '1'
            || !Journal::enabled()
            || getenv('PRISMA_UC130_ENABLED') === '1'
            || $sif === $web || $sif->inTransaction() || $web->inTransaction()
            || $sif->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
            || $web->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
            || (int)$sif->query('SELECT @@autocommit')->fetchColumn() !== 1
            || (int)$web->query('SELECT @@autocommit')->fetchColumn() !== 1
            || $sif->query('SELECT DATABASE()')->fetchColumn() !== 'sif_dev'
            || $web->query('SELECT DATABASE()')->fetchColumn() !== 'web_dev') {
            throw SifException::unavailable('Academic identity coordinator unavailable');
        }
        // Not an instruction to switch UC130 off. The candidate must be
        // reconciled with commercial ownership before any activation.
    }

    private static function withLocks(PDO $db, int $id, callable $work): array
    {
        $held = [];
        try {
            foreach (Journal::lockNames($id) as $name) {
                $owner = $db->prepare('SELECT IS_USED_LOCK(?) = CONNECTION_ID()');
                $owner->execute([$name]);
                if ((int)$owner->fetchColumn() === 1) {
                    throw SifException::conflict('Independent academic identity lock scope required');
                }
                $lock = $db->prepare('SELECT GET_LOCK(?, 5)');
                $lock->execute([$name]);
                if ((int)$lock->fetchColumn() !== 1) {
                    throw SifException::conflict('Academic identity scope is busy');
                }
                $held[] = $name;
            }
            return $work();
        } finally {
            $failed = false;
            foreach (array_reverse($held) as $name) {
                try {
                    $release = $db->prepare('SELECT RELEASE_LOCK(?)');
                    $release->execute([$name]);
                    if ((int)$release->fetchColumn() !== 1) $failed = true;
                } catch (\Throwable $error) { $failed = true; }
            }
            if ($failed) throw SifException::unavailable('Academic identity lock release uncertain');
        }
    }

    private static function scopeRow(PDO $web, int $id): array
    {
        $stmt = $web->prepare('SELECT ID,IDPAG,DNI,CORREU,TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT,
            ACADEMIC_IDENTITY_REVISION,TIPUS_INSC,PAGAMENT,FACTURA_RELACIONADA
            FROM inscripcions WHERE ID=? LIMIT 2');
        $stmt->execute([$id]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== 1 || (string)$rows[0]['ID'] !== (string)$id
            || (int)$rows[0]['IDPAG'] <= 0) {
            throw SifException::conflict('Academic enrollment scope unavailable');
        }
        return $rows[0];
    }

    /** Internal normalized command must already have passed the UC087 policy.
     * For this first candidate only email edits are accepted; document identity
     * needs complete cross-domain reference checks and the canonical validator.
     */
    public static function assertCandidateChange(array $before, array $after): void
    {
        if (array_keys($before) !== ['dni','correu','type','country']
            || array_keys($after) !== array_keys($before)
            || $before['dni'] !== $after['dni']
            || $before['type'] !== $after['type']
            || $before['country'] !== $after['country']
            || !is_string($after['correu']) || $before['correu'] === $after['correu']
            || strlen($after['correu']) > 254
            || preg_match('/[^\x21-\x7e]/', $after['correu']) === 1
            || filter_var($after['correu'], FILTER_VALIDATE_EMAIL) === false) {
            throw SifException::validation('Candidate supports academic email correction only');
        }
    }

    private static function assertFresh(PDO $web, array $row, string $scope, int $id,
        string $revision, array $before, array $after): void
    {
        $actual = ['dni'=>$row['DNI'],'correu'=>$row['CORREU'],
            'type'=>$row['TIPUS_DOCUMENT'],'country'=>$row['PAIS_EMISSOR_DOCUMENT']];
        if ($actual !== $before || (string)$row['ACADEMIC_IDENTITY_REVISION'] !== $revision
            || $row['TIPUS_INSC'] !== 'I' || (string)$row['PAGAMENT'] !== '0'
            || !in_array($row['FACTURA_RELACIONADA'],[null,0,'0'],true)) {
            throw SifException::conflict('Academic enrollment needs reconciliation');
        }
        $siblings = $web->prepare('SELECT COUNT(*) FROM inscripcions WHERE IDPAG=?');
        $siblings->execute([$row['IDPAG']]);
        if ((int)$siblings->fetchColumn() !== 1) throw SifException::conflict('Shared payment scope');
        if ($scope === 'general') {
            $latest = $web->prepare('SELECT ID FROM inscripcions WHERE DNI=? ORDER BY DATA_INSC DESC, ID DESC LIMIT 1');
            $latest->execute([$before['dni']]);
            if ((string)$latest->fetchColumn() !== (string)$id) throw SifException::conflict('Academic profile is stale');
        }
        $capacity = $web->query("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions' AND COLUMN_NAME='CORREU'")->fetchColumn();
        if ((int)$capacity < strlen($after['correu'])) throw SifException::validation('Academic email exceeds WEB capacity');
        // Gift-linked individual rows are not ordinary course ownership.
        $gift = $web->prepare('SELECT 1 FROM regal WHERE USAT=? LIMIT 1');
        $gift->execute([$id]);
        if ($gift->fetchColumn() !== false) throw SifException::conflict('Gift relation requires reconciliation');
    }

    public static function execute(PDO $sif, PDO $web, string $uuid, int $id, string $scope,
        string $actor, string $reason, string $revision, array $before, array $after): array
    {
        self::assertEnvironment($sif,$web);
        self::assertCandidateChange($before,$after);
        return self::withLocks($sif,$id,static function() use (
            $sif,$web,$uuid,$id,$scope,$actor,$reason,$revision,$before,$after
        ): array {
            $row = self::scopeRow($web,$id);
            $idpag = (int)$row['IDPAG'];
            AcademicIdentityWebCasWriter::plan($scope,$id,$idpag,$revision,$before,$after);
            $beforeHash = Journal::fingerprint(...array_values($before));
            $afterHash = Journal::fingerprint(...array_values($after));
            $existing = $sif->prepare('SELECT ID_INSC,IDPAG FROM academic_identity_change WHERE UUID_CHANGE=?');
            $existing->execute([$uuid]);
            $previous = $existing->fetch(PDO::FETCH_ASSOC);
            if ($previous === false) {
                self::assertFresh($web,$row,$scope,$id,$revision,$before,$after);
            } elseif ((string)$previous['ID_INSC'] !== (string)$id || (string)$previous['IDPAG'] !== (string)$idpag) {
                throw SifException::conflict('Academic operation scope changed');
            }
            $status = Journal::prepare($sif,$uuid,$id,$idpag,$actor,$scope,$reason,$revision,$beforeHash,$afterHash);
            if ($previous !== false) {
                // Even PREPARED might mean the first write committed but
                // the reply was lost. Replay is observation only, never UPDATE.
                if ($status !== 'RECONCILED') $status = Journal::observe($sif,$web,$uuid,$id);
            } elseif ($status === 'PREPARED') {
                $status = AcademicIdentityWebCasWriter::apply($sif,$web,$uuid,$scope,$id,$idpag,$revision,$before,$after);
            }
            return ['uuid_change'=>$uuid,'status'=>$status,'payment_blocked'=>$status !== 'RECONCILED'];
        });
    }
}
