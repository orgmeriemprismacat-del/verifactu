<?php
declare(strict_types=1);
// Comprova la distribució sense carregar local.php ni obrir cap connexió.
define('PRISMA_BATCH_PRIVATE',true);
$lots=dirname(__DIR__);
$payRoot=dirname($lots,3);
require $lots.'/bootstrap.php';
foreach(['public/migracio.php','public/.htaccess','private/migration/lots/cron.php',
    'private/migration/incremental-dev/panell/mapa.json','private/migration/produccio/engine.php'] as $path)
    lotAssert(is_file($payRoot.'/'.$path),'MISSING_'.$path);
$cfg=require $lots.'/local.example.php';
lotAssert($cfg['permit']===null&&$cfg['environment']===''&&$cfg['state']===$payRoot.'/private/migration-data/state','INACTIVE');
$dev=require dirname($lots).'/incremental-dev/panell/local.example.php';
$prod=require dirname($lots).'/produccio/config.example.php';
foreach([$dev,$prod] as $engine){
    lotAssert($engine['sif_root']===$payRoot&&$engine['vault']===$payRoot.'/private/documents','PAY_PATH');
}
lotAssert($dev['plan']===$prod['private'].'/plan.jsonl'&&$prod['authorization']===null&&$dev['apply_digest']===null,'DEFAULTS');
$rules=file_get_contents($payRoot.'/public/.htaccess');
$allow=strpos($rules,'RewriteRule ^migracio\.php$ - [END]');
$fallback=strpos($rules,'RewriteRule ^ pay-web.php [END]');
lotAssert($allow!==false&&$fallback!==false&&$allow<$fallback,'REWRITE');
lotAssert(substr_count($rules,'CGIPassAuth On')===1&&str_contains($rules,"<Files \"migracio.php\">\n    CGIPassAuth On\n</Files>"),'CGI_AUTH_SCOPE');
$forward=strpos($rules,'RewriteRule ^migracio\\.php$ - [E=HTTP_AUTHORIZATION:%1]');
lotAssert($forward!==false&&$forward<$allow&&substr_count($rules,'E=HTTP_AUTHORIZATION:')===1,'BASIC_FORWARD_SCOPE');
lotAssert(!file_exists($lots.'/migracio.php'),'DUPLICATE');
echo "PAY FTP layout OK\n";


