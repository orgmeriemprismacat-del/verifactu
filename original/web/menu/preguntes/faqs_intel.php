<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
	<head>
		<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
		<title>Preguntes freqüents</title>
        <link rel="stylesheet" href="./css/estil_faqs.css"/>
        <script type="text/javascript" src="./js/formexp.js"></script>
        <script>	
		
		var estat10;
		var estat11;
		var estat12;
		var estat13;
		var estat14;
		var estat15;
		var estat16;
		var estat17;
		var estat18;
		var estat19;
		var estat1a;
		var estat1b;

		var estat20;
		var estat21;
		var estat22;
		var estat23;
		var estat23b;
		var estat24;
		var estat25;
		var estat26;
		var estat27;
		var estat28;
		var estat29;
		var estat2A;
		
		var estat30;
		var estat31;
		var estat32;
		var estat33;
		
		var estat40;
		var estat41;
		var estat42;
		var estat43;
		var estat44;
		var estat45;
						
		function tancar(nom)
		{
			xDisplay('capapreg10', 'none')
			xDisplay('capapreg11', 'none')
			xDisplay('capapreg12', 'none')
			xDisplay('capapreg13', 'none')
			xDisplay('capapreg14', 'none')
			xDisplay('capapreg15', 'none')
			xDisplay('capapreg16', 'none')
			xDisplay('capapreg17', 'none')
			xDisplay('capapreg18', 'none')
			xDisplay('capapreg19', 'none')
			xDisplay('capapreg1a', 'none')
			xDisplay('capapreg1b', 'none')
			
			xDisplay('capapreg20', 'none')
			xDisplay('capapreg21', 'none')
			xDisplay('capapreg22', 'none')
			xDisplay('capapreg23', 'none')
			xDisplay('capapreg23b', 'none')
			xDisplay('capapreg24', 'none')
			xDisplay('capapreg25', 'none')
			xDisplay('capapreg26', 'none')
			xDisplay('capapreg27', 'none')
			xDisplay('capapreg28', 'none')
			xDisplay('capapreg29', 'none')
			xDisplay('capapreg2A', 'none')
			
			xDisplay('capapreg30', 'none')
			xDisplay('capapreg31', 'none')
			xDisplay('capapreg32', 'none')
			xDisplay('capapreg33', 'none')
			
			xDisplay('capapreg40', 'none')
			xDisplay('capapreg41', 'none')
			xDisplay('capapreg42', 'none')
			xDisplay('capapreg43', 'none')
			xDisplay('capapreg44', 'none')
			xDisplay('capapreg45', 'none')
	
			estat10 = "tancat"	
			estat11 = "tancat"
			estat12 = "tancat"
			estat13 = "tancat"	
			estat14 = "tancat"	
			estat15 = "tancat"
			estat16 = "tancat"
			estat17 = "tancat"
			estat18 = "tancat"	
			estat19 = "tancat"
			estat1a = "tancat"
			estat1b = "tancat"
			
			estat20 = "tancat"
			estat21 = "tancat"
			estat22 = "tancat"
			estat23 = "tancat"
			estat23b = "tancat"
			estat24 = "tancat"
			estat25 = "tancat"
			estat26 = "tancat"
			estat27 = "tancat"
			estat28 = "tancat"
			estat29 = "tancat"
			estat2A = "tancat"
			
			estat30 = "tancat"
			estat31 = "tancat"
			estat32 = "tancat"
			estat33 = "tancat"
			
			estat40 = "tancat"
			estat41 = "tancat"
			estat42 = "tancat"
			estat43 = "tancat"
			estat44 = "tancat"
			estat45 = "tancat"
			
			xDisplay(nom, 'block')			
		}
		
		function expandir_formulario(nom)
		{			
			if (nom == "informatic")
			{
				if (document.getElementById('informatic').innerHTML == "ÀMBIT TÈCNIC/INFORMÀTIC »»»")
				{
					document.getElementById('informatic').innerHTML = "ÀMBIT TÈCNIC/INFORMÀTIC «««";
					xDisplay('capaexpansion1', 'block')	
				}
				else if (document.getElementById('informatic').innerHTML == "ÀMBIT TÈCNIC/INFORMÀTIC «««")
				{
					document.getElementById('informatic').innerHTML = "ÀMBIT TÈCNIC/INFORMÀTIC »»»";
					xDisplay('capaexpansion1', 'none')	
				}
			}
			else if (nom == "avaluacio")
			{
				if (document.getElementById('avaluacio').innerHTML == "AVALUACIÓ I CERTIFICACIÓ DEL CURS »»»")
				{
					document.getElementById('avaluacio').innerHTML = "AVALUACIÓ I CERTIFICACIÓ DEL CURS «««";
					xDisplay('capaexpansion2', 'block')	
				}
				else if (document.getElementById('avaluacio').innerHTML == "AVALUACIÓ I CERTIFICACIÓ DEL CURS «««")
				{
					document.getElementById('avaluacio').innerHTML = "AVALUACIÓ I CERTIFICACIÓ DEL CURS »»»";
					xDisplay('capaexpansion2', 'none')	
				}
			}
			else if (nom == "temps")
			{
				if (document.getElementById('temps').innerHTML == "TEMPORALITZACIÓ DEL CURS »»»")
				{
					document.getElementById('temps').innerHTML = "TEMPORALITZACIÓ DEL CURS «««";
					xDisplay('capaexpansion3', 'block')	
				}
				else if (document.getElementById('temps').innerHTML == "TEMPORALITZACIÓ DEL CURS «««")
				{
					document.getElementById('temps').innerHTML = "TEMPORALITZACIÓ DEL CURS »»»";
					xDisplay('capaexpansion3', 'none')	
				}
			}
			else if (nom == "didactic")
			{
				if (document.getElementById('didactic').innerHTML == "QÜESTIONS DIDÀCTIQUES »»»")
				{
					document.getElementById('didactic').innerHTML = "QÜESTIONS DIDÀCTIQUES «««";
					xDisplay('capaexpansion4', 'block')	
				}
				else if (document.getElementById('didactic').innerHTML == "QÜESTIONS DIDÀCTIQUES «««")
				{
					document.getElementById('didactic').innerHTML = "QÜESTIONS DIDÀCTIQUES »»»";
					xDisplay('capaexpansion4', 'none')	
				}
			}								
		}
		
		function expandir_preguntes(nom)
		{
			if (nom == "preg10")
			{
				if (estat10 == "obert")
				{
					xDisplay('capapreg10', 'none')	
					estat10 = "tancat"
				}
				else
				{
					xDisplay('capapreg10', 'block')	
					estat10 = "obert"
					tancar('capapreg10')
				}
			}
			else if (nom == "preg11")
			{
				if (estat11 == "obert")
				{
					xDisplay('capapreg11', 'none')	
					estat11 = "tancat"
				}
				else
				{
					xDisplay('capapreg11', 'block')	
					estat11 = "obert"
					tancar('capapreg11')
				}
			}		
			else if (nom == "preg12")
			{
				if (estat12 == "obert")
				{
					xDisplay('capapreg12', 'none')	
					estat12 = "tancat"
				}
				else
				{
					xDisplay('capapreg12', 'block')	
					estat12 = "obert"
					tancar('capapreg12')
				}
			}
			else if (nom == "preg13")
			{
				if (estat13 == "obert")
				{
					xDisplay('capapreg13', 'none')	
					estat13 = "tancat"
				}
				else
				{
					xDisplay('capapreg13', 'block')	
					estat13 = "obert"
					tancar('capapreg13')
				}
			}
			else if (nom == "preg14")
			{
				if (estat14 == "obert")
				{
					xDisplay('capapreg14', 'none')	
					estat14 = "tancat"
				}
				else
				{
					xDisplay('capapreg14', 'block')	
					estat14 = "obert"
					tancar('capapreg14')
				}
			}
			else if (nom == "preg15")
			{
				if (estat15 == "obert")
				{
					xDisplay('capapreg15', 'none')	
					estat15 = "tancat"
				}
				else
				{
					xDisplay('capapreg15', 'block')	
					estat15 = "obert"
					tancar('capapreg15')
				}
			}
			else if (nom == "preg16")
			{
				if (estat16 == "obert")
				{
					xDisplay('capapreg16', 'none')	
					estat16 = "tancat"
				}
				else
				{
					xDisplay('capapreg16', 'block')	
					estat16 = "obert"
					tancar('capapreg16')
				}
			}
			else if (nom == "preg17")
			{
				if (estat17 == "obert")
				{
					xDisplay('capapreg17', 'none')	
					estat17 = "tancat"
				}
				else
				{
					xDisplay('capapreg17', 'block')	
					estat17 = "obert"
					tancar('capapreg17')
				}
			}
			else if (nom == "preg18")
			{
				if (estat18 == "obert")
				{
					xDisplay('capapreg18', 'none')	
					estat18 = "tancat"
				}
				else
				{
					xDisplay('capapreg18', 'block')	
					estat18 = "obert"
					tancar('capapreg18')
				}
			}
			else if (nom == "preg19")
			{
				if (estat19 == "obert")
				{
					xDisplay('capapreg19', 'none')	
					estat19 = "tancat"
				}
				else
				{
					xDisplay('capapreg19', 'block')	
					estat19 = "obert"
					tancar('capapreg19')
				}
			}
			else if (nom == "preg1a")
			{
				if (estat1a == "obert")
				{
					xDisplay('capapreg1a', 'none')	
					estat1a = "tancat"
				}
				else
				{
					xDisplay('capapreg1a', 'block')	
					estat1a = "obert"
					tancar('capapreg1a')
				}
			}
			else if (nom == "preg1b")
			{
				if (estat1b == "obert")
				{
					xDisplay('capapreg1b', 'none')	
					estat1b = "tancat"
				}
				else
				{
					xDisplay('capapreg1b', 'block')	
					estat1b = "obert"
					tancar('capapreg1b')
				}
			}
			
			else if (nom == "preg20")
			{
				if (estat20 == "obert")
				{
					xDisplay('capapreg20', 'none')	
					estat20 = "tancat"
				}
				else
				{
					xDisplay('capapreg20', 'block')	
					estat20 = "obert"
					tancar('capapreg20')
				}
			}
			else if (nom == "preg21")
			{
				if (estat21 == "obert")
				{
					xDisplay('capapreg21', 'none')	
					estat21 = "tancat"
				}
				else
				{
					xDisplay('capapreg21', 'block')	
					estat21 = "obert"
					tancar('capapreg21')
				}
			}
			else if (nom == "preg22")
			{
				if (estat22 == "obert")
				{
					xDisplay('capapreg22', 'none')	
					estat22 = "tancat"
				}
				else
				{
					xDisplay('capapreg22', 'block')	
					estat22 = "obert"
					tancar('capapreg22')
				}
			}
			else if (nom == "preg23")
			{
				if (estat23 == "obert")
				{
					xDisplay('capapreg23', 'none')	
					estat23 = "tancat"
				}
				else
				{
					xDisplay('capapreg23', 'block')	
					estat23 = "obert"
					tancar('capapreg23')
				}
			}
			else if (nom == "preg23b")
			{
				if (estat23b == "obert")
				{
					xDisplay('capapreg23b', 'none')	
					estat23b = "tancat"
				}
				else
				{
					xDisplay('capapreg23b', 'block')	
					estat23b = "obert"
					tancar('capapreg23b')
				}
			}
			else if (nom == "preg24")
			{
				if (estat24 == "obert")
				{
					xDisplay('capapreg24', 'none')	
					estat24 = "tancat"
				}
				else
				{
					xDisplay('capapreg24', 'block')	
					estat24 = "obert"
					tancar('capapreg24')
				}
			}
			else if (nom == "preg25")
			{
				if (estat25 == "obert")
				{
					xDisplay('capapreg25', 'none')	
					estat25 = "tancat"
				}
				else
				{
					xDisplay('capapreg25', 'block')	
					estat25 = "obert"
					tancar('capapreg25')
				}
			}
			else if (nom == "preg26")
			{
				if (estat26 == "obert")
				{
					xDisplay('capapreg26', 'none')	
					estat26 = "tancat"
				}
				else
				{
					xDisplay('capapreg26', 'block')	
					estat26 = "obert"
					tancar('capapreg26')
				}
			}
			else if (nom == "preg27")
			{
				if (estat27 == "obert")
				{
					xDisplay('capapreg27', 'none')	
					estat27 = "tancat"
				}
				else
				{
					xDisplay('capapreg27', 'block')	
					estat27 = "obert"
					tancar('capapreg27')
				}
			}
			else if (nom == "preg28")
			{
				if (estat28 == "obert")
				{
					xDisplay('capapreg28', 'none')	
					estat28 = "tancat"
				}
				else
				{
					xDisplay('capapreg28', 'block')	
					estat28 = "obert"
					tancar('capapreg28')
				}
			}
			else if (nom == "preg29")
			{
				if (estat29 == "obert")
				{
					xDisplay('capapreg29', 'none')	
					estat29 = "tancat"
				}
				else
				{
					xDisplay('capapreg29', 'block')	
					estat29 = "obert"
					tancar('capapreg29')
				}
			}
			else if (nom == "preg2A")
			{
				if (estat2A == "obert")
				{
					xDisplay('capapreg2A', 'none')	
					estat2A = "tancat"
				}
				else
				{
					xDisplay('capapreg2A', 'block')	
					estat2A = "obert"
					tancar('capapreg2A')
				}
			}
			else if (nom == "preg30")
			{
				if (estat30 == "obert")
				{
					xDisplay('capapreg30', 'none')	
					estat30 = "tancat"
				}
				else
				{
					xDisplay('capapreg30', 'block')	
					estat30 = "obert"
					tancar('capapreg30')
				}
			}
			else if (nom == "preg31")
			{
				if (estat31 == "obert")
				{
					xDisplay('capapreg31', 'none')	
					estat31 = "tancat"
				}
				else
				{
					xDisplay('capapreg31', 'block')	
					estat31 = "obert"
					tancar('capapreg31')
				}
			}
			else if (nom == "preg32")
			{
				if (estat32 == "obert")
				{
					xDisplay('capapreg32', 'none')	
					estat32 = "tancat"
				}
				else
				{
					xDisplay('capapreg32', 'block')	
					estat32 = "obert"
					tancar('capapreg32')
				}
			}
			else if (nom == "preg33")
			{
				if (estat33 == "obert")
				{
					xDisplay('capapreg33', 'none')	
					estat33 = "tancat"
				}
				else
				{
					xDisplay('capapreg33', 'block')	
					estat33 = "obert"
					tancar('capapreg33')
				}
			}	
			else if (nom == "preg40")
			{
				if (estat40 == "obert")
				{
					xDisplay('capapreg40', 'none')	
					estat40 = "tancat"
				}
				else
				{
					xDisplay('capapreg40', 'block')	
					estat40 = "obert"
					tancar('capapreg40')
				}
			}
			else if (nom == "preg41")
			{
				if (estat41 == "obert")
				{
					xDisplay('capapreg41', 'none')	
					estat41 = "tancat"
				}
				else
				{
					xDisplay('capapreg41', 'block')	
					estat41 = "obert"
					tancar('capapreg41')
				}
			}
			else if (nom == "preg42")
			{
				if (estat42 == "obert")
				{
					xDisplay('capapreg42', 'none')	
					estat42 = "tancat"
				}
				else
				{
					xDisplay('capapreg42', 'block')	
					estat42 = "obert"
					tancar('capapreg42')
				}
			}
			else if (nom == "preg43")
			{
				if (estat43 == "obert")
				{
					xDisplay('capapreg43', 'none')	
					estat43 = "tancat"
				}
				else
				{
					xDisplay('capapreg43', 'block')	
					estat43 = "obert"
					tancar('capapreg43')
				}
			}
			else if (nom == "preg44")
			{
				if (estat44 == "obert")
				{
					xDisplay('capapreg44', 'none')	
					estat44 = "tancat"
				}
				else
				{
					xDisplay('capapreg44', 'block')	
					estat44 = "obert"
					tancar('capapreg44')
				}
			}
			else if (nom == "preg45")
			{
				if (estat45 == "obert")
				{
					xDisplay('capapreg45', 'none')	
					estat45 = "tancat"
				}
				else
				{
					xDisplay('capapreg45', 'block')	
					estat45 = "obert"
					tancar('capapreg45')
				}
			}			
		}
		
		</script>
        <style type="text/css">
			#capainicio{
				position:relative;
			}
			#capaexpansion1{
				position:relative;
				display:none;
			}
			
			#capaexpansion10{
				position:relative;				
			}
			#capaexpansion11{
				position:relative;				
			}
			#capaexpansion12{
				position:relative;
			}
			#capaexpansion13{
				position:relative;
			}
			#capaexpansion14{
				position:relative;
			}
			#capaexpansion15{
				position:relative;
			}
			#capaexpansion16{
				position:relative;
			}
			#capaexpansion17{
				position:relative;
			}
			#capaexpansion18{
				position:relative;
			}
			#capaexpansion19{
				position:relative;
			}
			
			#capaexpansion20{
				position:relative;			
			}
			#capaexpansion21{
				position:relative;			
			}
			#capaexpansion22{
				position:relative;			
			}
			#capaexpansion23{
				position:relative;			
			}
			#capaexpansion23b{
				position:relative;			
			}
			#capaexpansion24{
				position:relative;			
			}
			#capaexpansion25{
				position:relative;			
			}
			#capaexpansion26{
				position:relative;			
			}
			#capaexpansion27{
				position:relative;			
			}
			#capaexpansion28{
				position:relative;			
			}
			#capaexpansion30{
				position:relative;			
			}
			#capaexpansion31{
				position:relative;			
			}
			#capaexpansion32{
				position:relative;			
			}
			#capaexpansion33{
				position:relative;			
			}	
			
			#capaexpansion40{
				position:relative;			
			}
			#capaexpansion41{
				position:relative;			
			}
			#capaexpansion42{
				position:relative;			
			}
			#capaexpansion43{
				position:relative;			
			}
			#capaexpansion44{
				position:relative;			
			}
			#capaexpansion45{
				position:relative;			
			}			
			
			#capaexpansion2{
				position:relative;
				display:none;
			}
			#capaexpansion3{
				position:relative;
				display:none;
			}
			#capaexpansion4{
				position:relative;
				display:none;
			}
						
			#capafija1{
				position:relative;				
			}
			#capafija2{
				position:relative;				
			}
			#capafija3{
				position:relative;				
			}
			#capafija4{
				position:relative;				
			}			
		</style>  
	</head>
	<body>
		<div id="tot">
			<div id="cap"></div>      		
			<div id="contingut">                  
                	<div id="capainicio">           	
                        <br /><br />
                        <font class="titol">SELECCIONA L'OPCIÓ MÉS ADIENT AL TEU DUBTE</font>
                    </div>
                    <div id="capafija1">
                    	<p class="text"><a style="cursor:pointer;" id="informatic" class="linktitol" onclick="expandir_formulario('informatic');">ÀMBIT TÈCNIC/INFORMÀTIC »»»</a><br />
                        En aquest espai trobareu informació referent als dubtes més freqüents sobre els aspectes tècnics del campus virtual. 
                       </p>                   
                    </div>
                    <div style="display: none;" id="capaexpansion1">
                    	<div id="capaexpansion10">
		                   	<b><a style="cursor:pointer;" href="#preg10" id="preg10" class="link" onclick="expandir_preguntes('preg10');">
                            <p class="preg">» Com puc editar el meu perfil?</p>
                            </a></b>
                        </div>
                        <div style="display: none;" id="capapreg10">
                            <p class="resposta">Podeu accedir directament a la pàgina per editar el vostre perfil clicant a <a href="https://www.prisma.cat/campus/user/edit.php" target="_blank" class="link">aquest enllaç</a> o bé clicant a l'enllaç «Actualitza perfil» de la part superior dreta del campus.</p>
                            <p class="resposta" style="margin-left:200px"><img title="Actualitza perfil" style="border-top-color: #999999; border-left-color: #999999; border-bottom-color: #999999; border-right-color: #999999" border="1" hspace="0" alt="Actualitza perfil" src="https://www.prisma.cat/documents/imatges/comunicats/actualitza_perfil.png" /></p>
                              
                           	<p class="resposta">Per a qualsevol consulta, no dubteu a contactar amb el suport tècnic de PrisMa clicant <a class="link" href="https://www.prisma.cat/menu/usuari/suport.php">AQUÍ</a> o bé trucant al número 972 217 565.</p>
                        </div>                            
                       	<div id="capaexpansion11">
                            <b><a style="cursor:pointer;" id="preg11" class="link" onclick="expandir_preguntes('preg11');"> 
                            <p class="preg">» Veu la resta de participants les dades personals del meu perfil?</p>
                            </a></b>
                        </div>
                        <div style="display: none;" id="capapreg11">
                            <p class="resposta">Les dades personals que els participants del curs faciliteu en editar el vostre perfil <strong>són confidencials, només les pot visualitzar i hi pot accedir el mateix participant</strong>. Les úniques dades que veuran els vostres companys seran les que vosaltres vegeu d'ells.</p>
                        </div>
                        <div id="capaexpansion12">
                            <b><a style="cursor:pointer;" id="preg12" class="link" onclick="expandir_preguntes('preg12');"> 
                            <p class="preg">» Quins programes necessito per realitzar el curs?</p>
                            </a></b>
                        </div>
                        <div style="display: none;" id="capapreg12">
                           <p class="resposta">Per poder realitzar totes les activitats del curs necessiteu tenir els programes següents: l'<a class="link" target="_blank" href="http://get.adobe.com/es/reader/"><strong><em>Adobe Reader</em></strong></a> (per obrir arxius PDF), el 
                            <a class="link" target="_blank" href="http://es.real.com/"><strong><em>Real Player</em></strong></a> i el <a class="link" target="_blank" href="http://get.adobe.com/es/flashplayer/"><strong><em>Flash Player</em></strong></a> (ambdós per visualitzar vídeos).</p>
                        </div>
                        <div id="capaexpansion13">
                            <b><a style="cursor:pointer;" id="preg13" class="link" onclick="expandir_preguntes('preg13');"> 
                            <p class="preg">» Com s'adjunta un document o una imatge?</p>
                            </a></b>
                        </div>
                        <div style="display: none;" id="capapreg13">
                            <p class="resposta">Per adjuntar un document o qualsevol altre fitxer a les activitats cal seguir els passos següents:</p>
                            <ol> 
                                <li>Cliqueu sobre l'<strong>activitat</strong> concreta en què voleu participar.</li>
                                <li>Seleccioneu «<strong>contesta</strong>».</li>
                                <li>Aleshores apareixerà un quadre de text on caldrà escriure la resposta i, després d'aquest quadre, trobareu un espai on podeu adjuntar un o més fitxers a cada missatge enviat al fòrum. </li>
                                <li>Per tal d'adjuntar un fitxer, només cal arrossegar-lo des del vostre ordinador. També, si cliqueu a sobre de la fletxa blava se us obrirà una finestreta des de la qual podreu obrir la unitat de l'ordinador on es trobi el fitxer que vulgueu adjuntar.</li>
                                <li>Finalment, cliqueu a «<strong>Envia al fòrum</strong>».</li>
                           	</ol>
                            <p class="resposta">Nota: si adjunteu una imatge, es visualitzarà al final del missatge. I si voleu saber com afegir més d'una imatge o que la imatge quedi entremig del text, cliqueu a <a class="link" href="https://www.prisma.cat/menu/preguntes/penjar_imatges/com_penjar_imatges.html" target="_blank">aquest enllaç</a>.</p>
                        </div>
                        <div id="capaexpansion14">
                            <b><a style="cursor:pointer;" id="preg14" class="link" onclick="expandir_preguntes('preg14');"> 
                            <p class="preg">» Què necessito per  visualitzar correctament els audiovisuals del curs?</p>
                            </a></b>
                        </div>
                        <div style="display: none;" id="capapreg14">
                            <p class="resposta">Per tal de poder visualitzar els àudios i vídeos del curs necessiteu tenir instal·lada la darrera versió del <a class="link" target="_blank" href="http://es.real.com/"><strong><em>Real Player</em></strong></a> i del <a class="link" target="_blank" href="http://get.adobe.com/es/flashplayer/"><strong><em>Flash Player</em></strong></a>. Us les podeu descarregar de forma gratuïta.</p>
                            <p class="resposta">Si tot i disposar d'aquests programes encara continueu tenint problemes, podeu posar-vos en contacte amb el suport tècnic de PrisMa clicant <a class="link" href="https://www.prisma.cat/menu/usuari/suport.php">AQUÍ</a> o bé al telèfon 972 217 565.</p>
                        </div>
                        
                		<div id="capaexpansion16">
                            <b><a style="cursor:pointer;" id="preg16" class="link" onclick="expandir_preguntes('preg16');">
                            <p class="preg">» Com puc saber si em falten activitats per fer?</p>
                            </a></b>
                       	</div>
                        <div style="display: none;" id="capapreg16">
                            <p class="resposta">Per veure totes les activitats que heu realitzat, cal que aneu a les vostres qualificacions a través del menú que trobareu a l'esquerra de la pàgina general de l'aula virtual.<br /><br /><img src="https://www.prisma.cat/documents/imatges/banners/menus/menu_qualificacions.png" border="0" /></p>
                            
                            <p class="resposta">Si voleu veure les vostres participacions, cliqueu damunt «<strong>participacions</strong>».<br><br /><img src="https://www.prisma.cat/documents/imatges/banners/menus/menu_participacions.png" border="0" /></p>
                        </div>
                        <div id="capaexpansion17">
                            <b><a style="cursor:pointer;" id="preg17" class="link" onclick="expandir_preguntes('preg17');">
                            <p class="preg">» Com puc penjar una informació per compartir amb la resta de companys al fòrum d'aportacions?</p>
                             </a></b>
                        </div>
                        <div style="display: none;" id="capapreg17">
                            <p class="resposta">Per penjar la informació que voleu aportar...:</p>
                            <ol> 
                                <li>Heu d'anar al fòrum corresponent i obrir-hi un nou tema de debat clicant a «<strong>Afegeix un nou tema de debat</strong>».</li>
                                <li>Se us obrirà una finestra nova. En l'Assumpte heu de posar el <strong>títol</strong> i en el <strong>cos de text</strong> podeu incloure la informació que vulgueu compartir.</li>
                                <li>Si desitgeu adjuntar-hi algun fitxer, just a sota del quadre de text trobareu un espai on podeu adjuntar un o més fitxers a cada missatge enviat al fòrum.</li>
                                <li>Per tal d'adjuntar el fitxer, només cal arrossegar-lo des del vostre ordinador. També, si cliqueu a sobre de la fletxa blava se us obrirà una finestreta des de la qual podreu obrir la unitat de l'ordinador on es trobi el fitxer que vulgueu adjuntar.</li>
                                <li>Finalment, cliqueu «Envia al fòrum».</li>
                            </ol></p>
                        </div>              
                        <!--<div id="capaexpansion18">
                            <b><a style="cursor:pointer;" id="preg18" class="link" onclick="expandir_preguntes('preg18');">
                            <p class="preg">» No puc obrir el JClic.</p>
                             </a></b>
                        </div>
                        <div style="display: none;" id="capapreg18">
                            <p class="resposta">El primer que hauríeu de provar és fer una activitat des de la <a class="link" target="_blank" href="http://clic.xtec.cat/db/listact_ca.jsp">pàgina del JClic</a> per descartar problemes de l'activitat.</p>
                                <p class="resposta">Si no podeu visualitzar-la, cliqueu <a class="link" target="_blank" href="http://clic.xtec.cat/ca/jclic/instjava.htm">aquí</a> i es comprovarà 
                                si teniu instal·lat el motor Java i aquest està actualitzat. Si no és així, instal·leu la nova versió segons el vostre sistema operatiu, reinicieu l'ordinador i intenteu realitzar l'activitat.</p>
                                <p class="resposta">Si disposeu de la darrera versió de Java pot ser que el vostre ordinador bloquegi l'aplicació. Si us apareixen les imatges següents, feu clic <a class="link" target="_blank" href="jclic.html"><strong>aquí</strong></a> per solucionar el problema.<br /><br />
                                <img src="./img/jclic/java1.png" /><br /><br />
                                <img src="./img/jclic/java2.png" /><br /><br />
                                <img src="./img/jclic/java3.png" />
                                
                                </p>
                        </div> -->
                        <div id="capaexpansion18">
                            <b><a style="cursor:pointer;" id="preg18" class="link" onclick="expandir_preguntes('preg18');">
                            <p class="preg">» Com puc canviar el corrector automàtic del meu navegador?</p>
                             </a></b>
                        </div>
                        <div style="display: none;" id="capapreg18">
                            <p class="resposta">Si en escriure al Campus teniu activat el corrector del navegador però el seu idioma per defecte no és el català, se us marcaran (o fins i tot canviaran) moltes de les paraules que escrigueu. Per evitar aquesta molèstia, cal canviar l’idioma de correcció.</p>
                            <p class="resposta">Aquests són els passos per fer-ho des de <em>Google Chrome</em>, que és un dels dos navegadors que recomanem per al bon funcionament del Campus:</p>
                             <ol> 
                                <li>Copieu i enganxeu aquesta URL a la barra de direcció: <strong>chrome://settings/languages</strong> (és el mateix que anar a «Configuració» &rarr;	 «Configuració avançada» &rarr;	 «Idiomes»).</li>
                                <li>Comproveu que hi hagi l’idioma català (afegiu-lo si no el veieu d’entrada) i que la revisió ortogràfica sigui en català:<br />
                                <img src="./img/idiomes.png" alt="idioma" title="idioma" /></li>
                                <li>Un cop activat, quan escrigueu al fòrum se us marcaran en vermell les paraules ortogràficament incorrectes en català:<br />
                                <img src="./img/faltes.png" alt="faltes" title="faltes" /></li>
                                <li>Per corregir-les, podeu fer-ho manualment o bé buscant les recomanacions clicant a sobre de les paraules amb el <strong>botó dret</strong> del ratolí mentre manteniu premuda la tecla <strong>Ctrl</strong>:<br />
                                <img src="./img/comprovacio.png" alt="comprovar" title="comprovar" /></li>
                            </ol>
                        </div>   
                        <div id="capaexpansion19">
                            <b><a style="cursor:pointer;" id="preg19" class="link" onclick="expandir_preguntes('preg19');">
                            <p class="preg">» Com puc imprimir-me els qüestionaris d'avaluació?</p>
                             </a></b>
                        </div>
                        <div style="display: none;" id="capapreg19">
                         	<p class="resposta">Per imprimir els qüestionaris cal fer el següent:
