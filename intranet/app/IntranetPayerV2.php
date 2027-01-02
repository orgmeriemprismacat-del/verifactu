<?php
declare(strict_types=1);

require_once __DIR__.'/IntranetPaymentLinkAuthorization.php';
require_once __DIR__.'/IntranetEnrollmentPaymentReader.php';
require_once __DIR__.'/ConnexioWeb.php';
require_once __DIR__.'/SifInternalApiClient.php';

final class IntranetPayerV2
{
    private static function rows(object $conn,string $sql,string $types,array $args): array
    {
        $conn->connectarBD();
        try {
            $stmt=$conn instanceof ConnexioWeb?$conn->prepareIndependent($sql):$conn->prepare($sql);
            if (!$stmt instanceof mysqli_stmt) throw new RuntimeException('Payer read unavailable',503);
            try {
                if (!$stmt->bind_param($types,...$args) || !$stmt->execute() || !$stmt->store_result())
                    throw new RuntimeException('Payer read unavailable',503);
                $meta=$stmt->result_metadata();
                if ($meta===false) throw new RuntimeException('Payer metadata unavailable',503);
                $row=[]; $refs=[]; $out=[];
                try {
                    foreach ($meta->fetch_fields() as $field) {
                        $row[$field->name]=null;
                        $refs[]=&$row[$field->name];
                    }
                } finally { $meta->free(); }
                if (!$stmt->bind_result(...$refs)) throw new RuntimeException('Payer binding unavailable',503);
                // Buffered count + errno: mysqli can return NULL both at EOF
                // and on truncation. Never turn a partial result into absence.
                for ($i=0;$i<$stmt->num_rows;++$i) {
                    if ($stmt->fetch()!==true || $stmt->errno!==0)
                        throw new RuntimeException('Payer read incomplete',503);
                    $out[]=array_map(static fn($v)=>(string)$v,$row);
                }
                return $out;
            } finally { $stmt->close(); }
        } finally { $conn->desconectarBD(); }
    }

    private static function directory(string $q): array
    {
        require_once __DIR__.'/IntranetPayerDirectory.php';
        if (mb_strlen(trim($q))<2 || strlen($q)>150) throw new RuntimeException('Escriu almenys dos caràcters.',422);
        $rows=self::rows(new ConnexioIntranet(),IntranetPayerDirectory::SQL.
            " AND (LOCATE(?,e.RAO)>0 OR LOCATE(?,e.CIF)>0) ORDER BY e.RAO,e.ID,r.NOM LIMIT 40",'ss',[$q,$q]);
        foreach ($rows as &$row) {
            $row['revision']=IntranetPayerDirectory::revision($row);
            unset($row['valid_from'],$row['valid_until']);
        }
        return $rows;
    }

