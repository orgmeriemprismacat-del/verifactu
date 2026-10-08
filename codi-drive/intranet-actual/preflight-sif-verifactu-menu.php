<?php

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$root = __DIR__;
chdir($root);
require_once $root . '/ConnexioIntranet.php';
require_once $root . '/SifInternalIncidentClient.php';
require_once $root . '/SifPanelLaunchToken.php';

$environment = strtolower(trim((string) (
    getenv('SIF_ENV')
        ?: getenv('PRISMA_ENV')
        ?: 'unknown'
)));

$result = [
    'ok' => false,
    'scope' => 'uc-008-intranet-menu-discovery',
    'read_only' => true,
    'environment' => $environment,
    'checked_at' => (new DateTimeImmutable('now'))->format(DATE_ATOM),
    'target_url' => '/sif-verifactu.php',
    'existing_target' => [],
    'candidates' => [],
    'bridge' => bridgeEvidence($root, $environment),
];

$connexioIntra = null;

try {
    $connexioIntra = new ConnexioIntranet();
    $connexioIntra->connectarBD();
    $db = $connexioIntra->connexio;

    $exact = $db->prepare(
        'SELECT ID, ICONA, NOM, NIVELL, URL, ID_NIVELL_PARE, ROLS_VISUALITZAR, ORDRE
         FROM apartats
         WHERE URL = ?
         ORDER BY ID'
    );
    if ($exact === false) {
        throw new RuntimeException('Could not prepare exact menu lookup');
    }
    $targetUrl = '/sif-verifactu.php';
    $exact->bind_param('s', $targetUrl);
    $exact->execute();
    $exact->bind_result($id, $icona, $nom, $nivell, $url, $pare, $rols, $ordre);
    while ($exact->fetch()) {
        $result['existing_target'][] = row(
            $id, $icona, $nom, $nivell, $url, $pare, $rols, $ordre
        );
    }
    $exact->close();

    $candidates = $db->prepare(
        'SELECT ID, ICONA, NOM, NIVELL, URL, ID_NIVELL_PARE, ROLS_VISUALITZAR, ORDRE
         FROM apartats
         WHERE NOM LIKE ? OR URL LIKE ? OR URL LIKE ?
         ORDER BY NIVELL, ID_NIVELL_PARE, ORDRE, ID'
    );
    if ($candidates === false) {
        throw new RuntimeException('Could not prepare menu candidate lookup');
    }

    $nomPattern = '%Factur%';
    $urlFactur = '%factur%';
    $urlSif = '%sif%';
    $candidates->bind_param('sss', $nomPattern, $urlFactur, $urlSif);
    $candidates->execute();
    $candidates->bind_result($id, $icona, $nom, $nivell, $url, $pare, $rols, $ordre);
    while ($candidates->fetch()) {
        $result['candidates'][] = row(
            $id, $icona, $nom, $nivell, $url, $pare, $rols, $ordre
        );
    }
    $candidates->close();

    $result['existing_target_count'] = count($result['existing_target']);
    $result['candidate_count'] = count($result['candidates']);
    $result['status'] = match (true) {
        $result['existing_target_count'] === 1 => 'ALREADY_PRESENT',
        $result['existing_target_count'] > 1 => 'DUPLICATE_TARGET_URL',
        default => 'CONFIRM_PARENT_ROLES_ORDER_BEFORE_INSERT',
    };
    $result['ok'] = $result['existing_target_count'] <= 1
        && ($result['bridge']['ok'] ?? false) === true;
} catch (Throwable $exception) {
    $result['error'] = $exception->getMessage();
} finally {
    if ($connexioIntra instanceof ConnexioIntranet
        && $connexioIntra->connexio instanceof mysqli
    ) {
        $connexioIntra->desconectarBD();
    }
}

echo json_encode(
    $result,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
), PHP_EOL;

exit($result['ok'] ? 0 : 1);


