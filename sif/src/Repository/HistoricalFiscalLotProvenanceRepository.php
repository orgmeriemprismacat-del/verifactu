<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

use PDO;
use PDOStatement;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualLinkedSettlementPolicy as Money;

/** Exact source-lot identity without changing the original monetary movement.
 * Only provenance-aware lifecycle readers opt into the logical projection.
 * Mutations always reference the real movement and an optional fiscal line. */
final class HistoricalFiscalLotProvenanceRepository
{
    public static function lotUuid(string $movement,int $line):string
    {
        if(!HistoricalFundFiscalLinkRepository::uuid($movement)||$line<=0)
            throw SifException::conflict('Invalid historical source lot identity');
        $h=hash('sha256','HISTORICAL_FISCAL_LOT|'.$movement.'|'.$line);
        return substr($h,0,8).'-'.substr($h,8,4).'-5'.substr($h,13,3).'-8'.substr($h,17,3).'-'.substr($h,20,12);
    }

    public static function installed(PDO $db):bool
    {
        $q=$db->query("SELECT TABLE_NAME FROM information_schema.VIEWS WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME IN ('enrollment_fund_movement_logical_lot','enrollment_fund_provenance_logical_lot')");
        if(!$q)throw SifException::unavailable('Historical logical funds schema unavailable');
        $names=$q->fetchAll(PDO::FETCH_COLUMN);sort($names,SORT_STRING);
        if($names===[])return false;
        if($names!==['enrollment_fund_movement_logical_lot','enrollment_fund_provenance_logical_lot']
            ||!HistoricalFundFiscalLinkRepository::sliceInstalled($db))
            throw SifException::unavailable('Incomplete logical fiscal lot schema');
        return true;
    }

    public static function assertInstalled(PDO $db):void
    {
        if(!self::installed($db))throw SifException::unavailable('Historical fiscal lot provenance migration required');
    }

    /** Explicit opt-in; never rewrite a write or an unrelated query. */
    public static function sql(PDO $db,string $sql):string
    {
        if(!preg_match('/^\s*SELECT\b/i',$sql)
            ||!preg_match('/\benrollment_fund_movement(?:_provenance)?\b/',$sql))return $sql;
        if(self::installed($db))return preg_replace(
            ['/\benrollment_fund_movement_provenance\b/','/\benrollment_fund_movement\b/'],
            ['enrollment_fund_provenance_logical_lot','enrollment_fund_movement_logical_lot'],$sql);
        return preg_replace('/\benrollment_fund_movement\b/',HistoricalFundFiscalLinkRepository::source($db),$sql);
    }

    public static function prepareRead(PDO $db,string $sql):PDOStatement|false
    {
        return $db->prepare(self::sql($db,$sql));
    }

    /** Preserve pre-migration journal fingerprints for ordinary lots. */
    public static function stableRow(array $row):array
    {
        if(array_key_exists('SOURCE_FISCAL_LINE_ID',$row)&&$row['SOURCE_FISCAL_LINE_ID']===null){
            unset($row['SOURCE_FISCAL_LINE_ID']);
            if(($row['ORIGINAL_UUID_MOVEMENT']??null)===($row['UUID_MOVEMENT']??null))unset($row['ORIGINAL_UUID_MOVEMENT']);
            if(($row['ORIGINAL_UUID_SOURCE_MOVEMENT']??null)===($row['UUID_SOURCE_MOVEMENT']??null))unset($row['ORIGINAL_UUID_SOURCE_MOVEMENT']);
        }
        return $row;
    }

