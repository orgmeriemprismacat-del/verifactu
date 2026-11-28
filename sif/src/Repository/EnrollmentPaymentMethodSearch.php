<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

use PDO;

/**
 * Transitional #2005 search. Only positive attributed movements and verified
 * original WEB invoice history; never infer a method from a new invoice.
 * Global mode pages candidates, not matches, to keep sparse results correct.
 */
final class EnrollmentPaymentMethodSearch
{
    public const BATCH = 500;

    /** @return array{methods:list<string>,legacy:list<string>} */
    public static function selection(string $value): array
    {
        $value = trim($value);
        if ($value === '' || strlen($value) > 400 || preg_match('//u', $value) !== 1
            || preg_match('/[\x00-\x1f\x7f]/', $value)) {
            throw new \InvalidArgumentException('Invalid payment method selector');
        }
        $upper = strtoupper(strtr($value, ['è'=>'e','È'=>'E','é'=>'e','É'=>'E','ó'=>'o','Ó'=>'O']));
        return match ($upper) {
            'TPV', 'REDSYS' => ['methods'=>['REDSYS'], 'legacy'=>['TPV','REDSYS']],
            'TRANSFERENCIA' => ['methods'=>['TRANSFERENCIA'], 'legacy'=>['Transferència','TRANSFERENCIA','Caixa','BBVA']],
            'MANUAL' => ['methods'=>['MANUAL'], 'legacy'=>['MANUAL']],
            'COMPENSACIO' => ['methods'=>['COMPENSACIO'], 'legacy'=>['Compensació','COMPENSACIO']],
            default => ['methods'=>[], 'legacy'=>[$value]],
        };
    }

    private static function marks(int $n): string
    {
        return implode(',', array_fill(0, $n, '?'));
    }

