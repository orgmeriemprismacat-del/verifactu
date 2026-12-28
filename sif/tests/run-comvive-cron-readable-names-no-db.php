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
$standalone=[
    'alertes-errors-workers.php',
    'proves/factures-manuals-preflight.php',
    'proves/factures-manuals-qa-pura.php',
    'devolucions-preparar-titularitat.php',
    'devolucions-acreditar-titularitat.php',
    'devolucions-publicar-peticions.php',
    'devolucions-conciliar-cobraments.php',
    'devolucions-conciliar-quarantena.php',
    'devolucions-conciliar-principal-regal.php',
];
// Authority-side wrappers must exist, but must never deploy on PAY.
$authorityOnly=[
    'devolucions-emetre-acreditacions.php',
    'devolucions-preparar-peticions.php',
    'devolucions-emetre-peticions.php',
];
$actual=[];
$iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
    $root.'/scripts/cron',FilesystemIterator::SKIP_DOTS
));
foreach($iterator as $file){
    if($file->isFile() && $file->getExtension()==='php'){
        $actual[]=str_replace(DIRECTORY_SEPARATOR,'/',substr($file->getPathname(),strlen($root.'/scripts/cron/')));
    }
}
$expected=array_merge(array_keys($names),$standalone,$authorityOnly);
sort($actual); sort($expected);
if($actual!==$expected)throw new RuntimeException('Unexpected recursive cron inventory');
$declared=array_values(array_filter($paths,static fn(string $p):bool=>
    str_starts_with($p,'scripts/cron/') && str_ends_with($p,'.php')));
$expectedPaths=array_map(static fn(string $p):string=>'scripts/cron/'.$p,array_merge(array_keys($names),$standalone));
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
echo 'Comvive readable cron aliases: '.count($names).' plus '.count($standalone).' PAY standalone plus '.count($authorityOnly).' authority-only PASS (no external IO)',PHP_EOL;
