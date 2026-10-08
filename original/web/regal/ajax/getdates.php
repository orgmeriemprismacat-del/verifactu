<!DOCTYPE html>
<html>
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
</head>
<body>

<?php
$h = $_GET['h'];
$c = $_GET['c'];

	$conexion = mysqli_connect('localhost','suport','1324GiRoNa','gestio');
	if (mysqli_connect_errno())  
	{
		echo "No es pot connectar: " . mysqli_connect_error();
	}
	mysqli_set_charset($conexion, "utf8");
	
	if ($h==100) // per als cursos de 100h donem 2 setmanes més
		$result_curs = mysqli_query ($conexion, "SELECT DISTINCT MES, DATEDIFF(CURRENT_DATE,`DATA INICI`), Data_llarga_inici AS datai, Data_llarga_Fin AS dataf FROM cursos WHERE CURS='".$c."' AND `DNI_TUTOR` <> '0' AND DATEDIFF(CURRENT_DATE,`DATA INICI`) < 14 AND `Data Resol` IS NOT NULL ORDER BY ANY, MES LIMIT 3");	
	else // per a la resta donem 1 setmana més
		$result_curs = mysqli_query ($conexion, "SELECT DISTINCT MES, DATEDIFF(CURRENT_DATE,`DATA INICI`), Data_llarga_inici AS datai, Data_llarga_Fin AS dataf FROM cursos WHERE CURS='".$c."' AND `DNI_TUTOR` <> '0' AND DATEDIFF(CURRENT_DATE,`DATA INICI`) < 7 AND `Data Resol` IS NOT NULL ORDER BY ANY, MES LIMIT 3");	
						
		$numdates = mysqli_num_rows($result_curs);		 
	?>
	<select id="dates" name="dates" class="normal" onChange="passar_dates(this.options[this.selectedIndex].innerHTML)">
         <option value="Cap" selected>-- Tria --</option>
	<?php
	for ($n=0; $n<$numdates; $n++)
	{
		$cu = mysqli_fetch_array($result_curs);
		echo "<option value=".$cu['MES'].">Del dia ".$cu['datai']." al dia ".$cu['dataf']."</option>";
	}
	
	?>
    </select>
    <?php
	
	mysqli_close($conexion);

?>
</body>
</html>