    /** Reuse the canonical entity/detail reader for persisted province,
     * country and additional contacts; retain the payer writer's own revision.
     * An unavailable optional extension never fabricates fiscal attributes. */
    private static function directoryDetail(int $id):array
    {
        require_once __DIR__.'/IntranetPayerDirectory.php';
        $rows=self::rows(new ConnexioIntranet(),IntranetPayerDirectory::SQL.' AND e.ID=? LIMIT 2','i',[$id]);
        if (count($rows)!==1) throw new RuntimeException('Entitat o responsable ambigu o no disponible.',409);
        $row=$rows[0];
        $row['revision']=IntranetPayerDirectory::revision($row);
        unset($row['valid_from'],$row['valid_until']);
        $out=['profile'=>$row,'contacts'=>[],'fiscal_fields_available'=>false,'additional_contacts_available'=>false];
        $db=new ConnexioIntranet();
        try {
            require_once __DIR__.'/ManualInvoiceEntityReadModel.php';
            $db->connectarBD();
            $detail=(new ManualInvoiceEntityReadModel())->detail($db,$id);
            $billing=$detail['billing'];
            $primary=$detail['contact'];
            if ((int)$detail['entity_id']!==$id||!is_array($primary)
                ||[$row['name'],$row['surname'],strtolower($row['email'])]!==[$primary['name'],$primary['surname'],$primary['email']]
                ||[$row['company'],$row['nif'],$row['address'],$row['zip'],$row['city']]!==[$billing['name'],$billing['nif'],$billing['address'],$billing['cp'],$billing['city']])
                throw new RuntimeException('La fitxa ha canviat.',409);
            $out['contacts']=$detail['contacts'];
            $out['additional_contacts_available']=$detail['additional_contacts_available'];
            // Canonical proposal defaults ES when no persisted extension exists;
            // it is not evidence that the actual country is ES.
            $fiscal=self::rows(new ConnexioIntranet(),
                'SELECT PROVINCIA AS province,PAIS AS country FROM intra_manual_invoice_entity_fiscal WHERE ID_ENTITAT=? LIMIT 2','i',[$id]);
            if (count($fiscal)>1) throw new RuntimeException('Dades fiscals ambigües.',409);
            if ($fiscal!==[]) {
                if ($fiscal[0]!==['province'=>$billing['province'],'country'=>$billing['country']])
                    throw new RuntimeException('La fitxa fiscal ha canviat.',409);
                $out['profile']['province']=$fiscal[0]['province'];
                $out['profile']['country']=$fiscal[0]['country'];
                $out['fiscal_fields_available']=trim($fiscal[0]['province'])!==''&&preg_match('/^[A-Z]{2}$/D',$fiscal[0]['country'])===1;
            }
        } catch (Throwable $e) {
            if ($e->getCode()===409) throw $e;
            error_log('INTRA_PAYER_ENTITY_DETAIL_UNAVAILABLE '.get_class($e));
        } finally {
            if (isset($db->connexio)&&$db->connexio instanceof mysqli) $db->desconectarBD();
        }
        return $out;
    }

    private static function bindDirectory(array $data,mixed $revision): array
    {
        if ($data['entity']==='') {
            if ($data['responsible']!=='') throw new RuntimeException('Falta l’entitat.',422);
            if (!$data['sync']) return $data;
            require_once __DIR__.'/IntranetPayerDirectory.php';
            return IntranetPayerDirectory::newEntityProfile($data);
        }
        if (!$data['sync']) return $data;
        require_once __DIR__.'/IntranetPayerDirectory.php';
        $rows=self::rows(new ConnexioIntranet(),IntranetPayerDirectory::SQL.' AND e.ID=? LIMIT 2','i',[(int)$data['entity']]);
        if (count($rows)!==1 || !is_string($revision) || !hash_equals(IntranetPayerDirectory::revision($rows[0]),$revision)
            || ($data['responsible']!=='' && $rows[0]['responsible']!==$data['responsible'])) {
            throw new RuntimeException('La fitxa ha canviat o és ambigua. Torna a cercar l’entitat.',409);
        }
        $fiscal=self::rows(new ConnexioIntranet(),
            'SELECT ID_ENTITAT FROM intra_manual_invoice_entity_fiscal WHERE ID_ENTITAT=? LIMIT 1',
            'i',[(int)$data['entity']]);
        if (IntranetPayerDirectory::fiscalEditBlocked($rows[0],$data,$fiscal!==[])) {
            throw new RuntimeException(IntranetPayerDirectory::FISCAL_EDIT_MESSAGE,422);
        }
        // The payer directory writer owns legacy entity/primary contact only.
        // Province/country remain a per-enrollment proposal; editing an existing
        // persisted fiscal extension belongs to Generar i editar entitats.
        if ($fiscal!==[]) {
            $fields=self::rows(new ConnexioIntranet(),
                'SELECT PROVINCIA AS province,PAIS AS country FROM intra_manual_invoice_entity_fiscal WHERE ID_ENTITAT=? LIMIT 2',
                'i',[(int)$data['entity']]);
            if (count($fields)!==1||$data['province']!==$fields[0]['province']||$data['country']!==$fields[0]['country'])
                throw new RuntimeException(IntranetPayerDirectory::FISCAL_EDIT_MESSAGE,422);
        }
        $data['revision']=$revision;
        return $data;
    }

    private static function cents(string $amount): int
    {
        if (!preg_match('/^([0-9]{1,10})(?:[.]([0-9]{1,2}))?$/D',$amount,$m)) throw new RuntimeException('Revisa els imports.',409);
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }

