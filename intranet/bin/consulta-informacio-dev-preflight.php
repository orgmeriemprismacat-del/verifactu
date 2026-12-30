<?php
declare(strict_types=1);
// Private CLI only. No student row, no write, no new environment settings.
if (PHP_SAPI!=='cli') {http_response_code(404);exit(2);}
require_once __DIR__.'/../app/IntranetRuntimeEnvironment.php';
IntranetRuntimeEnvironment::load();
if (getenv('SIF_ENV')!=='development') {fwrite(STDERR,"DEV only\n");exit(2);}
require_once __DIR__.'/../app/IntranetConsultaInformacioFields.php';
require_once __DIR__.'/../app/IntranetStudentPersonalEditor.php';
require_once __DIR__.'/../app/IntranetEnrollmentPaymentReader.php';
require_once __DIR__.'/../app/IntranetConsultaInformacioEdit.php';
require_once __DIR__.'/../app/IntranetLegacyEnrollmentInvoices.php';
$failures=0;
function consultaInfoProbe(string $name,callable $test): void
{
    global $failures;
    try {
        $result=$test();
        echo $name.' '.($result??'PASS').PHP_EOL;
    } catch (Throwable $error) {
        ++$failures;
        // Private CLI diagnostics only: show the fixed stage, never credentials.
        $auditStage=$error instanceof IntranetStudentAuditJournalUnavailable?' stage='.$error->stage:'';
        echo $name.' FAIL class='.get_class($error).$auditStage
            .($error instanceof mysqli_sql_exception?' mysql_errno='.(int)$error->getCode().' sqlstate='.$error->getSqlState():'').PHP_EOL;
        if ($error instanceof IntranetStudentAuditJournalUnavailable && $error->stage==='CONFIG_NOT_INDEPENDENT') {
            // Same captured evidence as the failed admission, never re-read
            // or print a credential, hash, length, DSN or connection detail.
            foreach ($error->duplicateProfiles??[] as $key)
                echo 'EDITOR_INTRA_AUDIT_CONFIG duplicate_profile='.$key.PHP_EOL;
        }
    }
}
// Prepare exact production queries; do not execute anything that reads a student.
$web=null;
consultaInfoProbe('WEB_READER',function() use (&$web):void {
    $web=new ConnexioWeb();$web->connectarBD();
});
if ($web!==null && $web->connexio instanceof mysqli) {
    try {
        foreach ([
            'WEB_FIELDS'=>IntranetConsultaInformacioFields::enrollmentSql([]),
            'EDITOR_BASE'=>IntranetStudentPersonalEditor::snapshotSql('enrollment'),
            'WEB_PAYMENT'=>IntranetEnrollmentPaymentReader::SQL,
            'WEB_IDENTITY_CONFLICT'=>IntranetConsultaInformacioFields::CAMPUS_IDENTITY_CONFLICT_SQL,
            'WEB_LEGACY_INVOICE_GROUP'=>IntranetLegacyEnrollmentInvoices::groupSql(),
        ] as $name=>$sql) {
            consultaInfoProbe($name,static function()use($web,$sql):void{$web->prepareIndependent($sql)->close();});
        }
        consultaInfoProbe('WEB_HUMAN_NOTES_COLUMN',static function()use($web):string{
            $stmt=$web->prepareIndependent(IntranetConsultaInformacioFields::OPTIONAL_COLUMNS_SQL);
            try {
                $table='inscripcions';
                if(!$stmt->bind_param('s',$table)||!$stmt->execute()||!$stmt->store_result()||!$stmt->bind_result($name))
                    throw new RuntimeException('schema');
                $columns=[];while($stmt->fetch()===true) $columns[]=$name;
                return in_array('OBSERVACIONS_HUMANES',$columns,true)?'PRESENT':'ABSENT_OR_NOT_VISIBLE (optional)';
            }finally{$stmt->close();}
        });
    } finally {$web->desconectarBD();}
}
consultaInfoProbe('GESTIO_FOLLOWUP',static function():void {
    require_once __DIR__.'/../app/ConnexioGestio.php';
    $db=new ConnexioGestio();
    try {$db->connectarBD();$db->prepareIndependent(IntranetConsultaInformacioFields::FOLLOWUP_SELECTED_EDITION_SQL)->close();}
    finally {$db->desconectarBD();}
});
consultaInfoProbe('GESTIO_LEGACY_INVOICE_SCHEMA',static function():void {
    require_once __DIR__.'/../app/ConnexioGestio.php';
    $db=new ConnexioGestio();
    try {
        $db->connectarBD();
        $db->prepareIndependent(IntranetLegacyEnrollmentInvoices::selectionSql(false).' ORDER BY f.id LIMIT 51')->close();
        $db->prepareIndependent(IntranetLegacyEnrollmentInvoices::selectionSql(true).' AND f.id=? LIMIT 2')->close();
    } finally { $db->desconectarBD(); }
});
consultaInfoProbe('INTRA_TERMS_HISTORY',static function():void {
    require_once __DIR__.'/../app/ConnexioIntranet.php';
    $db=new ConnexioIntranet();
    try {$db->connectarBD();$db->prepareIndependent('SELECT created_at,command_json,result_json,mail_state,actor FROM intra_course_terms WHERE enrollment_id=? AND idpag=? LIMIT 0')->close();}
    finally {$db->desconectarBD();}
});
consultaInfoProbe('EDITOR_ICONV',static function():void {if(!function_exists('iconv')) throw new RuntimeException('iconv');});
if (IntranetConsultaInformacioEdit::enabled()) {
    consultaInfoProbe('EDITOR_AUDIT_REQUIREMENTS',static function():void{
        if (strlen((string)getenv('INTRA_CONSULTA_INFO_EDIT_AUDIT_SECRET'))<32
            || !function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')) throw new RuntimeException('audit');
    });
    consultaInfoProbe('EDITOR_INTRA_AUDIT_SCHEMA',static function():void {
        require_once __DIR__.'/../app/IntranetStudentAuditJournal.php';
        $db=IntranetStudentAuditJournal::open();
        try {
            // Preparation only, checks effective privileges and schema without
            // inserting an intent or updating any real audit row.
            foreach ([
                "INSERT INTO intra_student_edit_audit (audit_kind,request_key,actor,enrollment_id,scope,fields_json,nonce_hex,encrypted_change,change_digest,outcome) VALUES (?,?,?,?,?,?,?,?,?,'UNKNOWN')",
                "UPDATE intra_student_edit_audit SET outcome=?,finished_at=CURRENT_TIMESTAMP WHERE audit_kind=? AND request_key=? AND outcome='UNKNOWN'",
            ] as $sql) {
                $stmt=$db->connexio->prepare($sql);
                if(!$stmt) throw new RuntimeException('audit writer preparation');
                $stmt->close();
            }
        } finally {$db->desconectarBD();}
    });
    consultaInfoProbe('EDITOR_WEB_SCHEMA',static function():void {
        require_once __DIR__.'/../app/LegacyConnexioWeb.php';
        $db=new LegacyConnexioWeb();
        try {
            $db->connectarBD();
            if ($db->nomBD!=='web_dev') throw new RuntimeException('database');
            $columns=$db->connexio->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
                AND TABLE_NAME='inscripcions' AND COLUMN_NAME IN ('OBSERVACIONS_HUMANES','correu_curs_superat')");
            if (!$columns) throw new RuntimeException('schema');
            try {$present=[];while($row=$columns->fetch_row()) $present[]=$row[0];} finally {$columns->free();}
            $notes=in_array('OBSERVACIONS_HUMANES',$present,true);
            $mail=in_array('correu_curs_superat',$present,true);
            echo 'EDITOR_CERTIFICATE_MAIL_COLUMN '.($mail?'PRESENT':'ABSENT (certificate editing unavailable)').PHP_EOL;
            // SELECT preparation checks the exact row shape, no student data.
            $stmt=$db->connexio->prepare(IntranetConsultaInformacioEdit::exactSql($notes,$mail));
            if (!$stmt) throw new RuntimeException('base fields');
            $stmt->close();
        } finally {if ($db->connexio instanceof mysqli) $db->desconectarBD();}
    });
} else echo "EDITOR_AUDITED_GATE OFF (legacy transitional path unchanged)\n";
$campus=null;
consultaInfoProbe('MOODLE_CONFIG',static function()use(&$campus):void{
    require_once __DIR__.'/../app/ConnexioMoodle.php';$campus=new ConnexioMoodle(studentRead:true);
});
if ($campus!==null) {
    consultaInfoProbe('MOODLE_CONNECTION',static function()use($campus):void{$campus->connectarBD();});
    if ($campus->connexio instanceof mysqli) {
        try {
            foreach (['COURSE'=>IntranetConsultaInformacioFields::MOODLE_COURSE_SQL,
                'USER'=>IntranetConsultaInformacioFields::MOODLE_USER_SQL,
                'MEMBERSHIP'=>IntranetConsultaInformacioFields::MOODLE_MEMBERSHIP_SQL] as $name=>$sql) {
                consultaInfoProbe('MOODLE_'.$name,static function()use($campus,$sql):void{
                    $stmt=$campus->prepare($sql);
                    if (!$stmt) throw new RuntimeException('prepare');
                    $stmt->close();
                });
            }
        }finally{$campus->desconectarBD();}
    }
}
// SIF readiness here is configuration only: never sign a request or impersonate an actor.
consultaInfoProbe('PAY_TRANSPORT_CONFIGURATION',static function():void{
    require_once __DIR__.'/../app/SifInternalApiClient.php';
    SifInternalApiClient::forStudentConsultation()->assertDevStudentEconomicsTransport();
});
echo "HTTP, ACL, actual rows, write persistence and PAY responses: NV\n";
exit($failures===0?0:1);
