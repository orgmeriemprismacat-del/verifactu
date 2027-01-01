<?php
declare(strict_types=1);

namespace Prisma\Sif\Database;

use PDO;

/** Read-only admission. Optional historical schemas may be entirely absent;
 * an installed/partially imported family must never hide fiscal attribution. */
final class HistoricalFiscalSchemaPreflight
{
    public const MOVEMENT = [
        'ID','UUID_MOVEMENT','IDEMPOTENCY_KEY','MOVEMENT_TYPE','ORDRE','UUID_PAYMENT','UUID_CREDIT',
        'UUID_FACTURA','ID_FACTURA_LINIA','ID_INSC_ORIGEN','ID_INSC_DESTI','IMPORT','CURRENCY',
        'UUID_OPERATION','CORRELATION_ID','REVERSES_UUID_MOVEMENT','NOTES','CREATED_AT',
        'SOURCE_UUID_FACTURA','DESTINATION_UUID_FACTURA',
    ];
    public const PROVENANCE = ['ID','UUID_MOVEMENT','UUID_SOURCE_MOVEMENT','RELATION_TYPE','ORDRE','IMPORT','CREATED_AT'];
    public const LINK = ['UUID_MOVEMENT','UUID_FACTURA','ID_FACTURA_LINIA','COMMAND_ID','CREATED_AT'];
    public const SLICE = ['UUID_MOVEMENT','UUID_FACTURA','ID_FACTURA_LINIA','IMPORT','COMMAND_ID','CREATED_AT'];
    public const COMPENSATION = ['UUID_MOVEMENT','UUID_FACTURA','ID_FACTURA_LINIA','COMMAND_ID','EVIDENCE_SHA256','CREATED_AT'];
    public const SCOPE = ['PROVENANCE_ID','UUID_SOURCE_MOVEMENT','ID_FACTURA_LINIA','COMMAND_ID','EVIDENCE_SHA256','CREATED_AT'];
    public const VIEWS = [
        'enrollment_fund_movement_fiscal' => self::MOVEMENT,
        'historical_fund_fiscal_binding' => ['UUID_MOVEMENT','UUID_FACTURA','ID_FACTURA_LINIA','IMPORT','COMMAND_ID'],
        'enrollment_fund_movement_fiscal_attribution' => [
            'ID','UUID_MOVEMENT','IDEMPOTENCY_KEY','MOVEMENT_TYPE','ORDRE','UUID_PAYMENT','UUID_CREDIT',
            'UUID_FACTURA','ID_FACTURA_LINIA','ID_INSC_ORIGEN','ID_INSC_DESTI','IMPORT','CURRENCY',
            'UUID_OPERATION','CORRELATION_ID','REVERSES_UUID_MOVEMENT','NOTES','CREATED_AT',
            'ORIGINAL_AMOUNT','FISCAL_SLICE_ID',
        ],
        'enrollment_fund_movement_logical_lot' => [...self::MOVEMENT,'ORIGINAL_UUID_MOVEMENT','SOURCE_FISCAL_LINE_ID'],
        'enrollment_fund_provenance_logical_lot' => [...self::PROVENANCE,'ORIGINAL_UUID_SOURCE_MOVEMENT','SOURCE_FISCAL_LINE_ID'],
    ];
    // Existing common invoice/payment/document owners, not optional UC047,
    // manual-workspace tables, fiscal seeds or historical migration ledgers.
    public const CORE = [
        'factura','factura_linia','factura_registres','factura_registre_control',
        'fiscal_sequence','fiscal_chain_state','fiscal_queue','factura_documents',
        'fact_rels','payment_transaction','payment_allocation','commercial_operation',
        'commercial_operation_line','operation_line_invoice_link','notification_outbox',
        'enrollment_fund_movement','enrollment_fund_movement_provenance',
    ];
    private const TABLES = [
        'historical_fund_fiscal_link','historical_fund_fiscal_slice',
        'historical_compensation_fiscal_binding','historical_fund_consumption_scope',
    ];
    private const KEYS = [
        'historical_schema_metadata','historical_link_schema','historical_slice_schema',
        'historical_logical_lot_schema','historical_compensation_schema',
        'historical_consumption_scope_schema','historical_views_readable',
    ];
    public static function diagnosticKeys(): array { return self::KEYS; }

