<?php
declare(strict_types=1);
require __DIR__.'/../app/IntranetLegacyEnrollmentInvoices.php';
function check($value,string $label): void { if (!$value) throw new RuntimeException($label); echo "PASS $label\n"; }
$row=['id'=>1,'tipus'=>'R','num'=>'TEST/1','data'=>'2023-10-12','generada'=>'2023-10-12 11:00:00','rao'=>'<script>test</script>','cif'=>'TEST','adreca'=>'Carrer','cp'=>'00000','poblacio'=>'Test','concepte1'=>'Curs & materials','concepte2'=>'Segona línia','import'=>'-45.50'];
$second=array_replace($row,['id'=>2,'tipus'=>'A','num'=>'TEST/2','import'=>'90.00']);
$draft=array_replace($row,['id'=>3,'generada'=>null]);
$rows=IntranetLegacyEnrollmentInvoices::project([$row,$second,$draft]);
check(count($rows)===3 && $rows[0]['total']==='-45.50' && $rows[0]['rectificative']===true && $rows[1]['rectificative']===false && $rows[1]['copy_available']===true,'multiple documents and signed amounts');
check($rows[2]['copy_available']===false && $rows[2]['preview_available']===true,'draft metadata permits informational preview, never a copy');
check($rows[0]['preview_available']===true,'issued also previewable');
check(!IntranetLegacyEnrollmentInvoices::project([array_replace($draft,['num'=>''])])[0]['preview_available'],'missing number not previewable');
$draftHtml=IntranetLegacyEnrollmentInvoices::preview($draft);
check(str_contains($draftHtml,'VISTA INFORMATIVA') && str_contains($draftHtml,'NO ÉS UNA FACTURA EMESA') && !str_contains($draftHtml,'ÉS CÒPIA') && str_contains($draftHtml,'Data registrada:'),'preview is not represented as a fiscal copy');
try { IntranetLegacyEnrollmentInvoices::pdf($draft); throw new LogicException('draft PDF accepted'); } catch (RuntimeException $e) {check($e->getCode()===409,'draft PDF rejected even without renderer');}
check(!IntranetLegacyEnrollmentInvoices::project([array_replace($row,['generada'=>'0000-00-00'])])[0]['copy_available'],'zero generated marker not issued');
check(IntranetLegacyEnrollmentInvoices::project([])===[],'empty exact WEB group');
$html=IntranetLegacyEnrollmentInvoices::html($row);
check(str_contains($html,'ÉS CÒPIA') && str_contains($html,'12/10/2023') && str_contains($html,'-45.50 €'),'copy retains original number date and negative amount');
check(str_contains($html,'&lt;script&gt;') && !str_contains($html,'<script>') && str_contains($html,'Curs &amp; materials'),'escaped original fields');
try { IntranetLegacyEnrollmentInvoices::html($draft); throw new LogicException('draft accepted'); } catch (RuntimeException $e) {check($e->getCode()===409,'draft rejected by document renderer');}
try { IntranetLegacyEnrollmentInvoices::project([$row,$row]); throw new LogicException('duplicate accepted'); } catch (RuntimeException $e) {check($e->getCode()===409,'duplicate ID refused');}
try { IntranetLegacyEnrollmentInvoices::project(array_fill(0,51,$row)); throw new LogicException('limit accepted'); } catch (RuntimeException $e) {check($e->getCode()===409,'no silent truncation');}

check(str_contains(IntranetLegacyEnrollmentInvoices::preview($row),'Content-Security-Policy'),'HTML preview independent of PDF renderer with CSP');
check(in_array(IntranetLegacyEnrollmentInvoices::pdfReadiness(),['READY','VENDOR_MISSING','LOGO_MISSING','PHP_EXTENSIONS_MISSING'],true),'fixed PDF readiness diagnostic');

check(IntranetLegacyEnrollmentInvoices::isCompletePdf("%PDF-1.4\n%%EOF\n"),'complete PDF accepted');
check(!IntranetLegacyEnrollmentInvoices::isCompletePdf('%PDF-1.4 truncated'),'truncated PDF rejected');
check(!IntranetLegacyEnrollmentInvoices::isCompletePdf('JSON %%EOF'),'non-PDF rejected');
check(!IntranetLegacyEnrollmentInvoices::isCompletePdf('%PDF-1.4'.str_repeat('x',20971520).'%%EOF'),'oversized PDF rejected');

