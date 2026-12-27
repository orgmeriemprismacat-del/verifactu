<?php
declare(strict_types=1);
require_once __DIR__.'/../app/IntranetStudentNotesReader.php';
require_once __DIR__.'/../app/IntranetStudentProfileDetails.php';
function checkV12(bool $condition,string $message): void {if(!$condition) throw new RuntimeException($message);}
$html=IntranetStudentNotesReader::render([['ID'=>'12','observacio'=>'<script>alert(1)</script> & text','data'=>'2026-01-01','qui'=>'<b>Autor</b>']]);
checkV12(str_contains($html,'&lt;script&gt;')&&!str_contains($html,'<script>'),'Escape notes');
checkV12(str_contains($html,'id="amagar-12"')&&str_contains($html,'style="display:none"'),'Bounded hide and edit controls');
checkV12(str_contains(IntranetStudentNotesReader::render([]),'No n’hi ha cap.'),'Verified empty');
checkV12(!str_contains(IntranetStudentNotesReader::render(array_fill(0,1001,[])),'No n’hi ha cap.'),'No false empty');
checkV12(str_contains($html,'data-v12-notes-state="ready"'),'Verified notes state');
foreach (['limit'=>IntranetStudentNotesReader::render(array_fill(0,1001,[])),'unavailable'=>IntranetStudentNotesReader::unavailable()] as $state=>$status) {
    checkV12(str_contains($status,'data-v12-notes-state="'.$state.'"')&&str_contains($status,'v12-retry-notes'),'Retryable state');
    checkV12(!str_contains($status,'afegir-observacio')&&!str_contains($status,'amagar-observacio'),'Unverified notes cannot advertise mutation');
}
checkV12(str_contains(IntranetStudentNotesReader::SQL,'BINARY DNI=BINARY ?')&&str_contains(IntranetStudentNotesReader::SQL,'VISIBLE=1'),'Exact visible scope');
checkV12(count(IntranetStudentProfileDetails::LABELS)===3,'V12 document type and countries');
echo "PASS native notes, escaped text, exact scope and optional V12 fields\n";
