<?php
define('FPDF_FONTPATH','../documents/fpdf/regal');
require('../documents/fpdf/fpdf.php');
header('Content-type: text/html; charset=UTF-8'); ?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
<!-- Etiqueta global de sitio (gtag.js) de Google Analytics -->
<script async src="https://www.googletagmanager.com/gtag/js?id=UA-36094009-1"></script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());

  gtag('config', 'UA-36094009-1');
</script>

<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<meta name="google" value="notranslate" />
<title>Regala un curs de PrisMa</title>
<script language="Javascript" src="./js/regal_validacions.js"></script>
<script language="Javascript" src="./js/mostrar.js"></script>

<script>
function ContarTexto(actual, cajita, max)
{
	if (actual.value.length > max)
		actual.value = actual.value.substring(0, max);
	else
		cajita.value = max - actual.value.length;
	}

</script>

<script src="https://code.jquery.com/jquery-1.10.2.js"></script>

<link rel="stylesheet" href="./css/estil_regal.css"/>
<link rel="stylesheet" href="./css/estil_previsualitzacio.css"/>
<style>
	.comprova{ display: none; }
</style>
</head>

<body>
	<div id="tot">
        <div id="cap">
        	<div style="height:157px; width:150px; margin-left:30px;"><a href="https://www.prisma.cat/" target="_blank" title="Visitar www.prisma.cat" name="Visitar www.prisma.cat" style="height:157px; width:150px; display:block"></a> </div>
        </div>
        <div id="contingut">
        	<div style="position:absolute; width: 931px; margin-top: -16px;"><div id="bescanvia"><a target="_blank" href="https://www.prisma.cat/regal/codi/" name="Bescanvia la teva targeta regal!" title="Bescanvia la teva targeta regal!" style="text-decoration: none; width: 230px; height: 33px; display: block;"></a></div></div>
                <?php

					if ($_POST['finalitzar'] == 'Finalitzar')
					{
						if ($_POST['comprova'] != "")
						{
						    // Es un SPAMbot
    						exit();
						}
						else
						{
							$connexio = mysqli_connect('localhost','suport','1324GiRoNa','gestio');

							if (mysqli_connect_errno())
							{
								echo "No es pot connectar: " . mysqli_connect_error() . "<br><br>Si continua, podeu posar-vos en contacte amb suport@prisma.cat. <br>Disculpeu les molèsties.";
							}
							mysqli_set_charset($connexio, "utf8");

$emailc = trim($_POST[emailc]);
$emailc = str_replace(" ","",$emailc);
$emailc = mb_strtolower($emailc, 'UTF-8');

$nomc2 = str_replace("'","''",$_POST['nomc']);
$adrecac2 = str_replace("'","''",$_POST['adrecac']);
$poblec2 = str_replace("'","''",$_POST['poblec']);
$curs2 = str_replace("'","''",$_POST['curs']);
$peraqui2 = str_replace("'","''",$_POST['peraqui']);
$dedicatoria2 = str_replace("'","''",$_POST['dedicatoria']);
$dequi2 = str_replace("'","''",$_POST['dequi']);
$observacions2 = str_replace("'","''",$_POST['observacions']);



							$result = mysqli_query ($connexio, "INSERT INTO regal (nomc,nifc,telc,mailc,cpc,adrecac,poblec,data,ccurs,curs,import,desti,dedicatoria,origen,codi,estil,observacions) VALUES ('".$nomc2."','".$_POST['nifc']."',".$_POST['telc'].",'".$_POST['emailc']."','".$_POST['cpc']."','".$adrecac2."','".$poblec2."',CURRENT_DATE,'".$_POST['codicurs']."','".$curs2."',".$_POST['import'].",'".$peraqui2."','".$dedicatoria2."','".$dequi2."','".$_POST['code']."',".$_POST['estil'].",'".$observacions2."')");


							$to = "botiga@prisma.cat, gestio@prisma.cat";
							$toc = $emailc;

$nom = str_replace("\'","'",$_POST['nomc']);
$adreca = str_replace("\'","'",$_POST['adrecac']);
$poble = str_replace("\'","'",$_POST['poblec']);
$curs = str_replace("\'","'",$_POST['curs']);
$per = str_replace("\'","'",$_POST['peraqui']);
$dedicatoria = str_replace("\'","'",$_POST['dedicatoria']);
$de = str_replace("\'","'",$_POST['dequi']);
$observacions = str_replace("\'","'",$_POST['observacions']);

							$subject = "Curs regal: ".$_POST['code'];
							$subjectc = "Regala un curs: comanda enviada";

							$message = "
Nom: $nom<br>
NIF: $_POST[nifc]<br>
Telèfon: $_POST[telc]<br>
Email: $_POST[emailc]<br>
CP: $_POST[cpc]<br>
Adreça: $adreca<br>
Població: $poble<br>
$curs<br>
Import: $_POST[import]<br>
Per a qui: $per<br>
Dedicatòria: $dedicatoria<br>
De qui: $de<br>
Estil: $_POST[estil]<br>
Observacions: $observacions<br>
";

$nom_destinatari_fpdf = $per;
$nom_origen_fpdf = ucwords(strtolower($de));
$nom_curs_fpdf = $curs;
$dedicatoria_fpdf = $dedicatoria;
$codi_fpdf = $_POST['code'];
$estil_fpdf = $_POST['estil'];
$codicurs = $_POST['codicurs'];

$varcurs = $curs;
$varcurs = str_replace(" 40","",$varcurs);
$varcurs = str_replace(" 60","",$varcurs);
$varcurs = str_replace(" 100","",$varcurs);

if ($varcurs == "Curs de hores")
	$varcurs = "d'un <strong>".strtolower($curs)."</strong>";
else
	$varcurs = "del curs <strong>".$curs."</strong>";

							$messagec = "

<p>Benvolgut/da ".$nom.",</p>

<p>Hem rebut correctament la teva comanda ".$varcurs.".</p>

<p>Per tal de formalitzar-la, pots realitzar el pagament de <strong>".$_POST['import']." euros</strong> escollint una de les opcions següents:</p>

<p>- TARGETA: clica a l'enllaç següent (cal que tinguis activat el codi de compra segura facilitat per la teva entitat bancària): https://www.prisma.cat/tpvv/cursos/pagament_regal.php?c=".$_POST['code'].".</p>

<p>- TRANSFERÈNCIA o INGRÉS BANCARI: indica clarament el concepte «".$_POST['code']."», en qualsevol dels comptes següents:</p>

<ul>
<li>La Caixa: ES30 2100 4279 21 2200080678</li>
<li>BBVA: ES04 0182 5117 00 0201534816</li>
</ul>

<p>Un cop hagis realitzat el pagament, en menys d’un dia laboral rebràs la teva targeta regal amb les instruccions per bescanviar-la.</p>

<p>És important que conservis el justificant bancari fins que t'arribi un correu electrònic que confirmi que hem rebut correctament el teu pagament.</p>

<p>Per a qualsevol consulta, no dubtis a posar-te en contacte amb nosaltres.</p>

<p>Salutacions ben cordials,</p>

<p>Equip PrisMa<br>
Associaci&oacute; per al Desenvolupament Infantil i Familiar PrisMa<br>
Pl. Poeta Marquina 5, 1r 1a - 17002 Girona<br>
972 21 75 65 - 678 12 36 87<br>
secretaria@prisma.cat - www.prisma.cat<br>

<div style=padding-top:3px><a title=Facebook name=Facebook href=\"http://www.facebook.com/AssociacioPrisMa\" target=_blank><img border=0 width=22 height=22 src=\"https://www.prisma.cat/imatges/facebook_firma.png\"></a>&nbsp;<a title=Twitter name=Twitter href=\"https://twitter.com/asprisma\" target=_blank><img border=0 width=22 height=22 src=\"https://www.prisma.cat/imatges/twitter_firma.png\"></a>&nbsp;<a title=YouTube name=YouTube href=\"http://www.youtube.com/AssociacioPrisMa\" target=_blank><img border=0 width=22 height=22 src=\"https://www.prisma.cat/imatges/youtube_firma.png\"></a>&nbsp;<a title=LinkedIn name=LinkedIn href=\"http://www.linkedin.com/company/prisma-serveis-psicopedag-gics\" target=_blank><img border=0 width=22 height=22 src=\"https://www.prisma.cat/imatges/linkedin_firma.png\"></a>&nbsp;<a title=\"Google+\" name=\"Google+\" href=\"https://plus.google.com/+PrisMaAssociacio\" target=_blank><img border=0 width=22 height=22 src=\"https://www.prisma.cat/imatges/google_firma.png\"></a></div>
	<p align=justify style=font-size:9px;><br />PrisMa us agrair&agrave; que si heu rebut aquest correu electr&ograve;nic sense ser la persona a qui es volia enviar, el reenvieu i suprimiu els dos missatges (i, si &eacute;s el cas, els fitxers adjunts). Qualsevol altre &uacute;s o acci&oacute; podria ser contrari a la llei. Penseu en el medi ambient abans d'imprimir aquest correu electr&ograve;nic. Gr&agrave;cies. </p>";


							$headers  = "MIME-Version: 1.0\r\n";
							$headers .= "Content-type: text/html; charset=UTF-8\r\n";
							$headers .= "From: PrisMa Gestio <gestio@prisma.cat>\nReply-To: $_POST[emailc]";

							if ((mail($to, $subject, $message, $headers)) && (mail($toc, $subjectc, $messagec, $headers)))
							{
								print "<p class=enviat><br />La teva comanda ha estat processada correctament.</p>";
								print "<p class=enviat>Consulta la <span style=text-decoration:underline><strong>safata d'entrada o el correu brossa</strong></span> per comprovar que has rebut el missatge de confirmació de <span style=color:#5a7cb8><strong>".$emailc."</strong></span> amb els passos per efectuar el pagament. </p>";
								print "<p class=enviat>Per a qualsevol incidència, pots contactar amb nosaltres a través del telèfon 972 21 75 65 o del correu electrònic gestio@prisma.cat.</p>";
								print "<p class=enviat>Gràcies per confiar en PrisMa.<br><br></p>";
							}
							else
							{
								print "<p class=enviat>Hi ha hagut algun problema. Prova-ho més tard o contacta amb secretaria@prisma.cat.</p>";
							}

							// aquí va el codi del PDF

							include('../inc/funcions_strings.php');

							if ($codicurs == 'INTEL')
								$nom_curs_fpdf = "Les Intel.ligències Múltiples i la Diversitat a l'Aula";
							$nom_destinatari_fpdf = caracters_especials($nom_destinatari_fpdf.",");
							$dedicatoria_fpdf = caracters_especials($dedicatoria_fpdf)." \n ".caracters_especials($nom_origen_fpdf);
							//$dedicatoria_fpdf = caracters_especials($dedicatoria_fpdf." \n ".$nom_origen_fpdf);
							$nom_curs_fpdf = caracters_especials($nom_curs_fpdf);
							//print "NOM CURS 1:".$nom_curs_fpdf;
							//print "<br>dedicatoria_fpdf 1:".$dedicatoria_fpdf;
							$codi_fpdf = caracters_especials($codi_fpdf);

							$nom_destinatari_fpdf =  html_entity_decode($nom_destinatari_fpdf);
							$dedicatoria_fpdf = html_entity_decode($dedicatoria_fpdf);
							$nom_curs_fpdf = html_entity_decode($nom_curs_fpdf);
							/*print "<br>NOM CURS 2:".$nom_curs_fpdf;
							print "<br>dedicatoria_fpdf 2:".$dedicatoria_fpdf;*/
							$codi_fpdf = html_entity_decode($codi_fpdf);

							$nom_destinatari_fpdf = strtoupper($nom_destinatari_fpdf);
							//$nom_curs_fpdf = caracters_especials(strtoupper($nom_curs_fpdf));
							//print "<br>NOM CURS 3:".$nom_curs_fpdf;

							//Crees la pàgina del pdf
							$pdf_versio_impresa=new FPDF('L','pt','A4');
							$pdf_versio_digital=new FPDF('L','pt','A4');
							//Afegeixes les fonts amb les quals treballaràs
							$pdf_versio_impresa->AddFont('AlexBrush-Regular','','AlexBrush-Regular.php');
							$pdf_versio_digital->AddFont('AlexBrush-Regular','','AlexBrush-Regular.php');
							$pdf_versio_impresa->AddFont('Gobold_CUTS','','Gobold_CUTS.php');
							$pdf_versio_digital->AddFont('Gobold_CUTS','','Gobold_CUTS.php');
							$pdf_versio_impresa->AddFont('Gobold_Bold','','Gobold_Bold.php');
							$pdf_versio_digital->AddFont('Gobold_Bold','','Gobold_Bold.php');
							$pdf_versio_impresa->AddPage();
							$pdf_versio_digital->AddPage();

							//Segons l'estil, s'utilitzarà una imatge o una altre
							if ($estil_fpdf == 1)
							{
								$pdf_versio_impresa->Image('./img/valregalfisic1.png' ,130 ,40, $fpdf->h, 510,'PNG');
								$pdf_versio_digital->Image('./img/valregaldigital1.png' ,130 ,40, $fpdf->h, 510,'PNG');
							}
							else if ($estil_fpdf == 2)
							{
								$pdf_versio_impresa->Image('./img/valregalfisic2.png' ,130 ,40, $fpdf->h, 510,'PNG');
								$pdf_versio_digital->Image('./img/valregaldigital2.png' ,130 ,40, $fpdf->h, 510,'PNG');
							}
							else if ($estil_fpdf == 3)
							{
								$pdf_versio_impresa->Image('./img/valregalfisic3.png' ,130 ,40, $fpdf->h, 510,'PNG');
								$pdf_versio_digital->Image('./img/valregaldigital3.png' ,130 ,40, $fpdf->h, 510,'PNG');
							}

							/************************ DEDICATORIA ************************/
							$pdf_versio_impresa->SetFont('AlexBrush-Regular','',18);

							if ($estil_fpdf == 1)
							{
								$pdf_versio_impresa->SetTextColor(90,102,159);
								$pdf_versio_digital->SetTextColor(90,102,159);
							}
							/*else if ($estil_fpdf == 2)
							{
								$pdf_versio_impresa->SetTextColor(90,102,159);
								$pdf_versio_digital->SetTextColor(90,102,159);
							}*/
							else if ($estil_fpdf == 2) // versió Nadal
							{
								$pdf_versio_impresa->SetTextColor(119,27,33);
								//$pdf_versio_digital->SetTextColor(119,168,177);
								$pdf_versio_digital->SetTextColor(69,121,130);
							}
							else if ($estil_fpdf == 3)
							{
								$pdf_versio_impresa->SetTextColor(90,102,159);
								$pdf_versio_digital->SetTextColor(90,102,159);
							}

							//$pdf_versio_impresa->SetTextColor(90,102,159);
							$pdf_versio_impresa->SetXY(160, 420);
							$pdf_versio_impresa->MultiCell(245, 20, $dedicatoria_fpdf, 0 , 'C');

							//------------------------------------------------------------

							$pdf_versio_digital->SetFont('AlexBrush-Regular','',18);
							//$pdf_versio_digital->SetTextColor(90,102,159);
							$pdf_versio_digital->SetXY(160, 165);
							$pdf_versio_digital->MultiCell(245, 20, $dedicatoria_fpdf, 0 , 'C');

							/************************ CURS ************************/
							$num_char_nom_curs = strlen($nom_curs_fpdf) + 6;

							if ($num_char_nom_curs <= 25) {
								$pdf_versio_digital->SetXY(440, 250);
								$pdf_versio_digital->SetFont('Gobold_CUTS','',23);

								$pdf_versio_impresa->SetXY(460, 494);
								$pdf_versio_impresa->SetFont('Gobold_CUTS','',25);
							}
							else if (($num_char_nom_curs > 25) && ($num_char_nom_curs <= 35)) {
								$pdf_versio_digital->SetXY(440, 240);
								$pdf_versio_digital->SetFont('Gobold_CUTS','',17);

								$pdf_versio_impresa->SetXY(460, 494);
								$pdf_versio_impresa->SetFont('Gobold_CUTS','',20);
							}
							else if (($num_char_nom_curs > 35) && ($num_char_nom_curs <= 70)) {
								$pdf_versio_digital->SetXY(440, 240);
								$pdf_versio_digital->SetFont('Gobold_CUTS','',15);

								$pdf_versio_impresa->SetXY(460, 494);
								$pdf_versio_impresa->SetFont('Gobold_CUTS','',18);
							}
							else {
								$pdf_versio_digital->SetXY(440, 240);
								$pdf_versio_digital->SetFont('Gobold_CUTS','',10);

								$pdf_versio_impresa->SetXY(460, 494);
								$pdf_versio_impresa->SetFont('Gobold_CUTS','',11);
							}

							//------------------------------------------------------------


							if ($estil_fpdf == 1)
							{
								$pdf_versio_impresa->SetTextColor(255,255,255);
							}
							/*if ($estil_fpdf == 2) {
								$pdf_versio_impresa->SetTextColor(255,255,255);
							}*/
							if ($estil_fpdf == 2) // versió Nadal
							{
								//$pdf_versio_impresa->SetTextColor(119,168,177);
								$pdf_versio_impresa->SetTextColor(255,255,255);
							}
							if ($estil_fpdf == 3)
							{
								$pdf_versio_impresa->SetTextColor(255,255,255);
							}

							//$pdf_versio_impresa->SetTextColor(255,255,255);
							$pdf_versio_impresa->MultiCell(245, 20, $nom_curs_fpdf, 0 , 'C');

							//------------------------------------------------------------

							if ($estil_fpdf == 1)
							{
								$pdf_versio_digital->SetTextColor(146,58,91);
							}
							/*if ($estil_fpdf == 2) {
								$pdf_versio_digital->SetTextColor(146,58,91);
							}*/
							if ($estil_fpdf == 2) // versió Nadal
							{
								//$pdf_versio_digital->SetTextColor(119,168,177);
								$pdf_versio_digital->SetTextColor(69,121,130);
							}
							if ($estil_fpdf == 3)
							{
								$pdf_versio_digital->SetTextColor(108,147,89);
							}
							$pdf_versio_digital->MultiCell(230, 20, $nom_curs_fpdf, 0 , 'C');

							/************************ NOM ************************/
							$num_char_nom_destinatari = strlen($nom_destinatari_fpdf);

							if ($num_char_nom_destinatari <= 24) {
								$pdf_versio_impresa->SetFont('Gobold_CUTS','',20);
							}
							else if (($num_char_nom_destinatari > 24) && ($num_char_nom_destinatari <= 31)) {
								$pdf_versio_impresa->SetFont('Gobold_CUTS','',17);
							}
							else {
								$pdf_versio_impresa->SetFont('Gobold_CUTS','',13);
							}

							if ($estil_fpdf == 1)
							{
								$pdf_versio_impresa->SetTextColor(148,133,167);
							}
							/*if ($estil_fpdf == 2)
							{
								$pdf_versio_impresa->SetTextColor(148,133,167);
							}*/
							if ($estil_fpdf == 2) // versió Nadal
							{
								$pdf_versio_impresa->SetTextColor(191,223,229);
							}
							if ($estil_fpdf == 3)
							{
								$pdf_versio_impresa->SetTextColor(148,133,167);
							}

							//$pdf_versio_impresa->SetTextColor(148,133,167);
							$pdf_versio_impresa->SetXY(150, 320);
							$pdf_versio_impresa->MultiCell(245, 30, $nom_destinatari_fpdf, 0 , 'C');

							//------------------------------------------------------------

							$pdf_versio_digital->SetFont('Gobold_CUTS','',28);
							if ($estil_fpdf == 1)
							{
								$pdf_versio_digital->SetTextColor(148,133,167);
							}
							/*if ($estil_fpdf == 2)
							{
								$pdf_versio_digital->SetTextColor(148,133,167);
							}*/
							if ($estil_fpdf == 2) // versió Nadal
							{
								$pdf_versio_digital->SetTextColor(172,50,58);
							}
							if ($estil_fpdf == 3)
							{
								$pdf_versio_digital->SetTextColor(148,133,167);
							}

							//$pdf_versio_digital->SetTextColor(148,133,167);
							$pdf_versio_digital->SetXY(160, 60);
							$pdf_versio_digital->MultiCell(510, 30, $nom_destinatari_fpdf, 0 , 'C');

							/************************ CODI ************************/
							$pdf_versio_impresa->SetFont('Gobold_Bold','',16);
							if ($estil_fpdf == 1)
							{
								$pdf_versio_impresa->SetTextColor(146,58,91);
							}
							/*if ($estil_fpdf == 2)
							{
								$pdf_versio_impresa->SetTextColor(146,58,91);
							}*/
							if ($estil_fpdf == 2) // versió Nadal
							{
								$pdf_versio_impresa->SetTextColor(91,141,150);
							}
							if ($estil_fpdf == 3)
							{
								$pdf_versio_impresa->SetTextColor(108,147,89);
							}
							$pdf_versio_impresa->SetXY(536, 400);
							$pdf_versio_impresa->MultiCell(100, 25, $codi_fpdf, 0 , 'C');
							$pdf_versio_impresa->Output($codi_fpdf."_targeta_regal_versio_impresa.pdf",'F');

							//------------------------------------------------------------

							$pdf_versio_digital->SetFont('Gobold_Bold','',12);
							if ($estil_fpdf == 1)
							{
								$pdf_versio_digital->SetTextColor(255,255,255);
							}
							/*if ($estil_fpdf == 2)
							{
								$pdf_versio_digital->SetTextColor(255,255,255);
							}*/
							if ($estil_fpdf == 2) // versió Nadal
							{
								$pdf_versio_digital->SetTextColor(69,121,130);
							}
							if ($estil_fpdf == 3)
							{
								$pdf_versio_digital->SetTextColor(255,255,255);
							}

							//$pdf_versio_digital->SetTextColor(255,255,255);
							$pdf_versio_digital->SetXY(500, 190);
							$pdf_versio_digital->MultiCell(90, 25, $codi_fpdf, 0 , 'C');
							$pdf_versio_digital->Output($codi_fpdf."_targeta_regal_versio_digital.pdf",'F');

							// fi codi PDF

						}
					}
					else
					{
					?>
                    <p class="titol"><strong>Voleu fer un regal original?</strong></p>
                    <p style="line-height:1.5">Us oferim la possibilitat de regalar una “experiència formativa” i sorprendre els vostres amics, familiars o companys: podeu adquirir una <strong>targeta regal personalitzada</strong> d’un dels nostres cursos perquè el gaudeixin quan ho desitgin.</p>
                    <p>Us proposem diferents tipus de targeta regal d’acord amb la nostra oferta de cursos:</p>

                    <ul style="line-height:1.5">
                    	<li>Targeta regal de 60 € per a un curs de 30 hores.</li>
                        <li>Targeta regal de 80 € per a un curs de 40 hores.</li>
                        <li>Targeta regal de 120 € per a un curs de 60 hores.</li>
                        <li>Targeta regal de 180 € per a un curs de 100 hores.</li>
                   	</ul>

					<p class="titol"><strong>Com funciona?</strong></p>

                    <p>És molt senzill, només cal que seguiu els passos següents:</p>

                    <ol style="line-height:1.5">
                    	<li style="padding-bottom:5px;">Trieu el nombre d'hores corresponent al curs que vulgueu regalar.</li>
                    	<li style="padding-bottom:5px;">Seleccioneu un curs del llistat que us apareixerà. Si preferiu que el triï la persona a qui feu el regal, cliqueu a l’opció «Qualsevol curs de X hores». (Podeu accedir a la informació detallada de cada curs clicant-hi a sobre.)</li>
                        <!--<li style="padding-bottom:5px;">Escolliu quina temàtica us interessa que tingui la targeta regal.</li>-->
                        <li style="padding-bottom:5px;">Escriviu el nom de la persona a qui va dirigida la targeta regal i, si voleu, escriviu també el text que desitgeu dedicar-li i el vostre nom (també podeu marcar la casella «Vull escriure la dedicatòria a mà» perquè sigui més personalitzat).</li>
                        <li style="padding-bottom:5px;">Empleneu el formulari amb les vostres dades personals i envieu-nos la comanda.</li>
                        <li style="padding-bottom:5px;">Rebreu un correu electrònic amb les dades de pagament; un cop l’hàgiu formalitzat, en menys d’un dia laboral rebreu la vostra targeta regal amb les instruccions per bescanviar-la!</li>
                    </ol>

                    <p><strong>Condicions de la targeta regal</strong> (<a id="mi" onclick="mostra();" style="cursor:pointer">mostrar</a>).</p>

                    <ul id="info" style="display:none">
                        <li>L’import de la targeta regal pot ser utilitzat en qualsevol dels nostres cursos. Si la persona que rep la targeta regal desitja realitzar un curs d’un preu superior, pot pagar la diferència. En cas que desitgi un curs d’un preu inferior, pot utilitzar el restant per a un altre curs.</li>
                        <li>La targeta regal té una caducitat de 12 mesos des de la data de compra.</li>
                        <li>PrisMa es reserva el dret d’anul·lar un curs en el cas que no hi hagi un mínim de participants inscrits. En aquest cas, la targeta regal tindrà validesa per a una altra edició o un altre curs. </li>
                    </ul>
                    <form  name="fregal" action="<?php echo $PHP_SELF ?>" method="post" onsubmit="return comprovar_comprador();">
                    <a name="escollir"></a>

                        <div id="escollir">
                            <p class="titol"><strong>Escolliu l’opció que us interessi:</strong></p>
                        </div>

    				<div id="hores">
                        <table class="elements_taula">
                        	<tr><td>
                        <input type="radio" name="hores" onclick="javascript:mostrar('30_hores'); location.href='#30_hores'; document.getElementById('numhores').value=this.value; document.getElementById('import').value='60'; shownegreta(0);" value="30" style="margin-left:30px" /> <span id="h0">30 hores (60 €)</span>
                        	</td></tr>
                            <tr><td>
                        		<input type="radio" name="hores" onclick="javascript:mostrar('40_hores'); location.href='#40_hores'; document.getElementById('numhores').value=this.value; document.getElementById('import').value='80'; shownegreta(1);" value="40" style="margin-left:30px" /> <span id="h1">40 hores (80 €)</span>
                            </td></tr>
                            <tr><td>
                        <input type="radio" name="hores" onclick="javascript:mostrar('60_hores'); location.href='#60_hores'; document.getElementById('numhores').value=this.value; document.getElementById('import').value='120'; shownegreta(2);" value="60" style="margin-left:30px" /> <span id="h2">60 hores (120 €)</span>
                        	</td></tr>
                            <tr><td>
                         <input type="radio" name="hores" onclick="javascript:mostrar('100_hores'); location.href='#100_hores'; document.getElementById('numhores').value=this.value; document.getElementById('import').value='180'; shownegreta(3);" value="100" style="margin-left:30px" /> <span id="h3">100 hores (180 €)</span>
                         </td></tr>
                         </table>
                     </div>
                        <!-- Codi curs 30 hores -->
                        <div id="30_hores" class = "seccio" style="display:none">
                            <div>
                                <?php
                                    $contador = 0;
                                    $connexio = mysqli_connect('localhost','suport','1324GiRoNa','gestio');

                                    if (mysqli_connect_errno())
                                    {
                                        echo "No es pot connectar: " . mysqli_connect_error() . "<br><br>Si continua, podeu posar-vos en contacte amb suport@prisma.cat. <br>Disculpeu les molèsties.";
                                    }
                                    mysqli_set_charset($connexio, "utf8");
                                    //Consulta 30 hores
                                    $result_30_hores = mysqli_query ($connexio, "SELECT DISTINCT `NOM CURS` AS titol, CURS, PREU FROM cursos WHERE HORES=30 AND `DNI_TUTOR` <> '0' AND `DATA INICI` >= CURRENT_DATE() AND (`Data Resol` <> '' AND `Data Resol` IS NOT NULL) GROUP BY CURS ORDER BY titol");

                                    if(mysqli_num_rows($result_30_hores)>0) {
                                        //echo '<table class=elements_taula><tbody><tr>';
										?>
										<table class="elements_taula"><tbody><tr><td style="padding-left:10px"><input type="radio" name="seleccio" onclick="showSeleccio(this.value, <?php echo $contador ?>); mostra_form(); location.href='#formulari'; document.getElementById('curs').value=this.value; traspassar_codi('30H');" value="Curs de 30 hores"> <a class="link_infos" href="https://www.prisma.cat/informacio/" target="_blank" title="+ info"><span id="estiltitol<?php echo $contador ?>">Qualsevol curs de 30 hores</span></a></td></tr>
                                        <?php
                                        $contador++;

                                        //per cada curs de 30 hores, mostrem el curs
                                        while ($row = mysqli_fetch_array($result_30_hores))
                                        {
                                            $curs = strtolower($row['CURS']); //transformo el codi del curs en minuscules
                                            $nom_curs = $row['titol'];
                                            $preu30 = $row['PREU'];

                                            ?><td style="padding-left:10px"><input type="radio" name="seleccio" onclick="showSeleccio(this.value, <?php echo $contador ?>); mostra_form(); location.href='#formulari'; document.getElementById('curs').value=this.value; traspassar_codi('<?php echo $row['CURS'] ?>');" value="<?php echo $nom_curs ?>"> <a class="link_infos" href="https://www.prisma.cat/informacio/<?php echo $curs ?>.php" target="_blank" title="+ info"><span id="estiltitol<?php echo $contador ?>"><?php echo $nom_curs ?></span></a></td></tr>
                                            <?php

                                            $contador++;
                                        }
                                        $contador30=$contador;
                                        echo '<tbody></table>';
                                    }
                                ?>
                            </div>
                        </div>
                        <!-- Codi curs 40 hores -->
                        <div id="40_hores" class = "seccio" style="display:none">
                            <div>
                                <?php
                                    $connexio = mysqli_connect('localhost','suport','1324GiRoNa','gestio');

                                    if (mysqli_connect_errno())
                                    {
                                        echo "No es pot connectar: " . mysqli_connect_error() . "<br><br>Si continua, podeu posar-vos en contacte amb suport@prisma.cat. <br>Disculpeu les molèsties.";
                                    }
                                    mysqli_set_charset($connexio, "utf8");
									//Consulta 40 hores
                                    $result_40_hores = mysqli_query ($connexio, "SELECT DISTINCT `NOM CURS` AS titol, CURS, PREU FROM cursos WHERE HORES=40 AND (`DNI_TUTOR` <> '0') AND `DATA INICI` >= CURRENT_DATE() AND (`Data Resol` <> '' AND `Data Resol` IS NOT NULL) GROUP BY CURS ORDER BY titol");

                                    if(mysqli_num_rows($result_40_hores)>0)
                                    {
                                        ?>
                                        <table class="elements_taula"><tbody><tr><td style="padding-left:10px"><input type="radio" name="seleccio" onclick="showSeleccio(this.value, <?php echo $contador ?>); mostra_form(); location.href='#formulari'; document.getElementById('curs').value=this.value; traspassar_codi('40H');" value="Curs de 40 hores"> <a class="link_infos" href="https://www.prisma.cat/informacio/" target="_blank" title="+ info"><span id="estiltitol<?php echo $contador ?>">Qualsevol curs de 40 hores</span></a></td></tr>
                                        <?php
                                        $contador++;

                                        while ($row = mysqli_fetch_array($result_40_hores))
                                        {
                                            $curs = strtolower($row['CURS']);
                                            $nom_curs = $row['titol'];
                                            $preu40 = $row['PREU'];

                                            ?></tr><td style="padding-left:10px"><input type="radio" name="seleccio" onclick="showSeleccio(this.value, <?php echo $contador ?>); mostra_form(); location.href='#formulari'; document.getElementById('curs').value=this.value; traspassar_codi('<?php echo $row['CURS'] ?>');" value="<?php echo $nom_curs ?>"> <a class="link_infos" href="https://www.prisma.cat/informacio/<?php echo $curs ?>.php" target="_blank" title="+ info"><span id="estiltitol<?php echo $contador ?>"><?php echo $nom_curs ?></span></a></td></tr>
                                            <?php

                                            $contador++;
                                        }
                                        echo '<tbody></table>';
                                        $contador40=$contador;
                                    }

                                ?>
                            </div>
                        </div>
                        <!-- Codi curs 60 hores -->
                        <div id="60_hores" class = "seccio" style="display:none">
                            <div>
                                <?php
                                    $connexio = mysqli_connect('localhost','suport','1324GiRoNa','gestio');

                                    if (mysqli_connect_errno())
                                    {
                                        echo "No es pot connectar: " . mysqli_connect_error() . "<br><br>Si continua, podeu posar-vos en contacte amb suport@prisma.cat. <br>Disculpeu les molèsties.";
                                    }
                                    mysqli_set_charset($connexio, "utf8");
									//Consulta 60 hores
                                    $result_60_hores = mysqli_query ($connexio, "SELECT DISTINCT `NOM CURS` AS titol, CURS, PREU FROM cursos WHERE HORES=60 AND `DNI_TUTOR` <> '0' AND `DATA INICI` >= CURRENT_DATE() AND (`Data Resol` <> '' AND `Data Resol` IS NOT NULL) GROUP BY CURS ORDER BY titol");

                                    if(mysqli_num_rows($result_60_hores)>0)
                                    {
                                        ?>
                                        <table class="elements_taula"><tbody><tr><td style="padding-left:10px"><input type="radio" name="seleccio" onclick="showSeleccio(this.value, <?php echo $contador ?>); mostra_form(); location.href='#formulari'; document.getElementById('curs').value=this.value; traspassar_codi('60H');" value="Curs de 60 hores"> <a class="link_infos" href="https://www.prisma.cat/informacio/" target="_blank" title="+ info"><span id="estiltitol<?php echo $contador ?>">Qualsevol curs de 60 hores</span></a></td></tr>
                                        <?php
                                        $contador++;

                                        while ($row = mysqli_fetch_array($result_60_hores))
                                        {
                                            $curs = strtolower($row['CURS']);
                                            $nom_curs = $row['titol'];
                                            $preu60 = $row['PREU'];

                                            ?></tr><td style="padding-left:10px"><input type="radio" name="seleccio" onclick="showSeleccio(this.value, <?php echo $contador ?>); mostra_form(); location.href='#formulari'; document.getElementById('curs').value=this.value; traspassar_codi('<?php echo $row['CURS'] ?>');" value="<?php echo $nom_curs ?>"> <a class="link_infos" href="https://www.prisma.cat/informacio/<?php echo $curs ?>.php" target="_blank" title="+ info"><span id="estiltitol<?php echo $contador ?>"><?php echo $nom_curs ?></span></a></td></tr>
                                            <?php

                                            $contador++;
                                        }
                                        echo '<tbody></table>';
                                        $contador60=$contador;
                                    }

                                ?>
                            </div>
                        </div>
                        <!-- Codi curs 100 hores -->
                        <div id="100_hores" class = "seccio"  style="display:none">
                            <div>
                                <?php

                                    $connexio = mysqli_connect('localhost','suport','1324GiRoNa','gestio');

                                    if (mysqli_connect_errno())
                                    {
                                        echo "No es pot connectar: " . mysqli_connect_error() . "<br><br>Si continua, podeu posar-vos en contacte amb suport@prisma.cat. <br>Disculpeu les molèsties.";
                                    }
                                    mysqli_set_charset($connexio, "utf8");
									//Consulta 100 hores
                                    $result_100_hores = mysqli_query ($connexio, "SELECT DISTINCT `NOM CURS` AS titol, CURS, PREU FROM cursos WHERE HORES=100 AND `DNI_TUTOR` <> '0' AND `DATA INICI` >= CURRENT_DATE() AND (`Data Resol` <> '' AND `Data Resol` IS NOT NULL) GROUP BY CURS ORDER BY titol");

                                    if(mysqli_num_rows($result_100_hores)>0)
                                    {
                                        ?>
                                        <table class="elements_taula"><tbody><tr><td style="padding-left:10px"><input type="radio" name="seleccio" onclick="showSeleccio(this.value, <?php echo $contador ?>); mostra_form(); location.href='#formulari'; document.getElementById('curs').value=this.value; traspassar_codi('100H');" value="Curs de 100 hores"> <a class="link_infos" href="https://www.prisma.cat/informacio/" target="_blank" title="+ info"><span id="estiltitol<?php echo $contador ?>">Qualsevol curs de 100 hores</span></a></td></tr>
                                        <?php
                                        $contador++;

                                        while ($row = mysqli_fetch_array($result_100_hores))
                                        {
                                            $curs = strtolower($row['CURS']);
                                            $nom_curs = $row['titol'];
                                            $preu100 = $row['PREU'];

                                            ?></tr><td style="padding-left:10px"><input type="radio" name="seleccio" onclick="showSeleccio(this.value, <?php echo $contador ?>); mostra_form(); location.href='#formulari'; document.getElementById('curs').value=this.value; traspassar_codi('<?php echo $row['CURS'] ?>');" value="<?php echo $nom_curs ?>"> <a class="link_infos" href="https://www.prisma.cat/informacio/<?php echo $curs ?>.php" target="_blank" title="+ info"><span id="estiltitol<?php echo $contador ?>"><?php echo $nom_curs ?></span></a></td></tr>
                                            <?php

                                            $contador++;
                                        }
                                        echo '<tbody></table>';
                                        $contador100=$contador;
                                    }

                                ?>
                            </div>
                        </div>

                    <a name="formulari"></a>
                    <div style="clear:both"></div>
                    <div id="fregal" style="display:none; margin-top: 30px;">
						<span class="textpetit">Per a qui</span><br />
                        <input type="text" name="peraqui" id="peraqui" maxlength="50" class="llarg">
                        <span class="textpetit">De part de qui (opcional)</span><br />
                        <input type="text" name="dequi" id="dequi" maxlength="40" class="llarg">
                        <span class="textpetit">Dedicatòria</span> <input readonly type="text" name="cajita" size="2" maxlength="3" value="150" class="textpetit" style="text-align:center">
						<textarea id="dedicatoria" name="dedicatoria"  class="llarg" rows=2 wrap=physical onKeyDown="ContarTexto(this.form.dedicatoria,this.form.cajita,150);" onKeyUp="ContarTexto(this.form.dedicatoria,this. form.cajita,150);"></textarea>
                        <input type="checkbox" id="ma" name="ma" value="ma" class="textpetit" onclick="ama();" /> <span class="textpetit">Vull escriure la dedicatòria a mà.</span>

                        <div class="boto"><input type="button" name="previsualitzar" value="Previsualització" onclick="if (comprovar(<?php echo $contador30; ?>,<?php echo $contador40; ?>,<?php echo $contador60; ?>,<?php echo $contador100; ?>)){ mostrarestil(); location.href='#previsualitzar'; mostra_previ_v1(); document.getElementById('estil').value=1; document.getElementById('versio1').checked = true; } "/></div>
                        
                        <!-- NADAL
                        <div class="boto"><input type="button" name="previsualitzar" value="Previsualització" onclick="if (comprovar(<?php echo $contador30; ?>,<?php echo $contador40; ?>,<?php echo $contador60; ?>,<?php echo $contador100; ?>)){ mostrarestil(); location.href='#previsualitzar'; mostra_previ_v2(); document.getElementById('estil').value=2; document.getElementById('versio2').checked = true; } "/></div>-->

                    </div>

                    <a name="previsualitzar"></a>
                    <div id="previ" style="display:none">
                    	<p class="titol"><strong>Previsualització</strong></p>
                        <p>Escolliu un estil:</p>

                        <div style="text-align:center"><input type="radio" id="versio1" name="versio" onclick="mostra_previ_v1(); document.getElementById('estil').value=this.value;" value="1" checked="checked" /> estil 1
                        <input type="radio" id="versio2" name="versio" onclick="mostra_previ_v2(); document.getElementById('estil').value=this.value;" value="2" style="margin-left:30px" /> estil 2
                        <input type="radio" id="versio3" name="versio" onclick="mostra_previ_v3(); document.getElementById('estil').value=this.value;" value="3" style="margin-left:30px" /> estil 3
                        </div>
                        <p></p>
                        <div id="divvale" class="vale">
                        	<div id="divnom" class="versio1_nom"></div>
                            <div id="divdedicatoria" class="versio1_dedicatoria"><span id="divdedicatoria2"></span></div>
                            <div id="divcodi" class="versio1_codi"></div>
                            <div id="divcurs" class="versio1_curs"><span id="divcurs2"></span></div>
                        </div>
                    	<div class="boto"><br /><input type="button" name="modificar" value="Modificar" onclick="editar();"/> <input type="button" name="continuar" value="Continuar" onclick="dades(); location.href='#dadescomprador'"/></div>
                    </div>

                    <a name="dadescomprador"></a>
                    <div id="comprador" style="display:none">
                    	<p class="titol"><strong>Dades del comprador</strong></p>

                   		<input type="text" name="nomc" id="nomc" maxlength="100" placeholder="Nom i cognoms" class="llarg setcinc">
                        <input type="text" name="nifc" id="nif" maxlength="9" placeholder="NIF/NIE" class="llarg dosu" onblur="return lletra();" onchange="return lletra();">
                        <input type="text" name="telc" id="telc" maxlength="9" placeholder="Telèfon" class="llarg mig">
                        <input type="text" name="emailc" id="emailc" maxlength="150" placeholder="Correu electrònic" class="llarg mig">
                        <input type="text" name="adrecac" id="adrecac" maxlength="150" placeholder="Adreça postal" class="llarg mig">
                        <input type="text" name="cpc" id="cpc" maxlength="5" placeholder="CP" class="llarg c">
                        <input type="text" name="poblec" id="poblec" maxlength="100" placeholder="Població" class="llarg p">
                        <textarea id="observacions" name="observacions" class="llarg" rows=2 placeholder="Observacions"></textarea>

                    	<div class="boto"><br /><input type="button" name="modificar2" value="Modificar" onclick="editar(); location.href='#escollir'"/> <input type="submit" name="finalitzar" value="Finalitzar" /></div>
                    </div>

                    <input type="hidden" id="codicurs" name="codicurs" value="" />
                    <input type="hidden" id="curs" name="curs" value="" />
                    <input type="hidden" id="numhores" name="numhores" value="" />
                    <input type="hidden" id="import" name="import" value="" />
                    <input type="hidden" id="estil" name="estil" value="1" />
                    <input type="hidden" id="code" name="code" value="<?php echo strtoupper(base_convert(uniqid(), 16, 36)); ?>" />

                    <label for="verif" class="comprova">Si veus això, no omplis el camp!</label>
                   	<input name="comprova" class="comprova" />

                    <?php // marquem el curs si ve de la info

                    if((!empty($_POST['hores_info'])) && (!empty($_POST['codi_info'])))
					{ 
					?>
						<script language="javascript">

							// apliquem les funcions d'escollir hores

							h = <?php echo $_POST['hores_info']; ?>;

							if (h == 30)
								document.fregal.hores[0].checked = true;
							else if (h == 40)
								document.fregal.hores[1].checked = true;
							else if (h == 60)
								document.fregal.hores[2].checked = true;
							else if (h == 100)
								document.fregal.hores[3].checked = true;

							javascript:mostrar('<?php echo $_POST['hores_info']; ?>_hores');
							//location.href='#<?php echo $_POST['hores_info']; ?>_hores';
				
							document.getElementById('numhores').value = <?php echo $_POST['hores_info']; ?>;
							document.getElementById('import').value = <?php echo $_POST['preu_info']; ?>;

							// apliquem les funcions d'escollir curs

							fi = <?php echo $contador ?>;

							mostra_form();
							//location.href = '#formulari';
							
							titol_curs = "<?php echo $_POST['titol_info']; ?>";
							document.getElementById('curs').value = titol_curs;
							
							traspassar_codi('<?php echo $_POST['codi_info'] ?>');

							trobar_curs();

							function trobar_curs()
							{ 

								for(n=0;n<fi;n++)
								{ 
									if (document.getElementsByName('seleccio')[n].value == titol_curs)
									{
										document.getElementsByName('seleccio')[n].checked = true;
										showSeleccio(titol_curs, n);
										break;
									}
								}
							}

						</script>
                    <?php
                    }
                    ?>

                    </form>
				<?
                    }

                ?>

	    </div>
        <div style="clear:both; height:30px;"></div>
    </div>
</body>
</html>
