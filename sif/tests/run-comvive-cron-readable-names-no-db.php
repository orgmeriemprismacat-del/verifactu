<?php

declare(strict_types=1);

/** Offline contract: no BD, SMTP, AEAT, files fiscals ni cron real. */
$root=dirname(__DIR__);
$names=[
    'pagaments-redsys-processar-cua.php' => 'comvive-redsys-queue-cron.php',
    'aeat/factures-enviar-registres-aeat.php' => 'comvive-postpayment-aeat-worker.php',
    'factures-generar-pdf.php' => 'comvive-batch-postpayment-pdf.php',
    'correus-confirmacio-pagament-curs.php' => 'comvive-postpayment-course-mail.php',
    'correus-resguards-pack-grup.php' => 'comvive-postpayment-receipt-mail.php',
    'correus-pagaments-denegats.php' => 'comvive-postpayment-denied-mail.php',
    'avisos-interns-curs-preparar-cua.php' => 'comvive-course-legacy-notice-plan.php',
    'correus-avisos-interns-curs.php' => 'comvive-course-legacy-notice-mail.php',
    'correus-descomptes-documentals.php' => 'comvive-batch-discount-evidence-notices.php',
    'correus-validacions-usoc.php' => 'comvive-batch-usoc-secretary-notifications.php',
    'correus-docent-novell.php' => 'comvive-batch-novice-secretary-notifications.php',
    'aeat/correus-incidencies-aeat.php' => 'comvive-aeat-incident-mail.php',
    'aeat/factures-enviar-registres-aeat-lot20.php' => 'comvive-aeat-batch20.php',
    'correus-confirmacio-pagament-regal.php' => 'comvive-postpayment-receipt-mail.php',
    'correus-factures-manuals.php' => 'comvive-manual-invoice-mail.php',
];
$manifest=json_decode((string)file_get_contents($root.'/config/pay-domain-deployment.json'),true);
if(!is_array($manifest)||!is_array($manifest['sifFiles']??null))throw new RuntimeException('Invalid release manifest');
$paths=$manifest['sifFiles'];
if(count($paths)!==count(array_unique($paths)))throw new RuntimeException('Duplicate manifest entries');
if(!in_array('scripts/cron/README.md',$paths,true))throw new RuntimeException('Missing cron index in manifest');
$folders=[
    'pagaments-redsys-processar-cua.php' => 'pagaments',
    'factures-generar-pdf.php' => 'factures',
    'correus-factures-manuals.php' => 'factures',
    'correus-confirmacio-pagament-curs.php' => 'correus',
    'correus-confirmacio-pagament-regal.php' => 'correus',
    'correus-resguards-pack-grup.php' => 'correus',
    'correus-pagaments-denegats.php' => 'correus',
    'avisos-interns-curs-preparar-cua.php' => 'correus',
    'correus-avisos-interns-curs.php' => 'correus',
    'correus-descomptes-documentals.php' => 'correus',
    'correus-validacions-usoc.php' => 'correus',
    'correus-docent-novell.php' => 'correus',
    'devolucions-conciliar-cobraments.php' => 'devolucions',
    'devolucions-conciliar-principal-regal.php' => 'devolucions',
    'devolucions-acreditar-titularitat.php' => 'devolucions',
    'devolucions-preparar-titularitat.php' => 'devolucions',
    'devolucions-publicar-peticions.php' => 'devolucions',
    'alertes-errors-workers.php' => 'supervisio',
];
foreach($names as $file=>$legacy){
    if(isset($folders[$file])) $names[$folders[$file].'/'.$file]=$legacy;
}
$standalone=[
    'alertes-errors-workers.php',
    'proves/factures-manuals-preflight.php',
    'proves/factures-manuals-qa-pura.php',
    'devolucions-conciliar-cobraments.php',
    'devolucions-conciliar-principal-regal.php',
    'devolucions-acreditar-titularitat.php',
    'devolucions-preparar-titularitat.php',
    'devolucions-publicar-peticions.php',
];
foreach($standalone as $file){
    if(isset($folders[$file])) $standalone[]=$folders[$file].'/'.$file;
}
$actual=[];
$iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
    $root.'/scripts/cron',FilesystemIterator::SKIP_DOTS
));
foreach($iterator as $file){
    if($file->isFile() && $file->getExtension()==='php'){
        $actual[]=str_replace(DIRECTORY_SEPARATOR,'/',substr($file->getPathname(),strlen($root.'/scripts/cron/')));
    }
}
$expected=array_merge(array_keys($names),$standalone);
sort($actual); sort($expected);
if($actual!==$expected)throw new RuntimeException('Unexpected recursive cron inventory');
$declared=array_values(array_filter($paths,static fn(string $p):bool=>
    str_starts_with($p,'scripts/cron/') && str_ends_with($p,'.php')));
$expectedPaths=array_map(static fn(string $p):string=>'scripts/cron/'.$p,$expected);
sort($declared); sort($expectedPaths);
if($declared!==$expectedPaths)throw new RuntimeException('Cron manifest inventory mismatch');
foreach($names as $file=>$legacy){
    $alias='scripts/cron/'.$file;
    if(!is_file($root.'/'.$alias)||!is_file($root.'/scripts/'.$legacy))throw new RuntimeException('Missing alias or legacy wrapper');
    $src=(string)file_get_contents($root.'/'.$alias);
    $depth=str_contains($file,'/') ? 2 : 1;
    $requirePrefix=$depth===2 ? 'require dirname(__DIR__,2).' : 'require dirname(__DIR__).';
    $compact=preg_replace('/\s+/','',$src);
    $expectedRequire=preg_replace('/\s+/','',$requirePrefix."'/".$legacy."';");
    if(!str_contains($src,"PHP_SAPI !== 'cli'")
        || !is_string($compact) || !str_contains($compact,$expectedRequire)
        || str_contains($src,'->send(')||str_contains($src,'->claim(')||str_contains($src,'new PDO('))
        throw new RuntimeException('Unexpected behavior inside alias');
    if(!in_array($alias,$paths,true)||!in_array('scripts/'.$legacy,$paths,true))
        throw new RuntimeException('Missing deploy manifest entry');
}
echo 'Comvive readable cron aliases: '.count($names).' plus '.count($standalone).' standalone PASS (no external IO)',PHP_EOL;