    private static function rows(PDO $db, string $sql, array $params): array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt instanceof \PDOStatement || !$stmt->execute($params)) {
            throw new \RuntimeException('Payment method query unavailable');
        }
        try {
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if ($stmt->errorCode() !== '00000') throw new \RuntimeException('Incomplete payment method query');
            return $rows;
        } finally {
            $stmt->closeCursor();
        }
    }

    public static function positiveId(mixed $id): int
    {
        if ((!is_int($id) && !is_string($id))
            || filter_var($id, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>2147483647]]) === false) {
            throw new \RuntimeException('Invalid enrollment/document identity');
        }
        return (int) $id;
    }

    /** @return list<int> */
    private static function ids(array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) $ids[self::positiveId($row['enrollment_id'] ?? null)] = true;
        $result = array_keys($ids);
        sort($result, SORT_NUMERIC);
        return $result;
    }

    private static function sifIds(PDO $db, array $methods, int $after, ?array $scope): array
    {
        if ($methods === [] || $scope === []) return [];
        $params = $methods;
        $where = ' AND m.ID_INSC_DESTI > ?';
        $params[] = $after;
        if ($scope !== null) {
            $where .= ' AND m.ID_INSC_DESTI IN (' . self::marks(count($scope)) . ')';
            array_push($params, ...$scope);
        }
        // COMPENSATION is a distinct confirmed method, not a CHARGE or a
        // new external payment. Reversals/refunds never produce matches.
        $sql = "SELECT DISTINCT m.ID_INSC_DESTI AS enrollment_id
            FROM enrollment_fund_movement m JOIN payment_transaction p
              ON p.UUID_PAYMENT=m.UUID_PAYMENT
            WHERE p.METODE IN (" . self::marks(count($methods)) . ")
              AND p.ESTAT='CONFIRMED' AND p.IMPORT>0 AND m.IMPORT>0
              AND ((p.TIPUS_MOVIMENT='CHARGE' AND m.MOVEMENT_TYPE='EXTERNAL_ALLOCATION'
                    AND p.METODE <> 'COMPENSACIO')
                OR (p.TIPUS_MOVIMENT='COMPENSATION' AND m.MOVEMENT_TYPE='COMPENSATION_ALLOCATION'
                    AND p.METODE='COMPENSACIO'))" . $where
            . ' ORDER BY m.ID_INSC_DESTI LIMIT ' . self::BATCH;
        return self::ids(self::rows($db, $sql, $params));
    }

    /**
     * Invoice allocations and relations are used only to detect uncertainty.
     * They must NEVER become evidence of an individual student's payment.
     * A confirmed payment allocated to an enrollment invoice but lacking any
     * explicit fund movement requires reconciliation, not a false empty search.
     */
    private static function assertAttributedCoverage(PDO $db,array $methods,?array $scope): void
    {
        if ($methods===[] || $scope===[]) return;
        $params=$methods;
        $relScope=' AND r.SOURCE_ID>0';
        $lineScope=' AND l.SOURCE_ID>0';
        if ($scope!==null) {
            $relScope .= ' AND r.SOURCE_ID IN (' . self::marks(count($scope)) . ')';
            $lineScope .= ' AND l.SOURCE_ID IN (' . self::marks(count($scope)) . ')';
            array_push($params,...$scope,...$scope);
        }
        $sql="SELECT 1 AS unresolved FROM payment_transaction p
            JOIN payment_allocation a ON a.UUID_PAYMENT=p.UUID_PAYMENT
            WHERE p.METODE IN (" . self::marks(count($methods)) . ")
              AND p.ESTAT='CONFIRMED' AND p.IMPORT>0 AND a.IMPORT_ASSIGNAT>0
              AND ((p.TIPUS_MOVIMENT='CHARGE' AND p.METODE<>'COMPENSACIO')
                OR (p.TIPUS_MOVIMENT='COMPENSATION' AND p.METODE='COMPENSACIO'))
              AND NOT EXISTS (SELECT 1 FROM enrollment_fund_movement m
                WHERE m.UUID_PAYMENT=p.UUID_PAYMENT AND m.ID_INSC_DESTI>0 AND m.IMPORT>0
                  AND ((p.TIPUS_MOVIMENT='CHARGE' AND m.MOVEMENT_TYPE='EXTERNAL_ALLOCATION')
                    OR (p.TIPUS_MOVIMENT='COMPENSATION' AND m.MOVEMENT_TYPE='COMPENSATION_ALLOCATION')))
              AND (EXISTS (SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=a.UUID_FACTURA
                    AND r.SOURCE_TYPE='INSCRIPCIO'" . $relScope . ")
                OR EXISTS (SELECT 1 FROM factura_linia l WHERE l.UUID_FACTURA=a.UUID_FACTURA
                    AND l.SOURCE_TYPE='INSCRIPCIO'" . $lineScope . ")) LIMIT 1";
        if (self::rows($db,$sql,$params)!==[]) {
            throw new \DomainException('Confirmed enrollment payment requires attribution reconciliation');
        }
    }

    private static function legacyBase(array $methods): string
    {
        // Positive original ordinary receipts only; an issued invoice alone
        // is not a payment and a rectification is not a new receipt.
        return " FROM inscripcions i JOIN factures f
            ON i.FACTURA_RELACIONADA=f.factura_relacionada
            WHERE f.forma_pagament IN (" . self::marks(count($methods)) . ")
              AND f.tipus='A' AND f.import>0 AND f.data_pagament>'1000-01-01'";
    }

    private static function legacyCandidates(PDO $web, array $methods, int $after): array
    {
        return self::ids(self::rows($web, 'SELECT DISTINCT i.ID AS enrollment_id'
            . self::legacyBase($methods) . ' AND i.ID>? ORDER BY i.ID LIMIT ' . self::BATCH,
            [...$methods,$after]));
    }

    /** Legacy document evidence, with original WEB identity and state. */
    private static function legacyRows(PDO $web, array $methods, array $ids): array
    {
        if ($ids === []) return [];
        // Exact identity; do not suppress a historic receipt merely because
        // a different fraction/group document was later issued in SIF.
        $sql = "SELECT DISTINCT i.ID AS enrollment_id, f.id AS legacy_id,
            f.tipus AS series, f.any AS invoice_year, f.ordre AS seq, f.num AS number,
            f.entitat AS entity, f.factura_relacionada AS group_id,
            (SELECT COUNT(*) FROM facts_rels l
              WHERE l.TIPUS=f.tipus AND l.ANY=f.any AND l.ORDRE=f.ordre
                AND l.ENTITAT=f.entitat AND l.FACTURA_RELACIONADA=f.factura_relacionada) AS links,
            (SELECT COUNT(*) FROM facts_rels l
              WHERE l.TIPUS=f.tipus AND l.ANY=f.any AND l.ORDRE=f.ordre
                AND l.ENTITAT=f.entitat AND l.FACTURA_RELACIONADA=f.factura_relacionada
                AND l.ESTAT IN ('generada','no_generada')) AS old_links"
            . self::legacyBase($methods) . ' AND i.ID IN (' . self::marks(count($ids)) . ')';
        return self::rows($web, $sql, [...$methods,...$ids]);
    }

    /** Normalize only the documented AYYYY/sequence legacy identity. */
    public static function documentIdentity(array $row): array
    {
        $legacy = self::positiveId($row['legacy_id'] ?? null);
        $year = self::positiveId($row['invoice_year'] ?? null);
        $seq = self::positiveId($row['seq'] ?? null);
        self::positiveId($row['group_id'] ?? null);
        $number = trim((string) ($row['number'] ?? ''));
        if (($row['series'] ?? null) !== 'A'
            || $year < 1900 || $year > 9999
            || preg_match('/^A([0-9]{4})\/0*([1-9][0-9]*)$/D', $number, $parts) !== 1
            || (int)$parts[1] !== $year || (int)$parts[2] !== $seq
            || trim((string)($row['entity'] ?? '')) === '') {
            throw new \DomainException('Unresolved legacy payment document identity');
        }
        return [$legacy,$year,$seq];
    }

    /** @return array{matches:list<int>,next_after:?int} */
    public function read(PDO $sif, PDO $web, string $value, int $after, ?array $scope): array
    {
        $selection = self::selection($value);
        if ($after < 0 || ($scope !== null && ($after !== 0 || !array_is_list($scope)
            || $scope === [] || count($scope) > self::BATCH))) {
            throw new \InvalidArgumentException('Invalid payment search page');
        }
        if ($scope !== null) {
            foreach ($scope as $id) {
                if (!is_int($id) || $id <= 0 || $id > 2147483647)
                    throw new \InvalidArgumentException('Invalid enrollment scope');
            }
            $scope = array_values(array_unique($scope, SORT_REGULAR));
        }

        self::assertAttributedCoverage($sif,$selection['methods'],$scope);
        $sifMatches = self::sifIds($sif,$selection['methods'],$after,$scope);
        if ($scope === null) {
            $ids = array_values(array_unique([...$sifMatches,...self::legacyCandidates($web,$selection['legacy'],$after)]));
            sort($ids,SORT_NUMERIC);
            $ids = array_slice($ids,0,self::BATCH);
            $next = count($ids) === self::BATCH ? end($ids) : null;
        } else {
            $ids = $scope;
            $next = null;
        }
        $matches = array_fill_keys(array_values(array_intersect($sifMatches,$ids)),true);
        // No need to decide a legacy duplicate where the same selected
        // method already has confirmed destination-specific SIF evidence.
        $remaining = array_values(array_diff($ids,array_keys($matches)));
        $legacy = self::legacyRows($web,$selection['legacy'],$remaining);

        // Query SIF by canonical document identity or durable historical
        // source claim in bounded batches. Missing direct payment evidence
        // alone NEVER permits fallback to an invoice.
        foreach (array_chunk($legacy,self::BATCH) as $batch) {
            $documents = [];
            $legacyIds = [];
            $pairs = [];
            foreach ($batch as $row) {
                [$id,$year,$seq] = self::documentIdentity($row);
                $legacyIds[$id] = $id;
                $pairs[$year . ':' . $seq] = [$year,$seq];
                $documents[] = [$row,$id,$year . ':' . $seq];
            }
            $tupleMarks = implode(',',array_fill(0,count($pairs),'(?,?)'));
            $tupleParams = [];
            foreach ($pairs as $pair) array_push($tupleParams,...$pair);
            $fiscal = self::rows($sif,
                "SELECT ANY_FACT AS invoice_year, NUM_SEQ AS seq FROM factura
                  WHERE TIPUS_SERIE='A' AND (ANY_FACT,NUM_SEQ) IN (" . $tupleMarks . ')',
                $tupleParams);
            $owned = [];
            foreach ($fiscal as $row) $owned[$row['invoice_year'] . ':' . $row['seq']] = true;
            $sourceIds = array_values($legacyIds);
            $claims = self::rows($sif,
                "SELECT SOURCE_ID AS legacy_id FROM historical_invoice_legacy_coverage
                  WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND SOURCE_ID IN (" . self::marks(count($sourceIds)) . ')'
                . " UNION SELECT SOURCE_ID AS legacy_id FROM fact_rels
                  WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND SOURCE_ID IN (" . self::marks(count($sourceIds)) . ')',
                [...$sourceIds,...$sourceIds]);
            $migrated = [];
            foreach ($claims as $claim) $migrated[self::positiveId($claim['legacy_id'] ?? null)] = true;
            foreach ($documents as [$row,$id,$key]) {
                if (isset($owned[$key]) || isset($migrated[$id])) continue;
                // Absence of SIF identity is not sufficient. Require
                // original matching WEB links and no VeriFactu/unknown state.
                if ((int)$row['links'] < 1 || (int)$row['links'] !== (int)$row['old_links']) {
                    throw new \DomainException('Unresolved original WEB payment evidence');
                }
                $matches[self::positiveId($row['enrollment_id'])] = true;
            }
        }
        $result = array_keys($matches);
        sort($result,SORT_NUMERIC);
        return ['matches'=>$result,'next_after'=>$next];
    }
}
