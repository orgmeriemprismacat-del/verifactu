<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\DecimalAmount;

/** Documentary equivalence only. Does not infer a bank refund or credit right. */
final class HistoricalInvoiceDuplicateReadModel
{
    public function forInvoice(PDO $db,array $invoice): ?array
    {
        $scope=HistoricalInvoiceDuplicateAnnotationPolicy::memberIdentityDigest($invoice);
        // Ordinary and all other historical documents retain their old path.
        if($scope===null||!in_array($scope,
            HistoricalInvoiceDuplicateAnnotationPolicy::APPROVED_MEMBER_IDENTITY_SHA256,true))return null;
        $uuid=$invoice['UUID_FACTURA']??null;
        self::need(HistoricalInvoiceDuplicateAnnotationService::uuid($uuid),'HISTORICAL_ANNULMENT_READ_UUID_REQUIRED');
        $annotation=HistoricalInvoiceDuplicateAnnotationService::storedPair($db,$uuid);
        if($annotation===null)return null;
        self::assertEnvelope($annotation);
        $source=$annotation['source_binding'];$members=$annotation['members'];$index=[];
        foreach($members as $member) {
            self::need(is_array($member)&&is_int($member['legacy_id']??null)
                &&HistoricalInvoiceDuplicateAnnotationService::uuid($member['uuid_factura']??null)
                &&HistoricalInvoiceDuplicateAnnotationPolicy::isDigest($member['snapshot_sha256']??null)
                &&!isset($index[$member['legacy_id']]),'HISTORICAL_ANNULMENT_READ_MEMBER_INVALID');
            $index[$member['legacy_id']]=$member;
        }
        self::need(array_keys($index)===array_column($source['members'],'legacy_id'),
            'HISTORICAL_ANNULMENT_READ_MEMBER_SET_CHANGED');
        $current=null;$representative=null;$total=null;
        foreach($source['members'] as $identity) {
            $member=$index[$identity['legacy_id']];$memberUuid=$member['uuid_factura'];
            $snapshot=HistoricalInvoiceDuplicateAnnotationService::snapshot($db,$memberUuid);
            self::assertIdentity($db,$snapshot,$identity);
            self::need(HistoricalInvoiceDuplicateAnnotationPolicy::hash($snapshot)===$member['snapshot_sha256'],
                'HISTORICAL_ANNULMENT_REVIEWED_SNAPSHOT_CHANGED');
            $parents=$snapshot['rectification_links'];
            self::need(count($parents)===1&&$parents[0]['UUID_FACTURA_RECTIFICADA']===$annotation['original_uuid_factura']
                &&$parents[0]['MODE_RECTIFICACIO']==='DIFERENCIES','HISTORICAL_ANNULMENT_READ_ORIGINAL_CHANGED');
            $amount=DecimalAmount::normalize($snapshot['invoice']['TOTAL']);
            self::need(DecimalAmount::cents($amount)<0&&($total===null||$amount===$total),
                'HISTORICAL_ANNULMENT_READ_AMOUNT_CHANGED');$total=$amount;
            $pair=HistoricalInvoiceDuplicateAnnotationService::storedPair($db,$memberUuid);
            self::need($pair!==null,'HISTORICAL_ANNULMENT_GROUP_ANNOTATION_INCOMPLETE');self::assertEnvelope($pair);
            $expected=$annotation;$expected['uuid_factura']=$memberUuid;
            $expected['counted_in_effective_annulment']=$identity['legacy_id']===$source['representative_legacy_id'];
            self::need(HistoricalInvoiceDuplicateAnnotationPolicy::hash($pair)===HistoricalInvoiceDuplicateAnnotationPolicy::hash($expected),
                'HISTORICAL_ANNULMENT_GROUP_ANNOTATIONS_DIVERGE');
            if($memberUuid===$uuid)$current=$identity;
            if($identity['legacy_id']===$source['representative_legacy_id'])$representative=$identity;
        }
        $original=HistoricalInvoiceDuplicateAnnotationService::snapshot($db,$annotation['original_uuid_factura']);
        self::assertIdentity($db,$original,$source['original']);
        self::need(HistoricalInvoiceDuplicateAnnotationPolicy::hash($original)===$annotation['original_snapshot_sha256']
            &&$current!==null&&$representative!==null,'HISTORICAL_ANNULMENT_READ_GROUP_CLOSURE_CHANGED');
        $included=$current['legacy_id']===$source['representative_legacy_id'];
        self::need($annotation['uuid_factura']===$uuid&&$annotation['counted_in_effective_annulment']===$included
            &&$annotation['raw_document_total_preserved']===$total,'HISTORICAL_ANNULMENT_READ_MEMBERSHIP_CHANGED');
        return ['classification'=>'SAME_HISTORICAL_ANNULMENT','group_reference'=>$annotation['group_key'],
            'group_member_count'=>count($members),'aggregation_representative_num_visible'=>$representative['num_visible'],
            'aggregation_only_not_bank_or_legal_priority'=>true,'counted_in_historical_annulment'=>$included,
            'raw_document_total'=>$total,'historical_effective_annulment_amount'=>$included?$total:'0.00',
            'bank_refund_inferred'=>false,'decision_id'=>HistoricalInvoiceDuplicateAnnotationPolicy::DECISION_ID];
    }