function bridgeEvidence(string $root, string $environment): array
{
    $internalUrl = trim((string) (getenv('SIF_INTERNAL_INCIDENTS_URL') ?: ''));
    $internalPath = trim((string) (
        getenv('SIF_INTERNAL_INCIDENT_SIGNED_PATH') ?: '/api/incidents/manage.php'
    ));
    $internalKeyId = trim((string) (getenv('SIF_INTERNAL_API_KEY_ID') ?: ''));
    $internalCredential = (string) (getenv('SIF_INTERNAL_API_SECRET') ?: '');

    $panelUrl = trim((string) (getenv('SIF_PANEL_INCIDENTS_URL') ?: ''));
    $panelPath = trim((string) (
        getenv('SIF_PANEL_INCIDENTS_PATH') ?: '/sif/incidencies/'
    ));
    $panelKeyId = trim((string) (
        getenv('SIF_PANEL_LAUNCH_KEY_ID') ?: getenv('SIF_INTERNAL_API_KEY_ID') ?: ''
    ));
    $panelCredential = (string) (
        getenv('SIF_PANEL_LAUNCH_SECRET') ?: getenv('SIF_INTERNAL_API_SECRET') ?: ''
    );

    $checks = [
        'environment_not_production' => in_array($environment, ['test', 'preproduction'], true),
        'internal_url_configured' => $internalUrl !== '',
        'internal_signed_path_exact' => $internalPath === '/api/incidents/manage.php',
        'internal_key_id_configured' => $internalKeyId !== '',
        'internal_credential_strength' => strlen($internalCredential) >= 32,
        'panel_url_configured' => $panelUrl !== '',
        'panel_path_exact' => $panelPath === '/sif/incidencies/',
        'panel_key_id_configured' => $panelKeyId !== '',
        'panel_credential_strength' => strlen($panelCredential) >= 32,
        'internal_client_contract' => false,
        'panel_launch_contract' => false,
        'same_origin_surface_contract' => false,
    ];

    if (
        $checks['internal_url_configured']
        && $checks['internal_signed_path_exact']
        && $checks['internal_key_id_configured']
        && $checks['internal_credential_strength']
    ) {
        try {
            new SifInternalIncidentClient(
                $internalUrl,
                $internalPath,
                $internalKeyId,
                $internalCredential
            );
            $checks['internal_client_contract'] = true;
        } catch (Throwable) {
            $checks['internal_client_contract'] = false;
        }
    }

    if (
        $checks['panel_url_configured']
        && $checks['panel_path_exact']
        && $checks['panel_key_id_configured']
        && $checks['panel_credential_strength']
    ) {
        try {
            new SifPanelLaunchToken(
                $panelUrl,
                $panelPath,
                $panelKeyId,
                $panelCredential
            );
            $checks['panel_launch_contract'] = true;
        } catch (Throwable) {
            $checks['panel_launch_contract'] = false;
        }
    }

    $js = is_file($root . '/js/sif-verifactu.js')
        ? file_get_contents($root . '/js/sif-verifactu.js')
        : false;
    $page = is_file($root . '/sif-verifactu.php')
        ? file_get_contents($root . '/sif-verifactu.php')
        : false;

    if (is_string($js) && is_string($page)) {
        $checks['same_origin_surface_contract'] =
            str_contains($js, "const queryEndpoint = '/ajax/sif/sifIncidents.php';")
            && str_contains($js, "const launchEndpoint = '/ajax/sif/sifPanelLaunch.php';")
            && !str_contains($js, 'https://intranet.prisma.cat/ajax/sif/')
            && !str_contains($page, 'https://intranet.prisma.cat/js/')
            && !str_contains($page, 'https://intranet.prisma.cat/css/');
    }

    $failed = array_keys(array_filter(
        $checks,
        static fn (bool $ok): bool => !$ok
    ));

    return [
        'ok' => $failed === [],
        'scope' => 'uc-008-intranet-bridge-contract',
        'environment' => $environment,
        'internal_host' => is_string(parse_url($internalUrl, PHP_URL_HOST))
            ? strtolower((string) parse_url($internalUrl, PHP_URL_HOST))
            : null,
        'panel_host' => is_string(parse_url($panelUrl, PHP_URL_HOST))
            ? strtolower((string) parse_url($panelUrl, PHP_URL_HOST))
            : null,
        'read_only' => true,
        'production_authorized' => false,
        'checks' => $checks,
        'failed' => $failed,
    ];
}

function row(
    $id,
    $icona,
    $nom,
    $nivell,
    $url,
    $pare,
    $rols,
    $ordre
): array {
    return [
        'id' => (int) $id,
        'icon' => (string) $icona,
        'name' => (string) $nom,
        'level' => (int) $nivell,
        'url' => (string) $url,
        'parent_id' => (int) $pare,
        'roles' => (string) $rols,
        'order' => (int) $ordre,
    ];
}
