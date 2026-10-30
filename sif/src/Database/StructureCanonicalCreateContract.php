<?php
declare(strict_types=1);

namespace Prisma\Sif\Database;

/**
 * SELECT-only comparison against closed, SHA-bound native MySQL8 contracts.
 *
 * This is a metadata comparator, not a SQL parser, executor or ledger. Callers
 * own the immutable source/manifest binding and restrict forecasts to earlier
 * selected CREATEs. Forecasts permit planning only an absent child; an existing
 * child always requires its actual FK parents. No original row is repaired.
 */
final class StructureCanonicalCreateContract
{
    private const PARENT_MANIFEST_SHA='82a5766ebf70d2a689fbcac3bdbc3a431f1353223e5b1c345a20e96ea436bdac';
    public function inspect(\PDO $db, array $spec, array $forecastParents = []): bool
    {
        $table=$this->identifier($spec['table'] ?? null);
        $this->need(isset($spec['columns'],$spec['indexes'],$spec['foreign'],$spec['checks'])
            && is_array($spec['columns']) && $spec['columns']!==[], 'invalid closed CREATE contract');
        $physical=$this->table($db,$table);
        $this->noTriggers($db,[$table]);
        $present=$physical!==[];
        if ($present) {
            $this->need($physical===[['table_type'=>$spec['table_type'],'engine'=>$spec['engine'],
                'collation'=>$spec['collation'],'create_options'=>$spec['create_options'],'comment'=>$spec['comment']]],
                'table engine/default/options/comment differ: '.$table);
            $this->need($this->columns($db,$table)===$spec['columns'],'column set/order/definition differs: '.$table);
            $this->need($this->indexes($db,$table)===$spec['indexes'],'index set/definition differs: '.$table);
            $this->need($this->foreign($db,$table)===$spec['foreign'],'FK set/target/actions differ: '.$table);
            $this->need($this->checks($db,$table)===$spec['checks'],'CHECK set/definition/enforcement differs: '.$table);
        } else {
            $names=array_values(array_unique([...array_column($spec['foreign'],'CONSTRAINT_NAME'),
                ...array_column($spec['checks'],'CONSTRAINT_NAME')]));
            if ($names!==[]) {
                $marks=implode(',',array_fill(0,count($names),'?'));
                $this->need($this->rows($db,"SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
                    WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME IN ($marks)",$names)===[],
                    'schema-wide constraint name collision: '.$table);
            }
        }
        $foreign=[];
        foreach ($spec['foreign'] as $row) $foreign[$row['CONSTRAINT_NAME']][]=$row;
        foreach ($foreign as $parts) {
            $parent=$this->identifier($parts[0]['REFERENCED_TABLE_NAME']);
            $parentRows=$this->table($db,$parent);
            if ($parentRows===[]) {
                $this->need(!$present && isset($forecastParents[$parent]), 'physical FK parent absent: '.$parent);
                $parentSpec=$forecastParents[$parent];
                $this->need(($parentSpec['table']??null)===$parent && ($parentSpec['engine']??null)==='InnoDB',
                    'invalid earlier-selected FK forecast: '.$parent);
                $parentColumns=$parentSpec['columns'];$parentIndexes=$parentSpec['indexes'];
            } else {
                $parentSpec=$forecastParents[$parent]??($this->snapshotParents()[$parent]??null);
                $this->need(is_array($parentSpec),'unknown physical FK parent contract: '.$parent);
                $this->need($parentRows===[['table_type'=>$parentSpec['table_type'],'engine'=>$parentSpec['engine'],
                    'collation'=>$parentSpec['collation'],'create_options'=>$parentSpec['create_options'],'comment'=>$parentSpec['comment']]],
                    'FK parent engine/default/options/comment differ: '.$parent);
                $this->noTriggers($db,[$parent]);
                $parentColumns=$this->columns($db,$parent);$parentIndexes=$this->indexes($db,$parent);
            }
            $references=[];
            foreach ($parts as $part) {
                $child=$this->identifier($part['COLUMN_NAME']);$field=$this->identifier($part['REFERENCED_COLUMN_NAME']);
                $wanted=$spec['columns'][$child]??null;$actual=$parentColumns[$field]??null;
                $this->need(is_array($wanted)&&is_array($actual),'FK column absent: '.$parent.'.'.$field);
                foreach (['COLUMN_TYPE','CHARACTER_SET_NAME','COLLATION_NAME'] as $property) {
                    $this->need($wanted[$property]===$actual[$property], 'FK parent/child '.$property.' differs: '.$table.'.'.$child);
                }
                $expectedParent=$parentSpec['columns'][$field]??null;
                $this->need(is_array($expectedParent)&&$actual===$expectedParent,
                    'FK parent referenced column attributes/order differ: '.$parent.'.'.$field);
                $this->need(($actual['GENERATION_EXPRESSION']??'')==='', 'generated FK parent requires separate qualification');
                $references[]=$field;
            }
            $keys=[];
            foreach ($parentIndexes as $key) $keys[$key['INDEX_NAME']][]=$key;
            $unique=false;
            foreach ($keys as $keyParts) {
                if (array_column($keyParts,'COLUMN_NAME')!==$references || count($keyParts)!==count($references)) continue;
                $ok=true;
                foreach ($keyParts as $i=>$key) {
                    $ok=$ok && $key['NON_UNIQUE']===0 && $key['SEQ_IN_INDEX']===$i+1
                        && $key['SUB_PART']===null && $key['COLLATION']==='A' && $key['INDEX_TYPE']==='BTREE'
                        && $key['IS_VISIBLE']==='YES' && $key['EXPRESSION']===null;
                }
                $unique=$unique||$ok;
            }
            $this->need($unique,'FK parent full unique key differs: '.$parent);
            if ($present) {
                $notNull=[];$matches=[];
                foreach ($parts as $part) {
                    $child=$this->identifier($part['COLUMN_NAME']);$field=$this->identifier($part['REFERENCED_COLUMN_NAME']);
                    $notNull[]="c.`$child` IS NOT NULL";$matches[]="p.`$field`=c.`$child`";
                }
                $this->zero($db,"SELECT COUNT(*) FROM `$table` c WHERE ".implode(' AND ',$notNull)
                    ." AND NOT EXISTS (SELECT 1 FROM `$parent` p WHERE ".implode(' AND ',$matches).')',
                    'pre-existing FK orphan: '.$table);
            }
        }
        if ($present) foreach ($spec['checks'] as $check) {
            $this->need(($check['ENFORCED']??null)==='YES','closed CHECK must be enforced');
            // MySQL8 serializes quote boundaries in INFORMATION_SCHEMA with
            // backslashes. These source-bound clauses contain no literal
            // backslash characters; decode only that native quote boundary.
            $predicate=$check['CHECK_CLAUSE'];
            while (str_contains($predicate,"\\'")) $predicate=str_replace("\\'","'",$predicate);
            $this->zero($db,"SELECT COUNT(*) FROM `$table` WHERE NOT ($predicate)",
                'pre-existing CHECK violation: '.$table.'.'.$check['CONSTRAINT_NAME']);
        }
        return $present;
    }

    private function snapshotParents(): array
    {
        $path=__DIR__.'/structure-canonical-parent-contracts.json';
        $this->need(is_file($path)&&hash_equals(self::PARENT_MANIFEST_SHA,(string)hash_file('sha256',$path)),
            'closed original FK-parent manifest SHA drift');
        $manifest=json_decode((string)file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        $this->need(($manifest['format']??null)==='PRISMA_CLOSED_SNAPSHOT_FK_PARENT_CONTRACTS_V1'
            &&($manifest['mysql_capture_version']??null)==='8.0.40'
            &&($manifest['source_sif_sha256']??null)==='5545d753b09a17e9583bcef80772de80678bcb12e1975dc5681325f93fddf7a8',
            'closed original FK-parent manifest identity differs');
        return $manifest['parents'];
    }

    /** Raw metadata read for closed add-only callers; no qualification by itself. */
    public function columns(\PDO $db,string $table): array
    {
        $table=$this->identifier($table);$result=[];
        foreach ($this->rows($db,'SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,
            GENERATION_EXPRESSION,CHARACTER_SET_NAME,COLLATION_NAME,COLUMN_COMMENT,ORDINAL_POSITION
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION',[$table]) as $row) {
            $this->need(!isset($result[$row['COLUMN_NAME']]),'duplicate column metadata');$result[$row['COLUMN_NAME']]=$row;
        }
        return $result;
    }

    public function table(\PDO $db,string $table): array
    {
        return $this->rows($db,'SELECT TABLE_TYPE AS table_type,ENGINE AS engine,TABLE_COLLATION AS collation,
            CREATE_OPTIONS AS create_options,TABLE_COMMENT AS comment FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$this->identifier($table)]);
    }

    public function indexes(\PDO $db,string $table): array
    {
        return $this->rows($db,'SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,COLLATION,
            INDEX_TYPE,IS_VISIBLE,EXPRESSION,INDEX_COMMENT,PACKED FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY INDEX_NAME,SEQ_IN_INDEX',[$this->identifier($table)]);
    }

    private function foreign(\PDO $db,string $table): array
    {
        return $this->rows($db,'SELECT k.CONSTRAINT_NAME,k.COLUMN_NAME,k.ORDINAL_POSITION,
            k.POSITION_IN_UNIQUE_CONSTRAINT,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,
            (k.REFERENCED_TABLE_SCHEMA=DATABASE()) AS SAME_SCHEMA,r.UPDATE_RULE,r.DELETE_RULE,r.MATCH_OPTION
            FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r
              ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.TABLE_NAME=k.TABLE_NAME AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME
            WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME=? AND k.REFERENCED_TABLE_NAME IS NOT NULL
            ORDER BY k.CONSTRAINT_NAME,k.ORDINAL_POSITION',[$table]);
    }

    private function checks(\PDO $db,string $table): array
    {
        return $this->rows($db,"SELECT t.CONSTRAINT_NAME,t.ENFORCED,c.CHECK_CLAUSE
            FROM information_schema.TABLE_CONSTRAINTS t JOIN information_schema.CHECK_CONSTRAINTS c
              ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME
            WHERE t.TABLE_SCHEMA=DATABASE() AND t.TABLE_NAME=? AND t.CONSTRAINT_TYPE='CHECK'
            ORDER BY t.CONSTRAINT_NAME",[$table]);
    }

    private function noTriggers(\PDO $db,array $tables): void
    {
        (new DirectTriggerMetadataVisibility())->assertForTables($db,$tables,true);
        $marks=implode(',',array_fill(0,count($tables),'?'));
        $this->need($this->rows($db,"SELECT TRIGGER_NAME FROM information_schema.TRIGGERS
            WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE IN ($marks)",$tables)===[],
            'existing trigger requires separate qualification');
    }

    private function zero(\PDO $db,string $sql,string $reason): void
    {
        $rows=$this->rows($db,$sql);
        $this->need(count($rows)===1&&count($rows[0])===1
            && in_array(array_values($rows[0])[0],[0,'0'],true),$reason);
    }

    private function rows(\PDO $db,string $sql,array $params=[]): array
    {
        $statement=$db->prepare($sql);
        $this->need($statement instanceof \PDOStatement&&$statement->execute($params)===true,'metadata query failed');
        $rows=$statement->fetchAll(\PDO::FETCH_ASSOC);
        $this->need(is_array($rows)&&array_is_list($rows),'metadata result is not qualified');
        foreach ($rows as $row) $this->need(is_array($row),'metadata row is not qualified');
        return $rows;
    }

    private function identifier(mixed $value): string
    {
        $this->need(is_string($value)&&preg_match('/^[A-Za-z0-9_]+$/D',$value)===1,'invalid closed identifier');
        return $value;
    }

    private function need(bool $ok,string $reason): void
    { if (!$ok) throw new \RuntimeException('SIF canonical CREATE REVIEW: '.$reason); }
}
