<?php

$edicions=''; $hores=''; $temes=''; $nivells=''; $altres='';

$i=0; $qualsevolEdicio=false;
while ($i<count($filtres[0]) && !$qualsevolEdicio) {
	$edicio = $filtres[0][$i];
	$ed=explode('|',$edicio);

	if ($i>0) $edicions .= " OR ";
	$edicions .= "(ANY=".$ed[2]." AND MES='".$ed[1]."')" ;

	if ($ed[1] == '08' && $ed[2] =='2025')
		$edicions .= "AND CODI_CURS!='SDA'" ;
	if ($ed[1] == '07' && $ed[2] =='2025')
		$edicions .= " OR ( ANY = 2025 AND MES = '08' AND HORES = 15 )" ;

	if ($ed[1]=='00') $qualsevolEdicio=true;

	$i++;
}

if ($qualsevolEdicio) {
	$ed=explode('|',$filtres[0][1]);
	$edicions="(ANY>".$ed[2]." or (any=".$ed[2]." AND mes>='".$ed[1]."'))";
}

for($i=0; $i<count($filtres[1]); $i++) {
	if ($i>0) $hores .= " OR ";
	$hores .= "HORES=".$filtres[1][$i];
}
if ($hores!='') $hores='AND ('.$hores.')';
$objOrd = explode('|',$filtres[4]);
$ordre = $objOrd[1]." ".$objOrd[2];

// Els filtres opcionals buits són arrays, també sense cap checkbox marcada (PHP 8.4).
$temesFiltres = [];
$nivellsFiltres = [];
$altresFiltres = [];

for($i=0; $i<count($filtres[2]); $i++) {
	$t=explode('|',$filtres[2][$i]);
	$temesFiltres[$i]=$t[0];
}
for($i=0; $i<count($filtres[3]); $i++) {
	$n=explode('|',$filtres[3][$i]);
	$nivellsFiltres[$i]=$n[0];
}
for($i=0; $i<count($filtres[5]); $i++) {
	$n=explode('|',$filtres[5][$i]);
	$altresFiltres[$i]=$n[0];
}
if ( $altresFiltres[0] == 0 )
	$inclouCursosEstiu = 0;
else
	$inclouCursosEstiu = 1;
// if (count($filtres[3])>0) $nivellsFiltres[$i]=4;

$filtres = "(".$edicions.") ".$hores;
if ($filtres!='') $filtres=$filtres." AND ";

$posicio=0;
$llistatCursos = [];

$connexio = new ConnexioBBDDSTMT('READ_ONLY');
$connexio->connectarBD();
$connexio2 = new ConnexioBBDDSTMT('READ_ONLY');
$connexio2->connectarBD();

$cnsParams="SELECT VALOR FROM params WHERE TIPUS LIKE ? AND
		DATAI<=CURRENT_TIME AND (DATAF IS NULL OR CURRENT_TIME<=DATAF) ORDER BY VALOR";
$stmtParam = $connexio->prepare($cnsParams);
$stmtParam->bind_param("s", $tipusPar);
$tipusPar = 'DATAI_MOSTRAR_TOTS_CURSOS';
$stmtParam->execute();
$stmtParam->bind_result($dataMostrarTotsCursos);
$stmtParam->fetch();

$connexio->closeStmt();

$date1 = new DateTime("now");
$date2 = new DateTime($dataMostrarTotsCursos);
if ( $date1 >= $date2 ) {
	// 	echo "Mostrar cursos només d'estiu";
	// echo "mostrar";
	$mostrarTotsCursos = 1;
}
else {
	// 	echo "No mostrar cursos només d'estiu";
	// echo "no mostrar";
	$mostrarTotsCursos = 0;
}

/* Busco les edicions disponibles */
$cnsEd = "SELECT MES, ANY FROM curs AS c INNER JOIN aula AS a ON
	c.ID_AULA=a.ID_AULA INNER JOIN rel_cuho AS r ON r.ID_CUHO=a.ID_CUHO
	INNER JOIN honoraris AS h ON r.ID_HONO=h.ID WHERE PUBLIC=1 AND
	c.CURS!='PROVA' AND c.CURS NOT LIKE '%0%' AND c.ESTAT!='0' AND r.ACTIU=1
	AND c.CURS NOT LIKE '%JOR%' AND
	(a.ID_CUHO=17 OR a.ID_CUHO=13 OR (a.ID_CUHO!=17 AND h.DNI_TUTOR='GENERIC')
	OR (a.ID_CUHO!=17 AND  h.DNI_TUTOR!='GENERIC' AND AULA='A' AND perfil='tutor'
	AND ORDRE_TUTOR=1)) AND c.CURS = ? AND ANY >= ? GROUP BY ANY, MES LIMIT 1";
$stmtEd = $connexio2->prepare($cnsEd);
$stmtEd->bind_param("sd", $cursEd, $anyNow);

$anyNow = date('Y');

$cns="SELECT CODI_CURS FROM informacio as i INNER JOIN curs as c ON CODI_CURS=CURS
	INNER JOIN filtres as f ON i.ID = f.ID_INFO
	WHERE f.DATAI<=CURRENT_TIME AND (f.DATAF IS NULL OR CURRENT_TIME<=f.DATAF) AND ".$filtres." i.ESTAT=1 AND PUBLIC=1 AND
	(c.ESTAT!='0' AND c.ESTAT!='T') AND i.TIPUS_CURS != 'T' AND i.TIPUS_CURS != 'C'
	GROUP BY CODI_CURS ORDER BY ".$ordre;

