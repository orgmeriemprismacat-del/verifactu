<?php
declare(strict_types=1);

// Execute actual Intranet methods with connection/Mail doubles; no DB or SMTP.
require __DIR__ . '/fixtures/gestio-admin-routing-doubles.php';
$temporary = sys_get_temp_dir() . '/gestio-admin-routing-' . bin2hex(random_bytes(8));
mkdir($temporary, 0700);
$source = (string) file_get_contents(dirname(__DIR__) . '/Intranet.php');
file_put_contents($temporary . '/Intranet.php', $source);
foreach (['LegacyConnexioWeb.php', 'AdministrativeGestioConnection.php', 'IntranetProva.php'] as $dependency) {
    file_put_contents($temporary . '/' . $dependency, "<?php\n// Classes already supplied by the isolated routing fixture.\n");
}
require $temporary . '/Intranet.php';
$passed = 0;
function adminRouteCheck(bool $condition, string $label): void
{
    global $passed;
    if (!$condition) throw new RuntimeException('FAIL ' . $label);
    ++$passed;
}
function adminRouteClosed(): void
{
    foreach (AdminRoutingFixture::$connections as $connection) {
        adminRouteCheck(!$connection->connected, 'connection closed after method');
    }
}
try {
    $intranet = new Intranet(serialize(new AdminRoutingActor()));
    $html = $intranet->mostrarObservacionsGenerals_resultatCerca('SYNTHETIC');
    adminRouteCheck(str_contains($html, 'GESTIO observation'), 'original administrative values rendered');
    adminRouteCheck(AdminRoutingFixture::$calls === [['GESTIO', 'buscarObsGeneral', ['SYNTHETIC']]],
        'observation list only GESTIO');
    adminRouteClosed();
    $intranet->afegirObservacioGeneral_resultatCerca('new synthetic observation', 'SYNTHETIC', 'synthetic actor');
    adminRouteCheck(AdminRoutingFixture::$observations[72]['observacio'] === 'new synthetic observation',
        'original insert parameters retained');
    $intranet->amagarObservacioGeneral_resultatCerca(72);
    adminRouteCheck(AdminRoutingFixture::$observations[72]['VISIBLE'] === 0, 'hide changes original visibility only');
    adminRouteClosed();
    AdminRoutingFixture::$calls = [];
    $html = $intranet->__mostrarPage_WEB_Trobades_TaulaAvis();
    adminRouteCheck(str_contains($html, 'Synthetic meeting') && str_contains($html, 'Old synthetic meeting'),
        'WEB event catalog still renders both cohorts');
    adminRouteCheck(array_column(AdminRoutingFixture::$calls, 0) === ['WEB', 'WEB', 'GESTIO', 'WEB', 'GESTIO'],
        'event detail WEB, recipient counts GESTIO in both cohorts');
    adminRouteClosed();
    AdminRoutingFixture::$calls = [];
    ob_start();
    try { $intranet->avisInscritsTrobada(51); }
    finally { ob_end_clean(); }
    adminRouteCheck(array_column(AdminRoutingFixture::$calls, 0) === ['WEB', 'GESTIO', 'GESTIO'],
        'notification path event detail WEB, recipients/read and sent-state/update GESTIO');
    adminRouteCheck(AdminRoutingFixture::$mail === ['recipient@example.invalid'], 'only in-memory Mail double called');
    adminRouteCheck(AdminRoutingFixture::$calls[2] === ['GESTIO', 'updMailTrob', ['recipient@example.invalid', 51]],
        'existing sent-state parameters retained');
    adminRouteClosed();
    foreach (['buscarObsGeneral', 'insertObsGeneral', 'updHideObsGeneral', 'obtInscTrob', 'updMailTrob'] as $operation) {
        AdminRoutingFixture::$failOperation = $operation;
        try {
            if ($operation === 'buscarObsGeneral') $intranet->mostrarObservacionsGenerals_resultatCerca('SYNTHETIC');
            elseif ($operation === 'insertObsGeneral') $intranet->afegirObservacioGeneral_resultatCerca('new', 'SYNTHETIC', 'actor');
            elseif ($operation === 'updHideObsGeneral') $intranet->amagarObservacioGeneral_resultatCerca(72);
            elseif ($operation === 'obtInscTrob') $intranet->__mostrarPage_WEB_Trobades_TaulaAvis();
            else {
                ob_start();
                try { $intranet->avisInscritsTrobada(51); }
                finally { ob_end_clean(); }
            }
            throw new LogicException('Missing expected synthetic failure');
        } catch (RuntimeException $error) {
            adminRouteCheck($error->getMessage() === 'synthetic statement failure', 'expected operation failure propagated');
        }
        adminRouteClosed();
    }
    AdminRoutingFixture::$failOperation = null;
    AdminRoutingFixture::$failAdminConnect = true;
    $before = count(AdminRoutingFixture::$mail);
    try { $intranet->avisInscritsTrobada(51); throw new LogicException('Missing configuration rejection'); }
    catch (RuntimeException $error) { adminRouteCheck($error->getCode() === 503, 'missing GESTIO fails before Mail'); }
    adminRouteCheck(count(AdminRoutingFixture::$mail) === $before, 'no Mail call on administrative configuration failure');
    adminRouteClosed();
} finally {
    foreach (['Intranet.php', 'LegacyConnexioWeb.php', 'AdministrativeGestioConnection.php', 'IntranetProva.php'] as $file) {
        unlink($temporary . '/' . $file);
    }
    rmdir($temporary);
}
echo 'RESULT ' . $passed . " PASS / 0 FAIL\n";
