<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\AcademicIdentityChangeJournal as Journal;

/**
 * #2023 isolated candidate. No route or runtime caller yet.
 * WEB and SIF are independent databases. A single conditional WEB statement
 * is not a distributed transaction. Only the durable journal may establish
 * preparation; readback never releases its barrier.
 */
final class AcademicIdentityWebCasWriter
{
    /** SQL for one individual row; excludes shared order and DNI collisions. */
    public static function plan(string $scope, int $id, int $idpag, string $revision,
        array $before, array $after): array
    {
        if (!in_array($scope,['general','enrollment'],true) || $id<=0 || $idpag<=0) {
            throw SifException::validation('Invalid academic identity scope');
        }
        Journal::revision($revision);
        foreach ([$before,$after] as $snapshot) {
            if (array_keys($snapshot)!==['dni','correu','type','country']
                || !is_string($snapshot['dni']) || trim($snapshot['dni'])===''
                || strlen($snapshot['dni'])>120
                || ($snapshot['correu']!==null && (!is_string($snapshot['correu']) || strlen($snapshot['correu'])>1020))
                || ($snapshot['type']!==null && !is_string($snapshot['type']))
                || ($snapshot['country']!==null && !is_string($snapshot['country']))) {
                throw SifException::validation('Invalid academic identity snapshot');
            }
        }
        // Type/country changes and identity merges require their own contract.
        // Full UC087 validation and physical column limits remain prerequisites
        // for the future coordinator, which must supply validated snapshots.
        if ($before['type']!==$after['type'] || $before['country']!==$after['country']
            || $before===$after) throw SifException::validation('Invalid academic identity change');
        $dniChanged=$before['dni']!==$after['dni'];
        if ($dniChanged && ($after['type']===null || $after['country']===null
            || preg_match('~^[A-Z0-9][A-Z0-9 ./-]{1,28}[A-Z0-9]$~D',$after['dni'])!==1)) {
            throw SifException::validation('Document correction requires classified, validated identity');
        }
        if ($before['correu']!==$after['correu'] && (!is_string($after['correu'])
            || strlen($after['correu'])>254 || filter_var($after['correu'],FILTER_VALIDATE_EMAIL)===false)) {
            throw SifException::validation('Invalid academic email');
        }
        $sql="UPDATE inscripcions i
            LEFT JOIN inscripcions sibling ON sibling.IDPAG=i.IDPAG AND sibling.ID<>i.ID";
        $params=[];
        if ($scope==='general') {
            $sql.=" LEFT JOIN inscripcions newer ON newer.DNI=i.DNI
                AND (newer.DATA_INSC>i.DATA_INSC OR (newer.DATA_INSC=i.DATA_INSC AND newer.ID>i.ID))";
        }
        if ($dniChanged) {
            $sql.=" LEFT JOIN inscripcions old_group ON old_group.DNI=i.DNI AND old_group.ID<>i.ID
                LEFT JOIN inscripcions destination ON destination.DNI=? AND destination.ID<>i.ID";
            $params[]=$after['dni'];
        }
        $sql.=" SET i.DNI=?,i.CORREU=?
            WHERE i.ID=? AND i.IDPAG=? AND i.TIPUS_INSC='I' AND sibling.ID IS NULL
            AND i.ACADEMIC_IDENTITY_REVISION=?
            AND BINARY CONVERT(i.DNI USING utf8mb4)<=>BINARY ?
            AND BINARY CONVERT(i.CORREU USING utf8mb4)<=>BINARY ?
            AND BINARY CONVERT(i.TIPUS_DOCUMENT USING utf8mb4)<=>BINARY ?
            AND BINARY CONVERT(i.PAIS_EMISSOR_DOCUMENT USING utf8mb4)<=>BINARY ?
            AND i.PAGAMENT=0 AND (i.FACTURA_RELACIONADA IS NULL OR i.FACTURA_RELACIONADA=0)";
        if ($scope==='general') $sql.=' AND newer.ID IS NULL';
        if ($dniChanged) $sql.=' AND old_group.ID IS NULL AND destination.ID IS NULL';
        array_push($params,$after['dni'],$after['correu'],$id,$idpag,$revision,
            $before['dni'],$before['correu'],$before['type'],$before['country']);
        return ['sql'=>$sql,'params'=>$params];
    }

