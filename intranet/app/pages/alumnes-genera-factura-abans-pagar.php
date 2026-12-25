<?php
require_once dirname(__DIR__) . '/SifInvoiceBeforePaymentAccess.php';
if (!SifInvoiceBeforePaymentAccess::devEnabled()) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'UC004_DEV_FLAG_OFF';
    return;
}
require dirname(__DIR__) . '/inc/comprovarSessio.php';

if (!$configOk) {
	?>
	<script>window.location.href = "/"</script>
	<?php
}
else {
    try { SifInvoiceBeforePaymentAccess::devUser(); }
    catch (Throwable $error) { http_response_code(403); return; }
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
			<div class="mainpanel h-100 position-relative float-right ps">
                <div class="p-3">
                    <div class="breadcrump d-flex align-items-center pb-2 border-bottom">
                        <button type="button" class="btn-menu d-flex text-white border-0 background-prisma align-items-center justify-content-center mr-3 rounded-circle" aria-label="Obre/tanca el menú"><i class="material-icons" aria-hidden="true">more_vert</i></button>
                        <h1>Alumnes / Generar factura abans de pagar</h1>
                    </div>
                    <div class="card card-blau mt-3"><div class="card-body">
                        <p role="status">Carregant el formulari de factura abans de pagar…</p>
                        <p>Si no apareix, recarrega la pàgina.</p>
                        <a class="btn btn-outline-primary" href="/alumnes/genera-factura-abans-pagar/">Recarrega</a>
                    </div></div>
                </div>
            </div>
		</div>
		<link rel="stylesheet" href="/css/forms.min.css?ver=1.0"/>
		<link rel="stylesheet" href="/css/table.css?ver=1.0"/>
		<link rel="stylesheet" href="/css/alerts.min.css?ver=1.0"/>
		<link rel="stylesheet" href="/css/modals.min.css?ver=1.0"/>
		<link rel="stylesheet" href="/css/alumnes-genera-factura-abans-pagar.css?ver=20261224-uc004-contact"/>
		<script src="/js/general.js?ver=1.0"></script>
		<script src="/js/alumnes-genera-factura-abans-pagar.js?ver=20261225-uc004-initial-view"></script>

	</body>
</html>
<?php } ?>
