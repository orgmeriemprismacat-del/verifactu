<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit(2); }

require_once dirname(__DIR__).'/src/Repository/EnrollmentFamilyHistoryEvidenceReader.php';
require_once dirname(__DIR__,2).'/intranet/app/IntranetEnrollmentKindReader.php';
use Prisma\Sif\Repository\EnrollmentFamilyHistoryEvidenceReader as Reader;

$n=0;
$check=static function(bool $ok,string $label) use (&$n):void {
    if (!$ok) throw new RuntimeException($label);
    ++$n;
};
$reject=static function(callable $fn,string $label) use ($check):void {
    try { $fn(); } catch (DomainException $error) { $check(true,$label); return; }
    catch (RuntimeException $error) { $check($error->getCode()===409,$label); return; }
    throw new RuntimeException('Unexpected acceptance: '.$label);
};
$group=['ID'=>11,'DNI'=>'TEST-A','IDPAG'=>91,'TIPUS_INSC'=>'G','ANY'=>2026,'MES'=>'01','CURS'=>'C01',
    'Grup'=>'A','ESTAT'=>'C','MARKERS'=>null,'NOM'=>'Primera persona','COGNOMS'=>'Prova','CORREU'=>'a@example.invalid','TITOL'=>'Curs original','HORES'=>30];
$second=array_replace($group,['ID'=>12,'DNI'=>'TEST-B','ESTAT'=>'1','NOM'=>'Segona persona','CORREU'=>'b@example.invalid']);
$changed=array_replace($group,['ID'=>13,'MES'=>'02','CURS'=>'C02','TIPUS_INSC'=>'I','ESTAT'=>'1','TITOL'=>'Curs nou']);
$rows=[$group,$second,$changed];
$event=['SOURCE_ENROLLMENT_ID'=>11,'TARGET_ENROLLMENT_ID'=>13,'STATUS'=>'COMPLETED','ACADEMIC_COMPLETED_AT'=>'2026-02-01 01:02:03'];
$origins=Reader::resolve($rows,[11,12],[$event],91,'G');
$check($origins===[['id'=>11,'origin'=>11],['id'=>12,'origin'=>12],['id'=>13,'origin'=>11]],'Exact current and historical group lineage');
$check(Reader::fingerprint($rows)===IntranetEnrollmentKindReader::familyFingerprint($rows),'SIF and INTRA fingerprint equivalent');
$check(Reader::fingerprint($rows)===Reader::fingerprint(array_reverse($rows)),'Stable ordered fingerprint');
$reject(static fn()=>Reader::resolve($rows,[11,12],[],91,'G'),'No fabricated family from shared IDPAG');
$reject(static fn()=>Reader::resolve($rows,[11,12],[array_replace($event,['STATUS'=>'REVIEW'])],91,'G'),'Incomplete event');
$reject(static fn()=>Reader::resolve($rows,[11,12],[array_replace($event,['ACADEMIC_COMPLETED_AT'=>null])],91,'G'),'No academic completion');
$reject(static fn()=>Reader::resolve($rows,[11,12],[$event,$event],91,'G'),'Duplicate edge');
$reject(static fn()=>Reader::resolve([$group,$second,array_replace($changed,['DNI'=>'TEST-C'])],[11,12],[$event],91,'G'),'Wrong student');
$reject(static fn()=>Reader::resolve([$group,$second,array_replace($changed,['IDPAG'=>92])],[11,12],[$event],91,'G'),'Different order');
$reject(static fn()=>Reader::resolve([$group,$second,array_replace($changed,['TIPUS_INSC'=>'P'])],[11,12],[$event],91,'G'),'Another commercial family');
$reject(static fn()=>Reader::resolve([$group,array_replace($second,['MES'=>'03']),$changed],[11,12],[$event],91,'G'),'Contradictory original group edition');
$reject(static fn()=>Reader::resolve([...$rows,array_replace($changed,['ID'=>14])],[11,12],[$event],91,'G'),'Unrelated row');
$reject(static fn()=>Reader::resolve([...$rows,array_replace($changed,['ID'=>14])],[11,12],[$event,array_replace($event,['TARGET_ENROLLMENT_ID'=>14])],91,'G'),'Fork');
$reject(static fn()=>Reader::resolve([$group,$second,array_replace($changed,['ESTAT'=>'C'])],[11,12],[$event],91,'G'),'Missing successor');
$pack=array_replace($group,['TIPUS_INSC'=>'P','MARKERS'=>'PACK|9']);
$pack2=array_replace($pack,['ID'=>12,'CURS'=>'C03','ESTAT'=>'1']);
$pack3=array_replace($changed,['MARKERS'=>'PACK|9']);
$check(count(Reader::resolve([$pack,$pack2,$pack3],[11,12],[$event],91,'P'))===3,'PACK roots preserve original components');
$reject(static fn()=>Reader::resolve([$pack,array_replace($pack2,['DNI'=>'OTHER']),$pack3],[11,12],[$event],91,'P'),'PACK cannot include someone else');
$line=['UUID_LINE'=>'line-a','LINE_TYPE'=>'PRODUCT','PRODUCT_TYPE'=>'CURS','PRODUCT_CODE'=>'C01','PRODUCT_EDITION'=>'2026/01',
    'SNAPSHOT_JSON'=>json_encode(['source_type'=>'INSCRIPCIO','source_id'=>11,'idpag'=>91,'pack_id'=>9])];
