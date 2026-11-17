<?php

declare(strict_types=1);

/** Offline contract: no BD, SMTP, AEAT, files fiscals ni cron real. */
$root=dirname(__DIR__);
$names=[
    'pagaments-redsys-processar-cua.php' => 'comvive-redsys-queue-cron.php',
    'factures-enviar-registres-aeat.php' => 'comvive-postpayment-aeat-worker.php',
    'factures-generar-pdf.php' => 'comvive-batch-postpayment-pdf.php',
    'correus-confirmacio-pagament-curs.php' => 'comvive-postpayment-course-mail.php',
    'correus-resguards-pack-grup.php' => 'comvive-postpayment-receipt-mail.php',
    'correus-pagaments-denegats.php' => 'comvive-postpayment-denied-mail.php',
    'avisos-interns-curs-preparar-cua.php' => 'comvive-course-legacy-notice-plan.php',
    'correus-avisos-interns-curs.php' => 'comvive-course-legacy-notice-mail.php',
    'correus-descomptes-documentals.php' => 'comvive-batch-discount-evidence-notices.php',
    'correus-validacions-usoc.php' => 'comvive-batch-usoc-secretary-notifications.php',
    'correus-docent-novell.php' => 'comvive-batch-novice-secretary-notifications.php',
    'correus-incidencies-aeat.php' => 'comvive-aeat-incident-mail.php',
];
$manifest=json_decode((string)file_get_contents($root.'/config/pay-domain-deployment.json'),true);
if(!is_array($manifest)||!is_array($manifest['sifFiles']??null))throw new RuntimeException('Invalid release manifest');
$paths=$manifest['sifFiles'];
if(count($paths)!==count(array_unique($paths)))throw new RuntimeException('Duplicate manifest entries');
if(!in_array('scripts/cron/README.md',$paths,true))throw new RuntimeException('Missing cron index in manifest');
$actual=glob($root.'/scripts/cron/*.php')?:[];
if(count($actual)!==count($names))throw new RuntimeException('Unexpected alias count');
foreach($names as $file=>$legacy){
    $alias='scripts/cron/'.$file;
    if(!is_file($root.'/'.$alias)||!is_file($root.'/scripts/'.$legacy))throw new RuntimeException('Missing alias or legacy wrapper');
    $src=(string)file_get_contents($root.'/'.$alias);
    if(!str_contains($src,"PHP_SAPI !== 'cli'")
        || !str_contains($src,"require dirname(__DIR__) . '/".$legacy."';")
        || str_contains($src,'->send(')||str_contains($src,'->claim(')||str_contains($src,'new PDO('))
        throw new RuntimeException('Unexpected behavior inside alias');
    if(!in_array($alias,$paths,true)||!in_array('scripts/'.$legacy,$paths,true))
        throw new RuntimeException('Missing deploy manifest entry');
}
echo 'Comvive readable cron aliases: '.count($names).' PASS (no external IO)',PHP_EOL;
