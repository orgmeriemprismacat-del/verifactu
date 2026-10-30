<?php
declare(strict_types=1);

namespace Prisma\Sif\Database;

/**
 * SELECT-only recovery of closed additive sources39–56.
 * Reuses the outbox compatibility guard and the common native CREATE contract.
 * No business services, inferred evidence, ledger writes or alternate executor.
 */
final class StructureIntermediatePrefixGuard
{
    private const MANIFEST_SHA='6d871bdb16bd889552b0a78c0ecb005337c1bf3672e87e18e37ba821a8b2707b';
    private const FIRST=39;
    private const LAST=56;
    private const SOURCES=[
        '2026_10_12_000014_add_withdrawn_debt_link_cancellation.sql'=>'8282dc48660d9a0dd30ccc10b83b573fccb839044c8cd32103b0edb48b95c71a',
        '2026_10_12_000015_group_school_payer_assumption.sql'=>'3fa0c8ab963964e09942dc92c154bb6313a38136bb308c9fe90f3471ad51c134',
        '2026_10_12_000016_group_school_administrative_evidence.sql'=>'e4d6adc36463e959ff609aacd3e51fcb29aba8877d0c93be2feff49730efb25c',
        '2026_10_14_000000_prepare_web_invoice_relation_outbox.sql'=>'671c4198def551559ed5dc1efc96020ee4fe995a0689230cee524fa332bdacaf',
        '2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql'=>'75ee89b2ccf9922dcd5f4aef95278deb448e5200c2efd4a506ec948c8e95060d',
        '2026_10_14_000001_add_redsys_signed_callback_evidence.sql'=>'25613904686e931d5f011514e6f39a5c746c573f5fc783c7ccefd542b0b4c7ba',
        '2026_10_14_000001_add_web_invoice_relation_outbox.sql'=>'69de262736a672fb95456355d29c20b7d51aaf96246bdc71c03dc759d9ccec15',
        '2026_10_16_000001_add_verified_course_intent_retirement.sql'=>'d27fca7aca3aa3cdae1e47a0d7f1462af9d21cebbed6dacaf287efdeb5c19736',
        '2026_10_16_000044_add_fact_relation_maintenance_commands.sql'=>'0a1eba63fadd2ba18c8b103e668d1609c935c19f2fe546c4fbc269775f0b229c',
        '2026_10_16_000047_add_legacy_summary_projection_journal.sql'=>'acb4c895f676cc0ef10204b270ebb395b598fc3d39fdf1deb991effad9626c3c',
        '2026_10_16_000048_add_legacy_summary_revisions.sql'=>'7993d4f7c8b444bd63549b0b5ef7a156a4faa033682677d32800e17a064a543d',
        '2026_10_16_000116_add_discount_evidence_review_work.sql'=>'c8789910768a23633a0a472162da4ef17e4a21d0fdfe2d4d7fb7edf2f9b0c325',
        '2026_10_17_000020_uc020b_operation_request_grant.sql'=>'0320088c78f31409e4c119e89b19c33c499cfdef23592902028e6bb94b5ac38f',
        '2026_10_23_000001_uc023_independent_attested_receipt.sql'=>'2debf5da91f55b1286646effd7372692bbb4bc4a636f0b689eb3b10c3f3de8a5',
        '2026_10_23_000002_uc023_human_bank_review.sql'=>'f01ddc33e2084a11dd40c09403d72ab52c8d725f314812eceef231b39dc60e86',
        '2026_10_24_000001_uc023_fiscal_approval.sql'=>'3ab11af5e2de2c9d21cf986b51f0d35b5898912b2cfbafa58dd1b3b1a2ed7fb0',
        '2026_10_24_000090_uc090_late_discount_customer_choice.sql'=>'22ed89076cd33e48ace8e9fb672f4dbc597ad534ac5e53385447cbe5f72eb103',
        '2026_10_26_000001_add_atomic_incident_commands.sql'=>'33ec36283362bef77788ec7e574b497291043d9d83611f12f78049e2f6f410a5',
    ];

