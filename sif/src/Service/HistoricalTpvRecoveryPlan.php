<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** FAC-001, DEV only: an explicit historical repair, not a live payment producer. */
final class HistoricalTpvRecoveryPlan
{
    /** Only rows with an unambiguous original order from the existing GESTIO reader. */
    public static function sourceRows(\PDO $history,array $ids):array
    {
        if ($ids===[]) return [];
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $sql=<<<'SQL'
SELECT g.id AS legacy_id, CAST(g.num_comanda AS CHAR) AS ds_order,
       g.data_pagament AS movement_date, CAST(g.import AS CHAR) AS amount
FROM gestio_dev.factures g
WHERE g.tipus='A' AND UPPER(TRIM(g.forma_pagament))='TPV'
  AND g.num_comanda>0 AND g.import>0 AND g.data_pagament IS NOT NULL
  AND g.data_pagament BETWEEN '2021-12-20 00:00:00' AND '2026-10-27 14:37:00'
  AND NOT EXISTS (SELECT 1 FROM gestio_dev.factures g2
                  WHERE g2.num_comanda=g.num_comanda AND g2.id<>g.id)
SQL;
        try {
            $q=$history->prepare($sql.' AND g.id IN ('.$marks.') ORDER BY g.id');
            $q->execute($ids);
            return $q->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\PDOException $e) {
            throw self::queryError('GESTIO_SOURCE',$e);
        }
    }