<ol>
<li>Cliqueu sobre el botó <strong>«Contesta el qüestionari ara»</strong>:<br><br><img src="./img/boto_contesta_ara.png" alt="imatge" /></li>
<br /><li>Us apareixerà el missatge informatiu següent:<br><br><img src="./img/alert_confirmacio.png" alt="imatge" /></li>
<br /><li>Cliqueu a <strong>«Comença»</strong> i entrareu directament al qüestionari:<br><br><img src="./img/questionari.png" alt="imatge" /></li>
<br /><li>Ara premeu les tecles <strong>Ctrl + P</strong> i se us obrirà una finestreta amb les opcions de la impressora:<br><br><img src="./img/impressora.png" alt="imatge" /></li>
</ol>
</p>
<p class="resposta"><img src="./img/compte.png" alt="imatge" style="float:left; margin-right:10px" />Podeu accedir al qüestionari tantes vegades com vulgueu (recordeu que les respostes que marqueu es guardaran automàticament cada minut), i quan l'hàgiu acabat haureu de clicar sobre el botó <strong>«Següent»</strong> per comprovar el resum de les vostres respostes. Si cliqueu a <strong>«Envia i acaba»</strong> enviareu el qüestionari de forma definitiva i obtindreu la vostra puntuació. Feu-ho només quan estigueu segurs de les vostres respostes!</p>

                        </div>   
                        <div id="capaexpansion1a">
                            <b><a style="cursor:pointer;" id="preg1a" class="link" onclick="expandir_preguntes('preg1a');">
                            <p class="preg">» Com puc reduir la mida/pes de les imatges?</p>
                             </a></b>
                        </div>
                        <div style="display: none;" id="capapreg1a">
                            <p class="resposta">Hi ha diferents maneres de reduir la mida de les imatges. A continuació us expliquem com fer-ho amb el <strong><em>Paint</em></strong> de Windows, amb el <em><strong>Microsoft Office</strong></em>, amb el <em><strong>Vista Previa</strong></em> de Mac i <em><strong>on-line</strong></em>.</p>
                            <p class="resposta">Si teniu el programa <strong><em>Paint</em></strong>, podeu serguir les instruccions següents (a partir de la versió del <em>Windows Vista</em>):</p>
                            <div style="padding: 5px 20px; max-width: 800px; min-width: 600px; border: 1px solid #757575; background-color: #eae8e7;">
