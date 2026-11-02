function comprovar_mail()
{
	avis1="";
	if (document.alta.correu.value=="")
	{
		avis1="Cal introduir un correu electr\u00F2nic\n";
		valid=1;
	}	
}



//------------------ FUNCIO QUE CRIDA LA RESTA -----------------------
		
function comprovar()
{
	valid=0;
		
	comprovar_mail();	
	
	if(valid==1) 
	{	
		alert(avis1);
	}	
	return(valid==0)
}