<?php
if(!defined('PRISMA_BATCH_PRIVATE'))exit(1);
// Copia privada local.php de cada PAY. Seleccionar explícitament l'entorn i emplenar la connexió.
$environment='';
$engine=match($environment){
    'development'=>require dirname(__DIR__).'/incremental-dev/panell/local.example.php',
    'production'=>require dirname(__DIR__).'/produccio/config.example.php',
    default=>[],
};
// Afegir els paràmetres privats a $engine només en local.php.
return [
    'environment'=>$environment, // development o production
    'user'=>'','password_hash'=>'', // operador exclusiu, password_hash
    'cron_hash'=>'', // només si s'utilitza cron HTTPS autenticat
    'state'=>dirname(__DIR__,2).'/migration-data/state', // ruta absoluta privada 0700, exclusiva de l'entorn
    'run'=>'', // identificador únic del tall i fase, mínim 12 caràcters
    'config'=>$engine,
    'size'=>25,
    'scope'=>'', // DEV, WEB, DOCUMENTS, CHECK, INITIAL_WEB o INITIAL_DOCUMENTS
    'tables'=>[], // WEB/CHECK, ordre de dependència; INITIAL_WEB: []/['*'] o només ['inscripcions']
    'initial_manifest'=>null, // INITIAL_WEB: manifest SHA-256 privat generat des de GESTIO; size=500
    'manifests'=>[], // DOCUMENTS / INITIAL_DOCUMENTS, empremtes en ordre de dependència
    'document_plan'=>null, // INITIAL_DOCUMENTS: SHA del pla coordinat DEV → PROD; llista exacta de manifests
    'interval'=>60, // segons entre inicis del cron, 0 per a lots consecutius
    'reserve_minutes'=>null, // temps extern de validació i retorn
    'margin_percent'=>25,
    'samples'=>[], // per classe, segons per lot complet de cada fase en assaig equivalent
    'permit'=>null, // autorització extraordinària lligada a l'empremta i la caducitat
];
