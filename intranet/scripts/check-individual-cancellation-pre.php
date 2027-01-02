<?php
declare(strict_types=1);

// Read-only hosting diagnostic. Never use an enrollment, send requests or print secrets.
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require_once __DIR__.'/../app/IntranetRuntimeEnvironment.php';
require_once __DIR__.'/../app/EnrollmentCancellationRuntime.php';
require_once __DIR__.'/../app/SifInternalApiClient.php';

$stage='RUNTIME';
try {
    IntranetRuntimeEnvironment::load();
    if (getenv('SIF_ENV')!=='preproduction') throw new RuntimeException();
    $stage='PAYMENT_FENCE';
    if (!EnrollmentCancellationRuntime::environmentAllowed()) throw new RuntimeException();
    $stage='CANCELLATION_UI';
    if (!EnrollmentCancellationRuntime::transitionalEnabled()) throw new RuntimeException();
    $stage='PAY_CLIENT_CONFIG';
    SifInternalApiClient::forIndividualCancellation();
    $stage='WEB_CONNECTION_AND_GRANTS';
    $web=EnrollmentCancellationRuntime::webForCancellation();
    $stage='WEB_JOURNAL';
    $web->query('SELECT enrollment_id,request_id,actor,source_hash,input_hash,decision_json,phase,
        created_at,updated_at FROM intra_course_cancellation_2008 WHERE 1=0')->closeCursor();
    if ($web->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
        AND TABLE_NAME='intra_course_cancellation_2008'")->fetchColumn()!=='InnoDB') throw new RuntimeException();
    $stage='MOODLE_CURRENT_AND_PREVIOUS';
    EnrollmentCancellationRuntime::inspectCampuses($web);
    echo "OK PRE · Configuració local de PAY, permisos WEB, registre de baixes i lectura dels dos campus.\n";
    echo "Cal validar per separat la sessió, els permisos de l’operador, PAY remot i els efectes de la baixa.\n";
    echo getenv('INTRA_CANCELLATION_2008_PAID')==='1'?"INTRA_PAID=ON\n":"INTRA_PAID=OFF\n";
} catch (Throwable $failure) {
    fwrite(STDERR,"UC006_PRE_CHECK_FAILED ".$stage."\n");
    exit(1);
}
