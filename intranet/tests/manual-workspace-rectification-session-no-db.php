<?php
declare(strict_types=1);
require __DIR__.'/../app/ManualWorkspaceRectificationSession.php';
function check(bool $ok):void {if(!$ok)throw new RuntimeException('check failed');}
function rejects(callable $f):void {try{$f();}catch(RuntimeException $e){check($e->getCode()===409);return;}throw new RuntimeException('expected rejection');}
$s=[];$uuid='70b4d5ba-ea9f-45bc-995e-2f2c8a9e3ea1';$event='7545c1ef-b10b-41fd-ad36-b798ea03480f';$issued='36194651-6da4-42af-a081-7396c708eb29';
ManualWorkspaceRectificationSession::search($s,'a',[['uuid_factura'=>$uuid]]);
check(ManualWorkspaceRectificationSession::selected($s,'a',$uuid)===$uuid);
rejects(fn()=>ManualWorkspaceRectificationSession::selected($s,'b',$uuid));
rejects(fn()=>ManualWorkspaceRectificationSession::selected($s,'a',$issued));
$c=['state'=>'APPROVED','decision_event_uuid'=>$event,'correction'=>['amount'=>'95.00']];
$p=['workspace_execution_available'=>true,'fingerprint'=>str_repeat('a',64),'uuid_factura_rectificada'=>$uuid,'mail_previews'=>['GESTIO'=>['fingerprint'=>str_repeat('b',64)]]];
putenv('INTRA_MANUAL_RECTIFICATION_WORKSPACE_WRITE_ENABLED=0');
check(ManualWorkspaceRectificationSession::prepare($s,'a',$uuid,$c,$p)===null);
putenv('INTRA_MANUAL_RECTIFICATION_WORKSPACE_WRITE_ENABLED=1');
$bad=$p;$bad['fingerprint']='bad';
rejects(fn()=>ManualWorkspaceRectificationSession::prepare($s,'a',$uuid,$c,$bad));
check(ManualWorkspaceRectificationSession::prepare($s,'a',$uuid,$c,$p)===$event);
rejects(fn()=>ManualWorkspaceRectificationSession::reserve($s,'b',$event));
rejects(fn()=>ManualWorkspaceRectificationSession::reserve($s,'a',$event));
rejects(fn()=>ManualWorkspaceRectificationSession::reserve($s,'a',$event,'CONTACT'));
$payload=ManualWorkspaceRectificationSession::reserve($s,'a',$event,'GESTIO');
check($payload['delivery']===['destination'=>'GESTIO','fingerprint'=>str_repeat('b',64)]);
check($payload['correction']===$c['correction']&&$payload['classification_event_uuid']===$event);
rejects(fn()=>ManualWorkspaceRectificationSession::reserve($s,'a',$event));
check(ManualWorkspaceRectificationSession::pending($s,'b')===null);
check(ManualWorkspaceRectificationSession::prepare($s,'a',$uuid,$c,$p)===null);
$c['execution']=['decision_event_uuid'=>$event,'result'=>'SUCCEEDED','uuid_factura_rectificativa'=>$issued];
ManualWorkspaceRectificationSession::reconcile($s,'a',$c);
check(ManualWorkspaceRectificationSession::pending($s,'a')!==null);
$c['workspace_result']=['uuid_factura'=>$issued];
ManualWorkspaceRectificationSession::reconcile($s,'b',$c);
check(ManualWorkspaceRectificationSession::pending($s,'a')!==null);
ManualWorkspaceRectificationSession::reconcile($s,'a',$c);
check(ManualWorkspaceRectificationSession::pending($s,'a')===null);
$preview=['billing'=>['name'=>'Fixture'],'totals'=>['total'=>'-20.00'],'lines'=>[['total'=>'-20.00']],
    'member_effect'=>null,'specialist_line_effect'=>['before'=>['80.00'],'after'=>['60.00']],
    'draft_pdf_available'=>true,'draft_pdf_base64'=>'fixture','mail_previews'=>['GESTIO'=>['subject'=>'Factura rectificativa']]];
$proposal=['state'=>'PROPOSED','proposal_uuid'=>$event,'workspace_execution_available'=>true,'preview'=>$preview];
$restored=ManualWorkspaceRectificationSession::proposalPreview($uuid,$proposal,true);
check($restored['proposal_uuid']===$event&&$restored['specialist_line_effect']===$preview['specialist_line_effect']
    &&$restored['draft_pdf_base64']==='fixture'&&$restored['mail_previews']===$preview['mail_previews']);
check(ManualWorkspaceRectificationSession::proposalPreview($uuid,array_replace($proposal,['workspace_execution_available'=>false]),true)['proposal_uuid']===null);
check(ManualWorkspaceRectificationSession::proposalPreview($uuid,array_replace($proposal,['state'=>'STALE']),true)['proposal_uuid']===null);
check(ManualWorkspaceRectificationSession::proposalPreview($uuid,['state'=>'PREVIEW_ONLY']+$preview)['proposal_uuid']===null);
putenv('INTRA_MANUAL_RECTIFICATION_WORKSPACE_WRITE_ENABLED=0');
check(ManualWorkspaceRectificationSession::proposalPreview($uuid,$proposal,true)['proposal_uuid']===null);
rejects(fn()=>ManualWorkspaceRectificationSession::proposalPreview($uuid,array_replace($proposal,['preview'=>null]),true));
echo "manual rectification session and resumed draft: PASS\n";