    /** Metadata-only evaluator; existence of a view is never assumed to imply
     * type, expected columns or executable dependencies. */
    public static function evaluate(array $types, array $columns, array $unique, array $definitions): array
    {
        $has = static fn(string $name): bool => isset($types[$name]);
        $shape = static fn(string $name,string $type,array $required): bool =>
            ($types[$name]??null)===$type && array_diff($required,$columns[$name]??[])===[];
        $key = static fn(string $name,string $cols): bool => in_array($cols,$unique[$name]??[],true);
        $view = static fn(string $name): bool => $shape($name,'VIEW',self::VIEWS[$name]);
        // A runtime account can SELECT a view without SHOW VIEW. If the
        // definition is available, detect stale extension definitions too.
        $references = static function(string $name,string $dependency) use ($definitions): bool {
            $definition=$definitions[$name]??null;
            return $definition===null || preg_match('/\b'.preg_quote($dependency,'/').'\b/i',$definition)===1;
        };
        $comp=$has('historical_compensation_fiscal_binding');
        $scope=$has('historical_fund_consumption_scope');
        $logical=$scope||$has('enrollment_fund_movement_logical_lot')||$has('enrollment_fund_provenance_logical_lot')
            ||in_array('UUID_LOT',$columns['historical_fund_fiscal_slice']??[],true)
            ||in_array('SOURCE_FISCAL_LINE_ID',$columns['enrollment_fund_movement_provenance']??[],true)
            ||in_array('SOURCE_FISCAL_SCOPE',$columns['enrollment_fund_movement_provenance']??[],true);
        $slice=$logical||$comp||$has('historical_fund_fiscal_slice')||$has('historical_fund_fiscal_binding')
            ||$has('enrollment_fund_movement_fiscal_attribution');
        $link=$slice||$has('historical_fund_fiscal_link')||$has('enrollment_fund_movement_fiscal');
        $checks=array_fill_keys(self::KEYS,true);
        $checks['historical_link_schema']=!$link||(
            $shape('enrollment_fund_movement','BASE TABLE',self::MOVEMENT)
            &&$shape('historical_fund_fiscal_link','BASE TABLE',self::LINK)
            &&$key('historical_fund_fiscal_link','UUID_MOVEMENT')
            &&$view('enrollment_fund_movement_fiscal')
            &&$references('enrollment_fund_movement_fiscal','historical_fund_fiscal_link'));
        $checks['historical_slice_schema']=!$slice||(
            $checks['historical_link_schema']&&$shape('historical_fund_fiscal_slice','BASE TABLE',self::SLICE)
            &&$key('historical_fund_fiscal_slice','UUID_MOVEMENT,ID_FACTURA_LINIA')
            &&$view('historical_fund_fiscal_binding')&&$view('enrollment_fund_movement_fiscal_attribution')
            &&$references('historical_fund_fiscal_binding','historical_fund_fiscal_slice')
            &&$references('enrollment_fund_movement_fiscal_attribution','historical_fund_fiscal_slice')
            &&$references('enrollment_fund_movement_fiscal_attribution','enrollment_fund_movement_fiscal'));
        $checks['historical_logical_lot_schema']=!$logical||(
            $checks['historical_slice_schema']&&$shape('historical_fund_fiscal_slice','BASE TABLE',['UUID_LOT'])
            &&$key('historical_fund_fiscal_slice','UUID_LOT')
            &&$shape('enrollment_fund_movement_provenance','BASE TABLE',[...self::PROVENANCE,'SOURCE_FISCAL_LINE_ID','SOURCE_FISCAL_SCOPE'])
            &&$key('enrollment_fund_movement_provenance','UUID_MOVEMENT,UUID_SOURCE_MOVEMENT,RELATION_TYPE,SOURCE_FISCAL_SCOPE')
            &&$view('enrollment_fund_movement_logical_lot')&&$view('enrollment_fund_provenance_logical_lot')
            &&$references('enrollment_fund_movement_logical_lot','historical_fund_fiscal_slice')
            &&$references('enrollment_fund_movement_logical_lot','enrollment_fund_movement_fiscal')
            &&$references('enrollment_fund_provenance_logical_lot','enrollment_fund_movement_provenance')
            &&$references('enrollment_fund_provenance_logical_lot','historical_fund_fiscal_slice'));
        $checks['historical_compensation_schema']=!$comp||(
            $checks['historical_slice_schema']&&$shape('historical_compensation_fiscal_binding','BASE TABLE',self::COMPENSATION)
            &&$key('historical_compensation_fiscal_binding','UUID_MOVEMENT')
            &&$references('enrollment_fund_movement_fiscal','historical_compensation_fiscal_binding'));
        $checks['historical_consumption_scope_schema']=!$scope||(
            $checks['historical_logical_lot_schema']&&$shape('historical_fund_consumption_scope','BASE TABLE',self::SCOPE)
            &&$key('historical_fund_consumption_scope','PROVENANCE_ID')
            &&$references('enrollment_fund_provenance_logical_lot','historical_fund_consumption_scope'));
        return $checks;
    }