    /** The journal amount is historical; the current remainder is read from WEB
     * and will be reconciled in SIF before confirming an operation. */
    public static function debtStatus(array $events,int $pending):string
    {
        if (empty($events['debt'])) return 'UNASSIGNED';
        $assigned=$events['debt_pending_cents']??null;
        if (!is_int($assigned)||$assigned<=0||$pending>$assigned||$pending<0) return 'REVIEW';
        return $pending===0?'SETTLED':'ASSIGNED';
    }

    public static function clean(array $data): array
    {
        $out=[];
        foreach (['debt','invoice','rotate','sync','send'] as $key) {
            if (!is_bool($data[$key]??null)) throw new RuntimeException('Opció invàlida.',422);
            $out[$key]=$data[$key];
        }
        $out['release']=$data['release']??false;
        if (!is_bool($out['release'])||($out['release']&&$out['debt'])) throw new RuntimeException('Revisa la responsabilitat del pendent.',422);
        $data['release']=$out['release'];
        foreach (['entity','responsible','company','nif','address','zip','city','province','country','name','surname','email','reason'] as $key) {
            $v=$data[$key]??null;
            if (!is_string($v) || strlen($v)>($key==='email'||$key==='reason'?254:150)
                || preg_match('/[[:cntrl:]<>]/u',$v)) throw new RuntimeException('Revisa els camps.',422);
            $out[$key]=trim($v);
        }
        if (count($data)!==count($out) || !filter_var($out['email'],FILTER_VALIDATE_EMAIL)
            || strlen($out['name'].' '.$out['surname'])>150) throw new RuntimeException('Revisa el nom i el correu.',422);
        foreach (['entity','responsible'] as $key) {
            if ($out[$key]!=='' && !preg_match('/^[1-9][0-9]{0,9}$/D',$out[$key])) throw new RuntimeException('Selecció invàlida.',422);
        }
        $out['email']=strtolower($out['email']);
        $required=['company','name','surname','email'];
        if ($out['invoice']||$out['sync']) array_push($required,'nif','address','zip','city','province','country');
        foreach ($required as $key) if ($out[$key]==='') throw new RuntimeException('Completa les dades obligatòries.',422);
        return $out;
    }

    /** Session receipt recovery remains exact even when the enrollment state changes. */
    public static function confirmationTicket(mixed $saved,string $actor,string $dni,mixed $ticket):array
    {
        if (!is_array($saved)||!is_array($saved['command']??null)||($saved['actor']??null)!==$actor
            || ($saved['command']['scope_dni']??null)!==hash('sha256',$dni)
            || !is_string($ticket)||!preg_match('/^[a-f0-9]{32}$/D',$ticket)
            || !is_string($saved['ticket']??null)||!hash_equals($saved['ticket'],$ticket)
            || ($saved['command']['request']??null)!==$ticket
            || !in_array($saved['command']['action']??null,['SET','WITHDRAW_ACCESS'],true)
            || !is_int($saved['expires']??null)||!is_string($saved['scope']??null)) {
            throw new RuntimeException('Revisa de nou la proposta.',409);
        }
        return $saved;
    }

    /** A later proposal invalidates the old write permission, not an already
     * committed receipt. Keep a bounded, session-only recovery history. */
    public static function retireTicket(array &$session,int $id):void
    {
        $old=$session['payer_v2'][$id]??null;
        unset($session['payer_v2'][$id]);
        if (!is_array($old)||($old['attempted']??true)===false||!is_string($old['ticket']??null)
            ||!preg_match('/^[a-f0-9]{32}$/D',$old['ticket'])) return;
        $archive=$session['payer_v2_receipt_recovery']??[];
        if (!is_array($archive)) $archive=[];
        $archive[$old['ticket']]=['id'=>$id,'saved'=>$old];
        // Bound retention across all enrollments, not just this one. Durable
        // administrative receipts remain in SIF after this UI session ends.
        $session['payer_v2_receipt_recovery']=array_slice($archive,-16,null,true);
    }

