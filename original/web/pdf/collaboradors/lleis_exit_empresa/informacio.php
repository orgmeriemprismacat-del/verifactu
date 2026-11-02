<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.0 Transitional//EN">
<html>
	<head>
    	<title>Sol&middot;licitud d'informaci&oacute;</title>
		<meta http-equiv=Content-Type content="text/html; charset=uft-8"> 
        <meta name="google" value="notranslate" />
        <link rel="stylesheet" href="./estil.css"/>     
        <script language="Javascript" src="./validacions.js"></script>            
	</head>
	<body>
	<div id="tot">
        <div id="cap">        	
        </div>      		
        <div id="contingut">

                    <?php		
					
					$correu=str_replace("@","#",$_POST[email]);
										
												
                        if ($_POST['submit'] == 'Enviar dades')
                        {	
						
$nom = str_replace("\'","'",$_POST[nom]);	
$consulta = str_replace("\'","'",$_POST[consulta]);							
																
                            $to = "consultes@prisma.cat";                        
							$subject = "Sol·licitud d'informació curs: LES LLEIS DE L'ÈXIT A L'EMPRESA";
                            $message = "
Nom: $nom 
Email: $_POST[email]
Telèfon: $_POST[telf]
Localització: $_POST[localitzacio]
Consulta: $consulta
                            ";
							$headers = "From: $correu\nReply-To: $_POST[email]";
							if (mail($to, $subject, $message, $headers))
							{
								print "<p class=enviat>La vostra consulta s'ha enviat correctament.</p>";
								print "<p class=enviat>En breu ens posarem en contacte amb vosaltres.<br><br></p>";								
							}
							else
							{
								print "<p class=enviat>Hi ha hagut un problema. Proveu-ho m&eacute;s tard.<br><br></p>";
							}
						}
						else
						{
					?>                	
                    <form name="informacio" action="<?php echo $PHP_SELF ?>" method="post" onSubmit="return comprovar()">
                    	
                        <font class="titol">Les Lleis de l'&Egrave;xit a l'Empresa | Daniel Gabarr&oacute;</font><br>
                        
                        <p>Sol&middot;liciteu informaci&oacute; sense comprom&iacute;s</p>
                        <input type="text" name="nom" placeholder="Nom i cognoms" maxlength="100">
                        <input type="text" name="email" placeholder="Correu electr&ograve;nic" maxlength="100">
                        <input type="text" name="telf" placeholder="Tel&egrave;fon" maxlength="9">
                        <div class="combo">
                    <select name="localitzacio" size=1 style="color:#a9a9a9" onChange="this.style.color='#343846'" onFocus="this.style.color='#343846'">
                    	<option value="0" selected disabled> -- LOCALITZACI&Oacute; -- </option>
                            <option value="Catalunya">Catalunya</option>
                            <option value="Madrid">Madrid</option>
                            <option value="Altres">Altres</option> 
                    </select>
             </div>
                        
                        <textarea name="consulta" placeholder="Consulta" rows=7></textarea>
                        
                        <div class="boto"><input type="submit" name="submit" value="Enviar dades"/></div>
                                                       	
                    </form>  
				<?php
                }
                ?>              	
			</div>
		</div>
	</body>
</html>
