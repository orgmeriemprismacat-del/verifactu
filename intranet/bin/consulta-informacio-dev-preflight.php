<?php
declare(strict_types=1);
// Private CLI only. No student row, no write, no new environment settings.
if (PHP_SAPI!=='cli') {http_response_code(404);exit(2);}
require_once __DIR__.'/../app/IntranetRuntimeEnvironment.php';
IntranetRuntimeEnvironment::load();
$promotion=in_array(getenv('SIF_ENV'),['preproduction','production'],true);
if (!$promotion && getenv('SIF_ENV')!=='development') {echo "DEV/PRE/PROD only\n";exit(2);}
require_once __DIR__.'/../app/IntranetStudentConsultationAccess.php';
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
        if ($error instanceof IntranetConsultaInfoEditUnavailable) $auditStage=' stage='.$error->stage;
        if ($error instanceof Uc001ReadGateFailure) $auditStage=' stage='.$error->reason;
        echo $name.' FAIL class='.get_class($error).$auditStage
            .($error instanceof mysqli_sql_exception?' mysql_errno='.(int)$error->getCode().' sqlstate='.$error->getSqlState():'')
            .(method_exists(IntranetConsultaInfoEditUnavailable::class,'diagnostic')?' '.IntranetConsultaInfoEditUnavailable::diagnostic($error):'').PHP_EOL;
        if ($error instanceof IntranetStudentAuditJournalUnavailable && $error->stage==='CONFIG_MISSING') {
            foreach ($error->missingSettings??[] as $key)
                echo 'EDITOR_INTRA_AUDIT_CONFIG missing_setting='.$key.PHP_EOL;
        } elseif ($error instanceof IntranetStudentAuditJournalUnavailable && $error->stage==='CONFIG_NOT_INDEPENDENT') {
            echo "EDITOR_INTRA_AUDIT_CONFIG OLD_JOURNAL_DEPLOYMENT (update IntranetStudentAuditJournal.php)\n";
        }
    }
}
// PRE/PROD: diagnostic only. The existing prepared identity pin is mandatory.
// Administrative readiness is checked only behind its explicit stage gate.
// The public route and PAY access remain DEV-only.
if ($promotion) {
    require_once __DIR__.'/../app/IntranetIdentityEnvironment.php';
    $identityReady=false;
    consultaInfoProbe('IDENTITY_SETTINGS',static function()use(&$identityReady):string {
        IntranetIdentityEnvironment::assertPrepared();
        $identityReady=true;
        return 'VERIFIED';
    });
    if ($identityReady) {
        consultaInfoProbe('PREPARED_WEB_READ_SCHEMA',static function():void {
            $settings=IntranetIdentityEnvironment::configuration('SIF_LEGACY_DB');
            $db=new ConnexioWeb();
            try {
                $db->connectarBD();
                IntranetMysqliConnection::requireReadOnly($db->connexio,$settings['database']);
                // Prepare SELECT only; no student result or synthetic write.
                foreach ([
                    IntranetConsultaInformacioFields::enrollmentSql([]),
                    IntranetStudentPersonalEditor::snapshotSql('general'),
                    IntranetStudentPersonalEditor::snapshotSql('enrollment'),
                    IntranetStudentPersonalEditor::snapshotSql('payment'),
                    IntranetEnrollmentPaymentReader::SQL,
                    IntranetLegacyEnrollmentInvoices::groupSql(),
                ] as $sql) $db->prepareIndependent($sql)->close();
                // Optional postal fields may be absent until the migration is
                // applied by the operator. Report separately, never migrate.
                consultaInfoProbe('PREPARED_POSTAL_SCHEMA',static function()use($db):void {
                    IntranetConsultaInformacioPostalPolicy::assertSchema($db->connexio,'inscripcions');
                });
            } finally {$db->desconectarBD();}
        });
        consultaInfoProbe('PREPARED_INTRA_AUDIT_READ_SCHEMA',static function():void {
            require_once __DIR__.'/../app/ConnexioIntranet.php';
            $settings=IntranetIdentityEnvironment::configuration('SIF_LEGACY_INTRANET_DB');
            $db=new ConnexioIntranet();
            try {
                $db->connectarBD();
                IntranetMysqliConnection::requireReadOnly($db->connexio,$settings['database']);
                $r=$db->connexio->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='intra_student_edit_audit'");
                try {if (!$r || $r->num_rows!==1 || $r->fetch_row()!==['InnoDB']) throw new RuntimeException('journal schema');}
                finally {if ($r) $r->free();}
                $db->prepareIndependent('SELECT audit_kind,request_key,actor,enrollment_id,scope,fields_json,nonce_hex,encrypted_change,change_digest,outcome,created_at,finished_at FROM intra_student_edit_audit LIMIT 0')->close();
            } finally {$db->desconectarBD();}
        });
        // The authorized single-account exception must agree with the
        // pinned WEB target. Do not invoke the generic connector or try another account.
        consultaInfoProbe('PREPARED_WEB_CANDIDATE_CONFIG',static function():void {
            IntranetStudentAdminEnvironment::assertLegacyAgreement(
                IntranetIdentityEnvironment::configuration('SIF_LEGACY_DB'),'getenv');
        });
    } else echo "PREPARED_READ_SCHEMA NOT_CHECKED_IDENTITY_GATE\n";
    consultaInfoProbe('PREPARED_TRANSITIONAL_FLAGS',static function():void {
        $suffix=getenv('SIF_ENV')==='production'?'PROD':'PRE';
        if (getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_'.$suffix.'_ENABLED')!=='1'
            || getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_'.$suffix.'_ENABLED')!=='1'
            || getenv('SIF_AEAT_ENABLED')!=='0' || getenv('SIF_FISCAL_QR_ENABLED')!=='0')
            throw new RuntimeException('transitional profile');
    });
    consultaInfoProbe('PREPARED_EDITOR_AUDIT_REQUIREMENTS',static function():void {
        if (strlen((string)getenv('INTRA_CONSULTA_INFO_EDIT_AUDIT_SECRET'))<32
            || !function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')) throw new RuntimeException('audit');
    });
    consultaInfoProbe('PREPARED_PAYMENT_AUDIT_REQUIREMENTS',static function():void {
        require_once __DIR__.'/../app/IntranetPaymentNoteAudit.php';
        IntranetPaymentNoteAudit::assertConfigured();
    });
    if ($identityReady && IntranetStudentAdminEnvironment::promotionEnabled()) {
        consultaInfoProbe('PREPARED_INTRA_AUDIT_WRITER_SCHEMA',static function():void {
            // open() prepares the real journal INSERT/UPDATE, but writes nothing.
            $journal=IntranetStudentAuditJournal::open();
            $journal->desconectarBD();
        });
        foreach (['general','enrollment','payment'] as $scope) {
            consultaInfoProbe('PREPARED_'.strtoupper($scope).'_WRITER_SCHEMA',static function()use($scope):void {
                $db=new ConnexioWeb();
                try {
                    $db->connectarBD();
                    IntranetMysqliConnection::requireReadOnly($db->connexio,IntranetStudentAdminEnvironment::webSchema());
                    $notes=$mail=$postal=false;
                    if ($scope==='enrollment') {
                        $result=$db->connexio->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
                            AND TABLE_NAME='inscripcions' AND COLUMN_NAME IN ('OBSERVACIONS_HUMANES','correu_curs_superat')");
                        if (!$result) throw new RuntimeException('schema');
                        try {$present=[];while($row=$result->fetch_row()) $present[]=$row[0];} finally {$result->free();}
                        $notes=in_array('OBSERVACIONS_HUMANES',$present,true);
                        $mail=in_array('correu_curs_superat',$present,true);
                        $postal=true;
                        try {IntranetConsultaInformacioPostalPolicy::assertSchema($db->connexio,'inscripcions');}
                        catch(RuntimeException $e){if($e->getMessage()!=='ADDRESS_SCHEMA_MIGRATION_REQUIRED') throw $e;$postal=false;}
                    }
                    $fields=[];
                    foreach(IntranetStudentAdminWebWriter::columns($scope) as $key=>$column) {
                        if (($key==='observacions_humanes'&&!$notes)||($key==='obs_cert'&&!$mail)||($key==='pais_domicili'&&!$postal)) continue;
                        $fields[]=['key'=>$key,'value'=>match($key){
                            'telefon'=>'1','cp'=>'08001','pais_domicili'=>'ES','data_reclamacio'=>'2000-01-01 00:00:00',default=>'Preflight',
                        },'editable'=>true];
                    }
                    IntranetStudentAdminWebWriter::probe($scope,1,'PREFLIGHT',$fields,$db->connexio,true);
                } finally {$db->desconectarBD();}
            });
        }
    } else echo "PREPARED_ADMIN_WRITER_GATE OFF_OR_NOT_QUALIFIED (unchanged)\n";
    echo "CONSULTA_INFO NO_GO SESSION_AND_ROUTE_DEV_ONLY PAY_STUDENT_READ_DEV_ONLY ADMIN_WRITE_PERSISTENCE_NOT_VERIFIED\n";
    echo "HTTP, ACL, actual rows, write persistence and PAY responses: NV\n";
    exit(2);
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
$personalAudit=IntranetConsultaInformacioEdit::enabled();
$paymentAudit=getenv('INTRA_PAYMENT_AUDIT_DEV')==='1' || getenv('INTRA_COURSE_TERMS_DEV')==='1';
if ($personalAudit) {
    consultaInfoProbe('EDITOR_AUDIT_REQUIREMENTS',static function():void{
        if (strlen((string)getenv('INTRA_CONSULTA_INFO_EDIT_AUDIT_SECRET'))<32
            || !function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')) throw new RuntimeException('audit');
    });
}
if ($paymentAudit) {
    consultaInfoProbe('PAYMENT_AUDIT_REQUIREMENTS',static function():void {
        require_once __DIR__.'/../app/IntranetPaymentNoteAudit.php';
        IntranetPaymentNoteAudit::assertConfigured();
    });
}
if ($personalAudit || $paymentAudit) {
    consultaInfoProbe('EDITOR_WEB_DEPENDENCIES',static function():void {
        require_once __DIR__.'/../app/IntranetConsultaInformacioEdit.php';
        if (!method_exists(IntranetStudentAdminWebWriter::class,'assertDeployment'))
            throw new RuntimeException('Intranet student editor dependency not deployed',503);
        IntranetStudentAdminWebWriter::assertDeployment();
    });
    consultaInfoProbe('EDITOR_INTRA_AUDIT_SCHEMA',static function():void {
        require_once __DIR__.'/../app/IntranetStudentAuditJournal.php';
        $db=IntranetStudentAuditJournal::open();
        try {
            // Preparation only, checks effective privileges and schema without
            // inserting an intent or updating any real audit row.
            foreach ([
                "SELECT request_key FROM intra_student_edit_audit WHERE enrollment_id=? AND outcome='UNKNOWN' LIMIT 1",
                "INSERT INTO intra_student_edit_audit (audit_kind,request_key,actor,enrollment_id,scope,fields_json,nonce_hex,encrypted_change,change_digest,outcome) VALUES (?,?,?,?,?,?,?,?,?,'UNKNOWN')",
                "UPDATE intra_student_edit_audit SET outcome=?,finished_at=CURRENT_TIMESTAMP WHERE audit_kind=? AND request_key=? AND outcome='UNKNOWN'",
            ] as $sql) {
                $stmt=$db->connexio->prepare($sql);
                if(!$stmt) throw new RuntimeException('audit writer preparation');
                $stmt->close();
            }
        } finally {$db->desconectarBD();}
    });
}
if ($personalAudit) {
    consultaInfoProbe('GENERAL_WEB_SCHEMA',static function():void {
        $fields=[];
        foreach(IntranetStudentAdminWebWriter::columns('general') as $key=>$column)
            $fields[]=['key'=>$key,'value'=>match($key){'telefon'=>'1','cp'=>'08001',default=>'Preflight'},'editable'=>true];
        IntranetStudentAdminWebWriter::probe('general',1,'PREFLIGHT',$fields,null,true);
    });
    consultaInfoProbe('EDITOR_WEB_SCHEMA',static function():void {
        require_once __DIR__.'/../app/IntranetConsultaInformacioEdit.php';
        $db=new ConnexioWeb();
        try {
            $db->connectarBD();
            IntranetMysqliConnection::requireReadOnly($db->connexio,'web_dev');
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
            // No student row is read: use representative parameters only for
            // native EXPLAIN. The actual editor still probes its real snapshot.
            $postal=true;
            try {IntranetConsultaInformacioPostalPolicy::assertSchema($db->connexio,'inscripcions');}
            catch(RuntimeException $e){if($e->getMessage()!=='ADDRESS_SCHEMA_MIGRATION_REQUIRED') throw $e;$postal=false;}
            $fields=[];
            foreach(IntranetStudentAdminWebWriter::columns('enrollment') as $key=>$column) {
                if (($key==='observacions_humanes'&&!$notes)||($key==='obs_cert'&&!$mail)||($key==='pais_domicili'&&!$postal)) continue;
                $value=match($key){'telefon'=>'1','cp'=>'08001','pais_domicili'=>'ES',default=>'Preflight'};
                $fields[]=['key'=>$key,'value'=>$value,'editable'=>true];
            }
            IntranetStudentAdminWebWriter::probe('enrollment',1,'PREFLIGHT',$fields,$db->connexio,true);
        } finally {$db->desconectarBD();}
    });
} elseif (!IntranetStudentConsultationAccess::editorAvailable('enrollment')) {
    ++$failures;
    echo "EDITOR_READ_ONLY projection fence requires INTRA_CONSULTA_INFO_EDIT_DEV\n";
} else echo "EDITOR_AUDITED_GATE OFF\n";
if ($paymentAudit) {
    consultaInfoProbe('PAYMENT_WEB_SCHEMA',static function():void {
        require_once __DIR__.'/../app/IntranetConsultaInformacioEdit.php';
        $fields=[];
        foreach(IntranetStudentAdminWebWriter::columns('payment') as $key=>$column)
            $fields[]=['key'=>$key,'value'=>$key==='data_reclamacio'?'2000-01-01 00:00:00':'Preflight','editable'=>true];
        IntranetStudentAdminWebWriter::probe('payment',1,'PREFLIGHT',$fields,null,true);
    });
} elseif (!IntranetStudentConsultationAccess::editorAvailable('payment')) {
    ++$failures;
    echo "PAYMENT_READ_ONLY projection fence requires INTRA_PAYMENT_AUDIT_DEV or INTRA_COURSE_TERMS_DEV\n";
} else echo "PAYMENT_AUDITED_GATE OFF\n";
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
// Diagnose both existing fiscal read channels locally without a PAY request,
// impersonation, or alteration of any release pin or flag.
require_once __DIR__.'/../app/Uc001ReadChannelGate.php';
foreach (['SIF_INVOICE_QUERY_GATE'=>'SIF_UC007_QUERY_ENABLED','SIF_INVOICE_DOCUMENT_GATE'=>'SIF_UC080_DOCUMENT_ENABLED'] as $name=>$flag) {
    if (getenv($flag)!=='1') {echo $name." OFF (unchanged)\n";continue;}
    consultaInfoProbe($name,static function()use($flag):void {Uc001ReadChannelGate::assertReady($flag);});
}
echo "HTTP, ACL, actual rows, write persistence and PAY responses: NV\n";
exit($failures===0?0:1);
