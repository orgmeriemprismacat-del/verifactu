<?php
declare(strict_types=1);
// CLI DEV only. Reads the deployed private configuration, WEB writer qualification
// and real INTRA tariffs. Does not execute a change or update DB/flags/grants.
if (PHP_SAPI!=='cli') { http_response_code(404); exit(1); }
require_once __DIR__.'/../app/IntranetRuntimeEnvironment.php';
try {
    IntranetRuntimeEnvironment::load();
    if (getenv('SIF_ENV')!=='development') throw new RuntimeException('DEV required');
    $hours=array_slice($argv,1);
    if ($hours===[]||count($hours)>20) throw new RuntimeException('Specify course hours');
    foreach ($hours as $hour) {
        if (!preg_match('/^[0-9]{1,6}(?:[.,][0-9]{1,8})?$/D',$hour)) throw new RuntimeException('Invalid course hours');
    }
    require_once __DIR__.'/../app/IntranetCourseChangeCommand.php';
    require_once __DIR__.'/../app/IntranetTransitionalCourseChangePricing.php';
    // Never print users, passwords, DSNs, raw parameters or student data.
    $writer=IntranetCourseChangeCommand::auditWriter();
    $configured=false;
    try { IntranetLegacyDatabaseConfig::read('WEB'); $configured=true; } catch (Throwable $e) {}
    $report=[
        'environment'=>'development',
        'writer'=>$writer,
        'writer_web_bundle_configured'=>$configured,
        'writer_user_configured'=>$configured||trim((string)getenv('INTRA_LEGACY_WEB_DB_USER'))!=='',
        'writer_password_configured'=>$configured||(string)getenv('INTRA_LEGACY_WEB_DB_PASSWORD')!=='',
        'tariffs'=>[],
    ];
    $ok=$writer==='QUALIFIED';
    foreach (array_unique($hours) as $hour) {
        $fee=IntranetTransitionalCourseChangePricing::auditFee($hour);
        $report['tariffs'][]=['hours'=>$hour]+$fee;
        $ok=$ok&&$fee['status']==='VERIFIED';
    }
    echo json_encode($report,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)."\n";
    exit($ok?0:1);
} catch (Throwable $error) {
    fwrite(STDERR,"NO-GO: DEV private runtime or audit unavailable; use valid course hours, no values published.\n");
    exit(1);
}