    public static function supports(string $name): bool { return isset(self::SOURCES[$name]); }

    /** Closed read-only FK preview for later canonical adapters. */
    public function forecastContracts(array $selected,string $beforeName): array
    {
        Uc010GovernancePrefixRecoveryGuard::assertOriginalSelectedPrefix($selected);
        $position=array_search($beforeName,$selected,true);
        $this->need(is_int($position),'forecast consumer is outside selected original prefix');
        return $this->forecasts($selected,$position,$this->manifest());
    }

    public function executionSql(\PDO $db,string $file,array $selected=[]): string
    {
        $actions=$this->actions($db,$file,$selected,false);
        return $actions===[]?'DO 0':implode("\n\n",$actions);
    }

    /** Canonical runner chunks; real predecessors are mandatory at execution. */
    public function executionStatements(\PDO $db,string $file,array $selected=[]): array
    { return $this->actions($db,$file,$selected,false,true); }

    public function assertAfter(\PDO $db,string $file,array $selected=[]): void
    {
        $this->need($this->actions($db,$file,$selected,true)===[],
            'complete physical contract absent; no canonical ledger record permitted');
    }

    private function actions(\PDO $db,string $file,array $selected,bool $post,bool $execution=false): array
    {
        $name=basename($file);
        $this->need(self::supports($name),'unsupported intermediate source');
        Uc010GovernancePrefixRecoveryGuard::assertOriginalSelectedPrefix($selected);
        $position=array_search($name,$selected,true);
        $this->need(is_int($position) && $position+1>=self::FIRST && $position+1<=self::LAST,
            'source outside selected original prefix');
        $step=$position+1;
        $source=$this->source($file,self::SOURCES[$name]);
        $manifest=$this->manifest();
        $contracts=new StructureCanonicalCreateContract();
        $forecasts=($post || $execution)?[]:$this->forecasts($selected,$step-1,$manifest);

        if (in_array($step,[42,43,45],true)) {
            $guard=new WebInvoiceRelationOutboxMigrationGuard();
            $missing=[];
            foreach ($manifest['steps']['42'] as $spec) {
                if (!$contracts->inspect($db,$spec,$forecasts)) $missing[]=$spec['table'];
            }
            if ($step!==42) {
                // Source42 sorts before both bootstrap followers. Its complete
                // physical effects make all dynamic/historical CREATEs no-ops.
                // Before42, this is preview only, never an execution fragment.
                $this->need(in_array(WebInvoiceRelationOutboxMigrationGuard::STATIC_PRELUDE,$selected,true),
                    'canonical static prelude42 not selected');
                $this->source(dirname($file).'/'.WebInvoiceRelationOutboxMigrationGuard::STATIC_PRELUDE,
                    self::SOURCES[WebInvoiceRelationOutboxMigrationGuard::STATIC_PRELUDE]);
                if ($missing!==[]) {
                    $this->need(!$post && !$execution
                        && !$this->registered($db,WebInvoiceRelationOutboxMigrationGuard::STATIC_PRELUDE),
                        'outbox follower requires real qualified predecessor42');
                    // The immutable historical45 hardcodes ASCII. Source42
                    // creates Unicode children matching the unchanged parent;
                    // after42 both CREATEs45 are exact no-ops. Qualify42 now,
                    // defer45's existing guard until its children are real.
                    $guard->assertBefore($db,WebInvoiceRelationOutboxMigrationGuard::STATIC_PRELUDE);
                    return [];
                }
                $guard->assertBefore($db,$name);
                $guard->assertAfter($db);
                return [];
            }
            $guard->assertBefore($db,$name);
            $actions=[];
            foreach ($this->statements($source) as $statement) {
                $table=$this->createName($statement);
                if (in_array($table,$missing,true)) $actions[]=$statement.';';
            }
            if ($missing===[]) $guard->assertAfter($db);
            return $actions;
        }

        if ($step===41) return $this->extension($db,$file,$selected,$manifest,$forecasts,
            40,41,'group_school_payer_assumption','ADMINISTRATIVE_DECISION_JSON',$post || $execution);

        $actions=[];
        $specs=$manifest['steps'][(string)$step]??[];
        $this->need($specs!==[],'native contract missing');
        foreach ($this->statements($source) as $statement) {
            if (str_starts_with($statement,'ALTER TABLE ')) {
                $this->need($step===49,'unexpected additive ALTER');
                $actions=[...$actions,...$this->extension($db,$file,$selected,$manifest,$forecasts,
                    48,49,'sif_legacy_summary_projection','SUPERSEDED_BY',$post || $execution)];
                continue;
            }
            $table=$this->createName($statement);
            $this->need(isset($specs[$table]),'CREATE lacks pinned native contract');
            $spec=$specs[$table];
            if ($step===40 || ($step===48 && $table==='sif_legacy_summary_projection')) {
                [$successor,$column]=$step===40?[41,'ADMINISTRATIVE_DECISION_JSON']:[49,'SUPERSEDED_BY'];
                if ($this->columnPresent($db,$table,$column)) {
                    $this->need($this->extensionRecognized($db,$selected,$step,$successor),
                        'later extension is not the registered or first-pending producer');
                    $spec=$manifest['steps'][(string)$successor][$table];
                }
            }
            if (!$contracts->inspect($db,$spec,$forecasts)) $actions[]=$statement.';';
            // Same-file children may forecast only a preceding closed CREATE.
            // Existing children still require their actual physical parents.
            $forecasts[$table]=$spec;
        }
        return $actions;
    }

