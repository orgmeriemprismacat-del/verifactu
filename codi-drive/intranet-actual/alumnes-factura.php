<?php

include("inc/comprovarSessio.php");

if (!$configOk) {
	?>
	<script>window.location.href = "https://intranet.prisma.cat/"</script>
	<?php
}
else {
    $sifUc005RectificationUiEnabled =
        getenv('SIF_UC005_RECTIFICATION_UI_ENABLED') === '1';
    $sifUc074ClassificationUiEnabled =
        getenv('SIF_UC074_CLASSIFICATION_UI_ENABLED') === '1';
    $sifUc005Csrf = '';

    if ($sifUc005RectificationUiEnabled || $sifUc074ClassificationUiEnabled) {
        require_once __DIR__ . '/SifAuthenticatedActor.php';

        try {
            [, $currentSifRoles] = SifAuthenticatedActor::fromUser($user);
            $currentSifRoles = array_values(array_unique(array_filter(array_map(
                static fn ($role) => strtoupper(trim((string) $role)),
                $currentSifRoles
            ))));

            if ($sifUc005RectificationUiEnabled) {
                $configuredUc005UiRoles = array_values(array_unique(array_filter(array_map(
                    static fn ($role) => strtoupper(trim((string) $role)),
                    explode(
                        ',',
                        (string) (getenv('SIF_RECTIFICATION_WRITE_ROLES') ?: '')
                    )
                ))));
                $sifUc005RectificationUiEnabled =
                    $configuredUc005UiRoles !== []
                    && array_intersect($configuredUc005UiRoles, $currentSifRoles) !== [];
            }

            if ($sifUc074ClassificationUiEnabled) {
                $configuredUc074UiRoles = array_values(array_unique(array_filter(array_map(
                    static fn ($role) => strtoupper(trim((string) $role)),
                    explode(
                        ',',
                        (string) (
                            getenv('SIF_UC074_CLASSIFICATION_UI_ROLES')
                                ?: getenv('SIF_UC074_CLASSIFICATION_WRITE_ROLES')
                                ?: ''
                        )
                    )
                )));
                $sifUc074ClassificationUiEnabled =
                    $configuredUc074UiRoles !== []
                    && array_intersect($configuredUc074UiRoles, $currentSifRoles) !== [];
            }
        } catch (Throwable $exception) {
            $sifUc005RectificationUiEnabled = false;
            $sifUc074ClassificationUiEnabled = false;
        }
    }

    if ($sifUc005RectificationUiEnabled || $sifUc074ClassificationUiEnabled) {
        require_once __DIR__ . '/SifRectificationAccess.php';
        $sifUc005Csrf = SifRectificationAccess::csrfToken();
    }
?>
<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01//EN" "http://www.w3.org/TR/html4/strict.dtd">
<html lang="ca" prefix="og: http://ogp.me/ns# fb: http://ogp.me/ns/fb# video: http://ogp.me/ns/video#">
	<head>
		<meta charset="utf-8">
		<meta http-equiv="X-UA-Compatible" content="IE=edge">
		<meta name="viewport" content="width=device-width, initial-scale=1">

		<title>Consulta de factures SIF</title>

		<!-- Bootstrap CSS -->
		<link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.0/css/bootstrap.min.css"/>
		<!-- CSS General -->
		<link rel="stylesheet" href="https://intranet.prisma.cat/css/general.min.css?ver=1.0"/>

		<!-- jQuery-->
		<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.5.1/jquery.min.js"></script>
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
		<link rel="stylesheet" href="https://intranet.prisma.cat/css/alerts.min.css?ver=1.0"/>
		<link rel="stylesheet" href="https://intranet.prisma.cat/css/modals.min.css?ver=1.0"/>
		<link rel="stylesheet" href="https://intranet.prisma.cat/css/alumnes-factura.css?ver=1.0"/>
		<script src="https://intranet.prisma.cat/js/general.js?ver=1.0"></script>
<?php if ($sifUc005RectificationUiEnabled) { ?>
        <script>
            window.sifUc005RectificationConfig = <?php echo json_encode([
                'enabled' => true,
                'csrf' => $sifUc005Csrf,
            ], JSON_UNESCAPED_SLASHES); ?>;
        </script>
<?php } ?>
<?php if ($sifUc074ClassificationUiEnabled) { ?>
        <script>
            window.sifUc074ClassificationConfig = <?php echo json_encode([
                'enabled' => true,
                'csrf' => $sifUc005Csrf,
            ], JSON_UNESCAPED_SLASHES); ?>;
        </script>
<?php } ?>
		<script src="/js/alumnes-factura.js?ver=1.8"></script>
	</body>
</html>
<?php } ?>
