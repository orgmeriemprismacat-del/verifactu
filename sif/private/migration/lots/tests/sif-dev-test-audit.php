<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/sif-dev-test-audit-cron.php';
function yes(bool $ok):void{if(!$ok)throw new RuntimeException('AUDIT_TEST');}
$C=SifDevTestAudit::class;
yes($C::markers(['IDEMPOTENCY_KEY'=>'fixture-123','BILLING_EMAIL'=>'student@example.org','DESCRIPCIO_OPERACIO'=>'contestació'],['IDEMPOTENCY_KEY','BILLING_EMAIL','DESCRIPCIO_OPERACIO'])===['IDEMPOTENCY_KEY','BILLING_EMAIL']);
yes($C::markers(['BILLING_NOM_RAO'=>'Prova Formació'],['BILLING_NOM_RAO'])===['BILLING_NOM_RAO']);
yes($C::markers(['IDEMPOTENCY_KEY'=>'MIG3|CHARGE|123','DS_ORDER'=>'123456789012'],['IDEMPOTENCY_KEY','DS_ORDER'])===[]);
$f=['UUID_FACTURA'=>'uuid','IDEMPOTENCY_KEY'=>'historical','ESTAT_FACTURA'=>'HISTORICAL','ESTAT_AEAT'=>'NO_VERIFACTU','SOURCE_CHANNEL'=>'MIGRACIO'];
$c=['SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','SOURCE_ID'=>'42','UUID_FACTURA'=>'uuid','IDEMPOTENCY_KEY'=>'historical'];
$source=['42'=>['id'=>'42']];$match=static fn(array $a,array $b):bool=>$a['id']==='42'&&$b['UUID_FACTURA']==='uuid';
yes($C::invoiceEvidence($f,[$c],$source,$match)==='ORIGINAL_FIELDS_MATCH');
yes($C::invoiceEvidence($f,[],$source,$match)==='NO_ORIGINAL_CLAIM_REVIEW');
yes($C::invoiceEvidence($f,[$c,$c],$source,$match)==='MULTIPLE_CLAIMS_REVIEW');
yes($C::invoiceEvidence($f,[$c],[],$match)==='ORIGINAL_MISSING_REVIEW');
yes($C::invoiceEvidence($f,[array_replace($c,['IDEMPOTENCY_KEY'=>'different'])],$source,$match)==='CLAIM_MISMATCH_REVIEW');
yes($C::invoiceEvidence($f,[$c],$source,static fn()=>false)==='ORIGINAL_FIELDS_DIFFER_REVIEW');
yes($C::invoiceEvidence(array_replace($f,['SOURCE_CHANNEL'=>'WEB']),[$c],$source,$match)==='NATIVE_OR_UNPROVEN_REVIEW');
yes($C::rootEvidence('payment_transaction',['SOURCE_CHANNEL'=>'MIGRATION','IDEMPOTENCY_KEY'=>'MIG3|CHARGE|1'])==='MIGRATION_MARKER_UNVERIFIED');
yes($C::rootEvidence('redsys_payment_intent',['DS_ORDER'=>'1234'])==='ORIGIN_NOT_PROVEN_BY_THIS_AUDIT');
yes(!$C::has(['factura'=>['ID']],'factura',['ID','UUID_FACTURA']));
yes($C::has(['factura'=>['ID','UUID_FACTURA']],'factura',['ID']));
$r=$C::report(['run'=>'example','roots'=>['factura'=>['marker_candidates'=>2]],'relationships'=>['link'=>['status'=>'QUERY_UNVERIFIED','orphans'=>null]]],'IN_PROGRESS');
yes($r['database_writes']===0&&$r['production_writes']===0&&$r['go']==='NO_GO'&&$r['marker_candidates']===2&&$r['relationships']['link']['orphans']===null);
echo "SIF DEV TEST AUDIT CLASSIFICATION, NON-DELETION AND REDACTION PASS\n";