    /** Nullable additions preserve NULL history and never infer evidence. */
    private function extension(\PDO $db,string $file,array $selected,array $manifest,array $forecasts,
        int $base,int $next,string $table,string $column,bool $post): array
    {
        $contracts=new StructureCanonicalCreateContract();
        $baseSpec=$manifest['steps'][(string)$base][$table];
        $full=$manifest['steps'][(string)$next][$table];
        if ($this->columnPresent($db,$table,$column)) {
            $this->need($this->extensionRecognized($db,$selected,$base,$next),
                'unaccredited future nullable extension');
            $this->need($contracts->inspect($db,$full,$forecasts),'extension table absent');
            return [];
        }
        $present=$contracts->inspect($db,$baseSpec,$forecasts);
        $this->need(!$post || $present,'postflight requires real extension predecessor');
        $this->need(!$this->registered($db,$selected[$next-1]),'registered extension column is absent');
        $this->need(in_array($selected[$base-1],$selected,true),'extension predecessor not selected');
        $source=$this->source(dirname($file).'/'.$selected[$next-1],self::SOURCES[$selected[$next-1]]);
        $matches=array_values(array_filter($this->statements($source),static fn(string $s):bool=>str_starts_with($s,'ALTER TABLE ')));
        $this->need(count($matches)===1,'closed nullable ALTER count differs');
        return [$matches[0].';'];
    }

