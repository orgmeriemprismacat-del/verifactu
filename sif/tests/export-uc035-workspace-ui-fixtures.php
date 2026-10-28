<?php

declare(strict_types=1);

/**
 * Real UC035 v2 service DTOs for browser-contract tests.
 * Synthetic SQLite :memory: only; no config, migrations, network or hosting.
 * php sif/tests/export-uc035-workspace-ui-fixtures.php > /tmp/uc035-workspace-ui.json
 */
define('UC035_WORKSPACE_FIXTURES_ONLY', true);
require __DIR__ . '/run-uc035-workspace-sqlite.php';

$db=uwFixture();
$first=uwQuery($db,['action'=>'search','limit'=>2]);
$fixtures=[
    'search'=>$first,
    'search_next'=>uwQuery($db,['action'=>'search','limit'=>2,'cursor'=>$first['page']['next_cursor']]),
    'search_empty'=>uwQuery($db,['action'=>'search','filters'=>['number'=>'DOES-NOT-EXIST']]),
    'history'=>uwQuery($db,['action'=>'history','uuid_factura'=>UC035_INVOICE,'limit'=>2]),
    'history_complete'=>uwQuery($db,['action'=>'history','uuid_factura'=>UC035_INVOICE]),
    'record'=>uwQuery($db,['action'=>'record','record_id'=>'1','limit'=>2]),
    'chain'=>uwQuery($db,['action'=>'chain']),
    'export'=>uwQuery($db,['action'=>'export','query'=>['action'=>'search','limit'=>2],'reason'=>'Synthetic UI evidence']),
];
$bad=uwFixture();
$bad->exec("UPDATE fiscal_queue SET PAYLOAD_JSON='{broken' WHERE ID=1");
$bad->exec('UPDATE aeat_submission_attempt SET FACTURA_REGISTRE_ID=999 WHERE ID=1');
$fixtures['record_invalid_transport']=uwQuery($bad,['action'=>'record','record_id'=>'1']);
$bad->exec("UPDATE factura_registres SET PAYLOAD_JSON='{}' WHERE ID=2");
$fixtures['chain_fail']=uwQuery($bad,['action'=>'chain']);
$large=uwFixture();
uwAppendRecords($large,1,'9007199254740993');
$fixtures['record_bigint']=uwQuery($large,['action'=>'record','record_id'=>'9007199254740993']);
$nonpositive=uwNonpositiveFixture();
$fixtures['history_nonpositive']=uwQuery($nonpositive,['action'=>'history','uuid_factura'=>UC035_INVOICE,'limit'=>1]);
$fixtures['search_nonpositive']=uwQuery($nonpositive,['action'=>'search','limit'=>1]);
$nonpositive->exec('UPDATE fiscal_queue SET ID=-2 WHERE ID=1');
$nonpositive->exec('UPDATE fiscal_queue SET ID=0 WHERE ID=3');
$nonpositive->exec('UPDATE aeat_submission_attempt SET ID=-2,FISCAL_QUEUE_ID=-2 WHERE ID=1');
$fixtures['record_nonpositive']=uwQuery($nonpositive,['action'=>'record','record_id'=>'1']);
$fixtures['chain_incomplete']=uwQuery(uwIncompleteChainFixture(),['action'=>'chain']);
$badAnchor=uwSingleFixture();
$badAnchor->exec("UPDATE factura_registres SET FISCAL_ORDER=-1,HASH_FACT='PRIVATE_CORRUPT_HASH_TEXT' WHERE ID=1");
$fixtures['history_corrupt_anchor']=uwQuery($badAnchor,['action'=>'history','uuid_factura'=>UC035_INVOICE]);
$fixtures['search_corrupt_anchor']=uwQuery($badAnchor,['action'=>'search']);
echo json_encode($fixtures,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT),"\n";
