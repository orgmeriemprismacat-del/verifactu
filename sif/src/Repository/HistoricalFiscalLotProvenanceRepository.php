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

    /** New additive schema is optional until the explicit DEV migration.
     * Never assume that unscoped raw edges are visible as logical lots. */
    public static function consumptionScopeInstalled(PDO $db):bool
    {
        $q=$db->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
            AND TABLE_NAME='historical_fund_consumption_scope'");
        if(!$q)throw SifException::unavailable('Historical consumption reconciliation schema unavailable');
        return $q->fetchColumn()==='historical_fund_consumption_scope';
    }

    private static function rows(PDO $db,string $sql,array $args):array
    {return \Prisma\Sif\Service\RefundRegistrationSql::rows($db,$sql,$args);}

    /** Extract only scopes from the already closed graph of the selected
     * receipt; foreign roots and other receipts remain contextual. */
    public static function consumptionCandidates(?array $graph,string $payment,array $members):array
    {
        if($graph===null)return [];
        $out=[];$members=array_fill_keys(array_map('intval',$members),true);
        foreach($graph['edges'] as $edge){
            $line=$edge['CONTEXTUAL_SOURCE_FISCAL_LINE_ID']??null;
            if($line===null)continue;
            $root=$graph['roots'][$edge['UUID_SOURCE_MOVEMENT']]??null;
            if(!$root||$root['UUID_PAYMENT']!==$payment||!isset($members[(int)$root['ID_INSC_DESTI']]))continue;
            $id=(int)($edge['ID']??0);$physical=$edge['ORIGINAL_UUID_SOURCE_MOVEMENT']??null;
            $consumer=$edge['UUID_MOVEMENT'];$n=Money::cents($edge['IMPORT']);
            if($id<1||isset($out[$id])||!is_int($line)||$line<1
                ||$root['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'||$root['ID_FACTURA_LINIA']!=$line
                ||$root['ORIGINAL_UUID_MOVEMENT']!==$physical||!HistoricalFundFiscalLinkRepository::uuid($physical)
                ||!HistoricalFundFiscalLinkRepository::uuid($consumer)||$root['UUID_MOVEMENT']!==self::lotUuid($physical,$line)
                ||$n<=0||$n>Money::cents($root['IMPORT']))
                throw SifException::conflict('Invalid historical consumption candidate');
            $out[$id]=['provenance_id'=>$id,'source_movement'=>$physical,'consumer'=>$consumer,
                'invoice_line_id'=>$line,'invoice'=>$root['UUID_FACTURA'],'payment'=>$payment,
                'member'=>(int)$root['ID_INSC_DESTI'],'cents'=>$n,'logical_lot'=>$root['UUID_MOVEMENT']];
        }
        ksort($out,SORT_NUMERIC);return array_values($out);
    }

    private static function candidateHash(array $c):string
    {return \Prisma\Sif\Service\TransitionalCourseChangeEventBinding::digest($c);}

    /** This recheck is deliberately independent of the graph DTO. */
    private static function verifyCandidate(PDO $db,array $c):void
    {
        $raw=self::rows($db,'SELECT * FROM enrollment_fund_movement_provenance WHERE ID=? FOR UPDATE',[$c['provenance_id']]);
        $source=self::rows($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? FOR UPDATE',[$c['source_movement']]);
        $cons=self::rows($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? FOR UPDATE',[$c['consumer']]);
        $slice=self::rows($db,'SELECT * FROM historical_fund_fiscal_slice WHERE UUID_MOVEMENT=? ORDER BY ID_FACTURA_LINIA FOR UPDATE',[$c['source_movement']]);
        if(count($raw)!==1||count($source)!==1||count($cons)!==1||count($slice)<2||count($slice)>100)
            throw SifException::conflict('Historical consumption evidence changed');
        $p=$raw[0];$m=$source[0];$t=$cons[0];$matches=[];$gross=0;
        foreach($slice as $s){
            $n=Money::cents($s['IMPORT']);$gross+=$n;
            if($s['UUID_FACTURA']===$c['invoice'])$matches[]=$s;
        }
        if($p['UUID_MOVEMENT']!==$c['consumer']||$p['UUID_SOURCE_MOVEMENT']!==$c['source_movement']
            ||$p['RELATION_TYPE']!=='CONSUMES'||$p['SOURCE_FISCAL_LINE_ID']!==null||Money::cents($p['IMPORT'])!==$c['cents']
            ||$m['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'||$m['UUID_PAYMENT']!==$c['payment']
            ||$m['UUID_FACTURA']!==null||$m['ID_FACTURA_LINIA']!==null||$m['ID_INSC_ORIGEN']!==null||$m['UUID_CREDIT']!==null
            ||$m['REVERSES_UUID_MOVEMENT']!==null||$c['logical_lot']!==self::lotUuid($c['source_movement'],$c['invoice_line_id'])
            ||self::rows($db,"SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? LIMIT 1 FOR UPDATE",[$c['source_movement']])!==[]
            ||(int)$m['ID_INSC_DESTI']!==$c['member']||(int)$t['ID_INSC_ORIGEN']!==$c['member']
            ||(int)$m['ID']>=(int)$t['ID']||$m['CURRENCY']!=='EUR'||$t['CURRENCY']!=='EUR'
            ||$gross!==Money::cents($m['IMPORT'])||count($matches)!==1
            ||(int)$matches[0]['ID_FACTURA_LINIA']!==$c['invoice_line_id']||$matches[0]['UUID_LOT']!==$c['logical_lot']
            ||$c['cents']>Money::cents($matches[0]['IMPORT'])||$c['cents']>Money::cents($t['IMPORT'])
            ||\Prisma\Sif\Service\HistoricalCompensationFiscalAttribution::consumerInvoice($t)!==$c['invoice'])
            throw SifException::conflict('Historical consumption evidence changed');
    }

    /** Preview filters immutable previously certified scopes; no mutation. */
    public static function pendingConsumptionScopes(PDO $db,?array $graph,string $payment,array $members):array
    {
        $candidates=self::consumptionCandidates($graph,$payment,$members);
        if($candidates===[]||!self::consumptionScopeInstalled($db))return $candidates;
        $pending=[];
        foreach($candidates as $c){
            $rows=self::rows($db,'SELECT UUID_SOURCE_MOVEMENT,ID_FACTURA_LINIA,EVIDENCE_SHA256 FROM historical_fund_consumption_scope WHERE PROVENANCE_ID=?',[$c['provenance_id']]);
            if($rows===[]){$pending[]=$c;continue;}
            if(count($rows)!==1||$rows[0]['UUID_SOURCE_MOVEMENT']!==$c['source_movement']
                ||(int)$rows[0]['ID_FACTURA_LINIA']!==$c['invoice_line_id']||$rows[0]['EVIDENCE_SHA256']!==self::candidateHash($c))
                throw SifException::conflict('Historical consumption scope differs from recorded proof');
        }
        return $pending;
    }

    /** Only the locked, authorized historical command may call after the
     * exact closed graph / preview fingerprint has been revalidated. */
    public static function appendConsumptionScopes(PDO $db,string $command,array $scopes):void
    {
        if($scopes===[])return;
        if(!$db->inTransaction()||!HistoricalFundFiscalLinkRepository::uuid($command)
            ||!self::consumptionScopeInstalled($db)||count($scopes)>500)
            throw SifException::conflict('Historical consumption scope terminal unavailable');
        foreach($scopes as $c){
            self::verifyCandidate($db,$c);
            if(self::rows($db,'SELECT PROVENANCE_ID FROM historical_fund_consumption_scope WHERE PROVENANCE_ID=? FOR UPDATE',[$c['provenance_id']])!==[])
                throw SifException::conflict('Historical consumption already attributed');
            $q=$db->prepare('INSERT INTO historical_fund_consumption_scope
                (PROVENANCE_ID,UUID_SOURCE_MOVEMENT,ID_FACTURA_LINIA,COMMAND_ID,EVIDENCE_SHA256) VALUES (?,?,?,?,?)');
            if(!$q->execute([$c['provenance_id'],$c['source_movement'],$c['invoice_line_id'],$command,self::candidateHash($c)])||$q->rowCount()!==1)
                throw SifException::conflict('Historical consumption scope not persisted');
        }
        if(!self::committedConsumptionScopes($db,$command,$scopes))throw SifException::conflict('Historical consumption scope acknowledgement missing');
    }

    public static function committedConsumptionScopes(PDO $db,string $command,array $scopes):bool
    {
        if($scopes===[])return true;
        if(!self::consumptionScopeInstalled($db))return false;
        $rows=self::rows($db,'SELECT PROVENANCE_ID,UUID_SOURCE_MOVEMENT,ID_FACTURA_LINIA,EVIDENCE_SHA256 FROM historical_fund_consumption_scope WHERE COMMAND_ID=? ORDER BY PROVENANCE_ID',[$command]);
        if(count($rows)!==count($scopes))return false;
        foreach($scopes as $index=>$c){
            $r=$rows[$index];
            if((int)$r['PROVENANCE_ID']!==$c['provenance_id']||$r['UUID_SOURCE_MOVEMENT']!==$c['source_movement']
                ||(int)$r['ID_FACTURA_LINIA']!==$c['invoice_line_id']||$r['EVIDENCE_SHA256']!==self::candidateHash($c))return false;
            $logical=self::rows($db,'SELECT UUID_SOURCE_MOVEMENT,SOURCE_FISCAL_LINE_ID,IMPORT FROM enrollment_fund_provenance_logical_lot WHERE ID=?',[$c['provenance_id']]);
            if(count($logical)!==1||$logical[0]['UUID_SOURCE_MOVEMENT']!==$c['logical_lot']
                ||(int)$logical[0]['SOURCE_FISCAL_LINE_ID']!==$c['invoice_line_id']||Money::cents($logical[0]['IMPORT'])!==$c['cents'])return false;
        }
        return true;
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
                OR CAST(m.IMPORT AS DECIMAL(12,2))<>(SELECT SUM(s.IMPORT) FROM historical_fund_fiscal_slice s WHERE s.UUID_MOVEMENT=m.UUID_MOVEMENT)
                OR EXISTS (SELECT 1 FROM enrollment_fund_movement r WHERE r.MOVEMENT_TYPE='REVERSAL' AND r.REVERSES_UUID_MOVEMENT=m.UUID_MOVEMENT))
            LIMIT 1 FOR UPDATE");
        $q->execute([$id]);
        if($q->fetchColumn()!==false)throw SifException::conflict('Historical fiscal lot does not conserve its original receipt');
        // Old/incomplete provenance must not disappear behind the view.
        $sidecar=self::consumptionScopeInstalled($db);
        $scope=$sidecar?' AND NOT EXISTS (SELECT 1 FROM historical_fund_consumption_scope h WHERE h.PROVENANCE_ID=p.ID AND h.UUID_SOURCE_MOVEMENT=p.UUID_SOURCE_MOVEMENT)':'';
        $q=$db->prepare("SELECT p.ID FROM enrollment_fund_movement_provenance p
            JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=p.UUID_SOURCE_MOVEMENT
            WHERE m.ID_INSC_DESTI=? AND p.SOURCE_FISCAL_LINE_ID IS NULL
            AND EXISTS (SELECT 1 FROM historical_fund_fiscal_slice s WHERE s.UUID_MOVEMENT=m.UUID_MOVEMENT)
            ".$scope." LIMIT 1 FOR UPDATE");
        $q->execute([$id]);
        if($q->fetchColumn()!==false)throw SifException::conflict('Historical split source has unscoped provenance');
        if($sidecar){
            $q=$db->prepare("SELECT h.PROVENANCE_ID FROM historical_fund_consumption_scope h
                JOIN enrollment_fund_movement_provenance p ON p.ID=h.PROVENANCE_ID
                JOIN enrollment_fund_movement m ON m.UUID_MOVEMENT=p.UUID_SOURCE_MOVEMENT
                JOIN historical_fund_fiscal_slice s ON s.UUID_MOVEMENT=h.UUID_SOURCE_MOVEMENT AND s.ID_FACTURA_LINIA=h.ID_FACTURA_LINIA
                WHERE m.ID_INSC_DESTI=? AND (p.SOURCE_FISCAL_LINE_ID IS NOT NULL OR p.UUID_SOURCE_MOVEMENT<>h.UUID_SOURCE_MOVEMENT
                    OR NOT EXISTS (SELECT 1 FROM enrollment_fund_provenance_logical_lot l WHERE l.ID=p.ID
                        AND l.UUID_SOURCE_MOVEMENT=s.UUID_LOT AND l.SOURCE_FISCAL_LINE_ID=s.ID_FACTURA_LINIA))
                LIMIT 1 FOR UPDATE");
            $q->execute([$id]);if($q->fetchColumn()!==false)throw SifException::conflict('Historical consumption scope projection differs');
        }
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
                $scope=self::consumptionScopeInstalled($db)
                    ?'COALESCE(p.SOURCE_FISCAL_LINE_ID,(SELECT h.ID_FACTURA_LINIA FROM historical_fund_consumption_scope h WHERE h.PROVENANCE_ID=p.ID AND h.UUID_SOURCE_MOVEMENT=p.UUID_SOURCE_MOVEMENT))'
                    :'p.SOURCE_FISCAL_LINE_ID';
                if(self::rows($db,"SELECT p.ID FROM enrollment_fund_movement_provenance p WHERE p.UUID_MOVEMENT=?
                    AND p.UUID_SOURCE_MOVEMENT=? AND ".$scope."=? AND p.RELATION_TYPE='CONSUMES' LIMIT 1 FOR UPDATE",
                    [$consumer,$physical,$line])!==[])
                    throw SifException::conflict('Duplicate logical source consumption');
                $q=$db->prepare("SELECT p.IMPORT FROM enrollment_fund_movement_provenance p
                    JOIN enrollment_fund_movement c ON c.UUID_MOVEMENT=p.UUID_MOVEMENT
                    WHERE p.UUID_SOURCE_MOVEMENT=? AND ".$scope."=? AND p.RELATION_TYPE='CONSUMES'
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
        if(!$q->execute($args))throw SifException::unavailable('Exact source consumption could not be written');
        if($q->rowCount()!==1)throw SifException::conflict('Exact source consumption was not persisted');
    }
}
