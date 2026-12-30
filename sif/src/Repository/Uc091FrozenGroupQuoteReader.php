<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

use DomainException;
use PDO;
use PDOException;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\Uc091FrozenGroupQuoteContract;

/** Read the accepted UC-091 commercial quote from the authoritative WEB DB.
 * Caller must have authenticated this connection and started a transaction.
 * This does not create, confirm or reconcile a bank charge/invoice.
 */
final class Uc091FrozenGroupQuoteReader
{
    private ?PDO $uc004Web = null;
    private ?string $uc004Session = null;

    /**
     * Direct UC004 and manual original-price observation in DEV only.
     * Own the server-enforced RR READ ONLY transaction
     * on the authenticated WEB connection. No privileged performance_schema
     * or locking reads are needed for this consistent commercial observation.
     * The fiscal owner separately re-reads under its canonical family lease
     * and FLOW locks before ALTA. This is not a UC091 bank authorization.
     * The historical method name is retained for existing UC004 callers.
     */
    public static function withUc004Snapshot(PDO $web, callable $read): mixed
    {
        if (getenv('SIF_ENV') !== 'development' || $web->inTransaction()
            || $web->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql'
            || $web->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
            || !in_array($web->getAttribute(PDO::ATTR_PERSISTENT), [false, 0, '0'], true)) {
            throw new DomainException('UC091 WEB transaction requires a fresh authenticated DEV session');
        }
        $owner = new self();
        try {
            $owner->uc004Session = self::uc004Session($web);
            if ($web->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY') === false
                || !$web->beginTransaction() || !$web->inTransaction())
                throw new DomainException('UC091 WEB transaction evidence unavailable');
            $owner->uc004Web = $web;
            $result = $read($owner);
            $owner->assertUc004Snapshot($web);
            return $result;
        } catch (PDOException $e) {
            if ($owner->uc004Web !== null) throw $e;
            throw new SifException('UC004_SQL_WEB_SNAPSHOT', 503, $e);
        } finally {
            $owner->uc004Web = null;
            $owner->uc004Session = null;
            if ($web->inTransaction() && (!$web->rollBack() || $web->inTransaction()))
                throw new DomainException('UC091 WEB transaction rollback uncertain');
        }
    }

