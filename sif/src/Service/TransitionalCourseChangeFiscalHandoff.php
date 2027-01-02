<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;

/** Admit an independently issued full difference rectification and new F1
 * into UC071. Fiscal issuance is owned by UC074/UC005/issueInvoice, never
 * repeated by the monetary transfer or its recovery. */
final class TransitionalCourseChangeFiscalHandoff
{
    private static function need(bool $ok):void
    {if(!$ok)throw new \DomainException('REVIEW: UC071 committed fiscal handoff differs');}

    public static function envelope(array $a):array
    {
        $d=$a['fiscal_documents']??null;
        $plan=$a['fiscal_issue_plan']??null;
        if(TransitionalCourseChangeFiscalResolution::isPartialMulti($a))
            self::need(($d['schema']??null)===TransitionalCourseChangeFiscalResolution::partialMultiSchema($a));
        if (is_array($plan)&&($plan['schema']??null)===TransitionalCourseChangeFiscalProducer::RESERVE_SCHEMA)
            self::need(is_array($d)&&($d['schema']??null)===TransitionalCourseChangeMultiFiscalHandoff::RESERVE_SCHEMA);
        if (is_array($plan)&&($plan['schema']??null)===TransitionalCourseChangeFiscalProducer::UNFUNDED_SCHEMA)
            self::need(is_array($d)&&($d['schema']??null)===TransitionalCourseChangeMultiFiscalHandoff::UNFUNDED_SCHEMA);
        if (is_array($plan)&&($plan['schema']??null)===TransitionalCourseChangeFiscalProducer::FEE_SCHEMA)
            self::need(is_array($d)&&($d['schema']??null)===TransitionalCourseChangeMultiFiscalHandoff::FEE_SCHEMA);
        if (is_array($plan)&&($plan['schema']??null)===TransitionalCourseChangeFiscalProducer::FEE_UNFUNDED_SCHEMA)
            self::need(is_array($d)&&($d['schema']??null)===TransitionalCourseChangeMultiFiscalHandoff::FEE_UNFUNDED_SCHEMA);
        if(is_array($d)&&TransitionalCourseChangeMultiFiscalHandoff::isMulti($d))
            return TransitionalCourseChangeMultiFiscalHandoff::envelope($a);
        self::need(($a['fiscal_action']??null)==='RECTIFY_AND_REISSUE'&&($a['requires_invoice_scope']??null)===true
            &&is_array($d)&&count($d)===4&&is_int($a['amounts']['price']??null)&&$a['amounts']['price']>0
            &&($a['amounts']['fee']??0)===0);
        foreach(['original_invoice_uuid','rectification_invoice_uuid','replacement_invoice_uuid','classification_event_uuid'] as $k)
            self::need(CourseReceiptOwnershipJournal::uuid($d[$k]??null));
        self::need(count(array_unique(array_values($d)))===4);
        foreach(TransitionalCourseChangeScopedTransfer::scope($a) as $m)
            self::need($m['source_invoice']===$d['original_invoice_uuid']&&$m['destination_invoice']===$d['replacement_invoice_uuid']);
        ksort($d,SORT_STRING);
        return $d;
    }

    private static function one(PDO $db,string $sql,array $args):array
    {
        $rows=RefundRegistrationSql::rows($db,$sql,$args);
        self::need(count($rows)===1);
        return $rows[0];
    }