    /**
     * Internal candidate only, with an explicit second gate. The caller must
     * own both canonical SIF locks, use a dedicated WEB writer PDO and complete
     * relation/intent checks. No external API constructs this call.
     *
     * InnoDB is the confirmed design baseline; verify the runtime engine.
     * The journal remains blocked even when a write succeeds or is uncertain.
     */
    public static function apply(PDO $sif, PDO $web, string $uuid, string $scope,
        int $id, int $idpag, string $revision, array $before, array $after): string
    {
        if ($web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || getenv('SIF_ENV')!=='development'
            || getenv('SIF_ACADEMIC_IDENTITY_WRITE_CANDIDATE_ENABLED')!=='1'
            || $web->inTransaction()
            || $web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev'
            || (int)$web->query('SELECT @@autocommit')->fetchColumn()!==1) {
            throw SifException::unavailable('Academic identity write candidate unavailable');
        }
        $plan=self::plan($scope,$id,$idpag,$revision,$before,$after);
        Journal::assertPrepared($sif,$uuid,$id,$idpag,$scope,$revision,
            Journal::fingerprint($before['dni'],$before['correu'],$before['type'],$before['country']),
            Journal::fingerprint($after['dni'],$after['correu'],$after['type'],$after['country']));
        $engine=$web->query("SELECT ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'")->fetchColumn();
        if ($engine!=='InnoDB') throw SifException::unavailable('Academic identity writer requires verified InnoDB');
        $trigger=$web->query("SELECT COUNT(*) FROM information_schema.TRIGGERS
            WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='inscripcions'
            AND TRIGGER_NAME='inscripcions_academic_identity_revision_bu'
            AND ACTION_TIMING='BEFORE' AND EVENT_MANIPULATION='UPDATE'")->fetchColumn();
        if ((int)$trigger!==1) throw SifException::unavailable('Academic identity revision trigger unavailable');
        // Explicit UTF-8 conversion and strict SQL mode. Do not silently truncate.
        $web->exec('SET NAMES utf8mb4');
        $web->exec("SET SESSION sql_mode=CONCAT_WS(',',NULLIF(@@SESSION.sql_mode,''),'STRICT_ALL_TABLES')");
        // All current tables are InnoDB (owner confirmation 29/11).
        // Local WEB transaction only: the previously committed SIF journal
        // remains durable if this transaction or the following readback fails.
        $web->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $web->beginTransaction();
        try {
            $lock=$web->prepare('SELECT ID FROM inscripcions WHERE ID=? AND IDPAG=? FOR UPDATE');
            $lock->execute([$id,$idpag]);
            if (count($lock->fetchAll(PDO::FETCH_COLUMN))!==1) {
                throw SifException::conflict('Academic enrollment has changed');
            }
            $stmt=$web->prepare($plan['sql']);
            $stmt->execute($plan['params']);
            if ($stmt->rowCount()!==1) {
                throw SifException::conflict('Academic identity conditional update did not match');
            }
            $read=$web->prepare('SELECT DNI,CORREU,TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT,ACADEMIC_IDENTITY_REVISION
                FROM inscripcions WHERE ID=? AND IDPAG=? FOR UPDATE');
            $read->execute([$id,$idpag]);
            $rows=$read->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows)!==1 || Journal::classifyObservation(Journal::revision($revision),
                Journal::fingerprint($after['dni'],$after['correu'],$after['type'],$after['country']),
                (string)$rows[0]['ACADEMIC_IDENTITY_REVISION'],
                Journal::fingerprint($rows[0]['DNI'],$rows[0]['CORREU'],$rows[0]['TIPUS_DOCUMENT'],$rows[0]['PAIS_EMISSOR_DOCUMENT']))
                !=='WEB_APPLIED') {
                throw SifException::conflict('Academic identity trigger or readback mismatch');
            }
            $web->commit();
        } catch (\Throwable $error) {
            // Even COMMIT can lose its response. Roll back only an open local
            // transaction, then observe persisted state; never blindly retry.
            if ($web->inTransaction()) $web->rollBack();
        }
        return Journal::observe($sif,$web,$uuid,$id);
    }
}
