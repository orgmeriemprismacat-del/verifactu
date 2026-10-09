var sele;

function mostra_politica() 
{	
	if(document.getElementById('pp').innerHTML == 'mostrar') 
	{ 
		document.getElementById('privacitat').style.display = '';
		document.getElementById('pp').innerHTML = 'ocultar';
	}
	else
	{
		document.getElementById('privacitat').style.display = 'none';
		document.getElementById('pp').innerHTML = 'mostrar';
	}
}

function amagar_regal()
{
	document.getElementById('canvi_curs').style.display='none';	
	document.getElementById('curs_regalat').style.display='';	
	document.getElementById('text_regal_3').style.display='none';
	document.getElementById('text_regal_3b').style.display='';
	document.getElementById('txtHint0').style.display='';
}

function mostrar_regal()
{
	document.getElementById('canvi_curs').style.display='';	
	document.getElementById('curs_regalat').style.display='none';	
	document.getElementById('text_regal_3').style.display='';
	document.getElementById('text_regal_3b').style.display='none';
	document.getElementById('finscripcio').style.display='';
	document.getElementById('txtHint0').style.display='none';
}

function passar_ccurs(cc)
{
		document.getElementById('cursregalat').value=cc;
}

function showSeleccio2(ct, n) 
{
	
	if (sele === undefined)
	{
		document.getElementById('estiltitol'+n).style.color = '#8B9EBB';
		document.getElementById('estiltitol'+n).style.fontWeight = 'bold';
	}
	else
	{	
		document.getElementById('estiltitol'+sele).style.color = '#333';
		document.getElementById('estiltitol'+sele).style.fontWeight = 'normal';
		document.getElementById('estiltitol'+n).style.color = '#8B9EBB';
		document.getElementById('estiltitol'+n).style.fontWeight = 'bold';
	}
	sele = n;	
}

function showSeleccio3(ct, n) 
{
	
	if (sele === undefined)
	{
		document.getElementById('estiltitol'+n).style.color = '#8B9EBB';
		document.getElementById('estiltitol'+n).style.fontWeight = 'bold';
	}
	else
	{	
		document.getElementById('estiltitol'+sele).style.color = '#333';
		document.getElementById('estiltitol'+sele).style.fontWeight = 'normal';
		document.getElementById('estiltitol'+n).style.color = '#8B9EBB';
		document.getElementById('estiltitol'+n).style.fontWeight = 'bold';
	}
	sele = n;	
}

function passar_dates(d)
{
	document.getElementById('dataregalat').value=d.toLowerCase(); 
}


// funcions que comproven el formulari

function tipus_document()
{
	document.finscripcio.nif.value = "";
	document.finscripcio.llnif.value = "";
	
	if (document.finscripcio.doc.selectedIndex == "0")
	{
		document.finscripcio.llnif.style.visibility = 'visible';
		document.getElementById('ni').innerHTML  = "N&uacute;m. NIF/NIE:";
		document.getElementById('ll').innerHTML  = "Lletra:";					
		document.finscripcio.nif.maxLength = 8;
		document.finscripcio.cp.maxLength = 5;
	}
	else
	{
		document.finscripcio.llnif.style.visibility = 'hidden';
		document.getElementById('ni').innerHTML  = "Altres:";
		document.getElementById('ll').innerHTML  = "&nbsp;";
		document.finscripcio.nif.maxLength = 10;
		document.finscripcio.cp.maxLength = 8;
	}
}		

function titol_altres()			
{			
	if (document.finscripcio.titol[2].checked == true) // secundària
	{
		document.finscripcio.t_altres.disabled = false;	
		document.finscripcio.altre.disabled = true;	
		document.finscripcio.a_titol.disabled = true;							
	}
	else if (document.finscripcio.titol[15].checked == true) // altres
	{
		document.finscripcio.t_altres.disabled = true;	
		document.finscripcio.altre.disabled = false;	
		document.finscripcio.a_titol.disabled = true;
	}
	else if (document.finscripcio.titol[16].checked == true) // estudiant
	{
		document.finscripcio.t_altres.disabled = true;	
		document.finscripcio.altre.disabled = true;	
		document.finscripcio.a_titol.disabled = false;
	}
	else
	{
		document.finscripcio.t_altres.disabled = true;	
		document.finscripcio.altre.disabled = true;	
		document.finscripcio.a_titol.disabled = true;				
	}	
}    

