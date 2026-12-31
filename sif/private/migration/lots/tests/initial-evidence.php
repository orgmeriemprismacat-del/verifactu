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
$rel=['ID'=>'99','FACTURA_RELACIONADA'=>'101','TIPUS'=>'A','ANY'=>'2024','ORDRE'=>'4','ENTITAT'=>'Asso','FORMA_PAGAMENT'=>'TPV','ESTAT'=>'generada','E_FACT'=>'0','obs_digest'=>null];
$v=MigrationInitialEvidence::fiscal($r,$digest,[$rel],1);
echeck($v['document_state']==='GENERATED_NON_VERIFACTU_OBSERVED'&&$v['profile']==='ASSO_ORDINARY_RENDERER_CANDIDATE','ordinary');
echeck($v['approved']===false&&$v['settlement']===null&&$v['country']===null&&$v['before']===null,'no fabricated facts');
echeck($v['printed_exemption_candidate']==='20.1.9'&&$v['observed_total_cents']===4000&&!isset($v['billing']),'only template clue');
$rel2=$rel;$rel2['ID']='100';
$multi=MigrationInitialEvidence::fiscal($r,$digest,[$rel,$rel2],1);
echeck($multi['document_state']==='GENERATED_NON_VERIFACTU_OBSERVED','multiple coherent unique relations');
echeck($multi['relation_digest']===MigrationInitialEvidence::fiscal($r,$digest,[$rel2,$rel],1)['relation_digest'],'order stable');
echeck(MigrationInitialEvidence::fiscal($r,$digest,[$rel,$rel],1)['document_state']==='DOCUMENT_STATE_REVIEW','duplicate');
echeck(MigrationInitialEvidence::fiscal($r,$digest,[$rel],2)['document_state']==='DOCUMENT_STATE_REVIEW','duplicate fiscal identity');
echeck(MigrationInitialEvidence::fiscal($r,$digest,[],1)['document_state']==='DOCUMENT_STATE_REVIEW','missing relation');
$rel2['ESTAT']='no_generada';
echeck(MigrationInitialEvidence::fiscal($r,$digest,[$rel,$rel2],1)['document_state']==='DOCUMENT_STATE_REVIEW','mixed');
$rel['ESTAT']='no_generada';$r['generada']=null;$digest=MigrationInitialSource::invoice($r);
$v=MigrationInitialEvidence::fiscal($r,$digest,[$rel],1);
echeck($v['document_state']==='REFERENCE_NOT_GENERATED_CANDIDATE'&&$v['profile']==='REFERENCE_ONLY_REVIEW'&&$v['printed_exemption_candidate']===null&&!$v['approved'],'not generated');
$r['generada']='2024-01-01';
echeck(MigrationInitialEvidence::fiscal($r,$digest,[$rel],1)['document_state']==='DOCUMENT_STATE_REVIEW','conflicting date');
$rel['ESTAT']='verifactu';
echeck(MigrationInitialEvidence::fiscal($r,$digest,[$rel],1)['document_state']==='VERIFACTU_REVIEW','never import VF');
$rel['ESTAT']='generada';$rel['FACTURA_RELACIONADA']='999';
echeck(MigrationInitialEvidence::fiscal($r,$digest,[$rel],1)['document_state']==='DOCUMENT_STATE_REVIEW','different family');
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
echeck(MigrationInitialEvidence::devObservation($r,[$dev],'GENERATED_NON_VERIFACTU_OBSERVED')==='DEV_ORIGINAL_FIELDS_MATCH_UNVERIFIED','DEV candidate not proof');
echeck(MigrationInitialEvidence::devObservation($r,[$dev],'REFERENCE_NOT_GENERATED_CANDIDATE')==='DEV_RECONSTRUCTION_OF_NOT_GENERATED_REFERENCE_REVIEW','DEV cannot turn reference into invoice');
$dev['TOTAL']='45.00';echeck(MigrationInitialEvidence::devObservation($r,[$dev],'GENERATED_NON_VERIFACTU_OBSERVED')==='DEV_ORIGINAL_FIELDS_DIFFER_REVIEW','DEV mismatch');
$dev['SOURCE_CHANNEL']='WEB';echeck(MigrationInitialEvidence::devObservation($r,[$dev],'GENERATED_NON_VERIFACTU_OBSERVED')==='DEV_NOT_ISOLATED_HISTORICAL_REVIEW','DEV tests not trusted');
$cron=file_get_contents(dirname(__DIR__).'/initial-evidence-cron.php');
echeck(!str_contains($cron,'MigrationAnalysisDb::open(')&&!str_contains($cron,'prodJob(')&&!str_contains($cron,'productionRead(')
    &&str_contains($cron,'prepareSource(')&&str_contains($cron,"'approved_documents'=>0"),'source only, no apply');
echo "PASS initial evidence: original states, duplicate identity, coherent relations, generation conflicts, group priority, tariff hints and no fiscal approval\n";
