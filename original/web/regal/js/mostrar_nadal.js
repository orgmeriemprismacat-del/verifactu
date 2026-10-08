var sele;

function mostra() 
{	
	if(document.getElementById('mi').innerHTML == 'mostrar') 
	{ 
		document.getElementById('info').style.display = '';
		document.getElementById('mi').innerHTML = 'ocultar';
	}
	else
	{
		document.getElementById('info').style.display = 'none';
		document.getElementById('mi').innerHTML = 'mostrar';
	}
}
	
function mostra_form() 
{	
	document.getElementById('fregal').style.display = '';			
}

function traspassar_codi(cod)
{
	document.getElementById('codicurs').value = cod;
	
}

function showSeleccio(ct, n) 
{ 
	if (sele === undefined)
	{
		//document.getElementById('estiltitol'+n).style.color = '#8B9EBB';
		document.getElementById('estiltitol'+n).style.color = '#43727A';
		document.getElementById('estiltitol'+n).style.fontWeight = 'bold';
	}
	else
	{	
		document.getElementById('estiltitol'+sele).style.color = '#333';
		document.getElementById('estiltitol'+sele).style.fontWeight = 'normal';
		//document.getElementById('estiltitol'+n).style.color = '#8B9EBB';
		document.getElementById('estiltitol'+n).style.color = '#43727A';
		document.getElementById('estiltitol'+n).style.fontWeight = 'bold';
	}
	sele = n;	
}

function ama()
{
	if (document.getElementById('ma').checked)
	{
		document.getElementById('dedicatoria').disabled = 'disabled';
		document.getElementById('dedicatoria').value = '';
		document.fregal.cajita.value='150';
	}
	else
		document.getElementById('dedicatoria').disabled = '';
}

function mostra_previ()
{
	document.getElementById('divnom').innerHTML = document.getElementById('peraqui').value + ",";
	document.getElementById('divdedicatoria2').innerHTML = document.getElementById('dedicatoria').value + "<br /><p style=\"margin-top: 11px; margin-bottom: 0px;\">" + document.getElementById('dequi').value + "</p>";
	document.getElementById('divcodi').innerHTML = document.getElementById('code').value;
	
	ph = posar_hores(document.getElementById('curs').value);
	
	if (ph == 'Curs de hores')
		document.getElementById('divcurs2').innerHTML = document.getElementById('curs').value;
	else
		document.getElementById('divcurs2').innerHTML = document.getElementById('curs').value + " (" + document.getElementById('numhores').value + "h)";
	
	document.getElementById('previ').style.display = '';			
	document.getElementById('escollir').style.display = 'none';
	document.getElementById('hores').style.display = 'none';
	document.getElementById('30_hores').style.display = 'none';
	document.getElementById('40_hores').style.display = 'none';
	document.getElementById('60_hores').style.display = 'none';
	document.getElementById('100_hores').style.display = 'none';
	document.getElementById('fregal').style.display = 'none';
}

function tamany_lletra()
{
	num = document.getElementById('curs').value.length + 6;

	if (num <= 25)
		document .getElementById('divcurs').style.fontSize='29px';
	else if ((num > 25) && (num <= 35))
		document .getElementById('divcurs').style.fontSize='23px';
	else if ((num > 35) && (num <= 70))
		document .getElementById('divcurs').style.fontSize='20px';
	else
		document .getElementById('divcurs').style.fontSize='17px';		
}

function mostra_previ_v1() 
{		
	$("#divvale").removeClass();
	$('#divvale').addClass('versio1_vale');
	$("#divnom").removeClass();
	$('#divnom').addClass('versio1_nom');
	$("#divdedicatoria").removeClass();
	$('#divdedicatoria').addClass('versio1_dedicatoria');
	$("#divcodi").removeClass();
	$('#divcodi').addClass('versio1_codi');
	$("#divcurs").removeClass();
	$('#divcurs').addClass('versio1_curs');
	tamany_lletra();
	
	mostra_previ();
}

function mostra_previ_v2() 
{	
	$("#divvale").removeClass();
	$('#divvale').addClass('versio2_vale');
	$("#divnom").removeClass();
	$('#divnom').addClass('versio2_nom');
	$("#divdedicatoria").removeClass();
	$('#divdedicatoria').addClass('versio2_dedicatoria');
	$("#divcodi").removeClass();
	$('#divcodi').addClass('versio2_codi');
	$("#divcurs").removeClass();
	$('#divcurs').addClass('versio2_curs');
	tamany_lletra();
	
	mostra_previ();
}

function mostra_previ_v3() 
{	
	$("#divvale").removeClass();
	$('#divvale').addClass('versio3_vale');
	$("#divnom").removeClass();
	$('#divnom').addClass('versio3_nom');
	$("#divdedicatoria").removeClass();
	$('#divdedicatoria').addClass('versio3_dedicatoria');
	$("#divcodi").removeClass();
	$('#divcodi').addClass('versio3_codi');
	$("#divcurs").removeClass();
	$('#divcurs').addClass('versio3_curs');
	tamany_lletra();

	mostra_previ();
}

function mostrarestil()
{ 
	if (document.fregal.versio[0].checked)
		mostra_previ_v1();
	else if (document.fregal.versio[1].checked)
		mostra_previ_v2();
	else
		mostra_previ_v3();
}

function mostrar(nombrediv) {
	document.getElementById('30_hores').style.display = 'none';
	document.getElementById('40_hores').style.display = 'none';
	document.getElementById('60_hores').style.display = 'none';
	document.getElementById('100_hores').style.display = 'none';
	if(document.getElementById(nombrediv).style.display == 'none') {
		document.getElementById(nombrediv).style.display = '';
	}
}

function shownegreta(h) 
{
	document.getElementById('h0').style.fontWeight = 'normal';
	document.getElementById('h1').style.fontWeight = 'normal';
	document.getElementById('h2').style.fontWeight = 'normal';
	document.getElementById('h3').style.fontWeight = 'normal';
	
	document.getElementById('h'+h).style.fontWeight = 'bold';
}

function posar_hores(c)
{
	t0 = ' 40';
	t1 = ' 40';
	t2 = ' 60';
	t3 = ' 100';
	
	n = c.replace(t0,"");
	n = n.replace(t1,"");
	n = n.replace(t2,"");
	n = n.replace(t3,"");
	
	return(n);	
}

function editar()
{
	document.getElementById('previ').style.display = 'none';			
	document.getElementById('fregal').style.display = '';
	document.getElementById('escollir').style.display = '';
	document.getElementById('hores').style.display = '';
	document.getElementById('comprador').style.display = 'none';

	mostrar(document.getElementById('numhores').value + '_hores');
}

function dades()
{
	document.getElementById('previ').style.display = 'none';			
	document.getElementById('fregal').style.display = 'none';
	document.getElementById('escollir').style.display = 'none';
	document.getElementById('30_hores').style.display = 'none';
	document.getElementById('40_hores').style.display = 'none';
	document.getElementById('60_hores').style.display = 'none';
	document.getElementById('100_hores').style.display = 'none';
	document.getElementById('comprador').style.display = '';
}


