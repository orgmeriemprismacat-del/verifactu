function showCursos0(str1, str2) // CURS CONCRET
{		
	if (window.XMLHttpRequest) 
	{
		// code for IE7+, Firefox, Chrome, Opera, Safari
		xmlhttp = new XMLHttpRequest();
	} 
	else 
	{
		// code for IE6, IE5
		xmlhttp = new ActiveXObject("Microsoft.XMLHTTP");
	}
	xmlhttp.onreadystatechange = function() {
		if (xmlhttp.readyState == 4 && xmlhttp.status == 200) 
		{
			document.getElementById("txtHint0").innerHTML = xmlhttp.responseText;
		}
	}
		
	xmlhttp.open("GET","../ajax/getcursos0.php?h="+str1+"&c="+str2,true);
	xmlhttp.send();
}

function showCursos(str1)  // CURS GENERAL
{		
	if (window.XMLHttpRequest) 
	{
		// code for IE7+, Firefox, Chrome, Opera, Safari
		xmlhttp = new XMLHttpRequest();
	} 
	else 
	{
		// code for IE6, IE5
		xmlhttp = new ActiveXObject("Microsoft.XMLHTTP");
	}
	xmlhttp.onreadystatechange = function() {
		if (xmlhttp.readyState == 4 && xmlhttp.status == 200) 
		{
			document.getElementById("txtHint").innerHTML = xmlhttp.responseText;
		}
	}
		
	xmlhttp.open("GET","../ajax/getcursos.php?h="+str1,true);
	xmlhttp.send();
}

function showDates(str1, str2) // CURS CONCRET
{		
	if (window.XMLHttpRequest) 
	{
		// code for IE7+, Firefox, Chrome, Opera, Safari
		xmlhttp = new XMLHttpRequest();
	} 
	else 
	{
		// code for IE6, IE5
		xmlhttp = new ActiveXObject("Microsoft.XMLHTTP");
	}
	xmlhttp.onreadystatechange = function() {
		if (xmlhttp.readyState == 4 && xmlhttp.status == 200) 
		{
			document.getElementById("txtHint2").innerHTML = xmlhttp.responseText;
		}
	}
		
	xmlhttp.open("GET","../ajax/getdates.php?h="+str1+"&c="+str2,true);
	xmlhttp.send();
}

function showDates3(str1, str2) // CURS GENERAL
{		
	if (window.XMLHttpRequest) 
	{
		// code for IE7+, Firefox, Chrome, Opera, Safari
		xmlhttp = new XMLHttpRequest();
	} 
	else 
	{
		// code for IE6, IE5
		xmlhttp = new ActiveXObject("Microsoft.XMLHTTP");
	}
	xmlhttp.onreadystatechange = function() {
		if (xmlhttp.readyState == 4 && xmlhttp.status == 200) 
		{
			document.getElementById("txtHint3").innerHTML = xmlhttp.responseText;
		}
	}
		
	xmlhttp.open("GET","../ajax/getdates.php?h="+str1+"&c="+str2,true);
	xmlhttp.send();
}


