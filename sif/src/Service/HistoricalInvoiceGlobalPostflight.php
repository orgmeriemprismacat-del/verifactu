<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\MigrationReadOnlyPdo;
use Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository;
use Prisma\Sif\Domain\UuidGenerator;

/** Read-only source-set/material orchestration. No invoice or migration writer. */
final class HistoricalInvoiceGlobalPostflight
{
    public const FORMAT='PRISMA_C50_GLOBAL_HISTORICAL_POSTFLIGHT_BINDINGS_V1';
    public const SOURCE_INDEX_SHA256='3cd2a9b31d428a46d92dd6a641ac4198a599213abe8d65e0cd65d8007c428e7f';
    public const MATERIAL_BINDINGS_SHA256='d02179ace3e20c0cadfed60b5d22d00a363b0acb69f38608b67c058181b27e3f';
    private function __construct(private array $source,private array $cases,private array $bindings,
        private array $pins,private HistoricalInvoiceLineageCorrectionPermit $lineage,
        private HistoricalInvoiceDuplicateAnnotationPolicy $annulment,private string $checkout,private string $public) {}
    private array $profile=[];
    private array $profileRef=[];
    private string $inspectionToken='';

    public static function readPrivateBindings(string $file,string $sha,string $checkout,string $public): self
    {
        $pins=[];
        $read=static function(array $ref,int $limit=16777216)use($checkout,$public,&$pins):array{
            if(!is_string($ref['file']??null)||!is_string($ref['sha256']??null)||preg_match('/^[a-f0-9]{64}$/D',$ref['sha256'])!==1)throw new \DomainException('GLOBAL_PRIVATE_PIN_REQUIRED');
            $bytes=HistoricalInvoicePrivateInputGuard::readBytes($ref['file'],$checkout,$public,$limit);
            if(!hash_equals($ref['sha256'],hash('sha256',$bytes)))throw new \DomainException('GLOBAL_PRIVATE_INPUT_CHANGED');
            $pins[$ref['file']]=$ref['sha256'];$v=json_decode($bytes,true,64,JSON_THROW_ON_ERROR);
            if(!is_array($v))throw new \DomainException('GLOBAL_PRIVATE_JSON_REQUIRED');return $v;
        };
        $d=$read(['file'=>$file,'sha256'=>$sha]);
        if(($d['format']??null)!==self::FORMAT||($d['source_index']['sha256']??null)!==self::SOURCE_INDEX_SHA256)throw new \DomainException('GLOBAL_REVIEWED_SOURCE_INDEX_REQUIRED');
        $s=$read($d['source_index']);
        if(($s['format']??null)!=='PRISMA_C50_ORIGINAL_GESTIO_HISTORICAL_GLOBAL_KEYSET_PRIVATE_V1'
            ||($s['source_original']['member_uncompressed_sha256']??null)!=='291a0e8c7fb1611296e58cb126c40fc9c9660ca5fd72f1ddc8f6ae9e93a06e9f'
            ||($s['source_identity_authority_is_original_not_LAB_target']??false)!==true)throw new \DomainException('GLOBAL_ORIGINAL_SOURCE_AUTHORITY_REQUIRED');
        $all=self::ids($s['all_source_ids_PRIVATE']);$excluded=self::ids($s['excluded_SIF_preserve_GESTIO_source_ids_PRIVATE']);$expected=self::ids($s['expected_SIF_historical_source_ids_PRIVATE']);
        if(count($all)!==64472||count($excluded)!==121||count($expected)!==64351||array_values(array_diff($all,$excluded))!==$expected||array_diff($excluded,$all)!==[])throw new \DomainException('GLOBAL_EXACT_SOURCE_AND_EXCLUSION_SETS_DIFFER');
        unset($s['source24_raw_row_index_PRIVATE']);
        $material=$read($d['material_manifest']);
        if(($material['format']??null)!=='PRISMA_C50_GLOBAL374_BOUND_SOURCE_MATERIAL_CASES_PRIVATE_V1'
            ||($material['original_source_index']['sha256']??null)!==self::SOURCE_INDEX_SHA256
            ||!is_array($material['cases']??null)||!array_is_list($material['cases'])||count($material['cases'])!==374)throw new \DomainException('GLOBAL_EXACT_374_SOURCE_INPUTS_REQUIRED');
        $builder=new HistoricalInvoicePayloadBuilder();$repo=new HistoricalInvoiceMigrationRepository(new UuidGenerator());$hasher=new PayloadIdempotencyValidator();$cases=[];$materialBindings=[];$expectedSet=array_fill_keys($expected,true);$finite=0;
        foreach($material['cases']as $c){
            $id=$c['legacy_source_id']??null;$hash=$c['normalized_material_sha256']??null;
            if(!is_int($id)||!isset($expectedSet[$id])||isset($cases[$id])||!is_string($hash)||preg_match('/^[a-f0-9]{64}$/D',$hash)!==1)throw new \DomainException('GLOBAL_SOURCE_MATERIAL_ID_OR_HASH_INVALID');
            $input=$read($c['source_flat_input']);$payload=$read($c['normalized_payload']);$rebuilt=$builder->build($input);
            if($hasher->calculateHash(['normalized_source_payload'=>$payload])!==$hasher->calculateHash(['normalized_source_payload'=>$rebuilt]))throw new \DomainException('GLOBAL_NORMALIZED_SOURCE_PAYLOAD_CHANGED');
            if(($payload['legacy_id']??null)!==$id||!hash_equals($hash,$hasher->calculateHash($repo->historicalMaterial($payload))))throw new \DomainException('GLOBAL_SOURCE_MATERIAL_CHANGED');
            if(($payload['emesa_abans_cobrament']??0)===1){if(($c['exclusive_SIF_execution_role']??null)!=='finite_beforepay_A8')throw new \DomainException('GLOBAL_BEFOREPAY_FINITE_SCOPE_CHANGED');$finite++;}
            $cases[$id]=['legacy_source_id'=>$id,'normalized_payload'=>$payload,'source_material_sha256'=>$hash];
            $materialBindings[]=['legacy_source_id'=>$id,'canonical_input_sha256'=>$c['source_flat_input']['sha256'],'source_material_sha256'=>$hash];
        }
        if($finite!==8||$hasher->calculateHash(['historical_global_source_material'=>$materialBindings])!==self::MATERIAL_BINDINGS_SHA256)throw new \DomainException('GLOBAL_REVIEWED_374_SOURCE_COHORT_CHANGED');
        foreach(['lineage_artifact','annulment_artifact']as $name)$read($d[$name]);
        $lineage=HistoricalInvoiceLineageCorrectionPermit::fromJson(HistoricalInvoicePrivateInputGuard::readBytes($d['lineage_artifact']['file'],$checkout,$public,16777216),$d['lineage_artifact']['sha256']);
        $annulment=HistoricalInvoiceDuplicateAnnotationPolicy::fromJson(HistoricalInvoicePrivateInputGuard::readBytes($d['annulment_artifact']['file'],$checkout,$public,16777216),$d['annulment_artifact']['sha256']);
        return new self($s,$cases,$d,$pins,$lineage,$annulment,$checkout,$public);
    }

