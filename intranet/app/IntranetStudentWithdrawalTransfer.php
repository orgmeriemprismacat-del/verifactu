<?php
declare(strict_types=1);
require_once __DIR__.'/PendingRefundInbox.php';
require_once __DIR__.'/SifAuthenticatedActor.php';
require_once __DIR__.'/IntranetStudentConsultationAccess.php';
require_once __DIR__.'/IntranetStudentIdentityEditor.php';
require_once __DIR__.'/ConnexioWeb.php';

/** Consulta alumne adapter; only the FAC044 native owner can move money.
 * The selector identifies WEB rows, not their economic owner or a balance. */
final class IntranetStudentWithdrawalTransfer
{
    public static function command(array $input,string $action):array
    {
        $fields=['dni','id','case_id','version'];
        if ($action!=='withdrawal_transfer_options') {
            $fields[]='destination';
            $fields[]='lot_fingerprint';
            if (array_key_exists('selection',$input)) $fields[]='selection';
        }
        if ($action==='withdrawal_transfer_confirm') $fields[]='scope_sha256';
        if (!in_array($action,['withdrawal_transfer_options','withdrawal_transfer_preview','withdrawal_transfer_confirm'],true)
            || count($input)!==count($fields)||array_diff($fields,array_keys($input))
            || !is_string($input['dni']??null)||!preg_match('~^[a-z0-9./ -]{1,32}$~iD',$input['dni'])
            || trim($input['dni'])!==$input['dni']
            || !is_string($input['case_id']??null)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$input['case_id'])
            || !is_int($input['version']??null)||$input['version']<1||$input['version']>=4294967294)
            throw new RuntimeException('Proposta de traspàs invàlida',422);
        foreach (array_intersect(['id','destination'],$fields) as $key) {
            if (!is_string($input[$key]??null)||!preg_match('/^[1-9][0-9]{0,9}$/D',$input[$key])
                ||(int)$input[$key]>2147483647) throw new RuntimeException('Matrícula invàlida',422);
            $input[$key]=(int)$input[$key];
        }
        if ($action!=='withdrawal_transfer_options' && (!is_string($input['lot_fingerprint']??null)
            ||!preg_match('/^[a-f0-9]{64}$/D',$input['lot_fingerprint'])))
            throw new RuntimeException('La llista de reserva no està acreditada.',422);
        if (($input['destination']??null)===$input['id'] || ($action==='withdrawal_transfer_confirm'
            && (!is_string($input['scope_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$input['scope_sha256']))))
            throw new RuntimeException('Proposta de traspàs invàlida',422);
        if (array_key_exists('selection',$input)) {
            if (!is_array($input['selection'])||!array_is_list($input['selection'])||$input['selection']===[]||count($input['selection'])>100)
                throw new RuntimeException('Selecció de lots invàlida',422);
            foreach ($input['selection'] as $n) if (!is_int($n)||$n<0||$n>999999999999)
                throw new RuntimeException('Import de traspàs invàlid',422);
            if (array_sum($input['selection'])<=0||array_sum($input['selection'])>999999999999)
                throw new RuntimeException('Import de traspàs invàlid',422);
        }
        return $input;
    }

    /** Exact visible case, version, student and origin; SIF revalidates locks. */
    public static function authorizedCase(array $cases,array $input):array
    {
        $matches=[];
        foreach ($cases as $case) {
            if (($case['case_id']??null)===$input['case_id']
                && ($case['dni']??null)===$input['dni'] && ($case['enrollment_ids']??null)===[$input['id']]
                && ($case['withdrawal_transfer_version']??null)===$input['version']
                && ($case['state']??null)==='DECISION_REQUIRED'
                && is_int($case['reserved_cents']??null) && $case['reserved_cents']>0
                && ($case['requested_cents']??null)===$case['reserved_cents']+($case['transferred_cents']??0)
                && ($case['authorized_cents']??null)===0 && ($case['confirmed_cents']??null)===0)
                $matches[]=$case;
        }
        if (count($matches)===1) return $matches[0];
        throw new RuntimeException('L’expedient ha canviat o no permet un traspàs.',409);
    }

    /** References are display-only and must be unambiguous. The canonical
     * owner still verifies the full lot UUIDs and the independent approval. */
    public static function lotFingerprint(string $caseId,int $version,array $lots):string
    {
        if (!array_is_list($lots)) throw new RuntimeException('Lots de reserva no verificables.',409);
        $normalized=[];$seen=[];
        foreach ($lots as $lot) {
            if (!is_array($lot)) throw new RuntimeException('Lots de reserva no verificables.',409);
            $ref=$lot['reference']??null;$cents=$lot['cents']??null;
            if (!is_string($ref)||!preg_match('/^[a-f0-9]{8}$/D',$ref)||isset($seen[$ref])
                ||!is_int($cents)||$cents<1||$cents>999999999999)
                throw new RuntimeException('Lots de reserva no verificables.',409);
            $seen[$ref]=true;$normalized[]=[$ref,$cents];
        }
        if ($normalized===[]||count($normalized)>100) throw new RuntimeException('Lots de reserva no verificables.',409);
        return hash('sha256',json_encode([$caseId,$version,$normalized],JSON_THROW_ON_ERROR));
    }

    private static function destinations(array $input):array
    {
        $web=new ConnexioWeb();
        try {
            $web->connectarBD();
            $db=$web->connexio;
            if (!$db instanceof mysqli) throw new RuntimeException('WEB no disponible',503);
            $origin=IntranetStudentIdentityEditor::rows($db,'SELECT ID FROM inscripcions WHERE ID=? AND BINARY DNI=BINARY ? LIMIT 2','is',[$input['id'],$input['dni']]);
            if (count($origin)!==1) throw new RuntimeException('Matrícula no disponible',409);
            $rows=IntranetStudentIdentityEditor::rows($db,"SELECT i.ID,i.ANY,i.MES,i.CURS FROM inscripcions i
                WHERE BINARY i.DNI=BINARY ? AND i.ID<>? AND i.TIPUS_INSC='I' AND i.`INSC CURS`='0'
                AND i.PAGAMENT=0 AND i.IDPAG>0 AND i.TIPUS_DESC<>'4'
                AND COALESCE(i.USOC_PAYMENT_MODEL,'')=''
                AND NOT EXISTS(SELECT 1 FROM regal g WHERE g.USAT=i.ID)
                AND NOT EXISTS(SELECT 1 FROM inscripcions m WHERE m.IDPAG=i.IDPAG AND m.ID<>i.ID)
                ORDER BY i.ANY DESC,i.MES DESC,i.ID DESC LIMIT 101",'si',[$input['dni'],$input['id']]);
            if (count($rows)>100) throw new RuntimeException('Massa matrícules candidates; revisa l’expedient.',409);
            $titles=[];
            if ($rows!==[]) {
                try {
                    $ids=array_column($rows,'ID');
                    $marks=implode(',',array_fill(0,count($ids),'?'));
                    $titleRows=IntranetStudentIdentityEditor::rows($db,"SELECT i.ID,CASE WHEN COUNT(c.CURS)=1 THEN MAX(c.NOM_CURS) ELSE NULL END AS TITLE
                        FROM inscripcions i LEFT JOIN curs c ON c.ANY=i.ANY AND c.MES=i.MES AND c.CURS=i.CURS
                        WHERE BINARY i.DNI=BINARY ? AND i.ID IN ($marks) GROUP BY i.ID",
                        's'.str_repeat('i',count($ids)),[$input['dni'],...$ids]);
                    $titles=array_column($titleRows,'TITLE','ID');
                } catch (Throwable $error) {
                    error_log('INTRA_DEV_TRANSFER_DESTINATION_TITLES_UNAVAILABLE class='.get_class($error));
                }
            }
            return array_map(static fn(array $r):array=>['id'=>(string)$r['ID'],
                'label'=>trim((isset($titles[$r['ID']])&&trim($titles[$r['ID']])!==''?$titles[$r['ID']].' · ':'')
                    .(string)$r['CURS'].' · '.(string)$r['MES'].'/'.(string)$r['ANY'].' · matrícula '.(string)$r['ID'])],$rows);
        } finally { if ($web->connexio instanceof mysqli) $web->desconectarBD(); }
    }

    public static function run(Usuari $user,string $action,array $raw):array
    {
        $input=self::command($raw,$action);
        IntranetStudentConsultationAccess::requireEditPermission($user);
        [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
        if (getenv('SIF_ENV')!=='development'||getenv('INTRA_PENDING_REFUNDS_DEV')!=='1'
            || !PendingRefundInbox::writable($actor,$roles))
            throw new RuntimeException('No tens permís per gestionar aquest traspàs.',403);
        $grants=array_values(array_unique(array_merge($roles,['FAC044_READ','FAC044_WRITE'])));
        $cases=PendingRefundInbox::dispatch($actor,$grants,['action'=>'list','view'=>'summary'])['cases']??[];
        $case=self::authorizedCase($cases,$input);
        $lots=$case['withdrawal_transfer_lots']??null;
        if (!is_array($lots)||!array_is_list($lots)||$lots===[]||count($lots)>100) throw new RuntimeException('Lots de reserva no disponibles.',503);
        $caps=[];
        foreach ($lots as $lot) {
            if (!is_string($lot['reference']??null)||!preg_match('/^[a-f0-9]{8}$/D',$lot['reference'])
                ||!is_int($lot['cents']??null)||$lot['cents']<=0||$lot['cents']>999999999999) throw new RuntimeException('Lots de reserva no disponibles.',503);
            $caps[]=$lot['cents'];
        }
        if (array_sum($caps)!==$case['reserved_cents']) throw new RuntimeException('Reserva no verificable.',503);
        $fingerprint=self::lotFingerprint($input['case_id'],$input['version'],$lots);
        if ($action!=='withdrawal_transfer_options'&&!hash_equals($fingerprint,$input['lot_fingerprint']))
            throw new RuntimeException('Els lots han canviat. Torna a consultar la reserva.',409);
        $options=self::destinations($input);
        if ($action==='withdrawal_transfer_options') return ['ok'=>true,'destinations'=>$options,'lots'=>$lots,'lot_fingerprint'=>$fingerprint];
        $selection=$input['selection']??$caps;
        if (count($selection)!==count($caps)) throw new RuntimeException('La reserva ha canviat.',409);
        foreach ($selection as $i=>$n) if ($n>$caps[$i]) throw new RuntimeException('Import superior a la reserva.',409);
        $amount=array_sum($selection);$remaining=$case['reserved_cents']-$amount;
        if (!in_array((string)$input['destination'],array_column($options,'id'),true))
            throw new RuntimeException('Matrícula de destinació no disponible.',409);
        $preview=$action==='withdrawal_transfer_preview';
        $cmd=['action'=>$preview?'preview_reserved_withdrawal_transfer':'confirm_reserved_withdrawal_transfer',
            'case_id'=>$input['case_id'],'version'=>$input['version'],'origin'=>$input['id'],'destination'=>$input['destination'],
            'name'=>$actor,'selection'=>$selection];
        // Consume a short-lived, session-bound REVIEW before sending a write.
        // On unknown response never retry automatically; query the original case.
        $key=hash('sha256',json_encode([$actor,$input['dni'],$input['case_id'],$input['version'],$input['id'],$input['destination'],$selection,$fingerprint],JSON_THROW_ON_ERROR));
        $caseKey=hash('sha256',json_encode([$actor,$input['case_id']],JSON_THROW_ON_ERROR));
        // Independent cases can be reviewed in separate modal/browser tabs, but
        // a new review for the same case supersedes its earlier approval.
        $tickets=is_array($_SESSION['fac044_withdrawal_previews']??null)?$_SESSION['fac044_withdrawal_previews']:[];
        $tickets=array_filter($tickets,static fn($t):bool=>is_array($t)&&is_int($t['expires']??null)&&$t['expires']>=time());
        unset($_SESSION['fac044_withdrawal_preview']);
        $ticket=$tickets[$caseKey]??null;
        unset($tickets[$caseKey]);
        $_SESSION['fac044_withdrawal_previews']=$tickets;
        if (!$preview) {
            if (!is_array($ticket)||($ticket['key']??null)!==$key||($ticket['digest']??null)!==$input['scope_sha256']
                ||!is_int($ticket['expires']??null)||$ticket['expires']<time())
                throw new RuntimeException('Torna a revisar el traspàs abans de confirmar.',409);
            $cmd['scope_sha256']=$input['scope_sha256'];
        }
        $result=PendingRefundInbox::dispatch($actor,$grants,$cmd);
        if ($preview) {
            if (($result['status']??null)!=='REVIEW'||($result['case_id']??null)!==$input['case_id']
                ||($result['version']??null)!==$input['version']||($result['origin']??null)!==$input['id']
                ||($result['destination']??null)!==$input['destination']
                ||($result['amount_cents']??null)!==$amount||($result['remaining_cents']??null)!==$remaining
                ||!is_int($result['receipt_count']??null)||$result['receipt_count']<1||$result['receipt_count']>count($selection)
                ||!is_int($result['source_invoice_count']??null)||$result['source_invoice_count']<1||$result['source_invoice_count']>count($selection)
                || (isset($result['invoice_scope_count']) && (!is_int($result['invoice_scope_count'])||$result['invoice_scope_count']<0||$result['invoice_scope_count']>count($selection)))
                ||!is_string($result['scope_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$result['scope_sha256'])
                ||!is_bool($result['approval_ready']??null))
                throw new RuntimeException('Resposta de revisió no verificable',503);
            if ($result['approval_ready']) {
                $tickets[$caseKey]=['key'=>$key,'digest'=>$result['scope_sha256'],'expires'=>time()+300];
                $_SESSION['fac044_withdrawal_previews']=array_slice($tickets,-16,null,true);
            }
            return array_intersect_key($result,array_flip(['ok','status','case_id','version','origin','destination','amount_cents','remaining_cents','receipt_count','source_invoice_count','invoice_scope_count','scope_sha256','approval_ready']));
        }
        if (($result['status']??null)!=='PROJECTION_PENDING'||($result['case_id']??null)!==$input['case_id']
            ||($result['version']??null)!==$input['version']+1)
            throw new RuntimeException('Resultat no confirmat; revisa l’expedient original.',503);
        return ['ok'=>true,'status'=>'PROJECTION_PENDING','case_id'=>$input['case_id'],'version'=>$result['version']];
    }
}