$check(Reader::lineIds([$line],[11=>$pack],91,9)===[11=>'line-a'],'Exact immutable source line');
$reject(static fn()=>Reader::lineIds([$line,$line],[11=>$pack],91,9),'Duplicate commercial line');
$reject(static fn()=>Reader::lineIds([array_replace($line,['PRODUCT_EDITION'=>'2026/02'])],[11=>$pack],91,9),'Wrong original course');
$reject(static fn()=>Reader::lineIds([$line],[11=>$pack],91,10),'Wrong pack code');
$contact=['NOM'=>'Responsable','COGNOMS'=>'Prova','DNI'=>'RESP','CORREU'=>'r@example.invalid'];
$evidence=['state'=>'VERIFIED','fingerprint'=>Reader::fingerprint($rows),'origins'=>$origins,
    'contact_fingerprint'=>hash('sha256',json_encode(array_values($contact),JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE))];
$html=IntranetEnrollmentKindReader::render($group,$rows,$contact,null,'UNAVAILABLE',$evidence);
$check(str_contains($html,'Històric de compra verificat') && str_contains($html,'Curs original') && str_contains($html,'Curs nou'),'Reconciled group history');
$check(str_contains($html,'Canvi verificat') && str_contains($html,'sense dades personals') && str_contains($html,'b@example.invalid'),'Current participants and anonymous edition history');
$reject(static fn()=>IntranetEnrollmentKindReader::render($group,$rows,array_replace($contact,['DNI'=>'NEW']),null,'UNAVAILABLE',$evidence),'Responsible changed after SIF proof');
$reject(static fn()=>IntranetEnrollmentKindReader::render($group,[$group,$second,array_replace($changed,['Grup'=>'B'])],$contact,null,'UNAVAILABLE',$evidence),'Stale SIF proof');
$reject(static fn()=>IntranetEnrollmentKindReader::render($group,$rows,$contact,null,'UNAVAILABLE',array_replace($evidence,['origins'=>[['id'=>11,'origin'=>11],['id'=>12,'origin'=>11],['id'=>13,'origin'=>11]]])),'Contradictory lineage identity');
$reject(static fn()=>IntranetEnrollmentKindReader::render($group,$rows,$contact),'Unverified mixed family fails closed');
echo 'ENROLLMENT_FAMILY_HISTORY_EVIDENCE: '.$n.' PASS (no DB)'.PHP_EOL;
