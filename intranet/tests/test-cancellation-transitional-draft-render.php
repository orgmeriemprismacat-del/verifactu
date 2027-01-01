<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/IntranetEnrollmentAcademicReader.php';

function check(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}
$fixture = ['INSCRIT' => '1', 'OBSERVACIONS' => '<script>alert(1)</script>', 'NOM' => 'Alumne fictici'];
$fixture += ['projection'=>['PAGAMENT'=>'90.00','A_PAGAR'=>'90.00'], 'course'=>[
    'TITOL'=>'Prova <b>', 'DATAI'=>'2026-01-08', 'DATAF'=>'2099-12-01', 'TUTOR_NOM'=>'Anna'],
    'author'=>'Nom de prova','department'=>'Secretaria','Grup'=>'A'];
$html = IntranetEnrollmentAcademicReader::renderCancellationContext(123, $fixture, '<p>Pagament de prova</p>', 'No verificat');
if (in_array($argv[1]??'', ['--commands','--registered','--visual'],true)) {
    require_once __DIR__.'/../app/IntranetCancellationCommand.php';
    putenv('SIF_ENV=development');
    putenv('SIF_ENROLLMENT_CANCELLATION_UI_ENABLED=1');
    putenv('INTRA_CANCELLATION_2008_DEV=1');
    if ($argv[1]==='--visual') {
        $fixture['course']['TITOL']='Estratègies per fomentar la lectura a l’aula';
        $fixture['OBSERVACIONS']='';
        $fixture+=['ANY'=>'2026','MES'=>'Gener','CURS'=>'LECT','CORREU'=>'alumne@example.org'];
    }
    if ($argv[1]==='--registered') {
        $fixture['INSCRIT']='X';
        $fixture['MOTIU_BAIXA']='Motiu <registrat>';
    } elseif ($argv[1]==='--commands') {
        $fixture['projection']['PAGAMENT']='0.00';
    }
    echo IntranetEnrollmentAcademicReader::renderCancellationContext(123,$fixture,'','');
    return;
}
foreach (['verified'=>'Signatura de les comunicacions verificada','mixed'=>'versions diferents',
    'unavailable'=>'No s’ha pogut verificar la signatura'] as $status=>$message) {
    $panel=IntranetEnrollmentAcademicReader::renderCancellationContext(123,['signatureCheck'=>$status]+$fixture,'','');
    check(str_contains($panel,'data-baixa-signature>'.$message) || ($status==='mixed' && str_contains($panel,$message)),
        'Signature status in the transitional review');
    check(!str_contains($panel,'data-baixa-signature>Nom de prova'),'Check does not display personal data');
}
$unsigned=IntranetCancellationModal::render(true,['author'=>' ']+$fixture);
check(str_contains($unsigned,'signatura de l’operador') && !str_contains($unsigned,'data-student')
    && !str_contains($unsigned,'Hola Anna,') && str_contains($unsigned,'REFUND_PARTIAL'),'No unsigned previews');
$incomplete=IntranetCancellationModal::render(true,['previewIncomplete'=>true]+$fixture);
check(str_contains($incomplete,'altres inscripcions') && !str_contains($incomplete,'data-student')
    && !str_contains($incomplete,'signatura de l’operador'),'Do not guess other active courses');
require_once __DIR__.'/../app/Usuari.php';
require_once __DIR__.'/../app/IntranetCancellationOperator.php';
$sessionOperator=new Usuari();
$sessionOperator->replaceProfile('Núria','Serra',null);
$verified=IntranetCancellationOperator::individual($sessionOperator);
check(substr_count(IntranetCancellationModal::render(true,$verified+$fixture),'Núria Serra')===2,
    'Authenticated session profile signs both previews without a department');
foreach (['KEEP', 'REFUND_TOTAL', 'REFUND_PARTIAL', 'REVIEW'] as $option) {
    check(str_contains($html, 'value="' . $option . '"'), 'Missing draft option ' . $option);
}
check(strpos($html, 'value="KEEP"') < strpos($html, 'value="REFUND_TOTAL"'), 'Keep is the first/default proposal');
check(str_contains($html, '&lt;script&gt;alert(1)&lt;/script&gt;'), 'Existing observations escaped');
check(!str_contains($html, '<script>'), 'No executable observations');
check(str_contains($html, 'id="prisma-cancellation-observations"'), 'Draft observations');
check(str_contains($html, 'id="prisma-cancellation-partial"'), 'Partial refund input');
check(str_contains($html, 'id="prisma-cancellation-notify"'), 'Original notification preference');
check(!str_contains($html, '<form') && !str_contains($html, 'type="submit"'), 'No form submission');
check(str_contains($html, 'disabled aria-disabled="true">Confirma la baixa'), 'Confirmation remains blocked');
check(str_contains($html, '<fieldset>'), 'Active enrollment can edit local draft');
check(str_contains($html,'data-student') && str_contains($html,'Hola Anna,'), 'Both templates rendered');
check(str_contains($html,'Prova &lt;b&gt;') && substr_count($html,'Nom de prova')===2,'Escaped course and shared signature');
check(!str_contains($html,'[NOM_'), 'No student tokens');
$shared = IntranetCancellationModal::render(true, ['specialistWithdrawal'=>true]+$fixture);
check(str_contains($shared, 'value="REVIEW" checked') && !str_contains($shared, 'value="KEEP"')
    && !str_contains($shared, 'value="REFUND_'), 'Shared receipts require owner review');