    /** A UNION view does not lock the underlying ledger. Keep the economic
     * source rows and active provenance locked before looking at logical lots. */
    public static function lockEnrollment(PDO $db,int $id):void
    {
        if(!$db->inTransaction())throw SifException::conflict('Historical source lots require a transaction');
        $q=$db->prepare('SELECT UUID_MOVEMENT FROM enrollment_fund_movement
            WHERE ID_INSC_DESTI=? OR ID_INSC_ORIGEN=? ORDER BY ID FOR UPDATE');
        $q->execute([$id,$id]);$q->fetchAll(PDO::FETCH_COLUMN);
        if(!self::installed($db)){
            HistoricalFundFiscalLinkRepository::assertNoSplitOrigin($db,$id);
            return;
        }
        // The metadata must conserve the physical receipt and cannot hide a prior reversal.
        $q=$db->prepare("SELECT m.UUID_MOVEMENT FROM enrollment_fund_movement m
            WHERE m.ID_INSC_DESTI=? AND EXISTS (SELECT 1 FROM historical_fund_fiscal_slice s WHERE s.UUID_MOVEMENT=m.UUID_MOVEMENT)
            AND (m.MOVEMENT_TYPE<>'EXTERNAL_ALLOCATION' OR m.CURRENCY<>'EUR'
                OR m.IMPORT<>(SELECT SUM(s.IMPORT) FROM historical_fund_fiscal_slice s WHERE s.UUID_MOVEMENT=m.UUID_MOVEMENT)
                OR EXISTS (SELECT 1 FROM enrollment_fund_movement r WHERE r.MOVEMENT_TYPE='REVERSAL' AND r.REVERSES_UUID_MOVEMENT=m.UUID_MOVEMENT))
            LIMIT 1 FOR UPDATE");
        $q->execute([$id]);
        if($q->fetchColumn()!==false)throw SifException::conflict('Historical fiscal lot does not conserve its original receipt');
        // Old/incomplete provenance must not disappear behind the view.
        $q=$db->prepare("SELECT p.ID FROM enrollment_fund_movement_provenance p
            JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=p.UUID_SOURCE_MOVEMENT
            WHERE m.ID_INSC_DESTI=? AND p.SOURCE_FISCAL_LINE_ID IS NULL
            AND EXISTS (SELECT 1 FROM historical_fund_fiscal_slice s WHERE s.UUID_MOVEMENT=m.UUID_MOVEMENT)
            LIMIT 1 FOR UPDATE");
        $q->execute([$id]);
        if($q->fetchColumn()!==false)throw SifException::conflict('Historical split source has unscoped provenance');
        $q=$db->prepare("SELECT p.ID FROM enrollment_fund_movement_provenance p
            JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=p.UUID_SOURCE_MOVEMENT
            WHERE m.ID_INSC_DESTI=? ORDER BY p.ID FOR UPDATE");
        $q->execute([$id]);$q->fetchAll(PDO::FETCH_COLUMN);
    }

    /** Add one exact logical edge. This translates a synthetic lot UUID only
     * inside the persistence boundary; a physical FK always stays physical. */
    public static function append(PDO $db,string $consumer,string $logical,string $amount,int $order):void
    {
        $n=Money::cents($amount);
        if(!$db->inTransaction()||$n<=0||$order<1||!HistoricalFundFiscalLinkRepository::uuid($consumer)
            ||!HistoricalFundFiscalLinkRepository::uuid($logical))
            throw SifException::conflict('Invalid exact fund consumption');
        $physical=$logical;$line=null;
        if(self::installed($db)){
            $q=$db->prepare('SELECT UUID_MOVEMENT,ID_FACTURA_LINIA,IMPORT FROM historical_fund_fiscal_slice WHERE UUID_LOT=?');
            $q->execute([$logical]);$slice=$q->fetch(PDO::FETCH_ASSOC);
            if($slice){
                $physical=$slice['UUID_MOVEMENT'];$line=(int)$slice['ID_FACTURA_LINIA'];
                if(self::lotUuid($physical,$line)!==$logical)throw SifException::conflict('Historical source identity changed');
                $q=$db->prepare("SELECT m.UUID_MOVEMENT FROM enrollment_fund_movement m
                    JOIN enrollment_fund_movement c ON c.UUID_MOVEMENT=?
                    JOIN historical_fund_fiscal_slice s ON s.UUID_MOVEMENT=m.UUID_MOVEMENT AND s.UUID_LOT=?
                    WHERE m.UUID_MOVEMENT=? AND m.MOVEMENT_TYPE='EXTERNAL_ALLOCATION'
                    AND c.MOVEMENT_TYPE IN ('REFUND_EXIT','INTERNAL_TRANSFER','CREDIT_CREATE','NON_RETURN_EXIT')
                    AND m.ID<c.ID AND m.ID_INSC_DESTI=c.ID_INSC_ORIGEN AND m.CURRENCY=c.CURRENCY
                    AND (c.MOVEMENT_TYPE<>'REFUND_EXIT' OR c.UUID_FACTURA=s.UUID_FACTURA)
                    AND (c.MOVEMENT_TYPE<>'CREDIT_CREATE' OR c.UUID_FACTURA IS NULL OR c.UUID_FACTURA=s.UUID_FACTURA)
                    AND (c.MOVEMENT_TYPE<>'INTERNAL_TRANSFER' OR c.SOURCE_UUID_FACTURA IS NULL OR c.SOURCE_UUID_FACTURA=s.UUID_FACTURA)
                    AND NOT EXISTS (SELECT 1 FROM enrollment_fund_movement r WHERE r.MOVEMENT_TYPE='REVERSAL' AND r.REVERSES_UUID_MOVEMENT=m.UUID_MOVEMENT)
                    FOR UPDATE");
                $q->execute([$consumer,$logical,$physical]);if($q->fetchColumn()!==$physical)throw SifException::conflict('Original fund movement unavailable in consumer scope');
                $q=$db->prepare("SELECT p.IMPORT FROM enrollment_fund_movement_provenance p
                    JOIN enrollment_fund_movement c ON c.UUID_MOVEMENT=p.UUID_MOVEMENT
                    WHERE p.UUID_SOURCE_MOVEMENT=? AND p.SOURCE_FISCAL_LINE_ID=? AND p.RELATION_TYPE='CONSUMES'
                    AND NOT EXISTS (SELECT 1 FROM enrollment_fund_movement r WHERE r.MOVEMENT_TYPE='REVERSAL'
                        AND r.REVERSES_UUID_MOVEMENT=c.UUID_MOVEMENT) ORDER BY p.ID FOR UPDATE");
                $q->execute([$physical,$line]);$used=0;
                foreach($q->fetchAll(PDO::FETCH_COLUMN) as $v)$used+=Money::cents($v);
                if($n>Money::cents($slice['IMPORT'])-$used)throw SifException::conflict('Historical fiscal source lot capacity exceeded');
            }else{
                $q=$db->prepare('SELECT UUID_MOVEMENT FROM historical_fund_fiscal_slice WHERE UUID_MOVEMENT=? LIMIT 1 FOR UPDATE');
                $q->execute([$physical]);if($q->fetchColumn()!==false)throw SifException::conflict('Split receipt requires an exact fiscal source lot');
            }
        }
        if($line===null){
            $q=$db->prepare('INSERT INTO enrollment_fund_movement_provenance
                (UUID_MOVEMENT,UUID_SOURCE_MOVEMENT,RELATION_TYPE,ORDRE,IMPORT) VALUES (?,?,?,?,?)');
            $args=[$consumer,$physical,'CONSUMES',$order,$amount];
        }else{
            $q=$db->prepare('INSERT INTO enrollment_fund_movement_provenance
                (UUID_MOVEMENT,UUID_SOURCE_MOVEMENT,RELATION_TYPE,ORDRE,IMPORT,SOURCE_FISCAL_LINE_ID) VALUES (?,?,?,?,?,?)');
            $args=[$consumer,$physical,'CONSUMES',$order,$amount,$line];
        }
        if(!$q->execute($args)||$q->rowCount()!==1)throw SifException::conflict('Exact source consumption was not persisted');
    }
}
