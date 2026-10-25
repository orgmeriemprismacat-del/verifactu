<?php
declare(strict_types=1);
/** Load only reviewed class declarations; no constructors/config/DB/network. */
require dirname(__DIR__).'/src/autoload.php';
$root=dirname(__DIR__,2);
$evidence=json_decode(file_get_contents($root.'/documentacio/05-proves-i-evidencies/UC-130/2026-10-25-pay-dependency-repair.json'),true,512,JSON_THROW_ON_ERROR);
$loaded=0;
foreach($evidence['entries'] as $entry){
    $file=$entry['destination']??$entry['path'];
    if(!str_starts_with($file,'sif/src/')||!str_ends_with($file,'.php'))continue;
    if(!hash_equals($entry['source_sha256'],hash_file('sha256',$root.'/'.$file)))throw new RuntimeException('Reviewed source drift: '.$file);
    $name='Prisma\\Sif\\'.str_replace('/','\\',substr($file,8,-4));
    if(!class_exists($name)&&!interface_exists($name)&&!enum_exists($name))throw new RuntimeException('Missing reviewed runtime declaration: '.$name);
    $declaration=new ReflectionClass($name);
    if(realpath($declaration->getFileName())!==realpath($root.'/'.$file))throw new RuntimeException('Autoload resolved a different source: '.$name);
    ++$loaded;
}
if($loaded===0)throw new RuntimeException('No promoted SIF declarations exercised');
echo "UC130 promoted runtime declarations: $loaded PASS (actual autoload; no constructors or runtime handlers)\n";
