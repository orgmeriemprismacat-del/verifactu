<?php
session_name("sessio_admin");
session_start();

$visualitzacio = "certificats";
$pagina = "missatges_personalitzats";
$grup = "secretaria";

if(isset($_SESSION['usuari']) && isset($_SESSION['contrasenya_encriptada']) && ($_SESSION['rol']=="admin"))
{
  	include './inc/firma.php';
  	include './inc/dades.php';

    // desplegable amb l'any actual sempre seleccionat i disponible el seguent
    $any_actual = date("Y");
    $any_seguent = $any_actual + 1;
    $any_anterior = $any_actual - 1;

    // busquem la data d'inici d'un curs de la propera edició
    $connexio = mysqli_connect('localhost',$usuari,$pw,$bbdd);

    if (mysqli_connect_errno())
    {
      echo "No es pot connectar: " . mysqli_connect_error() . "<br><br>Si continua, podts posar-te en contacte amb suport@prisma.cat. <br>Disculpa les molèsties.";
    }
    else
    {
      // descartem cursos pendents i anul·lats
      $result_data = mysqli_query ($connexio,"SELECT DISTINCT `DATA INICI` AS di, hores FROM cursos WHERE CURS NOT LIKE '%0%' AND DNI_TUTOR!='0' AND DNI_TUTOR!='1' AND `DATA FIN`<=CURRENT_DATE ORDER BY `DATA INICI` DESC LIMIT 1");

      $row_data = mysqli_fetch_array($result_data);

      $data_separada = explode("-",$row_data['di']);

      $proper_any = $data_separada[0];
      $proper_mes = $data_separada[1];
      $proper_hores = $row_data[hores];
    }
?>
<html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
  <!-- Required meta tags -->
  <meta content="text/html;" http-equiv="content-type" charset="utf-8">
	<!-- Responsive meta tag -->
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">

    <title>Intranet | Certificats</title>

    <!-- CSS Menu-->
  	<link rel="stylesheet" href="./css/estilo_back.css"/>
  	<!-- CSS General Intranet-->
  	<link rel="stylesheet" href="./css/estil_general.css"/>
  	<!-- Bootstrap CSS -->
  	<link rel="stylesheet" href="https://maxcdn.bootstrapcdn.com/bootstrap/3.3.7/css/bootstrap.min.css">

  	<!-- jQuery-->
  	<script src="https://ajax.googleapis.com/ajax/libs/jquery/3.3.1/jquery.min.js"></script>
  	<!-- Bootstrap JS -->
  	<script src="https://maxcdn.bootstrapcdn.com/bootstrap/3.3.7/js/bootstrap.min.js"></script>
  	<!-- AJAX-->
  	<script src="https://ajax.googleapis.com/ajax/libs/jqueryui/1.8.18/jquery-ui.min.js"></script>
  	<script src="https://ajax.googleapis.com/ajax/libs/jquery/1.7.2/jquery.min.js"></script>

  <script>
  	function comprovar()
  	{
  		if (document.cert.mesos.value!="Cap")
  			return(true);
  		else
  		{
  			alert("Falta seleccionar un camp!");
  			return(false);
  		}
  	}

  	function desmarcar(n)
  	{
  		for (i=1; i<=n; i++)
  			document.getElementById('aprovat'+i).checked = false;
  	}

  	function marcar(n)
  	{
  		for (i=1; i<=n; i++)
  			document.getElementById('aprovat'+i).checked = true;
  	}

  </script>

</head>

<body topmargin="0">
	<table align="center" style="min-width: 1100px;" id="main">
    <tr>
      <?php include './inc/menu_intranet.php'; ?>
    </tr>
    <tr>
        <td align="center">
            <div id="login">
                <div id="llegenda_curs" class="ge">
                  <?php include('./inc/menus/menu_missatges_personalitzats_secretaria.php'); ?>


                  <form name="correus" method="post" action="<?php echo $PHP_SELF ?>">
                        <div style="text-align:left; margin-left: 30px; font-size:14px">
                          <br />Selecciona l'any, el mes i les hores del curs que ha finalitzat:
                        &nbsp;
                        <select name="any" id="any" size="1">
                          <option value="<?php echo $any_anterior; ?>" <?php if ($proper_any == $any_anterior) { echo "selected"; } ?>><?php echo $any_anterior; ?></option>
                          <option value="<?php echo $any_actual; ?>" <?php if ($proper_any == $any_actual) { echo "selected"; } ?>><?php echo $any_actual; ?></option>
                          <option value="<?php echo $any_seguent; ?>" <?php if ($proper_any == $any_seguent) { echo "selected"; } ?>><?php echo $any_seguent; ?></option>
                        </select>
                        &nbsp;
                        <?php
                            $result_mesos = mysqli_query ($connexio,"SELECT nom, num FROM mesos ORDER BY id");
                          ?>

                          <select name="mesos" id="mesos" size="1">
                          <?php
                            for ($i=1; $i<=mysqli_num_rows($result_mesos); $i++)
                            {
                              $row_mesos = mysqli_fetch_array($result_mesos);
                            ?>
                              <option value="<?php echo $row_mesos['num']; ?>" <?php if ($proper_mes == $row_mesos['num']) { echo "selected"; } ?>><?php echo $row_mesos['nom']; ?></option>
                            <?php
                            }
                          ?>
                          </select>
                        <select name="hores" id="hores" size="1">
                          <option value="Cap" selected>-- Tria durada --</option>
                           <option value="30" <?php if ($proper_hores == 30) { echo "selected"; } ?>>30 hores</option>
                           <option value="40" <?php if ($proper_hores == 40) { echo "selected"; } ?>>40 hores</option>
                           <option value="60" <?php if ($proper_hores == 60) { echo "selected"; } ?>>60 hores</option>
                           <option value="100" <?php if ($proper_hores == 100) { echo "selected"; } ?>>100 hores</option>
                        </select>
                        &nbsp;
                        &nbsp;&nbsp;<input type="submit" name="buscar" class="botones" value="buscar" /><br /><br /><br />
                      </div>

							<?php

              if ($_POST['enviar']=="ENVIAR CORREUS")
							{
							?>
              <table class="table table-hover" id="taula_cursos" style="max-width: 1155px;">
                <thead class="thead-light">
                  <tr>
                    <th scope="col">CURS</th>
                    <th scope="col">CERTIFICAT</th>
                    <th scope="col" style="text-align: left">OBSERVACIONS</th>
                    <th scope="col">NOM</th>
                    <th scope="col">COGNOMS</th>
                    <th scope="col">CORREU</th>
                    <th scope="col">SELECCIONAR</th>
                  </tr>
                </thead>
                <tbody>
					<?php

               include ('./inc/dades.php');
               $connexio = mysqli_connect('localhost',$usuari,$pw,$bbdd);

               mysqli_set_charset ($connexio, "utf8");

               if (mysqli_connect_errno())
               {
                  echo "No es pot connectar: " . mysqli_connect_error() . "<br><br>Si continua, podeu posar-vos en contacte amb suport@prisma.cat. <br>Disculpeu les molèsties.";
               }
               else
               {
                  $result_param = mysqli_query ($connexio, "SELECT VALOR FROM params WHERE
                     TIPUS='autentificacioSecretaria' AND DATAI<=CURRENT_TIMESTAMP AND
                     (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)");
                  $row_param = mysqli_fetch_array($result_param);
                  $valor = $row_param["VALOR"];

                  $autentificacioSecretaria = explode('|',$valor);
                  $usernameSecre = $autentificacioSecretaria[0];
                  $passwordSecre = $autentificacioSecretaria[1];
                  $nameUserSecre = $autentificacioSecretaria[2];

                  // $usernameSecre = "suport.informatic@prisma.cat";
                  // $passwordSecre = "Girona05";
                  // $nameUserSecre = "Meriem";

                  require_once "MailSMTPComvive.php";

                  $nomFromHead = $nameUserSecre;
                  $correuFromHead = $usernameSecre;
                  $nomReplyHead = $nameUserSecre;
                  $correuReplyHead = $usernameSecre;

						for ($i=1;$i<$_POST[registros];$i++)
						{
							if (isset($_POST[aprovat."$i"]))
							{

								$valors_dades = explode('#',$_POST[dades."$i"]);

								$titol = str_replace("\'","'",$valors_dades[0]);
								$data = str_replace("\'","'",$valors_dades[2]);

								$subject = "PrisMa | Certificat curs ".$titol." (".$_POST[mes_triat]."/".$_POST[any_triat].")";
								$subjectCopiaResguard = "PrisMa | Certificat curs ".$titol." (".$_POST[mes_triat]."/".$_POST[any_triat].") ".date('d')."-".date('m')."-".date('Y')." ".date('H').":".date('i');								

								if (isset($_POST[adreca."$i"]))
								{

									$valors_adreca = explode('#',$_POST[adreca."$i"]);

									$adreca = strtr(strtoupper($valors_adreca[0]),"àèìòùáéíóúçñäëïöü","ÀÈÌÒÙÁÉÍÓÚÇÑÄËÏÖÜ");
									$adreca = str_replace("\'","'",$adreca);

									$cp = $valors_adreca[1];

									$poble = strtr(strtoupper($valors_adreca[2]),"àèìòùáéíóúçñäëïöü","ÀÈÌÒÙÁÉÍÓÚÇÑÄËÏÖÜ");
									$poble = str_replace("\'","'",$poble);
								}

								if ((strtoupper($_POST[certificat."$i"]) == "GTAF") || (strtoupper($_POST[certificat."$i"]) == "ALTA"))
								{
									$text = "<p><p align=justify>Us comuniquem que ja podeu consultar el vostre certificat de formaci&oacute; permanent del curs ".$titol." que va acabar el dia ".$data." a la p&agrave;gina de la XTEC clicant damunt la imatge seg&uuml;ent:</p>
									<p><a target=\"_blank\" href=\"https://aplicacions.ensenyament.gencat.cat/pls/e13_cert_pub/certificacio_formacio.menu_opcions\"><img src=\"http://www.prisma.cat/img_cursos/secretaria/consulta_certificat.jpg\" /></a></p>
									<p>Si no teniu un compte d'usuari XTEC o no recordeu les claus, podeu completar <a href=\"http://www.prisma.cat/formularis/certificats/formulari_cverificacio.php\" target=\"_blank\"><strong>aquest formulari</strong></a> i us enviarem un codi de verificaci&oacute; al correu electrònic <strong>".$valors_dades[4]."</strong> per descarregar el certificat.</p>";
								}
								else
								{
									$text = "<p align=justify>Us comuniquem que ja us hem enviat el certificat del curs <strong>".$titol."</strong> que va acabar el dia ".$data." a l'adreça que ens v&agrave;reu proporcionar en el moment de fer la inscripci&oacute;:</p>
                           <div style='background-color:#e8ecf5;border:1px solid #d7deee;border-radius:2px;padding:5px 25px;margin-bottom:20px'>
				                    <p>".$adreca."</p>
                                <p>".$cp." - ".$poble."</p>
                           </div>
									<p>Si hi ha algun error en l'adre&ccedil;a o b&eacute; no el rebeu en el temps d'una setmana aproximadament, poseu-vos en contacte amb <strong>secretaria@prisma.cat</strong> a través del correu electrònic <strong>".$valors_dades[4]."</strong>.</p>";
								}

								$message = "<p>Benvolgut/da ".$valors_dades[3].",</p>"

								.$text.

								"<p>Salutacions ben cordials,</p>";
							?>
							<tr>
								<td>&nbsp;</td>
								<td><?php echo($_POST[certificat."$i"]); ?></td>
								<td  style="text-align: left;">&nbsp;</td>
								<td><?php echo($valors_dades[3]); ?></td>
								<td>&nbsp;</td>
								<td><?php echo($valors_dades[4]); ?></td>

								<?php
								// sleep(3);

                        $nomTo = $nameUserSecre;
                        $correuTo = "resguard.secretaria@prisma.cat";

                        $mailSecre = new MailSMTP($usernameSecre, $passwordSecre, $nomFromHead, $correuFromHead,
                                                $nomReplyHead, $correuReplyHead, $nomTo, $correuTo,
                                                $subjectCopiaResguard, $message, $firma, $departament);

                        $nomTo = $valors_dades[3];
                        $correuTo = $valors_dades[4];

                        $mailAlumne = new MailSMTP($usernameSecre, $passwordSecre, $nomFromHead, $correuFromHead,
                                                $nomReplyHead, $correuReplyHead, $nomTo, $correuTo,
                                                $subject, $message, $firma, $departament);

								if ( $mailAlumne )
								{
									echo "<td style=\"width:80px\">Enviat</td>";
									// actualitzem la taula inscripcions amb els correus enviats
                           $result_up = mysqli_query($connexio, "UPDATE inscripcions SET correu_info_certificat=1 WHERE ID=".$_POST[ident."$i"]."") or die(mysqli_error());
								}
								else
								{
									echo "<td>No enviat</td>";
                        }
		               }

							?>

							</tr>

						  <?php
                 }
					}
				}
				else if ($_POST['buscar']=="buscar")
				{
                include ('./inc/dades.php');

                $connexio = mysqli_connect('localhost',$usuari,$pw,$bbdd);

								mysqli_set_charset ($connexio, "utf8");

								if (mysqli_connect_errno())
								{
									echo "No es pot connectar: " . mysqli_connect_error() . "<br><br>Si continua, podeu posar-vos en contacte amb suport@prisma.cat. <br>Disculpeu les molèsties.";
								}
								else
								{
									// buscamos alumnos matriculados en el mes seleccionado
									if ($_POST[hores] == "30") // cursos 30 hores
										$sql = "SELECT cursos.CURS as CODI, `NOM CURS` as TITOL, Data_llarga_Fin as DATA, CERTIFICAT, `OBS CERT` AS OBS, ID, NOM, COGNOMS, CORREU, ADRECA, Codi_Postal, Poblacio, A_PAGAR, PAGAMENT FROM inscripcions, cursos WHERE `INSC CURS`='1' AND cursos.ANY=".$_POST[any]." AND cursos.MES='".$_POST[mesos]."' AND (HORES=30) AND cursos.CURS NOT LIKE '%0%' AND ((UPPER(CERTIFICAT) = 'GTAF') OR (UPPER(CERTIFICAT) = 'ALTA')) AND correu_info_certificat=0 AND inscripcions.CURS=cursos.CURS AND inscripcions.MES=cursos.MES AND inscripcions.Grup=cursos.AULA AND inscripcions.ANY=cursos.ANY ORDER BY inscripcions.CURS, COGNOMS";
									else if ($_POST[hores] !="40") // cursos 60 hores i 100 hores
										$sql = "SELECT cursos.CURS as CODI, `NOM CURS` as TITOL, Data_llarga_Fin as DATA, CERTIFICAT, `OBS CERT` AS OBS, ID, NOM, COGNOMS, CORREU, ADRECA, Codi_Postal, Poblacio, A_PAGAR, PAGAMENT FROM inscripcions, cursos WHERE `INSC CURS`='1' AND cursos.ANY=".$_POST[any]." AND cursos.MES='".$_POST[mesos]."' AND HORES=".$_POST[hores]." AND cursos.CURS NOT LIKE '%0%' AND ((UPPER(CERTIFICAT) = 'GTAF') OR (UPPER(CERTIFICAT) = 'ALTA')) AND correu_info_certificat=0 AND inscripcions.CURS=cursos.CURS AND inscripcions.MES=cursos.MES AND inscripcions.Grup=cursos.AULA AND inscripcions.ANY=cursos.ANY ORDER BY inscripcions.CURS, COGNOMS";
									else // cursos 40 hores finalitzen el mateix dia
										$sql = "SELECT cursos.CURS as CODI, `NOM CURS` as TITOL, Data_llarga_Fin as DATA, CERTIFICAT, `OBS CERT` AS OBS, ID, NOM, COGNOMS, CORREU, ADRECA, Codi_Postal, Poblacio, A_PAGAR, PAGAMENT FROM inscripcions, cursos WHERE `INSC CURS`='1' AND cursos.ANY=".$_POST[any]." AND cursos.MES='".$_POST[mesos]."' AND (HORES=40) AND cursos.CURS NOT LIKE '%0%' AND ((UPPER(CERTIFICAT) = 'GTAF') OR (UPPER(CERTIFICAT) = 'ALTA')) AND correu_info_certificat=0 AND inscripcions.CURS=cursos.CURS AND inscripcions.MES=cursos.MES AND inscripcions.Grup=cursos.AULA AND inscripcions.ANY=cursos.ANY ORDER BY inscripcions.CURS, COGNOMS";

									$result = mysqli_query ($connexio,$sql);

									if(mysqli_num_rows($result)>0)
									{
										?>
                    <table class="table table-hover" id="taula_cursos" style="max-width: 1155px;">
                      <thead class="thead-light">
                        <tr>
                          <th scope="col">CURS</th>
                          <th scope="col">CERTIFICAT</th>
                          <th scope="col" style="text-align: left">OBSERVACIONS</th>
                          <th scope="col">NOM</th>
                          <th scope="col">COGNOMS</th>
                          <th scope="col">CORREU</th>
                          <th scope="col">SELECCIONAR</th>
                        </tr>
                      </thead>
                      <tbody>
                        <?php
                          $i=1;
                            while ($row = mysqli_fetch_array($result))
                            {
                              // mostrem les dades

                              $dades = $row['TITOL']."#".$row['CODI']."#".$row['DATA']."#".$row['NOM']."#".$row['CORREU'];

                              ?>

                              <input type="hidden" name="<?php echo "dades".$i ?>" value="<?php echo($dades); ?>" />

                               <?php if ((strtoupper($row['CERTIFICAT']) != "GTAF") || (strtoupper($row['CERTIFICAT']) != "ALTA"))
                               {
                                 $adre = $row['ADRECA']."#".$row['Codi_Postal']."#".$row['Poblacio'];
                                 ?>
                                 <input type="hidden" name="<?php echo "adreca".$i ?>" value="<?php echo($adre); ?>" />
                                 <?php
                               }
                               ?>
                               <input type="hidden" name="<?php echo "certificat".$i ?>" value="<?php echo($row['CERTIFICAT']); ?>"  />
                               <input type="hidden" name="<?php echo "ident".$i ?>" value="<?php echo($row['ID']); ?>"  />

                               <?php if ($row['A_PAGAR']-$row['PAGAMENT']>0) { echo "<tr style=color:#FF0000>"; } else { echo "<tr>"; }?>
                                 	<td><?php echo($row['CODI']); ?></td>
                                  <td><?php echo($row['CERTIFICAT']); ?></td>
                                  <td style="text-align: left"><?php echo($row['OBS']); ?></td>
                                  <td><?php echo($row['NOM']); ?></td>
                                  <td><?php echo($row['COGNOMS']); ?></td>
                                  <td><?php echo($row['CORREU']); ?></td>
                                  <td>
                                    <?php if ($row['A_PAGAR']-$row['PAGAMENT']<=0) { ?>
                                      <input type="checkbox" id="<?php echo "aprovat".$i ?>" name="<?php echo "aprovat".$i ?>" checked="checked" /><?php } ?>
                                  </td>
                                </tr>
                                <?php
                                $i++;
			                    }
                          // hay $i - 1 registros
                          echo "<input type=hidden name=registros value=".$i." />";
                          ?>
                        </tbody>
                        </table>
                        <input type="hidden" name="any_triat" value="<?php echo($_POST[any]); ?>"  />
                        <input type="hidden" name="mes_triat" value="<?php echo($_POST[mesos]); ?>"  />

                        <div style="width:910px">
                          <div align="left"  style="padding-top:20px; padding-bottom:20px;">Nombre de registres trobats: <?php echo $i-1 ?></div>
                          <div align="right"  style="padding-top:20px; padding-bottom:20px;"><input type="button" name="mar" class="botones2" value="MARCAR TOTS" onClick="marcar(<?php echo $i-1 ?>)"/><input type="button" name="des" class="botones2" value="DESMARCAR TOTS" onClick="desmarcar(<?php echo $i-1 ?>)" style="margin-left:20px"/></div>
                       </div>
                      <div style="width:910px">
                        <div align="right"  style="padding-top:20px; padding-bottom:20px;"><input type="submit" name="enviar" class="botones" value="ENVIAR CORREUS"/></div>
                     </div>
                     <?php
									}
									else {
                    	?>
                      <div style="width:1155px">
                        <div align="center"  style="padding-top:20px; padding-bottom:20px;">No hi ha cap certificat generat per a aquest curs.</div>

                      </div>
                      <?php
                  }

                                }
							}

							?>

                        </form>
                    </div>
                </div>
            </td>
        </tr>
	</table>
</body>
</html>

<?php
}
else
{
	header("Location: acces.php");
	exit;
}
?>