// echo $cns;
if ( $stmt = $connexio->prepare($cns) ) {
	$stmt->execute();
	$stmt->bind_result($codiCurs);
	while ($stmt->fetch()) {
		// echo "CODICURS".$codiCurs."	"."dispositiu:".$dispositiu;
		if (
			$mostrarTotsCursos ||
			(
				!( $mesFirstEd == '06' || $mesFirstEd == '07' || $mesFirstEd == '08' ) &&
				!$mostrarTotsCursos
			)
		) {
			$curs = new Curs($codiCurs, $dispositiu);
			if ( $curs->obtenirEstat()==1 && ( $qualsevolEdicio || (!$qualsevolEdicio && $curs->inscripcionsObertes($ed[2], $ed[1])) ) ) {
				// echo "ESTAT 1	";
				$nivells = $curs->obtenirNivells();
				$i=0; $trobatN=0;
				if (count($nivellsFiltres)==0) $trobatN=1;
				while($i<count($nivells) and $trobatN==0) {
					$j=0;
					while ($j<count($nivellsFiltres) && !$trobatN) {
						if ($nivells[$i]==$nivellsFiltres[$j])
							$trobatN=1;
						$j++;
					}
					$i++;
				}

				$temes = $curs->obtenirTemes();
				$i=0; $trobatT=0;
				if (count($temesFiltres)==0) $trobatT=1;
				while($i<count($temes) and $trobatT==0) {
					$j=0;
					while ($j<count($temesFiltres) && !$trobatT) {
						if ($temes[$i]==$temesFiltres[$j])
							$trobatT=1;
						$j++;
					}
					$i++;
				}

				$cursPertany=false;
				if ($trobatT==1 && $trobatN==1) $cursPertany=true;

				if ( $packs == 1 ) $cursPertany = false;

				if ( $cdd == 1 && !$curs->esCDD() ) $cursPertany = false;
				if ( $mixtos == 1 && !$curs->cursEsMixt() ) $cursPertany = false;
				if ( $subvencio == 1 && !$curs->esCursSubvencionat() ) $cursPertany = false;

				//si el curs es nomes d'estiu, afegirm aquests cursos
				if ( !$mostrarTotsCursos ) {
					if ( $curs->__esCursPerNomesEstiu() ) {
						if ( $inclouCursosEstiu == 1 ) $cursPertany=true;
						else $cursPertany=false;
					}
				}

				if ( (($nousCursos==1 && $curs->__esCursNou()) || ( $nousCursos==1 && $curs->etiquetaCursAmbDescompte() != '' ) || $nousCursos==0) && $cursPertany) {
					$llistatCursos[$posicio] = $curs;
					$posicio++;
				}
			}
		}
	}
	$connexio->closeStmt();
}
// throw new Exception('', 3000);

$posicioPack = 0; $llistatCursosPacks = [];
$cnsPack="SELECT i.ID_PACK FROM info_pack as i INNER JOIN packs as p ON p.ID_PACK = i.ID_PACK
	INNER JOIN filtres as f ON i.ID_PACK = f.ID_INFO INNER JOIN curs as c ON p.ID_CURS=c.ID_CURS
	WHERE f.DATAI<=CURRENT_TIME AND (f.DATAF IS NULL OR CURRENT_TIME<=f.DATAF) AND ".$filtres."
	i.ESTAT=1 AND c.PUBLIC=1 AND p.PUBLIC=1 AND (c.ESTAT!=0 AND c.ESTAT!='T')
	GROUP BY i.ID_PACK ORDER BY ".$ordre;
if ( $stmt = $connexio->prepare($cnsPack) ) {
	$stmt->execute();
	$stmt->bind_result($idPack);
	while ($stmt->fetch()) {
		// Un pack amb alguna edició tancada no és visible al catàleg,
		// però no ha d'impedir mostrar els altres cursos. No relaxem el checkout.
		try {
			$pack = new Pack($idPack, $dispositiu);
		} catch (Exception $exception) {
			if (get_class($exception) === Exception::class
				&& (int) $exception->getCode() === 2624
				&& $exception->getMessage() === '') {
				continue;
			}
			throw $exception;
		}

		if ( $pack->obtenirEstat()==1 && ( $qualsevolEdicio || (!$qualsevolEdicio && $pack->inscripcionsObertes($ed[2], $ed[1])) ) ) {
			$nivells = $pack->obtenirIdNivells();
			$i=0; $trobatN=0;
			if (count($nivellsFiltres)==0) $trobatN=1;
			while($i<count($nivells) and $trobatN==0) {
				$j=0;
				while ($j<count($nivellsFiltres) && !$trobatN) {
					if ($nivells[$i]==$nivellsFiltres[$j])
						$trobatN=1;
					$j++;
				}
				$i++;
			}

			$temes = $pack->obtenirIdTemes();
			$i=0; $trobatT=0;
			if (count($temesFiltres)==0) $trobatT=1;
			while($i<count($temes) and $trobatT==0) {
				$j=0;
				while ($j<count($temesFiltres) && !$trobatT) {
					if ($temes[$i]==$temesFiltres[$j])
						$trobatT=1;
					$j++;
				}
				$i++;
			}

			$cursPertany=false;
			if ( $trobatT==1 && $trobatN==1 ) $cursPertany=true;
			if ( $cdd == 1 ) $cursPertany = false;
			if ( $mixtos == 1 && !$pack->cursEsMixt() ) $cursPertany = false;
			if ( $nousCursos==1 ) $cursPertany = false;

			if ( $cursPertany ) {
				$llistatCursosPacks[$posicioPack] = $pack;
				$posicioPack++;
			}
		}
	}
	$connexio->closeStmt();
}

$connexio->desconectarBD();

?>
