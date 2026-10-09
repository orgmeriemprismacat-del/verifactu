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
	
	$result = mysqli_query ($conexion, "SELECT DISTINCT `NOM CURS` AS titol, CURS FROM cursos WHERE HORES = ".$h." AND CURS <> '".$c."' AND `DNI_TUTOR` <> '0' AND `DATA INICI` >= CURRENT_DATE() AND `Data Resol` IS NOT NULL ORDER BY `NOM CURS`");	
		
	if (mysqli_num_rows($result)>0)
	{
		$i = 0;
		?>
		
		<table style="margin-top:10px;">			
		
		<?php
		
		while ($row = mysqli_fetch_array($result))
		{
			
			?>
			<tr>
				<td style="padding-left:132px">
					<input type="radio" name="seleccio" onClick="showSeleccio2(this.value, <?php echo $i ?>); showDates(<?php echo $h ?>,'<?php echo $row['CURS'] ?>'); passar_ccurs('<?php echo $row['CURS'] ?>');" value="<?php echo($row['titol']); ?>" /> <a class="link_infos" href="https://www.prisma.cat/informacio/<?php echo(strtolower($row['CURS'])); ?>.htm" target="_blank" title="+ info"><span id="estiltitol<?php echo $i ?>"><?php echo($row['titol']); ?></span></a>
				</td>
			</tr>
			<?php
			
			$i++;			
		}		
		?>
		</table>
		<?php
	}
	else
	{
		echo "No s'ha trobat cap curs.";
	}
	
	mysqli_close($conexion);

?>
</body>
</html>