    /** Never adopt an extension merely because its name appears in a plan. */
    private function extensionRecognized(\PDO $db,array $selected,int $base,int $next): bool
    {
        if (count($selected)<$next) return false;
        $names=array_slice($selected,0,$next);
        $marks=implode(',',array_fill(0,count($names),'?'));
        $rows=$this->rows($db,"SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration
            WHERE MIGRATION_FILE IN ($marks)",$names);
        $registered=[];
        foreach ($rows as $row) {
            $name=$row['MIGRATION_FILE'];
            $path=dirname(__DIR__,2).'/database/migrations/'.$name;
            $this->need(in_array($name,$names,true) && !isset($registered[$name])
                && is_file($path) && !is_link($path) && hash_file('sha256',$path)===$row['SHA256'],
                'canonical extension producer SHA differs');
            $registered[$name]=true;
        }
        if (isset($registered[$selected[$next-1]])) return true;
        if (!isset($registered[$selected[$base-1]])) return false;
        for ($step=1;$step<$next;$step++) if (!isset($registered[$selected[$step-1]])) return false;
        return true; // exact first-pending successor completed before its record
    }

    private function registered(\PDO $db,string $name): bool
    {
        $rows=$this->rows($db,'SELECT SHA256 FROM sif_schema_migration WHERE MIGRATION_FILE=?',[$name]);
        if ($rows===[]) return false;
        $path=dirname(__DIR__,2).'/database/migrations/'.$name;
        $this->need(count($rows)===1 && is_file($path) && !is_link($path)
            && $rows[0]['SHA256']===hash_file('sha256',$path),'canonical predecessor ledger SHA differs');
        return true;
    }

    private function columnPresent(\PDO $db,string $table,string $column): bool
    {
        $rows=$this->rows($db,'SELECT COLUMN_NAME FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',[$table,$column]);
        $this->need(count($rows)<=1,'ambiguous extension column metadata');
        return $rows!==[];
    }

    /** Only exact earlier selected CREATEs may forecast an absent FK parent. */
    private function forecasts(array $selected,int $step,array $manifest): array
    {
        $out=[];
        foreach ($manifest['steps'] as $position=>$tables) {
            if ((int)$position>$step || (int)$position>count($selected)) continue;
            $name=$selected[(int)$position-1];
            $sha=$manifest['sources'][$name]??null;
            $this->need(is_string($sha),'forecast source SHA missing');
            $this->source(dirname(__DIR__,2).'/database/migrations/'.$name,$sha);
            foreach ($tables as $table=>$spec) $out[$table]=$spec;
        }
        return $out;
    }

    private function manifest(): array
    {
        $path=__DIR__.'/structure-intermediate-prefix-contracts.json';
        $this->need(is_file($path) && !is_link($path),'native contract manifest absent');
        $raw=file_get_contents($path);
        $this->need(is_string($raw) && hash_equals(self::MANIFEST_SHA,hash('sha256',$raw)),
            'native contract manifest changed');
        $result=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        $this->need(($result['format']??null)==='PRISMA_SIF_INTERMEDIATE_CREATE_CONTRACTS_V1'
            && ($result['mysql_capture_version']??null)==='8.0.40','unknown native contract manifest');
        return $result;
    }

    private function source(string $path,string $sha): string
    {
        $this->need(is_file($path) && !is_link($path),'immutable source absent');
        $raw=file_get_contents($path);
        $this->need(is_string($raw) && hash_equals($sha,hash('sha256',$raw)),'immutable source changed');
        return $raw;
    }

    /** Closed files39–56 contain no semicolon-bearing SQL literals. */
    private function statements(string $source): array
    {
        $source=preg_replace('/^[ \t]*--[^\r\n]*$/m','',$source);
        $items=array_values(array_filter(array_map('trim',explode(';',$source)),static fn(string $s):bool=>$s!==''));
        foreach ($items as $item) $this->need(preg_match('/^(?:CREATE TABLE|ALTER TABLE)\s/',$item)===1,
            'unexpected statement in closed additive source');
        return $items;
    }

    private function createName(string $sql): string
    {
        $this->need(preg_match('/^CREATE TABLE (?:IF NOT EXISTS )?([a-zA-Z_][a-zA-Z0-9_]*)\s*\(/',$sql,$m)===1,
            'closed CREATE table name differs');
        return $m[1];
    }

    private function rows(\PDO $db,string $sql,array $args=[]): array
    {
        $statement=$db->prepare($sql);
        $this->need($statement instanceof \PDOStatement && $statement->execute($args),'metadata query failed');
        $rows=$statement->fetchAll(\PDO::FETCH_ASSOC);
        $this->need(is_array($rows) && array_is_list($rows),'unqualified metadata result');
        return $rows;
    }

    private function need(bool $ok,string $reason): void
    { if (!$ok) throw new \RuntimeException('SIF intermediate prefix REVIEW: '.$reason); }
}