function perfil_altres()
{
	if (document.finscripcio.perfil[8].checked == true) // altres
	{
		document.finscripcio.p_altres.disabled = false;									
	}
	else
	{
		document.finscripcio.p_altres.disabled = true;					
	}
}

function altres()
{
	if (document.getElementById('seus').value == 'Altres')
	{
		document.getElementById('altraseu').style.visibility = 'visible';
	}
	else
	{
		document.getElementById('altraseu').style.visibility = 'hidden';
		document.getElementById('altraseu').value = "";
	}
}


//------------------ COMPROVAR -----------------------

function IsNumeric(valor) 
{ 
	var log=valor.length; 
	var sw="S"; 
	for (x=0; x<log; x++) 
	{ 
		v1=valor.substr(x,1); 
		v2 = parseInt(v1); 
		if (isNaN(v2)) 
			sw= "N";
	} 	
	
	if (sw=="S") 
		return true
	else
		return false
} 

function IsAlphabetic(str)
{
	var re =  /^[a-zA-Z]+$/;
	if (re.test(str))
		return true
	else
		return false
}

function tiene_numeros(texto)
{
	var numeros="0123456789";
	
   for(i=0; i<texto.length; i++)
   {
      if (numeros.indexOf(texto.charAt(i),0)!=-1)
	  {
         return true;
      }
   }
   return false;
} 


function comprovar_nif()
{	
	avis1="";
	cadena = document.finscripcio.nif.value;
	if(document.finscripcio.nif.value!="")
	{				
		if (document.finscripcio.nif.value.length==8)
		{			
			if(cadena.charAt(0)=="x")
			{
				numeros=cadena.split("x")				
				if (!(IsNumeric(numeros[1])))
				{
					avis1="NIF/NIE erroni\n";
					valid=1;
				}
			}
			else if(cadena.charAt(0)=="y")
			{
				numeros=cadena.split("y")				
				if (!(IsNumeric(numeros[1])))
				{
					avis1="NIF/NIE erroni\n";
					valid=1;
				}
			}
			else if(cadena.charAt(0)=="X")
			{
				numeros=cadena.split("X")				
				if (!(IsNumeric(numeros[1])))
				{
					avis1="NIF/NIE erroni\n";
					valid=1;
				}
			}
			else if(cadena.charAt(0)=="Y")
			{
				numeros=cadena.split("Y")				
				if (!(IsNumeric(numeros[1])))
				{
					avis1="NIF/NIE erroni\n";
					valid=1;
				}
			}
			else if (!(IsNumeric(document.finscripcio.nif.value)))
			{
				avis1="NIF/NIE erroni\n";
				valid=1;
			}
		}
		else
		{
			avis1="NIF/NIE erroni\n";
			valid=1;
		}
	}
	else	
	{
		avis1="NIF/NIE\n";
		valid=1;
	}
}

function comprovar_llnif()
{	
	avis2="";
	if(document.finscripcio.llnif.value!="")
	{
		if(!(IsAlphabetic(document.finscripcio.llnif.value)))
		{
			avis2="Lletra NIF/NIE err\u00F2nia\n";
			valid=1;
		}
	}	
	else
	{
		avis2="Lletra NIF/NIE\n";
		valid=1;
	}
}

function comprovar_passaport()
{	
	avis1=avis2="";
	if(document.finscripcio.nif.value=="")
	{
		avis1="Passaport\n";
		valid=1;
	}
}

function comprovar_nom()
{	
	avis3="";
	if(document.finscripcio.nom.value=="")
	{
		avis3="Nom\n";
		valid=1;
	}
}

function comprovar_cog()
{	
	avis3b="";
	if(document.finscripcio.cog.value=="")
	{
		avis3b="Cognoms\n";
		valid=1;
	}
}