check(str_contains($shared, 'Aquest correu no confirma cap devolució.')
    && !str_contains($shared, 'per traspassar'), 'Specialist preview is neutral');
$unpaid = $fixture;
$unpaid['projection']['PAGAMENT']='0.00';
$zero = IntranetCancellationModal::render(true,$unpaid);
check(!str_contains($zero, 'name="prisma-baixa"') && str_contains($zero,'data-mail="NO_PAYMENT"'), 'No refund for unpaid enrollment');
foreach ([15=>true,16=>false] as $days=>$expected) {
    $now = new DateTimeImmutable("2026-01-01 17:00 Europe/Madrid");
    check(IntranetCancellationModal::tutorDue('1','2026-01-01',$now->modify("+$days days"))===$expected,'Tutor deadline');
    check(!IntranetCancellationModal::tutorDue('0','2026-01-01',$now),'Pending access');
}
$small=$fixture;
$small['projection']['PAGAMENT']='0.01';
$smallHtml=IntranetCancellationModal::render(true,$small);
check(!str_contains($smallHtml,'REFUND_PARTIAL') && str_contains($smallHtml,'REFUND_TOTAL')
    && str_contains($smallHtml,'value="KEEP"') && str_contains($smallHtml,'value="REVIEW"'),'One cent cannot be split');
$small['projection']['PAGAMENT']='0.02';
check(str_contains(IntranetCancellationModal::render(true,$small),'REFUND_PARTIAL'),'Two cents can be split');
$partial=$fixture;
$partial['projection']['PAGAMENT']='30.00';
$partialHtml=IntranetEnrollmentAcademicReader::renderCancellationContext(123,$partial,'','');
check(str_contains($partialHtml,'Pendent segons WEB: 60,00 €'),'WEB difference displayed without asserting debt');
check(str_contains($partialHtml,'verificar el deute exigible') && str_contains($partialHtml,'no extingeix deutes acreditats'),'Debt requires independent evidence');
check(!str_contains($partialHtml,'Autoritzar devolució') && str_contains($partialHtml,'Devolució total') && str_contains($partialHtml,'Devolució parcial'),'Draft is not economic authorization');
check(str_contains($partialHtml,'permisos de l’apartat'),'No department-based authorization claim');
check(str_contains($partialHtml,'data-refund-limit'),'Partial amount guidance');
foreach (['0.00',null,'invalid'] as $amount) {
    $f=$fixture;
    $f['projection']['PAGAMENT']=$amount;
    $zero=IntranetEnrollmentAcademicReader::renderCancellationContext(123,$f,'','');
    check(!str_contains($zero,'name="prisma-baixa"'),'No payment options');
    check(str_contains($zero,'data-mail="NO_PAYMENT"')===($amount==='0.00'),'Unknown is not zero');
}
foreach (['1','2'] as $generated) {
    $locked=IntranetEnrollmentAcademicReader::renderCancellationContext(123,$fixture+['GENERAT'=>$generated],'','');
    check(str_contains($locked,'<fieldset disabled>'),'Generated blocks actions');
}
$debtor=['INSCRIT'=>'M']+$fixture;
$future=IntranetEnrollmentAcademicReader::renderCancellationContext(123,$debtor,'','');
check(!str_contains($future,'data-prepare') && !str_contains($future,'name="prisma-baixa"'),'M requires a finished course');
$debtor['course']['DATAF']='2026-01-15';
$finished=IntranetEnrollmentAcademicReader::renderCancellationContext(123,$debtor,'','');
check(str_contains($finished,'<fieldset>') && str_contains($finished,'morositat') && !str_contains($finished,'Hola Anna,'),'M finished without tutor');
check(str_contains(IntranetEnrollmentAcademicReader::renderCancellationContext(123,['GENERAT'=>'1']+$debtor,'',''),'<fieldset disabled>'),'M certificate protected');
foreach (['X', 'C', '', 'UNKNOWN'] as $state) {
    $fixture['INSCRIT'] = $state;
    $closed = IntranetEnrollmentAcademicReader::renderCancellationContext(123, $fixture, '', '');
    check(str_contains($closed, '<fieldset disabled>'), 'Inactive or unknown enrollment has disabled draft');
}
if (($argv[1] ?? "") === "--html") { echo $html; return; }
putenv('SIF_USOC_UI_ENABLED=1');
putenv('SIF_USOC_CANCELLATION_UI_ENABLED=1');
$financed=['INSCRIT'=>'1','specialistWithdrawal'=>true,'usocFinancingPaymentId'=>'456']+$fixture;
$handoff=static fn(array $e):string=>IntranetEnrollmentAcademicReader::renderCancellationContext(123,$e,'','');
check(str_contains($handoff($financed),'/alumnes-usoc-financament.php?id_insc=123&amp;idpag=456#usoc-cancellation'),'Scoped USOC handoff');
foreach ([['GENERAT'=>'1'],['usocFinancingPaymentId'=>'0'],['usocFinancingPaymentId'=>'1&x=3']] as $patch)
    check(!str_contains($handoff($patch+$financed),'#usoc-cancellation'),'No handoff for invalid or blocked enrollment');
putenv('SIF_USOC_CANCELLATION_UI_ENABLED=0');
check(!str_contains($handoff($financed),'#usoc-cancellation'),'USOC disabled');
echo "OK: transitional cancellation draft renderer\n";

