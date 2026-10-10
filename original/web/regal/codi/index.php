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

<script language="javascript">
  	function mostrar_canvi_cursos_hores()
	{
		document.getElementById("canvi_cursos_hores").display='';
	}
</script>

<script src="https://code.jquery.com/jquery-1.10.2.js"></script>
<script language="Javascript" src="../js/bescanvi.js"></script>
<script language="Javascript" src="../js/ajax.js"></script>

<link rel="stylesheet" href="../css/estil_regal.css"/>
<link rel="stylesheet" href="../css/estil_formulari.css"/>

</head>

<body>
	<div id="tot">
        <div id="capbescanvi">
        	<div style="height:157px; width:150px; margin-left:30px;"><a href="https://www.prisma.cat/" target="_blank" title="Visitar www.prisma.cat" name="Visitar www.prisma.cat" style="height:157px; width:150px; display:block"></a> </div>
        </div>
        <div id="contingutbescanvi">

            <?php
			if ($_POST['bescanviar']=="Bescanvia'l") // hem apretat el botó BESCANVIAR
			{
				$connexio = mysqli_connect('localhost','suport','1324GiRoNa','gestio');

				mysqli_set_charset ($connexio, "utf8");

				if (mysqli_connect_errno())
				{
					echo "No es pot connectar: " . mysqli_connect_error() . "<br><br>Si continua, pots posar-te en contacte amb suport@prisma.cat. <br>Disculpa les molèsties.";
				}
				else // cerquem el curs comprovant que el codi hagi estat pagat
				{
					$result = mysqli_query ($connexio, "SELECT ccurs AS codi_curs, curs AS nom_curs, import, codi, facrel, facrel, usat FROM regal WHERE codi='".$_POST['codi_regal']."'");

					if(mysqli_num_rows($result)>0)
					{
						$row = mysqli_fetch_array($result,MYSQLI_ASSOC);

						if (($row['facrel'] != 0) && ($row['usat'] != 0)) // comprovem que el codi no s'hagi utilitzat
						{
							echo "<p><br>El codi <strong>".strtoupper($_POST[codi_regal])."</strong> ja ha estat utilitzat.</p>";
							echo "<p><br />Per a qualsevol incidència pots trucar al telèfon 972 21 75 65 o enviar-nos un correu electrònic a gestio@prisma.cat.</p>";
						}
						else if ($row['facrel'] == 0) // comprovem que el regal s'hagi pagat
						{
							echo "<p><br>El codi <strong>".strtoupper($_POST[codi_regal])."</strong> està reservat perquè està pendent de finalitzar la comanda.</p>";
							echo "<p><br />Per a qualsevol incidència pots trucar al telèfon 972 21 75 65 o enviar-nos un correu electrònic a gestio@prisma.cat.</p>";
						}
						else // el codi no ha estat utilitzat, llavors mostrem el curs
						{
							$nom_curs = $row['nom_curs'];
							$codi_curs = $row['codi_curs'];
							$preu_pagat = $row['import'];

							// a partir del preu sabem el nombre d'hores del curs
							/*if ($preu_pagat==60)
								$hores = 30;
							else if ($preu_pagat==80)
								$hores = 40;
							else if ($preu_pagat==120)
								$hores = 60;
							else if ($preu_pagat==180)
								$hores = 100;*/

							if ($preu_pagat==60 || $preu_pagat==54)
								$hores = 30;
							else if ($preu_pagat==80 || $preu_pagat==72)
								$hores = 40;
							else if ($preu_pagat==120 || $preu_pagat==108)
								$hores = 60;
							else if ($preu_pagat==180 || $preu_pagat==162)
								$hores = 100;


							if ($codi_curs != "30H" && $codi_curs != "40H" && $codi_curs != "60H" && $codi_curs != "100H")  // tinc un curs concret
							{
								if ($hores <> 30) // als cursos de 30h no posem l'opció qualsevol curs per triar
								{
									?>
                                        <div align="right"><input type="button" id="canvi_curs" name="canvi_curs" value="CANVIA EL CURS" onclick="amagar_regal(); showCursos0(<?php echo $hores ?>, '<?php echo $codi_curs ?>')" /><input type="button" id="curs_regalat" name="curs_regalat" value="CURS REGALAT" onclick="mostrar_regal(); showDates(<?php echo $hores ?>, '<?php echo $codi_curs ?>'); passar_ccurs('<?php echo $codi_curs; ?>')" style="display:none" /></div>

                                 	<?php
								}

								// cerquem si hi ha dates disponibles

								if ($hores==100) // per als cursos de 100h donem 2 setmanes més
									$result_curs = mysqli_query ($connexio, "SELECT DISTINCT MES, DATEDIFF(CURRENT_DATE,`DATA INICI`), Data_llarga_inici AS datai, Data_llarga_Fin AS dataf FROM cursos WHERE CURS='".$codi_curs."' AND DATEDIFF(CURRENT_DATE,`DATA INICI`) <= 14 ORDER BY ANY, MES LIMIT 4");
								else // per a la resta donem 1 setmana més
									$result_curs = mysqli_query ($connexio, "SELECT DISTINCT MES, DATEDIFF(CURRENT_DATE,`DATA INICI`), Data_llarga_inici AS datai, Data_llarga_Fin AS dataf FROM cursos WHERE CURS='".$codi_curs."' AND DATEDIFF(CURRENT_DATE,`DATA INICI`) <= 7 ORDER BY ANY, MES LIMIT 4");


								if (mysqli_num_rows($result_curs) == 0) // no hi ha dates disponibles
								{
								?>
                                	<div id=text_regal_2>
                                        <p><br />Actualment no hi ha dates disponibles. </p>

                                        <p>Pots provar-ho més endavant o si vols, pots canviar-lo per un altre amb el mateix nombre d'hores clicant el botó «CANVIA EL CURS» que trobaràs a la part superior dreta.</p>
                                        <p>En cas que vulguis fer un curs de diferent durada, truca’ns al telèfon 972 21 75 65 o envia’ns un correu electrònic a gestio@prisma.cat.</p>
									</div>

								<?php
								}
								else // mostrem el curs regalat juntament amb el formulari d'inscripció
								{
									echo "<div id=text_regal_3><p><br>Felicitats! T'han regalat el curs <a class=link_infos href=\"https://www.prisma.cat/informacio/".strtolower($codi_curs).".htm\" target=_blank><strong>".$nom_curs."</strong></a>, de <strong> ".$hores." hores</strong>.</p>";
									echo "<p><br>Per inscriure-t’hi, insereix les teves dades al formulari següent i tria la data en què vols realitzar el curs.</p>";

									if ($hores <> 30) // als cursos de 30h no posem l'opció qualsevol curs per triar
									{
										echo "<p>D'altra banda, si el vols canviar per un altre amb el mateix nombre d'hores, clica al botó «CANVIA EL CURS» que apareix a la part superior dreta d’aquesta pàgina.</p>";
									}

									echo "<p>En cas que vulguis fer un curs de diferent durada, truca’ns al telèfon 972 21 75 65 o envia’ns un correu electrònic a gestio@prisma.cat.</p></div>";

									echo "<div id=text_regal_3b style=display:none><p><br>Has triat canviar el curs <a class=link_infos href=\"https://www.prisma.cat/informacio/".strtolower($codi_curs).".htm\" target=_blank><strong>".$nom_curs."</strong></a> per un altre de <strong> ".$hores." hores</strong>.</p>";
									echo "<p>Quin curs vols fer? (Pots accedir a la informació detallada de cada curs clicant-hi a sobre.)</p>";
									?>

                                    <!-- canvi de curs -->
                                    <div id="txtHint0" style="float:left; margin-bottom:20px;"></div>

            						<?php

									echo "<p style=clear:both><br>Per inscriure-t'hi, insereix les teves dades al formulari següent i tria la data en què vols realitzar el curs.</p>";
									echo "<p>Si t'ho has repensat i prefereixes fer el curs que t'han regalat, clica al botó «CURS REGALAT» que tens a la part superior dreta d'aquesta pàgina.</p>";
									echo "<p>En cas que vulguis fer un curs de diferent durada, truca’ns al telèfon 972 21 75 65 o envia’ns un correu electrònic a gestio@prisma.cat.</p></div>";

            						/*************************** INSCRIPCIÓ CONCRETA *********************************/

                                    ?>

                                    <form name="finscripcio" id="finscripcio" action="<?php echo $PHP_SELF ?>" method="post" onSubmit="return (comprovar() && lletra())">
                                    <br><br>
                                        <table border="0" align="center" width="740" cellspacing="0" cellpadding="0">
                                            <tr>
                                                <td colspan="2">
                                                    <div style="width:222px; float:left"><font class="normal">Nom:</font></div><div style="width:354px; float:left"><font class="normal">Cognoms:</font></div>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td colspan="2">
                                                    <input style="width:212px" name="nom">
                                                    <input style="width:483px" name="cog">
                                                </td>
                                            </tr>
                                            <tr>
                                                <td style="height:25px" valign="bottom" colspan="2">
                                                    <div style="width:94px; float:left"><font class="normal">Document:</font></div>
                                                    <div style="width:103px; float:left"><font class="normal"><label id=ni for=ni>N&uacute;m. NIF/NIE:</label></font></div>
                                                    <div style="width:38px; float:left"><font class="normal"><label id=ll for=ll>Lletra:</label></font></div>
                                                    <div style="width:200px; float:left"><font class="normal">Telèfon de contacte:</font></div>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td colspan="2">
                                                    <select style="width:90px; height:23px; float:left" id="doc" name="doc" size="1" class="normal" onChange="tipus_document()">
                                                            <option value="dni" selected>NIF/NIE</option>
                                                            <option value="passaport">Altres</option>
                                                     </select>
                                                     <input style="width:100px; float:left" name="nif" maxlength="8" onBlur="return lletra();"> <input style="width:35px; float:left" name="llnif" maxlength="1" onBlur="return lletra();" >  <input style="width:150px; float:left; margin-right:3px" name="telf" maxlength="9">                                            </td>
                                            </tr>
                                            <tr>
                                                <td style="height:25px" valign="bottom" colspan="2">
                                                    <div style="width:357px; float:left"><font class="normal">Correu electrònic:</font></div>
                                                    <div style="width:269px; float:left"><font class="normal">Confirmació del correu electrònic:</font></div>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td colspan="2">
                                                    <input style="width:347px" name="email" onBlur="repetir_mail()">
                                                    <input style="width:348px" name="email2" onBlur="repetir_mail()">
                                                </td>
                                            </tr>

                                            <tr>
                                                <td style="height:25px" valign="bottom" colspan="2">
                                                    <font class="normal">Adreça (carrer, número,...):</font>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td colspan="2">
                                                    <input style="width:700px" name="adreca" maxlength="150">
                                                </td>
                                            </tr>
                                            <tr>
                                                <td style="height:25px" valign="bottom" colspan="2">
                                                    <div style="width:154px; float:left"><font class="normal">Codi postal:</font></div>
                                                    <div style="width:391px; float:left"><font class="normal">Població:</font></div>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td colspan="2">
                                                    <input style="width:150px" name="cp" maxlength="5"> <input style="width:545px" name="poble" maxlength="50">
                                                </td>
                                            </tr>
                                            <tr>
                                                <td style="padding-top:7px;" colspan="2">
                                                    <br><font class="normal"><strong>Estic treballant a:</strong> </font>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td width="50%">
                                                    <input type="radio" name="perfil" value="Ed. Infantil (0-3)" onClick="perfil_altres()"> <font class="normal">Ed. Infantil (0-3)</font>                                             </td>
                                                 <td width="50%">
                                                    <input type="radio" name="perfil" value="Cicles Formatius" onClick="perfil_altres()"> <font class="normal">Cicles Formatius</font>                                             </td>
                                            </tr>
                                            <tr>
                                                <td width="50%">
                                                    <input type="radio" name="perfil" value="Ed. Infantil (3-5)" onClick="perfil_altres()"> <font class="normal">Ed. Infantil (3-5)</font>                                             </td>
                                                 <td width="50%">
                                                    <input type="radio" name="perfil" value="ESO" onClick="perfil_altres()"> <font class="normal">ESO</font>                                             </td>
                                            </tr>
                                            <tr>
                                                <td width="50%">
                                                    <input type="radio" name="perfil" value="Ed. Primària" onClick="perfil_altres()"> <font class="normal">Ed. Primària</font>                                             </td>
                                                 <td width="50%">
                                                    <input type="radio" name="perfil" value="Batxillerat" onClick="perfil_altres()"> <font class="normal">Batxillerat</font>                                             </td>
                                            </tr>
                                            <tr>
                                                <td width="50%">
                                                    <input type="radio" name="perfil" value="Ed. Especial" onClick="perfil_altres()"> <font class="normal">Ed. Especial</font>                                             </td>
                                                 <td width="50%">
                                                    <input type="radio" name="perfil" value="Consulta privada" onClick="perfil_altres()"> <font class="normal">Consulta privada</font>                                             </td>
                                            </tr>
                                            <tr>
                                                <td>
                                                    <input type="radio" name="perfil" value="Altres: " onClick="perfil_altres()"> <font class="normal">Altres: </font><input type="text" maxlength="150" style="width:289px;" name="p_altres" disabled />                                             </td>
                                                 <td>
                                                    <input type="radio" name="perfil" value="No treballa" onClick="perfil_altres()"> <font class="normal">No estic treballant</font>                                             </td>
                                            </tr>
                                            <tr>
                                                <td style="padding-top:7px;" colspan="2">
                                                    <br><font class="normal"><strong>Titulació/especialitat:</strong> </font>                                            </td>
                                            </tr>
                                            <tr>
                                                <td width="50%">
                                                    <input type="radio" name="titol" value="TEI" onClick="titol_altres()"> <font class="normal">TEI</font>                                             </td>
                                                 <td width="50%">
                                                    <input type="radio" name="titol" value="Ed. Infantil" onClick="titol_altres()"> <font class="normal">Ed. Infantil</font>                                             </td>
                                            </tr>
                                            <tr>
                                                <td>
                                                    <input type="radio" name="titol" value="Ed. Secundària, " onClick="titol_altres()"> <font class="normal">Prof. Ed. Secundària. Especialitat: </font><input type="text" maxlength="50" style="width:150px;" name="t_altres" disabled />                                             </td>
                                                 <td>
                                                    <input type="radio" name="titol" value="Ed. Primària" onClick="titol_altres()"> <font class="normal">Ed. Primària</font>                                             </td>
                                            </tr>
                                            <tr>
                                                <td>
                                                    <input type="radio" name="titol" value="Audició i Llenguatge" onClick="titol_altres()"> <font class="normal">Audició i Llenguatge</font>                                             </td>
                                                 <td>
                                                    <input type="radio" name="titol" value="Ed. Especial" onClick="titol_altres()"> <font class="normal">Ed. Especial</font>                                             </td>
                                            </tr>
                                            <tr>
                                                <td>
                                                    <input type="radio" name="titol" value="Treball Social" onClick="titol_altres()"> <font class="normal">Treball Social</font>                                             </td>
                                                 <td>
                                                    <input type="radio" name="titol" value="Ed. Musical" onClick="titol_altres()"> <font class="normal">Ed. Musical</font>                                             </td>
                                            </tr>
                                            <tr>
                                                <td>
                                                    <input type="radio" name="titol" value="Psicologia" onClick="titol_altres()"> <font class="normal">Psicologia</font>                                             </td>
                                                 <td>
                                                    <input type="radio" name="titol" value="Ed. Física" onClick="titol_altres()"> <font class="normal">Ed. Física</font>                                             </td>
                                            </tr>
                                            <tr>
                                                <td>
                                                    <input type="radio" name="titol" value="Psicopedagogia" onClick="titol_altres()"> <font class="normal">Psicopedagogia</font>                                             </td>
                                                 <td>
                                                    <input type="radio" name="titol" value="Ed. Social" onClick="titol_altres()"> <font class="normal">Ed. Social</font>                                             </td>
                                            </tr>
                                            <tr>
                                                <td>
                                                    <input type="radio" name="titol" value="Pedagogia" onClick="titol_altres()"> <font class="normal">Pedagogia</font>                                             </td>
                                                 <td>
                                                    <input type="radio" name="titol" value="Ll. Estrangeres" onClick="titol_altres()"> <font class="normal">Ll. Estrangeres</font>                                             </td>
                                            </tr>
                                            <tr>
                                                <td>
                                                    <input type="radio" name="titol" value="Logopèdia" onClick="titol_altres()"> <font class="normal">Logopèdia</font>                                             </td>
                                                 <td>
                                                    <input type="radio" name="titol" value="Altres: " onClick="titol_altres()"> <font class="normal">Altres: </font><input type="text" maxlength="100" style="width:289px;" name="altre" disabled />                                             </td>
                                            </tr>
                                            <tr>
                                                <td colspan="2" style="padding-top:4px">
                                                    <font class="normal">També tinc la titulació de: </font><input type="text" maxlength="150" style="width:577px;" name="titol_de" />                                             </td>
                                            </tr>
                                            <tr>
                                                <td colspan="2">
                                                    <br><input type="radio" name="titol" value="Estudiant, " onClick="titol_altres()"> <font class="normal">Encara no tinc cap titulació, sóc estudiant de: </font><input type="text" maxlength="150" style="width:473px;" name="a_titol" disabled />                                             </td>
                                            </tr>
                                            <tr>
                                                <td colspan="2"><br>
                                                    <div style="float:left"><font class="normal">Durant quines dates vols realitzar el curs?</font>&nbsp;&nbsp;&nbsp;</div>

                                                    <script language="javascript">
                                                            showDates(<?php echo $hores ?>, '<?php echo $codi_curs ?>');
                                                    </script>

                                                       <div id="txtHint2" style="float:left; margin-bottom:20px;"></div>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td style="height:25px" valign="bottom" colspan="2">
                                                    <font class="normal"><strong>Observacions:</strong></font>
                                                    </td>
                                            </tr>
                                            <tr>
                                                <td colspan="2">
                                                    <textarea style="width:700px" name="obs" rows=5></textarea>                                            </td>
                                            </tr>
                                            <tr>
                                                <td align="center" colspan="2" style="padding-top:4px">
                                                    <input type="submit" name="inscriure" value="Envia dades"/>                                            </td>
                                            </tr>
                                        </table>

                                        <div align="justify" style="padding:25px 70px;">
                                            <font class="privat"><strong>Política de privacitat</strong> (<a id="pp" onclick="mostra_politica();" style="cursor:pointer">mostrar</a>)<br></font>
                                            <div id="privacitat" style="display:none">
                                                <font class="privat">De conformitat amb la Llei Orgànica 15/1999, de 13 de desembre, de Protecció de Dades de Caràcter Personal;
                                                llei 34/2002 de l'11 de juliol, de Serveis de la Societat de la Informació i Comerç Electrònic i altra legislació vigent, l'interessat autoritza
                                                que les seves dades passin a formar part d'un fitxer del qual és responsable l’Associació per al Desenvolupament Infantil i Familiar PrisMa.<br>
                                                També autoritza que siguin utilitzades per a rebre informació i serveis de la nostra entitat.<br>
                                                Si ho desitja podrà exercitar els seus drets d'accés, rectificació, cancel·lació i oposició mitjançant sol·licitud per escrit amb la referència
                                                "Tutela Drets LOPD" i adreçada a: ASSOCIACIÓ PER AL DESENVOLUPAMENT INFANTIL I FAMILIAR PRISMA (Plaça Poeta Marquina 5, 1r 1a
                                                17002 - GIRONA) o per correu electrònic a gestio@prisma.cat</font>
                                            </div>
                                        </div>

                                        <input type="hidden" id="cursregalat" name="cursregalat" value="<?php echo $codi_curs; ?>" />
                                        <input type="hidden" name="horesregalat" value="<?php echo $hores; ?>" />
                                        <input type="hidden" name="codiregalat" value="<?php echo $_POST['codi_regal']; ?>" />
                                        <input type="hidden" name="factregalat" value="<?php echo $row['facrel']; ?>" />
                                        <input type="hidden" id="dataregalat" name="dataregalat" value="" />

                                    </form>
                                <?php

									/************************* FI INSCRIPCIÓ CONCRETA ****************************/


								}
							}
							else // tinc un curs general
							{
							?>
								<div id=text_regal_1><p><br />Felicitats! T'han regalat un <strong>curs de <?php echo $hores; ?> hores</strong>.</p>
									<p><br>A continuació, selecciona del llistat següent el curs que vulguis realitzar (pots accedir a la informació detallada de cada curs clicant-hi a sobre):</p>

                                </div>

                                <div id="txtHint" style="float:left; margin-bottom:20px;"></div>

                                <script language="javascript">
									showCursos(<?php echo $hores; ?>);
								</script>

								<p style="clear:both">En cas que vulguis fer un curs de diferent durada, truca’ns al telèfon 972 21 75 65 o envia’ns un correu electrònic a gestio@prisma.cat.<br><br></p>


									<?php
            						/*************************** INSCRIPCIÓ GENERAL *********************************/

                                    ?>

                                    <form name="finscripcio" id="finscripcio" action="<?php echo $PHP_SELF ?>" method="post" onSubmit="return (comprovar() && lletra())">
                                    <br>
                                        <table border="0" align="center" width="740" cellspacing="0" cellpadding="0">
                                            <tr>
                                                <td colspan="2">
                                                    <div style="width:222px; float:left"><font class="normal">Nom:</font></div><div style="width:354px; float:left"><font class="normal">Cognoms:</font></div>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td colspan="2">
                                                    <input style="width:212px" name="nom">
                                                    <input style="width:483px" name="cog">
                                                </td>
                                            </tr>
                                            <tr>
                                                <td style="height:25px" valign="bottom" colspan="2">
                                                    <div style="width:94px; float:left"><font class="normal">Document:</font></div>
                                                    <div style="width:103px; float:left"><font class="normal"><label id=ni for=ni>N&uacute;m. NIF/NIE:</label></font></div>
                                                    <div style="width:38px; float:left"><font class="normal"><label id=ll for=ll>Lletra:</label></font></div>
                                                    <div style="width:200px; float:left"><font class="normal">Telèfon de contacte:</font></div>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td colspan="2">
                                                    <select style="width:90px; height:23px; float:left" id="doc" name="doc" size="1" class="normal" onChange="tipus_document()">
                                                            <option value="dni" selected>NIF/NIE</option>
                                                            <option value="passaport">Altres</option>
                                                     </select>
                                                     <input style="width:100px; float:left" name="nif" maxlength="8" onBlur="return lletra();"> <input style="width:35px; float:left" name="llnif" maxlength="1" onBlur="return lletra();" >  <input style="width:150px; float:left; margin-right:3px" name="telf" maxlength="9">                                            </td>
                                            </tr>
                                            <tr>
                                                <td style="height:25px" valign="bottom" colspan="2">
                                                    <div style="width:357px; float:left"><font class="normal">Correu electrònic:</font></div>
                                                    <div style="width:269px; float:left"><font class="normal">Confirmació del correu electrònic:</font></div>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td colspan="2">
                                                    <input style="width:347px" name="email" onBlur="repetir_mail()">
                                                    <input style="width:348px" name="email2" onBlur="repetir_mail()">
                                                </td>
                                            </tr>

                                            <tr>
                                                <td style="height:25px" valign="bottom" colspan="2">
                                                    <font class="normal">Adreça (carrer, número,...):</font>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td colspan="2">
                                                    <input style="width:700px" name="adreca" maxlength="150">
                                                </td>
                                            </tr>
                                            <tr>
                                                <td style="height:25px" valign="bottom" colspan="2">
                                                    <div style="width:154px; float:left"><font class="normal">Codi postal:</font></div>
                                                    <div style="width:391px; float:left"><font class="normal">Població:</font></div>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td colspan="2">
                                                    <input style="width:150px" name="cp" maxlength="5"> <input style="width:545px" name="poble" maxlength="50">
                                                </td>
                                            </tr>
                                            <tr>
                                                <td style="padding-top:7px;" colspan="2">

                                                    <br><font class="normal"><strong>Estic treballant a:</strong> </font>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td width="50%">
                                                    <input type="radio" name="perfil" value="Ed. Infantil (0-3)" onClick="perfil_altres()"> <font class="normal">Ed. Infantil (0-3)</font>                                             </td>
                                                 <td width="50%">
                                                    <input type="radio" name="perfil" value="Cicles Formatius" onClick="perfil_altres()"> <font class="normal">Cicles Formatius</font>                                             </td>
                                            </tr>
                                            <tr>
                                                <td width="50%">
                                                    <input type="radio" name="perfil" value="Ed. Infantil (3-5)" onClick="perfil_altres()"> <font class="normal">Ed. Infantil (3-5)</font>                                             </td>
                                                 <td width="50%">
                                                    <input type="radio" name="perfil" value="ESO" onClick="perfil_altres()"> <font class="normal">ESO</font>                                             </td>
                                            </tr>
                                            <tr>
                                                <td width="50%">
                                                    <input type="radio" name="perfil" value="Ed. Primària" onClick="perfil_altres()"> <font class="normal">Ed. Primària</font>                                             </td>
                                                 <td width="50%">
                                                    <input type="radio" name="perfil" value="Batxillerat" onClick="perfil_altres()"> <font class="normal">Batxillerat</font>                                             </td>
                                            </tr>
                                            <tr>
                                                <td width="50%">
                                                    <input type="radio" name="perfil" value="Ed. Especial" onClick="perfil_altres()"> <font class="normal">Ed. Especial</font>                                             </td>
                                                 <td width="50%">
                                                    <input type="radio" name="perfil" value="Consulta privada" onClick="perfil_altres()"> <font class="normal">Consulta privada</font>                                             </td>
                                            </tr>
                                            <tr>
                                                <td>
                                                    <input type="radio" name="perfil" value="Altres: " onClick="perfil_altres()"> <font class="normal">Altres: </font><input type="text" maxlength="150" style="width:289px;" name="p_altres" disabled />                                             </td>
                                                 <td>
                                                    <input type="radio" name="perfil" value="No treballa" onClick="perfil_altres()"> <font class="normal">No estic treballant</font>                                             </td>
                                            </tr>
                                            <tr>
                                                <td style="padding-top:7px;" colspan="2">
                                                    <br><font class="normal"><strong>Titulació/especialitat:</strong> </font>                                            </td>
                                            </tr>
                                            <tr>
                                                <td width="50%">
                                                    <input type="radio" name="titol" value="TEI" onClick="titol_altres()"> <font class="normal">TEI</font>                                             </td>
                                                 <td width="50%">
                                                    <input type="radio" name="titol" value="Ed. Infantil" onClick="titol_altres()"> <font class="normal">Ed. Infantil</font>                                             </td>
                                            </tr>
                                            <tr>
                                                <td>
                                                    <input type="radio" name="titol" value="Ed. Secundària, " onClick="titol_altres()"> <font class="normal">Prof. Ed. Secundària. Especialitat: </font><input type="text" maxlength="50" style="width:150px;" name="t_altres" disabled />                                             </td>
                                                 <td>
                                                    <input type="radio" name="titol" value="Ed. Primària" onClick="titol_altres()"> <font class="normal">Ed. Primària</font>                                             </td>
                                            </tr>
                                            <tr>
                                                <td>
                                                    <input type="radio" name="titol" value="Audició i Llenguatge" onClick="titol_altres()"> <font class="normal">Audició i Llenguatge</font>                                             </td>
                                                 <td>
                                                    <input type="radio" name="titol" value="Ed. Especial" onClick="titol_altres()"> <font class="normal">Ed. Especial</font>                                             </td>
                                            </tr>
                                            <tr>
                                                <td>
                                                    <input type="radio" name="titol" value="Treball Social" onClick="titol_altres()"> <font class="normal">Treball Social</font>                                             </td>
                                                 <td>
                                                    <input type="radio" name="titol" value="Ed. Musical" onClick="titol_altres()"> <font class="normal">Ed. Musical</font>                                             </td>
                                            </tr>
                                            <tr>
                                                <td>
                                                    <input type="radio" name="titol" value="Psicologia" onClick="titol_altres()"> <font class="normal">Psicologia</font>                                             </td>
                                                 <td>
                                                    <input type="radio" name="titol" value="Ed. Física" onClick="titol_altres()"> <font class="normal">Ed. Física</font>                                             </td>
                                            </tr>
                                            <tr>
                                                <td>
                                                    <input type="radio" name="titol" value="Psicopedagogia" onClick="titol_altres()"> <font class="normal">Psicopedagogia</font>                                             </td>
                                                 <td>
                                                    <input type="radio" name="titol" value="Ed. Social" onClick="titol_altres()"> <font class="normal">Ed. Social</font>                                             </td>
                                            </tr>
                                            <tr>
                                                <td>
                                                    <input type="radio" name="titol" value="Pedagogia" onClick="titol_altres()"> <font class="normal">Pedagogia</font>                                             </td>
                                                 <td>
                                                    <input type="radio" name="titol" value="Ll. Estrangeres" onClick="titol_altres()"> <font class="normal">Ll. Estrangeres</font>                                             </td>
                                            </tr>
                                            <tr>
                                                <td>
                                                    <input type="radio" name="titol" value="Logopèdia" onClick="titol_altres()"> <font class="normal">Logopèdia</font>                                             </td>
                                                 <td>
                                                    <input type="radio" name="titol" value="Altres: " onClick="titol_altres()"> <font class="normal">Altres: </font><input type="text" maxlength="100" style="width:289px;" name="altre" disabled />                                             </td>
                                            </tr>
                                            <tr>
                                                <td colspan="2" style="padding-top:4px">
                                                    <font class="normal">També tinc la titulació de: </font><input type="text" maxlength="150" style="width:577px;" name="titol_de" />                                             </td>
                                            </tr>
                                            <tr>
                                                <td colspan="2">
                                                    <br><input type="radio" name="titol" value="Estudiant, " onClick="titol_altres()"> <font class="normal">Encara no tinc cap titulació, sóc estudiant de: </font><input type="text" maxlength="150" style="width:473px;" name="a_titol" disabled />                                             </td>
                                            </tr>
                                            <tr>
                                                <td colspan="2"><br>
                                                    <div style="float:left"><font class="normal">Durant quines dates vols realitzar el curs?</font>&nbsp;&nbsp;&nbsp;</div>
                                                    <div id="txtHint3" style="float:left; margin-bottom:20px;"></div>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td style="height:25px" valign="bottom" colspan="2">
                                                    <font class="normal"><strong>Observacions:</strong></font>
                                                    </td>
                                            </tr>
                                            <tr>
                                                <td colspan="2">
                                                    <textarea style="width:700px" name="obs" rows=5></textarea>                                            </td>
                                            </tr>
                                            <tr>
                                                <td align="center" colspan="2" style="padding-top:4px">
                                                    <input type="submit" name="inscriure" value="Envia dades"/>                                            </td>
                                            </tr>
                                        </table>

                                        <div align="justify" style="padding:25px 70px;">
                                            <font class="privat"><strong>Política de privacitat</strong> (<a id="pp" onclick="mostra_politica();" style="cursor:pointer">mostrar</a>)<br></font>
                                            <div id="privacitat" style="display:none">
                                                <font class="privat">De conformitat amb la Llei Orgànica 15/1999, de 13 de desembre, de Protecció de Dades de Caràcter Personal;
                                                llei 34/2002 de l'11 de juliol, de Serveis de la Societat de la Informació i Comerç Electrònic i altra legislació vigent, l'interessat autoritza
                                                que les seves dades passin a formar part d'un fitxer del qual és responsable l’Associació per al Desenvolupament Infantil i Familiar PrisMa.<br>
                                                També autoritza que siguin utilitzades per a rebre informació i serveis de la nostra entitat.<br>
                                                Si ho desitja podrà exercitar els seus drets d'accés, rectificació, cancel·lació i oposició mitjançant sol·licitud per escrit amb la referència
                                                "Tutela Drets LOPD" i adreçada a: ASSOCIACIÓ PER AL DESENVOLUPAMENT INFANTIL I FAMILIAR PRISMA (Plaça Poeta Marquina 5, 1r 1a
                                                17002 - GIRONA) o per correu electrònic a gestio@prisma.cat</font>
                                            </div>
                                        </div>

                                        <input type="hidden" id="cursregalat" name="cursregalat" value="" />
                                        <input type="hidden" name="horesregalat" value="<?php echo $hores; ?>" />
                                        <input type="hidden" name="codiregalat" value="<?php echo $_POST['codi_regal']; ?>" />
                                        <input type="hidden" name="factregalat" value="<?php echo $row['facrel']; ?>" />
                                        <input type="hidden" id="dataregalat" name="dataregalat" value="" />

                                    </form>

								<?php

									/**************************** FI INSCRIPCIÓ ********************************/

							}
						}
                    }
					else // el codi no existeix
					{
					?>
                    	<p><br />El codi <strong><?php echo strtoupper($_POST[codi_regal]); ?></strong> no existeix! Torna-ho a provar.</p>
                        <form name="form_regal" method="post" action="<?php echo $PHP_SELF ?>" onsubmit="return (buit())">
                            <p align="center">
                                CODI REGAL:
                                <input type="text" name="codi_regal" maxlength="10" style="text-align:center; text-transform:uppercase"/>
                                <input type="submit" name="bescanviar" value="Bescanvia'l" class="boto" />
                            </p>
          				</form>

                        <p><br />Per a qualsevol incidència pots trucar al telèfon 972 21 75 65 o enviar-nos un correu electrònic a gestio@prisma.cat.</p>

					<?php
					}
				}
			}
			else if ($_POST['inscriure'] == 'Envia dades')
			{

				$connexio = mysqli_connect('localhost','suport','1324GiRoNa','gestio');

				if (mysqli_connect_errno())
				{
					echo "No es pot connectar: " . mysqli_connect_error() . "<br><br>Si continua, pots posar-te en contacte amb suport@prisma.cat. <br>Disculpa les molèsties.";
				}
				mysqli_set_charset($connexio, "utf8");

				// calcular any inscripció
				$any_actual = date ("Y");

				if (strpos($_POST['dataregalat'],$any_actual) !== false)
					$any_insc = $any_actual;
				else
					$any_insc = $any_actual+1;


				// preparar per inserir a la bbdd
				function strtolower_utf8_mail($inputString)
				{
					$outputString = mb_strtolower($inputString, 'UTF-8');

					return $outputString;
				}

				$email = trim($_POST['email']);
				$email = str_replace(" ","",$email);
				$email = strtolower_utf8_mail($email);

				$usuari = ltrim($_POST['nif'], "0");

				if($_POST[doc]=="dni")
				{
					$clean = preg_replace('~[^0-9]+~', '', $_POST['nif']);
					preg_match_all('!\d+!', $clean, $numero);
					$usuari = implode(' ', $numero[0]);
					$lletradni = strtoupper($_POST['llnif']);
					$docu2 = $_POST['nif'].$lletradni;
				}
				else
				{
					$clean = preg_replace('~[^0-9]+~', '', $_POST['nif']);
					preg_match_all('!\d+!', $clean, $numero);
					$usuari = implode(' ', $numero[0]);
					$docu2 = $_POST['nif'];
				}

				if($_POST['perfil']=="Altres: ")
				{
					$perfil2= $_POST['perfil'].$_POST['p_altres'];
				}
				else
					$perfil2= $_POST['perfil'];


				if($_POST['titol']=="Ed. Secundària, ")
				{
					$titol2= $_POST['titol'].$_POST['t_altres'];
				}
				else if($_POST['titol']=="Altres: ")
				{
					$titol2= $_POST['titol'].$_POST[altre];
				}
				else if($_POST['titol']=="Estudiant, ")
				{
					$titol2= $_POST['titol'].$_POST['a_titol'];
				}
				else
					$titol2=$_POST['titol'];


				if ($_POST['titol_de']!="")
					$titol2=$titol2.", ".$_POST['titol_de'];

				if ($_POST['horesregalat']==100) // per als cursos de 100h donem 2 setmanes més
					$result_any = mysqli_query ($connexio, "SELECT ANY, `NOM CURS` AS titol, HORES, `DATA INICI` AS datai FROM cursos WHERE CURS='".$_POST['cursregalat']."' AND DATEDIFF(CURRENT_DATE,`DATA INICI`) <= 14");
				else // per a la resta donem 1 setmana més
					$result_any = mysqli_query ($connexio, "SELECT ANY, `NOM CURS` AS titol, HORES, `DATA INICI` AS datai FROM cursos WHERE CURS='".$_POST['cursregalat']."' AND DATEDIFF(CURRENT_DATE,`DATA INICI`) <= 7");

				$row_any = mysqli_fetch_array($result_any);


				 // dades mail nostre
				$to = "inscripcions.prisma@gmail.com";

				if($_POST[obs]=="")
					$subject = "Inscripció regal ".$_POST['cursregalat']." ".$_POST['dates']." - ".$docu2;
				else
					$subject = "Inscripció regal ".$_POST['cursregalat']." ".$_POST['dates']." - ".$docu2." + O";

// mail inscripcions

$nom = str_replace("\'","'",$_POST[nom]);
$cog = str_replace("\'","'",$_POST[cog]);
$adressa = str_replace("\'","'",$_POST[adreca]);
$poblacio = str_replace("\'","'",$_POST[poble]);

$adressa2 = str_replace("'","''",$_POST[adreca]);
$poblacio2 = str_replace("'","''",$_POST[poble]);

$altres = str_replace("\'","'",$_POST[p_altres]);
$titol_requadre1 = str_replace("\'","'",$_POST[t_altres]);
$titol_requadre2 = str_replace("\'","'",$_POST[altre]);
$titol_requadre3 = str_replace("\'","'",$_POST[a_titol]);
$titol_requadre4 = str_replace("\'","'",$_POST[titol_de]);

$titol_curs = str_replace("\'","'",$row_any['titol']);
$dataregalat = str_replace("\'","'",$_POST[dataregalat]);

$observa = str_replace("\'","'",$_POST[obs]);

				$message = "
Nom: ".$nom." ".$cog."<br>
Document: ".$_POST['nif'].$_POST['llnif']."<br>
Email: ".$_POST['email']."<br>
Telèfon: ".$_POST['telf']."<br>
Adreça: ".$adressa."<br>
CP: ".$_POST['cp']."<br>
Població: ".$poblacio."<br>
Estic treballant a: ".$_POST['perfil']." ".$altres."<br>
Titulació/especialitat: ".$_POST['titol']." ".$titol_requadre21." ".$titol_requadre22." ".$titol_requadre23." ".$titol_requadre24."<br>
Curs: ".$titol_curs."<br>
Data: ".$dataregalat."<br>
Codi regal: ".$_POST['codiregalat']."<br>
Observacions: ".$observa."<br><br>";


				// construim el missatge per a l'alumne/a

				if ($row_any['datai'] > date('Y-m-d'))
				{
					$inicicurs="<p align=justify>Durant la setmana anterior a l'inici del curs podr&agrave;s accedir a l'apartat general de l'aula.</p>";
				}
				else
				{
					$inicicurs="<p align=justify>En un per&iacute;ode de 24 hores podr&agrave;s accedir al curs.</p>";
				}

				if ($_POST[titol]=='Estudiant, ')
					$text_estudiant="<p align=justify>T'informem que per obtenir el certificat de Formació Permanent ​expedit pel Departament d'Ensenyament ​és necessari ​tenir una titulació que doni accés a la docència en el moment de ​realitzar el curs  http://www.xtec.cat/web/formacio/gestio/activitats_reconegudes​.</p>

<p align=justify>En el teu cas, ​at&egrave;s que encara ​no disposes d'aquesta titulaci&oacute; finalitzada, rebr&agrave;s un certificat de PrisMa que p​odr&agrave;s fer constar​ com ​a ​curr&iacute;culum personal per&ograve; ​que ​no ​et donar&agrave; punts en convocat&ograve;ries oficials del Departament d'Ensenyament.</p>

<p align=justify>En el cas que tinguis uns estudis universitaris finalitzats, si us plau, contacta amb nosaltres perqu&egrave; rectifiquem la sol&middot;licitud.</p>";
				else
					$text_estudiant="";

				// dades mail alumne

				$nom2 = mb_strtolower($_POST['nom'], 'UTF-8');
				$nom2 = mb_convert_case($nom2, MB_CASE_TITLE, "UTF-8");

				$to2 = $_POST[email];
				$subject2 = "Curs regal ".$row_any['titol'];

				$message2 = "Benvolgut/da ".$nom.",

<p align=justify>Hem rebut la teva sol&middot;licitud i ens plau comunicar-te que tens pla&ccedil;a disponible en el curs en l&iacute;nia <strong>".$titol_curs."</strong> que es realitza <strong>".$dataregalat."</strong>.</p>
<p align=justify>Aquest curs est&agrave; reconegut pel Departament d'Ensenyament de la Generalitat de Catalunya i t&eacute; una durada lectiva de <strong>".$row_any['HORES']." hores</strong>.</p>

".$text_estudiant."

".$inicicurs."

<p>Per a qualsevol consulta, no dubtis a posar-te en contacte amb nosaltres.</p>

<p>Esperem que gaudeixis del regal!,</p>

<p>Associaci&oacute; per al Desenvolupament Infantil i Familiar PrisMa<br>
Pl. Poeta Marquina 5, 1r 1a - 17002 Girona<br>
972 21 75 65 - 678 12 36 87<br>
secretaria@prisma.cat - www.prisma.cat<br>

<div style=padding-top:3px><a title=Facebook name=Facebook href=\"http://www.facebook.com/AssociacioPrisMa\" target=_blank><img border=0 width=22 height=22 src=\"https://www.prisma.cat/imatges/facebook_firma.png\"></a>&nbsp;<a title=Twitter name=Twitter href=\"https://twitter.com/asprisma\" target=_blank><img border=0 width=22 height=22 src=\"https://www.prisma.cat/imatges/twitter_firma.png\"></a>&nbsp;<a title=YouTube name=YouTube href=\"http://www.youtube.com/AssociacioPrisMa\" target=_blank><img border=0 width=22 height=22 src=\"https://www.prisma.cat/imatges/youtube_firma.png\"></a>&nbsp;<a title=LinkedIn name=LinkedIn href=\"http://www.linkedin.com/company/prisma-serveis-psicopedag-gics\" target=_blank><img border=0 width=22 height=22 src=\"https://www.prisma.cat/imatges/linkedin_firma.png\"></a>&nbsp;<a title=\"Google+\" name=\"Google+\" href=\"https://plus.google.com/+PrisMaAssociacio\" target=_blank><img border=0 width=22 height=22 src=\"https://www.prisma.cat/imatges/google_firma.png\"></a></div>
	<p align=justify style=font-size:9px><br />PrisMa us agrair&agrave; que si heu rebut aquest correu electr&ograve;nic sense ser la persona a qui es volia enviar, el reenvieu i suprimiu els dos missatges (i, si &eacute;s el cas, els fitxers adjunts). Qualsevol altre &uacute;s o acci&oacute; podria ser contrari a la llei. Penseu en el medi ambient abans d'imprimir aquest correu electr&ograve;nic. Gr&agrave;cies. </p>";

				$headers  = "MIME-Version: 1.0\r\n";
				$headers .= "Content-type: text/html; charset=UTF-8\r\n";
				$headers .= "From: <inscripcions@formacio.prisma.cat>\nReply-To: $_POST[email]";

				$headers2  = "MIME-Version: 1.0\r\n";
				$headers2 .= "Content-type: text/html; charset=UTF-8\r\n";
				$headers2 .= "From: PrisMa <secretaria@prisma.cat>\nReply-To: secretaria@prisma.cat\nBcc: inscripcions@formacio.prisma.cat";

				// fi construim el missatge per a l'alumne/a

				mail("inscripcions@formacio.prisma.cat", $subject, $message, $headers);

				$connexio = mysqli_connect('localhost','suport','1324GiRoNa','gestio');

				if (mysqli_connect_errno())
				{
					echo "No es pot connectar: " . mysqli_connect_error() . "<br><br>Si continua, pots posar-te en contacte amb suport@prisma.cat. <br>Disculpa les molèsties.";
				}
				mysqli_set_charset($connexio, "utf8");

				// tornem a buscar que no s'hagi utilitzat el codi regal (tornant enrera la pàgina)
				$result_usat = mysqli_query ($connexio, "SELECT usat FROM regal WHERE codi='".$_POST['codiregalat']."' AND usat = 0");
				if(mysqli_num_rows($result_usat)==0)
				{
					echo "<p><br />Acabes d'utilitzar el codi regal <strong>".strtoupper($_POST['codiregalat'])."</strong>.</p>";
					echo "<p>Consulta la <span style=text-decoration:underline><strong>safata d'entrada o el correu brossa</strong></span> de l'adreça <span style=color:#5a7cb8><strong>".$email."</strong></span> per comprovar que has rebut el missatge de confirmació que se t'ha enviat. </p>";

					echo "<p><br />Per a qualsevol incidència pots trucar al telèfon 972 21 75 65 o enviar-nos un correu electrònic a gestio@prisma.cat.</p>";
				}
				else
				{
					// inserim les dades a inscripcions
					mysqli_query($connexio,"INSERT INTO inscripcions (ANY,MES,CURS,DATA_INSC,NOM,COGNOMS,CORREU,DNI,ADRECA,CODI_POSTAL,POBLACIO,PERFIL,TITULACIO,TELEFON,OBSERVACIONS,COMENTARIS,A_PAGAR,FACTURA_RELACIONADA,pag_observacions,USUARI) VALUES ($any_insc,'".$_POST['dates']."','".$_POST['cursregalat']."',CURRENT_DATE,'".$_POST['nom']."','".$_POST['cog']."','".$email."','".$docu2."','".$adressa2."','".$_POST['cp']."','".$poblacio2."','".$perfil2."','".$titol2."',".$_POST['telf'].",'CURS REGAL','".$_POST['observacions']."',0,".$_POST['factregalat'].",'".$_POST['codiregalat']."',".$usuari.")");

					$result_id = mysqli_query ($connexio, "SELECT ID FROM inscripcions WHERE pag_observacions='".$_POST['codiregalat']."'");

					// recuperem la ID de la inscripció per marcar que el codi està utilitzat
					$rowid = mysqli_fetch_array($result_id);

					mysqli_query($connexio,"UPDATE regal SET usat=".$rowid['ID']." WHERE codi='".$_POST['codiregalat']."'");

					if(mysqli_error($connexio)!="")
					{
						echo "<p class=text>Hi ha hagut un error (".mysqli_error($connexio)."). <br><br>Si continua, pots contactar amb nosaltres al telèfon 972 21 75 65 o a través del correu suport@prisma.cat.<br>Disculpa les molèsties.</p>";
					}
					else
					{
						if (mail($to, $subject, $message, $headers) && mail($to2, $subject2, $message2, $headers2))
						{
							print "<p class=enviat>La teva sol·licitud ha estat enviada.</p>";
							print "<p class=enviat>Consulta la <span style=text-decoration:underline><strong>safata d'entrada o el correu brossa</strong></span> de l'adreça <span style=color:#5a7cb8><strong>".$email."</strong></span> per comprovar que has rebut el missatge de confirmació que se t'acaba d'enviar. </p>";
							print "<p class=enviat>Si la inscripció no s'ha realitzat correctament, pots contactar amb nosaltres al telèfon 972 21 75 65 o a través del correu electrònic secretaria@prisma.cat.</p>";
							print "<p class=enviat>Gràcies per contactar amb PrisMa.<br><br></p>";
						}
						else
						{
							print "<p class=enviat>Hi ha hagut algun problema. Prova-ho més tard.</p>";
						}

					}
				}
			}
			else // es carrega la pàgina per primer cop
			{
			?>
            	<p class="titol"><strong>Vols bescanviar el teu val regal?</strong></p>
                <p>Si tens un val regal per a un curs PrisMa, pots bescanviar-lo inserint a continuació el codi que trobaràs a la targeta. </p>
                <form name="form_regal" method="post" action="<?php echo $PHP_SELF ?>" onsubmit="return (buit())">
                    <p align="center">
                        CODI REGAL:
                        <input type="text" name="codi_regal" maxlength="10" value="" style="text-align:center; text-transform:uppercase"/>
                        <input type="submit" name="bescanviar" value="Bescanvia'l" class="boto" />
                    </p>
          		</form>
            <?php
			}
			?>
	    </div>
        <div style="clear:both; height:30px;"></div>
    </div>
</body>
</html>