function comprovar_tlf()
{	
	avis4="";
	if(document.finscripcio.telf.value!="")
	{
		if((document.finscripcio.telf.value.length!=9) || !(IsNumeric(document.finscripcio.telf.value)))
		{
			avis4="Tel\u00E8fon erroni\n";
			valid=1;
		}
	}	
	else
	{
		avis4="Tel\u00E8fon\n";
		valid=1;
	}
}

function comprovar_mails()
{
	avis5=avis6="";
	if (document.finscripcio.email.value=="")
	{
		avis5="Correu electr\u00F2nic\n";
		valid=1;
	}
	if (document.finscripcio.email2.value=="")
	{
		avis6="Confirmaci\u00F3 correu electr\u00F2nic\n";
		valid=1;
	}
}

function comprovar_cp() 
{ 
	avis7="";
	if(document.finscripcio.cp.value!="")
	{
		if((document.finscripcio.cp.value.length!=5) || !(IsNumeric(document.finscripcio.cp.value)))
		{
			avis7="Codi postal erroni\n";
			valid=1;
		}
	}	
	else
	{
		avis7="Codi postal\n";
		valid=1;
	}
} 

function comprovar_cpp() 
{ 
	avis7="";
	if(document.finscripcio.cp.value=="")
	{
		avis7="Codi Postal\n";
		valid=1;
	}		
} 

function tiene_arroba(texto)
{
	var arroba="@";
 	
    for(i=0; i<texto.length; i++){
       if (arroba.indexOf(texto.charAt(i),0)!=-1){
          return 1;
       }
    }
    return 0;
} 


function comprovar_adreca()
{	
	avis8="";
	if(document.finscripcio.adreca.value=="")
	{
		avis8="Adre\u00E7a postal\n";
		valid=1;
	}
	else if (tiene_arroba(document.finscripcio.adreca.value)!=0)
	{
		avis8="Adre\u00E7a postal incorrecta\n";
		valid=1;
	}
}

function comprovar_poble()
{	
	avis9="";
	if(document.finscripcio.poble.value=="")
	{
		avis9="Poblaci\u00F3\n";
		valid=1;
	}
	else if (tiene_numeros(document.finscripcio.poble.value))
	{
		avis9="Poblaci\u00F3 incorrecta (no pot contenir cap n\u00famero)\n";
		valid=1;
	}
}

function comprovar_data()
{
	avis10="";
	if(document.finscripcio.dates.value=="Cap")

	{
		avis10="Data del curs\n";
		valid=1;
	}		
}

function comprovar_perfil()
{
	avis11="";
	
	if((document.finscripcio.perfil[0].checked == false) && (document.finscripcio.perfil[1].checked == false) && (document.finscripcio.perfil[2].checked == false) && (document.finscripcio.perfil[3].checked == false) && (document.finscripcio.perfil[4].checked == false) && (document.finscripcio.perfil[5].checked == false) && (document.finscripcio.perfil[6].checked == false) && (document.finscripcio.perfil[7].checked == false) && (document.finscripcio.perfil[8].checked == false) && (document.finscripcio.perfil[9].checked == false))
	{
		avis11="Estic treballant a...\n";
		valid=1;
	}
	else if (document.finscripcio.perfil[8].checked == true)
	{
		if (document.finscripcio.p_altres.value == "")
		{
			avis11="Estic treballant a... Altres\n";
			valid=1;
		}
		
	}	
}

