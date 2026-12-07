<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<meta name="google" value="notranslate" />
<title>Subscripció al butlletí electrònic de PrisMa</title>
<link rel="stylesheet" href="./css/estils.css"/>
<script language="Javascript" src="./validacions.js"></script> 
<style>
	.privat
	{
		font-size: 11px;
		text-align:justify;
	}
	
	.comprova{ display: none; }

</style>

</head>

<body>
	<div id="tot">
        <div>
            <a href="https://www.prisma.cat" title="Anar a www.prisma.cat" name="Anar a www.prisma.cat" target="_blank"><img src="https://www.prisma.cat/img/banner_prisma.jpg" border="0" alt="PrisMa" title="PrisMa"/></a>
        </div>
        <div id="cos_presentacio"> <br /><br />

	<?php  
	if ($_POST['submit'] != "Subscriu-t'hi!")
	{
	?>
    	<form name="alta" action="<?php echo $PHP_SELF ?>" method="post" onSubmit="return comprovar()">
    		<p>Si vols que el teu centre educatiu estigui al dia dels nostres cursos i serveis, introdueix el correu electrònic del centre a continuació:</p>
            <p align="center"><input type="text" name="correu" placeholder="Correu electrònic" maxlength="200" /></p>
    
    		<label for="verif" class="comprova">Si veus això, no omplis el camp!</label>
            <input name="comprova" class="comprova" />
    
            <div class="boto" align="center"><input type="submit" name="submit" value="Subscriu-t'hi!"/></div>

		</form>
	
    	<p class="privat" style="font-family:Arial, Helvetica, sans-serif"><br /><strong>Política de privacitat</strong><br>
       En compliment del que estableixen la <em>Llei orgànica 15/1999, de 13 de desembre, sobre Protecció de Dades de Caràcter Personal</em> i el <em>Reial Decret</em> que aprova el <em>Reglament de desenvolupament de la Llei Orgànica de Protecció de Dades de Caràcter Personal</em>, t’informem que el teu correu electrònic recollit per mitjà d’aquest formulari quedarà incorporat al fitxer de l’Associació per al Desenvolupament Infantil i Familiar PrisMa (responsable de protecció de dades) i serà tractat per informar dels nostres cursos i serveis. Tanmateix, et recordem que pots exercir els teus drets d’accés, rectificació, cancel·lació i oposició escrivint a l'Associació per al Desenvolupament Infantil i Familiar PrisMa al c. Santa Eugènia, 102, esc. D, entl. 2a, 17006 Girona, o bé a atencio.usuari@formacio.prisma.cat.<br />Consulta l’<a href="https://www.prisma.cat/avis-legal" target="_blank">Avís legal</a> per a més informació.</p>
<?php
	}
	else
	{
		if ($_POST['comprova'] != "") {
			// Es un SPAMbot
			exit();
		}
		else {
			$correu = $_POST['correu'];
			$correu = ltrim($correu, " ");
			$correu = rtrim($correu, " ");
			$correu = strtolower($correu);
		
			// ens connectem a la bbdd
			$connexio = mysqli_connect('localhost','suport','1324GiRoNa','gestio');
			if (mysqli_connect_errno())
			{
				echo "No es pot connectar: " . mysqli_connect_error() . "<br><br>Si continua, pots posar-te en contacte amb suport@prisma.cat. <br>Disculpa les molèsties.";
			}
			mysqli_set_charset($connexio, "utf8");
		
			// afegim sol·licitud de subscripció
			$result = mysqli_query ($connexio, "INSERT INTO subscriptors (correu, data) VALUES ('".$correu."', CURRENT_DATE)");
		
		   // dades mail per a secretaria							
			$to1 = "atencio.usuari@formacio.prisma.cat";                           
			$subject1 = "Sol·licitud de subscripció - centres";
			$message1 = "<p>".$correu."</p>";
		
			$headers1  = "MIME-Version: 1.0\r\n";
			$headers1 .= "Content-type: text/html; charset=UTF-8\r\n"; 
			$headers1 .= "From: <atencio.usuari@formacio.prisma.cat>\nReply-To: ".$correu.";";
			
			 // dades mail per al subscriptor							
			$to2 = $correu;                           
			$subject2 = "Confirmació subscripció butlletí PrisMa";
			$message2 = "<p>Hola,</p>
			<p>Hem rebut una sol&middot;licitud de subscripció al nostre butlletí electrònic per a l'adreça de correu electrònic <strong>".$correu."</strong>.</p>
			<p>Pots confirmar-la <a href=https://www.prisma.cat/mailing/subscripcio-centre.php?mail=".$correu." target=_blank>fent clic aquí</a> o bé visitant l'enllaç https://www.prisma.cat/mailing/subscripcio-centre.php?mail=".$correu.".</p>
			<p>Si la subscripció no va adreçada a tu, simplement ignora aquest missatge.</p>
			
			<p>Gràcies,</p>
	<p>Equip PrisMa<br>
	Departament d'Atenci&oacute; a l'Usuari<br>
	Associaci&oacute; per al Desenvolupament Infantil i Familiar PrisMa<br>
	C. Santa Eugènia, 102, esc. D, entl. 2a, 17006 Girona<br>
	972 21 75 65 - 678 12 36 87 - www.prisma.cat<br>
	
	<div style=padding-top:3px><a title=Facebook name=Facebook href=\"https://www.facebook.com/PrisMaFormacio\" target=_blank><img border=0 width=22 height=22 src=\"https://www.prisma.cat/imatges/facebook_firma.png\"></a>&nbsp;<a title=Twitter name=Twitter href=\"https://twitter.com/PrisMaFormacio\" target=_blank><img border=0 width=22 height=22 src=\"https://www.prisma.cat/imatges/twitter_firma.png\"></a>&nbsp;<a title=\"Instagram\" name=\"Instagram\" href=\"https://www.instagram.com/prisma.educacio\" target=_blank><img border=0 width=22 height=22 src=\"https://www.prisma.cat/imatges/instagram_firma.png\"></a>&nbsp;<a title=YouTube name=YouTube href=\"https://www.youtube.com/channel/UCy5M8DYXgHm5IjI4MIUCXqg\" target=_blank><img border=0 width=22 height=22 src=\"https://www.prisma.cat/imatges/youtube_firma.png\"></a></div>
	<p align=justify style=font-size:9px; color:#3f3f3f>Aquest missatge es dirigeix exclusivament al seu destinatari. D’acord amb la normativa vigent en el Reglament Europeu de Protecci&oacute; de Dades 2016/679 dins de tota la Uni&oacute; Europea (RGPD) i en la  Llei Orgànica 15/1999 de Protecci&oacute; de Dades de Caràcter Personal (LOPD), us informem que les vostres adreces electròniques estan incorporades al nostre fitxer amb la finalitat d'informar-vos dels nostres cursos i serveis mitjançant el correu electrònic. En qualsevol moment podeu donar-vos de baixa del nostre butlletí electrònic, així com exercir els vostres drets d'acc&eacute;s, rectificaci&oacute;, cancel&middot;laci&oacute; i oposici&oacute;, en els termes establerts legalment, escrivint a l'Associaci&oacute; per al Desenvolupament Infantil i Familiar PrisMa al c. Santa Eugènia, 102, esc. D, entl. 2a, 17006 Girona, o b&eacute; a atencio.usuari@formacio.prisma.cat. Consulta l’<a href=\"https://www.prisma.cat/avis-legal\" target=\"_blank\">Avís legal</a> per a m&eacute;s informaci&oacute;.</p>";
		
			$headers2  = "MIME-Version: 1.0\r\n";
			$headers2 .= "Content-type: text/html; charset=UTF-8\r\n"; 
			$headers2 .= "From: <atencio.usuari@formacio.prisma.cat>\nReply-To: <atencio.usuari@formacio.prisma.cat>";
		
			mail($to1, $subject1, $message1, $headers1);	
			mail($to2, $subject2, $message2, $headers2);	
	?>

        	<p style="text-align:center; font-family: Myriad Pro, Verdana, Arial, Helvetica, sans-serif; color:#636363;">Has subscrit l'adreça electrònica del teu centre educatiu al nostre butlletí electrònic. En breu rebràs un missatge de confirmació al correu electrònic <strong><?php echo $correu; ?></strong>. Si el missatge no arriba en 15 minuts, revisa la carpeta de correu brossa.</p>
            
            <p style="text-align:center; font-family: Myriad Pro, Verdana, Arial, Helvetica, sans-serif; color:#636363;">Gràcies per confiar en PrisMa!</p>
            <p style="text-align:center; font-family: Myriad Pro, Verdana, Arial, Helvetica, sans-serif; color:#636363;"><a href="https://www.prisma.cat/" target="_blank">www.prisma.cat</a></p>
            
       <?php
	   		}
	   }
	   ?>     
        </div>
   	</div>    	
</body>
</html>
