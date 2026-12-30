<?php
if(PHP_SAPI!=='cli')exit(1);
return [
 'evidence'=>'/private/migracio/evidencies','sif_root'=>'/private/sif','vault'=>'/private/documents',
 'plan'=>'/private/migracio/plan.jsonl','sha256'=>'',
 'servers'=>['sif_dev'=>'','web_dev'=>'','gestio_dev'=>''],
 'web_dev'=>['dsn'=>'mysql:host=;dbname=web_dev;charset=utf8mb4','user'=>'','password'=>''],
 'gestio_dev'=>['dsn'=>'mysql:host=;dbname=gestio_dev;charset=utf8mb4','user'=>'','password'=>''],
 'start'=>1,'limit'=>1,'apply_digest'=>null
];
