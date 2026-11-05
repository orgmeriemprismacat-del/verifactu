<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Database\MigrationReadOnlyPdo;

/** Historical reader only. Raw links and operational payment contracts stay intact. */
final class HistoricalInvoiceLineageCorrectionReadModel
{
    public const RECTIFICATION_UUID_SHA256 = ['9a4d16eb27c13b1c199a852050835f2261afcffe442a18c9b3e135c274b946cc','255a58b014c6a3b006f2775192cd11874d5c553c8909af2c28a6d0c90097908c','99ade2a544185b021bdeea2e4a796863e323fb7f8b52d9196aefac49fc655e95'];
    public const BODY_TABLES = ['factura','factura_linia','fact_rels','historical_invoice_legacy_coverage'];
    public const ROLE_UUID_SHA256 = ['9a4d16eb27c13b1c199a852050835f2261afcffe442a18c9b3e135c274b946cc'=>['9a4d16eb27c13b1c199a852050835f2261afcffe442a18c9b3e135c274b946cc','34a04814ea564e65248c65dbcf68f51cf368578c817f5f003cf0efdfb267cc92','545b7e8d4d5d25d079fefff4eab0f36b28b610bd71c8bfae65a8b77b41bebb3a'],'255a58b014c6a3b006f2775192cd11874d5c553c8909af2c28a6d0c90097908c'=>['255a58b014c6a3b006f2775192cd11874d5c553c8909af2c28a6d0c90097908c','ad98c56aca476554bf726ae1e02691099c0900f25761911841da8c3b8ed72c58','40d5c2774036cb1ca100fc6f6cd52bb3072f6c7ad26557da2efc715936e8cf73'],'99ade2a544185b021bdeea2e4a796863e323fb7f8b52d9196aefac49fc655e95'=>['99ade2a544185b021bdeea2e4a796863e323fb7f8b52d9196aefac49fc655e95','c076681742446256187b5f6b204d95a4590ad3ee50d94117dac2df365f663093','d31edcda9483b69f254f670d760dd2ed56240240d0a960435a0685afac67f625']];

    public static function scoped(string $uuid): bool
    {
        return in_array(hash('sha256', $uuid), self::RECTIFICATION_UUID_SHA256, true);
    }

    public static function rows(\PDO $db,string $sql,array $params=[]): array
    {
        return MigrationReadOnlyPdo::rows($db,$sql,$params);
    }

    public static function body(\PDO $db,string $uuid,bool $lock=false): array
    {
        $out=[];
        foreach(self::BODY_TABLES as $table) {
            $out[$table]=HistoricalInvoiceLineageCorrectionPermit::normalizeRows(self::rows(
                $db,'SELECT * FROM `'.$table.'` WHERE UUID_FACTURA=? ORDER BY ID'.($lock?' FOR UPDATE':''),[$uuid]
            ));
        }
        return $out;
    }

    public static function assertBody(array $operation,array $bodies): void
    {
        HistoricalInvoiceLineageCorrectionPermit::assertCompiledOperation($operation);
        foreach($operation['body_rows_sha256'] as $uuid=>$tables) {
            foreach($tables as $table=>$hash) HistoricalInvoiceLineageCorrectionPermit::need(
                isset($bodies[$uuid][$table]) && HistoricalInvoiceLineageCorrectionPermit::hash($bodies[$uuid][$table])===$hash,
                'Historical lineage source identity or full body diverges'
            );
        }
    }

    public static function pair(\PDO $db,string $uuid,bool $lock=false): array
    {
        $suffix=$lock?' FOR UPDATE':'';
        return [
            'audit'=>self::rows($db,"SELECT * FROM sif_audit_event WHERE ACTION=? AND RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=? ORDER BY ID LIMIT 2".$suffix,[HistoricalInvoiceLineageCorrectionPermit::ACTION,$uuid]),
            'operational'=>self::rows($db,'SELECT * FROM operational_event WHERE OPERATION_TYPE=? AND UUID_FACTURA=? ORDER BY ID LIMIT 2'.$suffix,[HistoricalInvoiceLineageCorrectionPermit::ACTION,$uuid]),
        ];
    }

