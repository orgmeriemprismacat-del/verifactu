<?php
declare(strict_types=1);

/**
 * Legacy SQL tripwire, not a MySQL parser or a privilege boundary.
 * Only active when DEV/PRE/PROD requests the common fence. Canonical services
 * must use independent, least-privilege connections, never a bypass argument.
 * Keep the WEB and INTRANET copies byte-identical.
 */
final class TransitionalLegacyWriterGuard
{
    private const PROTECTED = ['factures','factura','fact_rels','factura_linia','factura_registres',
        'factura_documents','payment_transaction','payment_allocation','enrollment_fund_movement',
        'fiscal_sequence','fiscal_chain_state','fiscal_queue','regal','regals','tpv','pagaments',
        'pagaments_reclamats','devolucions','redsys_notifications','redsys_payment_intent',
        'respgrups',
        'idpag_sequence',
        'group_enrollment_attempts',
        'uc107_enrollment_receipt',
        'course_enrollment_temporal_snapshot',
        'course_enrollment_stacked_coupon_snapshot',
        'usoc_affiliate_enrollment_price_snapshot',
        'usoc_enrollment_contract_quote',
        'recent_titulat',
        'course_enrollment_pricing_snapshot',
        'uc091_group_quote_snapshot',
        'promocions',
        'web_sif_integration_outbox',
        'course_enrollment_attempt_journal',
        'uc020b_pending_enrollment_request',
        'intra_course_change_2007',
        'intra_course_change_request_2007',
        'intra_course_change_notice_2007',
        'intra_course_terms',
        'intra_student_edit_audit',
        'intra_consulta_info_edit_audit',
        'intra_payment_note_audit',
        'intra_course_cancellation_2008',
        'discount_documentary_projection',
        'uc020b_web_projection_receipt',
        'pending_refund_case',
        'pending_refund_lot',
        'pending_refund_access',
        'pending_refund_event',
        'pending_refund_settlement',
        'edition_lifecycle_event'];
    private const ACADEMIC = ['nom','cognoms','correu','dni','telefon','adreca','codi_postal',
        'poblacio','perfil','titulacio','certificat','generat','obs cert','comentaris',
        'observacions','insc_mailing','correu_pendent_inici','correu_pendent_inici_gen',
        'correu_info_certificat','enviat_correu_confirmacio','correu_curs_superat','grup',
        'reclamat','data_reclamacio'];
    public static function requested(): bool
    {
        if(getenv('SIF_ENV')==='development')return getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV')==='1';
        $suffix=match(getenv('SIF_ENV')){'preproduction'=>'PRE','production'=>'PROD',default=>null};
        return $suffix!==null && (getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_'.$suffix.'_ENABLED')==='1'
            ||getenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_QUALIFIED_'.$suffix.'_ENABLED')==='1');
    }
    public static function assertWebConfig(string $db,string $host,string $user):void
    {
        if(!self::requested())return;
        $expected=match(getenv('SIF_ENV')){'development'=>'web_dev','preproduction'=>'web_pre','production'=>'gestio',default=>null};
        if($db!==$expected||trim($host)===''||str_starts_with(strtolower($host),'p:')
            ||trim($user)==='')self::blocked();
        foreach(['SIF_LEGACY_DB_USER','SIF_DB_USER','SIF_UC002_WEB_WRITER_USER',
            'SIF_CLAIM_WEB_WRITER_USER','SIF_REDSYS_WEB_WRITER_USER','SIF_UC047_WEB_WRITE_USER'] as $name){
            $other=getenv($name);
            if(is_string($other)&&$other!==''&&$other===$user)self::blocked();
        }
    }

    public static function assertWebSession(mysqli $db):void
    {
        if(!self::requested())return;
        $r=$db->query('SELECT DATABASE()');
        if(!$r)self::blocked();
        try{$row=$r->fetch_row();}
        finally{$r->free();}
        if(($row[0]??null)!==(match(getenv('SIF_ENV')){'development'=>'web_dev','preproduction'=>'web_pre','production'=>'gestio',default=>null}))self::blocked();
        require_once __DIR__.'/TransitionalDedicatedWebWriter.php';
        TransitionalDedicatedWebWriter::assertMysqli($db,'LEGACY_SHARED');
    }

    public static function assertSql(string $sql):void
    {
        if(!self::requested())return;
        // Mask literals; do not mistake the words of a human note for SQL.
        // Reject unrecognised mutations, executable comments, multiple queries
        // and stored-program/DDL entrypoints. The DB grants remain authoritative.
        $clean=preg_replace("/'(?:[^'\\\\]|\\\\.|'')*'|\"(?:[^\"\\\\]|\\\\.|\"\")*\"/s",'?',$sql);
        if(!is_string($clean)||preg_match('/;|\/\*!|\/\*\+|--\s|#/',$clean))
            self::blocked();
        $clean=strtolower(trim($clean));
        if(preg_match('/^select\b/',$clean)){
            if(preg_match('/\b(?:into\s+(?:outfile|dumpfile)|load_file|do|call)\b/',$clean))self::blocked();
            return;
        }
        // Only a single unqualified target is admitted. No aliases, joins,
        // CTE writes, multi-target deletes, REPLACE, IGNORE or schema escape.
        if(!preg_match('/^(update|insert\s+into|delete\s+from)\s+`?([a-z0-9_]+)`?\s*(.*?)$/sD',$clean,$m))
            self::blocked();
        [$full,$verb,$table,$tail]=$m;
        if(in_array($table,self::PROTECTED,true))self::blocked();
        if($table==='inscripcions'){
            if($verb!=='update'||!preg_match('/^set\s+(.*?)\s+where\s+.+$/sD',$tail,$set))self::blocked();
            // The deliberately narrow grammar is appropriate for the old
            // prepared academic queries; computed/ambiguous assignments
            // need their native authorized command instead.
            foreach(explode(',',$set[1]) as $assignment){
                if(!preg_match('/^\s*(?:`([a-z0-9_ ]+)`|([a-z0-9_]+))\s*=\s*(?:\?|null|current_date|current_time|current_timestamp|[0-9]+)\s*$/D',$assignment,$a)
                    ||!in_array($a[1]!==''?$a[1]:$a[2],self::ACADEMIC,true))self::blocked();
            }
            return;
        }
        // No alias, schema-qualified target or join on ordinary tables:
        // these could otherwise conceal a different update target.
        if($verb==='update'&&!preg_match('/^set\s+/',$tail))self::blocked();
        if($verb==='insert into'&&!preg_match('/^\(/',$tail))self::blocked();
        if($verb==='delete from'&&!preg_match('/^where\s+/',$tail))self::blocked();
    }
    private static function blocked():never
    {throw new RuntimeException('Legacy economic or unqualified SQL blocked; use the authorized SIF operation',409);}
}