    private static function ids(array $ids): array
    {
        if(!array_is_list($ids))throw new \DomainException('GLOBAL_SOURCE_SET_LIST_REQUIRED');$previous=0;
        foreach($ids as $id){if(!is_int($id)||$id<=$previous||$id>2147483647)throw new \DomainException('GLOBAL_SOURCE_SET_NOT_UNIQUE_SORTED_POSITIVE');$previous=$id;}return $ids;
    }
    public function preparationSummary(): array
    {
        return ['status'=>'SOURCE_BINDINGS_VERIFIED_ONLY','source_rows'=>64472,'excluded_SIF_preserved_GESTIO'=>121,
            'expected_source_ids'=>64351,'reviewed_material_inputs'=>374,'database_connections'=>0,'target_verified'=>false,'ready_for_cutover'=>false];
    }
    /** Must be selected and validated before callers instantiate PDO. */
    public function withTargetProfile(string $file,string $sha,string $token): self
    {
        $copy=clone $this;$copy->profileRef=['file'=>$file,'sha256'=>$sha];$copy->inspectionToken=$token;
        $copy->profile=$copy->readTargetProfile();$copy->pins[$file]=$sha;return $copy;
    }
    public function target(): array
    {
        if($this->profile===[])throw new \DomainException('GLOBAL_OWNED_PROFILE_REQUIRED_BEFORE_PDO');
        return $this->profile['targets']['sif'];
    }
    private function readTargetProfile(): array
    {
        if($this->profileRef===[])throw new \DomainException('GLOBAL_OWNED_PROFILE_REQUIRED_BEFORE_QUERY');
        $bytes=HistoricalInvoicePrivateInputGuard::readBytes($this->profileRef['file'],$this->checkout,$this->public,65536);
        if(!hash_equals($this->profileRef['sha256'],hash('sha256',$bytes)))throw new \DomainException('GLOBAL_REVIEWED_PROFILE_CHANGED');
        $p=json_decode($bytes,true,32,JSON_THROW_ON_ERROR);$mode=$p['mode']??(($p['format']??null)==='PRISMA_WEB_HISTORICAL_LAB_TARGETS_V1'?'isolated-lab':null);
        if($mode==='isolated-lab'&&$this->inspectionToken==='OWNED_LAB_READ_ONLY')return WebInvoiceHistoricalPlanPreparation::readTargetProfile($this->profileRef['file'],$this->profileRef['sha256']);
        if($mode!=='controlled-readonly'||$this->inspectionToken!=='CONTROLLED_DEV_READ_ONLY'
            ||($p['format']??null)!=='PRISMA_UC011_READONLY_TARGET_PROFILE_V1'
            ||!in_array(strtolower(trim((string)getenv('SIF_ENV'))),['dev','development'],true))throw new \DomainException('GLOBAL_EXPLICIT_READONLY_PROFILE_REQUIRED');
        WebSifInvoiceBridgePlanner::assertHistoricalTargetPair($p['targets']??[]);
        if($p['targets']['sif']['database']!=='sif_dev'||$p['targets']['web']['database']!=='web_dev')throw new \DomainException('GLOBAL_EXPLICIT_DEV_READONLY_PAIR_REQUIRED');
        $t=$p['targets']['sif'];$dsn=$t['dsn']??null;
        if(!is_string($dsn)||preg_match('~^mysql:(?:unix_socket=/[^;\x00-\x20]+|host=[A-Za-z0-9][A-Za-z0-9.-]*;port=[1-9][0-9]{0,4});dbname=sif_dev;charset=utf8mb4$~D',$dsn)!==1
            ||!is_string($t['user']??null)||$t['user']===''||str_contains($t['user'],"\0")||!is_string($t['password']??null)||$t['password']===''||str_contains($t['password'],"\0"))throw new \DomainException('GLOBAL_CANONICAL_PRIVATE_READONLY_DSN_REQUIRED');
        return $p;
    }
    private static function rows(PDO $db,string $sql,array $args=[]): array {return MigrationReadOnlyPdo::rows($db,$sql,$args);}
    private static function count(PDO $db,string $sql): int {return MigrationReadOnlyPdo::count($db,$sql);}
    private static function code(\Throwable $e): string {return preg_match('/^[A-Z][A-Z0-9_]+$/D',$e->getMessage())===1?$e->getMessage():'CANONICAL_READ_REQUIRES_REVIEW';}

