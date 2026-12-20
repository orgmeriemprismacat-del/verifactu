<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;

/**
 * #2007/#2177: confirm a manual fiscal replacement that has already been
 * performed by UC074/UC005 and the ordinary SIF issuer. This owner does not
 * classify a new tax event, issue documents, move receipts or mutate WEB.
 * The proof is signed with the original operation and independently read
 * from SIF before consuming the NEW attempt and again at the actual commit.
 */
final class TransitionalCourseChangeFiscalResolution
{
    private static function check(bool $valid):void
    {
        if (!$valid) throw new \DomainException('REVIEW: manual course-change fiscal resolution differs or is incomplete');
    }

    private static function uuid(mixed $v):bool
    {
        return is_string($v)&&preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$v)===1;
    }

    private static function sha(mixed $v):bool
    {
        return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;
    }

    private static function cents(mixed $v):int
    {
        self::check((is_string($v)||is_int($v))&&preg_match('/^-?(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D',(string)$v)===1);
        $s=(string)$v;$negative=str_starts_with($s,'-');
        [$whole,$fraction]=array_pad(explode('.',ltrim($s,'-'),2),2,'');
        $n=(int)$whole*100+(int)str_pad($fraction,2,'0');
        return $negative?-$n:$n;
    }

    /** The reference in the staged preparation is stable; the immutable
     * post-stage document identifiers are added to both final signatures.
     * Unscoped approvals cannot smuggle a replacement proof. */
    public static function envelope(array $a):?array
    {
        $scope=$a['requires_invoice_scope']??null;
        $planned=array_key_exists('fiscal_plan',$a);
        $provided=array_key_exists('manual_fiscal_resolution',$a);
        if ($scope===false) {
            self::check(!$planned&&!$provided);
            return null;
        }
        self::check($scope===true&&(!$planned||$a['fiscal_plan']==='MANUAL_REPLACEMENT')
            &&($a['fiscal_resolved']??null)===true&&($a['fiscal_action']??null)==='NONE');
        $p=$a['manual_fiscal_resolution']??null;
        $m=$a['invoice_scope_proposal']['manifest']??null;
        self::check(is_array($p)&&count($p)===5&&is_array($m)
            &&($p['schema']??null)==='UC071_MANUAL_FISCAL_RESOLUTION_V1');
        foreach (['classification_event_uuid','rectification_invoice_uuid','rectification_audit_event_uuid',
            'rectification_operational_event_uuid'] as $k) self::check(self::uuid($p[$k]??null));
        self::check(self::uuid($m['source_invoice']??null)&&self::uuid($m['destination_invoice']??null)
            &&count(array_unique([$m['source_invoice'],$m['destination_invoice'],$p['rectification_invoice_uuid']]))===3
            &&$p['classification_event_uuid']!==$p['rectification_audit_event_uuid']);
        // Stable key order for persistence and retries (MySQL JSON may reorder).
        ksort($p,SORT_STRING);
        return $p;
    }

    private static function exactInvoice(array $row,string $uuid,array $statuses):void
    {
        self::check(($row['UUID_FACTURA']??null)===$uuid&&in_array($row['ESTAT_FACTURA']??null,$statuses,true)
            &&trim((string)($row['NUM_VISIBLE']??''))!==''&&trim((string)($row['DATA_EMISSIO']??''))!==''
            &&(int)($row['ISSUE_ORDER']??0)>0);
    }

    private static function nif(mixed $v):string
    {
        self::check(is_string($v));
        $s=strtoupper((string)preg_replace('/[\s.\-]+/','',trim($v)));
        self::check($s!=='');
        return $s;
    }

    private static function json(mixed $raw):array
    {
        self::check(is_string($raw));
        $p=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        self::check(is_array($p));
        return $p;
    }

    /** Single original SIF F1, full negative correction and a distinct
     * replacement F1. Multiple/historical/partly corrected documents need
     * their own reviewed scope; never infer a correction from a price delta.
     * Pure comparison is also exercised by synthetic, no-DB regression tests. */
    public static function verify(array $a,array $partition,int $originalPrice,array $source,array $rect,array $destination,
        array $sourceRelations,array $destinationRelations,array $sourceRectifications,array $rectificationSources,array $destinationRectifications,
        array $classification,array $terminal,array $operational,array $destinationAllocations):void
    {
        $p=self::envelope($a);
        self::check($p!==null&&$originalPrice>0);
        $m=$a['invoice_scope_proposal']['manifest'];
        $sourceId=$m['source_invoice'];$destId=$m['destination_invoice'];$rectId=$p['rectification_invoice_uuid'];
        self::exactInvoice($source,$sourceId,['ISSUED','RECTIFIED']);
        self::exactInvoice($rect,$rectId,['ISSUED']);
        self::exactInvoice($destination,$destId,['ISSUED']);
        self::check(($source['TIPUS_SERIE']??null)==='A'&&($destination['TIPUS_SERIE']??null)==='A'
            &&($source['TIPUS_FACTURA']??null)==='F1'&&($destination['TIPUS_FACTURA']??null)==='F1'
            &&in_array($rect['TIPUS_FACTURA']??null,['R1','R3','R4'],true)
            &&self::nif($source['BILLING_NIF_CIF']??null)===self::nif($rect['BILLING_NIF_CIF']??null)
            &&self::nif($source['BILLING_NIF_CIF']??null)===self::nif($destination['BILLING_NIF_CIF']??null));
        $original=self::cents($source['TOTAL']??null);
        $replacement=self::cents($destination['TOTAL']??null);
        $before=$source['EMESA_ABANS_COBRAMENT']??null;
        $targetBefore=$destination['EMESA_ABANS_COBRAMENT']??null;
        $paid=$a['amounts']['paid']??null;
        $coverage=$partition['invoice_destination_coverage']??null;
        self::check(is_int($paid)&&$paid>0&&$original>0&&$replacement>0
            &&in_array($before,[0,1,'0','1'],true)&&in_array($targetBefore,[0,1,'0','1'],true)
            &&$original===((int)$before===1?$originalPrice:$paid)
            &&self::cents($rect['TOTAL']??null)===-$original
            &&is_array($coverage)&&$replacement===($coverage['destination_line_cents']??null)
            &&(($coverage['mode']??null)!=='RECEIVED_ONLY'||((int)$before===0&&(int)$targetBefore===0))
            &&($replacement<=$m['amount_cents']||(int)$targetBefore===1)
            &&((int)$before===0||$coverage['mode']==='FULL_OBLIGATION'));
        self::check(self::exclusive($sourceRelations,$m['source_enrollment_id'])
            &&self::exclusive($destinationRelations,$m['target_enrollment_id'])
            &&$sourceRectifications===[$rectId]&&$rectificationSources===[$sourceId]
            &&$destinationRectifications===[]&&$destinationAllocations===[]);
        // Reuse the durable UC074 decision and UC005 terminal records. Do not
        // run either command here (UC005 has already committed the document).
        self::check(($classification['UUID_EVENT']??null)===$p['classification_event_uuid']
            &&($classification['ACTION']??null)==='FISCAL_CORRECTION_CLASSIFIED'
            &&($classification['RESULT']??null)==='SUCCEEDED'&&($classification['RESOURCE_TYPE']??null)==='FACTURA'
            &&($classification['RESOURCE_ID']??null)===$sourceId
            &&($classification['SOURCE_ENVIRONMENT']??null)==='DEV');
        $change=self::json($classification['CHANGESET_JSON']??null);
        $decision=$change['classification']??null;
        $fingerprint=$change['correction_fingerprint']??null;
        $sourceFingerprint=$change['source_fingerprint']??null;
        $reason=$classification['REASON_CODE']??null;
        self::check(is_array($decision)&&($decision['decision']??null)==='RECTIFICATION'
            &&($decision['source_uc']??null)==='UC-74'&&is_string($reason)&&$reason!==''
            &&($decision['reason_code']??null)===$reason&&($decision['invoice_type']??null)===$rect['TIPUS_FACTURA']
            &&($decision['rectification_mode']??null)==='DIFERENCIES'
            &&self::sha($fingerprint)&&self::sha($sourceFingerprint));
        self::check(($terminal['UUID_EVENT']??null)===$p['rectification_audit_event_uuid']
            &&($terminal['ACTION']??null)==='RECTIFICATION_CONFIRM'
            &&in_array($terminal['RESULT']??null,['SUCCEEDED','REUSED'],true)
            &&($terminal['RESOURCE_TYPE']??null)==='FACTURA'&&($terminal['RESOURCE_ID']??null)===$rectId
            &&($terminal['SOURCE_ENVIRONMENT']??null)==='DEV'&&($terminal['REASON_CODE']??null)===$reason);
        $end=self::json($terminal['CHANGESET_JSON']??null)['classification']??null;
        self::check(is_array($end)&&($end['decision_event_uuid']??null)===$p['classification_event_uuid']
            &&($end['correction_fingerprint']??null)===$fingerprint
            &&($end['source_fingerprint']??null)===$sourceFingerprint
            &&($end['source_fingerprints']??null)===[$sourceId=>$sourceFingerprint]
            &&($end['invoice_type']??null)===$rect['TIPUS_FACTURA']&&($end['rectification_mode']??null)==='DIFERENCIES'
            &&($end['reason_code']??null)===$reason);
        $after=self::json($operational['AFTER_SNAPSHOT_JSON']??null);
        self::check(($operational['UUID_OPERATIONAL_EVENT']??null)===$p['rectification_operational_event_uuid']
            &&($operational['OPERATION_TYPE']??null)==='RECTIFICATION'
            &&($operational['UUID_FACTURA']??null)===$rectId&&($operational['REASON_CODE']??null)===$reason
            &&in_array($operational['STATUS']??null,['COMMITTED','REUSED'],true)
            &&is_string($terminal['CORRELATION_ID']??null)&&$terminal['CORRELATION_ID']!==''
            &&($operational['CORRELATION_ID']??null)===$terminal['CORRELATION_ID']
            &&($after['uuid_factura_rectificada']??null)===$sourceId&&($after['uuid_factura_rectificativa']??null)===$rectId
            &&($after['mode']??null)==='DIFERENCIES'&&self::cents($after['total']??null)===-$original);
    }

    private static function exclusive(array $relations,int $id):bool
    {
        return count($relations)===1&&($relations[0]['SOURCE_TYPE']??null)==='INSCRIPCIO'
            &&(string)($relations[0]['SOURCE_ID']??'')===(string)$id
            &&($relations[0]['RELATION_TYPE']??null)==='ORIGIN';
    }

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        self::check($q!==false&&$q->execute($args));
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        self::check(count($rows)<=256);
        return $rows;
    }

    private static function one(PDO $db,string $sql,array $args):array
    {
        $rows=self::rows($db,$sql,$args);
        self::check(count($rows)===1);
        return $rows[0];
    }

    /** Under the existing owner's SIF transaction. No commits. Use this
     * for NEW only: a later legitimate payment/rectification must not
     * retroactively invalidate the immutable event on recovery. */
    public static function assertLocked(PDO $db,array $a,array $partition,int $originalPrice):void
    {
        $p=self::envelope($a);
        if ($p===null) return;
        self::check(getenv('SIF_ENV')==='development'&&$db->inTransaction()
            &&$db->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION);
        $m=$a['invoice_scope_proposal']['manifest'];
        $ids=[$m['source_invoice'],$m['destination_invoice'],$p['rectification_invoice_uuid']];
        sort($ids,SORT_STRING);$invoices=[];
        foreach ($ids as $id) $invoices[$id]=self::one($db,
            'SELECT f.UUID_FACTURA,f.ESTAT_FACTURA,f.NUM_VISIBLE,f.DATA_EMISSIO,f.TOTAL,f.TIPUS_SERIE,
                f.TIPUS_FACTURA,f.BILLING_NIF_CIF,f.EMESA_ABANS_COBRAMENT,
                (SELECT MIN(fr.FISCAL_ORDER) FROM factura_registres fr WHERE fr.UUID_FACTURA=f.UUID_FACTURA) AS ISSUE_ORDER
             FROM factura f WHERE f.UUID_FACTURA=? FOR UPDATE',[$id]);
        $source=$m['source_invoice'];$dest=$m['destination_invoice'];$rect=$p['rectification_invoice_uuid'];
        $relations=static fn(string $id):array=>self::rows($db,
            'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE FROM fact_rels WHERE UUID_FACTURA=? FOR UPDATE',[$id]);
        $corrected=static fn(string $id):array=>array_column(self::rows($db,
            'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? FOR UPDATE',[$id]),
            'UUID_FACTURA_RECTIFICATIVA');
        $sources=array_column(self::rows($db,'SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio
            WHERE UUID_FACTURA_RECTIFICATIVA=? FOR UPDATE',[$rect]),'UUID_FACTURA_RECTIFICADA');
        $audit=static fn(string $id):array=>self::one($db,
            'SELECT UUID_EVENT,ACTION,RESULT,RESOURCE_TYPE,RESOURCE_ID,SOURCE_ENVIRONMENT,REASON_CODE,CORRELATION_ID,CHANGESET_JSON
            FROM sif_audit_event WHERE UUID_EVENT=? FOR UPDATE',[$id]);
        $op=self::one($db,'SELECT UUID_OPERATIONAL_EVENT,OPERATION_TYPE,UUID_FACTURA,REASON_CODE,STATUS,CORRELATION_ID,AFTER_SNAPSHOT_JSON
            FROM operational_event WHERE UUID_OPERATIONAL_EVENT=? FOR UPDATE',[$p['rectification_operational_event_uuid']]);
        $allocations=self::rows($db,'SELECT UUID_PAYMENT FROM payment_allocation WHERE UUID_FACTURA=? FOR UPDATE',[$dest]);
        $classification=$audit($p['classification_event_uuid']);
        self::verify($a,$partition,$originalPrice,$invoices[$source],$invoices[$rect],$invoices[$dest],
            $relations($source),$relations($dest),$corrected($source),$sources,$corrected($dest),
            $classification,$audit($p['rectification_audit_event_uuid']),$op,$allocations);
        // Use the canonical UC074 source fingerprint reader, not another
        // locally invented invoice identity. The issued source must still
        // be identical to what UC005 actually corrected.
        $repo=new ManualPaymentInvoiceRepository();
        $invoice=$repo->findByUuid($db,$source,true);
        $record=$repo->findLatestFiscalRecordByUuid($db,$source,true);
        self::check($invoice!==null&&$record!==null);
        $expected=self::json($classification['CHANGESET_JSON'])['source_fingerprint'];
        self::check(hash_equals($expected,(new FiscalCorrectionSourceFingerprint())->calculate($invoice,$record)));
        // A rectifier already cancelled/rectified or a replacement which is
        // itself a correction is not a valid new target.
        self::check($corrected($rect)===[]&&self::rows($db,
            'SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=? FOR UPDATE',[$dest])===[]);
    }
}