<p>Obrim el <em><strong>Paint</strong></em>. Si no sabem on és, el podem trobar amb el buscador de l'Escriptori, a l’esquerra de la barra d’inici.</p>
<p><img src="https://www.prisma.cat/documents/img_cursos/comunes/paint/paint1.jpg" alt="Imatge 1" border="0" /></p>
<p>Amb el <em>Paint</em> en marxa, entrem en el menú «<em>Archivo</em>», a la cantonada superior dreta, i cliquem a «<em>Abrir</em>». Seleccionem <strong>la imatge que vulguem canviar de mida</strong>.<br />Cliquem a la icona «<em>Cambiar tamaño</em>», en la barra d’eines de dalt.</p>
<p><img src="https://www.prisma.cat/documents/img_cursos/comunes/paint/paint2.jpg" alt="Imatge 2" border="0" /></p>
<p>S’obrirà una finestra amb diverses opcions. Tenim dues maneres de <strong>canviar la mida d’una imatge</strong>:</p>
<ul>
<li>Si fem servir «<em>Porcentaje</em>», haurem d’introduir les dimensions en vertical i horitzontal, tenint en compte que 100 (100%) és la mida original:<br /><br /> <img src="https://www.prisma.cat/documents/img_cursos/comunes/paint/paint3.jpg" alt="Imatge 3" border="0" /><br /><br /> Així, si escrivim «50»,reduirem la imatge a la meitat, i si posem 200, la farem el doble de grossa. Per tal que no es deformi, convé deixar marcada l’opció «<em>Mantener relación de aspecto</em>».<br /><br /></li>
<li>Si marquem «<em>Por píxeles</em>», veurem els píxels (punts) que té la imatge en horitzontal i en vertical. Si posem nombres més baixos, la farem més petita, i si en posem de més alts, més grossa: <br /><br /> <img src="https://www.prisma.cat/documents/img_cursos/comunes/paint/paint4.jpg" alt="Imatge 4" border="0" /></li>
</ul>
<p>Quan hàgim acabat, només faltarà clicar a la icona «<em>Guardar</em>», a la cantonada superior esquerra, per desar la imatge amb la seva nova mida. I ja ho tenim!</p>
</div>
<p><span style="font-size: xx-small;">Extret d'<strong><a href="https://computerhoy.com/noticias/software/como-cambiar-tamano-imagen-windows-75463" target="_blank" class="link">aquesta pàgina</a></strong>.</span></p>
<p>Si treballeu amb <em><strong>Microsoft Office</strong></em>, podeu seguir <strong><a href="https://support.office.com/es-es/article/reducir-el-tama%C3%B1o-de-archivo-de-una-imagen-en-microsoft-office-8db7211c-d958-457c-babd-194109eb9535" target="_blank" class="link">aquestes instruccions</a></strong>.</p>
<p>Si utilitzeu <em><strong>Mac</strong></em>, podeu trobar les explicacions per fer-ho amb el <em><strong>Vista Previa</strong></em> clicant <strong><a href="http://comoexprimirtumac.com/%C2%BFimagenes-demasiado-grandes-reduce-su-tamano-con-vista-previa/" target="_blank" class="link">aquí</a></strong>.</p>
<p>També podeu visitar <strong><a href="http://webresizer.com/resizer/?lang=es" target="_blank" class="link">aquesta pàgina</a></strong> per fer-ho <strong><em>on-line</em></strong>.</p>
<p>I, finalment, per a qualsevol consulta tècnica us podeu posar en contacte amb suport@prisma.cat.</p>
                        </div>
                        <div id="capaexpansion1b">
                            <b><a style="cursor:pointer;" id="preg1b" class="link" onclick="expandir_preguntes('preg1b');">
                            <p class="preg">» Com puc inserir un vídeo als fòrums?</p>
                             </a></b>
                        </div>
                        <div style="display: none;" id="capapreg1b">
                            <p class="resposta">El primer que heu de fer si voleu inserir un vídeo en un fòrum és necessari escriure una paraula (la que vulgueu, per exemple «Vídeo») al cos del missatge.</p>
                            <p class="resposta">Tot seguit, seleccioneu la paraula que heu escrit:<br /><img src="https://www.prisma.cat/menu/preguntes/img/inserir_video1.jpg" alt="Imatge 1" border="0" /></p>
                            <p class="resposta">A continuació, cliqueu a sobre de la icona «Insereix/edita enllaç»:<br /><img src="https://www.prisma.cat/menu/preguntes/img/inserir_video2.jpg" alt="Imatge 2" border="0" /></p>
							<p class="resposta">Se us obrirà una finestreta; busqueu-hi el camp «URL de l’enllaç» i enganxeu-hi l’adreça del vídeo que vulgueu inserir (YouTube, Vimeo...). Per exemple: «https://www.youtube.com/watch?v=wPNQw8naE2Q».</p>
							<p class="resposta"><img src="https://www.prisma.cat/menu/preguntes/img/inserir_video3.jpg" alt="Imatge 3" border="0" /></p>
                            <p class="resposta">Llavors ja podreu clicar a «Insereix».</p>
                            <p class="resposta">Quan tingueu el missatge preparat, deseu els canvis. Obtindreu un resultat com aquest:</p>
							<p class="resposta"><img src="https://www.prisma.cat/menu/preguntes/img/inserir_video4.jpg" alt="Imatge 4" border="0" /></p>
                        </div>
                        <!-- <div id="capaexpansion2A">
                            <b><a href="#" id="preg20" class="link" onclick="expandir_preguntes('preg20');">
                            <p class="preg">» Com ho he de fer per enviar el qüestionari d’avaluació?</p>
                             </a></b>
                        </div>-->
                    </div>
                    <div id="capafija2">
                        <p class="text"><a style="cursor:pointer;" id="avaluacio" class="linktitol" onclick="expandir_formulario('avaluacio');">AVALUACIÓ I CERTIFICACIÓ DEL CURS »»»</a><br />
                        En aquest apartat posem al vostre abast informació sobre els sistemes d'avaluació i sobre aspectes referents a la certificació del curs.
                        </p>                   
                    </div>
                    <div style="display: none;" id="capaexpansion2">
                    	<div id="capaexpansion20">
		                   	<b><a style="cursor:pointer;" id="preg20" class="link" onclick="expandir_preguntes('preg20');">
                            <p class="preg">» Per obtenir el certificat del curs cal superar tots els qüestionaris d'avaluació?</p>
                            </a></b>
                        </div>
                        <div style="display: none;" id="capapreg20">
                            <p class="resposta">Sí. Per obtenir el certificat és <strong>imprescindible</strong> superar tots els qüestionaris d’avaluació amb una nota mínima de 5 en cadascun i participar activament en <strong>totes</strong> les activitats de cada mòdul. Trobareu aquests requisits especificats en les <strong>guies</strong> dels mòduls, així com en el comunicat «<strong>Calendari i seguiment</strong>» que rebreu el primer dia de curs.</p>
                            <p class="resposta">La presentació no es té en compte per assolir els requisits mínims del curs.</p>              
                        </div>  
                        <div id="capaexpansion21">
		                   	<b><a style="cursor:pointer;" id="preg21" class="link" onclick="expandir_preguntes('preg21');">
                            <p class="preg">» Com i quan sabré que he superat el curs?</p>
                            </a></b>
                        </div>
                        <div style="display: none;" id="capapreg21">
                            <p class="resposta">La setmana posterior a la finalització del curs <b>rebreu un correu electrònic</b> del Departament de Secretaria que us informarà de si heu superat el curs. Si no l'heu superat, rebreu un correu del tutor/a amb les indicacions per tal que el pugueu superar.</p>
                        </div>
                        <div id="capaexpansion22">
		                   	<b><a style="cursor:pointer;" id="preg22" class="link" onclick="expandir_preguntes('preg22');">
                            <p class="preg">» Com i quan obtindré el certificat?</p>
                            </a></b>
                        </div>
                        <div style="display: none;" id="capapreg22">
                            <p class="resposta">Els certificats estaran disponibles aproximadament <strong>una setmana després</strong> de la data de finalització del curs.</p>
                            <p class="resposta">Disposeu de tres opcions per obtenir el certificat:</p>
                            <ul> 
                                <li>Si teniu un compte d'usuari XTEC, us podeu descarregar els certificats des del <a class="link" target="_blank" href="https://aplicacions.ensenyament.gencat.cat/pls/e13_cert_pub/certificacio_formacio.llistat?p_xtec_modul=FP">web de la XTEC</a> amb el vostre usuari i contrasenya corresponents.</li>
                                <li>Si no teniu un compte d'usuari XTEC (o teniu problemes per accedir als certificats), haureu d’emplenar <a href="https://campus.prisma.cat/alumnes/contacte/codi-verificacio" target="_blank" class="link">aquest formulari</a> i us facilitarem un codi de verificació i les instruccions per descarregar-vos el certificat.</li>
                                <li>Si sou estudiants o esteu fora de Catalunya, rebreu per correu electrònic un certificat amb signatura digital.</li>
                            </ul>
                            <p class="resposta">Rebreu un correu electrònic de Secretaria amb tota aquesta informació quan hàgiu finalitzat el curs.</p>
                            <p class="resposta">Si tot i així necessiteu el certificat en paper, cal que ho demaneu en el mateix formulari, seleccionant l'opció «Demanar el certificat» al desplegable i especificant que el voleu en paper.</p>
                        </div>
                        <div id="capaexpansion23">
		                   	<b><a style="cursor:pointer;" id="preg23" class="link" onclick="expandir_preguntes('preg23');">
                            <p class="preg">» Per superar el curs, he de realitzar totes les activitats?</p>
                            </a></b>
                        </div>
                        <div style="display: none;" id="capapreg23">
                            <p class="resposta">Sí. Per obtenir el certificat és <strong>imprescindible</strong> participar activament en <strong>totes</strong> les activitats de cada mòdul, a més de superar tots els qüestionaris d’avaluació amb una nota mínima de 5 en cadascun. Trobareu aquests requisits especificats en les <strong>guies</strong> dels mòduls, així com en el comunicat «<strong>Calendari i seguiment</strong>» que rebreu el primer dia de curs.</p>
