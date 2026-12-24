<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/IntranetSectionAccess.php';
require_once dirname(__DIR__).'/IntranetMutationCsrf.php';
require_once dirname(__DIR__).'/inc/comprovarSessio.php';
header('Cache-Control: private, no-store');
try {
 if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') { header('Allow: GET'); throw new RuntimeException('METHOD_NOT_ALLOWED',405); }
 IntranetSectionAccess::authorize((bool)($configOk ?? false), '/facturacio/analitzador-tpv/');
 $csrf = IntranetMutationCsrf::token('analitzador_tpv');
} catch (Throwable $e) { http_response_code(in_array($e->getCode(),[401,403,405],true)?$e->getCode():503); exit('No s’ha pogut carregar l’apartat.'); }
?>
<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01//EN" "http://www.w3.org/TR/html4/strict.dtd">
<html lang="ca" prefix="og: http://ogp.me/ns# fb: http://ogp.me/ns/fb# video: http://ogp.me/ns/video#">
	<head>
		<meta charset="utf-8">
<meta name="tpv-csrf" content="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
		<meta http-equiv="X-UA-Compatible" content="IE=edge">
		<meta name="viewport" content="width=device-width, initial-scale=1">

		<title>Analitzador TPV | Intranet</title>

		<!-- Bootstrap CSS -->
		<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
		<!-- CSS General -->
		<link rel="stylesheet" href="/css/general.min.css?ver=1.0"/>
		<link rel="stylesheet" href="/assets/css/general_v5.min.css?ver=1.0"/>

		<!-- jQuery-->
		<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
		<!-- Popper JS -->
		<script src="https://cdnjs.cloudflare.com/ajax/libs/popper.js/1.12.9/umd/popper.min.js"></script>
		<!-- Bootstrap JS -->
		<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
		<!-- Fontawesome -->
		<script src="https://kit.fontawesome.com/efc6febcf3.js" crossorigin="anonymous"></script>
	</head>
	<body>
		<div class="contingut">
			<div class="sidebar h-100 position-fixed bg-white"></div>
			<div class="mainpanel h-100 position-relative float-end ps"><div class="p-3"><button type="button" class="btn-menu btn btn-primary" aria-label="Obre/tanca el menú">☰</button></div>
<main class="p-3" id="tpv-main"><h1>Analitzador TPV</h1><p class="alert alert-info">Analitza el CSV i, quan estigui habilitat, confirma la conciliació amb SIF. No es registren cobraments ni factures.</p>
<form id="tpv-form" enctype="multipart/form-data"><label for="tpv-csv" class="form-label">Fitxer CSV Redsys</label><input class="form-control" id="tpv-csv" name="csv" type="file" accept=".csv,text/csv" required><button class="btn btn-primary mt-3" type="submit">Analitzar fitxer</button></form>
<p id="tpv-message" role="status" class="mt-3"></p><section id="tpv-results" hidden><h2>Resultats de l’anàlisi</h2><div id="tpv-counts" class="mb-3"></div><div id="tpv-legacy-counts" class="mb-3" role="status"></div><label for="tpv-filter">Filtra per estat</label><select id="tpv-filter" class="form-select mb-3"><option value="">Tots</option><option value="PARSED">Llegits</option><option value="REVIEW">Per revisar</option><option value="IGNORED">Ignorats</option><option value="MATCHED">Conciliats</option><option value="PENDING">Pendents</option><option value="CONFLICT">Discrepàncies</option><option value="MISSING_SOURCE">Origen no localitzat</option></select><label for="tpv-legacy-filter">Filtra per WEB històric</label><select id="tpv-legacy-filter" class="form-select mb-3"><option value="">Tots</option><option value="ORDER_CANDIDATE">Coincidència per comanda</option><option value="HOLDER_CANDIDATE">Possible coincidència per titular</option><option value="AMOUNT_CONFLICT">Import discrepant</option><option value="AMBIGUOUS">Diverses coincidències</option><option value="NOT_FOUND">No localitzat</option><option value="NOT_CHECKED">No consultat</option></select><div class="table-responsive"><table class="table table-striped"><thead><tr><th>Registre</th><th>Data i hora</th><th>Comanda</th><th>Tipus</th><th>Titular</th><th>Concepte</th><th>Import EUR</th><th>Estat SIF / lectura</th><th>WEB històric</th><th>Motius</th><th>Acció</th></tr></thead><tbody id="tpv-rows"></tbody></table></div><div class="d-flex gap-2 align-items-center"><button id="tpv-prev" class="btn btn-outline-secondary" type="button">Anterior</button><span id="tpv-page"></span><button id="tpv-next" class="btn btn-outline-secondary" type="button">Següent</button></div><button id="tpv-reconcile" type="button" class="btn btn-primary mt-3" disabled>Conciliar amb SIF</button><p id="tpv-reconcile-info" class="mt-2" role="status"></p></section></main></div>
		</div>
		<link rel="stylesheet" href="/css/forms.min.css?ver=1.0"/>
		<link rel="stylesheet" href="/css/table.css?ver=1.0"/>
		<link rel="stylesheet" href="/css/table-responsive.css?ver=1.0"/>
		<link rel="stylesheet" href="/css/alerts.min.css?ver=1.0"/>
		<link rel="stylesheet" href="/css/modals.min.css?ver=1.0"/>
		<link rel="stylesheet" href="/css/facturacio-analitzador-tpv.css?ver=1.0"/>
		<script src="/js/general_v5.js?ver=1.0"></script>
		<script src="/js/facturacio-analitzador-tpv.js?ver=1.5"></script>

	</body>
</html>
