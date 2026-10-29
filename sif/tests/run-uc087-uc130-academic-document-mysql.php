<?php
declare(strict_types=1);
/** PREPARED ONLY. Inherits the isolated Docker guard; native/SQL execution deferred. */
define('UC130_OWNER_FIXTURE_ONLY', true);
$fixture = require __DIR__.'/run-uc130-owner-consumer-mysql.php';
extract($fixture, EXTR_SKIP);
[$grant] = $setup([410]);
$legacy = $consumer->consume($sif,$web,$commercial,$grant);
// This DDL belongs only to the explicitly guarded synthetic fixture.
$web->exec('ALTER TABLE inscripcions MODIFY DNI VARCHAR(30), ADD TIPUS_DOCUMENT VARCHAR(24) NULL, ADD PAIS_EMISSOR_DOCUMENT CHAR(2) NULL');
$sif->exec('ALTER TABLE commercial_operation_party MODIFY NIF_CIF VARCHAR(30) NULL');
$unknown = $consumer->consume($sif,$web,$commercial,$grant);
check($legacy['owner_intents'][0]['uuid_intent']===$unknown['owner_intents'][0]['uuid_intent'], 'NULL metadata must preserve the proven legacy receipt');
[$grant] = $setup([410]);
$number = str_repeat('A',29).'1';
$web->prepare('UPDATE inscripcions SET DNI=?,TIPUS_DOCUMENT=?,PAIS_EMISSOR_DOCUMENT=? WHERE ID=410')->execute([$number,'PASSAPORT','FR']);
$one = $consumer->consume($sif,$web,$commercial,$grant);
$two = $consumer->consume($sif,$web,$commercial,$grant);
check($one['owner_intents'][0]['uuid_intent']===$two['owner_intents'][0]['uuid_intent'], 'Typed replay duplicated intent');
$frozen = json_decode($sif->query('SELECT SNAPSHOT_JSON FROM redsys_payment_intent')->fetchColumn(),true,64,JSON_THROW_ON_ERROR);
check($frozen['inscription']['DNI']===$number && $frozen['inscription']['TIPUS_DOCUMENT']==='PASSAPORT'
    && $frozen['inscription']['PAIS_EMISSOR_DOCUMENT']==='FR', 'Typed metadata did not reach the real owner snapshot');
check($sif->query("SELECT NIF_CIF FROM commercial_operation_party WHERE PARTY_ROLE='PARTICIPANT'")->fetchColumn()===$number, 'Academic number lost before staging');
foreach ([['B'.substr($number,1),'PASSAPORT','FR'],[$number,'DOC_ID_ESTRANGER','FR'],[$number,'PASSAPORT','DE'],[$number,null,null]] as $changed) {
    $web->prepare('UPDATE inscripcions SET DNI=?,TIPUS_DOCUMENT=?,PAIS_EMISSOR_DOCUMENT=? WHERE ID=410')->execute($changed);
    rejects(fn()=>$consumer->consume($sif,$web,$commercial,$grant),'academic document changed');
    check((int)$sif->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn()===1, 'Conflict created another intent');
}
$web->prepare('UPDATE inscripcions SET DNI=?,TIPUS_DOCUMENT=?,PAIS_EMISSOR_DOCUMENT=? WHERE ID=410')->execute([$number,'PASSAPORT','FR']);
settleOwner($sif,$one['owner_intents'][0]['ds_order'],'75.01');
$completed = $consumer->consume($sif,$web,$commercial,$grant);
check($completed['owner_intents'][0]['uuid_intent']===$one['owner_intents'][0]['uuid_intent'], 'Completed replay replaced receipt');
$web->exec("UPDATE inscripcions SET PAIS_EMISSOR_DOCUMENT='DE' WHERE ID=410");
rejects(fn()=>$consumer->consume($sif,$web,$commercial,$grant),'academic document changed');
[$grant] = $setup([410]);
$web->exec('ALTER TABLE inscripcions DROP COLUMN PAIS_EMISSOR_DOCUMENT');
rejects(fn()=>$consumer->consume($sif,$web,$commercial,$grant),'schema is partial');
check((int)$sif->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn()===0, 'Partial schema created intent');
echo "UC087/UC130 prepared canonical owner snapshot/replay fixture PASS\n";
