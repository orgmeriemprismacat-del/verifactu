/********************** VALIDACIONS TARGETA **********************/

function comprovar_radios(c30,c40,c60,c100)
{
	c0=0;
	
	if (document.getElementById('numhores').value == 30)
	{
		tots(c0, c30);
	}
	else if (document.getElementById('numhores').value == 40)
	{
		tots(c30, c40);
	}
	else if (document.getElementById('numhores').value == 60)
	{
		tots(c40, c60);
	}
	else
	{
		tots(c60, c100);
	}		
}

function tots(ini, fi)
{		
	avis0="";

	for(n=ini;n<fi;n++)
	{
		e=0;
		if (document.getElementsByName('seleccio')[n].checked==true)
		{	
			e=1;
			break;
			valid=0;
		}
	}
	if(e==0)
	{
		avis0="Falta triar un curs!";
		valid=1;
	}
}

function comprovar_qui()
{	
	avis1="";
	if(document.fregal.peraqui.value=="")
	{
		avis1="Per a qui\n";
		valid=1;
	}
}

function comprovar_dedicatoria()
{	
	avis2="";
	
	if((document.fregal.dedicatoria.value=="") && !(document.getElementById('ma').checked))
	{
		avis2="Dedicat\u00F2ria\n";
		valid=1;
	}
}

function comprovar(c30,c40,c60,c100)
{
	valid=0;

	comprovar_radios(c30,c40,c60,c100);
	comprovar_qui();
	comprovar_dedicatoria();
	
	if(valid==1) 
	{
		alert("FALTA:\n" + avis0 + avis1 + avis2);
	}
	return(valid==0)
}

function cc()
{		
	for(n=ini;n<fi;n++)
	{
		if (document.getElementsByName('seleccio')[n].checked==true)
		{		
			break;			
		}
	}	
	return(n);
}

/********************** VALIDACIONS COMPRADOR **********************/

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


function comprovar_nom()
{	
	av1="";
	if(document.fregal.nomc.value=="")
	{
		av1="Nom i cognoms\n";
		valid=1;
	}
}

function comprovar_nif()
{	
	av2="";
	if(document.fregal.nifc.value=="")
	{				
		av2="NIF/NIE\n";
		valid=1;
	}
	else
		lletra();
}

function lletra()
{
	resultat = true;
	
	if (document.fregal.nifc.value.length==9)
	{
		nifc = document.fregal.nifc.value;	

		primer = nifc.charAt(0);
		resta = nifc.substring(1,8);
		nums = nifc.substring(0,8);
		
		if (primer.toUpperCase() == "X")
			nums = 0+resta;
		else if (primer.toUpperCase() == "Y")
			nums = 1+resta;
		else if (primer.toUpperCase() == "Z")
			nums = 2+resta;	
					
		n = nifc.substring(8,9);
		n = n.toUpperCase()
		
		var lockup='TRWAGMYFPDXBNJZSQVHLCKE';
		
		correcta = lockup.charAt(nums % 23);
						
		if (n != correcta)
			alert("La lletra i el n\u00FAmero no es corresponen!");
			
		resultat = (n == correcta);
	}
	else
	{	
		av2="NIF/NIE massa curt.\n";
		resultat = false;
	}
		
	return (resultat);
}

function comprovar_tel()
{	
	av3="";
	if(document.fregal.telc.value!="")
	{
		if((document.fregal.telc.value.length!=9) || !(IsNumeric(document.fregal.telc.value)))
		{
			av3="Tel\u00E8fon erroni\n";
			valid=1;
		}
	}	
	else
	{
		av3="Tel\u00E8fon\n";
		valid=1;
	}
}

function comprovar_mail()
{
	av4="";
	if (document.fregal.emailc.value=="")
	{
		av4="Correu electr\u00F2nic\n";
		valid=1;
	}
}

function tiene_arroba(texto)
{
	var arroba="@";
 	
    for(i=0; i<texto.length; i++)
	{
       if (arroba.indexOf(texto.charAt(i),0)!=-1)
	   {
          return 1;
       }
    }
    return 0;
} 

function comprovar_adreca()
{	
	av5="";
	if(document.fregal.adrecac.value=="")
	{
		av5="Adre\u00E7a postal\n";
		valid=1;
	}
	else if (tiene_arroba(document.fregal.adrecac.value)!=0)
	{
		av5="Adre\u00E7a postal incorrecta\n";
		valid=1;
	}
}

function comprovar_cp() 
{ 
	av6="";
	if(document.fregal.cpc.value!="")
	{
		if((document.fregal.cpc.value.length!=5) || !(IsNumeric(document.fregal.cpc.value)))
		{
			av6="Codi postal erroni\n";
			valid=1;
		}
	}	
	else
	{
		av6="Codi postal\n";
		valid=1;
	}
} 

function comprovar_poble()
{	
	av7="";
	if(document.fregal.poblec.value=="")
	{
		av7="Poblaci\u00F3\n";
		valid=1;
	}
	else if (tiene_numeros(document.fregal.poblec.value))
	{
		av7="Poblaci\u00F3 incorrecta (no pot contenir cap n\u00famero)\n";
		valid=1;
	}
}


function comprovar_comprador()
{
	valid=0;

	comprovar_nom();
	comprovar_nif();
	comprovar_tel();
	comprovar_mail();
	comprovar_adreca();
	comprovar_cp();
	comprovar_poble();
	
	if(valid==1) 
	{
		alert("FALTA:\n" + av1 + av2 + av3 + av4 + av5 + av6 + av7);
	}
	return(valid==0)
}