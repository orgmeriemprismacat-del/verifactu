<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "https://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="https://www.w3.org/1999/xhtml">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<meta name="google" value="notranslate" />
<title>Subscripció al butlletí electrònic de PrisMa</title>
<link rel="stylesheet" href="./css/estils.css"/>
<style>
	
	.comprova{ display: none; }

</style>

<?php

function dameURL()
{
	$url="https://".$_SERVER['HTTP_HOST'].":".$_SERVER['SERVER_PORT'].$_SERVER['REQUEST_URI'];
	return $url;
}

$cadena = dameURL();
$tall = explode('=', $cadena);
$correu = $tall[1];
$correu = strtolower($correu);	
?>

</head>

<body>
    <div id="tot">
        <div>
            <a href="https://www.prisma.cat" title="Anar a www.prisma.cat" name="Anar a www.prisma.cat" target="_blank"><img src="https://www.prisma.cat/img/banner_prisma.jpg" border="0" alt="PrisMa" title="PrisMa"/></a>
        </div>
        <div id="cos_presentacio"> <br /><br /> 

		<?php
            // ens connectem a la bbdd
            $connexio = mysqli_connect('localhost','suport','1324GiRoNa','gestio');
            if (mysqli_connect_errno())
            {
                echo "No es pot connectar: " . mysqli_connect_error() . "<br><br>Si continua, pots posar-te en contacte amb suport@prisma.cat. <br>Disculpa les molèsties.";
            }
            mysqli_set_charset($connexio, "utf8");
        
            // comprovem si existeix aquest correu a la taula mailing
            $result = mysqli_query ($connexio, "SELECT mail FROM mailing_centres WHERE mail = '".$correu."'");
        
            if (mysqli_num_rows($result)>0) // ja existeix al llistat de mailing_centres
            {
            ?>
                <p style="text-align:center; font-family: Myriad Pro, Verdana, Arial, Helvetica, sans-serif; color:#636363;">L'adreça <strong><?php echo $correu; ?></strong> ja consta subscrita al nostre butlletí electrònic.</p>
                <p style="text-align:center;font-family:  Myriad Pro, Verdana, Arial, Helvetica, sans-serif; color:#636363;">Si no esteu rebent els correus de PrisMa, podeu posar-vos en contacte amb nosaltres a través del correu atencio.usuari@prisma.cat.</p>
                <p style="text-align:center;font-family:  Myriad Pro, Verdana, Arial, Helvetica, sans-serif; color:#636363;">Gràcies.</p>
                <p style="text-align:center; font-family: Myriad Pro, Verdana, Arial, Helvetica, sans-serif; color:#636363;"><a href="https://www.prisma.cat/" target="_blank">www.prisma.cat</a></p>
            <?php 
            }
            else // mail nou
            {
				if (!empty($correu)) {
					// dades mail per a atenció a l'usuari							
					$to1 = "atencio.usuari@prisma.cat";                           
					$subject1 = "Afegir nou subscriptor centre";
					$message1 = "<p>".$correu."</p>";
				
					$headers1  = "MIME-Version: 1.0\r\n";
					$headers1 .= "Content-type: text/html; charset=UTF-8\r\n"; 
					$headers1 .= "From: <atencio.usuari@prisma.cat>\nReply-To: $correu;";
					
					 // dades mail per al subscriptor							
					$to2 = $correu;           
					$subject2 = "Confirmació subscripció butlletí PrisMa";
					$message2 = "<p>Hola,</p><p>Et confirmem que hem afegit l'adreça ".$correu." al nostre butlletí electrònic.</p><p>Gr&agrave;cies per confiar en PrisMa!</p>
					
					<p>Salutacions ben cordials,</p>
				<p>Equip PrisMa<br>
				Departament d'Atenci&oacute; a l'Usuari<br>
				Associaci&oacute; per al Desenvolupament Infantil i Familiar PrisMa<br>
				Pl. Poeta Marquina 5, 1r 1a - 17002 Girona<br>
				972 21 75 65 - 678 12 36 87 - www.prisma.cat<br>
				
	<div style=padding-top:3px><a title=Facebook name=Facebook href=\"https://www.facebook.com/PrisMaFormacio\" target=_blank><img border=0 width=22 height=22 src=\"https://www.prisma.cat/imatges/facebook_firma.png\"></a>&nbsp;<a title=Twitter name=Twitter href=\"https://twitter.com/PrisMaFormacio\" target=_blank><img border=0 width=22 height=22 src=\"https://www.prisma.cat/imatges/twitter_firma.png\"></a>&nbsp;<a title=\"Instagram\" name=\"Instagram\" href=\"https://www.instagram.com/prisma.formacio\" target=_blank><img border=0 width=22 height=22 src=\"https://www.prisma.cat/imatges/instagram_firma.png\"></a>&nbsp;<a title=YouTube name=YouTube href=\"https://www.youtube.com/channel/UCy5M8DYXgHm5IjI4MIUCXqg\" target=_blank><img border=0 width=22 height=22 src=\"https://www.prisma.cat/imatges/youtube_firma.png\"></a></div>
	<p align=justify style=font-size:9px; color:#3f3f3f>Aquest missatge es dirigeix exclusivament al seu destinatari. D’acord amb la normativa vigent en el Reglament Europeu de Protecci&oacute; de Dades 2016/679 dins de tota la Uni&oacute; Europea (RGPD) i en la  Llei Orgànica 15/1999 de Protecci&oacute; de Dades de Caràcter Personal (LOPD), us informem que les vostres adreces electròniques estan incorporades al nostre fitxer amb la finalitat d'informar-vos dels nostres cursos i serveis mitjançant el correu electrònic. En qualsevol moment podeu donar-vos de baixa del nostre butlletí electrònic, així com exercir els vostres drets d'acc&eacute;s, rectificaci&oacute;, cancel&middot;laci&oacute; i oposici&oacute;, en els termes establerts legalment, escrivint a l'Associaci&oacute; per al Desenvolupament Infantil i Familiar PrisMa a la pl. Poeta Marquina núm. 5, 1r 1a, 17002 Girona, o b&eacute; a atencio.usuari@prisma.cat. Consulta l’<a href=\"https://www.prisma.cat/avis-legal\" target=\"_blank\">Avís legal</a> per a m&eacute;s informaci&oacute;.</p>";
                
                    $headers2  = "MIME-Version: 1.0\r\n";
                    $headers2 .= "Content-type: text/html; charset=UTF-8\r\n"; 
                    $headers2 .= "From: <atencio.usuari@prisma.cat>\nReply-To: <atencio.usuari@prisma.cat>";
                
                    mail($to1, $subject1, $message1, $headers1);	
                    mail($to2, $subject2, $message2, $headers2);	
			
					mysqli_query($connexio,"INSERT INTO mailing_centres (mail) VALUES ('".$correu."')");
					mysqli_query($connexio,"UPDATE subscriptors SET correu='".$correu."', confirmat=1, data=CURRENT_DATE WHERE correu='".$correu."' ORDER BY data DESC LIMIT 1");
            
            ?>
                <p style="text-align:center; font-family: Myriad Pro, Verdana, Arial, Helvetica, sans-serif; color:#636363;">Et confirmem que hem afegit l'adreça <strong><?php echo $correu; ?></strong> al nostre butlletí electrònic.</p>
                <p style="text-align:center;font-family:  Myriad Pro, Verdana, Arial, Helvetica, sans-serif; color:#636363;">Gràcies per confiar en PrisMa!</p>
                <p style="text-align:center; font-family: Myriad Pro, Verdana, Arial, Helvetica, sans-serif; color:#636363;"><a href="https://www.prisma.cat/" target="_blank">www.prisma.cat</a></p>
            <?php 
				}
				else
				{
				?>
					<p style="text-align:center; font-family: Myriad Pro, Verdana, Arial, Helvetica, sans-serif; color:#636363;">Hi ha hagut un error. L'adreça electrònica no pot estar buida.</p>
                <p style="text-align:center;font-family:  Myriad Pro, Verdana, Arial, Helvetica, sans-serif; color:#636363;">Torna a clicar l'enllaç enviat i si no funciona, pots posar-te en contacte amb atencio.usuari@prisma.cat.</p>
                <p style="text-align:center; font-family: Myriad Pro, Verdana, Arial, Helvetica, sans-serif; color:#636363;"><a href="https://www.prisma.cat/" target="_blank">www.prisma.cat</a></p>
				<?php
                }
            }
            ?>
	    </div>
    </div>    	
</body>
</html>
