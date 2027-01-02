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

    /** @return array{methods:list<string>,legacy:list<string>,bank?:string} */
    public static function selection(string $value): array
    {
        if (trim($value) === '' || strlen($value) > 400 || preg_match('//u', $value) !== 1
            || preg_match('/[\x00-\x1f\x7f]/', $value)) {
            throw new \InvalidArgumentException('Invalid payment method selector');
        }
        $value = trim($value);
        $upper = strtoupper(strtr($value, ['è'=>'e','È'=>'E','é'=>'e','É'=>'E','ó'=>'o','Ó'=>'O']));
        return match ($upper) {
            'TPV', 'REDSYS' => ['methods'=>['REDSYS'], 'legacy'=>['TPV','REDSYS']],
            'TRANSFERENCIA' => ['methods'=>['TRANSFERENCIA'], 'legacy'=>['Transferència','TRANSFERENCIA','Caixa','BBVA']],
            'MANUAL' => ['methods'=>['MANUAL'], 'legacy'=>['MANUAL']],
            'CAIXA' => ['methods'=>['TRANSFERENCIA','MANUAL'], 'legacy'=>['Caixa'], 'bank'=>'CAIXA'],
            'BBVA' => ['methods'=>['TRANSFERENCIA','MANUAL'], 'legacy'=>['BBVA'], 'bank'=>'BBVA'],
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

    /** Filter by recorded descriptive bank, never infer from a method alone. */
    private static function methodPredicate(array $selection): array
    {
        $params=$selection['methods'];
        $sql='p.METODE IN (' . self::marks(count($params)) . ')';
        if (isset($selection['bank'])) {
            $sql .= ' AND UPPER(TRIM(p.BANK_NAME)) = ?';
            $params[]=$selection['bank'];
        }
        return [$sql,$params];
    }

    private static function sifIds(PDO $db, array $selection, int $after, ?array $scope): array
    {
        if ($selection['methods'] === [] || $scope === []) return [];
        [$methodPredicate,$params]=self::methodPredicate($selection);
        $where = ' AND m.ID_INSC_DESTI > ?';
        $params[] = $after;
        if ($scope !== null) {
            $where .= ' AND m.ID_INSC_DESTI IN (' . self::marks(count($scope)) . ')';
            array_push($params, ...$scope);
        }
        // COMPENSATION is a distinct confirmed method, not a CHARGE or a
        // new external payment. Reversals/refunds never produce matches.
        // Require an explicit invoice allocation and line ownership (including
        // the canonical line-specific fact_rels alternative). A relation
        // never overrides a contradictory explicit line or another owner.
        $sql = "SELECT DISTINCT m.ID_INSC_DESTI AS enrollment_id
            FROM enrollment_fund_movement m JOIN payment_transaction p
              ON p.UUID_PAYMENT=m.UUID_PAYMENT
            WHERE " . $methodPredicate . "
              AND p.ESTAT='CONFIRMED' AND p.IMPORT>0 AND m.IMPORT>0
              AND COALESCE(m.ID_INSC_ORIGEN,0)=0
              AND EXISTS (SELECT 1 FROM payment_allocation a
                  WHERE a.UUID_PAYMENT=p.UUID_PAYMENT AND a.UUID_FACTURA=m.UUID_FACTURA
                    AND a.IMPORT_ASSIGNAT>0)
              AND EXISTS (SELECT 1 FROM factura_linia fl
                  WHERE fl.ID=m.ID_FACTURA_LINIA AND fl.UUID_FACTURA=m.UUID_FACTURA
                    AND ((fl.SOURCE_TYPE='INSCRIPCIO' AND fl.SOURCE_ID=m.ID_INSC_DESTI)
                      OR EXISTS (SELECT 1 FROM fact_rels lr
                        WHERE lr.UUID_FACTURA=m.UUID_FACTURA AND lr.ID_FACTURA_LINIA=fl.ID
                          AND lr.SOURCE_TYPE='INSCRIPCIO' AND lr.SOURCE_ID=m.ID_INSC_DESTI))
                    AND (COALESCE(fl.SOURCE_TYPE,'')<>'INSCRIPCIO' OR COALESCE(fl.SOURCE_ID,0)=m.ID_INSC_DESTI)
                    AND NOT EXISTS (SELECT 1 FROM fact_rels conflict_rel
                      WHERE conflict_rel.UUID_FACTURA=m.UUID_FACTURA AND conflict_rel.ID_FACTURA_LINIA=fl.ID
                        AND conflict_rel.SOURCE_TYPE='INSCRIPCIO' AND COALESCE(conflict_rel.SOURCE_ID,0)<>m.ID_INSC_DESTI))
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
    private static function assertAttributedCoverage(PDO $db,array $selection,?array $scope): void
    {
        if ($selection['methods']===[] || $scope===[]) return;
        [$methodPredicate,$params]=self::methodPredicate($selection);
        $relScope=' AND r.SOURCE_ID>0';
        $lineScope=' AND l.SOURCE_ID>0';
        if ($scope!==null) {
            $relScope .= ' AND r.SOURCE_ID IN (' . self::marks(count($scope)) . ')';
            $lineScope .= ' AND l.SOURCE_ID IN (' . self::marks(count($scope)) . ')';
            array_push($params,...$scope,...$scope);
        }
        $sql="SELECT 1 AS unresolved FROM payment_transaction p
            JOIN payment_allocation a ON a.UUID_PAYMENT=p.UUID_PAYMENT
            WHERE " . $methodPredicate . "
              AND p.ESTAT='CONFIRMED' AND p.IMPORT>0 AND a.IMPORT_ASSIGNAT>0
              AND ((p.TIPUS_MOVIMENT='CHARGE' AND p.METODE<>'COMPENSACIO')
                OR (p.TIPUS_MOVIMENT='COMPENSATION' AND p.METODE='COMPENSACIO'))
              AND (
                COALESCE((SELECT SUM(a2.IMPORT_ASSIGNAT) FROM payment_allocation a2
                    WHERE a2.UUID_PAYMENT=p.UUID_PAYMENT),0) <> p.IMPORT
                OR EXISTS (SELECT 1 FROM payment_allocation a2
                    WHERE a2.UUID_PAYMENT=p.UUID_PAYMENT AND a2.IMPORT_ASSIGNAT<=0)
                OR COALESCE((SELECT SUM(m.IMPORT) FROM enrollment_fund_movement m
                    WHERE m.UUID_PAYMENT=p.UUID_PAYMENT AND m.UUID_FACTURA=a.UUID_FACTURA
                      AND ((p.TIPUS_MOVIMENT='CHARGE' AND m.MOVEMENT_TYPE='EXTERNAL_ALLOCATION')
                        OR (p.TIPUS_MOVIMENT='COMPENSATION' AND m.MOVEMENT_TYPE='COMPENSATION_ALLOCATION'))),0)
                    <> (SELECT SUM(a3.IMPORT_ASSIGNAT) FROM payment_allocation a3
                        WHERE a3.UUID_PAYMENT=p.UUID_PAYMENT AND a3.UUID_FACTURA=a.UUID_FACTURA)
                OR EXISTS (SELECT 1 FROM enrollment_fund_movement m
                    LEFT JOIN factura_linia fl ON fl.ID=m.ID_FACTURA_LINIA
                    WHERE m.UUID_PAYMENT=p.UUID_PAYMENT AND m.UUID_FACTURA=a.UUID_FACTURA
                      AND m.MOVEMENT_TYPE IN ('EXTERNAL_ALLOCATION','COMPENSATION_ALLOCATION')
                      AND (m.ID_INSC_DESTI IS NULL OR m.ID_INSC_DESTI<=0
                        OR COALESCE(m.ID_INSC_ORIGEN,0)<>0 OR m.IMPORT<=0
                        OR (p.TIPUS_MOVIMENT='CHARGE' AND m.MOVEMENT_TYPE<>'EXTERNAL_ALLOCATION')
                        OR (p.TIPUS_MOVIMENT='COMPENSATION' AND m.MOVEMENT_TYPE<>'COMPENSATION_ALLOCATION')
                        OR fl.ID IS NULL OR fl.UUID_FACTURA<>a.UUID_FACTURA
                        OR (NOT (COALESCE(fl.SOURCE_TYPE,'')='INSCRIPCIO'
                              AND COALESCE(fl.SOURCE_ID,0)=m.ID_INSC_DESTI)
                            AND NOT EXISTS (SELECT 1 FROM fact_rels lr
                                WHERE lr.UUID_FACTURA=a.UUID_FACTURA
                                  AND lr.ID_FACTURA_LINIA=fl.ID
                                  AND lr.SOURCE_TYPE='INSCRIPCIO'
                                  AND lr.SOURCE_ID=m.ID_INSC_DESTI))
                        OR (COALESCE(fl.SOURCE_TYPE,'')='INSCRIPCIO'
                            AND COALESCE(fl.SOURCE_ID,0)<>m.ID_INSC_DESTI)
                        OR EXISTS (SELECT 1 FROM fact_rels conflict_rel
                            WHERE conflict_rel.UUID_FACTURA=m.UUID_FACTURA AND conflict_rel.ID_FACTURA_LINIA=fl.ID
                              AND conflict_rel.SOURCE_TYPE='INSCRIPCIO'
                              AND COALESCE(conflict_rel.SOURCE_ID,0)<>m.ID_INSC_DESTI)))
                OR EXISTS (SELECT 1 FROM enrollment_fund_movement m
                    WHERE m.UUID_PAYMENT=p.UUID_PAYMENT
                      AND m.MOVEMENT_TYPE IN ('EXTERNAL_ALLOCATION','COMPENSATION_ALLOCATION')
                      AND NOT EXISTS (SELECT 1 FROM payment_allocation a4
                        WHERE a4.UUID_PAYMENT=p.UUID_PAYMENT AND a4.UUID_FACTURA=m.UUID_FACTURA))
              )
              AND (EXISTS (SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=a.UUID_FACTURA
                    AND r.SOURCE_TYPE='INSCRIPCIO'" . $relScope . ")
                OR EXISTS (SELECT 1 FROM factura_linia l WHERE l.UUID_FACTURA=a.UUID_FACTURA
                    AND l.SOURCE_TYPE='INSCRIPCIO'" . $lineScope . ")) LIMIT 1";
        if (self::rows($db,$sql,$params)!==[]) {
            throw new \DomainException('Confirmed enrollment payment requires attribution reconciliation');
        }
    }

    /**
     * A direct orphan lot is an explicit enrollment clue but never positive
     * evidence. IDPAG identifies a commercial group, not the recipient.
     * It is used here exclusively to signal unresolved attribution.
     */
    private static function assertUnassignedCoverage(PDO $sif,PDO $web,array $selection,?array $scope): void
    {
        if ($selection['methods']===[] || $scope===[]) return;
        [$methodPredicate,$params]=self::methodPredicate($selection);
        $confirmed=" AND p.ESTAT='CONFIRMED' AND p.IMPORT>0
            AND ((p.TIPUS_MOVIMENT='CHARGE' AND p.METODE<>'COMPENSACIO')
              OR (p.TIPUS_MOVIMENT='COMPENSATION' AND p.METODE='COMPENSACIO'))";
        $orphanParams=$params;
        $lotScope='';
        if ($scope!==null) {
            $lotScope=' AND m.ID_INSC_DESTI IN (' . self::marks(count($scope)) . ')';
            array_push($orphanParams,...$scope);
        }
        $orphanSql="SELECT 1 AS unresolved FROM enrollment_fund_movement m
            JOIN payment_transaction p ON p.UUID_PAYMENT=m.UUID_PAYMENT
            WHERE " . $methodPredicate . $confirmed . "
              AND m.ID_INSC_DESTI>0
              AND m.MOVEMENT_TYPE IN ('EXTERNAL_ALLOCATION','COMPENSATION_ALLOCATION')
              AND (NOT EXISTS (SELECT 1 FROM payment_allocation a
                WHERE a.UUID_PAYMENT=p.UUID_PAYMENT AND a.UUID_FACTURA=m.UUID_FACTURA
                  AND a.IMPORT_ASSIGNAT>0)
                OR m.IMPORT<=0 OR COALESCE(m.ID_INSC_ORIGEN,0)<>0
                OR (p.TIPUS_MOVIMENT='CHARGE' AND m.MOVEMENT_TYPE<>'EXTERNAL_ALLOCATION')
                OR (p.TIPUS_MOVIMENT='COMPENSATION' AND m.MOVEMENT_TYPE<>'COMPENSATION_ALLOCATION')
                OR NOT EXISTS (SELECT 1 FROM factura_linia fl
                    WHERE fl.ID=m.ID_FACTURA_LINIA AND fl.UUID_FACTURA=m.UUID_FACTURA
                      AND ((fl.SOURCE_TYPE='INSCRIPCIO' AND fl.SOURCE_ID=m.ID_INSC_DESTI)
                        OR EXISTS (SELECT 1 FROM fact_rels lr WHERE lr.UUID_FACTURA=m.UUID_FACTURA
                            AND lr.ID_FACTURA_LINIA=fl.ID AND lr.SOURCE_TYPE='INSCRIPCIO'
                            AND lr.SOURCE_ID=m.ID_INSC_DESTI))
                      AND (COALESCE(fl.SOURCE_TYPE,'')<>'INSCRIPCIO' OR COALESCE(fl.SOURCE_ID,0)=m.ID_INSC_DESTI)
                      AND NOT EXISTS (SELECT 1 FROM fact_rels conflict_rel
                        WHERE conflict_rel.UUID_FACTURA=m.UUID_FACTURA AND conflict_rel.ID_FACTURA_LINIA=fl.ID
                          AND conflict_rel.SOURCE_TYPE='INSCRIPCIO' AND COALESCE(conflict_rel.SOURCE_ID,0)<>m.ID_INSC_DESTI)))" . $lotScope . ' LIMIT 1';
        if (self::rows($sif,$orphanSql,$orphanParams)!==[])
            throw new \DomainException('Invalid or orphan enrollment payment attribution');

        // IDPAG is solely a diagnostic clue: positive invoice allocations
        // without complete destination-specific funding evidence (including
        // commercial PACK/GRUP-only documents) must not disappear as no match.
        $missing=" FROM payment_transaction p WHERE " . $methodPredicate . $confirmed . "
            AND p.IDPAG>0 AND (
                COALESCE((SELECT SUM(a.IMPORT_ASSIGNAT) FROM payment_allocation a
                    WHERE a.UUID_PAYMENT=p.UUID_PAYMENT),0)<>p.IMPORT
                OR EXISTS (SELECT 1 FROM payment_allocation a
                    WHERE a.UUID_PAYMENT=p.UUID_PAYMENT AND a.IMPORT_ASSIGNAT<=0)
                OR EXISTS (SELECT 1 FROM payment_allocation a
                    WHERE a.UUID_PAYMENT=p.UUID_PAYMENT AND a.IMPORT_ASSIGNAT>0
                    AND COALESCE((SELECT SUM(m.IMPORT) FROM enrollment_fund_movement m
                        WHERE m.UUID_PAYMENT=p.UUID_PAYMENT AND m.UUID_FACTURA=a.UUID_FACTURA
                          AND m.ID_INSC_DESTI>0 AND m.IMPORT>0
                          AND COALESCE(m.ID_INSC_ORIGEN,0)=0
                          AND ((p.TIPUS_MOVIMENT='CHARGE' AND m.MOVEMENT_TYPE='EXTERNAL_ALLOCATION')
                            OR (p.TIPUS_MOVIMENT='COMPENSATION' AND m.MOVEMENT_TYPE='COMPENSATION_ALLOCATION'))
                          AND EXISTS (SELECT 1 FROM factura_linia fl
                            WHERE fl.ID=m.ID_FACTURA_LINIA AND fl.UUID_FACTURA=m.UUID_FACTURA
                              AND ((fl.SOURCE_TYPE='INSCRIPCIO' AND fl.SOURCE_ID=m.ID_INSC_DESTI)
                                OR EXISTS (SELECT 1 FROM fact_rels lr WHERE lr.UUID_FACTURA=m.UUID_FACTURA
                                  AND lr.ID_FACTURA_LINIA=fl.ID AND lr.SOURCE_TYPE='INSCRIPCIO'
                                  AND lr.SOURCE_ID=m.ID_INSC_DESTI))
                              AND (COALESCE(fl.SOURCE_TYPE,'')<>'INSCRIPCIO' OR COALESCE(fl.SOURCE_ID,0)=m.ID_INSC_DESTI)
                              AND NOT EXISTS (SELECT 1 FROM fact_rels conflict_rel
                                WHERE conflict_rel.UUID_FACTURA=m.UUID_FACTURA AND conflict_rel.ID_FACTURA_LINIA=fl.ID
                                  AND conflict_rel.SOURCE_TYPE='INSCRIPCIO'
                                  AND COALESCE(conflict_rel.SOURCE_ID,0)<>m.ID_INSC_DESTI))),0)
                        <> (SELECT SUM(a2.IMPORT_ASSIGNAT) FROM payment_allocation a2
                            WHERE a2.UUID_PAYMENT=p.UUID_PAYMENT AND a2.UUID_FACTURA=a.UUID_FACTURA))
            )";
        if ($scope!==null) {
            $groups=self::rows($web,'SELECT DISTINCT IDPAG AS group_id FROM inscripcions
                WHERE IDPAG>0 AND ID IN (' . self::marks(count($scope)) . ')',$scope);
            $ids=[];
            foreach ($groups as $group) $ids[]=self::positiveId($group['group_id']??null);
            if ($ids!==[] && self::rows($sif,'SELECT 1 AS unresolved' . $missing
                . ' AND p.IDPAG IN (' . self::marks(count($ids)) . ') LIMIT 1',[...$params,...$ids])!==[])
                throw new \DomainException('Confirmed receipt without attributable allocation requires reconciliation');
            return;
        }

        // Scan only groups with unresolved confirmed receipts, not all WEB
        // students. A gift or other product with no WEB enrollment is not
        // sufficient to declare an academic search incomplete.
        $cursor=0;
        do {
            $groups=self::rows($sif,'SELECT DISTINCT p.IDPAG AS group_id' . $missing
                . ' AND p.IDPAG>? ORDER BY p.IDPAG LIMIT ' . self::BATCH,[...$params,$cursor]);
            $ids=[];
            foreach ($groups as $group) $ids[]=self::positiveId($group['group_id']??null);
            if ($ids===[]) break;
            if (self::rows($web,'SELECT 1 AS unresolved FROM inscripcions
                WHERE IDPAG IN (' . self::marks(count($ids)) . ') LIMIT 1',$ids)!==[])
                throw new \DomainException('Confirmed receipt without attributable allocation requires reconciliation');
            $next=max($ids);
            if ($next<=$cursor) throw new \RuntimeException('Invalid unresolved receipt cursor');
            $cursor=$next;
        } while (count($ids)===self::BATCH);
    }

    /** WEB owns the enrollment and family size; GESTIO owns original receipts
     * and their immutable relationship snapshot. No cross-schema grants.
     * Batches are bounded; more than one WEB member is never positive evidence. */
    private static function historyRows(PDO $web, callable $history, array $methods, array $ids, ?string &$stage): array
    {
        if ($ids===[]) return [];
        $stage='PAYMENT_METHOD_READ_LEGACY_WEB_SCOPE';
        $rows=self::rows($web,'SELECT i.ID AS enrollment_id,i.FACTURA_RELACIONADA AS group_id,
            (SELECT COUNT(*) FROM inscripcions g WHERE g.FACTURA_RELACIONADA=i.FACTURA_RELACIONADA) AS enrollment_count
            FROM inscripcions i WHERE i.ID IN ('.self::marks(count($ids)).')',$ids);
        $seen=[];$groups=[];
        foreach ($rows as $row) {
            $id=self::positiveId($row['enrollment_id']??null);
            if (!in_array($id,$ids,true)||isset($seen[$id])||!array_key_exists('group_id',$row))
                throw new \RuntimeException('Enrollment receipt identity ambiguous');
            $seen[$id]=true;
            $group=$row['group_id'];
            if ($group===null || $group===0 || $group==='0') continue;
            $group=self::positiveId($group);
            $count=self::positiveId($row['enrollment_count']??null);
            $groups[$group][]=[$id,$count];
        }
        // Scope disappeared during the read; never treat it as a negative method.
        if (count($seen)!==count($ids)) throw new \DomainException('Enrollment receipt scope changed');
        if (!$groups) return [];
        $stage='PAYMENT_METHOD_READ_GESTIO_CONNECTION';
        $db=$history();
        if (!$db instanceof PDO || $db===$web) throw new \RuntimeException('GESTIO reader unavailable');
        $keys=array_keys($groups);
        $stage='PAYMENT_METHOD_READ_GESTIO_RECEIPTS';
        $receipts=self::rows($db,"SELECT f.id AS legacy_id,f.tipus AS series,f.`any` AS invoice_year,
            f.ordre AS seq,f.num AS number,f.entitat AS entity,f.factura_relacionada AS group_id
            FROM factures f WHERE f.factura_relacionada IN (".self::marks(count($keys)).")
            AND f.tipus='A' AND f.import>0 AND f.data_pagament>'1000-01-01'
            AND f.forma_pagament IN (".self::marks(count($methods)).')',[...$keys,...$methods]);
        $result=[];
        foreach($receipts as $receipt){
            $group=self::positiveId($receipt['group_id']??null);
            if (!isset($groups[$group])) throw new \RuntimeException('Unscoped historical receipt');
            // No relation snapshot is required when no original receipt exists.
            $stage='PAYMENT_METHOD_READ_GESTIO_RELATIONS';
            $links=self::rows($db,"SELECT COUNT(*) AS links,
                COUNT(CASE WHEN ESTAT IN ('generada','no_generada') THEN 1 END) AS old_links
                FROM legacy_facts_rels_snapshot WHERE FACTURA_RELACIONADA=? AND TIPUS=? AND `ANY`=? AND ORDRE=? AND ENTITAT=?",
                [$group,$receipt['series'],$receipt['invoice_year'],$receipt['seq'],$receipt['entity']]);
            if (count($links)!==1) throw new \RuntimeException('Historical receipt links unavailable');
            foreach($groups[$group] as [$id,$count]) $result[]=$receipt+$links[0]+['enrollment_id'=>$id,'group_enrollments'=>$count];
        }
        // Guard changed WEB family/identity during the independent history read.
        $stage='PAYMENT_METHOD_READ_LEGACY_WEB_RECHECK';
        $again=self::rows($web,'SELECT i.ID AS enrollment_id,i.FACTURA_RELACIONADA AS group_id,
            (SELECT COUNT(*) FROM inscripcions g WHERE g.FACTURA_RELACIONADA=i.FACTURA_RELACIONADA) AS enrollment_count
            FROM inscripcions i WHERE i.ID IN ('.self::marks(count($ids)).')',$ids);
        $sort=static function(array $v):array {usort($v,static fn($a,$b)=>(int)$a['enrollment_id']<=>(int)$b['enrollment_id']);return $v;};
        if ($sort($rows)!==$sort($again)) throw new \DomainException('Enrollment receipt scope changed');
        return $result;
    }

    /** Normalize only the documented AYYYY/sequence legacy identity. */
    public static function documentIdentity(array $row): array
    {
        try {
            $legacy = self::positiveId($row['legacy_id'] ?? null);
            $year = self::positiveId($row['invoice_year'] ?? null);
            $seq = self::positiveId($row['seq'] ?? null);
            self::positiveId($row['group_id'] ?? null);
        } catch (\RuntimeException $error) {
            // The query succeeded but the historical identity is invalid.
            // This requires reconciliation, not an apparently retryable 503.
            throw new \DomainException('Unresolved legacy payment document identity',0,$error);
        }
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

    /** A migrated fiscal document is not a migrated payment. */
    public static function canUseOriginalReceipt(array $row,array $evidence): bool
    {
        return (int)($evidence['registered_payments']??-1)===0
            && (int)($evidence['enrollment_count']??0)===1
            && (int)($evidence['inconsistent_lines']??-1)===0
            && (int)($evidence['enrollment_id']??0)>0
            && (int)$evidence['enrollment_id']===(int)($row['enrollment_id']??0)
            && (int)($row['group_enrollments']??0)===1
            && (int)($row['links']??0)>0
            && (int)$row['links']===(int)($row['old_links']??-1);
    }

    /** @return array{matches:list<int>,next_after:?int} */
    public function read(PDO $sif, PDO $web, string $value, int $after, ?array $scope, ?callable $withdrawalHistory = null, ?string &$stage = null): array
    {
        // Fixed server-side stages only. Never include SQL, IDs or data.
        $stage='PAYMENT_METHOD_READ_INPUT';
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

        if ($withdrawalHistory===null) throw new \RuntimeException('GESTIO historical reader required');
        // A global search pages WEB candidates, not matches. This is bounded
        // and never assumes that the payment document tables live in WEB.
        $stage='PAYMENT_METHOD_READ_UNASSIGNED';
        self::assertUnassignedCoverage($sif,$web,$selection,$scope);
        $stage='PAYMENT_METHOD_READ_ATTRIBUTION';
        self::assertAttributedCoverage($sif,$selection,$scope);
        $stage='PAYMENT_METHOD_READ_WEB_CANDIDATES';
        $ids=$scope===null
            ? self::ids(self::rows($web,'SELECT ID AS enrollment_id FROM inscripcions WHERE ID>? ORDER BY ID LIMIT '.self::BATCH,[$after]))
            : self::ids(self::rows($web,'SELECT ID AS enrollment_id FROM inscripcions WHERE ID IN ('.self::marks(count($scope)).')',$scope));
        $next=$scope===null && count($ids)===self::BATCH ? end($ids) : null;
        if ($ids===[]) return ['matches'=>[],'next_after'=>null];
        $stage='PAYMENT_METHOD_READ_SIF_MATCHES';
        $sifMatches=self::sifIds($sif,$selection,$after,$ids);
        $matches=array_fill_keys(array_values(array_intersect($sifMatches,$ids)),true);
        // No need to decide a legacy duplicate where the same selected
        // method already has confirmed destination-specific SIF evidence.
        $remaining=array_values(array_diff($ids,array_keys($matches)));
        $legacy=self::historyRows($web,$withdrawalHistory,$selection['legacy'],$remaining,$stage);

        // Query SIF by canonical document identity or durable historical
        // source claim in bounded batches. Missing direct payment evidence
        // alone NEVER permits fallback to an invoice. UC011 migrates fiscal
        // documents, not necessarily their original receipts.
        foreach (array_chunk($legacy,self::BATCH) as $batch) {
            $stage='PAYMENT_METHOD_READ_LEGACY_IDENTITY';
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
            $stage='PAYMENT_METHOD_READ_SIF_DOCUMENT_IDENTITY';
            $fiscal = self::rows($sif,
                "SELECT ANY_FACT AS invoice_year, NUM_SEQ AS seq, UUID_FACTURA AS uuid,
                    ESTAT_FACTURA AS invoice_status, ESTAT_AEAT AS aeat_status
                    FROM factura WHERE TIPUS_SERIE='A' AND (ANY_FACT,NUM_SEQ) IN (" . $tupleMarks . ')',
                $tupleParams);
            $owned = [];
            foreach ($fiscal as $row) $owned[$row['invoice_year'] . ':' . $row['seq']] = $row;
            $sourceIds = array_values($legacyIds);
            $stage='PAYMENT_METHOD_READ_SIF_HISTORICAL_CLAIM';
            $claims = self::rows($sif,
                "SELECT SOURCE_ID AS legacy_id, UUID_FACTURA AS uuid FROM historical_invoice_legacy_coverage
                  WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND SOURCE_ID IN (" . self::marks(count($sourceIds)) . ')'
                . " UNION SELECT SOURCE_ID AS legacy_id, UUID_FACTURA AS uuid FROM fact_rels
                  WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND SOURCE_ID IN (" . self::marks(count($sourceIds)) . ')',
                [...$sourceIds,...$sourceIds]);
            $migrated = [];
            foreach ($claims as $claim) {
                $id=self::positiveId($claim['legacy_id'] ?? null);
                $uuid=(string)($claim['uuid']??'');
                if ($uuid==='' || (isset($migrated[$id]) && $migrated[$id]!==$uuid))
                    throw new \DomainException('Conflicting historical source claims');
                $migrated[$id]=$uuid;
            }
            $uuids=array_values(array_unique(array_values($migrated)));
            $historicEvidence=[];
            if ($uuids!==[]) {
                $stage='PAYMENT_METHOD_READ_SIF_HISTORICAL_EVIDENCE';
                $historicRows=self::rows($sif,
                    "SELECT f.UUID_FACTURA AS uuid,
                        (SELECT COUNT(*) FROM payment_allocation pa JOIN payment_transaction p
                          ON p.UUID_PAYMENT=pa.UUID_PAYMENT WHERE pa.UUID_FACTURA=f.UUID_FACTURA
                          AND p.ESTAT='CONFIRMED' AND p.TIPUS_MOVIMENT IN ('CHARGE','COMPENSATION')) AS registered_payments,
                        (SELECT COUNT(DISTINCT r.SOURCE_ID) FROM fact_rels r
                          WHERE r.UUID_FACTURA=f.UUID_FACTURA AND r.SOURCE_TYPE='INSCRIPCIO'
                          AND r.SOURCE_ID>0) AS enrollment_count,
                        (SELECT MIN(r.SOURCE_ID) FROM fact_rels r
                          WHERE r.UUID_FACTURA=f.UUID_FACTURA AND r.SOURCE_TYPE='INSCRIPCIO'
                          AND r.SOURCE_ID>0) AS enrollment_id,
                        (SELECT COUNT(*) FROM factura_linia fl WHERE fl.UUID_FACTURA=f.UUID_FACTURA
                          AND fl.SOURCE_TYPE='INSCRIPCIO' AND (fl.SOURCE_ID IS NULL OR fl.SOURCE_ID<=0
                            OR NOT EXISTS (SELECT 1 FROM fact_rels r WHERE r.UUID_FACTURA=f.UUID_FACTURA
                              AND r.SOURCE_TYPE='INSCRIPCIO' AND r.SOURCE_ID=fl.SOURCE_ID))) AS inconsistent_lines
                     FROM factura f WHERE f.UUID_FACTURA IN (" . self::marks(count($uuids)) . ')',
                    $uuids);
                foreach ($historicRows as $evidence) $historicEvidence[$evidence['uuid']]=$evidence;
            }
            $stage='PAYMENT_METHOD_READ_RECONCILE';
            foreach ($documents as [$row,$id,$key]) {
                $owner=$owned[$key]??null;
                $claim=$migrated[$id]??null;
                if ($owner!==null || $claim!==null) {
                    if ($claim===null) {
                        // Current SIF invoice is not legacy payment evidence.
                        if (($owner['invoice_status']??null)==='HISTORICAL'
                            || ($owner['aeat_status']??null)==='NO_VERIFACTU')
                            throw new \DomainException('Historical invoice lacks matching source claim');
                        continue;
                    }
                    $evidence=$historicEvidence[$claim]??null;
                    if ($owner===null || $owner['uuid']!==$claim
                        || $owner['invoice_status']!=='HISTORICAL' || $owner['aeat_status']!=='NO_VERIFACTU'
                        || !is_array($evidence)) {
                        throw new \DomainException('Historical invoice identity requires reconciliation');
                    }
                    // UC011 preserves the invoice without importing a method.
                    // Keep the original receipt only if no payment has been
                    // registered against it and its enrollment is unambiguous.
                    // A mixed history cannot be inferred or silently dropped.
                    if (!self::canUseOriginalReceipt($row,$evidence))
                        throw new \DomainException('Historical receipt attribution requires reconciliation');
                }
                // Absence of SIF identity is not sufficient. Require
                // original matching GESTIO links and no VeriFactu/unknown state.
                if ((int)$row['group_enrollments'] !== 1 || (int)$row['links'] < 1
                    || (int)$row['links'] !== (int)$row['old_links']) {
                    throw new \DomainException('Unresolved original GESTIO payment evidence');
                }
                $matches[self::positiveId($row['enrollment_id'])] = true;
            }
        }
        $result = array_keys($matches);
        sort($result,SORT_NUMERIC);
        $stage='PAYMENT_METHOD_READ_COMPLETE';
        return ['matches'=>$result,'next_after'=>$next];
    }
}
