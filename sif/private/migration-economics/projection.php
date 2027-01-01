<?php
declare(strict_types=1);
/** Closed reconstruction matrix. Observations never manufacture native outcomes. */
final class MigrationEconomicProjection
{
    const WEB=[
        'course_enrollment_pricing_snapshot'=>['PRICE','Original commercial breakdown and exact member family'],
        'course_enrollment_stacked_coupon_snapshot'=>['COMMERCIAL_OWNER','Original stacked coupon terms and order'],
        'course_enrollment_temporal_snapshot'=>['COMMERCIAL_OWNER','Original dated enrollment terms'],
        'discount_documentary_projection'=>['DOCUMENTARY_OWNER','Immutable actual discount evidence'],
        'historical_course_change_evidence'=>['COURSE_CHANGE_OWNER','Original approved change and source/target'],
        'sif_legacy_summary_state'=>['NATIVE_SUMMARY','Native issued document and confirmed movements only'],
        'uc091_group_quote_snapshot'=>['GROUP_OWNER','Original group quote/acceptance'],
        'uc106_campus_enrollment_binding'=>['CAMPUS_OWNER','Verified actual campus enrollment identity'],
        'usoc_affiliate_enrollment_price_snapshot'=>['PRICE','Original affiliate terms and discount reference'],
        'usoc_enrollment_contract_quote'=>['USOC_OWNER','Actual original financing contract and parties'],
        'web_sif_resource_link'=>['RESOURCE_OWNER','Exact persisted identities and canonical links'],
    ];
    const SIF=[
        'commercial_course_invoice_coverage'=>['COMMERCIAL_OWNER','Exact fiscal/commercial graph'],
        'course_payment_fiscal_allocation'=>['PAYMENT_OWNER','Confirmed receipt, exact allocation and source'],
        'course_payment_fiscal_link'=>['PAYMENT_OWNER','Confirmed receipt and fiscal owner, not inferred order'],
        'fact_rels_context'=>['FISCAL_OWNER','Actual relation, source and context'],
        'fiscal_document_identity_binding'=>['FISCAL_OWNER','Verified document identity and immutable fiscal owner'],
        'historical_compensation_fiscal_binding'=>['CREDIT_DEFERRED','Accredited balance migration not authorized'],
        'historical_fund_consumption_scope'=>['FUND_OWNER','Exact existing provenance and consumption'],
        'historical_fund_fiscal_link'=>['FUND_OWNER','Existing verified root with uniquely provable fiscal attribution'],
        'historical_fund_fiscal_slice'=>['FUND_OWNER','Exact root/line amounts and exclusive partition'],
        'invoice_before_payment_coverage'=>['BEFORE_PAYMENT','Immutable before-payment flag and exact origin relation'],
        'operation_line_invoice_link'=>['OPERATION_OWNER','Actual operation and original line'],
        'pending_refund_settlement'=>['REFUND_OWNER','Actual open reviewed refund obligation'],
        'shared_receipt_fund_ownership'=>['SHARED_RECEIPT_OWNER','Verified source ownership, not pro-rata'],
        'shared_receipt_verified_owner'=>['SHARED_RECEIPT_OWNER','Original receipt and payer evidence'],
        'sif_legacy_summary_projection'=>['NATIVE_SUMMARY','Native issued document and confirmed movements only'],
        'sif_legacy_summary_projection_item'=>['NATIVE_SUMMARY','Native issued document and confirmed movements only'],
        'uc004_multiline_usoc_binding'=>['USOC_OWNER','Actual financing agreement and exact fiscal lines'],
        'uc090_canonical_outcome'=>['UC090_OWNER','Actual approved operation and outcome'],
        'uc090_family_fiscal_allocation'=>['UC090_OWNER','Exact family fiscal allocation and original approval'],
        'uc090_family_payer_allocation'=>['UC090_OWNER','Actual payer and accepted mandate'],
        'uc090_family_settlement_outcome'=>['UC090_OWNER','Actual confirmed family settlement outcome'],
        'uc090_postpayment_coverage'=>['UC090_OWNER','Actual approved postpayment operation'],
    ];
    static function targets():array{
        $r=[];foreach(['WEB'=>self::WEB,'SIF'=>self::SIF] as $role=>$ts)foreach($ts as $name=>[$owner,$proof])
            $r[]=['role'=>$role,'name'=>$name,'route'=>$owner,'required_evidence'=>$proof];return $r;
    }
    static function observe(array $db,array $meta,array $t):array{
        $present=MigrationCoverage::base($meta,$t['role'],$t['name']);
        $n=$present?(int)MigrationEconomic::read($db[$t['role']],'SELECT COUNT(*) AS n FROM '.MigrationCoverage::id($t['name']))[0]['n']:null;
        $status=match($t['route']){
            'CREDIT_DEFERRED'=>'DEFERRED','NATIVE_SUMMARY'=>'NATIVE_ONLY_HISTORICAL_INELIGIBLE',
            'PRICE'=>'REVIEWED_PRICE_PREVIEW','BEFORE_PAYMENT'=>'COVERAGE_CANDIDATE_PREVIEW',
            default=>'CANONICAL_OWNER_EVIDENCE_REQUIRED'
        };
        return $t+['count'=>$n,'status'=>$present?$status:'SCHEMA_REVIEW','apply_authorized'=>false];
    }
    /** Safe preview: all existing claims must equal the complete expected set or none.
     * Partial claims and ambiguous family ownership are not silently filled. */
    static function before(array $f,array $relations,array $claims,array $family):array{
        if(($f['EMESA_ABANS_COBRAMENT']??null)!=='1'&&($f['EMESA_ABANS_COBRAMENT']??null)!==1)return ['status'=>'NOT_BEFORE_PAYMENT'];
        $id=(int)$f['AUDIT_SOURCE_ID'];$uuid=$f['UUID_FACTURA'];
        if(!MigrationCoverageSupport::goodCoverage([$f],$id)||$f['TIPUS_SERIE']!=='A')return ['status'=>'BEFORE_DOCUMENT_REVIEW'];
        $expected=[];foreach($family as $m){
            $i=MigrationEconomic::dbId($m['ID']);if(isset($expected[$i])||!($m['web_exact']??false))return ['status'=>'BEFORE_FAMILY_REVIEW'];
            $expected[$i]=true;
        }
        $actual=[];foreach($relations as $r){
            if($r['SOURCE_TYPE']!=='INSCRIPCIO'||$r['RELATION_TYPE']!=='ORIGIN')continue;
            $i=MigrationEconomic::dbId($r['SOURCE_ID']);
            if(isset($actual[$i]))return ['status'=>'BEFORE_RELATION_REVIEW'];$actual[$i]=true;
        }
        if(!$actual||array_diff_key($actual,$expected)||array_diff_key($expected,$actual))return ['status'=>'BEFORE_RELATION_REVIEW'];
        $covered=[];foreach($claims as $c){
            $i=(int)$c['SOURCE_ID'];if($c['SOURCE_TYPE']!=='INSCRIPCIO'||$c['UUID_FACTURA']!==$uuid||($c['IDEMPOTENCY_KEY']??null)!==$f['IDEMPOTENCY_KEY']||!isset($actual[$i])||isset($covered[$i]))
                return ['status'=>'BEFORE_CLAIM_CONFLICT'];$covered[$i]=true;
        }
        if($covered)return ['status'=>count($covered)===count($actual)?'BEFORE_ALREADY_COVERED':'BEFORE_PARTIAL_REVIEW'];
        $ids=array_keys($actual);sort($ids,SORT_NUMERIC);
        return ['status'=>'BEFORE_OWNER_CANDIDATE','invoice'=>$id,'uuid_factura'=>$uuid,'members'=>$ids,
            'owner'=>'InvoiceBeforePaymentCoverageRepository::claim','requires_fresh_recheck'=>true,'apply_authorized'=>false];
    }
}
