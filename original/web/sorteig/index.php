<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "https://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="https://www.w3.org/1999/xhtml">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<meta name="google" value="notranslate" />
<title>Participació sorteig de PrisMa</title>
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
$codi_sorteig = "";
    
?>

</head>

<body>
    <div id="tot">
        <div>
            <a href="https://www.prisma.cat" title="Anar a www.prisma.cat" name="Anar a www.prisma.cat" target="_blank"><img src="https://www.prisma.cat/img/banner_prisma.jpg" border="0" alt="PrisMa" title="PrisMa"/></a>
        </div>
        <div id="cos_presentacio"> <br /><br /> 

		<?php
		
		$data_limit = "1706050799"; // 23/1/2024 23:59:59
		$now = time();
		
		if ($now > $data_limit) {			
			echo "<p>T'informem que aquest sorteig ja està tancat.</p><p>Si vols, pots consultar la pàgina de sortejos: <a href='https://www.prisma.cat/sortejos' target='_blank'>https://www.prisma.cat/sortejos</a></p>";
		}
		else
		{		
            // ens connectem a la bbdd
            $connexio = mysqli_connect('localhost','suport','1324GiRoNa','gestio');
            if (mysqli_connect_errno())
            {
                echo "No es pot connectar: " . mysqli_connect_error() . "<br><br>Si continua, pots posar-te en contacte amb suport@prisma.cat. <br>Disculpa les molèsties.";
            }
            mysqli_set_charset($connexio, "utf8");
            
            // comprovem si és subscriptor al mailing
            $result_m = mysqli_query ($connexio, "SELECT mail FROM mailing WHERE mail = '".$correu."'");
            
            if (mysqli_num_rows($result_m)==1) { // és subscriptor
                        
                // comprovem si existeix aquest correu a la taula sortejos
                $result_m = mysqli_query ($connexio, "SELECT MAIL FROM sortejos WHERE MAIL = '".$correu."' AND NOM = 'SUBSCRIPTORS-01-2023'");

                if (mysqli_num_rows($result_m)>0) // ja ha participat
                {
                ?>
                    <p>Hola! T'informem que ja has participat amb l'adreça <strong><?php echo $correu; ?></strong>.</p>
                    <p>Si no trobes el teu codi de participació al sorteig, pots posar-te en contacte amb nosaltres a través del correu atencio.usuari@prisma.cat.</p>
                    <p>Gràcies.</p>
                    <p><a href="https://www.prisma.cat/" target="_blank">www.prisma.cat</a></p>
                <?php 
                }
                else // nova participació
                {
                    // agafem l'última id per calcular el codi de sorteig següent
                    $result_c = mysqli_query ($connexio, "SELECT ID FROM sortejos ORDER BY ID DESC LIMIT 1");

                    if (mysqli_num_rows($result_c)==0) // no hi ha cap participació encara 
                        $codi_sorteig = 'SUBS#678';
                    else {
                        $row_c = mysqli_fetch_row($result_c);
                        $num = $row_c[0] + 678;
                        $codi_sorteig = 'SUBS#'.$num;
                    }

                    if (!empty($correu)) {
                        // dades mail per a atenció a l'usuari							
                        $to1 = "atencio.usuari@prisma.cat";                           
                        $subject1 = "Codi de sorteig assignat!";
                        $message1 = "<p>".$correu."</p><p>".$codi_sorteig."</p>";

                        $headers1  = "MIME-Version: 1.0\r\n";
                        $headers1 .= "Content-type: text/html; charset=UTF-8\r\n"; 
                        $headers1 .= "From: <atencio.usuari@prisma.cat>\nReply-To: $correu;";

                         // dades mail per al subscriptor							
                        $to2 = $correu;           
                        $subject2 = "Codi de sorteig assignat!";
                        $message2 = "<p>Hola,</p><p>Aquest és el codi assignat per participar en el sorteig per als subscriptors del nostre butlletí electrònic:</p><p style='font-size:15px'><strong>".$codi_sorteig."</strong></p><p>Molta sort!</p>

                    <p>Equip PrisMa<br>
                    Departament d'Atenci&oacute; a l'Usuari<br>
                    Associaci&oacute; per al Desenvolupament Infantil i Familiar PrisMa<br>
                    C. Santa Eugènia, 102, esc. D, entl. 2a, 17006 Girona<br>
                    972 21 75 65 - 678 12 36 87 - www.prisma.cat<br>

        <div style=padding-top:3px><a title=Facebook name=Facebook href=\"https://www.facebook.com/PrisMaFormacio\" target=_blank><img border=0 width=22 height=22 src=\"https://www.prisma.cat/imatges/facebook_firma.png\"></a>&nbsp;<a title=Twitter name=Twitter href=\"https://twitter.com/PrisMaFormacio\" target=_blank><img border=0 width=22 height=22 src=\"https://www.prisma.cat/imatges/twitter_firma.png\"></a>&nbsp;<a title=\"Instagram\" name=\"Instagram\" href=\"https://www.instagram.com/prisma.educacio\" target=_blank><img border=0 width=22 height=22 src=\"https://www.prisma.cat/imatges/instagram_firma.png\"></a>&nbsp;<a title=YouTube name=YouTube href=\"https://www.youtube.com/channel/UCy5M8DYXgHm5IjI4MIUCXqg\" target=_blank><img border=0 width=22 height=22 src=\"https://www.prisma.cat/imatges/youtube_firma.png\"></a></div>
        <p align=justify style=font-size:9px; color:#3f3f3f>Aquest missatge es dirigeix exclusivament al seu destinatari. D’acord amb la normativa vigent en el Reglament Europeu de Protecci&oacute; de Dades 2016/679 dins de tota la Uni&oacute; Europea (RGPD) i en la  Llei Orgànica 15/1999 de Protecci&oacute; de Dades de Caràcter Personal (LOPD), us informem que les vostres adreces electròniques estan incorporades al nostre fitxer amb la finalitat d'informar-vos dels nostres cursos i serveis mitjançant el correu electrònic. En qualsevol moment podeu donar-vos de baixa del nostre butlletí electrònic, així com exercir els vostres drets d'acc&eacute;s, rectificaci&oacute;, cancel&middot;laci&oacute; i oposici&oacute;, en els termes establerts legalment, escrivint a l'Associaci&oacute; per al Desenvolupament Infantil i Familiar PrisMa al c. Santa Eugènia, 102, esc. D, entl. 2a, 17006 Girona, o b&eacute; a atencio.usuari@prisma.cat. Consulta l’<a href=\"https://www.prisma.cat/avis-legal\" target=\"_blank\">Avís legal</a> per a m&eacute;s informaci&oacute;.</p>";

                        $headers2  = "MIME-Version: 1.0\r\n";
                        $headers2 .= "Content-type: text/html; charset=UTF-8\r\n"; 
                        $headers2 .= "From: <atencio.usuari@prisma.cat>\nReply-To: <atencio.usuari@prisma.cat>";

                        mail($to1, $subject1, $message1, $headers1);	
                        mail($to2, $subject2, $message2, $headers2);	

                        mysqli_query($connexio,"INSERT INTO sortejos (MAIL, CODI_PARTICIPACIO,DATA,NOM) VALUES ('".$correu."','".$codi_sorteig."',CURRENT_DATE,'SUBSCRIPTORS-01-2023')");

                ?>
                    <p>Et confirmem que hem rebut la teva participació en el sorteig per als subscriptors del nostre butlletí electrònic. El teu codi per participar-hi és: <strong><?php echo $codi_sorteig; ?></strong>. Te l'hem enviat per correu electrònic.</p>
                    <p>Molta sort!</p>
                    <p><a href="https://www.prisma.cat/" target="_blank">www.prisma.cat</a></p>
                <?php 
                    }
                    else
                    {
                    ?>
                        <p>Hi ha hagut un error.</p>
                        <p>Torna a clicar sobre el botó del correu enviat i si no funciona, pots posar-te en contacte amb atencio.usuari@prisma.cat.</p>
                        <p><a href="https://www.prisma.cat/" target="_blank">www.prisma.cat</a></p>
                    <?php
                    }
                }
            }
            else {
                ?>
                <p>Hola! T'informem que per participar en aquest sorteig has de tenir una <strong>subscripció activa al nostre butlletí electrònic</strong>.</p>
                <p>Si t'hi vols subscriure, pots fer-ho a través d'<a href="https://www.prisma.cat/mailing/nou.php" target="_blank">aquest enllaç</a>.</p>
                <p>I si ja hi estàs subscrit i s'ha produït algun un error, posa't en contacte amb nosaltres a través del correu atencio.usuari@prisma.cat.</p>
                <p>Gràcies.</p>
                <p><a href="https://www.prisma.cat/" target="_blank">www.prisma.cat</a></p>                
            <?php 
            }    
		}           
            ?>
	    </div>
    </div>    	
</body>
</html>
