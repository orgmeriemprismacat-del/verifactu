<?php
	
	// obtenim el correu electrònic a través de la URL
	$correu_centre = $_GET['mail'];
	$correu_centre = str_replace("\\","",$correu_centre);
	$correu_centre = str_replace("'","",$correu_centre);
	
	
	// ens enviem una còpia al correu
	
	$to = "atencio.usuari@prisma.cat";
	
	$subject = "Afegir adreça centre mailing";
	
	$message = $correu_centre;
	
	$headers  = "MIME-Version: 1.0\r\n";
	$headers .= "Content-type: text/html; charset=UTF-8\r\n";
	$headers .= "From: Atenció Usuari PrisMa <atencio.usuari@prisma.cat>\nReply-To: atencio.usuari@prisma.cat\nBcc: atencio.usuari@prisma.cat";

	mail($to, $subject, $message, $headers);
		
	//obrim el fitxer dels correus subscrits per afegir el nou mail
	// a: Abre el archivo para sólo escritura. La escritura comenzará al final del archivo sin eliminar el contenido previo existente. Si el fichero no existe se intenta crear.
	$filename = "centres.txt";	
	$llistat = fopen($filename, "a");
	
	if ($llistat==NULL) 
	{
		echo "Hi ha hagut un problema en afegir el teu correu. Torna-ho a intentar més tard. Disculpa les molèsties";
	}
	else 
	{			
		fwrite($llistat, $correu_centre .PHP_EOL);			
		fclose($llistat);
				
		?>
        
        <!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
	<head>
		<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
		<title>Confirmació correu electrònic</title>
        <link rel="stylesheet" href="./estil_subscripcions.css"/>
        <link rel="shortcut icon" href="https://www.prisma.cat/favicon.ico">
</head>
	<body>
    	<div id="tot">
            <div>
           		<a href="https://www.prisma.cat" title="Anar a www.prisma.cat" name="Anar a www.prisma.cat" target="_blank"><img src="https://www.prisma.cat/informacio/img/banner_prisma.jpg" border="0" alt="PrisMa" title="PrisMa"/></a>
            </div>
            <div id="cos_presentacio">  
				<p style="text-align:center"><br /><br />Et confirmem que l'adreça <strong><?php echo $correu_centre; ?></strong> es mantindrà en el nostre registre.<br /><br />Gràcies per continuar confiant en PrisMa!</p>
            </div>            
     	</div>
</body>
</html>   
                
		<?php
		
		
	}
		
?>