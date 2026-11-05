<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** Adds reviewed metadata only. It has no invoice/payment/fiscal write path. */
final class HistoricalInvoiceDuplicateAnnotationService
{
    public function __construct(private TransactionRunner $transactions,
        private ?OperationalEventRepository $operations = null,
        private ?SifAuditEventRepository $audits = null)
    {
        $this->operations ??= new OperationalEventRepository(new UuidGenerator());
        $this->audits ??= new SifAuditEventRepository(new UuidGenerator());
    }

    public function plan(HistoricalInvoiceDuplicateAnnotationPolicy $policy,array $context): array
    {
        return $this->annotate($policy,$context,true);
    }

    public function annotate(HistoricalInvoiceDuplicateAnnotationPolicy $policy,array $context,bool $dryRun=false): array
    {
        foreach(['request_id','correlation_id','source_environment'] as $field) {
            self::need(is_string($context[$field]??null) && trim($context[$field])!==''
                && strlen($context[$field])<=120,'HISTORICAL_ANNULMENT_AUDIT_CONTEXT_REQUIRED');
        }
        self::need(in_array($context['source_environment'],['TEST','DEV','DEVELOPMENT'],true),
            'HISTORICAL_ANNULMENT_NONPRODUCTION_CONTEXT_REQUIRED');
        return $this->transactions->run(function(PDO $db) use($policy,$context,$dryRun):array {
            self::need($db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql','HISTORICAL_ANNULMENT_MYSQL_REQUIRED');
            $expected=$policy->documents();$actual=[];$claims=[];$uuids=[];
            foreach($expected as $id=>$document) {
                $rows=self::rows($db,"SELECT * FROM historical_invoice_legacy_coverage
                    WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND SOURCE_ID=?",[$id]);
                self::need(count($rows)===1,'HISTORICAL_ANNULMENT_SOURCE_CLAIM_NOT_UNIQUE');
                $claim=$rows[0];$uuid=$claim['UUID_FACTURA'];
                self::need(self::uuid($uuid)&&!isset($uuids[$uuid]),'HISTORICAL_ANNULMENT_CLAIM_UUID_CHANGED');
                $claims[$id]=$claim;$uuids[$uuid]=true;
            }
            // The common invoice row serializes competing annotation commands.
            // Lock all involved members/originals in one deterministic order.
            $ordered=array_keys($uuids);sort($ordered,SORT_STRING);
            foreach($ordered as $uuid) {
                self::need(count(self::rows($db,'SELECT UUID_FACTURA FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$uuid]))===1,
                    'HISTORICAL_ANNULMENT_LOCK_TARGET_MISSING');
            }
            foreach($expected as $id=>$document) {
                $again=self::rows($db,"SELECT * FROM historical_invoice_legacy_coverage
                    WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND SOURCE_ID=? FOR UPDATE",[$id]);
                self::need($again===[$claims[$id]],'HISTORICAL_ANNULMENT_CLAIM_CHANGED_DURING_LOCK');
                $snapshot=self::snapshot($db,$claims[$id]['UUID_FACTURA']);
                self::assertReviewedBody($snapshot,$document,$claims[$id]);$actual[$id]=$snapshot;
            }
            $created=$reused=$planned=0;$results=[];
            foreach($policy->groups() as $group) {
                $originalId=$group['original_legacy_id'];$originalUuid=$claims[$originalId]['UUID_FACTURA'];
                $total=null;$members=[];
                foreach($group['member_legacy_ids'] as $id) {
                    $snapshot=$actual[$id];$parents=$snapshot['rectification_links'];
                    self::need(count($parents)===1 && $parents[0]['UUID_FACTURA_RECTIFICADA']===$originalUuid
                        && $parents[0]['MODE_RECTIFICACIO']==='DIFERENCIES'
                        && trim((string)$parents[0]['MOTIU'])!=='','HISTORICAL_ANNULMENT_TYPED_ORIGINAL_CHANGED');
                    $amount=DecimalAmount::normalize($snapshot['invoice']['TOTAL']);
                    self::need(DecimalAmount::cents($amount)<0 && ($total===null||$total===$amount),
                        'HISTORICAL_ANNULMENT_MEMBER_AMOUNT_CHANGED');$total=$amount;
                    $members[]=['legacy_id'=>$id,'uuid_factura'=>$claims[$id]['UUID_FACTURA'],
                        'snapshot_sha256'=>HistoricalInvoiceDuplicateAnnotationPolicy::hash($snapshot)];
                }
                $sourceBinding=HistoricalInvoiceDuplicateAnnotationPolicy::sourceBinding($group,$expected);
                HistoricalInvoiceDuplicateAnnotationPolicy::assertApprovedSourceBinding($sourceBinding);
                $groupKey=HistoricalInvoiceDuplicateAnnotationPolicy::hash($sourceBinding);
                foreach($members as $member) {
                    $annotation=['format'=>'PRISMA_HISTORICAL_SAME_ANNULMENT_ANNOTATION_V1',
                        'decision_id'=>HistoricalInvoiceDuplicateAnnotationPolicy::DECISION_ID,
                        'policy_sha256'=>HistoricalInvoiceDuplicateAnnotationPolicy::POLICY_SHA256,
                        'artifact_sha256'=>HistoricalInvoiceDuplicateAnnotationPolicy::ARTIFACT_SHA256,
                        'group_key'=>$groupKey,'source_binding'=>$sourceBinding,'members'=>$members,
                        'original_uuid_factura'=>$originalUuid,
                        'original_snapshot_sha256'=>HistoricalInvoiceDuplicateAnnotationPolicy::hash($actual[$originalId]),
                        'uuid_factura'=>$member['uuid_factura'],
                        'aggregation_representative_legacy_id'=>$group['representative_legacy_id'],
                        'aggregation_only_not_bank_or_legal_priority'=>true,
                        'counted_in_effective_annulment'=>$member['legacy_id']===$group['representative_legacy_id'],
                        'raw_document_total_preserved'=>$total,'new_money_or_right_created'=>false];
                    $existing=self::storedPair($db,$member['uuid_factura']);
                    if($existing!==null) {
                        self::need(HistoricalInvoiceDuplicateAnnotationPolicy::hash($existing)===HistoricalInvoiceDuplicateAnnotationPolicy::hash($annotation),
                            'HISTORICAL_ANNULMENT_EXISTING_ANNOTATION_DIVERGES');$reused++;
                    } elseif($dryRun) {
                        $planned++;
                    } else {
                        $occurred=(new \DateTimeImmutable('now',new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
                        $hash=HistoricalInvoiceDuplicateAnnotationPolicy::hash($annotation);
                        $this->operations->append($db,[
                            'operation_type'=>HistoricalInvoiceDuplicateAnnotationPolicy::OPERATION,
                            'source_type'=>'HISTORIC_WEB_FACTURES','source_id'=>$member['legacy_id'],
                            'uuid_factura'=>$member['uuid_factura'],'uuid_payment'=>null,
                            'fiscal_impact'=>'HISTORICAL_NO_VERIFACTU','economic_impact'=>'NONE','status'=>'COMPLETED',
                            'reason_code'=>HistoricalInvoiceDuplicateAnnotationPolicy::REASON,'before_snapshot'=>null,
                            'after_snapshot'=>HistoricalInvoiceDuplicateAnnotationPolicy::canonical($annotation),'actor_type'=>'PROCESS',
                            'actor_id'=>$context['actor_id']??null,'source_channel'=>'MIGRACIO',
                            'correlation_id'=>$context['correlation_id'],'occurred_at'=>$occurred]);
                        $this->audits->append($db,[
                            'request_id'=>$context['request_id'],'correlation_id'=>$context['correlation_id'],
                            'action'=>HistoricalInvoiceDuplicateAnnotationPolicy::ACTION,'result'=>'SUCCEEDED',
                            'resource_type'=>'FACTURA','resource_id'=>$member['uuid_factura'],
                            'source_environment'=>$context['source_environment'],'source_channel'=>'MIGRACIO',
                            'actor_type'=>'PROCESS','actor_id'=>$context['actor_id']??null,
                            'reason_code'=>HistoricalInvoiceDuplicateAnnotationPolicy::REASON,
                            'before_hash'=>null,'after_hash'=>$hash,'changeset'=>$annotation,'occurred_at'=>$occurred]);
                        $durable=self::storedPair($db,$member['uuid_factura']);
                        self::need($durable!==null && HistoricalInvoiceDuplicateAnnotationPolicy::hash($durable)===$hash,
                            'HISTORICAL_ANNULMENT_PAIRED_APPEND_NOT_CONFIRMED');$created++;
                    }
                    $results[]=['uuid_factura'=>$member['uuid_factura'],'group_key'=>$groupKey,
                        'counted_in_effective_annulment'=>$annotation['counted_in_effective_annulment']];
                }
            }
            self::need($created+$reused+$planned===9,'HISTORICAL_ANNULMENT_COMPLETE_NINE_MEMBER_SCOPE_REQUIRED');
            return ['status'=>$dryRun?'QUALIFIED_PREVIEW':'QUALIFIED','created_annotations'=>$created,
                'reused_annotations'=>$reused,'planned_annotations'=>$planned,'dry_run'=>$dryRun,
                'groups'=>4,'members'=>$results,'invoice_rows_modified'=>false,'money_or_rights_created'=>false,
                'fiscal_records_created'=>false,'migration_ledger_modified'=>false];
        });
    }

    /** Snapshot metadata only; this method never changes any invoice or link. */
    public static function snapshot(PDO $db,string $uuid): array
    {
        $invoice=self::rows($db,'SELECT * FROM factura WHERE UUID_FACTURA=?',[$uuid]);
        self::need(count($invoice)===1,'HISTORICAL_ANNULMENT_INVOICE_ABSENT_OR_NONUNIQUE');
        return ['invoice'=>$invoice[0],
            'lines'=>self::rows($db,'SELECT * FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ORDRE,ID',[$uuid]),
            'relations'=>self::rows($db,'SELECT * FROM fact_rels WHERE UUID_FACTURA=? ORDER BY ID',[$uuid]),
            'rectification_links'=>self::rows($db,'SELECT * FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=? ORDER BY UUID_FACTURA_RECTIFICADA',[$uuid])];
    }

    private static function assertReviewedBody(array $s,array $expected,array $claim): void
    {
        $invoice=$s['invoice'];
        self::need($invoice['ESTAT_FACTURA']==='HISTORICAL' && $invoice['ESTAT_AEAT']==='NO_VERIFACTU'
            && $invoice['SOURCE_CHANNEL']==='MIGRACIO' && $invoice['IDEMPOTENCY_KEY']===$claim['IDEMPOTENCY_KEY']
            && $invoice['IDEMPOTENCY_PAYLOAD_HASH']===$expected['material_sha256'],
            'HISTORICAL_ANNULMENT_DOCUMENT_PROVENANCE_CHANGED');
        self::assertColumns($invoice,$expected['header']);
        self::need(count($s['lines'])===count($expected['lines']),'HISTORICAL_ANNULMENT_LINES_CHANGED');
        foreach($expected['lines'] as $i=>$line)self::assertColumns($s['lines'][$i],$line);
        $origins=array_values(array_filter($s['relations'],static fn(array $r):bool=>$r['SOURCE_TYPE']==='HISTORIC_WEB_FACTURES'));
        self::need(count($origins)===1 && (string)$origins[0]['SOURCE_ID']===(string)$expected['legacy_id']
            && $origins[0]['RELATION_TYPE']==='HISTORIC_LINK','HISTORICAL_ANNULMENT_SOURCE_RELATION_CHANGED');
    }

    private static function assertColumns(array $actual,array $expected): void
    {
        $numeric=['ANY_FACT','NUM_SEQ','EMESA_ABANS_COBRAMENT','E_FACT','IMPORT_BASE','DESC_IMPORT','BASE_IMPOSABLE',
            'IVA_PCT','IVA_IMPORT','INVERSIO_SUBJECTE_PASSIU','RECARREC_EQUIVALENCIA_PCT','RECARREC_EQUIVALENCIA_IMPORT',
            'TOTAL','ORDRE','QUANTITAT','PREU_UNITARI','DESC_ID','DESC_PCT','SOURCE_ID'];
        foreach($expected as $key=>$value) {
            self::need(array_key_exists($key,$actual),'HISTORICAL_ANNULMENT_REVIEWED_COLUMN_ABSENT');$got=$actual[$key];
            if($got===null || $value===null) {self::need($got===$value,'HISTORICAL_ANNULMENT_REVIEWED_NULL_DIFFERS');continue;}
            if(in_array($key,$numeric,true)) {
                self::need(self::decimal($got)===self::decimal($value),'HISTORICAL_ANNULMENT_REVIEWED_NUMERIC_DIFFERS');
            } else self::need((is_string($got)||is_int($got))&&(is_string($value)||is_int($value))
                && (string)$got===(string)$value,'HISTORICAL_ANNULMENT_REVIEWED_CELL_DIFFERS');
        }
    }

    private static function decimal(mixed $v): string
    {
        self::need((is_string($v)||is_int($v)) && preg_match('/^(-?)([0-9]+)(?:\.([0-9]+))?$/D',(string)$v,$m)===1,
            'HISTORICAL_ANNULMENT_EXACT_NUMERIC_REQUIRED');
        $whole=ltrim($m[2],'0');$whole=$whole===''?'0':$whole;$fraction=rtrim($m[3]??'','0');
        return ($m[1]==='-'&&($whole!=='0'||$fraction!=='')?'-':'').$whole.($fraction===''?'':'.'.$fraction);
    }

    public static function storedPair(PDO $db,string $uuid): ?array
    {
        $audits=self::rows($db,'SELECT * FROM sif_audit_event WHERE RESOURCE_TYPE=\'FACTURA\' AND RESOURCE_ID=? AND ACTION=?',
            [$uuid,HistoricalInvoiceDuplicateAnnotationPolicy::ACTION]);
        $ops=self::rows($db,'SELECT * FROM operational_event WHERE UUID_FACTURA=? AND OPERATION_TYPE=?',
            [$uuid,HistoricalInvoiceDuplicateAnnotationPolicy::OPERATION]);
        if($audits===[] && $ops===[])return null;
        self::need(count($audits)===1&&count($ops)===1,'HISTORICAL_ANNULMENT_PAIR_ABSENT_OR_MULTIPLE');
        $a=$audits[0];$o=$ops[0];
        self::need($a['RESULT']==='SUCCEEDED'&&$a['REASON_CODE']===HistoricalInvoiceDuplicateAnnotationPolicy::REASON
            &&$a['SOURCE_CHANNEL']==='MIGRACIO'&&$a['ACTOR_TYPE']==='PROCESS'&&$a['BEFORE_HASH']===null&&$a['ERROR_CODE']===null
            &&in_array($a['SOURCE_ENVIRONMENT'],['TEST','DEV','DEVELOPMENT'],true)
            &&$o['STATUS']==='COMPLETED'&&$o['REASON_CODE']===HistoricalInvoiceDuplicateAnnotationPolicy::REASON
            &&$o['SOURCE_TYPE']==='HISTORIC_WEB_FACTURES'&&$o['SOURCE_CHANNEL']==='MIGRACIO'
            &&$o['ACTOR_TYPE']==='PROCESS'&&$o['FISCAL_IMPACT']==='HISTORICAL_NO_VERIFACTU'
            &&$o['ECONOMIC_IMPACT']==='NONE'&&$o['UUID_PAYMENT']===null&&$o['BEFORE_HASH']===null
            &&$o['BEFORE_SNAPSHOT_JSON']===null&&$a['CORRELATION_ID']===$o['CORRELATION_ID']
            &&$a['ACTOR_ID']===$o['ACTOR_ID']&&$a['OCCURRED_AT']===$o['OCCURRED_AT'],
            'HISTORICAL_ANNULMENT_PAIRED_TRACE_CHANGED');
        try {$left=json_decode($a['CHANGESET_JSON'],true,64,JSON_THROW_ON_ERROR);
            $right=json_decode($o['AFTER_SNAPSHOT_JSON'],true,64,JSON_THROW_ON_ERROR);}
        catch(\JsonException){throw SifException::conflict('HISTORICAL_ANNULMENT_PAIRED_JSON_INVALID');}
        self::need(is_array($left)&&is_array($right),'HISTORICAL_ANNULMENT_PAIRED_OBJECT_REQUIRED');
        $h=HistoricalInvoiceDuplicateAnnotationPolicy::hash($left);
        // OperationalEventRepository hashes JSON insertion order; accept only
        // its exact serialized snapshot digest, never a caller-provided hash.
        $operationHash=hash('sha256',json_encode(HistoricalInvoiceDuplicateAnnotationPolicy::canonical($right),
            JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
        self::need($h===HistoricalInvoiceDuplicateAnnotationPolicy::hash($right)&&$a['AFTER_HASH']===$h
            &&$o['AFTER_HASH']===$operationHash,'HISTORICAL_ANNULMENT_PAIRED_HASH_DIFFERS');
        self::need(is_array($left['members']??null)&&array_is_list($left['members']),
            'HISTORICAL_ANNULMENT_PAIRED_MEMBERS_INVALID');
        $matching=array_values(array_filter($left['members'],static fn($r):bool=>is_array($r)&&($r['uuid_factura']??null)===$uuid));
        self::need(count($matching)===1&&(string)$o['SOURCE_ID']===(string)$matching[0]['legacy_id'],
            'HISTORICAL_ANNULMENT_PAIRED_SOURCE_ID_CHANGED');
        return $left;
    }

    public static function rows(PDO $db,string $sql,array $params): array
    {
        $s=$db->prepare($sql);self::need($s instanceof \PDOStatement&&$s->execute($params)===true
            &&$s->errorCode()==='00000','HISTORICAL_ANNULMENT_READ_FAILED');$r=$s->fetchAll(PDO::FETCH_ASSOC);
        self::need(is_array($r)&&count($r)<=100,'HISTORICAL_ANNULMENT_BOUNDED_READ_REQUIRED');return $r;
    }
    public static function uuid(mixed $s): bool { return is_string($s)&&preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$s)===1; }
    private static function need(bool $ok,string $code): void { HistoricalInvoiceDuplicateAnnotationPolicy::need($ok,$code); }
}
