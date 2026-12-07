<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
require __DIR__.'/Support/Uc044MemoryPdo.php';

use Prisma\Sif\Tests\Support\Uc044MemoryPdo;
use Prisma\Sif\Repository\PdoFactRelationMaintenanceStore;
use Prisma\Sif\Service\FactRelationMaintenanceService;
use Prisma\Sif\Exception\SifException;

function uc044Fixture(): array {
    $uuid='aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
    $sif=new Uc044MemoryPdo('sif_dev');$web=new Uc044MemoryPdo('web_dev');
    $sif->data['invoice']=['UUID_FACTURA'=>$uuid,'TIPUS_FACTURA'=>'F1','ESTAT_FACTURA'=>'ISSUED','ESTAT_AEAT'=>'PENDING','SOURCE_CHANNEL'=>'INTRANET'];
    $sif->data['relations']=[['ID'=>'1','UUID_FACTURA'=>$uuid,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'101',
        'FACTURA_RELACIONADA'=>'700','ID_FACTURA_LINIA'=>'9','RELATION_TYPE'=>'ORIGIN','VISIBLE_ALUMNE'=>0]];
    $sif->data['lines']=[['ID'=>'9','UUID_FACTURA'=>$uuid,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'101']];
    $web->data['enrollments']=[['ID'=>'101','FACTURA_RELACIONADA'=>'700','ANY'=>'2026','ENTITAT'=>null]];
    $web->data['links']=[['ID'=>'1','FACTURA_RELACIONADA'=>'999','SIF_UUID_FACTURA'=>$uuid,'TIPUS_DOCUMENT'=>'INVOICE',
        'SYNC_STATE'=>'REVIEW_REQUIRED','IDEMPOTENCY_KEY'=>'historical-key','UPDATED_AT'=>'synthetic-before']];
    $service=new FactRelationMaintenanceService(new PdoFactRelationMaintenanceStore($sif,$web,'development'),['AUDITOR'],['MAINTAINER']);
    $actor=['actor_id'=>'staff-1','roles'=>['MAINTAINER'],'request_id'=>'request-00000001'];
    $payload=['action'=>'preview','uuid_factura'=>$uuid,'link_id'=>1,'operation'=>'REPAIR_GROUP','target_group'=>700];
    return [$service,$sif,$web,$actor,$payload];
}
function uc044Check(bool $ok,string $message='assertion'): void { if (!$ok) throw new RuntimeException($message); }
function uc044Confirm($service,array $actor,array $previewPayload): array {
    $r=$service->handle($actor,$previewPayload);
    return array_merge($previewPayload,['action'=>'confirm','confirmed'=>true,'reason'=>'ORIGIN_MAPPING_CORRECTION',
        'expected_fingerprint'=>$r['preview']['fingerprint'],'idempotency_key'=>'command-00000001','correlation_id'=>'correlation-00000001']);
}
function uc044Throws(callable $f,int $code): void {
    try { $f(); } catch (Throwable $e) { uc044Check($e->getCode()===$code,'wrong error: '.$e->getMessage());return; }
    throw new RuntimeException('Expected exception');
}
$tests=[];
$tests['preview_has_no_persistence']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$r=$s->handle($actor,$p);
    uc044Check($r['preview']['after']['FACTURA_RELACIONADA']===700);
    uc044Check($a->data['commands']===[] && $b->data['events']===[]);
};
$tests['repair_is_audited_preserves_uuid_and_key_and_money']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$before=$a->data;$c=uc044Confirm($s,$actor,$p);$r=$s->handle($actor,$c);
    uc044Check($r['ok'] && $r['status']==='APPLIED');
    uc044Check(count($b->data['events'])===1 && count($a->data['audit'])===2 && count($a->data['operational'])===2);
    uc044Check($b->data['links'][0]['FACTURA_RELACIONADA']===700 && $b->data['links'][0]['IDEMPOTENCY_KEY']==='historical-key');
    uc044Check($before['invoice']===$a->data['invoice'] && $before['relations']===$a->data['relations'] && $before['lines']===$a->data['lines']);
    uc044Check(!$r['payment_authorized'] && !$r['individual_invoice_access_authorized']);
};
$tests['replay_new_http_request_no_second_write']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$c=uc044Confirm($s,$actor,$p);$r=$s->handle($actor,$c);
    $actor['request_id']='new-http-request';$rr=$s->handle($actor,$c);
    uc044Check($rr['replayed'] && $rr['uuid_item']===$r['uuid_item'] && count($b->data['events'])===1 && count($a->data['audit'])===2);
};
$tests['same_key_different_reason_conflicts']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$c=uc044Confirm($s,$actor,$p);$s->handle($actor,$c);$c['reason']='DIFFERENT_REASON';
    uc044Throws(fn()=>$s->handle($actor,$c),409);uc044Check(count($b->data['events'])===1);
};
$tests['stale_preview_records_review_without_web_write']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$c=uc044Confirm($s,$actor,$p);$b->data['links'][0]['UPDATED_AT']='other-version';
    $r=$s->handle($actor,$c);uc044Check(!$r['ok'] && $r['reason_code']==='UC044_PREVIEW_STALE');
    uc044Check($b->data['links'][0]['FACTURA_RELACIONADA']==='999' && $b->data['events']===[] && count($a->data['audit'])===2);
};
$tests['web_commit_failure_rolls_back_and_same_command_resumes']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$c=uc044Confirm($s,$actor,$p);$b->fail='commit_before';
    try { $s->handle($actor,$c);throw new RuntimeException('Expected outage'); } catch (PDOException $e) {}
    uc044Check($b->data['events']===[] && $b->data['links'][0]['FACTURA_RELACIONADA']==='999');
    $r=$s->handle($actor,$c);uc044Check($r['ok'] && count($b->data['events'])===1 && count($a->data['commands'])===1);
};
$tests['web_commit_ack_lost_recovers_from_receipt']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$c=uc044Confirm($s,$actor,$p);$b->fail='commit_after';
    try { $s->handle($actor,$c);throw new RuntimeException('Expected outage'); } catch (PDOException $e) {}
    uc044Check(count($b->data['events'])===1 && array_values($a->data['commands'])[0]['STATUS']==='PREPARED');
    // A later academic deletion must not force reapplying the already committed mapping.
    $b->data['enrollments']=[];
    $r=$s->handle($actor,$c);uc044Check($r['ok'] && $r['recovered_from_web_receipt'] && count($b->data['events'])===1);
};
$tests['sif_finalize_outage_recovers_no_second_web_update']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$c=uc044Confirm($s,$actor,$p);$a->fail='finish';
    try { $s->handle($actor,$c);throw new RuntimeException('Expected outage'); } catch (PDOException $e) {}
    uc044Check(count($b->data['events'])===1 && array_values($a->data['commands'])[0]['STATUS']==='PREPARED');
    $updates=count(array_filter($b->sql,fn($q)=>str_starts_with($q,'UPDATE fact_rels')));
    $r=$s->handle($actor,$c);uc044Check($r['recovered_from_web_receipt']);
    uc044Check($updates===count(array_filter($b->sql,fn($q)=>str_starts_with($q,'UPDATE fact_rels'))));
};
$tests['zero_affected_rows_is_not_success']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$c=uc044Confirm($s,$actor,$p);$b->fail='update_zero';
    $r=$s->handle($actor,$c);uc044Check(!$r['ok'] && $r['reason_code']==='UC044_WEB_UPDATE_NOT_APPLIED' && $b->data['events']===[]);
};
$tests['auditor_can_read_cannot_confirm']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$c=uc044Confirm($s,$actor,$p);$actor['roles']=['AUDITOR'];
    uc044Check($s->handle($actor,$p)['ok']);uc044Throws(fn()=>$s->handle($actor,$c),403);uc044Check($a->data['commands']===[]);
};
$tests['payload_cannot_supply_authority']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$actor['roles']=[];$p['roles']=['MAINTAINER'];$p['actor_id']='admin';
    uc044Throws(fn()=>$s->handle($actor,$p),403);uc044Check($a->sql===[] && $b->sql===[]);
};
$tests['group_scope_reuse_is_rejected']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$b->data['enrollments'][]=['ID'=>'102','FACTURA_RELACIONADA'=>'700','ANY'=>'2025','ENTITAT'=>null];
    uc044Throws(fn()=>$s->handle($actor,$p),409);
};
$tests['null_sif_group_not_invented']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$a->data['relations'][0]['FACTURA_RELACIONADA']=null;
    uc044Throws(fn()=>$s->handle($actor,$p),409);
};
$tests['foreign_fiscal_line_rejected']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$a->data['lines'][0]['SOURCE_ID']='102';uc044Throws(fn()=>$s->handle($actor,$p),409);
};
$tests['duplicate_document_group_rejected']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$r=$b->data['links'][0];$r['ID']='2';$r['FACTURA_RELACIONADA']='700';$b->data['links'][]=$r;
    uc044Throws(fn()=>$s->handle($actor,$p),409);
};
$tests['historical_document_not_repaired']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$a->data['invoice']['SOURCE_CHANNEL']='MIGRACIO';uc044Throws(fn()=>$s->handle($actor,$p),409);
};
$tests['historical_document_can_be_quarantined']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$a->data['invoice']['SOURCE_CHANNEL']='MIGRACIO';$p['operation']='MARK_REVIEW';unset($p['target_group']);
    $b->data['links'][0]['SYNC_STATE']='VERIFIED';$r=$s->handle($actor,uc044Confirm($s,$actor,$p));
    uc044Check($r['ok'] && $b->data['links'][0]['SYNC_STATE']==='REVIEW_REQUIRED');
};
$tests['verify_existing_correct_link_and_no_change_replay']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$b->data['links'][0]['FACTURA_RELACIONADA']='700';$p['operation']='VERIFY_LINK';unset($p['target_group']);
    $r=$s->handle($actor,uc044Confirm($s,$actor,$p));uc044Check($r['ok'] && $r['after']['SYNC_STATE']==='VERIFIED');
    $c=uc044Confirm($s,$actor,$p);$c['idempotency_key']='command-nochange';$r=$s->handle($actor,$c);
    uc044Check($r['status']==='NO_CHANGE' && count($b->data['events'])===2);
};
$tests['nontransactional_schema_blocks_before_intent']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$c=uc044Confirm($s,$actor,$p);$b->engine='MyISAM';uc044Throws(fn()=>$s->handle($actor,$c),503);
    uc044Check($a->data['commands']===[] && $b->data['events']===[]);
};
$tests['database_pair_mismatch_blocks_read']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$b->database='gestio';uc044Throws(fn()=>$s->handle($actor,$p),503);
};
$tests['confirmation_boolean_strict']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$c=uc044Confirm($s,$actor,$p);$c['confirmed']='true';uc044Throws(fn()=>$s->handle($actor,$c),422);
};
$tests['rectification_uses_immutable_original_source']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$uuid=$p['uuid_factura'];$original='bbbbbbbb-bbbb-cccc-dddd-eeeeeeeeeeee';
    $a->data['invoice']['TIPUS_FACTURA']='R4';$b->data['links'][0]['TIPUS_DOCUMENT']='RECTIFICATIVA';
    $a->data['rectifications']=[$uuid=>$original];$a->data['relations'][0]['UUID_FACTURA']=$original;
    $a->data['lines'][0]['UUID_FACTURA']=$original;
    $a->data['relations'][]=['ID'=>'2','UUID_FACTURA'=>$uuid,'SOURCE_TYPE'=>'RECTIFICATIVA','SOURCE_ID'=>null,
        'FACTURA_RELACIONADA'=>null,'ID_FACTURA_LINIA'=>null,'RELATION_TYPE'=>'RECTIFIES','VISIBLE_ALUMNE'=>0];
    $before=$a->data['relations'];$r=$s->handle($actor,uc044Confirm($s,$actor,$p));
    uc044Check($r['ok'] && $a->data['relations']===$before && count($a->data['invoice'])===5);
};
$tests['rectification_without_direct_sif_link_does_not_verify']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$uuid=$p['uuid_factura'];$original='bbbbbbbb-bbbb-cccc-dddd-eeeeeeeeeeee';
    $a->data['invoice']['TIPUS_FACTURA']='R4';$b->data['links'][0]['TIPUS_DOCUMENT']='RECTIFICATIVA';
    $a->data['rectifications']=[$uuid=>$original];$a->data['relations'][0]['UUID_FACTURA']=$original;
    $a->data['lines'][0]['UUID_FACTURA']=$original;
    uc044Throws(fn()=>$s->handle($actor,$p),409);
    uc044Check($a->data['commands']===[] && $b->data['events']===[],
        'unlinked rectification was persisted');
};
$tests['rectification_without_direct_sif_link_can_be_quarantined']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();
    $a->data['invoice']['TIPUS_FACTURA']='R4';
    $b->data['links'][0]['TIPUS_DOCUMENT']='RECTIFICATIVA';
    $b->data['links'][0]['SYNC_STATE']='VERIFIED';
    $p['operation']='MARK_REVIEW';
    unset($p['target_group']);
    $r=$s->handle($actor,uc044Confirm($s,$actor,$p));
    uc044Check($r['ok'] && $r['status']==='APPLIED');
    uc044Check($b->data['links'][0]['SYNC_STATE']==='REVIEW_REQUIRED'
        && count($b->data['events'])===1);
    uc044Check(!$r['fiscal_mutation_authorized'] && !$r['payment_authorized']);
};
$tests['changed_enrollment_after_preview_never_repaired']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$c=uc044Confirm($s,$actor,$p);$b->data['enrollments'][0]['FACTURA_RELACIONADA']='701';
    $r=$s->handle($actor,$c);uc044Check(!$r['ok'] && $b->data['events']===[]);
};
$tests['audit_failure_rolls_back_prepared_intent']=function():void {
    // Nontransactional audit tables are rejected before preparing anything.
    [$s,$a,$b,$actor,$p]=uc044Fixture();$c=uc044Confirm($s,$actor,$p);$a->engine='MyISAM';
    uc044Throws(fn()=>$s->handle($actor,$c),503);uc044Check($a->data['commands']===[]);
};
$tests['unsupported_action_and_unconfirmed_intent_do_not_persist']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$p['action']='delete';uc044Throws(fn()=>$s->handle($actor,$p),422);
    $p['action']='preview';$c=uc044Confirm($s,$actor,$p);unset($c['confirmed']);uc044Throws(fn()=>$s->handle($actor,$c),422);
    uc044Check($a->data['commands']===[] && $b->data['events']===[]);
};
$tests['history_contains_actor_reason_before_after_and_is_paged']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$s->handle($actor,uc044Confirm($s,$actor,$p));
    $command=array_values($a->data['commands'])[0];
    $h=$s->handle($actor,['action'=>'history','uuid_factura'=>$p['uuid_factura']]);
    uc044Check($h['history'][0]['ACTOR_ID']==='staff-1' && $h['history'][0]['BEFORE']['FACTURA_RELACIONADA']===999);
    uc044Check(!isset($h['history'][0]['INTENT_JSON']) && $h['next_cursor']===null);
    for($n=1;$n<=60;$n++){$copy=$command;$copy['UUID_ITEM']=sprintf('00000000-0000-4000-8000-%012d',$n);$a->data['commands'][$copy['UUID_ITEM']]=$copy;}
    $h=$s->handle($actor,['action'=>'history','uuid_factura'=>$p['uuid_factura']]);
    uc044Check(count($h['history'])===50 && $h['next_cursor']!==null);
    $next=$s->handle($actor,['action'=>'history','uuid_factura'=>$p['uuid_factura'],'before_item'=>$h['next_cursor']]);
    uc044Check(count($next['history'])===11 && $next['next_cursor']===null);
    uc044Check(array_intersect(array_column($h['history'],'UUID_ITEM'),array_column($next['history'],'UUID_ITEM'))===[]);
};
$tests['required_audit_failure_prevents_any_web_write']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$c=uc044Confirm($s,$actor,$p);$a->fail='audit';
    try{$s->handle($actor,$c);throw new RuntimeException('Expected audit failure');}catch(PDOException $e){}
    uc044Check($a->data['commands']===[] && $b->data['events']===[]);
};
$tests['final_audit_failure_after_web_commit_is_recoverable']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$c=uc044Confirm($s,$actor,$p);$a->fail='audit_finish';
    try{$s->handle($actor,$c);throw new RuntimeException('Expected audit failure');}catch(PDOException $e){}
    uc044Check(count($b->data['events'])===1 && array_values($a->data['commands'])[0]['STATUS']==='PREPARED');
    $r=$s->handle($actor,$c);uc044Check($r['recovered_from_web_receipt'] && count($a->data['audit'])===2);
};
$tests['postcondition_is_re_read_before_success']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();$c=uc044Confirm($s,$actor,$p);$b->fail='postcondition';
    $r=$s->handle($actor,$c);uc044Check(!$r['ok'] && $r['reason_code']==='UC044_POSTCONDITION_FAILED');
    uc044Check($b->data['events']===[] && $b->data['links'][0]['FACTURA_RELACIONADA']==='999');
};
$tests['contradictory_sif_groups_do_not_verify_mapping']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();
    $other=$a->data['relations'][0];$other['ID']='2';$other['FACTURA_RELACIONADA']='701';
    $a->data['relations'][]=$other;
    uc044Throws(fn()=>$s->handle($actor,$p),409);
    uc044Check($a->data['commands']===[] && $b->data['events']===[],'conflict persisted before confirmation');
};
$tests['historical_replay_cannot_undo_later_web_change']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();
    $c=uc044Confirm($s,$actor,$p);$applied=$s->handle($actor,$c);
    uc044Check($applied['status']==='APPLIED','initial repair missing');
    $b->data['links'][0]['FACTURA_RELACIONADA']=888;
    $writes=count(array_filter($b->sql,fn(string $q):bool=>str_starts_with($q,'UPDATE fact_rels')));
    $actor['request_id']='fresh-signed-request';
    $replay=$s->handle($actor,$c);
    uc044Check($replay['replayed'] && $replay['result_is_historical'],'replay is not historical');
    uc044Check($replay['after']['FACTURA_RELACIONADA']===700,'historical result rewritten');
    uc044Check($b->data['links'][0]['FACTURA_RELACIONADA']===888,'replay changed current mapping');
    uc044Check(count(array_filter($b->sql,fn(string $q):bool=>str_starts_with($q,'UPDATE fact_rels')))===$writes,
        'a second WEB update was attempted');
};
$tests['same_idempotency_key_for_other_invoice_is_rejected']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();
    $c=uc044Confirm($s,$actor,$p);$s->handle($actor,$c);
    $different='bbbbbbbb-bbbb-cccc-dddd-eeeeeeeeeeee';
    $a->data['invoice']['UUID_FACTURA']=$different;
    $c['uuid_factura']=$different;
    $actor['request_id']='new-http-request';
    uc044Throws(fn()=>$s->handle($actor,$c),409);
    uc044Check(count($a->data['commands'])===1 && count($b->data['events'])===1,
        'same actor key created a new mapping command');
};
$tests['foreign_web_receipt_does_not_finalize_command']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();
    $c=uc044Confirm($s,$actor,$p);
    // Obtain a real receipt through the commit/recovery path, then corrupt
    // its document identity. WEB and SIF must never share fixture tables.
    $a->fail='finish';
    uc044Throws(fn()=>$s->handle($actor,$c),0);
    $item=array_key_first($b->data['events']);
    $b->data['events'][$item]['UUID_FACTURA']='bbbbbbbb-bbbb-cccc-dddd-eeeeeeeeeeee';
    $r=$s->handle($actor,$c);
    uc044Check(!$r['ok'] && $r['reason_code']==='UC044_RECEIPT_CONFLICT',
        'foreign WEB receipt was accepted');
    uc044Check(count($b->data['events'])===1 && $b->data['links'][0]['FACTURA_RELACIONADA']===700,
        'foreign receipt triggered another WEB write');
    uc044Check(count($a->data['commands'])===1
        && array_values($a->data['commands'])[0]['STATUS']==='REVIEW_REQUIRED',
        'foreign receipt was not durably rejected');
};
$tests['incomplete_sif_source_remains_readable_and_quarantinable']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();
    $a->data['relations'][0]['SOURCE_ID']=null;
    $b->data['links'][0]['SYNC_STATE']='VERIFIED';
    $view=$s->handle($actor,['action'=>'view','uuid_factura'=>$p['uuid_factura']]);
    uc044Check($view['ok'] && $view['snapshot']['relations'][0]['SOURCE_ID']===null,
        'incomplete source was hidden or rejected by read path');
    $p['operation']='MARK_REVIEW';unset($p['target_group']);
    $c=uc044Confirm($s,$actor,$p);
    $result=$s->handle($actor,$c);
    uc044Check($result['ok'] && $result['status']==='APPLIED'
        && $b->data['links'][0]['SYNC_STATE']==='REVIEW_REQUIRED',
        'unsafe SIF source blocked WEB quarantine');
    uc044Check($a->data['relations'][0]['SOURCE_ID']===null
        && $a->data['relations'][0]['ID_FACTURA_LINIA']==='9',
        'quarantine silently repaired immutable SIF origins');
};
$tests['incomplete_sif_source_cannot_be_verified_or_repaired']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();
    $a->data['relations'][0]['SOURCE_ID']=null;
    $b->data['links'][0]['FACTURA_RELACIONADA']='700';
    $p['operation']='VERIFY_LINK';unset($p['target_group']);
    uc044Throws(fn()=>$s->handle($actor,$p),409);
    $p['operation']='REPAIR_GROUP';$p['target_group']=700;
    uc044Throws(fn()=>$s->handle($actor,$p),409);
    uc044Check($a->data['commands']===[] && $b->data['events']===[],
        'incomplete source allowed a write');
};
$tests['broken_line_reference_can_be_quarantined_but_not_verified']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();
    $a->data['relations'][0]['ID_FACTURA_LINIA']='invalid-line';
    $b->data['links'][0]['FACTURA_RELACIONADA']='700';
    $p['operation']='VERIFY_LINK';unset($p['target_group']);
    uc044Throws(fn()=>$s->handle($actor,$p),409);
    $b->data['links'][0]['SYNC_STATE']='VERIFIED';
    $p['operation']='MARK_REVIEW';
    $c=uc044Confirm($s,$actor,$p);
    $result=$s->handle($actor,$c);
    uc044Check($result['ok'] && $b->data['links'][0]['SYNC_STATE']==='REVIEW_REQUIRED',
        'invalid line ID blocked quarantine');
    uc044Check($a->data['relations'][0]['ID_FACTURA_LINIA']==='invalid-line',
        'quarantine changed original SIF relation');
};
$tests['invalid_web_group_is_visible_and_quarantinable_not_verified']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();
    $b->data['enrollments'][0]['FACTURA_RELACIONADA']='invalid-group';
    $b->data['links'][0]['SYNC_STATE']='VERIFIED';
    $view=$s->handle($actor,['action'=>'view','uuid_factura'=>$p['uuid_factura']]);
    uc044Check($view['ok'] && $view['snapshot']['enrollments'][0]['FACTURA_RELACIONADA']==='invalid-group',
        'invalid WEB group was erased from evidence');
    $p['operation']='REPAIR_GROUP';uc044Throws(fn()=>$s->handle($actor,$p),409);
    $p['operation']='MARK_REVIEW';unset($p['target_group']);
    $result=$s->handle($actor,uc044Confirm($s,$actor,$p));
    uc044Check($result['ok'] && $b->data['links'][0]['SYNC_STATE']==='REVIEW_REQUIRED',
        'invalid WEB group blocked review quarantine');
    uc044Check($b->data['enrollments'][0]['FACTURA_RELACIONADA']==='invalid-group',
        'WEB enrollment was silently changed');
};
$tests['corrupt_web_receipt_result_never_finalizes_sif']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();
    $c=uc044Confirm($s,$actor,$p);
    $b->fail='commit_after';
    try { $s->handle($actor,$c); throw new RuntimeException('Expected uncertain commit'); }
    catch (PDOException $expected) {}
    uc044Check(count($b->data['events'])===1
        && array_values($a->data['commands'])[0]['STATUS']==='PREPARED',
        'fixture must preserve an ambiguous committed WEB receipt');
    $b->fail='receipt_bad_result';
    $r=$s->handle($actor,$c);
    uc044Check(!$r['ok'] && ($r['reason_code']??null)==='UC044_RECEIPT_CONFLICT',
        'invalid receipt result was accepted');
    uc044Check(array_values($a->data['commands'])[0]['STATUS']==='REVIEW_REQUIRED',
        'inconsistent receipt was finalized as success');
    uc044Check(count($b->data['events'])===1,'recovery wrote another WEB receipt');
};
$tests['duplicate_key_upsert_uses_only_mutable_columns']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();
    $c=uc044Confirm($s,$actor,$p);
    $s->handle($actor,$c);
    $actor['request_id']='new-hmac-request-id';
    $replay=$s->handle($actor,$c);
    uc044Check(($replay['replayed']??false)===true,'expected idempotent replay');
    $inserts=array_values(array_filter($a->sql,static fn(string $query):bool=>
        str_starts_with($query,'INSERT INTO fact_relation_maintenance_command')));
    uc044Check(count($inserts)===2,'prepare must exercise insert and duplicate replay');
    foreach ($inserts as $sql) {
        uc044Check(str_contains($sql,'ON DUPLICATE KEY UPDATE STATUS=STATUS'),
            'no-op conflict update requires only the permitted STATUS column');
        uc044Check(!str_contains($sql,'UPDATE KEY_HASH=KEY_HASH'),
            'immutable KEY_HASH update violates the column grant');
    }
    uc044Check(count($a->data['commands'])===1 && count($b->data['events'])===1,
        'duplicate replay must not add a new intent or WEB receipt');
};
$tests['terminal_replay_rejects_inconsistent_stored_result']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();
    $c=uc044Confirm($s,$actor,$p);
    $r=$s->handle($actor,$c);
    uc044Check($r['ok'] && $r['status']==='APPLIED','fixture did not complete');
    $uuidItem=$r['uuid_item'];
    $stored=json_decode($a->data['commands'][$uuidItem]['RESULT_JSON'],true,64,JSON_THROW_ON_ERROR);
    $stored['uuid_run']='bbbbbbbb-bbbb-cccc-dddd-eeeeeeeeeeee';
    $a->data['commands'][$uuidItem]['RESULT_JSON']=json_encode($stored,JSON_THROW_ON_ERROR);
    uc044Throws(fn()=>$s->handle($actor,$c),409);
    uc044Check(count($b->data['events'])===1,'replay added WEB receipt');
    uc044Check($b->data['links'][0]['FACTURA_RELACIONADA']===700,'replay changed WEB link');
};
$tests['web_receipt_snapshot_mismatch_requires_review']=function():void {
    [$s,$a,$b,$actor,$p]=uc044Fixture();
    $c=uc044Confirm($s,$actor,$p);
    $b->fail='commit_after';
    try { $s->handle($actor,$c); throw new RuntimeException('Expected ambiguous commit'); }
    catch (PDOException $expected) {}
    uc044Check(count($b->data['events'])===1
        && array_values($a->data['commands'])[0]['STATUS']==='PREPARED',
        'fixture must retain a committed WEB receipt and a prepared SIF command');
    $b->fail='receipt_bad_snapshot';
    $updatesBefore=count(array_filter($b->sql,static fn(string $query):bool=>
        str_starts_with($query,'UPDATE fact_rels')));
    $result=$s->handle($actor,$c);
    uc044Check(!$result['ok'] && ($result['reason_code']??null)==='UC044_RECEIPT_CONFLICT',
        'mismatched immutable WEB snapshot was accepted');
    uc044Check(array_values($a->data['commands'])[0]['STATUS']==='REVIEW_REQUIRED',
        'inconsistent receipt was marked applied');
    uc044Check(count($b->data['events'])===1
        && count(array_filter($b->sql,static fn(string $query):bool=>
            str_starts_with($query,'UPDATE fact_rels')))===$updatesBefore,
        'recovery attempted a second WEB write');
};
$passed=0;$failed=0;
foreach($tests as $name=>$test) { try {$test();$passed++;echo '[PASS] '.$name.PHP_EOL;}
    catch(Throwable $e) {$failed++;echo '[FAIL] '.$name.': '.$e->getMessage().PHP_EOL;} }
echo json_encode(['suite'=>'UC044_MAINTENANCE_PDO_SIMULATED','passed'=>$passed,'failed'=>$failed,'mysql_executed'=>false],JSON_THROW_ON_ERROR),PHP_EOL;
exit($failed===0?0:1);