    /** Same pure structural codec already used by paired UC011 annotations.
     * Only object-key order is canonicalized; list order and scalar types stay.
     * The finite reviewed snapshots contain no floating-point amounts.
     */
    public static function canonicalSnapshot(array $value): array
    {
        return HistoricalInvoiceDuplicateAnnotationPolicy::canonical($value);
    }

    public static function snapshotHash(array $value): string
    {
        // Match OperationalEventRepository's supplied-snapshot JSON flags.
        // SifAuditEventRepository additionally preserves zero fractions;
        // the exact approved cohort has no floating-point values.
        return hash('sha256',json_encode(self::canonicalSnapshot($value),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
    }

    private static function json(mixed $value): array
    {
        HistoricalInvoiceLineageCorrectionPermit::need(is_string($value),'Historical lineage annotation JSON missing');
        try { $decoded=json_decode($value,true,32,JSON_THROW_ON_ERROR); }
        catch(\JsonException) { throw \Prisma\Sif\Exception\SifException::conflict('Historical lineage annotation JSON invalid'); }
        HistoricalInvoiceLineageCorrectionPermit::need(is_array($decoded),'Historical lineage annotation object invalid');
        return $decoded;
    }

    /** Pure validation shared by writer replay and actual historical readers. */
    public static function validatePair(array $pair,array $rawEdges): array
    {
        $p=HistoricalInvoiceLineageCorrectionPermit::class;
        $p::need(count($pair['audit'])===1 && count($pair['operational'])===1,'Incomplete or duplicate historical lineage audit pair');
        $a=$pair['audit'][0];$o=$pair['operational'][0];$ann=self::json($a['CHANGESET_JSON']??null);
        $p::need(isset($ann['operation'])&&is_array($ann['operation']),'Historical lineage operation missing');
        $op=self::canonicalSnapshot($ann['operation']);$expected=$p::annotation($op);$before=$p::before($op);$uuid=$op['rectification']['uuid'];
        $p::need($p::hash($ann)===$p::hash($expected),'Historical lineage annotation policy or material differs');
        $p::need(count($rawEdges)===1,'Raw historical lineage edge set differs');
        $edge=[];foreach($op['raw_edge'] as $key=>$value) {
            $p::need(array_key_exists($key,$rawEdges[0]),'Raw historical lineage edge column missing');
            $edge[$key]=$rawEdges[0][$key]===null?null:(string)$rawEdges[0][$key];
        }
        $p::need($p::hash($edge)===$p::hash($op['raw_edge']),'Raw historical lineage has changed');
        $p::need(($a['ACTION']??null)===$p::ACTION && ($a['RESULT']??null)==='SUCCEEDED'
            && ($a['RESOURCE_TYPE']??null)==='FACTURA' && ($a['RESOURCE_ID']??null)===$uuid
            && ($a['CORRELATION_ID']??null)===$p::correlation() && ($a['REQUEST_ID']??null)===$p::correlation()
            && ($a['ACTOR_TYPE']??null)==='PROCESS' && ($a['SOURCE_CHANNEL']??null)==='MIGRACIO'
            && in_array($a['SOURCE_ENVIRONMENT']??null,['TEST','DEVELOPMENT'],true)
            && ($a['REASON_CODE']??null)==='APPROVED_LINEAGE_ANNOTATION'
            && ($a['BEFORE_HASH']??null)===self::snapshotHash($before) && ($a['AFTER_HASH']??null)===self::snapshotHash($expected),
            'Historical lineage audit identity or snapshots differ');
        $p::need(($o['OPERATION_TYPE']??null)===$p::ACTION && ($o['UUID_FACTURA']??null)===$uuid
            && ($o['CORRELATION_ID']??null)===$p::correlation() && ($o['SOURCE_TYPE']??null)==='HISTORIC_WEB_FACTURES'
            && (string)($o['SOURCE_ID']??'')===(string)$op['rectification']['legacy_id']
            && ($o['UUID_PAYMENT']??null)===null && ($o['FISCAL_IMPACT']??null)==='NONE' && ($o['ECONOMIC_IMPACT']??null)==='NONE'
            && ($o['STATUS']??null)==='COMPLETED' && ($o['REASON_CODE']??null)==='APPROVED_LINEAGE_ANNOTATION'
            && ($o['ACTOR_TYPE']??null)==='PROCESS' && ($o['SOURCE_CHANNEL']??null)==='MIGRACIO'
            && ($o['BEFORE_HASH']??null)===self::snapshotHash($before) && ($o['AFTER_HASH']??null)===self::snapshotHash($expected)
            && $p::hash(self::json($o['BEFORE_SNAPSHOT_JSON']??null))===$p::hash($before)
            && $p::hash(self::json($o['AFTER_SNAPSHOT_JSON']??null))===$p::hash($expected),
            'Historical lineage operational pair differs or asserts a financial effect');
        return $expected;
    }

    private static function annotationFor(\PDO $db,string $uuid,array $rawEdges): ?array
    {
        if(!self::scoped($uuid)) return null;
        $pair=self::pair($db,$uuid);
        if($pair['audit']===[]&&$pair['operational']===[]) return null;
        $annotation=self::validatePair($pair,$rawEdges);$bodies=[];
        foreach(array_keys($annotation['operation']['body_rows_sha256'])as $u)$bodies[$u]=self::body($db,$u);
        self::assertBody($annotation['operation'],$bodies);
        return $annotation;
    }

    public static function projectLinks(\PDO $db,array $rawEdges): array
    {
        $groups=[];foreach($rawEdges as $edge)$groups[$edge['UUID_FACTURA_RECTIFICATIVA']][]=$edge;
        $annotations=[];
        foreach($groups as $uuid=>$edges)$annotations[$uuid]=self::annotationFor($db,$uuid,$edges);
        $effective=[];
        foreach($rawEdges as $edge) {
            $a=$annotations[$edge['UUID_FACTURA_RECTIFICATIVA']];
            if($a!==null) {
                $edge['RAW_UUID_FACTURA_RECTIFICADA']=$edge['UUID_FACTURA_RECTIFICADA'];
                $edge['UUID_FACTURA_RECTIFICADA']=$a['operation']['effective_parent']['uuid'];
                if(array_key_exists('RECTIFICADA_NUM_VISIBLE',$edge))$edge['RECTIFICADA_NUM_VISIBLE']=$a['operation']['effective_parent']['number'];
                $edge['HISTORICAL_LINEAGE_ANNOTATION']=['decision_id'=>$a['decision_id'],'artifact_sha256'=>$a['artifact_sha256'],
                    'raw_parent'=>$a['operation']['raw_parent'],'effective_parent'=>$a['operation']['effective_parent'],'raw_row_preserved'=>true];
            }
            $effective[]=$edge;
        }
        return $effective;
    }

    public static function forInvoice(\PDO $db,array $invoice): ?array
    {
        $uuid=(string)($invoice['UUID_FACTURA']??'');if(!self::scoped($uuid))return null;
        $edges=self::rows($db,'SELECT * FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=? ORDER BY ID',[$uuid]);
        $a=self::annotationFor($db,$uuid,$edges);if($a===null)return null;
        return ['status'=>'APPROVED_DOCUMENTARY_LINEAGE','raw_parent'=>$a['operation']['raw_parent'],
            'effective_parent'=>$a['operation']['effective_parent'],'raw_edge_preserved'=>true,
            'decision_id'=>$a['decision_id'],'artifact_sha256'=>$a['artifact_sha256'],'financial_effect'=>'NONE'];
    }

    /** All stored edges remain available separately; no writes or financial resolution. */
    public static function effectiveEdges(\PDO $db): array
    {
        return self::projectLinks($db,self::rows($db,'SELECT * FROM factura_rectificacio ORDER BY ID'));
    }

    public static function scopeHashesFor(array $uuids): array
    {
        $hashes=[];foreach($uuids as $uuid)if(is_string($uuid))$hashes[hash('sha256',$uuid)]=true;
        $needed=[];foreach(self::ROLE_UUID_SHA256 as $rHash=>$roles)foreach($roles as $roleHash)if(isset($hashes[$roleHash])){$needed[$rHash]=true;break;}
        return array_keys($needed);
    }

    public static function closureFromEdges(array $seeds,array $edges): array
    {
        $known=[];foreach($seeds as $uuid)if(is_string($uuid)&&$uuid!=='')$known[$uuid]=true;
        $changed=true;$depth=0;
        while($changed&&$depth++<50){$changed=false;foreach($edges as $e)if(isset($known[$e['UUID_FACTURA_RECTIFICATIVA']])||isset($known[$e['UUID_FACTURA_RECTIFICADA']]))foreach([$e['UUID_FACTURA_RECTIFICATIVA'],$e['UUID_FACTURA_RECTIFICADA']]as $uuid)if(!isset($known[$uuid])){$known[$uuid]=true;$changed=true;}}
        HistoricalInvoiceLineageCorrectionPermit::need(!$changed,'Historical family exceeds safe traversal depth');
        $uuids=array_keys($known);sort($uuids,SORT_STRING);return $uuids;
    }

    private static function rawFamily(\PDO $db,array $seeds): array
    {
        $known=[];foreach($seeds as $uuid)if(is_string($uuid)&&$uuid!=='')$known[$uuid]=true;
        $frontier=array_keys($known);$edges=[];$depth=0;
        while($frontier!==[]&&$depth++<50){
            sort($frontier,SORT_STRING);$marks=implode(',',array_fill(0,count($frontier),'?'));
            $rows=self::rows($db,'SELECT * FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA IN ('.$marks.') OR UUID_FACTURA_RECTIFICADA IN ('.$marks.') ORDER BY ID LIMIT 10001',[...$frontier,...$frontier]);
            HistoricalInvoiceLineageCorrectionPermit::need(count($rows)<=10000,'Historical family read exceeds reviewed bound');
            $next=[];foreach($rows as $e){$edges[(string)$e['ID']]=$e;foreach([$e['UUID_FACTURA_RECTIFICATIVA'],$e['UUID_FACTURA_RECTIFICADA']]as $uuid)if(!isset($known[$uuid])){$known[$uuid]=true;$next[]=$uuid;}}
            $frontier=$next;
        }
        HistoricalInvoiceLineageCorrectionPermit::need($frontier===[],'Historical raw family exceeds safe traversal depth');
        return ['uuids'=>array_keys($known),'edges'=>array_values($edges)];
    }

    public static function effectiveFamily(\PDO $db,array $invoiceUuids): array
    {
        if($invoiceUuids===[])return ['uuids'=>[],'edges'=>[]];
        $raw=self::rawFamily($db,$invoiceUuids);$needed=self::scopeHashesFor($raw['uuids']);$annotations=[];
        // An unrelated family never loads annotation records or historic bodies.
        if($needed!==[]){
            $p=HistoricalInvoiceLineageCorrectionPermit::class;
            $auditMeta=self::rows($db,"SELECT RESOURCE_ID FROM sif_audit_event WHERE CORRELATION_ID=? AND ACTION=? AND RESOURCE_TYPE='FACTURA' ORDER BY ID LIMIT 4",[$p::correlation(),$p::ACTION]);
            $opMeta=self::rows($db,'SELECT UUID_FACTURA FROM operational_event WHERE CORRELATION_ID=? AND OPERATION_TYPE=? ORDER BY ID LIMIT 4',[$p::correlation(),$p::ACTION]);
            $candidates=[];foreach($auditMeta as $m)$candidates[hash('sha256',$m['RESOURCE_ID'])]=$m['RESOURCE_ID'];foreach($opMeta as $m)$candidates[hash('sha256',$m['UUID_FACTURA'])]=$m['UUID_FACTURA'];
            $batchExists=$auditMeta!==[]||$opMeta!==[];
            foreach($raw['edges']as $e)if(self::scoped($e['UUID_FACTURA_RECTIFICATIVA']))$candidates[hash('sha256',$e['UUID_FACTURA_RECTIFICATIVA'])]=$e['UUID_FACTURA_RECTIFICATIVA'];
            $handled=[];
            for($round=0;$round<3;$round++){
                $more=false;$expand=$raw['uuids'];
                foreach($needed as $rHash){
                    if(isset($handled[$rHash]))continue;$handled[$rHash]=true;
                    if(!$batchExists)continue;
                    $p::need(isset($candidates[$rHash]),'Relevant historical lineage annotation metadata is missing');
                    $uuid=$candidates[$rHash];$edges=self::rows($db,'SELECT * FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=? ORDER BY ID',[$uuid]);
                    $ann=self::annotationFor($db,$uuid,$edges);$p::need($ann!==null,'Relevant historical lineage annotation cohort is partial');
                    $annotations[$uuid]=$ann;$expand[]=$ann['operation']['effective_parent']['uuid'];$expand[]=$uuid;$more=true;
                }
                if(!$more)break;
                $raw=self::rawFamily($db,array_values(array_unique($expand)));$needed=self::scopeHashesFor($raw['uuids']);
            }
        }
        $effective=[];foreach($raw['edges']as $e){$a=$annotations[$e['UUID_FACTURA_RECTIFICATIVA']]??null;if($a!==null){$e['RAW_UUID_FACTURA_RECTIFICADA']=$e['UUID_FACTURA_RECTIFICADA'];$e['UUID_FACTURA_RECTIFICADA']=$a['operation']['effective_parent']['uuid'];$e['HISTORICAL_LINEAGE_ANNOTATION']=['decision_id'=>$a['decision_id'],'artifact_sha256'=>$a['artifact_sha256'],'raw_parent'=>$a['operation']['raw_parent'],'effective_parent'=>$a['operation']['effective_parent'],'raw_row_preserved'=>true];}$effective[]=$e;}
        $uuids=self::closureFromEdges($invoiceUuids,$effective);$set=array_fill_keys($uuids,true);$selected=[];
        $marks=implode(',',array_fill(0,count($uuids),'?'));
        if($uuids===[])return ['uuids'=>[],'edges'=>[]];
        $headers=self::rows($db,'SELECT UUID_FACTURA,NUM_VISIBLE FROM factura WHERE UUID_FACTURA IN ('.$marks.')',$uuids);
        $numbers=[];foreach($headers as $h)$numbers[$h['UUID_FACTURA']]=$h['NUM_VISIBLE'];
        foreach($effective as $e)if(isset($set[$e['UUID_FACTURA_RECTIFICATIVA']])||isset($set[$e['UUID_FACTURA_RECTIFICADA']])){
            HistoricalInvoiceLineageCorrectionPermit::need(isset($numbers[$e['UUID_FACTURA_RECTIFICATIVA']],$numbers[$e['UUID_FACTURA_RECTIFICADA']]),'Effective historical family header missing');
            $e['RECTIFICATIVA_NUM_VISIBLE']=$numbers[$e['UUID_FACTURA_RECTIFICATIVA']];$e['RECTIFICADA_NUM_VISIBLE']=$numbers[$e['UUID_FACTURA_RECTIFICADA']];$selected[]=$e;
        }
        return ['uuids'=>$uuids,'edges'=>$selected];
    }
}
