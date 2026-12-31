<?php
declare(strict_types=1);
define('PRISMA_MIGRATION_ANALYSIS',true);
require_once dirname(__DIR__).'/production-check.php';
require_once dirname(__DIR__).'/initial-evidence.php';
function echeck(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
function efixture():array{
    return ['id'=>'100','factura_relacionada'=>'101','tipus'=>'A','any'=>'2024','ordre'=>'4','num'=>'A2024/4',
        'data'=>'2024-01-01 10:00:00','generada'=>'2024-01-02','E_FACT'=>'0','entitat'=>'Asso','forma_pagament'=>'TPV',
        'import'=>'40.00','concepte1'=>'Curs','concepte2'=>'Matrícula','rao'=>'Test','cif'=>'TEST','adreca'=>'Test','cp'=>'00000','poblacio'=>'Test'];
}
$r=efixture();$digest=MigrationInitialSource::invoice($r);
$v=MigrationInitialEvidence::fiscal($r,$digest,1);
echeck($v['document_state']==='GENERATION_DATE_OBSERVED'&&$v['profile']==='ASSO_ORDINARY_RENDERER_CANDIDATE','ordinary original, no bridge table');
echeck($v['approved']===false&&$v['settlement']===null&&$v['country']===null&&$v['before']===null,'no fabricated facts');
echeck($v['printed_exemption_candidate']==='20.1.9'&&$v['observed_total_cents']===4000&&!isset($v['billing']),'only template clue');
$duplicate=MigrationInitialEvidence::fiscal($r,$digest,2);
echeck($duplicate['document_state']==='GENERATION_DATE_OBSERVED'&&$duplicate['profile']==='EXCEPTION_REVIEW'&&in_array('DUPLICATE_OR_AMBIGUOUS_INVOICE_IDENTITY',$duplicate['reasons'],true),'date remains observed, duplicate identity cannot be candidate');
$r['generada']=null;$digest=MigrationInitialSource::invoice($r);
$v=MigrationInitialEvidence::fiscal($r,$digest,1);
echeck($v['document_state']==='REFERENCE_WITHOUT_GENERATION_DATE_CANDIDATE'&&$v['profile']==='REFERENCE_ONLY_REVIEW'&&$v['printed_exemption_candidate']===null&&!$v['approved'],'absent date does not authorize or certify non-emission');
$r['generada']='0000-00-00';
echeck(MigrationInitialEvidence::fiscal($r,$digest,1)['document_state']==='REFERENCE_WITHOUT_GENERATION_DATE_CANDIDATE','legacy zero date');
$r['generada']='2024-02-31';
echeck(MigrationInitialEvidence::fiscal($r,$digest,1)['document_state']==='DOCUMENT_STATE_REVIEW','invalid date distinct');
$r=efixture();$r['E_FACT']='1';
echeck(MigrationInitialEvidence::fiscal($r,$digest,1)['document_state']==='GENERATION_DATE_OBSERVED','E_FACT not VeriFactu classification');
$r['factura_relacionada']='0';
$v=MigrationInitialEvidence::fiscal($r,$digest,1);
echeck($v['family']===null&&$v['profile']==='EXCEPTION_REVIEW','missing original family never fabricate bridge');
$member=['ID'=>'1','IDPAG'=>'9','FACTURA_RELACIONADA'=>'10','TIPUS_INSC'=>'I','TIPUS_DESC'=>'0','INSC CURS'=>'1',
    'A_PAGAR'=>'40.00','PAGAMENT'=>'40.00','DATA_BAIXA'=>null,'FRACCIONAT'=>'0','DATA_INSC'=>'2024-01-01 00:01:00'];
$m=['cols'=>array_keys($member),'pk'=>['ID']];
$course=['n'=>'1','end'=>'2025-01-01','price'=>4000,'price_id'=>'3'];$prices=['3'=>['amount'=>4000,'from'=>'2023-01-01 00:00:00','to'=>'2025-01-01 23:59:59']];
$a=MigrationInitialEvidence::member($member,$m,$course,$prices,'2026-12-31');
echeck($a['price_evidence']==='DATED_PRICE_MATCH_CANDIDATE'&&$a['lane']===MigrationProductionCheck::LANES[2],'dated candidate');
$member['ID']='2';$member['PAGAMENT']='0.00';$member['TIPUS_INSC']='P';
$b=MigrationInitialEvidence::member($member,$m,$course,$prices,'2026-12-31');
$g=MigrationInitialEvidence::group([$a,$b]);
echeck($g['member_count']===2&&$g['lane']===MigrationProductionCheck::LANES[0]&&$g['observed_paid_cents']===4000&&$g['settlement']===null&&!$g['approved']&&$g['price_profile']==='ORIGINAL_TERMS_REQUIRED','group priority and no settlement');
$member['TIPUS_INSC']='I';$member['TIPUS_DESC']='4';
echeck(MigrationInitialEvidence::member($member,$m,$course,$prices,'2026-12-31')['price_evidence']==='TERMS_REVIEW','USOC');
$member['TIPUS_DESC']='0';$member['DATA_INSC']='2026-01-01 00:00:00';
echeck(MigrationInitialEvidence::member($member,$m,$course,$prices,'2026-12-31')['price_evidence']==='TERMS_REVIEW','expired tariff');
echeck(!MigrationInitialEvidence::validTime('2024-02-31 00:00:00'),'invalid date');
$r=efixture();
$dev=['UUID_FACTURA'=>'fake','ESTAT_FACTURA'=>'HISTORICAL','ESTAT_AEAT'=>'NO_VERIFACTU','SOURCE_CHANNEL'=>'MIGRACIO','NUM_VISIBLE'=>$r['num'],'DATA_EMISSIO'=>$r['data'],'E_FACT'=>$r['E_FACT'],'TOTAL'=>'40.00','BILLING_NOM_RAO'=>$r['rao'],'BILLING_NIF_CIF'=>$r['cif'],'BILLING_ADRECA'=>$r['adreca'],'BILLING_CP'=>$r['cp'],'BILLING_POBLACIO'=>$r['poblacio']];
echeck(MigrationInitialEvidence::devObservation($r,[$dev])==='DEV_ORIGINAL_FIELDS_MATCH_UNVERIFIED','DEV candidate not proof');
$r['generada']=null;
echeck(MigrationInitialEvidence::fiscal($r,MigrationInitialSource::invoice($r),1)['document_state']==='REFERENCE_WITHOUT_GENERATION_DATE_CANDIDATE'&&MigrationInitialEvidence::devObservation($r,[$dev])==='DEV_ORIGINAL_FIELDS_MATCH_UNVERIFIED','DEV comparison stays separate from original generation marker');
$dev['TOTAL']='45.00';echeck(MigrationInitialEvidence::devObservation($r,[$dev])==='DEV_ORIGINAL_FIELDS_DIFFER_REVIEW','DEV mismatch');
$dev['SOURCE_CHANNEL']='WEB';echeck(MigrationInitialEvidence::devObservation($r,[$dev])==='DEV_NOT_ISOLATED_HISTORICAL_REVIEW','DEV tests not trusted');
$cron=file_get_contents(dirname(__DIR__).'/initial-evidence-cron.php');
$helper=file_get_contents(dirname(__DIR__).'/initial-evidence.php');
echeck(!preg_match('/\b(?:FROM|JOIN)\s+`?(?:facts_rels|fact_rels)\b/i',$cron.$helper),'no legacy/future bridge table read');
echeck(MigrationInitialEvidence::FORMAT==='GESTIO_INITIAL_EVIDENCE_DRAFT_V2'&&MigrationInitialEvidence::DIRECTORY==='evidence-v2','V2 does not reuse finished fiscal state V1');
echeck(!str_contains($cron,'MigrationAnalysisDb::open(')&&!str_contains($cron,'prodJob(')&&!str_contains($cron,'productionRead(')
    &&str_contains($cron,'prepareSource(')&&str_contains($cron,"'approved_documents'=>0"),'source only, no apply');
echo "PASS initial evidence: original states, duplicate identity, independent legacy generation marker, no original bridge dependence, group priority, tariff hints and no fiscal approval\n";