<p class="resposta">Dit això, tots els espais són molt enriquidors i creen una interacció que fa el curs més dinàmic i amè i que ens permet ampliar els nostres aprenentatges i coneixements, així que us aconsellem que participeu també en els <strong>fòrums de l'apartat general</strong> (nosaltres ho valorarem i realitzarem un seguiment personalitzat de la vostra tasca).</p>
<p class="resposta">La <strong>presentació</strong> no es té en compte per assolir els requisits mínims del curs, però també recomanem que hi participeu per tal que tots sapiguem qui som, a què ens dediquem, etc.</p>

                        </div>                        
                        <div id="capaexpansion24">
                            <b><a style="cursor:pointer;" id="preg24" class="link" onclick="expandir_preguntes('preg24');">
                            <p class="preg">» Com ho he de fer per enviar el qüestionari?</p>
                            </a></b>
                        </div>
                        <div style="display: none;" id="capapreg24">
                            <p class="resposta">Un cop obriu el qüestionari d'avaluació, trobareu dues opcions:</p>
                            <ol> 
                                <li>«<strong>Desa sense enviar</strong>» us permet anar contestant les preguntes al vostre ritme i guardar-les per poder reprendre el test més endavant.</li>
                                <li>«<strong>Envia i acaba</strong>» dóna per finalitzat el qüestionari, de manera que si ho cliqueu ja no podreu tornar enrere ni intentar canviar cap resposta (per això heu de vigilar i clicar al botó corresponent).</li>
                            </ol>
                            <p class="resposta">Quan envieu el qüestionari, se us mostrarà l'avaluació del vostre resultat immediatament.</p>
                        </div> 
                        <div id="capaexpansion25">
                            <b><a style="cursor:pointer;" id="preg25" class="link" onclick="expandir_preguntes('preg25');">
                            <p class="preg">» Els qüestionaris d'avaluació s'han de fer i enviar en finalitzar cada mòdul?</p>
                            </a></b>
                        </div>
                        <div style="display: none;" id="capapreg25">
                            <p class="resposta">Teniu dues opcions per realitzar i enviar els qüestionaris d’avaluació:</p>
                            <ol> 
                                <li>Podeu <b>anar-los enviant</b> a mesura que els aneu fent.</li>
                                <li>O bé podeu <b>enviar-los tots al final</b>, abans de finalitzar el curs.</li>
                            </ol>
                            <p class="resposta">La data límit per enviar-los és <strong>el darrer dia de curs</strong>.</p>
                        </div>
                        <div id="capaexpansion26">
		                   	<b><a style="cursor:pointer;" id="preg26" class="link" onclick="expandir_preguntes('preg26');">
                            <p class="preg">» He obert un qüestionari i em surt un missatge com si ja hagués fet un intent. Quantes vegades puc accedir-hi?</p>
                            </a></b>
                        </div>
                        <div style="display: none;" id="capapreg26">
                            <p class="resposta">Si entreu una vegada als qüestionaris d'avaluació, encara que només sigui per imprimir les qüestions, el programa entén que ja heu fet un intent.</p>
                            <p class="resposta">Si hi voleu accedir una altra vegada per contestar a les preguntes, només heu de clicar a la icona «<strong>Continua amb el qüestionari</strong>». <strong>Podeu entrar-hi tantes vegades com vulgueu!</strong> I si marqueu només algunes respostes i no les acabeu totes, el programa guardarà les que hàgiu fet per a la propera vegada que hi entreu.</p>
                            <p class="resposta">L'important és que <strong>no cliqueu a «Envia i acaba</strong>», perquè aleshores el test es corregirà automàticament i ja no tindreu l'opció de tornar enrere.</p>
                        </div>
                        <div id="capaexpansion27">
		                   	<b><a style="cursor:pointer;" id="preg27" class="link" onclick="expandir_preguntes('preg27');">
                            <p class="preg">» Quin reconeixement té el curs?</p>
                            </a></b>
                        </div>
                        <div style="display: none;" id="capapreg27">
                            <p class="resposta">El curs està reconegut com a <strong>formació permanent del professorat pel Departament d'Educació de la Generalitat de Catalunya</strong>. Per obtenir la certificació és necessari que realitzeu el curs després de la data d'expedició del títol que dóna accés a la docència. <a target="_blank" href="http://xtec.gencat.cat/ca/formacio/formacio-altres-institucions/activitats-reconegudes/" title="Cliqueu aquí" class="link">(+info)</a><p>
                        </div>
                        <div id="capaexpansion28">
		                   	<b><a style="cursor:pointer;" id="preg28" class="link" onclick="expandir_preguntes('preg28');">
                            <p class="preg">» He acabat el curs si ja he realitzat l'últim mòdul?</p>
                            </a></b>
                        </div>
                        <div style="display: none;" id="capapreg28">
                            <p class="resposta"><strong>El curs finalitza oficialment el dia establert en el calendari del curs</strong>, però una vegada hàgiu complert amb els requisits indispensables per superar el curs (participar en totes les activitats i superar tots els qüestionaris) podeu donar el curs per finalitzat. Recordeu que tot i que el curs es desenvolupi d'acord amb el calendari fixat, el ritme és flexible i cada participant el pot adaptar a les seves circumstàncies i a la seva disponibilitat.</p>
                        </div>
                        <div id="capaexpansion29">
		                   	<b><a style="cursor:pointer;" id="preg29" class="link" onclick="expandir_preguntes('preg29');">
                            <p class="preg">» Com puc visualitzar la valoració del tutor/a?</p>
                            </a></b>
                        </div>
                        <div style="display: none;" id="capapreg29">
                            <p class="resposta">Si voleu rebre una retroacció final del curs per part del tutor/a, és necessari que editeu la <strong>tramesa</strong> que trobareu al final de l'aula virtual.</p>
                            <p class="resposta">Un cop hàgiu enviat la vostra valoració final, podreu accedir a la retroacció elaborada pel tutor/a. </p>
                            <p class="resposta"><img src="https://www.prisma.cat/menu/preguntes/img/valoracio_final.png" border="0" alt="imatge"/></p>
                            <p class="resposta">Abans de res, sabreu que us han enviat la retroacció perquè rebreu el missatge següent a la safata d'entrada del vostre correu electrònic: </p>
                            <p class="resposta">
                            <img src="https://www.prisma.cat/menu/preguntes/img/missatge_correu_electronic_tramesa.jpg" border="0" alt="imatge"/></p>
                            <p class="resposta">Si cliqueu damunt «<strong>tramesa</strong>» accedireu directament a la <strong>Valoració final</strong>. </p>
                            <p class="resposta">Si teniu qualsevol dubte, podeu enviar un correu electrònic a  <a href="mailto:secretaria@prisma.cat">secretaria@prisma.cat</a>.</p>
                        </div>
                        <div id="capaexpansion2A">
		                   	<b><a style="cursor:pointer;" id="preg2A" class="link" onclick="expandir_preguntes('preg2A');">
                            <p class="preg">» Com envio la tasca de la Valoració final?</p>
                            </a></b>
                        </div>
                        <div style="display: none;" id="capapreg2A">
                            <p class="resposta">En acabar tots els mòduls teniu l'opció d'entrar a l'apartat <strong>Valoració final</strong>. </p>
                            <p class="resposta">Veureu que us oferim un tasca per tal que feu una reflexió i autovaloració dels aprenentatges que heu anat adquirint al llarg dels mòduls. Un cop hàgiu obert l'editor (clicant a l'<strong>enllaç</strong> que trobareu o bé el botó «<strong>Afegeix la tramesa</strong>»), podreu incloure la vostra aportació.</p>
                            <p class="resposta">Al cap de poc trobareu, en el mateix espai, la retroacció del tutor/a amb les valoracions a les vostres respostes.</p>
                            <p class="resposta"><strong>Recordeu: si no envieu la tasca de la valoració final, no rebreu la retroacció del tutor.</strong></p>
                            <p class="resposta">Si teniu algun dubte i/o consulta, escriviu-lo en el fòrum <strong>Dubtes i consultes</strong> o envieu-lo a través de <strong>Tutoria</strong>.</p>
                        </div>
                  	</div>                   
                    <div id="capafija3">
                        <p class="text"><a style="cursor:pointer;" id="temps" class="linktitol" onclick="expandir_formulario('temps');">TEMPORALITZACIÓ DEL CURS »»»</a><br />
                        En aquest apartat trobareu informació general respecte al calendari del curs i a les tasques que s'han de realitzar per completar-lo. 
                        </p>                   
                    </div>
                    <div style="display: none;" id="capaexpansion3">
                        <p class="text">
                            <div id="capaexpansion30">
		                   	<b><a style="cursor:pointer;" id="preg30" class="link" onclick="expandir_preguntes('preg30');">
                            <p class="preg">» Encara que estiguem en el primer mòdul, puc anar fent i participant en activitats dels altres mòduls?</p>
                            </a></b>
                        </div>
                        <div style="display: none;" id="capapreg30">
                            <p class="resposta">Encara que el tutor/a segueixi l'organització establerta el calendari, <b>el ritme del curs és flexible i es pot adaptar a les circumstàncies personals de cada participant</b>. Així, si per exemple s'està realitzant el mòdul 2, els participants poden anar més endarrerits i trobar-se en el primer mòdul o bé haver-se avançat i estar participant en els mòduls posteriors.</p>
                        </div>
                        <div id="capaexpansion31">
		                   	<b><a style="cursor:pointer;" id="preg31" class="link" onclick="expandir_preguntes('preg31');">
                            <p class="preg">» Hi ha algun problema si durant uns dies no puc accedir al curs o participar-hi?</p>
                            </a></b>
                        </div>
                        <div style="display: none;" id="capapreg31">
                            <p class="resposta"><b>Una de les característiques principals dels cursos de PrisMa és la flexibilitat que ofereixen als seus alumnes</b>, doncs entenem que tots teniu altres "tasques" en el vostre dia a dia que us resten temps per dedicar al curs. Seguiu el ritme en la mesura que pugueu, i no us amoïneu per aquest; segur que podeu posar-vos al dia i seguir el curs amb facilitat.</p>
                        </div>
                        <div id="capaexpansion32">
		                   	<b><a style="cursor:pointer;" id="preg32" class="link" onclick="expandir_preguntes('preg32');">
                            <p class="preg">» Fins a quin dia tinc temps per entregar els qüestionaris d'avaluació?</p>
                            </a></b>
                        </div>
                        <div style="display: none;" id="capapreg32">
                            <p class="resposta">Les avaluacions les podeu fer quan vulgueu, al vostre ritme; això sí, respectant la <b>data màxima de lliurament dels qüestionaris, que coincideix amb el darrer dia de curs (vegeu-ho en el calendari)</b>. El nostre consell és que aneu seguint el ritme dels mòduls marcat en el calendari del curs i que una vegada hàgiu acabat una lectura contesteu al qüestionari pertinent. Però recordeu que sou vosaltres qui feu el curs i que aquest s'adapta a les vostres necessitats.</p>
                        </div>
                        <div id="capaexpansion33">
		                   	<b><a style="cursor:pointer;" name="preg33" id="preg33" class="link" onclick="expandir_preguntes('preg33');">
                            <p class="preg">» Quan el curs hagi finalitzat, podré continuar accedint al campus per consultar el material de lectura, els vídeos, la mediateca, etc.?</p>
                            </a></b>
                        </div>
                        <div style="display: none;" id="capapreg33">
                            <p class="resposta">Podeu accedir al curs <strong>durant els 3 mesos posteriors a la data de finalització</strong> d'aquest. Un cop l'hàgiu acabat, amb el vostre consentiment us inclourem en un espai obert on podreu compartir experiències amb la resta d'usuaris que l'han realitzat i tindreu accés al material de lectura, a la mediateca, a la bibliografia, etc., actualitzats.</p>
                        </div> 
                       	</p>
                    </div>                        
                   	<div id="capafija4">
                        <p class="text"><a style="cursor:pointer;" id="didactic" class="linktitol" onclick="expandir_formulario('didactic');">QÜESTIONS DIDÀCTIQUES »»»</a><br />
                        En aquest apartat us proporcionem informació d'interès sobre dubtes que us puguin sorgir respecte al contingut del material didàctic d'aquest curs.
                        </p>                   
                    </div>
                    <div style="display: none;" id="capaexpansion4">
                        <p class="text">
                        <div id="capaexpansion40">
		                   	<b><a style="cursor:pointer;" id="preg40" class="link" onclick="expandir_preguntes('preg40');">
                            <p class="preg">» La intel·ligència lingüística està relacionada només amb el codi de les lletres? És a dir, per "llegir" una partitura del piano, no es necessiten també habilitats i capacitats pròpies de la lectura? Cada nota té un significat (igual que les lletres), no? I, per exemple, el domini del llenguatge dels sordmuts tampoc s'entendria com a intel·ligència lingüística (en major o menor grau)?</p>
                            </a></b>
                        </div>
                        <div style="display: none;" id="capapreg40">
                            <p class="resposta"><strong>El llenguatge que utilitzem quan interpretem les notes musicals no és de tipus lingüístic, sinó musical:</strong> interpretem els "símbols" que es fan servir en la intel·ligència musical; en canvi, en la intel·ligència lingüística els components clau són la sensibilitat pels sons (sons fonètics, no ritmes i timbres, que serien característics de la musical), l'estructura, els significats i les funcions de les paraules i del llenguatge.</p>
                            <p class="resposta">Amb això no volem dir que el llenguatge musical no sigui un llenguatge, però <strong>quan parlem d'intel·ligència lingüística no ens estem referint al llenguatge musical</strong>. El procés de desxifrar, interpretar i emetre sons lingüístics i sons musicals no és el mateix. En ambdós casos intervé la visió d'un símbol o codi, però el procés de "lectura" és diferent: en la intel·ligència lingüística evoquem paraules, fonètica, un llenguatge amb un significat que ens permet comunicar-nos amb els altres (amb el sistema braille també); amb la intel·ligència musical evoquem sons (notes musicals) que, combinats, conformen ritmes, melodies.</p>
                            <p class="resposta">Per exemple, hi ha casos de persones que tenen accidents cerebrals i no poden parlar però en canvi poden cantar una cançó. Un altre exemple són els «idiots savants», és a dir, persones amb greus dèficits intel•lectuals (i, com a conseqüència, també lingüístics) però amb talents excepcionals (que poden ser musicals).</p>
                            <p class="resposta">El que es deriva d'aquesta diferenciació, tal com es demostra en diferents estudis, és que l'hemisferi responsable del llenguatge és l'esquerre i l'hemisferi responsable de la intel·ligència musical és el dret (<a class="link" target="_blank" href="http://www.personarte.com/hemisferios.htm">www.personarte.com/hemisferios.htm</a>). Tot i que això pot ser una mica simplista, ja que les funcions dels dos hemisferis són complementàries, és cert que els processos de llenguatge són més seqüencials i els processos musicals més holístics.</p>
                            <p class="resposta">A més, en les intel·ligències musical i lingüística no només intervé la lectura del codi, sinó que van molt més enllà. Per exemple, en la potenciació de la intel·ligència musical l'aprenentatge del codi és un recurs més, però ni molt menys el més important, ja que hi ha altres qüestions que són essencials, com ara l'educació de l'oïda, del ritme i de la sensibilitat.</p>                            
                        </div>                            
                       	<!--<div id="capaexpansion41">
                            <b><a style="cursor:pointer;" id="preg41" class="link" onclick="expandir_preguntes('preg41');"> 
                            <p class="preg">» Estava mirant els dos vídeos de l'Antoni Zabala i falta un tercer fragment. És possible trobar-lo en algun lloc 
                            per acabar de veure la conferència?</p>
                            </a></b>
                        </div>
                        <div style="display: none;" id="capapreg41">
                            <p class="resposta">Pel contingut del mòdul i degut a l'extensió de la conferència hem cregut convenient incloure només les dues parts 
                            de la conferència que consta de 4 vídeos. Els 4 vídeos de la conferència d'Antoni Zabala els pots trobar penjats al link següent.</p>
                             <p class="resposta"><a class="link" target="_blank" href="http://aprep1.blogspot.com/">aprep1.blogspot.com</a></p>
                             <p class="resposta">Aquí pots visualitzar els 4 fragments, en concret el tercer i quart que són els que per extensió de la conferència, 
                             no hem penjat al mòdul però són igualment molt interessants.</p>
                        </div>-->
                        <div id="capaexpansion42">
                            <b><a style="cursor:pointer;" id="preg42" class="link" onclick="expandir_preguntes('preg42');"> 
                            <p class="preg">» Quina és la tasca que he de realitzar en l'activitat <em>Què sabem fer?</em>?</p>
                            </a></b>
                        </div>
                        <div style="display: none;" id="capapreg42">
                            <p class="resposta">Es tracta que trieu <strong>una habilitat o capacitat que creieu que teniu, aquella en què més destaqueu, per a cadascuna de les vuit competències bàsiques</strong>.</p>
                            <p class="resposta">Per exemple, en la competència lingüística i audiovisual, una habilitat podria ser «fer conferències sobre un tema que domino» o «escriure textos», en el cas que aquestes siguin habilitats que teniu dins d'aquesta competència.</p>
                            <p class="resposta">Si voleu refrescar les competències per acabar de trobar un exemple d'habilitat per a cadascuna, recordeu que les teniu definides en la teoria del mòdul 2.</p>
                        </div>
                        <!--<div id="capaexpansion43">
                            <b><a style="cursor:pointer;" id="preg43" class="link" onclick="expandir_preguntes('preg43');"> 
                            <p class="preg">» Tenia entès que amb la LOE desapareixia el terme cicle, per a tornar a parlar de cursos. És així? o és que 
                            quotidianament s'utilitza encara aquest terme per a parlar?</p>
                            </a></b>
                        </div>
                        <div style="display: none;" id="capapreg43">
                            <p class="resposta"><b>El sistema educatiu segons la LOE  s'organitza en etapes, cicles, graus, cursos i nivells</b>. Es pot parlar 
                            de cicles i cursos depenent del que es vulgui expressar, no són termes excloents.</p>
                            <p class="resposta">Us adjuntem <a class="link" target="_blank" href="http://www.mepsyd.es/dctm/mepsyd/horizontales/prensa/documentos/2008/aplicacion-loe.pdf?documentId=0901e72b80027b4f">aquest link</a> 
                            amb un document sobre la LOE on hi trobareu més informació:</p>
                            <p class="resposta">Veureu que s'utilitza el terme cicle en educació infantil i cursos en primària i secundària. Però de fet la LOE 
                            posa a l’abast diversos termes</p>
                        </div>-->
                        <div id="capaexpansion44">
                            <b><a style="cursor:pointer;" id="preg44" class="link" onclick="expandir_preguntes('preg44');"> 
                            <p class="preg">» Com s'entén el retard mental segons la teoria de les IM de Gardner? Com s'avalua?</p>
                            </a></b>
                        </div>
                        <div style="display: none;" id="capapreg44">
                            <p class="resposta">Els testos psicomètrics no avaluen la intel·ligència tal com la proposa Gardner en la seva teoria; justament Gardner s'allunya del concepte clàssic d'intel·ligència com una capacitat quantificable, de manera que la seva detecció no es pot basar en cap qüestionari que ens doni un valor de quant intel·ligent és algú. No hi ha cap test específic, doncs, per detectar les IM, però els tests tradicionals ens poden aportar alguna idea entorn de les IM proposades per Gardner:
                            <ul>
                            	<li>La <strong><em>WISC-R</em></strong> diferencia entre intel·ligència verbal i intel·ligència manipuladora. D'altra banda, de les diferents subproves es poden extreure conclusions sobre altres processos.</li>
                                <li>La nova <strong><em>WISC-IV</em></strong> ja diferencia entre altres processaments. </li>
                                <li>A part, tenim el test <strong><em>K-ABC</em> de Kaufman</strong>, que ens dóna molta informació també, però no ben bé del tipus d'intel·ligències de Gardner. </li>
                                <li>També hi ha diferents tests que avaluen altres competències, com per exemple la creativitat. </li>
                            </ul>
                            
                            </p>
                            <p class="resposta">Una cosa, però, és valorar les IM dels nens, i l'altra fer un diagnòstic quan hi ha una dificultat intel·lectual. Per exemple, podríem fer un diagnòstic de dèficit intel·lectual o de sobredotació (per posar casos extrems) i, tot i així, dintre de les capacitats del nen, valorar quins són els punts forts i els punts dèbils.</p>                           
                        </div>
                        <div id="capaexpansion45">
                            <b><a style="cursor:pointer;" id="preg45" class="link" onclick="expandir_preguntes('preg45');"> 
                            <p class="preg">» Què són les tretze intel·ligències? Tenen relació amb la teoria de les IM de Gardner?</p>
                            </a></b>
                        </div>
                        <div style="display: none;" id="capapreg45">
                            <p class="resposta">En un inici Gardner va plantejar <strong>set intel·ligències múltiples</strong>, com heu vist en la teoria del curs; després va afegir-ne una vuitena, <strong>la naturalista</strong>; i actualment segueix estudiant l'existència d'una novena intel·ligència anomenada «<strong>existencial</strong>» o «<strong>transcendent</strong>». A aquestes intel·ligències altres autors n'han afegit més:</p>
                            <p class="resposta">- La desena intel·ligència seria la <strong>intel·ligència intuïtiva o energètica</strong>, de naturalesa psíquica i intel·lectual. Es definiria com aquella que ens permet «anar endins», és a dir, accedir a tots els coneixements que posseïm. <br />
                            - L'onzena correspondria a la <strong>intel·ligència emocional</strong>: la capacitat empàtica, d'expressió i comprensió dels sentiments, d'adaptació i autocontrol. Aquí hi ha una certa controvèrsia, ja que Gardner considera que les intel·ligències inter- i intrapersonal ja conformen la vessant emocional de la persona.<br />
                            - La dotzena seria la <strong>intel·ligència pràctica</strong>, que es posaria en joc a l'hora de donar resposta a les necessitats de l'entorn social de forma adequada i coherent a aquest.<br />
                            - La tretzena seria la <strong>intel·ligència cocreadora</strong>, que s'entendria com la combinació de les dotze intel·ligències, la capacitat d'innovar i crear depenent de les necessitats. </p>
                            <p class="resposta">Altres autors afegeixen més habilitats a la teoria de les IM de Gardner, però ell només contempla les vuit que treballem en aquest curs, que, de fet, són les que es treballen a l'aula; les altres encara s'haurien de demostrar, atès que es poden superposar a les ja defensades per Gardner.</p>
                        </div>
                        </p>
                	</div>                   
            </div>            
        </div>
        <div class="peu"></div>
    </body>
</html>