    private static function assertEnvelope(array $a): void
    {
        HistoricalInvoiceDuplicateAnnotationPolicy::exactKeys($a,['format','decision_id','policy_sha256','artifact_sha256',
            'group_key','source_binding','members','original_uuid_factura','original_snapshot_sha256','uuid_factura',
            'aggregation_representative_legacy_id','aggregation_only_not_bank_or_legal_priority',
            'counted_in_effective_annulment','raw_document_total_preserved','new_money_or_right_created']);
        self::need($a['format']==='PRISMA_HISTORICAL_SAME_ANNULMENT_ANNOTATION_V1'
            &&$a['decision_id']===HistoricalInvoiceDuplicateAnnotationPolicy::DECISION_ID
            &&$a['policy_sha256']===HistoricalInvoiceDuplicateAnnotationPolicy::POLICY_SHA256
            &&$a['artifact_sha256']===HistoricalInvoiceDuplicateAnnotationPolicy::ARTIFACT_SHA256
            &&is_array($a['source_binding'])&&is_array($a['members'])&&array_is_list($a['members'])
            &&in_array(count($a['members']),[2,3],true)&&is_bool($a['counted_in_effective_annulment'])
            &&$a['aggregation_only_not_bank_or_legal_priority']===true&&$a['new_money_or_right_created']===false
            &&HistoricalInvoiceDuplicateAnnotationService::uuid($a['uuid_factura'])
            &&HistoricalInvoiceDuplicateAnnotationService::uuid($a['original_uuid_factura'])
            &&HistoricalInvoiceDuplicateAnnotationPolicy::isDigest($a['original_snapshot_sha256'])
            &&$a['aggregation_representative_legacy_id']===$a['source_binding']['representative_legacy_id'],
            'HISTORICAL_ANNULMENT_READ_ENVELOPE_INVALID');
        HistoricalInvoiceDuplicateAnnotationPolicy::assertApprovedSourceBinding($a['source_binding']);
        self::need($a['group_key']===HistoricalInvoiceDuplicateAnnotationPolicy::hash($a['source_binding']),
            'HISTORICAL_ANNULMENT_READ_GROUP_KEY_INVALID');
    }

    private static function assertIdentity(PDO $db,array $snapshot,array $identity): void
    {
        $i=$snapshot['invoice'];
        self::need($i['NUM_VISIBLE']===$identity['num_visible']&&$i['IDEMPOTENCY_PAYLOAD_HASH']===$identity['material_sha256']
            &&$i['ESTAT_FACTURA']==='HISTORICAL'&&$i['ESTAT_AEAT']==='NO_VERIFACTU'&&$i['SOURCE_CHANNEL']==='MIGRACIO',
            'HISTORICAL_ANNULMENT_READ_PROVENANCE_CHANGED');
        $claim=HistoricalInvoiceDuplicateAnnotationService::rows($db,"SELECT UUID_FACTURA,IDEMPOTENCY_KEY
            FROM historical_invoice_legacy_coverage WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND SOURCE_ID=?",[$identity['legacy_id']]);
        self::need(count($claim)===1&&$claim[0]['UUID_FACTURA']===$i['UUID_FACTURA']
            &&$claim[0]['IDEMPOTENCY_KEY']===$i['IDEMPOTENCY_KEY'],'HISTORICAL_ANNULMENT_READ_SOURCE_CLAIM_CHANGED');
    }

    /** Summarize only already authorized invoice projections, preserving every raw amount. */
    public static function summarizeAuthorizedInvoices(array $invoiceViews): array
    {
        $raw=$effective=$documents=$annotated=0;$seen=[];$groups=[];
        foreach($invoiceViews as $view) {
            $i=$view['invoice']??[];
            if(($i['is_historical']??false)!==true||($i['is_rectificative']??false)!==true
                ||!isset($i['totals']['total']))continue;
            $uuid=$i['uuid_factura']??null;
            self::need(is_string($uuid)&&!isset($seen[$uuid]),'HISTORICAL_ANNULMENT_SUMMARY_DUPLICATE_DOCUMENT');$seen[$uuid]=true;
            $amount=DecimalAmount::cents($i['totals']['total']);$documents++;$raw+=$amount;
            $a=$i['historical_annulment']??null;
            if($a===null){$effective+=$amount;continue;}
            self::need(is_array($a)&&($a['classification']??null)==='SAME_HISTORICAL_ANNULMENT'
                &&($a['bank_refund_inferred']??null)===false&&is_bool($a['counted_in_historical_annulment']??null)
                &&DecimalAmount::cents($a['raw_document_total']??null)===$amount,
                'HISTORICAL_ANNULMENT_SUMMARY_ANNOTATION_CHANGED');
            $contribution=DecimalAmount::cents($a['historical_effective_annulment_amount']??null);
            self::need($contribution===($a['counted_in_historical_annulment']?$amount:0),
                'HISTORICAL_ANNULMENT_SUMMARY_CONTRIBUTION_CHANGED');
            if($a['counted_in_historical_annulment']) {
                self::need(!isset($groups[$a['group_reference']]),'HISTORICAL_ANNULMENT_GROUP_COUNTED_TWICE');
                $groups[$a['group_reference']]=true;
            }
            $effective+=$contribution;$annotated++;
        }
        return ['raw_historical_rectification_document_total'=>DecimalAmount::format($raw),
            'historical_effective_annulment_total'=>DecimalAmount::format($effective),
            'document_count'=>$documents,'annotated_document_count'=>$annotated,
            'bank_refund_total_inferred'=>false,'scope'=>'AUTHORIZED_DOCUMENTS_ONLY'];
    }

    private static function need(bool $ok,string $code): void { HistoricalInvoiceDuplicateAnnotationPolicy::need($ok,$code); }
}
