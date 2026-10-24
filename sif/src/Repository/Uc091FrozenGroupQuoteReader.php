<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

use DomainException;
use PDO;
use Prisma\Sif\Service\Uc091FrozenGroupQuoteContract;

/** Read the accepted UC-091 commercial quote from the authoritative WEB DB.
 * Caller must have authenticated this connection and started a transaction.
 * This does not create, confirm or reconcile a bank charge/invoice.
 */
final class Uc091FrozenGroupQuoteReader
{
    public function read(PDO $web, int $idpag, string $requested, string $paidBefore, string $sourceId): array
    {
        if ($idpag < 1 || !$web->inTransaction()) {
            throw new DomainException('UC091 requires a WEB transaction and positive IDPAG');
        }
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
        $stmt = $web->prepare('SELECT q.REQUEST_KEY, q.SNAPSHOT_SHA256, q.SNAPSHOT_JSON '
            . 'FROM uc091_group_quote_snapshot AS q '
            . 'INNER JOIN group_enrollment_attempts AS a '
            . 'ON a.IDPAG=q.IDPAG AND a.REQUEST_KEY=q.REQUEST_KEY '
            . 'WHERE q.IDPAG=? AND q.REVISION=1 FOR SHARE');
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
        $rows = $web->prepare('SELECT i.ID, i.IDPAG, i.CURS, i.`ANY`, i.MES, c.ID_PREU '
            . 'FROM inscripcions AS i INNER JOIN curs AS c '
            . 'ON c.CURS=i.CURS AND c.`ANY`=i.`ANY` AND c.MES=i.MES '
            . "WHERE i.IDPAG=? AND i.TIPUS_INSC='G' "
            . "AND i.`INSC CURS` IN ('0','1','M') ORDER BY i.ID FOR SHARE");
        if (!$rows || !$rows->execute([$idpag])) {
            throw new DomainException('UC091 current group member read unavailable');
        }
        $items = [];
        while (($member = $rows->fetch(PDO::FETCH_ASSOC)) !== false) {
            if (!is_array($member) || count($items) >= 2000) {
                throw new DomainException('UC091 invalid group member set');
            }
            $line = $quote['participant'] ?? null;
            if (!is_array($line)) {
                throw new DomainException('UC091 missing frozen unit price');
            }
            $items[] = [
                'inscription' => [
                    'ID' => $member['ID'] ?? null, 'IDPAG' => $member['IDPAG'] ?? null,
                    'CURS' => $member['CURS'] ?? null, 'ANY' => $member['ANY'] ?? null,
                    'MES' => $member['MES'] ?? null,
                    'IMPORT_BASE' => $line['IMPORT_BASE'] ?? null,
                    'DESC_IMPORT' => $line['DESC_IMPORT'] ?? null,
                    'TOTAL' => $line['TOTAL'] ?? null,
                ],
                'course' => ['ID_PREU' => $member['ID_PREU'] ?? null],
            ];
        }
        $verified = Uc091FrozenGroupQuoteContract::verify(
            $quote, $items, $idpag, $requested, $paidBefore, $sourceId
        );
        return ['quote' => $quote, 'scope' => $verified];
    }
}
