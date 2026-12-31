<?php
declare(strict_types=1);
function changeEvidence(PDO $db,PDO $sif,array $job,bool $write):void{
    $e=$job['event'];$a=(int)$e['origin'];$b=(int)$e['target'];
    schema($db,'historical_course_change_evidence');
    $x=single($db,'SELECT * FROM inscripcions WHERE ID=? FOR UPDATE',[$a]);
    $y=single($db,'SELECT * FROM inscripcions WHERE ID=? FOR UPDATE',[$b]);
    $dni=fn($r)=>preg_replace('/\s+/','',strtoupper($r['DNI']));
    $code=fn($r)=>strtoupper(trim($r['ANY']).trim($r['CURS']).str_pad(trim($r['MES']),2,'0',STR_PAD_LEFT).trim($r['Grup']));
    guard($a!==$b&&$dni($x)!==''&&$dni($x)===$dni($y)&&$code($x)!==$code($y)&&!empty($x['DATA_BAIXA'])&&!str_starts_with((string)$x['DATA_BAIXA'],'0000-00-00'),'CHANGE_OWNER');
    guard(!rows($sif,'SELECT UUID_EVENT FROM course_change_event WHERE SOURCE_ENROLLMENT_ID IN (?,?) OR TARGET_ENROLLMENT_ID IN (?,?)',[$a,$b,$a,$b]),'LIVE_CHANGE');
    guard(!rows($db,'SELECT ID FROM historical_course_change_evidence WHERE SOURCE_ENROLLMENT_ID IN (?,?) OR TARGET_ENROLLMENT_ID IN (?,?) FOR UPDATE',[$a,$b,$a,$b]),'ALREADY_DOCUMENTED');
    $body=['schema'=>'MIG3_DOCUMENTARY','source_id'=>$a,'target_id'=>$b,'source_key'=>$code($x),'target_key'=>$code($y),
      'source_date'=>$x['DATA_INSC'],'target_date'=>$y['DATA_INSC'],'cancel_date'=>$x['DATA_BAIXA'],
      'source_note_sha256'=>hash('sha256',(string)$x['MOTIU_BAIXA']),'target_note_sha256'=>hash('sha256',(string)$y['OBSERVACIONS']),
      'proof'=>$e['proof'],'economic_fiscal_state'=>'NOT_RECONCILED'];
    $h=hash('sha256',json_encode($body,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
    $body['evidence_sha256']=$h;
    if(!$write)return;
    insertRow($db,'historical_course_change_evidence',[
      'SOURCE_ENROLLMENT_ID'=>$a,'TARGET_ENROLLMENT_ID'=>$b,'SOURCE_COURSE_KEY'=>$code($x),'TARGET_COURSE_KEY'=>$code($y),
      'SOURCE_ENROLLED_AT'=>$x['DATA_INSC'],'TARGET_ENROLLED_AT'=>$y['DATA_INSC'],'SOURCE_CANCELLED_AT'=>$x['DATA_BAIXA'],
      'SOURCE_IDPAG_SNAPSHOT'=>$x['IDPAG']?:null,'TARGET_IDPAG_SNAPSHOT'=>$y['IDPAG']?:null,
      'SOURCE_INVOICE_REF_SNAPSHOT'=>$x['FACTURA_RELACIONADA']?:null,'TARGET_INVOICE_REF_SNAPSHOT'=>$y['FACTURA_RELACIONADA']?:null,
      'SOURCE_AMOUNT_SNAPSHOT'=>$x['A_PAGAR'],'TARGET_AMOUNT_SNAPSHOT'=>$y['A_PAGAR'],'TARGET_PAID_SNAPSHOT'=>$y['PAGAMENT'],
      'MANAGEMENT_FEE_HINT'=>(int)($e['fee_hint']??false),'MANAGEMENT_FEE_AMOUNT'=>null,
      'EVIDENCE_RULE'=>'MIG3_REVIEWED','EVIDENCE_HASH'=>$h,'EVIDENCE_JSON'=>json_encode($body,JSON_THROW_ON_ERROR),
      'SIF_SYNC_STATUS'=>'NOT_WRITTEN','FINANCIAL_REVIEW_STATUS'=>'NOT_RECONCILED']);
    single($db,'SELECT ID FROM historical_course_change_evidence WHERE SOURCE_ENROLLMENT_ID=? AND TARGET_ENROLLMENT_ID=? AND EVIDENCE_HASH=?',[$a,$b,$h]);
}
