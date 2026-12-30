<?php
if(!defined('PRISMA_BATCH_PRIVATE'))exit(1);
return [
    'environment'=>'', // development o production
    'user'=>'','password_hash'=>'', // operador exclusiu, password_hash
    'cron_hash'=>'', // només si s'utilitza cron HTTPS autenticat
    'state'=>'', // ruta absoluta privada 0700, exclusiva de l'entorn
    'run'=>'', // identificador únic del tall i fase, mínim 12 caràcters
    'config'=>[], // valors de la plantilla del motor, sense incloure'n el guard CLI
    'size'=>25,
    'scope'=>'', // DEV, WEB, DOCUMENTS o CHECK
    'tables'=>[], // WEB, en ordre de dependència o ['*'] per a totes
    'manifests'=>[], // DOCUMENTS, empremtes en ordre de dependència
    'interval'=>60, // segons entre inicis del cron, 0 per a lots consecutius
    'reserve_minutes'=>null, // temps extern de validació i retorn
    'margin_percent'=>25,
    'samples'=>[], // per classe, segons per lot complet de cada fase en assaig equivalent
    'permit'=>null, // autorització extraordinària lligada a l'empremta i la caducitat
];
