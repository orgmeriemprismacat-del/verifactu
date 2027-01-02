<?php
declare(strict_types=1);
if(!defined('PRISMA_BATCH_PRIVATE'))exit(1);
/** Recovery of the sealed original-change cohort, exact cents only. */
final class DevGraphAmountResidual {
    const RUN='prod-historical-amount-residual-20270102-01';
    const BASE='migration-amount-residual-data';
    const POLICY='EXACT_SIGNED_CENTS_V1';
    const EXPORT='dev-historical-bulk-20270102-01';
    static function graph(array $artifact,array $fetched):array {
        $originals=DevGraphOriginalReview::originals($artifact);
        $g=$artifact['graph'];
        foreach($originals as $id=>$row){
            $rows=$fetched[$id]??[];$case=DevGraphOriginalReview::case($row,$rows);
            DevHistoricalGraph::need(in_array($case['route'],['ORIGINAL_EXACT_NOW','AMOUNT_REPRESENTATION_ONLY'],true),'RESIDUAL_'.$case['route']);
            $now=DevHistoricalGraph::row($rows[0]);
            DevHistoricalGraph::need(DevGraphOriginalReview::cents($row['import'])!==null&&DevGraphOriginalReview::cents($row['import'])===DevGraphOriginalReview::cents($now['import']),'RESIDUAL_INVALID_AMOUNT');
            // Only the original comparison evidence is changed in memory.
            // Neither the exported graph rows nor the database original is edited.
            $g['evidence']['originals'][$id]['import']=$now['import'];
            DevHistoricalGraph::need($g['evidence']['originals'][$id]===$now,'RESIDUAL_EVIDENCE_CHANGED');
        }
        return $g;
    }
    static function sealed(string $root,string $mode):array {
        $r=EconomicFinalFiles::json($root.'/'.strtolower($mode).'-report.json',67108864);
        $sha=$r['report_sha256']??null;
        DevHistoricalGraph::need(MigrationEconomic::hex($sha),'RESIDUAL_REPORT_SEAL');
        $b=EconomicFinalFiles::json($root.'/'.$sha,67108864,$sha);
        DevHistoricalGraph::need($r===($b+['report_sha256'=>$sha])&&($r['format']??null)===DevHistoricalGraph::FORMAT&&($r['environment']??null)==='production'&&($r['mode']??null)===$mode&&($r['status']??null)==='FINISHED'&&($r['flags_changed']??null)===0&&($r['processed']??null)===($r['total']??null),'RESIDUAL_REPORT_SEAL');
        return $r;
    }
    static function parentApplied(array $a,array $p):void {
        DevHistoricalGraph::need(($a['run']??null)===DevGraphOriginalReview::RUN&&($a['manifest_sha256']??null)===DevGraphOriginalReview::MANIFEST&&($a['preview_sha256']??null)===DevGraphOriginalReview::PREVIEW&&($a['binding']??null)===($p['binding']??null)&&MigrationEconomic::hex($p['binding']??null)&&is_int($p['ready_count']??null)&&$p['ready_count']>0&&($a['total']??null)===$p['ready_count']&&($a['ready_count']??null)===$p['ready_count']&&($a['holds']??null)===[],'RESIDUAL_PARENT_APPLY_REQUIRED');
    }
}
