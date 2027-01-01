<?php
declare(strict_types=1);
// CLI only. Reuse production renderers and change validation against in-memory data.
if (PHP_SAPI!=='cli') {http_response_code(404);exit(2);}
require_once __DIR__.'/../../app/IntranetEnrollmentAcademicReader.php';
require_once __DIR__.'/../../app/IntranetEnrollmentPaymentReader.php';
require_once __DIR__.'/../../app/IntranetConsultaInformacioEdit.php';
$values=[];
foreach (['enrollment','payment'] as $scope) {
    $values[$scope]=array_fill_keys(array_keys(IntranetStudentPersonalEditor::fields($scope)),null);
}
$values['enrollment']['nom']='Exemple';
$values['payment']['data_reclamacio']='2026-12-03 14:25:37';
$note='Inscripció';
$steps=[];
foreach ([null,['enrollment','nom','Prova'],['enrollment','comentaris','Seguiment'],['enrollment','observacions_humanes','Revisió vàlida'],['payment','pag_observacions','Revisat']] as $step) {
    $change=null;
    if ($step) {
        [$scope,$key,$value]=$step;
        $change=[$key=>['old'=>$key==='observacions_humanes'?$note:$values[$scope][$key],'value'=>$value]];
        if ($scope==='enrollment') {
            $audited=IntranetConsultaInformacioEdit::plan(11,'TEST-X',$change,[11,2026,'12','TEST','B','1',0,123,'',null,0,$note]);
            if ($audited['changes']!==$change) throw new LogicException('Unexpected academic change');
        }
        if ($key==='observacions_humanes') {
            $note=$audited['effects'][$key]['after'];
            IntranetConsultaInformacioEdit::checkNoteStorage($note,'latin1',4000,4000);
        } else {
            $plan=IntranetStudentPersonalEditor::plan($scope,11,'TEST-X',$change);
            $values[$scope][$key]=$plan['audit'][$key]['value'];
        }
    }
    $e=['ID'=>11,'ANY'=>2026,'MES'=>'12','CURS'=>'TEST','Grup'=>'B','INSCRIT'=>'1','GENERAT'=>0,
        'HUMAN_NOTES_AVAILABLE'=>true,'OBSERVACIONS_HUMANES'=>$note,
        'NOM'=>$values['enrollment']['nom'],'COMENTARIS'=>$values['enrollment']['comentaris'],
        'PERENNE'=>'0','INSC_MAILING'=>'1','TIPUS_INSC'=>'I','DNI'=>'TEST-X'];
    $c=['SOURCE'=>'curs','ID_CURS'=>'2026TEST12','ROOM'=>'B','TITOL'=>'Prova','ESTAT'=>'1'];
    $row=['A_PAGAR'=>'80.00','PAGAMENT'=>'0.00','DATA_PAG'=>null,'IDPAG'=>'123',
        'PAG_OBSERVACIONS'=>$values['payment']['pag_observacions'],'FRACCIONAT'=>1,'FRACCIO'=>'',
        'FACTURA_RELACIONADA'=>null,'DATA_RECLAMACIO'=>$values['payment']['data_reclamacio'],'RECLAMAT'=>null,'TIPUS_INSC'=>'I'];
    $payment=IntranetEnrollmentPaymentReader::render($row,['matched'=>[],'review'=>[]],11,true,false,'',true);
    $item=['html'=>IntranetEnrollmentAcademicReader::render($e,$c,[],2,['status'=>'absent'],$payment).'<!--info-enrollment-11-end-->','change'=>$change];
    foreach($values as $scope=>$fields)$item[$scope]=IntranetStudentPersonalEditor::snapshotFromExactValues($scope,11,$fields);
    // Distinct test tokens exercise transport only. No signing key or journal.
    $item['enrollment']['fields'][]=['key'=>'observacions_humanes','label'=>'Observacions humanes','value'=>$note,
        'editable'=>true,'multiline'=>true,'required'=>false,'max'=>4000,'append_only'=>false];
    $item['enrollment']['edit_token']=str_repeat((string)count($steps),64);
    $item['enrollment']['fields']=array_values(array_filter($item['enrollment']['fields'],static fn($f)=>$f['key']!=='observacions'));
    $steps[]=$item;
}
echo json_encode($steps,JSON_THROW_ON_ERROR);
