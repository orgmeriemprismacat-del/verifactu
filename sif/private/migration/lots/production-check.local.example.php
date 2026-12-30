<?php
declare(strict_types=1);
// Copy as production-check.local.php, private FTP 0600. Never commit secrets.
if(PHP_SAPI!=='cli'||!defined('PRISMA_MIGRATION_ANALYSIS'))exit(1);
return [
    'run'=>'prod-inspection-20261231-01',
    // Exact production schemas, never the DEV accounts. Use real host, port and credentials.
    'web'=>['schema'=>'web_prisma','dsn'=>'mysql:host=localhost;dbname=web_prisma;charset=utf8mb4','user'=>'','password'=>'','ca'=>'','pin'=>''],
    'factures'=>['schema'=>'factures','dsn'=>'mysql:host=localhost;dbname=factures;charset=utf8mb4','user'=>'','password'=>'','ca'=>'','pin'=>''],
    // Empty pin: discovery only, no identity approval. Compare fingerprint independently;
    // a mismatch with a supplied pin stops all queries. Remote hosts require verified TLS.
];