function comprovar_titol()
{
	avis12="";
	
	if((document.finscripcio.titol[0].checked == false) && (document.finscripcio.titol[1].checked == false) && (document.finscripcio.titol[2].checked == false) && (document.finscripcio.titol[3].checked == false) && (document.finscripcio.titol[4].checked == false) && (document.finscripcio.titol[5].checked == false) && (document.finscripcio.titol[6].checked == false) && (document.finscripcio.titol[7].checked == false) && (document.finscripcio.titol[8].checked == false) && (document.finscripcio.titol[9].checked == false) && (document.finscripcio.titol[10].checked == false) && (document.finscripcio.titol[11].checked == false) && (document.finscripcio.titol[12].checked == false) && (document.finscripcio.titol[13].checked == false) && (document.finscripcio.titol[14].checked == false) && (document.finscripcio.titol[15].checked == false) && (document.finscripcio.titol[16].checked == false))
	{
		avis12="Titulaci\u00F3 / especialitat...\n";
		valid=1;
	}
	else if (document.finscripcio.titol[2].checked == true)
	{
		if (document.finscripcio.t_altres.value == "")
		{
			avis12="Titulaci\u00F3 / especialitat... Prof. Ed. Secund\u00E0ria. Especialitat\n";
			valid=1;
		}		
	}	
	else if (document.finscripcio.titol[15].checked == true)
	{
		if (document.finscripcio.altre.value == "")
		{
			avis12="Titulaci\u00F3 / especialitat... Altres\n";
			valid=1;
		}		
	}	
	else if (document.finscripcio.titol[16].checked == true)
	{
		if (document.finscripcio.a_titol.value == "")
		{
			avis12="Titulaci\u00F3 / especialitat... Encara no tinc titulaci\u00F3, s\u00F3c estudiant de\n";
			valid=1;
		}		
	}	
}

function repetir_mail()
{
	mailrepetit=0;
	if (document.finscripcio.email.value != "" && document.finscripcio.email2.value != "")
	{
		if (document.finscripcio.email.value != document.finscripcio.email2.value)
		{
			alert ("No coincideix el correu electr\u00F2nic");
			mailrepetit=1;
		}
	}
	return (mailrepetit);
}

function lletra()
{
	resultat = false;
	
	if (document.finscripcio.doc.selectedIndex == "0")
	{	
		dni = document.finscripcio.nif.value;	
	
		primer = dni.charAt(0);
		resta = dni.substring(1);
		
		if (primer.toUpperCase() == "X")
			dni = 0+resta;
		else if (primer.toUpperCase() == "Y")
			dni = 1+resta;
		else if (primer.toUpperCase() == "Z")
			dni = 2+resta;	
					
		n = document.finscripcio.llnif.value;
		n = n.toUpperCase()
		
		if (dni != "" && n != "")
		{
			var lockup='TRWAGMYFPDXBNJZSQVHLCKE';
		
			correcta = lockup.charAt(dni % 23);
						
			if (n != correcta)
				alert("La lletra i el n\u00FAmero introdu\u00EFts no es corresponen!");
			
			resultat = (n == correcta);
		}
	}
	else
	{
		if (document.finscripcio.nif.value != "")
		{
			res = "PS";
		}
		resultat = true;
	}
	
	return (resultat);
}


//------------------ FUNCIO QUE CRIDA LA RESTA -----------------------
		
function comprovar()
{
	valid=0;
	mailrepetit = repetir_mail();
	missatge="Confirmar inscripci\u00F3.";
	
	if (document.finscripcio.doc.value == "dni")
	{	
		comprovar_nif();
		comprovar_llnif();
		comprovar_cp();
	}
	else
	{
		comprovar_passaport();
		comprovar_cpp();
	}
		
	comprovar_nom();
	comprovar_cog();
	comprovar_tlf();
	comprovar_mails();	
	comprovar_adreca();
	comprovar_poble();
	comprovar_data();
	comprovar_perfil();
	comprovar_titol();
	lletra();
	
	if (mailrepetit==1)
		valid=1;
	
	if(valid==0) 
	{		
		if(confirm(missatge))
			valid=0;
		else
			valid=1;
	}
	else
	{
		alert("FALTA:\n" + avis3 + avis3b + avis1 + avis2 + avis4 + avis5 + avis6 + avis8 + avis7 + avis9 + avis11 +avis12 + avis10);
	}
	return(valid==0)
}

//------------------ CAMP BUIT CODI REGAL -----------------------

function buit()
{
	valid=true;
	
	if(document.form_regal.codi_regal.value=="")
	{
		alert("Cal introduir un codi regal!");
		valid=false;
	}	
	return valid;
}
