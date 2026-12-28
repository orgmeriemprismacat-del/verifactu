<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/** Resolve UC-047's actual edition parents, including redeemed gift sources. */
final class Cur010SummaryWriteScope
{
    /** An unredeemed gift has no edition; never coerce malformed USAT to zero. */
    public static function giftEnrollment(mixed $raw): ?int
    {
        if ($raw === null || $raw === '' || $raw === '0' || $raw === 0) return null;
        if ((!is_string($raw) && !is_int($raw)) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string)$raw)
            || (int)$raw > 2147483647)
            throw SifException::conflict('CUR010 invalid UC-047 gift enrollment');
        return (int)$raw;
    }

    private static function giftLinks(PDO $web, array $giftIds): array
    {
        $links = [];
        foreach ($giftIds as $id) {
            $stmt = $web->prepare('SELECT ID, USAT FROM regal WHERE ID = ? LIMIT 2'
                . ($web->inTransaction() ? ' FOR UPDATE' : ''));
            if (!$stmt || !$stmt->execute([$id]))
                throw SifException::unavailable('CUR010 UC-047 gift link unavailable');
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows) !== 1 || (string)($rows[0]['ID'] ?? '') !== (string)$id
                || !array_key_exists('USAT', $rows[0]))
                throw SifException::conflict('CUR010 UC-047 gift source changed');
            $links[$id] = self::giftEnrollment($rows[0]['USAT']);
        }
        return $links;
    }

    /** Inputs are normalized UC-047 targets; native recovery proves fiscal ownership. */
    public static function run(PDO $sif, PDO $web, array $relations, callable $project): array
    {
        if (!Cur010ProjectionScope::requested()) return $project(static function (): void {});
        ManualLinkedRuntime::assertCoherentFence();
        if ($sif === $web || $sif->inTransaction() || $web->inTransaction()
            || !$relations || count($relations) > 2000)
            throw SifException::conflict('CUR010 invalid UC-047 projection scope');
        $pair = Cur010ProjectionScope::pair($sif, $web);
        $giftIds = [];
        $ids = [];
        foreach ($relations as $r) {
            $id = $r['source_id'];
            if (!is_int($id) || $id < 1 || $id > 2147483647)
                throw SifException::conflict('CUR010 invalid UC-047 source');
            if ($r['source_type'] === 'INSCRIPCIO') $ids[$id] = $id;
            elseif ($r['source_type'] === 'REGAL') $giftIds[$id] = $id;
            else throw SifException::conflict('CUR010 invalid UC-047 source type');
        }
        sort($giftIds, SORT_NUMERIC);
        $links = self::giftLinks($web, $giftIds);
        foreach ($links as $id) if ($id !== null) $ids[$id] = $id;
        $owned = static function (\Closure $editionCheckpoint) use ($sif, $web, $pair, $giftIds, $links, $project): array {
            $checkpoint = static function () use ($sif, $web, $pair, $giftIds, $links, $editionCheckpoint): void {
                $editionCheckpoint();
                if (!ManualLinkedRuntime::fenceEnabled() || Cur010ProjectionScope::pair($sif, $web) !== $pair)
                    throw SifException::unavailable('CUR010 UC-047 sessions changed');
                if (self::giftLinks($web, $giftIds) !== $links)
                    throw SifException::conflict('CUR010 UC-047 gift enrollment changed; recover original projection');
            };
            $checkpoint();
            $result = $project($checkpoint);
            $checkpoint();
            return $result;
        };
        // Unredeemed gifts cannot be assigned a fictitious edition. Their
        // physical gift rows are locked and checked again inside WEB commit.
        return $ids === []
            ? $owned(static function (): void {})
            : Cur010ProjectionScope::run($sif, $web, array_values($ids), $owned);
    }
}