    /** Active ticket can write after revalidation. A superseded ticket can
     * only recover the exact existing receipt; it can never start a write. */
    public static function resolveTicket(array $session,int $id,string $actor,string $dni,mixed $ticket):array
    {
        $active=$session['payer_v2'][$id]??null;
        if (is_string($ticket)&&is_array($active)&&($active['ticket']??null)===$ticket)
            return ['saved'=>self::confirmationTicket($active,$actor,$dni,$ticket),'active'=>true];
        if (!is_string($ticket)||!preg_match('/^[a-f0-9]{32}$/D',$ticket))
            throw new RuntimeException('Revisa de nou la proposta.',409);
        $archived=$session['payer_v2_receipt_recovery'][$ticket]??null;
        if (!is_array($archived)||($archived['id']??null)!==$id)
            throw new RuntimeException('Revisa de nou la proposta.',409);
        return ['saved'=>self::confirmationTicket($archived['saved']??null,$actor,$dni,$ticket),'active'=>false];
    }

    private static function confirmedResult(array $saved,array $result):array
    {
        if (($result['payer_receipt']??null)!==$saved['ticket']) throw new RuntimeException('Falta el resguard.',503);
        return ['saved'=>true,'queued'=>$saved['command']['profile']['send']??false,'receipt'=>$saved['ticket']];
    }

    /** The existing FULL-scope access check is mandatory; diagnose only fixed
     * stages and status without logging private student or payment data. */
    private static function assertEconomicEvidence(int $id,Usuari $user):void
    {
        try {
            IntranetEnrollmentPaymentReader::assertMetadataEditAccess($id,$user);
        } catch (Throwable $e) {
            error_log('INTRA_PAYER_V2_FAIL stage=ECONOMIC_EVIDENCE class='.get_class($e).' code='.(int)$e->getCode());
            throw $e;
        }
    }

    /** Only READ can distinguish a denial from an unavailable transport.
     * Preserve the ambiguous result semantics of writes and receipt recovery. */
    public static function contactFailureStatus(string $action,mixed $status):int
    {
        if ($status===409) return 409;
        return $action==='READ'&&is_int($status)&&in_array($status,[401,403,404,422],true)?$status:503;
    }

    /** Optional fiscal projection must never prevent the core payer read.
     * No invented empty history: unavailable is explicit, never NO_LINK_FOUND. */
    private static function fiscalDocuments(Usuari $user,int $id,string $dni,int $offset=0):array
    {
        try {
            require_once __DIR__.'/IntranetPayerFiscalContext.php';
            return IntranetPayerFiscalContext::read($user,$id,$dni,$offset);
        } catch (Throwable $e) {
            error_log('INTRA_PAYER_FISCAL_CONTEXT_UNAVAILABLE class='.get_class($e));
            return ['state'=>'UNAVAILABLE','items'=>[],'invoice_entry'=>false];
        }
    }

    /** Fixed codes only, after origin/ACL. The shared adapter still owns
     * the HTTP error and correlation reference; no request values are exposed. */
    private static function reportOpenStage(string $stage,Throwable $e):void
    {
        if (in_array((int)$e->getCode(),[401,403,404,409,422],true) && !($e instanceof mysqli_sql_exception)) return;
        if (!in_array($stage,['WEB_SCOPE','WEB_AMOUNTS','ECONOMIC_EVIDENCE',
            'CONTACT_TRANSPORT','CONTACT_RESPONSE','CONTACT_CONTEXT'],true)) return;
        header('X-Intra-Payer-Stage: '.$stage);
        error_log('INTRA_PAYER_V2_OPEN_FAIL stage='.$stage.' class='.get_class($e));
    }

    public static function dispatch(Usuari $user,int $id,string $dni,array $in): array
    {
        if (getenv('SIF_ENV')!=='development'||getenv('INTRA_PAYER_V2_DEV')!=='1'
            ||getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED')!=='1'||session_status()!==PHP_SESSION_ACTIVE) {
            throw new RuntimeException('Gestor no disponible.',503);
        }
        IntranetPaymentLinkAuthorization::assertSameOrigin();
        IntranetPaymentLinkAuthorization::assertCanWrite($user);
        [$actor]=SifAuthenticatedActor::fromUser($user);
        $roles=IntranetPaymentLinkAuthorization::signedRolesFor($user);
        $op=$in['op']??'';
        $stage='WEB_SCOPE';
        try {
            return self::dispatchAuthorized($user,$id,$dni,$in,$actor,$roles,$stage);
        } catch (Throwable $e) {
            if ($op==='open') self::reportOpenStage($stage,$e);
            throw $e;
        }
    }

