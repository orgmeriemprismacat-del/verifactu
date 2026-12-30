<?php
if(PHP_SAPI!=='cli'&&!defined('PRISMA_BATCH_PRIVATE'))exit(1);
$pay=dirname(__DIR__,4);
$private=$pay.'/private';
return [
 'evidence'=>$private.'/migration-data/evidencies','sif_root'=>$pay,'vault'=>$private.'/documents',
 'plan'=>$private.'/migration-data/plan.jsonl','sha256'=>'',
 'servers'=>['sif_dev'=>'','web_dev'=>'','gestio_dev'=>''],
 'web_dev'=>['dsn'=>'mysql:host=;dbname=web_dev;charset=utf8mb4','user'=>'','password'=>''],
 'gestio_dev'=>['dsn'=>'mysql:host=;dbname=gestio_dev;charset=utf8mb4','user'=>'','password'=>''],
 'start'=>1,'limit'=>1,'apply_digest'=>null
];
