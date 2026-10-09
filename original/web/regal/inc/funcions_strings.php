<?php

function caracters_especials($s) {
	$s = str_replace("à","&agrave;",$s);
	$s = str_replace("À","&Agrave;",$s);
	$s = str_replace("è","&egrave;",$s);
	$s = str_replace("È","&Egrave;",$s);
	$s = str_replace("ì","&igrave;",$s);
	$s = str_replace("Ì","&Igrave;",$s);
	$s = str_replace("ò","&ograve;",$s);
	$s = str_replace("Ò","&Ograve;",$s);
	$s = str_replace("ù","&ugrave;",$s);
	$s = str_replace("Ù","&Ugrave;",$s);
	
	$s = str_replace("á","&aacute;",$s);
	$s = str_replace("Á","&Aacute;",$s);
	$s = str_replace("é","&eacute;",$s);
	$s = str_replace("É","&Eacute;",$s);
	$s = str_replace("í","&iacute;",$s);
	$s = str_replace("Í","&Iacute;",$s);
	$s = str_replace("ó","&oacute;",$s);
	$s = str_replace("Ó","&Oacute;",$s);
	$s = str_replace("ú","&uacute;",$s);
	$s = str_replace("Ú","&Uacute;",$s);
	$s = str_replace("Ü","&Uuml;",$s);
	$s = str_replace("ü","&uuml;",$s);
	
	$s = str_replace("ñ","&ntilde;",$s);
	$s = str_replace("Ñ","&Ntilde;",$s);
	
	$s = str_replace("'","&#39;",$s);
	
	$s = str_replace("·","&middot;",$s);
	return $s;
}

?>