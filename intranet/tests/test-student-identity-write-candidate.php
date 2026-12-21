<?php
declare(strict_types=1);
// No database, no flags enabled, synthetic identity only.
require dirname(__DIR__).'/app/IntranetStudentIdentityEditor.php';
require dirname(__DIR__).'/app/IntranetStudentIdentityWriter.php';
function checkIdentity(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
}
$row = array_fill_keys(['IDPAG','A_PAGAR','PAGAMENT','usuari','TIPUS_DESC','GENERAT',
    'FRACCIONAT','INSC_MAILING','enviat_correu_confirmacio','correu_pendent_inici',
    'correu_pendent_inici_gen','correu_curs_superat','correu_info_certificat'],'0');
$row += array_fill_keys(['DATA PAG','DATA_BAIXA','data_reclamacio','CERTIFICAT','OBS CERT','OBSERVACIONS',
    'COMENTARIS','FRACCIO','pag_observacions','reclamat','forma_pagament','MOTIU_BAIXA','QUI_BAIXA','FACTURA_RELACIONADA'],null);
$row += ['TIPUS_INSC'=>'I','INSC CURS'=>'0','PERENNE'=>'X'];
$row['A_PAGAR']='0.00';$row['PAGAMENT']='0.00';
checkIdentity(IntranetStudentIdentityWriter::eligible($row),'isolated registration');
foreach (['IDPAG'=>'20','A_PAGAR'=>'1.00','PAGAMENT'=>'0.01','usuari'=>'12','TIPUS_DESC'=>'4',
    'TIPUS_INSC'=>'P','INSC CURS'=>'1','GENERAT'=>'1','OBS CERT'=>'issued','OBSERVACIONS'=>'PACK|',
    'FACTURA_RELACIONADA'=>'21','DATA PAG'=>'2026-01-01','enviat_correu_confirmacio'=>'1','PERENNE'=>'S',
    'FRACCIONAT'=>null] as $k=>$v) {
    $changed=$row;$changed[$k]=$v;
    checkIdentity(!IntranetStudentIdentityWriter::eligible($changed),'reject '.$k);
}
$pending=$row;$pending['IDPAG']='1234';$pending['A_PAGAR']='37.50';$pending['enviat_correu_confirmacio']='1';
checkIdentity(!IntranetStudentIdentityWriter::eligible($pending),'positive IDPAG without cutover proof');
checkIdentity(IntranetStudentIdentityWriter::eligible($pending,true),'ordinary unpaid positive IDPAG');
foreach (['PAGAMENT'=>'0.01','TIPUS_DESC'=>'4','TIPUS_INSC'=>'P','usuari'=>'12',
    'FACTURA_RELACIONADA'=>'42','INSC CURS'=>'C','IDPAG'=>'-1','A_PAGAR'=>'-3.00'] as $k=>$v) {
    $changed=$pending;$changed[$k]=$v;
    checkIdentity(!IntranetStudentIdentityWriter::eligible($changed,true),'positive rejects '.$k);
}
$activePending=$pending;$activePending['INSC CURS']='1';
checkIdentity(IntranetStudentIdentityWriter::eligible($activePending,true),'active ordinary unpaid positive IDPAG');
checkIdentity(!IntranetStudentIdentityWriter::eligible($activePending,false),'no cutover means no active pending edit');
$missing=$row;unset($missing['CERTIFICAT']);
checkIdentity(!IntranetStudentIdentityWriter::eligible($missing),'missing column is not empty');
$old=getenv('INTRA_ACADEMIC_IDENTITY_AUDIT_KEY');
putenv('INTRA_ACADEMIC_IDENTITY_AUDIT_KEY='.str_repeat('k',32));
try {
    $ticketMaker=new ReflectionMethod(IntranetStudentIdentityWriter::class,'ticket');
    $now=1797000000;
    $command=['general',17,'1234','test-actor','12345678Z','old@example.test','00000000T','new@example.test','Correcció','AUTHORIZED',str_repeat('f',64)];
    $token=$ticketMaker->invoke(null,'5',$now+60,$command);
    checkIdentity(IntranetStudentIdentityWriter::ticketMatches($token,'5',$command,$now),'valid ticket');
    checkIdentity(!IntranetStudentIdentityWriter::ticketMatches($token,'6',$command,$now),'stale revision');
    checkIdentity(!IntranetStudentIdentityWriter::ticketMatches($token,'5',$command,$now+61),'expired ticket');
    foreach ($command as $i=>$value) {
        $other=$command;$other[$i]='changed';
        checkIdentity(!IntranetStudentIdentityWriter::ticketMatches($token,'5',$other,$now),'bound command field '.$i);
    }
    checkIdentity(!IntranetStudentIdentityWriter::ticketMatches($token.'x','5',$command,$now),'malformed ticket');
} finally {
    if ($old===false) putenv('INTRA_ACADEMIC_IDENTITY_AUDIT_KEY');
    else putenv('INTRA_ACADEMIC_IDENTITY_AUDIT_KEY='.$old);
}
echo "Identity candidate: isolated scope and ticket assertions passed\n";