    /** The prepared object owns the verified profile; an unbound PDO cannot authorize reads. */
    public function inspect(PDO $sif): array
    {
        $profile=$this->readTargetProfile();$target=$profile['targets']['sif'];$mode=$profile['mode'];
        if($sif->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)throw new \DomainException('GLOBAL_STRICT_READ_PDO_REQUIRED');
        $identity=self::rows($sif,'SELECT DATABASE() AS DB_NAME,@@server_uuid AS SERVER_UUID,@@skip_networking AS SKIP_NETWORKING');
        if(count($identity)!==1||$identity[0]['DB_NAME']!==$target['database']||strtolower($identity[0]['SERVER_UUID'])!==strtolower($target['server_uuid'])
            ||($mode==='isolated-lab'&&(preg_match('/^migration_lab_[A-Za-z0-9_]+$/D',$identity[0]['DB_NAME'])!==1||(int)$identity[0]['SKIP_NETWORKING']!==1))
            ||($mode==='controlled-readonly'&&$identity[0]['DB_NAME']!=='sif_dev')||!in_array($mode,['isolated-lab','controlled-readonly'],true))throw new \DomainException('GLOBAL_REVIEWED_TARGET_IDENTITY_CHANGED');
        $claims=self::rows($sif,"SELECT SOURCE_ID,UUID_FACTURA FROM historical_invoice_legacy_coverage WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES' ORDER BY SOURCE_ID");
        $byId=[];$byUuid=[];$invalid=0;$invalidUuid=0;$duplicateIds=[];$duplicateUuid=0;
        foreach($claims as $c){$v=$c['SOURCE_ID'];if(!preg_match('/^[1-9][0-9]*$/D',(string)$v)||(string)(int)$v!==(string)$v){$invalid++;continue;}$id=(int)$v;if(!is_string($c['UUID_FACTURA'])||preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$c['UUID_FACTURA'])!==1)$invalidUuid++;if(isset($byId[$id]))$duplicateIds[$id]=true;else$byId[$id]=$c['UUID_FACTURA'];if(isset($byUuid[$c['UUID_FACTURA']]))$duplicateUuid++;$byUuid[$c['UUID_FACTURA']]=true;}
        $claimCount=count($claims);unset($claims,$byUuid);$actual=array_keys($byId);sort($actual,SORT_NUMERIC);$expected=$this->source['expected_SIF_historical_source_ids_PRIVATE'];
        $missing=array_values(array_diff($expected,$actual));$extra=array_values(array_diff($actual,$expected));
        $anomalies=[
            'orphan_claims'=>self::count($sif,"SELECT COUNT(*) FROM historical_invoice_legacy_coverage c LEFT JOIN factura f ON f.UUID_FACTURA=c.UUID_FACTURA WHERE c.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND f.UUID_FACTURA IS NULL"),
            'divergent_claim_key'=>self::count($sif,"SELECT COUNT(*) FROM historical_invoice_legacy_coverage c JOIN factura f ON f.UUID_FACTURA=c.UUID_FACTURA WHERE c.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND NOT(c.IDEMPOTENCY_KEY <=> f.IDEMPOTENCY_KEY)"),
            'divergent_provenance'=>self::count($sif,"SELECT COUNT(*) FROM historical_invoice_legacy_coverage c JOIN factura f ON f.UUID_FACTURA=c.UUID_FACTURA WHERE c.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND (f.ESTAT_FACTURA<>'HISTORICAL' OR f.ESTAT_AEAT<>'NO_VERIFACTU' OR f.SOURCE_CHANNEL<>'MIGRACIO')"),
            'orphan_lines'=>self::count($sif,'SELECT COUNT(*) FROM factura_linia l LEFT JOIN factura f ON f.UUID_FACTURA=l.UUID_FACTURA WHERE f.UUID_FACTURA IS NULL'),
            'orphan_relations'=>self::count($sif,'SELECT COUNT(*) FROM fact_rels r LEFT JOIN factura f ON f.UUID_FACTURA=r.UUID_FACTURA WHERE f.UUID_FACTURA IS NULL'),
            'orphan_raw_edges'=>self::count($sif,'SELECT COUNT(*) FROM factura_rectificacio r LEFT JOIN factura a ON a.UUID_FACTURA=r.UUID_FACTURA_RECTIFICADA LEFT JOIN factura b ON b.UUID_FACTURA=r.UUID_FACTURA_RECTIFICATIVA WHERE a.UUID_FACTURA IS NULL OR b.UUID_FACTURA IS NULL'),
            'source_relation_cardinality'=>self::count($sif,"SELECT COUNT(*) FROM (SELECT c.SOURCE_ID FROM historical_invoice_legacy_coverage c LEFT JOIN fact_rels r ON r.UUID_FACTURA=c.UUID_FACTURA AND r.SOURCE_TYPE=c.SOURCE_TYPE AND r.SOURCE_ID=c.SOURCE_ID AND r.RELATION_TYPE='HISTORIC_LINK' WHERE c.SOURCE_TYPE='HISTORIC_WEB_FACTURES' GROUP BY c.SOURCE_ID HAVING COUNT(r.ID)<>1) x"),
            'historical_header_without_claim'=>self::count($sif,"SELECT COUNT(*) FROM factura f LEFT JOIN historical_invoice_legacy_coverage c ON c.UUID_FACTURA=f.UUID_FACTURA AND c.SOURCE_TYPE='HISTORIC_WEB_FACTURES' WHERE f.SOURCE_CHANNEL='MIGRACIO' AND f.ESTAT_FACTURA='HISTORICAL' AND c.ID IS NULL"),
            'historical_relation_without_claim'=>self::count($sif,"SELECT COUNT(*) FROM fact_rels r LEFT JOIN historical_invoice_legacy_coverage c ON c.UUID_FACTURA=r.UUID_FACTURA AND c.SOURCE_TYPE=r.SOURCE_TYPE AND c.SOURCE_ID=r.SOURCE_ID WHERE r.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND c.ID IS NULL"),
            'invalid_historical_material_hash'=>self::count($sif,"SELECT COUNT(*) FROM historical_invoice_legacy_coverage c JOIN factura f ON f.UUID_FACTURA=c.UUID_FACTURA WHERE c.SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND (f.IDEMPOTENCY_PAYLOAD_HASH IS NULL OR f.IDEMPOTENCY_PAYLOAD_HASH NOT REGEXP '^[0-9a-f]{64}$')"),
        ];
        $newUuids=[];$finiteUuids=[];
        foreach($this->cases as $id=>$case)if(isset($byId[$id])){$newUuids[]=$byId[$id];if(($case['normalized_payload']['emesa_abans_cobrament']??0)===1)$finiteUuids[]=$byId[$id];}
        $newUuids=array_values(array_unique($newUuids));$finiteUuids=array_values(array_unique($finiteUuids));
        if($newUuids!==[]){$marks=implode(',',array_fill(0,count($newUuids),'?'));
            $anomalies['new374_fiscal_records']=MigrationReadOnlyPdo::count($sif,'SELECT COUNT(*) FROM factura_registres WHERE UUID_FACTURA IN ('.$marks.')',$newUuids);
            $anomalies['new374_fiscal_queue']=MigrationReadOnlyPdo::count($sif,'SELECT COUNT(*) FROM fiscal_queue WHERE UUID_FACTURA IN ('.$marks.')',$newUuids);
            $anomalies['new374_AEAT_attempts']=MigrationReadOnlyPdo::count($sif,'SELECT COUNT(*) FROM aeat_submission_attempt a JOIN factura_registres r ON r.ID=a.FACTURA_REGISTRE_ID WHERE r.UUID_FACTURA IN ('.$marks.')',$newUuids);
        }
        if($finiteUuids!==[]){$marks=implode(',',array_fill(0,count($finiteUuids),'?'));$anomalies['finite8_operational_UC004_claims']=MigrationReadOnlyPdo::count($sif,'SELECT COUNT(*) FROM invoice_before_payment_coverage WHERE UUID_FACTURA IN ('.$marks.')',$finiteUuids);}
        $reader=new WebSifInvoiceBridgeReadService();$qualified=0;$materialReviews=[];
        foreach($this->cases as $id=>$case){try{if(!is_callable([$reader,'inspectHistoricalMaterial']))throw new \DomainException('CANONICAL_MATERIAL_READER_ROUTE_REQUIRED');$v=$reader->inspectHistoricalMaterial($sif,$case['normalized_payload'],$case['source_material_sha256']);if(($v['status']??null)!=='QUALIFIED'||($v['legacy_invoice_id']??null)!==$id||($v['database_writes']??true)!==false)throw new \DomainException('CANONICAL_MATERIAL_NOT_QUALIFIED');$qualified++;}catch(\Throwable $e){$materialReviews[]=['legacy_source_id'=>$id,'reason'=>self::code($e)];}}
        $annotationReviews=[];$lineageCount=0;$annulmentCount=0;$annulmentGroups=[];
        foreach($this->lineage->operations()as $operation){try{$uuid=$operation['rectification']['uuid'];$h=self::rows($sif,'SELECT * FROM factura WHERE UUID_FACTURA=?',[$uuid]);if(count($h)!==1)throw new \DomainException('LINEAGE_HEADER_MISSING');$v=HistoricalInvoiceLineageCorrectionReadModel::forInvoice($sif,$h[0]);if(($v['effective_parent']??null)!==$operation['effective_parent']||($v['raw_parent']??null)!==$operation['raw_parent'])throw new \DomainException('LINEAGE_EFFECTIVE_PARENT_REQUIRES_REVIEW');$lineageCount++;}catch(\Throwable $e){$annotationReviews[]=['kind'=>'LINEAGE','reason'=>self::code($e)];}}
        $annulmentReader=new HistoricalInvoiceDuplicateReadModel();
        foreach($this->annulment->groups()as $group)foreach($group['member_legacy_ids']as $id){try{$uuid=$byId[$id]??null;if(!is_string($uuid))throw new \DomainException('ANNULMENT_CLAIM_MISSING');$h=self::rows($sif,'SELECT * FROM factura WHERE UUID_FACTURA=?',[$uuid]);if(count($h)!==1)throw new \DomainException('ANNULMENT_HEADER_MISSING');$v=$annulmentReader->forInvoice($sif,$h[0]);if(($v['classification']??null)!=='SAME_HISTORICAL_ANNULMENT'||($v['bank_refund_inferred']??true)!==false)throw new \DomainException('ANNULMENT_CANONICAL_READ_NOT_QUALIFIED');$annulmentGroups[$v['group_reference']]=true;$annulmentCount++;}catch(\Throwable $e){$annotationReviews[]=['kind'=>'ANNULMENT','legacy_source_id'=>$id,'reason'=>self::code($e)];}}
        foreach($this->pins as $file=>$sha)if(!hash_equals($sha,(string)hash_file('sha256',$file)))throw new \DomainException('GLOBAL_BOUND_SOURCE_CHANGED_DURING_READ');
        $ok=$missing===[]&&$extra===[]&&$duplicateIds===[]&&$duplicateUuid===0&&$invalid===0&&$invalidUuid===0&&$claimCount===64351
            &&array_sum($anomalies)===0&&count($newUuids)===374&&count($finiteUuids)===8&&$qualified===374&&$lineageCount===3&&$annulmentCount===9&&count($annulmentGroups)===4&&$annotationReviews===[];
        return ['format'=>'PRISMA_C50_GLOBAL_HISTORICAL_READONLY_POSTFLIGHT_V1','status'=>$ok?'QUALIFIED_SIF_SOURCE_AND_NEW_MATERIAL_SCOPE':'REVIEW_REQUIRED',
            'coverage_level'=>'COMPONENT_COVERAGE','old_63977_materials_verified_by_this_command'=>false,'legacy_offline_postflight_review_overridden'=>false,
            'source_rows'=>64472,'excluded_SIF_preserved_GESTIO'=>121,'expected_source_ids'=>64351,'target_claims'=>$claimCount,
            'missing_count'=>count($missing),'extra_count'=>count($extra),'duplicate_source_id_count'=>count($duplicateIds),'duplicate_uuid_count'=>$duplicateUuid,'invalid_source_ids'=>$invalid,'invalid_target_UUIDs'=>$invalidUuid,
            'missing_ids_PRIVATE'=>$missing,'extra_ids_PRIVATE'=>$extra,'anomalies'=>$anomalies,'new_material_qualified'=>$qualified,'new_material_expected'=>374,'material_reviews_PRIVATE'=>$materialReviews,
            'new_material_UUID_scope_count'=>count($newUuids),'finite8_actual_claimed_UUID_count'=>count($finiteUuids),
            'lineage_annotations_qualified'=>$lineageCount,'annulment_documents_qualified'=>$annulmentCount,'annulment_groups_qualified'=>count($annulmentGroups),'annotation_reviews_PRIVATE'=>$annotationReviews,
            'separate_required_checks_not_overridden'=>$this->bindings['required_separate_checks']??[],
            'source_index_sha256'=>self::SOURCE_INDEX_SHA256,'source_material_bindings_sha256'=>self::MATERIAL_BINDINGS_SHA256,
            'target_schema'=>$identity[0]['DB_NAME'],'target_server_uuid'=>$identity[0]['SERVER_UUID'],'transaction_active'=>$sif->inTransaction(),
            'SQL_scope'=>'SELECT_ONLY','database_writes'=>false,'migration_writers_invoked'=>false,'hosting_functional_validation'=>false,'ready_for_cutover'=>false];
    }
}