    private static function dispatchAuthorized(Usuari $user,int $id,string $dni,array $in,
        string $actor,array $roles,string &$stage):array
    {
        $op=$in['op']??'';
        $client=null;
        $send=static function(array $command) use (&$client,$actor,$roles,$id,&$stage): array {
            $stage='CONTACT_TRANSPORT';
            try {
                $client??=SifInternalApiClient::forStudentConsultation('PAYER');
                $res=$client->managePaymentAccessContact($actor,$roles,['id_insc'=>$id]+$command);
            } catch (Throwable $e) {
                error_log('INTRA_PAYER_V2_FAIL stage=CONTACT_TRANSPORT class='.get_class($e).' code='.(int)$e->getCode());
                throw $e;
            }
            $stage='CONTACT_RESPONSE';
            if (($res['_http_status']??0)!==200 || ($res['ok']??false)!==true || !is_array($res['result']??null)) {
                $status=self::contactFailureStatus($command['action'],$res['_http_status']??null);
                error_log('INTRA_PAYER_V2_FAIL stage=CONTACT_RESPONSE status='.$status);
                throw new RuntimeException(in_array($command['action'],['READ','READ_LINK','READ_RECEIPT'],true)
                    ? 'No s’ha pogut acreditar la consulta. Revisa la matrícula i el pagador.'
                    : 'No s’ha confirmat el canvi. Revisa la matrícula i el pagador.',$status);
            }
            return $res['result'];
        };
        // An existing receipt is an actor- and exact-command-bound READ.
        // Query it before the mutable WEB eligibility/read so a later
        // cancellation, correction or DB outage cannot hide an acknowledged operation.
        $saved=null;
        if ($op==='confirm') {
            $resolved=self::resolveTicket($_SESSION,$id,$actor,$dni,$in['ticket']??null);
            $saved=$resolved['saved'];
            $result=$send(['action'=>'READ_RECEIPT','command'=>['id_insc'=>$id]+$saved['command']]);
            if (($result['found']??null)===true) {
                if ($resolved['active']) $_SESSION['payer_v2'][$id]['attempted']=true;
                return self::confirmedResult($saved,$result);
            }
            if (($result['found']??null)!==false) throw new RuntimeException('Falta el resguard.',503);
            if (!$resolved['active']) throw new RuntimeException('La proposta ha estat substituïda. Consulta l’historial; no es tornarà a executar.',409);
        }
        try {
            require_once __DIR__.'/IntranetPayerEnrollmentScope.php';
            $rows=self::rows(new ConnexioWeb(),'SELECT i.IDPAG,i.A_PAGAR,i.PAGAMENT,i.FACTURA_RELACIONADA,i.ANY,i.MES,i.CURS,c.NOM_CURS'
                .IntranetPayerEnrollmentScope::SQL_SUFFIX,'is',[$id,$dni]);
        } catch (Throwable $e) {
            error_log('INTRA_PAYER_V2_FAIL stage=WEB_SCOPE class='.get_class($e).' code='.(int)$e->getCode());
            throw $e;
        }
        if (count($rows)!==1 || (int)$rows[0]['IDPAG']<=0) {
            error_log('INTRA_PAYER_V2_FAIL stage=WEB_ELIGIBILITY status=409');
            throw new RuntimeException('Matrícula o ordre de pagament no acreditats per al gestor.',409);
        }
        $row=$rows[0];
        $stage='WEB_AMOUNTS';
        $paid=self::cents($row['PAGAMENT']);
        $price=self::cents($row['A_PAGAR']);
        $pending=max(0,$price-$paid);
        if ($op==='search' && is_string($in['query']??null)) {
            self::assertEconomicEvidence($id,$user);
            if ($pending===0) throw new RuntimeException('No hi ha cap import pendent.',409);
            return ['entities'=>self::directory(trim($in['query']))];
        }
        if ($op==='entity_detail') {
            self::assertEconomicEvidence($id,$user);
            if ($pending===0||!is_string($in['entity']??null)||!preg_match('/^[1-9][0-9]{0,9}$/D',$in['entity']))
                throw new RuntimeException('Selecció d’entitat invàlida.',422);
            return self::directoryDetail((int)$in['entity']);
        }
        $scope=hash('sha256',json_encode([$actor,$id,$dni,$row],JSON_THROW_ON_ERROR));
        if ($op==='confirm') {
            // Receipt absence never grants authorization. Revalidate the exact
            // original scope, eligibility, expiry, ACL and directory before a write.
            if ($saved['expires']<time() || !hash_equals($scope,$saved['scope'])
                || ($pending===0 && $saved['command']['action']!=='WITHDRAW_ACCESS'))
                throw new RuntimeException('Revisa de nou la proposta.',409);
            self::assertEconomicEvidence($id,$user);
            if ($saved['command']['action']==='SET') {
                $profile=$saved['command']['profile'];
                self::bindDirectory($profile,$profile['revision']??null);
            }
            // Mark before transport: an uncertain response can still have
            // committed. An unattempted new proposal need not be archived.
            $_SESSION['payer_v2'][$id]['attempted']=true;
            return self::confirmedResult($saved,$send($saved['command']));
        }
        $stage='ECONOMIC_EVIDENCE';
        self::assertEconomicEvidence($id,$user);
        $current=$send(['action'=>'READ','payer_v2'=>true]);
        $stage='CONTACT_CONTEXT';
        if (!is_array($current['events']??null)||!is_array($current['capabilities']??null)
            ||!is_array($current['history']??null)||!array_is_list($current['history']))
            throw new RuntimeException('Gestor no disponible.',503);
        if ((int)$current['idpag']!==(int)$row['IDPAG']) throw new RuntimeException('Ha canviat la matrícula.',409);
        $active=array_values(array_filter($current['history'],static fn($r)=>$r['STATUS']==='ACTIVE'));
        if (count($active)>1) throw new RuntimeException('Pagador ambigu.',409);
        $version=$active[0]['UUID_AUTHORIZATION']??'';
        // A stored revision never authorizes a new directory edit. Require a fresh search.
        unset($current['payer_profile']['revision']);
        $qa=($current['capabilities']['qa']??false)===true;
        $coverage=$current['fiscal_coverage']??'UNKNOWN';
        if (!in_array($coverage,['PRIOR','NO_LINK_FOUND','UNKNOWN'],true)) $coverage='UNKNOWN';
        if ((int)$row['FACTURA_RELACIONADA']>0) $coverage='PRIOR';
        $previewVersion=hash('sha256',json_encode([$scope,$version,$qa,$coverage],JSON_THROW_ON_ERROR));
        $delivery=$current['delivery']??[];
        // A hint for the button, not an authorization. The signed SIF read
        // rechecks the exact contact, native version and checkout under locks.
        $linkCurrent=($current['events']['link']??null)==='ROTATE' && $version!==''
            && ($current['events']['link_authorization_uuid']??null)===$version;
        $linkAvailable=$pending>0 && !$qa && $linkCurrent
            && ($current['payer_v2_ready']??false)===true
            && ($current['capabilities']['consult_rotated']??false)===true
            && in_array($delivery['directory_state']??null,['NONE','DONE'],true)
            && in_array($delivery['qa']??null,[0,'0',false],true)
            && is_array($current['payer_profile']??null)
            && ((($current['payer_profile']['send']??null)===false && ($delivery['mail_state']??null)==='NONE')
                || (($current['payer_profile']['send']??null)===true && ($delivery['mail_state']??null)==='SENT'
                    && ($current['capabilities']['send_rotated']??false)===true))
            && ($current['payer_profile']['rotate']??null)===true
            && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$version)===1;
        $events=$current['events']??[];
        $debtStatus=self::debtStatus($events,$pending);
        $summary=['events'=>$events,'debt_status'=>$debtStatus,'qa'=>$qa,'course'=>$row['NOM_CURS'],'paid'=>$paid,'pending'=>$pending,'price'=>$price,
            'course_code'=>$row['CURS'],'course_month'=>$row['MES'],'course_year'=>$row['ANY'],'fiscal_coverage'=>$coverage,
            'contact_history'=>$current['history']??[],'receipts'=>$current['receipts']??[],
            'withdrawals'=>$current['withdrawals']??[],'withdrawal_available'=>$version!==''
                && ($current['withdrawal_ready']??false)===true && getenv('INTRA_PAYER_V2_WRITE_DEV')==='1',
            'enrollment_id'=>$id,'idpag'=>(int)$row['IDPAG'],'link_available'=>$linkAvailable,'link_current'=>$linkCurrent,
            'contact_active'=>$version!=='','payer'=>$active[0]['PAYER_NAME']??'Alumne/a','email'=>$active[0]['PAYER_EMAIL']??'',
            'delivery'=>$current['delivery']??[],'profile'=>$current['payer_profile']??null,'version'=>$previewVersion];
        if ($op==='open') return $summary+['fiscal_documents'=>self::fiscalDocuments($user,$id,$dni)];
        if ($op==='fiscal_page') {
            // Read only: keep the exact current actor/enrollment/IDPAG context
            // and existing invoice ACL, including when there is no debt.
            if (count($in)!==5||!is_string($in['version']??null)||!hash_equals($previewVersion,$in['version'])
                ||!is_int($in['offset']??null)||$in['offset']<0||$in['offset']>1000000||$in['offset']%20!==0)
                throw new RuntimeException('Pàgina documental no disponible. Reconsulta el pagador.',409);
            return ['enrollment_id'=>$id,'version'=>$previewVersion,
                'fiscal_documents'=>self::fiscalDocuments($user,$id,$dni,$in['offset'])];
        }
        if ($op==='withdraw_preview') {
            if (($in['version']??null)!==$previewVersion || !$summary['withdrawal_available']
                || !is_string($in['reason']??null)) throw new RuntimeException('Torna a consultar el pagador.',409);
            $reason=trim($in['reason']);
            if ($reason==='' || strlen($reason)>255 || preg_match('/[[:cntrl:]<>]/u',$reason)!==0)
                throw new RuntimeException('Indica un motiu vàlid.',422);
            $ticket=bin2hex(random_bytes(16));
            $command=['action'=>'WITHDRAW_ACCESS','expected'=>$version,'order'=>(int)$row['IDPAG'],
                'scope_dni'=>hash('sha256',$dni),'request'=>$ticket,'reason'=>$reason];
            self::retireTicket($_SESSION,$id);
            $_SESSION['payer_v2'][$id]=['ticket'=>$ticket,'actor'=>$actor,'scope'=>$scope,
                'expires'=>time()+300,'command'=>$command,'attempted'=>false];
            return $summary+['ticket'=>$ticket,'reason'=>$reason];
        }
        if ($pending===0) throw new RuntimeException('No hi ha cap import pendent. L’historial es conserva.',409);
        if ($op==='link') {
            if (count($in)!==4 || !is_string($in['version']??null)
                || !hash_equals($previewVersion,$in['version']) || !$linkAvailable) {
                throw new RuntimeException('No es pot acreditar l’enllaç vigent. Torna a consultar el pagador.',409);
            }
            $order=(int)$row['IDPAG'];
            $res=$client->readCurrentCoursePayerInvitation($actor,$roles,
                ['action'=>'READ_LINK','id_insc'=>$id,'idpag'=>$order,'expected'=>$version,'scope_dni'=>hash('sha256',$dni)]);
            if (($res['_http_status']??0)!==200 || ($res['ok']??false)!==true || !is_array($res['result']??null)) {
                throw new RuntimeException('No s’ha pogut acreditar l’enllaç vigent.',($res['_http_status']??0)===409?409:503);
            }
            $result=$res['result'];
            $url=$result['url']??null;
            if (($result['id_insc']??null)!==$id || ($result['idpag']??null)!==$order || !is_string($url)
                || !preg_match('~^https://pay-dev[.]prisma[.]cat/pagament/#(?:cp2[.]'.$order.'[.][a-f0-9]{64}|cp3[.][A-Za-z0-9_-]{39,380})$~D',$url)) {
                throw new RuntimeException('No s’ha pogut acreditar l’enllaç PAY.',503);
            }
            return ['url'=>$url,'version'=>$previewVersion,'idpag'=>$order];
        }