    public static function document(PDO $db,string $id):array
    {
        $r=self::one($db,'SELECT UUID_FACTURA,TIPUS_FACTURA,ESTAT_FACTURA,TOTAL,BILLING_NIF_CIF,NUM_VISIBLE
            FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$id]);
        $f=(new InvoiceDocumentSnapshotRepository())->loadFrozen($db,$id);
        self::need(CourseReceiptOwnershipJournal::sha($f['record']['hash']??null)
            &&is_string($r['NUM_VISIBLE'])&&$r['NUM_VISIBLE']!=='');
        return $r+['snapshot_hash'=>$f['record']['hash']];
    }

    /** Reconstitute only the ISSUED status used in an already committed
     * predecessor seal. The current document is still RECTIFIED: PAY and
     * all NEW writers continue to use document()/facts() without this mode.
     * No status, amount, line, recipient or hash is written to the DB. */
    public static function historicalReplacement(PDO $db,array $document):array
    {
        $invoice=$document['UUID_FACTURA']??null;
        self::need(CourseReceiptOwnershipJournal::uuid($invoice));
        self::need(($document['ESTAT_FACTURA']??null)==='RECTIFIED'&&($document['TIPUS_FACTURA']??null)==='F1');
        $proof=TransitionalCourseChangeFiscalResolution::historicalCorrectionLocked($db,$invoice);
        $rect=self::document($db,$proof['rectification_invoice_uuid']);
        return self::sealedReplacementDocument($document,$rect);
    }

    /** Pure representation of the prior state after real correction evidence
     * has been verified. This is only used to compare a stored digest. */
    public static function sealedReplacementDocument(array $document,array $rect):array
    {
        self::need(CourseReceiptOwnershipJournal::uuid($document['UUID_FACTURA']??null)
            &&CourseReceiptOwnershipJournal::uuid($rect['UUID_FACTURA']??null)
            &&$document['UUID_FACTURA']!==$rect['UUID_FACTURA']
            &&CourseReceiptOwnershipJournal::sha($document['snapshot_hash']??null)
            &&CourseReceiptOwnershipJournal::sha($rect['snapshot_hash']??null));
        self::assertFullCorrection($document,$rect);
        // Keep every original field (including ALTA snapshot hash) for
        // exact comparison with the independently sealed predecessor.
        $document['ESTAT_FACTURA']='ISSUED';
        return $document;
    }

    public static function source(PDO $db,string $invoice,int $id):void
    {
        $r=RefundRegistrationSql::rows($db,"SELECT SOURCE_TYPE,SOURCE_ID FROM fact_rels
            WHERE UUID_FACTURA=? AND RELATION_TYPE='ORIGIN' LIMIT 2 FOR UPDATE",[$invoice]);
        self::need(count($r)===1&&$r[0]['SOURCE_TYPE']==='INSCRIPCIO'&&(string)$r[0]['SOURCE_ID']===(string)$id);
    }

    /** Read actual dedicated UC004 coverage, not just absence of a confirmed
     * charge. Pending/reversed/refunded/compensated allocations are excluded.
     * The claim and original ALTA remain immutable after rectification. */
    public static function assertUnfundedOriginalLocked(PDO $db,string $invoice,int $origin,bool $allowRectified=false,?int $idpag=null):array
    {
        self::need($db->inTransaction()&&getenv('SIF_ENV')==='development');
        $doc=self::document($db,$invoice);
        self::source($db,$invoice,$origin);
        $relation=self::one($db,"SELECT IDPAG FROM fact_rels WHERE UUID_FACTURA=? AND RELATION_TYPE='ORIGIN'
            LIMIT 2 FOR UPDATE",[$invoice]);
        self::need((int)$relation['IDPAG']>0&&(string)(int)$relation['IDPAG']===(string)$relation['IDPAG']
            &&($idpag===null||(int)$relation['IDPAG']===$idpag));
        $head=self::one($db,'SELECT SOURCE_CHANNEL,EMESA_ABANS_COBRAMENT,IDEMPOTENCY_KEY,ESTAT_AEAT,ESTAT_COBRAMENT,DATA_PAGAMENT
            FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        $record=self::one($db,"SELECT TIPUS_REGISTRE,ESTAT_AEAT FROM factura_registres WHERE UUID_FACTURA=?
            AND TIPUS_REGISTRE='ALTA' LIMIT 2 FOR UPDATE",[$invoice]);
        (new FiscalCorrectionSourceGuard())->assertUsable($doc+$head,$record);
        self::need($doc['TIPUS_FACTURA']==='F1'&&in_array($doc['ESTAT_FACTURA'],$allowRectified?['ISSUED','RECTIFIED']:['ISSUED'],true)
            &&$head['SOURCE_CHANNEL']==='INTRANET'&&(string)$head['EMESA_ABANS_COBRAMENT']==='1'
            &&$head['DATA_PAGAMENT']===null&&($doc['ESTAT_FACTURA']==='RECTIFIED'||$head['ESTAT_COBRAMENT']==='PENDING')
            &&is_string($head['IDEMPOTENCY_KEY'])&&$head['IDEMPOTENCY_KEY']!==''
            &&!GroupedUc004Coverage::isShared($db,$invoice,true)&&DecimalAmount::cents($doc['TOTAL'])>0);
        // Reuse the already approved UC071 original-document grammar.
        // A genuine discount is fiscal coverage, never proof of a charge.
        // Management fees, unrelated products and ambiguous lines stay out.
        $lines=RefundRegistrationSql::rows($db,'SELECT ID,CONCEPTE,TOTAL,DESC_IMPORT,SOURCE_TYPE,SOURCE_ID,IMPORT_BASE
            FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID LIMIT 22 FOR UPDATE',[$invoice]);
        $line=self::unfundedCourseLine($lines,$origin,DecimalAmount::cents($doc['TOTAL']));
        $claims=RefundRegistrationSql::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,IDEMPOTENCY_KEY FROM invoice_before_payment_coverage
            WHERE UUID_FACTURA=? LIMIT 2 FOR UPDATE',[$invoice]);
        self::need(count($claims)===1&&$claims[0]['SOURCE_TYPE']==='INSCRIPCIO'&&(string)$claims[0]['SOURCE_ID']===(string)$origin
            &&$claims[0]['IDEMPOTENCY_KEY']===$head['IDEMPOTENCY_KEY']
            &&RefundRegistrationSql::rows($db,'SELECT ID FROM payment_allocation WHERE UUID_FACTURA=? LIMIT 1 FOR UPDATE',[$invoice])===[]
            &&RefundRegistrationSql::rows($db,'SELECT ID FROM enrollment_fund_movement WHERE UUID_FACTURA=?
                OR SOURCE_UUID_FACTURA=? OR DESTINATION_UUID_FACTURA=? LIMIT 1 FOR UPDATE',[$invoice,$invoice,$invoice])===[]);
        return ['origin'=>$origin,'invoice'=>$invoice,'idpag'=>(int)$relation['IDPAG'],'line_id'=>$line['line_id'],
            'cents'=>$line['cents'],'claim'=>$claims[0]['IDEMPOTENCY_KEY'],'alta'=>$doc['snapshot_hash']]
            +array_intersect_key($line,['discount_lines_sha256'=>true]);
    }

    /** Same canonical tuition/discount shape as the paid source path.
     * Keep the original no-discount proof byte-compatible; newly admitted
     * discount shapes additionally bind every line in the sealed handoff. */
    public static function unfundedCourseLine(array $lines,int $origin,int $total):array
    {
        $anchor=TransitionalCourseChangeFiscalResolution::assertOriginalCourseLine($lines,$origin,$total);
        $proof=['line_id'=>$anchor,'cents'=>$total];
        if(count($lines)>1||DecimalAmount::cents($lines[0]['DESC_IMPORT'])>0)
            $proof['discount_lines_sha256']=TransitionalCourseChangeEventBinding::digest($lines);
        return $proof;
    }

    private static function holder(array $doc):string
    {return strtoupper((string)preg_replace('/[\s.\-]+/','',trim((string)($doc['BILLING_NIF_CIF']??''))));}

    /** Full correction, independent of whether the original receipt moves
     * to a replacement or remains reserved for its own FAC044 case. */
    public static function assertFullCorrection(array $original,array $rect):void
    {
        self::need($original['TIPUS_FACTURA']==='F1'&&$original['ESTAT_FACTURA']==='RECTIFIED'
            &&str_starts_with($rect['TIPUS_FACTURA'],'R')&&$rect['ESTAT_FACTURA']==='ISSUED'
            &&self::holder($original)!==''&&self::holder($original)===self::holder($rect)
            &&DecimalAmount::cents($original['TOTAL'])>0&&DecimalAmount::cents($rect['TOTAL'])===-DecimalAmount::cents($original['TOTAL']));
    }

    /** Fiscal holder is separate from the independently proven payer. */
    public static function assertSameHolder(array $original,array $replacement):void
    {
        self::need(self::holder($original)!==''&&self::holder($original)===self::holder($replacement));
    }

    /** Fiscal database stores named modes, not the AEAT wire code I. */
    public static function assertFullDifference(array $original,array $rect,array $replacement,int $price):void
    {
        self::assertFullCorrection($original,$rect);
        self::assertSameHolder($original,$replacement);
        self::need($replacement['TIPUS_FACTURA']==='F1'&&$replacement['ESTAT_FACTURA']==='ISSUED'
            &&DecimalAmount::cents($replacement['TOTAL'])===$price);
    }

    public static function assertSingleDifferenceRelation(array $link,array $inverse,string $original,string $rectification):void
    {
        self::need(($link['UUID_FACTURA_RECTIFICATIVA']??null)===$rectification
            &&($link['MODE_RECTIFICACIO']??null)==='DIFERENCIES'
            &&$inverse===[['UUID_FACTURA_RECTIFICADA'=>$original]]);
    }

    public static function facts(PDO $db,array $d,int $origin,int $target,int $price,bool $historical=false):array
    {
        self::need($db->inTransaction()&&getenv('SIF_ENV')==='development');
        if(TransitionalCourseChangeMultiFiscalHandoff::isMulti($d))return TransitionalCourseChangeMultiFiscalHandoff::facts($db,$d,$origin,$target,$price,$historical);
        $o=$d['original_invoice_uuid'];$r=$d['rectification_invoice_uuid'];$n=$d['replacement_invoice_uuid'];$c=$d['classification_event_uuid'];
        $original=self::document($db,$o);$rect=self::document($db,$r);$replacement=self::document($db,$n);
        $replacementRectified=$historical&&$replacement['ESTAT_FACTURA']==='RECTIFIED';
        if($replacementRectified) $replacement=self::historicalReplacement($db,$replacement);
        self::assertFullDifference($original,$rect,$replacement,$price);
        self::source($db,$o,$origin);self::source($db,$n,$target);
        $link=self::one($db,'SELECT UUID_FACTURA_RECTIFICATIVA,MODE_RECTIFICACIO FROM factura_rectificacio
            WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 2 FOR UPDATE',[$o]);
        $inverse=RefundRegistrationSql::rows($db,'SELECT UUID_FACTURA_RECTIFICADA FROM factura_rectificacio
            WHERE UUID_FACTURA_RECTIFICATIVA=? LIMIT 2 FOR UPDATE',[$r]);
        self::assertSingleDifferenceRelation($link,$inverse,$o,$r);
        // The old rectifier must never itself be superseded. Only the exact
        // fully corrected *replacement* may be read as historical.
        self::need(RefundRegistrationSql::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio
            WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1 FOR UPDATE',[$r])===[]);
        if(!$replacementRectified) self::need(RefundRegistrationSql::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA
            FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1 FOR UPDATE',[$n])===[]);
        $audit= self::rectificationAudit($db,$o,$r,$c);
        return $audit+['original_invoice_uuid'=>$o,
            'rectification_invoice_uuid'=>$r,'replacement_invoice_uuid'=>$n,'fiscal_action'=>'RECTIFY_AND_REISSUE',
            'documents_sha256'=>TransitionalCourseChangeEventBinding::digest([$original,$rect,$replacement,$link])];
    }

    /** Verify the committed UC074/UC005 handoff without inferring tax treatment. */
    public static function rectificationAudit(PDO $db,string $o,string $r,string $c):array
    {
        self::need($db->inTransaction()&&getenv('SIF_ENV')==='development');
        $classification=self::one($db,"SELECT REASON_CODE,CHANGESET_JSON FROM sif_audit_event WHERE UUID_EVENT=?
            AND ACTION='FISCAL_CORRECTION_CLASSIFIED' AND RESULT='SUCCEEDED' AND RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=? FOR UPDATE",[$c,$o]);
        $v=json_decode($classification['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        $reason=$classification['REASON_CODE'];$payload=$v['classification']??null;
        self::need(is_array($payload));
        $fp=$v['correction_fingerprint']??$payload['correction_fingerprint']??null;
        self::need(is_string($reason)&&$reason!==''&&($payload['reason_code']??null)===$reason
            &&($payload['source_uc']??null)==='UC-74'&&($payload['decision']??null)==='RECTIFICATION'
            &&CourseReceiptOwnershipJournal::sha($fp));
        $audit=null;
        foreach(RefundRegistrationSql::rows($db,"SELECT UUID_EVENT,CHANGESET_JSON FROM sif_audit_event
            WHERE ACTION='RECTIFICATION_CONFIRM' AND RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=?
            AND RESULT IN ('SUCCEEDED','REUSED') AND REASON_CODE=? ORDER BY ID LIMIT 101 FOR UPDATE",[$r,$reason]) as $row){
            $x=json_decode($row['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR)['classification']??[];
            if(($x['decision_event_uuid']??null)===$c&&($x['correction_fingerprint']??null)===$fp){$audit=$row['UUID_EVENT'];break;}
        }
        self::need(CourseReceiptOwnershipJournal::uuid($audit));
        $op=self::one($db,"SELECT UUID_OPERATIONAL_EVENT FROM operational_event WHERE OPERATION_TYPE='RECTIFICATION'
            AND UUID_FACTURA=? AND STATUS IN ('COMMITTED','REUSED') AND REASON_CODE=? ORDER BY ID LIMIT 1 FOR UPDATE",[$r,$reason]);
        self::need(CourseReceiptOwnershipJournal::uuid($op['UUID_OPERATIONAL_EVENT']));
        return ['classification_event_uuid'=>$c,'rectification_audit_event_uuid'=>$audit,
            'rectification_operational_event_uuid'=>$op['UUID_OPERATIONAL_EVENT']];
    }

    public static function record(PDO $db,string $event,array $facts):void
    {
        if(TransitionalCourseChangeMultiFiscalHandoff::isMulti($facts)){
            TransitionalCourseChangeMultiFiscalHandoff::record($db,$event,$facts);return;
        }
        TransitionalCourseChangeMultiFiscalHandoff::assertAvailable($db,$facts['original_invoice_uuid'],$facts['rectification_invoice_uuid'],$facts['replacement_invoice_uuid']);
        self::recordSingle($db,$event,$facts);
    }

    public static function recordSingle(PDO $db,string $event,array $facts):void
    {
        RefundRegistrationSql::execute($db,'INSERT INTO course_change_fiscal_effect
            (UUID_EVENT,CLASSIFICATION_EVENT_UUID,RECTIFICATION_AUDIT_EVENT_UUID,RECTIFICATION_OPERATIONAL_EVENT_UUID,
             UUID_FACTURA_ORIGINAL,UUID_FACTURA_RECTIFICATIVA,UUID_FACTURA_REEMESA,STATUS) VALUES (?,?,?,?,?,?,?,?)',
            [$event,$facts['classification_event_uuid'],$facts['rectification_audit_event_uuid'],$facts['rectification_operational_event_uuid'],
             $facts['original_invoice_uuid'],$facts['rectification_invoice_uuid'],$facts['replacement_invoice_uuid'],'VERIFIED']);
    }

    public static function verify(PDO $db,string $event,array $sealed,int $origin,int $target,int $price,bool $historical=false):void
    {
        if($historical) self::assertHistoricalEventLocked($db,$event,$origin,$target,$sealed);
        if(TransitionalCourseChangeMultiFiscalHandoff::isMulti($sealed)){
            TransitionalCourseChangeMultiFiscalHandoff::verify($db,$event,$sealed,$origin,$target,$price,$historical);return;
        }
        $d=array_intersect_key($sealed,array_flip(['original_invoice_uuid','rectification_invoice_uuid','replacement_invoice_uuid','classification_event_uuid']));
        self::need(TransitionalCourseChangeEventBinding::digest(self::facts($db,$d,$origin,$target,$price,$historical))
            ===TransitionalCourseChangeEventBinding::digest($sealed));
        self::verifyAnchor($db,$event,$sealed);
    }

    /** Historical verification is limited to the exact COMPLETED UC071
     * event, not an incomplete event or a caller-provided invoice alone. */
    public static function assertHistoricalEventLocked(PDO $db,string $event,int $origin,int $target,array $sealed):void
    {
        self::need($db->inTransaction()&&getenv('SIF_ENV')==='development'&&$db->query('SELECT DATABASE()')->fetchColumn()==='sif_dev');
        $row=self::one($db,'SELECT STATUS,ACADEMIC_COMPLETED_AT,ECONOMIC_ACTION,FISCAL_ACTION,SOURCE_ENROLLMENT_ID,TARGET_ENROLLMENT_ID,DECISION_JSON
            FROM course_change_event WHERE UUID_EVENT=? FOR UPDATE',[$event]);
        self::assertHistoricalEvent($row,$origin,$target,$sealed);
    }

    public static function assertHistoricalEvent(array $row,int $origin,int $target,array $sealed):void
    {
        $decision=json_decode((string)($row['DECISION_JSON']??''),true,32,JSON_THROW_ON_ERROR);
        self::need(($row['STATUS']??null)==='COMPLETED'&&!empty($row['ACADEMIC_COMPLETED_AT'])
            &&($row['ECONOMIC_ACTION']??null)==='TRANSITIONAL_FUNDS'
            &&($row['FISCAL_ACTION']??null)==='RECTIFY_AND_REISSUE'
            &&(int)($row['SOURCE_ENROLLMENT_ID']??0)===$origin&&(int)($row['TARGET_ENROLLMENT_ID']??0)===$target
            &&$origin>0&&$target>0&&$origin!==$target&&($decision['mode']??null)==='TRANSITIONAL_2007'
            &&($decision['invoice_scope']??null)==='UC071_EXISTING_INVOICE_SCOPE_V1'
            &&is_array($decision['fiscal_documents']??null)
            &&TransitionalCourseChangeEventBinding::digest($decision['fiscal_documents'])===TransitionalCourseChangeEventBinding::digest($sealed));
    }

    public static function verifyAnchor(PDO $db,string $event,array $sealed):void
    {
        $row=self::one($db,'SELECT CLASSIFICATION_EVENT_UUID,RECTIFICATION_AUDIT_EVENT_UUID,RECTIFICATION_OPERATIONAL_EVENT_UUID,
            UUID_FACTURA_ORIGINAL,UUID_FACTURA_RECTIFICATIVA,UUID_FACTURA_REEMESA,STATUS FROM course_change_fiscal_effect
            WHERE UUID_EVENT=? FOR UPDATE',[$event]);
        self::need(array_values($row)===[$sealed['classification_event_uuid'],$sealed['rectification_audit_event_uuid'],
            $sealed['rectification_operational_event_uuid'],$sealed['original_invoice_uuid'],$sealed['rectification_invoice_uuid'],
            $sealed['replacement_invoice_uuid'],'VERIFIED']);
    }
}
