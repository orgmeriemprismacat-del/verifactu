<?php
declare(strict_types=1);
/** DDL inventory only. These references are not executable SQL and no DDL is run. */
final class EconomicFinalSchema
{
    const DDL=[
        'course_enrollment_temporal_snapshot'=>[['2026_10_16_course_enrollment_temporal_snapshot.sql','1e0ce92989ea027ea77a4f159c50121164cd029e','DBA_REVIEW_DEV_PRE_PROD'],['2026_10_17_course_enrollment_temporal_immutability.sql','22d9b90a2153ff644705e50464af8844689b319c','AFTER_TEMPORAL_SCHEMA_DBA_ONLY']],
        'course_enrollment_stacked_coupon_snapshot'=>[['2026_10_17_course_enrollment_stacked_coupon_snapshot.sql','72212cbd86505220dc601f417a4c897b59927be9','AFTER_TEMPORAL_SCHEMA_DBA_ONLY']],
        'discount_documentary_projection'=>[['2026_10_17_000116_discount_documentary_projection.sql','26e405fb2c2d8208da40e3146acbaefdf5a231bb','DBA_SEPARATE_APPROVAL']],
        'sif_legacy_summary_state'=>[['2026_10_16_000047_add_sif_summary_state.sql','d6829e0d40061e2099f32c4a3916f30fa8f7fbea','NATIVE_ONLY_DBA_REVIEW']],
        'uc106_campus_enrollment_binding'=>[['2026_10_17_uc106_verified_campus_binding.sql','5757aad358cf296faca28c7176291040fbab2ca5','OBSOLETE_DO_NOT_APPLY']],
        'usoc_enrollment_contract_quote'=>[['2026_10_16_usoc_enrollment_contract_quote.sql','43cc98aa52767084b95011184ea48efc03052cbf','CANDIDATE_SCHEMA_APPROVAL_REQUIRED']],
    ];
    static function matrix(array $observed):array{
        $lookup=[];foreach($observed as $r){$k=$r['role'].':'.$r['name'];EconomicFinalBatch::need(!isset($lookup[$k]),'FINAL_MATRIX_DUPLICATE');$lookup[$k]=$r;}
        $out=[];
        foreach(MigrationEconomicProjection::targets() as $t){
            $k=$t['role'].':'.$t['name'];$r=$lookup[$k]??null;
            EconomicFinalBatch::need(is_array($r)&&$r['route']===$t['route'],'FINAL_MATRIX_SCOPE');
            $route=match($t['route']){
                'PRICE'=>'REVIEWED_PRICE_EXECUTOR',
                'OPERATION_OWNER'=>'REVIEWED_EXISTING_SINGLE_LINE_OPERATION_LINK',
                'BEFORE_PAYMENT'=>'REVIEWED_BEFORE_PAYMENT_EXECUTOR',
                'COURSE_CHANGE_OWNER'=>'REVIEWED_DOCUMENTARY_CHANGE_EXECUTOR',
                'CREDIT_DEFERRED'=>'EXCLUDED_BY_USER',
                'NATIVE_SUMMARY'=>'NATIVE_ONLY_NO_HISTORICAL_BACKFILL',
                'CAMPUS_OWNER'=>'OBSOLETE_DIRECT_USUARI_USERNAME_MAPPING',
                'PAYMENT_OWNER'=>'DIRECT_CANONICAL_RECEIPT_ALLOCATION_AND_ROOTS; NATIVE_FISCAL_LINKS_SPECIALIST',
                'FUND_OWNER'=>in_array($t['name'],['historical_fund_fiscal_link','historical_fund_fiscal_slice'],true)?'REVIEWED_EXISTING_ROOT_EXACT_PARTITION':'NATIVE_CONSUMPTION_SCOPE_SPECIALIST',
                default=>'SPECIALIST_CANONICAL_OWNER_EVIDENCE_REQUIRED'
            };
            if(in_array($t['name'],['course_enrollment_temporal_snapshot','course_enrollment_stacked_coupon_snapshot'],true))$route='REVIEWED_ORIGINAL_IMMUTABLE_SNAPSHOT_RESTORE';
            $schemas=[];if($t['role']==='WEB')foreach(self::DDL[$t['name']]??[] as [$f,$sha,$state])
                $schemas[]=['path'=>'web/database/migrations/'.$f,'git_blob_sha'=>$sha,'policy'=>$state];
            $out[]=array_replace($r,['execution_route'=>$route,'schema_references'=>$schemas,'ddl_authorized'=>false,'data_authorized'=>false,'apply_authorized'=>false]);
        }
        EconomicFinalBatch::need(count($lookup)===count($out),'FINAL_MATRIX_EXTRA');
        return $out;
    }
}

