<?php
include("inc/comprovarSessio.php");

if (!$configOk) {
	?>
	<script>window.location.href = "https://intranet.prisma.cat/"</script>
	<?php
}
else {
	if (empty($_SESSION['csrf_claim_payment'])) {
		$_SESSION['csrf_claim_payment'] = bin2hex(random_bytes(32));
	}
	$csrfClaimPayment = $_SESSION['csrf_claim_payment'];
?>
<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01//EN" "http://www.w3.org/TR/html4/strict.dtd">
<html lang="ca" prefix="og: http://ogp.me/ns# fb: http://ogp.me/ns/fb# video: http://ogp.me/ns/video#">
	<head>
		<meta charset="utf-8">
		<meta http-equiv="X-UA-Compatible" content="IE=edge">
		<meta name="viewport" content="width=device-width, initial-scale=1">
		<meta name="csrf-token-claim-payment" content="<?php echo htmlspecialchars($csrfClaimPayment, ENT_QUOTES, 'UTF-8'); ?>">

		<title>1a Reclamació Pagament | Intranet</title>

		<!-- Bootstrap CSS -->
		<link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.0/css/bootstrap.min.css"/>
		<!-- CSS General -->
		<link rel="stylesheet" href="https://intranet.prisma.cat/css/general.min.css?ver=1.0"/>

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
		<link rel="stylesheet" href="https://intranet.prisma.cat/css/forms.min.css?ver=1.0"/>
		<link rel="stylesheet" href="https://intranet.prisma.cat/css/table.css?ver=1.0"/>
		<link rel="stylesheet" href="https://intranet.prisma.cat/css/table-responsive.css?ver=1.0"/>
		<link rel="stylesheet" href="https://intranet.prisma.cat/css/alerts.min.css?ver=1.0"/>
		<link rel="stylesheet" href="https://intranet.prisma.cat/css/modals.min.css?ver=1.0"/>
		<link rel="stylesheet" href="https://intranet.prisma.cat/css/facturacio-primera-reclamacio-pagament.min.css?ver=1.0"/>
		<script src="https://intranet.prisma.cat/js/general.js?ver=1.0"></script>
		<script src="/js/claim-legacy-mutation.js?ver=1.0"></script>
		<script src="https://intranet.prisma.cat/js/facturacio-primera-reclamacio-pagament.js?ver=1.1"></script>
<?php if (getenv('SIF_CLAIM_PAYMENT_UI_ENABLED') === '1') { ?>
		<script src="/js/claim-payment-sif.js?ver=1.1"></script>
<?php } ?>
	</body>
</html>
<?php } ?>