    /** Source rows are bound values, not SQL, and never written through the SIF account. */
    public static function sourceBinding(array $rows):array
    {
        $parts=[];$params=[];
        foreach ($rows as $r) {
            $id=(string)$r['legacy_id'];$order=(string)$r['ds_order'];$date=(string)$r['movement_date'];$amount=(string)$r['amount'];
            $parsed=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$date,new \DateTimeZone('Europe/Madrid'));
            if (!preg_match('/^[1-9][0-9]{0,9}$/D',$id)||!preg_match('/^[1-9][0-9]{0,9}$/D',$order)
                ||self::cents($amount)<=0||!$parsed||$parsed->format('Y-m-d H:i:s')!==$date
                ||$date<'2021-12-20 00:00:00'||$date>'2026-10-27 14:37:00')
                throw new \RuntimeException('INVALID_HISTORICAL_SOURCE_ROW');
            $parts[]='SELECT CAST(? AS UNSIGNED) AS id, CAST(? AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_unicode_ci AS num_comanda, CAST(? AS DATETIME) AS data_pagament, CAST(? AS DECIMAL(12,2)) AS import';
            array_push($params,$id,$order,$date,$amount);
        }
        return [implode(' UNION ALL ',$parts),$params];
    }

    /** Use one explicit case-insensitive comparison collation without changing any stored data or schema. */
    public static function sifIdsSql(bool $rectified=false):string
    {
        $sql= <<<'SQL'
SELECT DISTINCT fr.SOURCE_ID
FROM sif_dev.fact_rels fr JOIN sif_dev.factura f ON f.UUID_FACTURA=CONVERT(fr.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci
WHERE fr.SOURCE_TYPE='HISTORIC_WEB_FACTURES'
  AND f.ESTAT_FACTURA='HISTORICAL' AND f.ESTAT_AEAT='NO_VERIFACTU'
  AND f.ESTAT_COBRAMENT='UNKNOWN'
  AND f.TIPUS_SERIE<>'R' AND f.TIPUS_FACTURA NOT LIKE 'R%'
  AND NOT EXISTS (SELECT 1 FROM sif_dev.payment_allocation a WHERE a.UUID_FACTURA=CONVERT(f.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci)
SQL;
        if ($rectified) $sql.=" AND EXISTS (SELECT 1 FROM sif_dev.factura_rectificacio x WHERE x.UUID_FACTURA_RECTIFICADA=CONVERT(f.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci)";
        return $sql;
    }

    /** @return array{0:string,1:array} */
    public static function sifCandidateQuery(array $rows,bool $rectified=false):array
    {
        [$derived,$params]=self::sourceBinding($rows);
        $sql=<<<'SQL'
SELECT DISTINCT g.id AS legacy_id, CAST(g.num_comanda AS CHAR) AS ds_order,
       g.data_pagament AS movement_date, f.UUID_FACTURA AS uuid_factura,
       CAST(f.TOTAL AS CHAR) AS amount, f.DATA_PAGAMENT AS invoice_payment_date
FROM (__SOURCE_ROWS__) g
JOIN sif_dev.fact_rels fr
  ON fr.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND fr.SOURCE_ID=g.id
JOIN sif_dev.factura f ON f.UUID_FACTURA=CONVERT(fr.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci
WHERE 1=1
  AND f.TOTAL=g.import AND f.ESTAT_FACTURA='HISTORICAL'
  AND f.ESTAT_AEAT='NO_VERIFACTU' AND f.ESTAT_COBRAMENT='UNKNOWN'
  AND f.TIPUS_SERIE<>'R' AND f.TIPUS_FACTURA NOT LIKE 'R%'
  AND (f.DATA_PAGAMENT IS NULL OR DATE(f.DATA_PAGAMENT)=DATE(g.data_pagament))
  AND NOT EXISTS (SELECT 1 FROM sif_dev.fact_rels fr2
              WHERE fr2.SOURCE_TYPE='HISTORIC_WEB_FACTURES'
                AND ((fr2.SOURCE_ID=g.id AND fr2.UUID_FACTURA<>CONVERT(f.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci)
                  OR (fr2.UUID_FACTURA=CONVERT(f.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci AND
                 (fr2.SOURCE_ID IS NULL OR fr2.SOURCE_ID<>g.id))))
  AND NOT EXISTS (SELECT 1 FROM sif_dev.payment_allocation a WHERE a.UUID_FACTURA=CONVERT(f.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci)
  AND NOT EXISTS (SELECT 1 FROM sif_dev.factura_rectificacio x
              WHERE x.UUID_FACTURA_RECTIFICADA=CONVERT(f.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci OR x.UUID_FACTURA_RECTIFICATIVA=CONVERT(f.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci)
  AND NOT EXISTS (SELECT 1 FROM sif_dev.factura_registres x WHERE x.UUID_FACTURA=CONVERT(f.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci)
  AND NOT EXISTS (SELECT 1 FROM sif_dev.fiscal_queue x WHERE x.UUID_FACTURA=CONVERT(f.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci)
  AND NOT EXISTS (SELECT 1 FROM sif_dev.payment_transaction p
              WHERE (p.DS_ORDER REGEXP '^[0-9]+$' AND
                 CAST(TRIM(LEADING '0' FROM p.DS_ORDER) AS BINARY)=CAST(g.num_comanda AS BINARY))
                 OR p.IDEMPOTENCY_KEY=CONVERT(CONCAT('MIGRATION|GESTIO|TPV|',g.id,'|',CAST(g.num_comanda AS UNSIGNED)) USING utf8mb4) COLLATE utf8mb4_unicode_ci
                 OR ((p.DS_ORDER IS NULL OR p.DS_ORDER='') AND p.METODE='REDSYS'
                 AND p.TIPUS_MOVIMENT='CHARGE' AND p.IMPORT=g.import
                 AND p.DATA_MOVIMENT>=DATE(g.data_pagament)
                 AND p.DATA_MOVIMENT<DATE(g.data_pagament)+INTERVAL 1 DAY))
  AND NOT EXISTS (SELECT 1 FROM sif_dev.payment_external_receipt_claim c
              WHERE c.RECEIPT_TYPE='DS_ORDER' AND c.RECEIPT_VALUE REGEXP '^[0-9]+$'
                AND CAST(TRIM(LEADING '0' FROM c.RECEIPT_VALUE) AS BINARY)=CAST(g.num_comanda AS BINARY))
  AND NOT EXISTS (SELECT 1 FROM sif_dev.redsys_notifications n
              WHERE n.DS_ORDER REGEXP '^[0-9]+$'
                AND CAST(TRIM(LEADING '0' FROM n.DS_ORDER) AS BINARY)=CAST(g.num_comanda AS BINARY))
  AND NOT EXISTS (SELECT 1 FROM sif_dev.redsys_signed_callback_evidence n
              WHERE n.DS_ORDER REGEXP '^[0-9]+$'
                AND CAST(TRIM(LEADING '0' FROM n.DS_ORDER) AS BINARY)=CAST(g.num_comanda AS BINARY))
SQL;
        if ($rectified) {
            // One direct historical correction only. The original source must
            // predate it; no positive replacement or existing economic graph.
            $sql=str_replace('f.DATA_PAGAMENT AS invoice_payment_date','f.DATA_PAGAMENT AS invoice_payment_date, r.UUID_FACTURA AS rectification_uuid, rr.SOURCE_ID AS rectification_legacy_id, CAST(r.TOTAL AS CHAR) AS rectification_amount, r.DATA_PAGAMENT AS rectification_payment_date',$sql);
            $sql=str_replace('WHERE 1=1',<<<'RECT'
JOIN sif_dev.factura_rectificacio x ON x.UUID_FACTURA_RECTIFICADA=CONVERT(f.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci
JOIN sif_dev.factura r ON r.UUID_FACTURA=CONVERT(x.UUID_FACTURA_RECTIFICATIVA USING utf8mb4) COLLATE utf8mb4_unicode_ci
JOIN sif_dev.fact_rels rr ON rr.UUID_FACTURA=CONVERT(r.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci AND rr.SOURCE_TYPE='HISTORIC_WEB_FACTURES'
WHERE r.ESTAT_FACTURA='HISTORICAL' AND r.ESTAT_AEAT='NO_VERIFACTU'
  AND r.ESTAT_COBRAMENT='UNKNOWN' AND r.TIPUS_SERIE='R' AND r.TIPUS_FACTURA LIKE 'R%'
  AND r.TOTAL<0 AND -r.TOTAL<=f.TOTAL AND r.UUID_FACTURA<>f.UUID_FACTURA
  AND rr.SOURCE_ID<>g.id
  AND (SELECT COUNT(*) FROM sif_dev.factura_rectificacio x2 WHERE x2.UUID_FACTURA_RECTIFICADA=CONVERT(f.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci)=1
  AND (SELECT COUNT(*) FROM sif_dev.factura_rectificacio x2 WHERE x2.UUID_FACTURA_RECTIFICATIVA=CONVERT(r.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci)=1
  AND NOT EXISTS (SELECT 1 FROM sif_dev.factura_rectificacio x2 WHERE x2.UUID_FACTURA_RECTIFICADA=CONVERT(r.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci)
  AND NOT EXISTS (SELECT 1 FROM sif_dev.fact_rels rr2 WHERE rr2.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND
       ((rr2.UUID_FACTURA=CONVERT(r.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci AND (rr2.SOURCE_ID IS NULL OR rr2.SOURCE_ID<>rr.SOURCE_ID))
       OR (rr2.SOURCE_ID=rr.SOURCE_ID AND rr2.UUID_FACTURA<>CONVERT(r.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci)))
  AND NOT EXISTS (SELECT 1 FROM sif_dev.payment_allocation a WHERE a.UUID_FACTURA=CONVERT(r.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci)
  AND NOT EXISTS (SELECT 1 FROM sif_dev.factura_registres a WHERE a.UUID_FACTURA=CONVERT(r.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci)
  AND NOT EXISTS (SELECT 1 FROM sif_dev.fiscal_queue a WHERE a.UUID_FACTURA=CONVERT(r.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci)
RECT
            ,$sql);
            $sql=str_replace('WHERE x.UUID_FACTURA_RECTIFICADA=CONVERT(f.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci OR x.UUID_FACTURA_RECTIFICATIVA=CONVERT(f.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci)',
                'WHERE x.UUID_FACTURA_RECTIFICATIVA=CONVERT(f.UUID_FACTURA USING utf8mb4) COLLATE utf8mb4_unicode_ci)',$sql);
        }
        $sql=str_replace('__SOURCE_ROWS__',$derived,$sql).' ORDER BY g.id, f.UUID_FACTURA';
        return [$sql,$params];
    }

    /** Separate physical connections; the source is read-only, eligibility is rechecked in SIF. */
    public static function candidates(\PDO $db,\PDO $history,?int $id=null,bool $rectified=false,?callable $review=null):array
    {
        $idSql=self::sifIdsSql($rectified);
        if ($id===null) {
            try {
                $ids=array_values(array_filter($db->query($idSql)->fetchAll(\PDO::FETCH_COLUMN),
                    static fn($value):bool=>preg_match('/^[1-9][0-9]{0,9}$/D',(string)$value)===1));
            } catch (\PDOException $e) {throw self::queryError('SIF_INVOICE_IDS',$e);}
        } else $ids=[$id];
        $result=[];
        foreach (array_chunk($ids,100) as $chunk) {
            $rows=self::sourceRows($history,$chunk);
            if ($rows===[]) continue;
            [$sql,$params]=self::sifCandidateQuery($rows,$rectified);
            try {
                $q=$db->prepare($sql);
                $q->execute($params);
                $found=$q->fetchAll(\PDO::FETCH_ASSOC);
                $accepted=[];
                $reasons=[];
                foreach ($found as $r) {
                    if ($rectified) {
                        $proof=self::rectificationSource($history,$r);
                        if ($proof===null) { $reasons[(string)$r['legacy_id']]='RECTIFICATION_SOURCE_NOT_EXACT'; continue; }
                        $r['rectification_source_date']=$proof;
                    }
                    $result[]=$r;
                    $accepted[(string)$r['legacy_id']]=true;
                }
                if ($rectified && $review!==null) foreach ($rows as $source) {
                    $key=(string)$source['legacy_id'];
                    if (!isset($accepted[$key])) $review(['legacy_id'=>(int)$key,'ds_order'=>$source['ds_order'],'status'=>'REVIEW_ONLY','reason'=>$reasons[$key]??'FISCAL_GRAPH_OR_RECEIPT_NOT_UNAMBIGUOUS']);
                }
            } catch (\PDOException $e) {throw self::queryError('SIF_CANDIDATES',$e);}
        }
        return $result;
    }

    /** GESTIO R verifies fiscal lineage, not bank refund evidence. */
    public static function rectificationSource(\PDO $history,array $r):?string
    {
        $id=(string)($r['rectification_legacy_id']??'');
        if (!preg_match('/^[1-9][0-9]{0,9}$/D',$id)) return null;
        $q=$history->prepare("SELECT CAST(import AS CHAR) AS amount,data_pagament AS movement_date,num_comanda FROM gestio_dev.factures WHERE id=? AND tipus='R' AND UPPER(TRIM(forma_pagament))='TPV'");
        $q->execute([$id]); $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows)!==1) return null;
        $v=$rows[0]; $date=$v['movement_date'];
        if ((string)$v['amount']!==(string)$r['rectification_amount']
            || !is_string($date) || $date<=$r['movement_date']
            || ($r['rectification_payment_date']!==null && substr($date,0,10)!==substr($r['rectification_payment_date'],0,10))
            || ($v['num_comanda']!==null && (string)$v['num_comanda']!=='' && (string)$v['num_comanda']!=='0')) return null;
        return $date;
    }

    private static function queryError(string $stage,\PDOException $e):\RuntimeException
    {
        $state=(string)($e->errorInfo[0]??$e->getCode());
        $driver=(string)($e->errorInfo[1]??'0');
        if (!preg_match('/^[A-Z0-9]{5}$/D',$state)) $state='HY000';
        if (!ctype_digit($driver)) $driver='0';
        return new \RuntimeException('HISTORICAL_'.$stage.'_SQLSTATE_'.$state.'_MYSQL_'.$driver,0,$e);
    }

    /** Recheck the approved source immediately before committing SIF. */
    public static function assertSourceUnchanged(\PDO $history,int $id,array $payload):void
    {
        $rows=self::sourceRows($history,[$id]);
        if (count($rows)!==1
            || (string)$rows[0]['legacy_id']!==(string)$id
            || (string)$rows[0]['ds_order']!==$payload['ds_order']
            || (string)$rows[0]['movement_date']!==$payload['movement_date']
            || (string)$rows[0]['amount']!==$payload['amount'])
            throw new \RuntimeException('LEGACY_CHANGED');
    }

    /** The payload is exactly the one passed to the canonical v2 hash validator. */
    public static function payload(array $r): array
    {
        $id = (string)($r['legacy_id'] ?? '');
        $order = (string)($r['ds_order'] ?? '');
        $uuid = strtolower((string)($r['uuid_factura'] ?? ''));
        $amount = (string)($r['amount'] ?? '');
        $date = (string)($r['movement_date'] ?? '');
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $date, new \DateTimeZone('Europe/Madrid'));
        if (!preg_match('/^[1-9][0-9]{0,9}$/D', $id)
            || !preg_match('/^[1-9][0-9]{0,9}$/D', $order)
            || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $uuid)
            || self::cents($amount)<=0 || !$parsed || $parsed->format('Y-m-d H:i:s')!==$date
            || $date<'2021-12-20 00:00:00' || $date>'2026-10-27 14:37:00') {
            throw new \RuntimeException('Historical candidate has invalid identity, amount or date');
        }
        return [
            'idempotency_key'=>'MIGRATION|GESTIO|TPV|'.$id.'|'.$order,
            'movement_type'=>'CHARGE',
            'method'=>'REDSYS',
            'source_channel'=>'MIGRATION',
            'amount'=>$amount,
            'movement_date'=>$date,
            'ds_order'=>$order,
            'notes'=>'Historical TPV recovery from gestio_dev.factures ID '.$id,
            'allocations'=>[['uuid_factura'=>$uuid,'amount'=>$amount,'allocation_type'=>'INVOICE_PAYMENT']],
        ];
    }

    public static function cents(string $amount): int
    {
        if (!preg_match('/^([0-9]{1,10})\.([0-9]{2})$/D',$amount,$m))
            throw new \RuntimeException('Expected exact decimal amount');
        return (int)$m[1]*100+(int)$m[2];
    }

    public static function manifest(array $rows,bool $rectified=false): array
    {
        $items=[]; $orders=[]; $invoices=[]; $total=0;
        foreach ($rows as $r) {
            $p=self::payload($r);
            $id=(int)$r['legacy_id']; $order=$p['ds_order']; $uuid=$p['allocations'][0]['uuid_factura'];
            if (isset($items[$id])||isset($orders[$order])||isset($invoices[$uuid]))
                throw new \RuntimeException('Non-unique candidate identity');
            $orders[$order]=true; $invoices[$uuid]=true;
            $items[$id]=['payload'=>$p,'original_payment_date'=>$r['invoice_payment_date']??null];
            if ($rectified) {
                $ru=strtolower((string)($r['rectification_uuid']??''));
                $ri=(string)($r['rectification_legacy_id']??'');
                $ra=(string)($r['rectification_amount']??'');
                $rd=$r['rectification_source_date']??null;
                $rp=$r['rectification_payment_date']??null;
                if (!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$ru)||$ru===$uuid
                    || !preg_match('/^[1-9][0-9]{0,9}$/D',$ri)||$ri===(string)$id
                    || !str_starts_with($ra,'-')||self::cents(substr($ra,1))<=0||self::cents(substr($ra,1))>self::cents($p['amount'])
                    || !is_string($rd)||!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D',$rd)||$rd<=$p['movement_date']
                    || ($rp!==null&&!is_string($rp))) throw new \RuntimeException('INVALID_RECTIFICATION_CONTEXT');
                $items[$id]['rectification']=['rectification_uuid'=>$ru,'rectification_legacy_id'=>$ri,'rectification_amount'=>$ra,
                    'rectification_payment_date'=>$rp,'rectification_source_date'=>$rd];
            }
            $total+=self::cents($p['amount']);
        }
        ksort($items,SORT_NUMERIC);
        // This is a fixed audited DEV repair. A larger or later set requires
        // a separately reviewed manifest, not an unrestricted new migration.
        if (count($items)>($rectified?335:1519) || $total>($rectified?2856200:13014852))
            throw new \RuntimeException('Candidate set exceeds approved audit ceiling');
        return ['count'=>count($items),'amount_cents'=>$total,
            'sha256'=>hash('sha256',json_encode($items,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)),
            'items'=>$items];
    }
}


