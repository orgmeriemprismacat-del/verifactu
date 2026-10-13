<?php

// Consolidation boundary; cutover and dependencies remain pending.
header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: private, no-store, max-age=0");
http_response_code(503);
echo json_encode(["ok"=>false,"status"=>"UNAVAILABLE","message"=>"Servei temporalment no disponible."]);
return;


include("inc/comprovarSessio.php");

if ($configOk) {
	if (!isset($_SESSION['csrf_alumnes_pagaments'])
		|| !is_string($_SESSION['csrf_alumnes_pagaments'])
		|| strlen($_SESSION['csrf_alumnes_pagaments']) !== 64
	) {
		$_SESSION['csrf_alumnes_pagaments'] = bin2hex(random_bytes(32));
	}
	$csrfAlumnesPagaments = $_SESSION['csrf_alumnes_pagaments'];
}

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
		<meta name="csrf-token-alumnes-pagaments" content="<?php echo htmlspecialchars($csrfAlumnesPagaments, ENT_QUOTES, 'UTF-8'); ?>">

		<title>Pagaments | Intranet</title>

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
		<link rel="stylesheet" href="/css/alumnes-pagaments.css?ver=1.0"/>
		<script src="/js/general.js?ver=1.0"></script>
		<script src="/js/alumnes-pagaments.js?ver=2.0-sif"></script>
	</body>
</html>
<?php } ?>