    /** Both PREFLIGHT and RUN use this same contract. No row reads except
     * metadata and zero-row view resolution; no DDL or business mutations. */
    public static function inspect(PDO $db,bool $includeCore=false): array
    {
        $checks=array_fill_keys(self::KEYS,false);
        if($includeCore)foreach(self::CORE as $name)$checks['core_'.$name]=false;
        $names=array_values(array_unique([...self::TABLES,...array_keys(self::VIEWS),...self::CORE]));
        $in=implode(',',array_fill(0,count($names),'?'));
        try{
            $read=static function(string $sql)use($db,$names):array{
                $q=$db->prepare($sql);
                if(!$q||!$q->execute($names))throw new \RuntimeException('Historical metadata unavailable');
                $rows=$q->fetchAll(PDO::FETCH_ASSOC);$q->closeCursor();return $rows;
            };
            $types=[];$columns=[];$unique=[];$definitions=[];
            foreach($read("SELECT TABLE_NAME,TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($in)") as $row)
                $types[$row['TABLE_NAME']]=$row['TABLE_TYPE'];
            foreach($read("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($in)") as $row)
                $columns[$row['TABLE_NAME']][]=strtoupper($row['COLUMN_NAME']);
            foreach($read("SELECT TABLE_NAME,INDEX_NAME,GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS COLS FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($in) AND NON_UNIQUE=0 GROUP BY TABLE_NAME,INDEX_NAME") as $row)
                $unique[$row['TABLE_NAME']][]=strtoupper($row['COLS']);
            foreach($read("SELECT TABLE_NAME,VIEW_DEFINITION FROM information_schema.VIEWS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($in)") as $row)
                $definitions[$row['TABLE_NAME']]=$row['VIEW_DEFINITION'];
            $checks=self::evaluate($types,$columns,$unique,$definitions)+$checks;
            if($includeCore)foreach(self::CORE as $name)$checks['core_'.$name]=($types[$name]??null)==='BASE TABLE';
            foreach(self::VIEWS as $name=>$cols){
                if(($types[$name]??null)!=='VIEW')continue;
                try{
                    $q=$db->query('SELECT '.implode(',',$cols).' FROM '.$name.' LIMIT 0');
                    if(!$q)throw new \RuntimeException('View unavailable');
                    $q->closeCursor();
                }catch(\Throwable){$checks['historical_views_readable']=false;}
            }
        }catch(\Throwable){$checks['historical_schema_metadata']=false;}
        return $checks;
    }
}