        if ($op!=='preview'||!is_array($in['data']??null)) throw new RuntimeException('Operació invàlida.',422);
        if (($in['version']??null)!==$previewVersion) throw new RuntimeException('Han canviat la matrícula, el pagador o l’enviament. Torna a obrir la fitxa.',409);
        $mode=$in['preview_mode']??'CONFIRM';
        if (!in_array($mode,['CONFIRM','MAIL','PAY'],true))
            throw new RuntimeException('Previsualització invàlida.',422);
        // Only a new confirmation proposal may replace a confirmation ticket.
        // MAIL/PAY are read-only, even if a separate tab has an exact receipt
        // to recover. They must never expose or invalidate that ticket.
        if ($mode==='CONFIRM') self::retireTicket($_SESSION,$id);
        $data=self::bindDirectory(self::clean($in['data']),$in['revision']??null);
        if ($data['debt'] && ($current['capabilities']['debt_requires_nif']??false)===true && $data['nif']==='') {
            throw new RuntimeException('Indica el NIF de l’entitat que assumeix el pendent.',422);
        }
        if ($mode!=='CONFIRM'&&$data['send'])
            throw new RuntimeException('Previsualització invàlida.',422);
        if ($data['send']||$mode==='MAIL') require_once __DIR__.'/PayerV2Template.php';
        $mail=($data['send']||$mode==='MAIL')?(new PayerV2Template())->message($data['name'],$row['NOM_CURS'],$pending,'[ENLLAC_PAY]'):null;
        $ticket=null;
        $reason=$data['reason'];
        unset($data['reason']);
        $blocked=$data['invoice'] && $coverage!=='NO_LINK_FOUND';
        $missing=[];
        foreach (['sync','send','debt','rotate'] as $flag) {
            if ($data[$flag] && ($current['capabilities'][$flag]??null)!==true) $missing[]=$flag;
        }
        if ($data['release'] && (empty($events['debt']) || empty($current['capabilities']['release']))) $missing[]='release';
        if (($data['debt']||$data['release']) && $debtStatus==='REVIEW') $missing[]='debt_review';
        if (!$data['rotate'] && !empty($current['events']['link'])) $missing[]='renew';
        if ($data['rotate'] && $data['send'] && ($current['capabilities']['send_rotated']??false)!==true
            && !in_array('rotate',$missing,true)) $missing[]='send_rotated';
        if ($data['sync'] && $data['entity']==='' && ($current['capabilities']['create']??null)!==true) $missing[]='create';
        if ($mode==='CONFIRM' && $missing===[] && !$blocked && $reason!=='' && getenv('INTRA_PAYER_V2_WRITE_DEV')==='1'
            && ($current['payer_v2_ready']??false)===true) {
            $ticket=bin2hex(random_bytes(16));
            $command=['action'=>'SET','qa'=>$qa,'payer_name'=>$data['name'].' '.$data['surname'],'payer_email'=>$data['email'],
                'reason'=>$reason,'profile'=>$data,'expected'=>$version,'order'=>(int)$row['IDPAG'],'paid'=>$paid,
                'pending'=>$pending,'request'=>$ticket,'mail'=>$data['send']?$mail:null,'scope_dni'=>hash('sha256',$dni)];
            $_SESSION['payer_v2'][$id]=['ticket'=>$ticket,'actor'=>$actor,'scope'=>$scope,'expires'=>time()+300,'command'=>$command,'attempted'=>false];
        }
        return $summary+['draft'=>$data,'mail'=>$mail,'ticket'=>$ticket,
            'blocked'=>$blocked,'reason'=>$reason,'missing'=>$missing];
    }
}

