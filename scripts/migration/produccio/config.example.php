<?php
if (PHP_SAPI !== 'cli') exit(1);
return [
    'sif_root'=>'', 'private'=>'', 'vault'=>'',
    // Només els lectors de gestio i intranet_prisma i l'escriptor de web.
    // factures es resol mitjançant ConnectionFactory::make del PAY productiu.
    'connections'=>[],
    'pins'=>[], // esquema => ['server'=>UUID, 'account'=>CURRENT_USER()]
    'release'=>'', // commit de la versió coordinada
    'backup'=>'', // SHA-256 del rebut privat de còpies i restauració provada
    'snapshot'=>'', // identificador del tall congelat
    'request'=>[], // WEB o conjunt d'operacions documentals amb justificants
    'authorization'=>null,
];
