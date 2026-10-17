<?php
// UC-069: code can be staged without activating issuance or data access.
// A literal server-side release bit is required; absent/ambiguous values fail closed.
header('Cache-Control: private, no-store, max-age=0');
if (getenv('SIF_UC004_INTRANET_HTTP_ENABLED') !== '1') {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(503);
    echo json_encode(["ok"=>false,"status"=>"UNAVAILABLE","message"=>"Servei temporalment no disponible."]);
    return;
}


include("inc/comprovarSessio.php");

if (!$configOk) {
	?>
	<script>window.location.href = "/"</script>
	<?php
}
else {
?>
<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01//EN" "http://www.w3.org/TR/html4/strict.dtd">
<html lang="ca" prefix="og: http://ogp.me/ns# fb: http://ogp.me/ns/fb# video: http://ogp.me/ns/video#">
	<head>
		<meta charset="utf-8">
		<meta http-equiv="X-UA-Compatible" content="IE=edge">
		<meta name="viewport" content="width=device-width, initial-scale=1">

		<title>Consulta / Genera factura abans de pagar | Intranet</title>

		<!-- Bootstrap CSS -->
		<link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.0/css/bootstrap.min.css"/>
		<!-- CSS General -->
		<link rel="stylesheet" href="/css/general.min.css?ver=1.0"/>

		<!-- jQuery-->
		<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.5.1/jquery.min.js"></script>
		<!-- Popper JS -->
		<script src="https://cdnjs.cloudflare.com/ajax/libs/popper.js/1.12.9/umd/popper.min.js"></script>
		<!-- Bootstrap JS -->
		<script src="https://stackpath.bootstrapcdn.com/bootstrap/4.5.0/js/bootstrap.min.js"></script>
		<!-- Fontawesome -->
		<script src="https://kit.fontawesome.com/4c5c8acff3.js"></script>
	</head>
	<body>
		<div class="contingut">
			<div class="sidebar h-100 position-fixed bg-white"></div>
			<div class="mainpanel h-100 position-relative float-right ps"></div>
		</div>
		<link rel="stylesheet" href="/css/forms.min.css?ver=1.0"/>
		<link rel="stylesheet" href="/css/table.css?ver=1.0"/>
		<link rel="stylesheet" href="/css/alerts.min.css?ver=1.0"/>
		<link rel="stylesheet" href="/css/modals.min.css?ver=1.0"/>
		<link rel="stylesheet" href="/css/alumnes-genera-factura-abans-pagar.css?ver=1.0"/>
		<script src="/js/general.js?ver=1.0"></script>
		<script src="/js/alumnes-genera-factura-abans-pagar.js?ver=20261017-uc069-v2"></script>

	</body>
</html>
<?php } ?>