    private static function uc004Session(PDO $web): string
    {
        $q = $web->query('SELECT DATABASE() AS DB_NAME, CONNECTION_ID() AS SESSION_ID');
        if (!$q) throw new DomainException('UC091 WEB transaction identity unavailable');
        try {
            $row = $q->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row) || ($row['DB_NAME'] ?? null) !== 'web_dev'
                || preg_match('/^[1-9][0-9]*$/D', (string)($row['SESSION_ID'] ?? '')) !== 1
                || $q->fetch(PDO::FETCH_ASSOC) !== false || $q->errorCode() !== '00000')
                throw new DomainException('UC091 WEB transaction identity unavailable');
            return (string)$row['SESSION_ID'];
        } finally { $q->closeCursor(); }
    }

    private function assertUc004Snapshot(PDO $web): void
    {
        if ($this->uc004Web !== $web || $this->uc004Session === null || !$web->inTransaction()
            || self::uc004Session($web) !== $this->uc004Session)
            throw new DomainException('UC091 WEB transaction ownership lost');
    }

    /** Only the live, local snapshot owner can select the non-locking path.
     * All four source tables must support the same InnoDB consistent read. */
    public function readUc004Snapshot(PDO $web, int $idpag, ?array $effective = null): array
    {
        $phase = 'WEB_GROUP_SNAPSHOT';
        try {
            $this->assertUc004Snapshot($web);
            $tables = $web->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
                WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('inscripcions','curs','uc091_group_quote_snapshot','group_enrollment_attempts')");
            if (!$tables) throw new DomainException('UC091 WEB transaction table evidence unavailable');
            try {
                $expected = ['inscripcions'=>true,'curs'=>true,'uc091_group_quote_snapshot'=>true,'group_enrollment_attempts'=>true];
                while (($row = $tables->fetch(PDO::FETCH_ASSOC)) !== false) {
                    $name = $row['TABLE_NAME'] ?? '';
                    if (!isset($expected[$name]) || strtoupper((string)($row['ENGINE'] ?? '')) !== 'INNODB')
                        throw new DomainException('UC091 WEB transaction source must be InnoDB');
                    unset($expected[$name]);
                }
                if ($expected !== [] || $tables->errorCode() !== '00000')
                    throw new DomainException('UC091 WEB transaction table evidence incomplete');
            } finally { $tables->closeCursor(); }
            $result = $this->loadCommercial($web, $idpag, $effective, true, $phase);
            $this->assertUc004Snapshot($web);
            return $result;
        } catch (PDOException $e) {
            throw new SifException('UC004_SQL_'.$phase, 503, $e);
        }
    }

    public function read(PDO $web, int $idpag, string $requested, string $paidBefore, string $sourceId): array
    {
        $commercial = $this->readCommercial($web, $idpag);
        // Never promote a quote-only preview to a banking event without
        // rechecking the actual SIF-locked payment state.
        $scope = Uc091FrozenGroupQuoteContract::verify(
            $commercial['quote'], $commercial['items'], $idpag,
            $requested, $paidBefore, $sourceId
        );
        unset($commercial['items']);
        $commercial['scope'] = $scope;
        return $commercial;
    }

    /**
     * Read accepted price/member identity for an UNCOMMITTED commercial
     * stage. No paid-before, charge, DS_ORDER or fiscal event is authorized.
     * Must be called from the same authenticated WEB RR transaction as read().
     */
    public function readCommercial(PDO $web, int $idpag, ?array $effective = null): array
    {
        $phase = 'WEB_GROUP_SNAPSHOT';
        return $this->loadCommercial($web, $idpag, $effective, false, $phase);
    }

    private function loadCommercial(PDO $web, int $idpag, ?array $effective, bool $ownedSnapshot, string &$phase): array
    {
        if ($idpag < 1 || !$web->inTransaction()) {
            throw new DomainException('UC091 requires a WEB transaction and positive IDPAG');
        }
        if (!$ownedSnapshot) {
            // A PDO transaction flag alone does not establish isolation or active
            // server-side locks. Fail closed if WEB cannot attest the transaction.
            $tx = $web->prepare('SELECT STATE, ISOLATION_LEVEL '
                . 'FROM performance_schema.events_transactions_current '
                . 'WHERE THREAD_ID = PS_CURRENT_THREAD_ID()');
            if (!$tx || !$tx->execute()) {
                throw new DomainException('UC091 WEB transaction evidence unavailable');
            }
            $evidence = $tx->fetch(PDO::FETCH_ASSOC);
            if (!is_array($evidence) || strtoupper((string) ($evidence['STATE'] ?? '')) !== 'ACTIVE'
                || strtoupper(str_replace(' ', '-', (string) ($evidence['ISOLATION_LEVEL'] ?? ''))) !== 'REPEATABLE-READ') {
                throw new DomainException('UC091 WEB transaction is not active REPEATABLE READ');
            }
            // The performance_schema probe must be a unique, complete server-side row.
            // PDO fetch(false) may also indicate an error; never treat a broken
            // transaction-evidence read as a clean end of results.
            if ($tx->fetch(PDO::FETCH_ASSOC) !== false || $tx->errorCode() !== '00000') {
                throw new DomainException('UC091 WEB transaction evidence is ambiguous or incomplete');
            }
        }
        $phase = 'WEB_GROUP_QUOTE';
        $stmt = $web->prepare('SELECT q.REQUEST_KEY, q.SNAPSHOT_SHA256, q.SNAPSHOT_JSON, q.ACCEPTANCE_TOKEN_SHA256, a.PAYLOAD_SHA256 '
            . 'FROM uc091_group_quote_snapshot AS q '
            . 'INNER JOIN group_enrollment_attempts AS a '
            . 'ON a.IDPAG=q.IDPAG AND a.REQUEST_KEY=q.REQUEST_KEY '
            . 'WHERE q.IDPAG=? AND q.REVISION=1 LIMIT 2' . ($ownedSnapshot ? '' : ' FOR SHARE'));
        if (!$stmt || !$stmt->execute([$idpag])) {
            throw new DomainException('UC091 accepted quote read unavailable');
        }
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || !is_string($row['REQUEST_KEY'] ?? null)
            || preg_match('/^[a-f0-9]{32}$/D', $row['REQUEST_KEY']) !== 1
            || !is_string($row['SNAPSHOT_JSON'] ?? null)
            || !is_string($row['SNAPSHOT_SHA256'] ?? null)) {
            throw new DomainException('UC091 accepted quote is absent or malformed');
        }
        // Even if the intended migration has (IDPAG, REVISION) as PK,
        // fail closed if an incorrect schema/join returns multiple rows.
        // With PDO in silent mode a failed fetch can also return false.
        if ($stmt->fetch(PDO::FETCH_ASSOC) !== false || $stmt->errorCode() !== '00000') {
            throw new DomainException('UC091 accepted quote query is ambiguous or incomplete');
        }
        if ($ownedSnapshot) $stmt->closeCursor();
        // The writer preserves a SHA256 *reference* to the first verified HMAC
        // commercial acceptance. It is not customer identity or fiscal consent.
        $acceptanceDigest = $row['ACCEPTANCE_TOKEN_SHA256'] ?? null;
        if (!is_string($acceptanceDigest)
            || preg_match('/^[a-f0-9]{64}$/D', $acceptanceDigest) !== 1) {
            throw new DomainException('UC091 missing commercial acceptance audit reference');
        }
        $journalHash = hash('sha256', $idpag . '|' . $row['REQUEST_KEY'] . '|' . $row['SNAPSHOT_JSON']);
        if (!hash_equals($journalHash, $row['SNAPSHOT_SHA256'])) {
            throw new DomainException('UC091 accepted quote custody fingerprint mismatch');
        }
        try {
            $quote = json_decode($row['SNAPSHOT_JSON'], true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new DomainException('UC091 accepted quote JSON malformed', 0, $e);
        }
        if (!is_array($quote)) {
            throw new DomainException('UC091 accepted quote is not an object');
        }
        $acceptedPayload = $quote['group_payload_sha256'] ?? null;
        $actualPayload = $row['PAYLOAD_SHA256'] ?? null;
        if (!is_string($acceptedPayload) || !is_string($actualPayload)
            || preg_match('/^[a-f0-9]{64}$/D', $acceptedPayload) !== 1
            || !hash_equals($actualPayload, $acceptedPayload)) {
            throw new DomainException('UC091 accepted members payload differs from enrollment journal');
        }
        $phase = 'WEB_GROUP_MEMBERS';
        $rows = $web->prepare('SELECT i.ID, i.IDPAG, i.CURS, i.`ANY`, i.MES, i.TIPUS_INSC, i.`INSC CURS`, i.A_PAGAR, i.PAGAMENT, c.ID_PREU '
            . 'FROM inscripcions AS i LEFT JOIN curs AS c '
            . 'ON c.CURS=i.CURS AND c.`ANY`=i.`ANY` AND c.MES=i.MES '
            . "WHERE i.IDPAG=? ORDER BY i.ID" . ($ownedSnapshot ? '' : ' FOR SHARE'));
        if (!$rows || !$rows->execute([$idpag])) {
            throw new DomainException('UC091 current group member read unavailable');
        }
        $items = [];
        while (($member = $rows->fetch(PDO::FETCH_ASSOC)) !== false) {
            if (!is_array($member) || count($items) >= 2000) {
                throw new DomainException('UC091 invalid group member set');
            }
            $line = $quote['participant'] ?? null;
            $id=(int)($member['ID']??0);
            $original=$line['TOTAL']??null;
            $actual=self::exactEnrollmentPrice($member['A_PAGAR']??null);
            $expected=$original;
            if($effective!==null){
                $e=$effective[$id]??null;
                if(!is_string($original)||!is_array($e)||!is_int($e['cap']??null)||!is_int($e['paid']??null)
                    ||$e['paid']<0||$e['cap']<$e['paid']||$e['cap']>\Prisma\Sif\Domain\DecimalAmount::cents($original)
                    ||self::exactEnrollmentPrice($member['PAGAMENT']??null)!==\Prisma\Sif\Domain\DecimalAmount::format($e['paid']))
                    throw new DomainException('UC091 effective obligation differs from locked fiscal proof');
                $expected=\Prisma\Sif\Domain\DecimalAmount::format($e['cap']);
            }
            if (!is_array($line)
                || ($member['TIPUS_INSC'] ?? null) !== 'G'
                || !in_array((string) ($member['INSC CURS'] ?? ''), ['0','1','M'], true)
                || $actual !== $expected) {
                throw new DomainException('UC091 group enrollment amount, kind or state mismatches accepted quote');
            }
            $items[] = [
                'inscription' => [
                    'ID' => $member['ID'] ?? null, 'IDPAG' => $member['IDPAG'] ?? null,
                    'CURS' => $member['CURS'] ?? null, 'ANY' => $member['ANY'] ?? null,
                    'MES' => $member['MES'] ?? null,
                    'IMPORT_BASE' => $line['IMPORT_BASE'] ?? null,
                    'DESC_IMPORT' => $line['DESC_IMPORT'] ?? null,
                    'TOTAL' => $original,
                ],
                'course' => ['ID_PREU' => $member['ID_PREU'] ?? null],
            ];
        }
        // A PDO fetch() === false is not sufficient evidence of clean EOF:
        // check SQLSTATE before certifying the full enrollment set.
        if ($rows->errorCode() !== '00000') {
            throw new DomainException('UC091 current group member read ended with a database error');
        }
        if ($ownedSnapshot) $rows->closeCursor();
        if($effective!==null&&count($effective)!==count($items))throw new DomainException('UC091 effective scope incomplete');
        $commercial = Uc091FrozenGroupQuoteContract::verifyCommercial(
            $quote, $items, $idpag
        );
        return ['quote' => $quote, 'scope' => $commercial, 'items' => $items,
            'acceptance_token_sha256' => $acceptanceDigest];
    }
    private static function exactEnrollmentPrice(mixed $raw): string
    {
        if (!is_string($raw) && !is_int($raw)) {
            throw new DomainException('UC091 real enrollment amount missing or non-exact');
        }
        $value = (string) $raw;
        if (preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $value) !== 1) {
            throw new DomainException('UC091 real enrollment amount invalid');
        }
        [$euros, $cents] = array_pad(explode('.', $value, 2), 2, '');
        return $euros . '.' . str_pad($cents, 2, '0');
    }

}
