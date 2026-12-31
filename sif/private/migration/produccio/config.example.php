<?php
if (PHP_SAPI !== 'cli'&&!defined('PRISMA_BATCH_PRIVATE')) exit(1);
$pay=dirname(__DIR__,3);
return [
    'sif_root'=>$pay, 'private'=>$pay.'/private/migration-data', 'vault'=>$pay.'/private/documents',
    // INITIAL_WEB / INITIAL_DOCUMENTS / CHECK: lector gestio i escriptor web.
    // Els altres modes conserven el lector intranet_prisma.
    // factures es resol mitjançant ConnectionFactory::make del PAY productiu.
    'connections'=>[],
    'pins'=>[], // INITIAL_* / CHECK: exactament gestio, web, factures; altres modes: també intranet_prisma.
    // rol => ['server'=>UUID, 'account'=>CURRENT_USER()]
    // Si es confirma web_prisma com destí físic, pins['web']['schema']='web_prisma'.
    // Ha de coincidir exactament amb DATABASE() i amb els pins del rebut de còpia.
    'release'=>'', // commit de la versió coordinada
    'backup'=>'', // Rebut de còpia/restauració si disponible; no inventar hash
    'cutover'=>null, // Només les dues càrregues inicials: renúncia explícita amb tall real i caducitat
    'snapshot'=>'', // identificador del tall congelat
    'document_plan'=>null, // INITIAL_DOCUMENTS directe: SHA del pla coordinat privat
    'request'=>[], // WEB o conjunt d'operacions documentals amb justificants
    'authorization'=>null,
];