$listSql=IntranetLegacyEnrollmentInvoices::selectionSql(false);
$documentSql=IntranetLegacyEnrollmentInvoices::selectionSql(true);
check(!str_contains($listSql,'f.cif') && !str_contains($listSql,'f.concepte1') && str_contains($documentSql,'f.cif') && str_contains($documentSql,'f.concepte1'),'list minimizes billing PII; document selects original fields');
check(str_contains(IntranetLegacyEnrollmentInvoices::groupSql(),'i.ID=? AND BINARY i.DNI=BINARY ? LIMIT 2')
    && !str_contains(IntranetLegacyEnrollmentInvoices::groupSql(),'factures')
    && str_contains($listSql,'FROM factures f WHERE f.factura_relacionada=?')
    && str_contains($documentSql,'FROM factures f WHERE f.factura_relacionada=?'),'exact WEB group and separate GESTIO document scope');
check(IntranetLegacyEnrollmentInvoices::sqlDiagnostic(1142)==='Permisos de lectura WEB insuficients.' && IntranetLegacyEnrollmentInvoices::sqlDiagnostic(1054)==='Esquema de factures WEB no disponible o incompatible.' && IntranetLegacyEnrollmentInvoices::sqlDiagnostic(2006)==='Connexió de lectura WEB no disponible.','fixed database diagnostics');
check(IntranetLegacyEnrollmentInvoices::sqlDiagnostic(1146,'GESTIO')==='Esquema de factures GESTIÓ no disponible o incompatible.','correct owner for historical error');
check(IntranetLegacyEnrollmentInvoices::projectGroup([['LEGACY_GROUP'=>'123']])===123,'exact positive group');
foreach ([null,'',0,'0'] as $value) check(IntranetLegacyEnrollmentInvoices::projectGroup([['LEGACY_GROUP'=>$value]])===null,'no legacy reference');
foreach ([[],[['LEGACY_GROUP'=>'123'],['LEGACY_GROUP'=>'456']],[['LEGACY_GROUP'=>'-1']],[['LEGACY_GROUP'=>'not-a-group']]] as $bad) {
    try { IntranetLegacyEnrollmentInvoices::projectGroup($bad); throw new LogicException('invalid group accepted'); }
    catch (RuntimeException $error) { check($error->getCode()===409,'ambiguous, absent or invalid WEB row rejected'); }
}
$reads=0;$history=0;
$result=IntranetLegacyEnrollmentInvoices::readVerifiedGroup(static function()use(&$reads):?int{++$reads;return null;},static function()use(&$history):array{++$history;return [];});
check($result===['group'=>null,'rows'=>[]] && $reads===2 && $history===0,'no GESTIO lookup without WEB group; confirm negative snapshot');
$reads=0;$history=0;
$result=IntranetLegacyEnrollmentInvoices::readVerifiedGroup(static function()use(&$reads):int{++$reads;return 123;},static function(int $group)use(&$history,$row):array{++$history;check($group===123,'only group derived from WEB reaches GESTIO');return [$row];});
check($result===['group'=>123,'rows'=>[$row]] && $reads===2 && $history===1,'revalidate exact group before returning rows');
$reads=0;
try { IntranetLegacyEnrollmentInvoices::readVerifiedGroup(static function()use(&$reads):int{return ++$reads===1?123:456;},static fn(int $group):array=>[$row]); throw new LogicException('stale group accepted'); }
catch (RuntimeException $error) { check($error->getCode()===409,'changed group never exposes stale documents'); }

$reads=0;
try { IntranetLegacyEnrollmentInvoices::readVerifiedGroup(static function()use(&$reads):?int{return ++$reads===1?null:123;},static function():array{throw new LogicException('no history lookup for absent group');}); throw new LogicException('stale absence accepted'); }
catch (RuntimeException $error) { check($error->getCode()===409,'group linked during negative read requires refresh'); }
